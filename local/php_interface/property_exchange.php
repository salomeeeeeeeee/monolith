<?php
/**
 * ქონების გადაცვლა - crm.monolith.ge (გაყიდული WON დილი, კატ. 0 / After Sales, კატ. 2).
 *
 * - ღილაკი After Sales დილზე (ტულბარი), ამჟამად მხოლოდ მომხმარებელი 3 (USERS) და ადმინი.
 * - ფორმა /custom/exchange/index.php: არსებული ქონება და გაყიდვის პირობები (ავტომატურად), გადახდილი (ჯამი/ძირი/პროცენტი),
 *   ახალი ქონება (თავისუფალი პროდუქტებიდან), ახალი ფასი, ახალი გაყიდვის პირობა (სია 20), მიზეზი, კომენტარი, დოკუმენტები,
 *   „გამოთვლა" - მოგება/წაგება (calculate).
 * - გაგზავნისას ახალი პროდუქტი იჯავშნება მოთხოვნისთვის („დაჯავშნილი", OWNER_DEAL = გაყიდული დილი), უარყოფისას თავისუფლდება.
 *   BP (option crm/property_exchange_bp_template, სია property_exchanges): I ეტაპი - ჩასათვლელი თანხა
 *   (სრული / ძირი / პროცენტი / სხვა თანხა) -> II ეტაპი -> გადაცვლა -> ძველი პროდუქტის ფასის გადამოწმება (bpPriceCheck).
 * - გადაცვლა იმავე დილებზე (ახალი დილი არ იქმნება, სტადია არ იცვლება), ერთ DB ტრანზაქციაში:
 *   გაყიდულ და After Sales დილზე პროდუქტის სტრიქონი იცვლება ახალით (ახალი ფასით), დილის თანხა = ახალი ფასი,
 *   დილის ქონების ველები (პროექტი, ბლოკი, სართული, ნომერი, ტიპი, ფართები, კვ.მ) - ახალი პროდუქტიდან;
 *   ძველი პროდუქტ(ებ)ი -> „NFS" (მფლობელი იშლება); ახალი პროდუქტი -> „გაყიდული" (მფლობელი = გაყიდული დილი და კლიენტი);
 *   გადახდებში (სია 23) და გრაფიკში (სია 22) ქონების ველები ახლდება. გადახდები დილზე რჩება.
 * - ისტორია: სიის ელემენტი (HISTORY_JSON, APPLIED_JSON - რა შეიცვალა და როგორ დავაბრუნოთ), თაიმლაინი დილებზე და კონტაქტზე.
 * დამხმარე ფუნქციები (პროდუქტის ინფო, გადახდები, ფორმატირება) - ContractCancel-იდან (local/php_interface/contract_cancel.php).
 */

use Bitrix\Main\Application;
use Bitrix\Main\EventManager;
use Bitrix\Main\Loader;

EventManager::getInstance()->addEventHandlerCompatible('iblock', 'OnBeforeIBlockElementDelete', ['PropertyExchange', 'onBeforeElementDelete']);
EventManager::getInstance()->addEventHandlerCompatible('iblock', 'OnBeforeIBlockElementUpdate', ['PropertyExchange', 'onBeforeElementUpdate']);

class PropertyExchange
{
	const IBLOCK_CODE = 'property_exchanges';
	const BP_OPTION = 'property_exchange_bp_template';
	/** სატესტო გაყიდული დილები (მძიმით): დამდასტურებლები და მიმღებები = მხოლოდ TEST_USER */
	const TEST_OPTION = 'property_exchange_test_deals';
	const TEST_USER = 3;

	const SALE_CATEGORY = 0;
	const SALE_STAGE = 'WON';
	const AS_CATEGORY = 2;
	/** After Sales: „გაუქმებული ხელშეკრულება" - აქ ღილაკი არ ჩანს */
	const AS_CANCEL_STAGE = 'C2:LOSE';

	/** ვის შეუძლია დაწყება (3 და 9) + ადმინი */
	const USERS = [3, 9];
	/** I ეტაპი - ჩასათვლელი თანხა */
	const APPROVERS_1 = [3];
	/** II ეტაპი - საბოლოო */
	const APPROVERS_2 = [3];
	/** გადაცვლის შემდეგ ძველი პროდუქტის ფასის გადამოწმება */
	const PRICE_CHECKERS = [3];
	const PRICE_WAITING = 'ელოდება გადამოწმებას';
	/** პროდუქტის „სექტორი" (iblock 14) - ახალი ქონების ფილტრისთვის */
	const P_SECTOR = '_3BU0JH';
	const PRICE_OK = 'დადასტურდა';
	const PRICE_NO = 'უარყოფილია';

	/** მომზადება: ეტაპი 1 შენახულია / დოკუმენტი დაგენერირდა, BP ჯერ არ გაშვებულა */
	const STATUS_DRAFT = 'მომზადება';
	const STATUS_STAGE1 = 'განხილვაში - I ეტაპი';
	const STATUS_STAGE2 = 'განხილვაში - II ეტაპი';
	const STATUS_DONE = 'გადაცვლილია';
	const STATUS_REJECTED = 'უარყოფილი';
	const STATUS_FAILED = 'დადასტურდა, გადაცვლა ვერ შესრულდა';

	/** ჩასათვლელი თანხის ვარიანტები (BP-ის I ეტაპის ველი creditType) */
	const CREDIT_TYPES = [
		'full' => 'სრული თანხა (ძირი + პროცენტი)',
		'principal' => 'მხოლოდ ძირი',
		'interest' => 'მხოლოდ პროცენტი',
		'custom' => 'სხვა თანხა',
	];

	/** ახალი გაყიდვის პირობა - ტიპი (სია 20 „განვადების პირობები" + სხვა) */
	const TERMS_IBLOCK = 20;
	const TERMS_EXTRA = ['იპოთეკა / ბანკი', 'სხვა'];

	const PRODUCT_IBLOCK = 14;
	const PAYMENTS_IBLOCK = 23;
	const SCHEDULE_IBLOCK = 22;
	const FREE_STATUS = 'თავისუფალი';
	const RESERVED_STATUS = 'დაჯავშნილი';
	const SOLD_STATUS = 'გაყიდული';
	/** ძველი პროდუქტი გადაცვლის შემდეგ */
	const OLD_PRODUCT_STATUS = 'NFS';

	/** დილის ქონების ველები <- პროდუქტის თვისება (iblock 14); კვ.მ ფასი ითვლება ახალი ფასიდან */
	const DEAL_PRODUCT_FIELDS = [
		'UF_CRM_1779277729207' => '__VO9RG4', // პროექტი
		'UF_CRM_1779277644355' => '_L24CUB',  // ბლოკი
		'UF_CRM_1779277828822' => '_FTRIDL',  // სართული
		'UF_CRM_1779277613798' => '__6KWOWZ', // ნომერი
		'UF_CRM_1779277898205' => '__X1GCRZ', // ტიპი
		'UF_CRM_1779277886804' => '__173JA5', // სრული ფართი
		'UF_CRM_1779277919090' => '__US58ND', // შიდა ფართი
		'UF_CRM_1779277786379' => '__BL1XXK', // საზაფხულო ფართი
	];
	const UF_KVM_PRICE = 'UF_CRM_1779277671391';
	/** გადახდები (23) და გრაფიკი (22): ქონების ველები <- პროდუქტის თვისება */
	const LIST_PRODUCT_PROPS = ['PROJECT' => '__VO9RG4', 'KORPUSI' => '_L24CUB', 'BINIS_NOMERI' => '__6KWOWZ', 'ZETIPI' => '__X1GCRZ', 'floor' => '_FTRIDL'];

	const MAX_FILES = 10;
	const MAX_FILE_SIZE = 26214400; // 25 MB
	const BASE_URL = 'https://crm.monolith.ge';
	const PAGES = '/custom/exchange';
	const LOG_NAME = 'property_exchange.log';

	/** ეტაპი 2: დოკუმენტის შაბლონი - Disk-ის ფაილი (b_disk_object.ID). დროებით იგივე, რაც კლიენტის ცვლილებაში */
	const DOC_ID = 4469;
	/** ეტაპი 2: Disk-ის საქაღალდე „ხელშეკრულებები" - ჩამოსაშლელში ჩანს მისი ყველა .docx */
	const DOC_FOLDER = 38;
	/** ეტაპი 3: BP-ის პარამეტრი (ტიპი: ფაილი) - ატვირთული ხელმოწერილი დოკუმენტი */
	const BP_DOC_PARAM = 'ExchangeDoc';
	const SIGNED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];

	private static $iblockId = null;
	private static $internalWrite = false;

	// ================================================================ access / context

	public static function iblockId()
	{
		if (self::$iblockId === null)
		{
			self::$iblockId = 0;
			if (Loader::includeModule('iblock'))
			{
				$iblock = \CIBlock::GetList([], ['TYPE' => 'lists', 'CODE' => self::IBLOCK_CODE, 'CHECK_PERMISSIONS' => 'N'])->Fetch();
				self::$iblockId = $iblock ? (int)$iblock['ID'] : 0;
			}
		}

		return self::$iblockId;
	}

	private static function isAdmin()
	{
		global $USER;

		return is_object($USER) && $USER->IsAdmin();
	}

	/** გადაცვლის დაწყება: USERS და ადმინი */
	public static function canInitiate($userId, $ctx = null)
	{
		$userId = (int)$userId;

		return $userId > 0 && (in_array($userId, self::USERS, true) || self::isAdmin());
	}

	/** 'request' | '' */
	public static function mode($userId, $ctx = null)
	{
		return self::canInitiate($userId, $ctx) ? 'request' : '';
	}

	/** ნახვა: მონაწილეები ან ვისაც დილის ნახვა შეუძლია */
	public static function canView($userId, $dealId)
	{
		$userId = (int)$userId;
		$all = array_merge(self::USERS, self::APPROVERS_1, self::APPROVERS_2, self::PRICE_CHECKERS);
		if (in_array($userId, $all, true) || self::isAdmin())
		{
			return true;
		}
		if (!Loader::includeModule('crm'))
		{
			return false;
		}

		return \CCrmDeal::CheckReadPermission((int)$dealId, \CCrmPerms::GetCurrentUserPermissions());
	}

	/** ტულბარის ღილაკი: After Sales დილი (არა „გაუქმებული") ან გაყიდული (WON) დილი, USERS/ადმინი */
	public static function buttonVisible($userId, $deal)
	{
		$id = is_array($deal) ? (int)($deal['ID'] ?? 0) : (int)$deal;
		if ($id <= 0 || !class_exists('ContractCancel') || !self::canInitiate($userId))
		{
			return false;
		}
		$deal = \ContractCancel::loadDeal($id);
		if (!$deal)
		{
			return false;
		}
		$category = (int)$deal['CATEGORY_ID'];

		return ($category === self::SALE_CATEGORY && $deal['STAGE_ID'] === self::SALE_STAGE)
			|| ($category === self::AS_CATEGORY && $deal['STAGE_ID'] !== self::AS_CANCEL_STAGE);
	}

	/**
	 * ნებისმიერი დილიდან (გაყიდული ან After Sale) -> ორივე დილი, პროდუქტ(ებ)ი, კონტაქტები.
	 * @return array ['error', 'saleId', 'asId', 'sale', 'as', 'products', 'contacts']
	 */
	public static function context($dealId, $forCreate = true)
	{
		if (!class_exists('ContractCancel'))
		{
			return ['error' => 'დამხმარე მოდული (ContractCancel) არ არის ჩართული.', 'saleId' => 0, 'asId' => 0, 'sale' => null, 'as' => null, 'products' => [], 'contacts' => []];
		}
		$ctx = \ContractCancel::context($dealId, $forCreate);
		if ($ctx['error'] !== '')
		{
			$ctx['error'] = str_replace(['ხელშეკრულების გაუქმება შესაძლებელია', 'ხელშეკრულების გაუქმება შეუძლებელია'],
				['გადაცვლა შესაძლებელია', 'გადაცვლა შეუძლებელია'], $ctx['error']);
		}

		return $ctx;
	}

	// ================================================================ products (ახალი ქონების არჩევა)

	/** ბაზისური ფასები ერთი მოთხოვნით: productId => price */
	private static function basePrices(array $ids)
	{
		$out = [];
		$ids = array_values(array_filter(array_map('intval', $ids)));
		if (!$ids || !Loader::includeModule('catalog'))
		{
			return $out;
		}
		foreach (array_chunk($ids, 500) as $chunk)
		{
			$res = \Bitrix\Catalog\PriceTable::getList([
				'filter' => ['@PRODUCT_ID' => $chunk, '=CATALOG_GROUP.BASE' => 'Y'],
				'select' => ['PRODUCT_ID', 'PRICE'],
			]);
			while ($row = $res->fetch())
			{
				$out[(int)$row['PRODUCT_ID']] = (float)$row['PRICE'];
			}
		}

		return $out;
	}

	/** თავისუფალი პროდუქტები (ახალი ქონებისთვის): აქტიური, სტატუსი „თავისუფალი" */
	public static function freeProducts()
	{
		if (!Loader::includeModule('iblock'))
		{
			return [];
		}
		$codes = [
			'productType' => \ContractCancel::P_PRODUCT_TYPE, 'project' => \ContractCancel::P_PROJECT, 'block' => \ContractCancel::P_BLOCK,
			'floor' => \ContractCancel::P_FLOOR, 'number' => \ContractCancel::P_NUMBER, 'totalArea' => \ContractCancel::P_TOTAL_AREA,
			'livingArea' => \ContractCancel::P_LIVING_AREA, 'balconyArea' => \ContractCancel::P_BALCONY_AREA,
			'price' => \ContractCancel::P_PRICE, 'kvmPrice' => \ContractCancel::P_KVM_PRICE,
			'sector' => self::P_SECTOR,
		];
		$select = ['ID', 'IBLOCK_ID', 'NAME'];
		foreach ($codes as $code)
		{
			$select[] = 'PROPERTY_' . $code;
		}
		$rows = [];
		$res = \CIBlockElement::GetList(['ID' => 'ASC'], [
			'IBLOCK_ID' => self::PRODUCT_IBLOCK,
			'ACTIVE' => 'Y',
			'PROPERTY_' . \ContractCancel::P_STATUS => self::FREE_STATUS,
			'CHECK_PERMISSIONS' => 'N',
		], false, false, $select);
		while ($p = $res->Fetch())
		{
			$rows[(int)$p['ID']] = $p;
		}
		$prices = self::basePrices(array_keys($rows));
		$out = [];
		foreach ($rows as $id => $p)
		{
			$v = function ($key) use ($p, $codes) {
				return trim((string)($p['PROPERTY_' . strtoupper($codes[$key]) . '_VALUE'] ?? ''));
			};
			$price = $prices[$id] ?? 0.0;
			if ($price <= 0)
			{
				$price = self::num($v('price'));
			}
			$area = self::num($v('totalArea'));
			$kvm = self::num($v('kvmPrice'));
			if ($kvm <= 0 && $area > 0 && $price > 0)
			{
				$kvm = $price / $area;
			}
			$out[] = [
				'id' => $id,
				'productType' => $v('productType'),
				'project' => $v('project'),
				'block' => $v('block'),
				'sector' => $v('sector'),
				'floor' => $v('floor'),
				'number' => $v('number'),
				'type' => '',
				'rooms' => '',
				'view' => '',
				'totalArea' => $area,
				'livingArea' => self::num($v('livingArea')),
				'balconyArea' => self::num($v('balconyArea')),
				'terraceArea' => 0.0,
				'price' => round($price, 2),
				'kvmPrice' => round($kvm, 2),
			];
		}
		usort($out, function ($a, $b) {
			return [$a['project'], $a['productType'], $a['block'], (int)$a['floor'], $a['number']] <=> [$b['project'], $b['productType'], $b['block'], (int)$b['floor'], $b['number']];
		});

		return $out;
	}

	/** ერთი პროდუქტი ContractCancel::loadProducts-ის ფორმატით + ოთახები */
	public static function product($productId)
	{
		$list = \ContractCancel::loadProducts([(int)$productId]);
		if (!$list)
		{
			return null;
		}
		$p = $list[0];
		$p['price'] = round((float)$p['price'], 2);
		if ($p['kvmPrice'] <= 0 && $p['totalArea'] > 0 && $p['price'] > 0)
		{
			$p['kvmPrice'] = round($p['price'] / $p['totalArea'], 2);
		}

		return $p;
	}

	/** პროდუქტის ინფორმაცია (propertyInfo-ს ფორმატით) პროდუქტიდან */
	public static function productInfo(array $p)
	{
		return [
			'productId' => (int)$p['id'],
			'productType' => (string)$p['productType'],
			'project' => (string)$p['project'],
			'block' => (string)$p['block'],
			'floor' => (string)$p['floor'],
			'number' => (string)$p['number'],
			'type' => (string)$p['type'],
			'totalArea' => (float)$p['totalArea'],
			'livingArea' => (float)$p['livingArea'],
			'balconyArea' => (float)$p['balconyArea'],
			'terraceArea' => (float)$p['terraceArea'],
			'catalogPrice' => round((float)$p['price'], 2),
			'catalogKvm' => round((float)$p['kvmPrice'], 2),
		];
	}

	/** ახალი გაყიდვის პირობის ტიპები (სია 28 + დამატებითი) */
	public static function termsTypes()
	{
		$out = [];
		if (Loader::includeModule('iblock'))
		{
			$res = \CIBlockElement::GetList(['SORT' => 'ASC', 'ID' => 'ASC'], ['IBLOCK_ID' => self::TERMS_IBLOCK, 'ACTIVE' => 'Y', 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'NAME']);
			while ($row = $res->Fetch())
			{
				$out[] = trim((string)$row['NAME']);
			}
		}

		return array_values(array_unique(array_merge($out, self::TERMS_EXTRA)));
	}

	// ================================================================ snapshot / calculation

	/** არსებული ქონების და გაყიდვის ავტომატური მონაცემები */
	public static function snapshot(array $ctx)
	{
		$main = \ContractCancel::mainProduct($ctx['products']);
		$contacts = \ContractCancel::contactNames($ctx['contacts']);
		$property = \ContractCancel::propertyInfo($ctx, $main);
		// ძველი პროდუქტის მიმდინარე (კატალოგის) ფასი
		$property['catalogPrice'] = $main ? round((float)$main['price'], 2) : 0.0;
		$property['catalogKvm'] = $main ? round((float)$main['kvmPrice'], 2) : 0.0;
		if ($property['catalogKvm'] <= 0 && $property['catalogPrice'] > 0 && $property['totalArea'] > 0)
		{
			$property['catalogKvm'] = round($property['catalogPrice'] / $property['totalArea'], 2);
		}
		$similar = \ContractCancel::similar($main);
		// მიმდინარე ღირებულება: იმავე ტიპის თავისუფალი პროდუქტების საშუალო კვ.მ * ფართი (ხელით შეიძლება შეიცვალოს)
		$property['currentEstimate'] = $similar['avgKvm'] > 0 && $property['totalArea'] > 0 ? round($similar['avgKvm'] * $property['totalArea'], 2) : 0.0;
		$property['currentBasis'] = $property['currentEstimate'] > 0
			? $similar['label'] . ' - თავისუფალი ' . count($similar['free']) . ', საშუალო კვ.მ ' . self::money($similar['avgKvm']) : '';

		return [
			'at' => date('d/m/Y H:i'),
			'saleId' => (int)$ctx['saleId'],
			'asId' => (int)$ctx['asId'],
			'saleAssigned' => $ctx['sale'] ? (int)$ctx['sale']['ASSIGNED_BY_ID'] : 0,
			'asAssigned' => $ctx['as'] ? (int)$ctx['as']['ASSIGNED_BY_ID'] : 0,
			'contacts' => $contacts,
			'client' => implode(' / ', $contacts),
			'products' => $ctx['products'],
			'property' => $property,
			'payments' => \ContractCancel::paymentsInfo($ctx['saleId']),
			'similar' => [
				'label' => $similar['label'], 'freeCount' => count($similar['free']), 'avgKvm' => $similar['avgKvm'],
				'minPrice' => $similar['minPrice'], 'maxPrice' => $similar['maxPrice'], 'note' => $similar['note'],
			],
		];
	}

	/** „არსებული გაყიდვის პირობები" - ტექსტი */
	public static function currentTermsText(array $snap)
	{
		$p = $snap['property'];
		$pay = $snap['payments'];
		$parts = ['ხელშეკრულების ფასი ' . self::money($p['contractPrice']) . ($p['kvmPrice'] > 0 ? ' (კვ.მ ' . self::money($p['kvmPrice']) . ')' : '')];
		if ($p['contractDate'] !== '')
		{
			$parts[] = 'თარიღი ' . $p['contractDate'];
		}
		if ($pay['hasSchedule'])
		{
			if ($pay['scheduleType'] !== '')
			{
				$parts[] = 'გრაფიკი: ' . $pay['scheduleType'];
			}
			$parts[] = 'გრაფიკის ჯამი ' . self::money($pay['total']) . ', დარჩენილი ' . self::money($pay['remaining'])
				. ', დაფარული ' . $pay['paidRows'] . '/' . $pay['rowsCount']
				. ($pay['overdue'] > 0.004 ? ', ვადაგადაცილებული ' . self::money($pay['overdue']) : '');
		}
		else
		{
			$parts[] = 'განვადების გრაფიკი არ არის';
		}
		if ($pay['restructurings'] > 0)
		{
			$parts[] = 'რესტრუქტურიზაცია ' . $pay['restructurings'] . '-ჯერ';
		}

		return implode('; ', $parts);
	}

	/** „ახალი გაყიდვის პირობა" - ტექსტი */
	public static function newTermsText(array $terms)
	{
		$head = trim((string)($terms['type'] ?? ''));
		if ((int)($terms['months'] ?? 0) > 0)
		{
			$head .= ($head !== '' ? ', ' : '') . (int)$terms['months'] . ' თვე';
		}
		$text = trim((string)($terms['text'] ?? ''));

		return trim($head . ($head !== '' && $text !== '' ? ' - ' : '') . $text);
	}

	/**
	 * ჩასათვლელი თანხა ვარიანტით.
	 * @param array $pay paymentsInfo
	 */
	public static function creditAmount($type, $customAmount, array $pay)
	{
		switch ((string)$type)
		{
			case 'principal':
				return round((float)$pay['paidPrincipal'], 2);
			case 'interest':
				return round((float)$pay['paidInterest'], 2);
			case 'custom':
				return round(max(0.0, (float)$customAmount), 2);
			default:
				return round((float)$pay['paid'], 2);
		}
	}

	/**
	 * მოგება / წაგება.
	 * კომპანია უბრუნებს ძველ პროდუქტს (შეუძლია გაყიდოს მიმდინარე ფასად) და ყიდის ახალს:
	 *   ძველი პროდუქტის გადაფასება = ძველის მიმდინარე ფასი - ხელშეკრულების ფასი (პროდუქტი გაძვირდა -> მოგება);
	 *   ახალი პროდუქტის ფასდაკლება = ახალი ფასი - ახალი პროდუქტის საწყისი ფასი (იაფად მიყიდვა -> წაგება);
	 *   შეკავებული თანხა = გადახდილი - ჩათვლილი (ჯარიმა, მენეჯმენტის გადაწყვეტილებით);
	 *   შედეგი = გადაფასება + ფასდაკლება + შეკავებული. თუ შედეგი 0-ია: ძვირ პროდუქტზე გადასვლა (დამატებითი გაყიდვა) -
	 *   მომგებიანი, იაფზე - წამგებიანი.
	 * @param array $old snapshot['property'] + currentPrice
	 * @param array $new productInfo + price
	 * @param array $pay paymentsInfo
	 * @param float|null $credited null - მენეჯმენტს ჯერ არ გადაუწყვეტია (ითვლება სრული თანხა)
	 */
	public static function calculate(array $old, array $new, array $pay, $credited = null)
	{
		$oldPrice = round((float)$old['contractPrice'], 2);
		$oldArea = (float)$old['totalArea'];
		$oldKvm = $oldArea > 0 && $oldPrice > 0 ? round($oldPrice / $oldArea, 2) : round((float)$old['kvmPrice'], 2);
		$oldCurrent = round((float)($old['currentPrice'] ?? 0), 2);
		if ($oldCurrent <= 0)
		{
			$oldCurrent = round((float)($old['catalogPrice'] ?? 0), 2);
		}
		$oldCurrentKvm = $oldArea > 0 && $oldCurrent > 0 ? round($oldCurrent / $oldArea, 2) : 0.0;
		$newList = round((float)$new['catalogPrice'], 2);
		$newPrice = round((float)($new['price'] ?? 0), 2);
		if ($newPrice <= 0)
		{
			$newPrice = $newList;
		}
		$newArea = (float)$new['totalArea'];
		$newKvm = $newArea > 0 && $newPrice > 0 ? round($newPrice / $newArea, 2) : 0.0;
		$paid = round((float)$pay['paid'], 2);
		$creditKnown = $credited !== null;
		$credit = $creditKnown ? round((float)$credited, 2) : $paid;

		$priceDiff = round($newPrice - $oldPrice, 2);
		$areaDiff = round($newArea - $oldArea, 2);
		$kvmDiff = round($newKvm - $oldKvm, 2);
		$appreciation = $oldCurrent > 0 ? round($oldCurrent - $oldPrice, 2) : 0.0;
		$newDiscount = $newList > 0 ? round($newPrice - $newList, 2) : 0.0;
		$retained = round($paid - $credit, 2);
		$result = round($appreciation + $newDiscount + $retained, 2);

		if ($result > 0.5)
		{
			$verdict = 'profit';
		}
		elseif ($result < -0.5)
		{
			$verdict = 'loss';
		}
		else
		{
			$verdict = $priceDiff > 0.5 ? 'profit' : ($priceDiff < -0.5 ? 'loss' : 'neutral');
		}
		$labels = ['profit' => 'მომგებიანი', 'loss' => 'წამგებიანი', 'neutral' => 'ნეიტრალური'];

		$lines = [];
		$bigger = $areaDiff > 0.004;
		$smaller = $areaDiff < -0.004;
		$pricier = $priceDiff > 0.5;
		$cheaper = $priceDiff < -0.5;
		$move = ($bigger ? 'უფრო დიდ' : ($smaller ? 'უფრო პატარა' : 'იგივე ფართის'))
			. ($pricier ? ' და ძვირ' : ($cheaper ? ' და იაფ' : ', იგივე ფასის'));
		$lines[] = 'კლიენტი გადადის ' . $move . ' ქონებაზე: ფართი ' . self::signedNum($areaDiff) . ' მ², ფასი ' . self::signedMoney($priceDiff)
			. ($pricier ? ' (დამატებითი გაყიდვა)' : ($cheaper ? ' (ხელშეკრულების ღირებულება მცირდება)' : ''))
			. ($oldKvm > 0 && $newKvm > 0 ? ', კვ.მ ' . self::money($oldKvm) . ' -> ' . self::money($newKvm) : '') . '.';
		if ($oldCurrent > 0)
		{
			$lines[] = 'ძველი პროდუქტი ახლა ღირს ' . self::money($oldCurrent) . ($oldCurrentKvm > 0 ? ' (კვ.მ ' . self::money($oldCurrentKvm) . ')' : '')
				. ', კლიენტმა იყიდა ' . self::money($oldPrice) . ' - გადაფასება ' . self::signedMoney($appreciation) . '.';
		}
		else
		{
			$lines[] = 'ძველი პროდუქტის მიმდინარე ფასი უცნობია - გადაფასება არ ითვლება.';
		}
		if ($newList > 0)
		{
			$lines[] = abs($newDiscount) < 0.5 ? 'ახალი პროდუქტი იყიდება საწყის ფასად (' . self::money($newList) . ').'
				: ('ახალი პროდუქტის ფასი საწყის ფასთან (' . self::money($newList) . '): ' . self::signedMoney($newDiscount) . ($newDiscount < 0 ? ' (ფასდაკლება)' : '') . '.');
		}
		if ($paid > 0.004)
		{
			$lines[] = $creditKnown
				? 'ჩაითვლება ' . self::money($credit) . ' გადახდილი ' . self::money($paid) . '-დან' . ($retained > 0.004 ? ' - შეკავებული (ჯარიმა) ' . self::money($retained) : ($retained < -0.004 ? ' - გადახდილზე მეტი ' . self::money(-$retained) : '')) . '.'
				: 'გადახდილი ' . self::money($paid) . ' - ჩასათვლელ თანხას ადგენს მენეჯმენტი (გამოთვლაში - სრული თანხა).';
		}
		$tie = abs($result) <= 0.5 && $verdict !== 'neutral'
			? ($pricier ? ' (ფინანსურად ნეიტრალური, მაგრამ დამატებითი გაყიდვაა ' . self::signedMoney($priceDiff) . ')' : ' (ფინანსურად ნეიტრალური, მაგრამ ხელშეკრულების ღირებულება მცირდება ' . self::signedMoney($priceDiff) . ')')
			: '';
		$lines[] = 'შედეგი: ' . self::signedMoney($result) . ' - ' . $labels[$verdict] . $tie . '.';

		return [
			'oldPrice' => $oldPrice, 'oldArea' => $oldArea, 'oldKvm' => $oldKvm,
			'oldCurrent' => $oldCurrent, 'oldCurrentKvm' => $oldCurrentKvm, 'oldCatalog' => round((float)($old['catalogPrice'] ?? 0), 2),
			'newList' => $newList, 'newPrice' => $newPrice, 'newArea' => $newArea, 'newKvm' => $newKvm, 'newListKvm' => round((float)$new['catalogKvm'], 2),
			'priceDiff' => $priceDiff, 'areaDiff' => $areaDiff, 'kvmDiff' => $kvmDiff,
			'appreciation' => $appreciation, 'newDiscount' => $newDiscount,
			'paid' => $paid, 'paidPrincipal' => round((float)$pay['paidPrincipal'], 2), 'paidInterest' => round((float)$pay['paidInterest'], 2),
			'credited' => $credit, 'creditKnown' => $creditKnown, 'retained' => $retained,
			'clientPays' => round($newPrice - $credit, 2),
			'result' => $result, 'verdict' => $verdict, 'verdictLabel' => $labels[$verdict],
			'lines' => $lines,
		];
	}

	public static function calcText(array $c)
	{
		return implode("\n", $c['lines']);
	}

	/**
	 * ფორმის „გამოთვლა" და გაგზავნა: შეყვანილი მონაცემების შემოწმება + გამოთვლა.
	 * @return array ['error' => '', 'snap', 'old', 'new', 'newProduct', 'calc', 'terms']
	 */
	public static function prepare($dealId, array $input)
	{
		$out = ['error' => ''];
		$ctx = self::context($dealId, true);
		if ($ctx['error'] !== '')
		{
			return ['error' => $ctx['error']];
		}
		$snap = self::snapshot($ctx);
		$productId = (int)($input['newProductId'] ?? 0);
		if ($productId <= 0)
		{
			return ['error' => 'აირჩიეთ ახალი ქონება.'];
		}
		if (in_array($productId, array_column($ctx['products'], 'id'), true))
		{
			return ['error' => 'ახალი ქონება იგივეა, რაც არსებული.'];
		}
		$product = self::product($productId);
		// სატესტო დილზე შეიძლება არააქტიური (სატესტო) პროდუქტი - რომ ტესტი კატალოგში/საიტზე არ გამოჩნდეს
		if (!$product || (!$product['active'] && !self::isTestDeal($ctx['saleId'])))
		{
			return ['error' => 'არჩეული ქონება ვერ მოიძებნა.'];
		}
		if ($product['status'] !== self::FREE_STATUS)
		{
			return ['error' => 'არჩეული ქონება (' . \ContractCancel::propertyText(self::productInfo($product)) . ') აღარ არის თავისუფალი (სტატუსი: ' . ($product['status'] !== '' ? $product['status'] : '-') . ').'];
		}
		$new = self::productInfo($product);
		$newPrice = round(self::num($input['newPrice'] ?? 0), 2);
		$new['price'] = $newPrice > 0 ? $newPrice : $new['catalogPrice'];
		if ($new['price'] <= 0)
		{
			return ['error' => 'მიუთითეთ ახალი ქონების ფასი.'];
		}
		$old = $snap['property'];
		$current = round(self::num($input['oldCurrentPrice'] ?? 0), 2);
		$old['currentPrice'] = $current > 0 ? $current : ($old['currentEstimate'] > 0 ? $old['currentEstimate'] : $old['catalogPrice']);
		$terms = [
			'type' => self::cleanText($input['termsType'] ?? '', 200),
			'months' => max(0, min(600, (int)($input['termsMonths'] ?? 0))),
			'text' => self::cleanText($input['termsText'] ?? '', 3000),
		];
		$out['snap'] = $snap;
		$out['ctx'] = $ctx;
		$out['old'] = $old;
		$out['new'] = $new;
		$out['newProduct'] = $product;
		$out['terms'] = $terms;
		$out['calc'] = self::calculate($old, $new, $snap['payments']);

		return $out;
	}

	/** მოთხოვნის მოკლე ტექსტი (BP-ის დავალება, ელფოსტა, სიის ველი) */
	public static function infoText($requestId, array $snap, array $old, array $new, array $calc, array $terms, $reason, $comment, $filesCount, $userId)
	{
		$pay = $snap['payments'];
		$lines = [
			'გადაცვლის მოთხოვნა' . ($requestId ? ' #' . (int)$requestId : '') . ' - გაყიდული დილი #' . $snap['saleId'] . ' - ' . ($snap['client'] !== '' ? $snap['client'] : '-'),
			'',
			'არსებული ქონება: ' . \ContractCancel::propertyText($old),
			'  ფართი: ' . \ContractCancel::areaText($old),
			'  ხელშეკრულების ფასი: ' . self::money($calc['oldPrice']) . ($calc['oldKvm'] > 0 ? ' (კვ.მ ' . self::money($calc['oldKvm']) . ')' : '')
				. ($old['contractDate'] !== '' ? ', თარიღი ' . $old['contractDate'] : ''),
			'  მიმდინარე ფასი: ' . ($calc['oldCurrent'] > 0 ? self::money($calc['oldCurrent']) . ($calc['oldCurrentKvm'] > 0 ? ' (კვ.მ ' . self::money($calc['oldCurrentKvm']) . ')' : '') : '-')
				. ($calc['oldCatalog'] > 0 && abs($calc['oldCatalog'] - $calc['oldCurrent']) > 0.5 ? ', საწყისი ფასი ' . self::money($calc['oldCatalog']) : ''),
			'ახალი ქონება: ' . \ContractCancel::propertyText($new),
			'  ფართი: ' . \ContractCancel::areaText($new),
			'  ახალი ფასი: ' . self::money($calc['newPrice']) . ($calc['newKvm'] > 0 ? ' (კვ.მ ' . self::money($calc['newKvm']) . ')' : '')
				. ($calc['newList'] > 0 ? ', საწყისი ფასი ' . self::money($calc['newList']) : ''),
			'სხვაობა ფასში: ' . self::signedMoney($calc['priceDiff']) . ', ფართში: ' . self::signedNum($calc['areaDiff']) . ' მ²',
			'',
			'არსებული გაყიდვის პირობები: ' . self::currentTermsText($snap),
			'ახალი გაყიდვის პირობა: ' . (self::newTermsText($terms) !== '' ? self::newTermsText($terms) : '-'),
			'გადახდილი: ' . \ContractCancel::paidText($pay),
			'ახალ პროდუქტზე დარჩენილი (სრული ჩათვლისას): ' . self::money($calc['clientPays']),
			'',
			'მოგება / წაგება: ' . $calc['verdictLabel'] . ' (' . self::signedMoney($calc['result']) . ')',
		];
		foreach ($calc['lines'] as $line)
		{
			$lines[] = '  - ' . $line;
		}
		$lines[] = '';
		$lines[] = 'გადაცვლის მიზეზი: ' . $reason;
		$lines[] = 'კომენტარი: ' . ($comment !== '' ? $comment : '-');
		$lines[] = 'დოკუმენტები: ' . ($filesCount > 0 ? $filesCount . ' ფაილი (იხ. მოთხოვნაში)' : 'არ არის');
		$lines[] = 'ინიციატორი: ' . self::userName($userId) . ', ' . date('d/m/Y H:i');

		return implode("\n", $lines);
	}

	// ================================================================ requests

	/** განსახილველი მოთხოვნა ამ დილზე */
	public static function pendingRequestId($saleId, array $statuses = null)
	{
		$iblockId = self::iblockId();
		if (!$iblockId || (int)$saleId <= 0)
		{
			return 0;
		}
		$row = \CIBlockElement::GetList(['ID' => 'DESC'], [
			'IBLOCK_ID' => $iblockId,
			'PROPERTY_DEAL_ID' => (int)$saleId,
			'PROPERTY_STATUS' => $statuses ?: [self::STATUS_STAGE1, self::STATUS_STAGE2],
			'CHECK_PERMISSIONS' => 'N',
		], false, ['nTopCount' => 1], ['ID'])->Fetch();

		return $row ? (int)$row['ID'] : 0;
	}

	/** სხვა პროცესები ამ დილზე (ხელშეკრულების გაუქმება, რესტრუქტურიზაცია) - ერთდროულად არ შეიძლება */
	private static function otherProcessError($saleId)
	{
		if (class_exists('ContractCancel') && ($id = \ContractCancel::pendingRequestId($saleId)))
		{
			return 'ამ დილზე განხილვაშია ხელშეკრულების გაუქმების მოთხოვნა #' . $id . ' - გადაცვლა მის დასრულებამდე შეუძლებელია.';
		}
		if (class_exists('Restructuring') && method_exists('Restructuring', 'pendingRequestId') && ($id = \Restructuring::pendingRequestId($saleId)))
		{
			return 'ამ დილზე განხილვაშია რესტრუქტურიზაციის მოთხოვნა #' . $id . ' - გადაცვლა მის დასრულებამდე შეუძლებელია.';
		}

		return '';
	}

	/** ფორმის გახსნა შეიძლება? შეცდომის ტექსტი ან '' */
	public static function openError(array $ctx, $userId)
	{
		if (!self::iblockId())
		{
			return 'გადაცვლის სია არ არის შექმნილი.';
		}
		if ($ctx['error'] !== '')
		{
			return $ctx['error'];
		}
		if (!self::canInitiate($userId))
		{
			return 'გადაცვლის დაწყების უფლება არ გაქვთ.';
		}
		$pending = self::pendingRequestId($ctx['saleId']);
		if ($pending)
		{
			return 'ამ დილზე უკვე არის განსახილველი გადაცვლის მოთხოვნა #' . $pending . '.';
		}

		return self::otherProcessError($ctx['saleId']);
	}

	/**
	 * ფორმის მონაცემების შემოწმება + გამოთვლა (ეტაპი 1 და გაგზავნა).
	 * @return array ['error', 'ctx', 'prep', 'reason', 'comment']
	 */
	private static function checkInput($dealId, array $input)
	{
		$prep = self::prepare($dealId, $input);
		if ($prep['error'] !== '')
		{
			return ['error' => $prep['error']];
		}
		$reason = self::cleanText($input['reason'] ?? '', 2000);
		$comment = self::cleanText($input['comment'] ?? '', 5000);
		if ($reason === '')
		{
			return ['error' => 'შეავსეთ გადაცვლის მიზეზი.'];
		}
		if ($prep['terms']['type'] === '')
		{
			return ['error' => 'აირჩიეთ გადახდის ტიპი.'];
		}
		if ($prep['terms']['type'] === 'სხვა' && $prep['terms']['text'] === '')
		{
			return ['error' => 'გადახდის ტიპად „სხვა" არის არჩეული - შეავსეთ დამატებითი აღწერა.'];
		}

		return ['error' => '', 'ctx' => $prep['ctx'], 'prep' => $prep, 'reason' => $reason, 'comment' => $comment];
	}

	/** ფორმის ველები, რომლებიც „მომზადების" ჩანაწერში ინახება (ხელახლა გახსნისას ფორმა ივსება) */
	private static function cleanInput(array $input)
	{
		return [
			'newProductId' => (int)($input['newProductId'] ?? 0),
			'newPrice' => (string)round(self::num($input['newPrice'] ?? 0), 2),
			'oldCurrentPrice' => (string)round(self::num($input['oldCurrentPrice'] ?? 0), 2),
			'termsType' => self::cleanText($input['termsType'] ?? '', 200),
			'termsMonths' => (string)max(0, min(600, (int)($input['termsMonths'] ?? 0))),
			'termsText' => self::cleanText($input['termsText'] ?? '', 3000),
			'reason' => self::cleanText($input['reason'] ?? '', 2000),
			'comment' => self::cleanText($input['comment'] ?? '', 5000),
		];
	}

	/** მოთხოვნის თვისებები (ეტაპი 1 და გაგზავნისას განახლება) */
	private static function requestProps(array $ctx, array $prep, $reason, $comment, $userId, $status, array $flow, array $history)
	{
		$snap = $prep['snap'];
		$old = $prep['old'];
		$new = $prep['new'];
		$calc = $prep['calc'];
		$terms = $prep['terms'];
		$data = $snap + ['old' => $old, 'new' => $new, 'terms' => $terms, 'calc' => $calc, 'flow' => $flow];

		return [
			'DEAL' => $ctx['saleId'],
			'DEAL_ID' => $ctx['saleId'],
			'AS_DEAL_ID' => $ctx['asId'],
			'CONTACT_IDS' => implode(',', $ctx['contacts']),
			'OLD_PRODUCT_IDS' => implode(',', array_column($ctx['products'], 'id')),
			'NEW_PRODUCT_ID' => $new['productId'],
			'STATUS' => $status,
			'OLD_PROPERTY' => \ContractCancel::propertyText($old),
			'NEW_PROPERTY' => \ContractCancel::propertyText($new),
			'OLD_PRICE' => $calc['oldPrice'],
			'OLD_CURRENT_PRICE' => $calc['oldCurrent'],
			'NEW_PRICE' => $calc['newPrice'],
			'NEW_LIST_PRICE' => $calc['newList'],
			'PRICE_DIFF' => $calc['priceDiff'],
			'CURRENT_TERMS' => self::currentTermsText($snap),
			'NEW_TERMS' => self::newTermsText($terms),
			'PAID_AMOUNT' => $calc['paid'],
			'PAID_PRINCIPAL' => $calc['paidPrincipal'],
			'PAID_INTEREST' => $calc['paidInterest'],
			'RESULT_AMOUNT' => $calc['result'],
			'RESULT' => $calc['verdictLabel'],
			'REASON' => $reason,
			'COMMENT' => $comment,
			'REQUEST_DATE' => \ConvertTimeStamp(time(), 'FULL'),
			'INITIATOR' => (int)$userId,
			'DATA_JSON' => json_encode($data, JSON_UNESCAPED_UNICODE),
			'HISTORY_JSON' => json_encode($history, JSON_UNESCAPED_UNICODE),
		];
	}

	private static function requestName(array $ctx, array $prep, $draft)
	{
		return mb_substr('გადაცვლა' . ($draft ? ' (მომზადება)' : '') . ' - დილი #' . $ctx['saleId'] . ' - ' . \ContractCancel::propertyText($prep['old'])
			. ' -> ' . \ContractCancel::propertyText($prep['new']) . ($prep['snap']['client'] !== '' ? ' - ' . $prep['snap']['client'] : ''), 0, 250);
	}

	// ================================================================ 3 ეტაპი: ფორმა -> დოკუმენტი -> ხელმოწერილი დოკუმენტი + BP

	/** „მომზადების" ჩანაწერი ამ გაყიდული დილისთვის, ან null */
	public static function draftRecord($saleId)
	{
		$iblockId = self::iblockId();
		if (!$iblockId || (int)$saleId <= 0)
		{
			return null;
		}
		$ob = \CIBlockElement::GetList(['ID' => 'DESC'], [
			'IBLOCK_ID' => $iblockId,
			'PROPERTY_DEAL_ID' => (int)$saleId,
			'PROPERTY_STATUS' => self::STATUS_DRAFT,
			'CHECK_PERMISSIONS' => 'N',
		], false, ['nTopCount' => 1], ['ID', 'IBLOCK_ID', 'NAME', 'DATE_CREATE'])->GetNextElement();

		return $ob ? self::requestFromElement($ob) : null;
	}

	/**
	 * პროცესის მდგომარეობა („მომზადების" ჩანაწერში, ამიტომ პოპაპის დახურვის შემდეგაც ნარჩუნდება):
	 *  stage ''         - ეტაპი 1 (ფორმა)
	 *        'form'     - მოთხოვნა შენახულია -> ეტაპი 2
	 *        'document' - დოკუმენტი დაგენერირდა -> ეტაპი 3; ეტაპი 1 დაბლოკილია
	 */
	public static function flowState($saleId)
	{
		$st = ['stage' => '', 'recordId' => 0, 'input' => [], 'docs' => []];
		$draft = self::draftRecord($saleId);
		if (!$draft)
		{
			return $st;
		}
		$flow = (array)($draft['DATA']['flow'] ?? []);
		$st['stage'] = (string)($flow['stage'] ?? 'form');
		$st['recordId'] = (int)$draft['ID'];
		$st['input'] = (array)($flow['input'] ?? []);
		$st['docs'] = array_values((array)($flow['docs'] ?? []));

		return $st;
	}

	private static function updateFlow(array $draft, array $patch, array $props = [])
	{
		$data = (array)$draft['DATA'];
		$data['flow'] = array_merge((array)($data['flow'] ?? []), $patch);
		$props['DATA_JSON'] = json_encode($data, JSON_UNESCAPED_UNICODE);
		self::setProps($draft['ID'], $props);
	}

	/** ეტაპი 1: ფორმა -> „მომზადების" ჩანაწერი (BP ჯერ არ ეშვება, პროდუქტი ჯერ არ იჯავშნება) */
	public static function saveDraft($dealId, $userId, array $input)
	{
		$userId = (int)$userId;
		$ctx = self::context($dealId, true);
		$error = self::openError($ctx, $userId);
		if ($error !== '')
		{
			return ['ok' => false, 'error' => $error];
		}
		$st = self::flowState($ctx['saleId']);
		if ($st['stage'] === 'document')
		{
			return ['ok' => false, 'error' => 'დოკუმენტი უკვე დაგენერირდა - მოთხოვნის შეცვლა აღარ შეიძლება. ატვირთეთ ხელმოწერილი დოკუმენტი (ეტაპი 3).'];
		}
		$chk = self::checkInput($dealId, $input);
		if ($chk['error'] !== '')
		{
			return ['ok' => false, 'error' => $chk['error']];
		}
		$draft = $st['recordId'] ? self::getRequest($st['recordId']) : null;
		$history = $draft ? $draft['HISTORY'] : [];
		$history[] = self::historyEntry($draft ? 'მოთხოვნა განახლდა (მომზადება)' : 'მოთხოვნა შეიქმნა (მომზადება) - ელოდება დოკუმენტს', $userId, '');
		$props = self::requestProps($ctx, $chk['prep'], $chk['reason'], $chk['comment'], $userId, self::STATUS_DRAFT,
			['stage' => 'form', 'docs' => [], 'input' => self::cleanInput($input)], $history);
		$name = self::requestName($ctx, $chk['prep'], true);
		$el = new \CIBlockElement();
		self::$internalWrite = true;
		if ($draft)
		{
			$el->Update($draft['ID'], ['NAME' => $name, 'MODIFIED_BY' => $userId]);
			\CIBlockElement::SetPropertyValuesEx($draft['ID'], self::iblockId(), $props);
			$id = (int)$draft['ID'];
		}
		else
		{
			$id = (int)$el->Add([
				'IBLOCK_ID' => self::iblockId(),
				'NAME' => $name,
				'ACTIVE' => 'Y',
				'CREATED_BY' => $userId,
				'MODIFIED_BY' => $userId,
				'PROPERTY_VALUES' => $props,
			], false, false);
		}
		self::$internalWrite = false;
		if (!$id)
		{
			return ['ok' => false, 'error' => 'მოთხოვნის შენახვა ვერ მოხერხდა: ' . $el->LAST_ERROR];
		}
		self::log("draft $id saved for deal {$ctx['saleId']} by $userId");

		return ['ok' => true, 'id' => $id];
	}

	/**
	 * ეტაპი 2: შაბლონები - Disk-ის საქაღალდის (DOC_FOLDER) ყველა .docx ფაილი.
	 * group = პროექტი სახელიდან (SALE$GEO$DIGHOMI$ბინა$სახელი.docx), სხვა სახელით - „სხვა".
	 */
	public static function docTemplates()
	{
		if (!function_exists('cc_parseDocMeta'))
		{
			require_once Application::getDocumentRoot() . '/custom/ownerchange/lib_docgen.php';
		}
		$res = Application::getConnection()->query('SELECT ID, NAME, FILE_ID FROM b_disk_object WHERE PARENT_ID = ' . (int)self::DOC_FOLDER
			. ' AND TYPE = 3 AND (DELETED_TYPE = 0 OR DELETED_TYPE IS NULL) AND FILE_ID > 0');
		$out = [];
		while ($row = $res->fetch())
		{
			$name = (string)$row['NAME'];
			if (!preg_match('/\.docx$/iu', $name))
			{
				continue;
			}
			$meta = cc_parseDocMeta($name);
			if ($meta)
			{
				$meta['group'] = trim((string)$meta['project']) !== '' ? (string)$meta['project'] : 'სხვა';
				$meta['info'] = implode(', ', array_filter([(string)$meta['product_type'], (string)$meta['lang_raw'], (string)$meta['sale_type']], 'strlen'));
			}
			else
			{
				$meta = ['display_name' => $name, 'filter_langs' => [], 'group' => 'სხვა', 'info' => ''];
			}
			$meta['ID'] = (int)$row['ID'];
			$meta['FILE_ID'] = (int)$row['FILE_ID'];
			$meta['display_name'] = trim(preg_replace('/\.docx$/iu', '', (string)$meta['display_name']));
			$out[] = $meta;
		}
		usort($out, function ($a, $b) {
			$ga = $a['group'] === 'სხვა' ? 1 : 0;
			$gb = $b['group'] === 'სხვა' ? 1 : 0;

			return [$ga, $a['group'], $a['display_name'], $a['info']] <=> [$gb, $b['group'], $b['display_name'], $b['info']];
		});

		return $out;
	}

	/** ეტაპი 2: დაგენერირებული ფაილი -> „მომზადების" ჩანაწერში; stage „document" (ეტაპი 1 იბლოკება) */
	public static function rememberDoc($saleId, $fileId, $name)
	{
		$draft = self::draftRecord($saleId);
		if (!$draft)
		{
			return;
		}
		$docs = array_values((array)($draft['DATA']['flow']['docs'] ?? []));
		$docs[] = ['fileId' => (int)$fileId, 'name' => (string)$name, 'at' => date('d/m/Y H:i')];
		$props = [];
		$fileArr = \CFile::MakeFileArray((int)$fileId);
		if ($fileArr && self::hasProperty('DOCUMENT'))
		{
			$fileArr['name'] = (string)$name;
			$fileArr['MODULE_ID'] = 'iblock';
			$props['DOCUMENT'] = ['VALUE' => $fileArr];
		}
		self::updateFlow($draft, ['docs' => $docs, 'stage' => 'document'], $props);
	}

	public static function docName($saleId, $fileId)
	{
		foreach (self::flowState($saleId)['docs'] as $doc)
		{
			if ((int)$fileId > 0 && (int)$doc['fileId'] === (int)$fileId)
			{
				return (string)$doc['name'];
			}
		}

		return '';
	}

	private static function hasProperty($code)
	{
		static $cache = [];
		if (!isset($cache[$code]))
		{
			$cache[$code] = (bool)\CIBlockProperty::GetList([], ['IBLOCK_ID' => self::iblockId(), 'CODE' => $code])->Fetch();
		}

		return $cache[$code];
	}

	/**
	 * ეტაპი 3: ხელმოწერილი დოკუმენტი -> მოთხოვნა (I ეტაპი), ახალი პროდუქტი იჯავშნება, ეშვება BP (პარამეტრი BP_DOC_PARAM = ფაილი).
	 * @param array $file $_FILES['signed']
	 */
	public static function submitSigned($dealId, $userId, array $file, $confirmed)
	{
		$userId = (int)$userId;
		$ctx = self::context($dealId, true);
		$error = self::openError($ctx, $userId);
		if ($error !== '')
		{
			return ['ok' => false, 'error' => $error];
		}
		$st = self::flowState($ctx['saleId']);
		if ($st['stage'] !== 'document')
		{
			return ['ok' => false, 'error' => 'ჯერ დააგენერირეთ და ჩამოტვირთეთ დოკუმენტი (ეტაპი 2).'];
		}
		if (!$confirmed)
		{
			return ['ok' => false, 'error' => 'დაადასტურეთ, რომ ატვირთული დოკუმენტი ხელმოწერილია.'];
		}
		$err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
		if ($err === UPLOAD_ERR_NO_FILE || empty($file['tmp_name']))
		{
			return ['ok' => false, 'error' => 'ატვირთეთ ხელმოწერილი დოკუმენტი.'];
		}
		if ($err !== UPLOAD_ERR_OK)
		{
			return ['ok' => false, 'error' => 'ფაილი ვერ აიტვირთა (შეცდომა ' . $err . ').'];
		}
		if ((int)$file['size'] > self::MAX_FILE_SIZE)
		{
			return ['ok' => false, 'error' => 'ფაილი 25 MB-ზე დიდია.'];
		}
		$name = (string)$file['name'];
		if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::SIGNED_EXTENSIONS, true))
		{
			return ['ok' => false, 'error' => 'დაშვებულია მხოლოდ: ' . implode(', ', self::SIGNED_EXTENSIONS) . '.'];
		}
		// ფორმის მონაცემები თავიდან მოწმდება (ახალი პროდუქტი ისევ თავისუფალი უნდა იყოს, გადახდები - მიმდინარე)
		$chk = self::checkInput($dealId, $st['input']);
		if ($chk['error'] !== '')
		{
			return ['ok' => false, 'error' => $chk['error']];
		}
		$fileId = (int)\CFile::SaveFile([
			'name' => $name,
			'size' => (int)$file['size'],
			'tmp_name' => (string)$file['tmp_name'],
			'type' => (string)$file['type'],
			'MODULE_ID' => 'crm',
		], 'property_exchange');
		if ($fileId <= 0)
		{
			return ['ok' => false, 'error' => 'ფაილი ვერ შეინახა.'];
		}

		$prep = $chk['prep'];
		$reason = $chk['reason'];
		$comment = $chk['comment'];
		$id = (int)$st['recordId'];
		$draft = self::getRequest($id);
		$signed = ['fileId' => $fileId, 'name' => $name, 'at' => date('d/m/Y H:i')];
		$history = $draft['HISTORY'];
		$history[] = self::historyEntry('ატვირთა ხელმოწერილი დოკუმენტი, მოთხოვნა გაიგზავნა I ეტაპზე', $userId, $name);
		$props = self::requestProps($ctx, $prep, $reason, $comment, $userId, self::STATUS_STAGE1,
			['stage' => 'sent', 'docs' => $st['docs'], 'input' => $st['input'], 'signed' => $signed], $history);
		$fileArr = \CFile::MakeFileArray($fileId);
		if ($fileArr && self::hasProperty('SIGNED_DOC'))
		{
			$fileArr['name'] = $name;
			$fileArr['MODULE_ID'] = 'iblock';
			$props['SIGNED_DOC'] = ['VALUE' => $fileArr];
		}
		self::$internalWrite = true;
		(new \CIBlockElement())->Update($id, ['NAME' => self::requestName($ctx, $prep, false), 'MODIFIED_BY' => $userId]);
		\CIBlockElement::SetPropertyValuesEx($id, self::iblockId(), $props);
		self::$internalWrite = false;

		// ახალი პროდუქტი - დაჯავშნილი ამ მოთხოვნისთვის (სხვამ რომ ვერ აირჩიოს)
		$hold = self::holdProduct($prep['newProduct'], $ctx, $id);
		$info = self::infoText($id, $prep['snap'], $prep['old'], $prep['new'], $prep['calc'], $prep['terms'], $reason, $comment, 1, $userId);
		self::setProps($id, ['INFO_TEXT' => $info, 'HOLD_JSON' => json_encode($hold, JSON_UNESCAPED_UNICODE)]);

		$wfError = '';
		$wfId = self::startWorkflow($id, $ctx, $prep['snap'], $prep['old'], $prep['new'], $prep['calc'], $userId, $info, $wfError, [self::BP_DOC_PARAM => $fileId]);
		if (!$wfId)
		{
			// უკან: „მომზადება", ეტაპი 3
			self::releaseProduct($id, $hold);
			$back = self::getRequest($id);
			$data = (array)$back['DATA'];
			$data['flow'] = ['stage' => 'document', 'docs' => $st['docs'], 'input' => $st['input']];
			self::setProps($id, ['STATUS' => self::STATUS_DRAFT, 'DATA_JSON' => json_encode($data, JSON_UNESCAPED_UNICODE)]);
			\CFile::Delete($fileId);
			self::log("request $id for deal {$ctx['saleId']}: BP failed: $wfError");

			return ['ok' => false, 'error' => 'დასადასტურებელი ბიზნეს პროცესი ვერ გაეშვა' . ($wfError !== '' ? ': ' . $wfError : '.')];
		}
		self::setProps($id, ['WORKFLOW_ID' => $wfId]);

		$calc = $prep['calc'];
		self::comment(self::dealIds($ctx['saleId'], $ctx['asId']), '[B]გადაცვლის მოთხოვნა #' . $id . '[/B]: ' . \ContractCancel::propertyText($prep['old'])
			. ' -> ' . \ContractCancel::propertyText($prep['new'])
			. "\nახალი ფასი: " . self::money($calc['newPrice']) . ' (სხვაობა ' . self::signedMoney($calc['priceDiff']) . ')'
			. "\nმოგება / წაგება: " . $calc['verdictLabel'] . ' (' . self::signedMoney($calc['result']) . ')'
			. "\nგადაცვლის მიზეზი: " . $reason
			. "\nხელმოწერილი დოკუმენტი: [URL=" . self::BASE_URL . \CFile::GetPath($fileId) . ']' . $name . '[/URL]'
			. "\nინიციატორი: " . self::userName($userId)
			. "\nგაიგზავნა I ეტაპზე (" . \ContractCancel::usersText(self::APPROVERS_1) . '); ახალი პროდუქტი დაჯავშნილია განხილვის დროს.'
			. "\n" . self::viewUrl($id), $userId);
		self::log("request $id sent by $userId (deal {$ctx['saleId']}, new product {$prep['new']['productId']}, result {$calc['result']}), signed file $fileId, wf $wfId");

		return ['ok' => true, 'id' => $id];
	}

	// ================================================================ new product hold (განხილვის დროს)

	/**
	 * ახალი პროდუქტი -> „დაჯავშნილი" (Owner Deal = გაყიდული დილი), რომ განხილვის დროს სხვამ ვერ აირჩიოს.
	 * პროდუქტი თავისუფალია (შემოწმებულია prepare-ში); უარყოფისას ისევ თავისუფლდება.
	 */
	private static function holdProduct(array $product, array $ctx, $requestId)
	{
		$hold = [
			'productId' => (int)$product['id'],
			'requestId' => (int)$requestId,
			'saleId' => (int)$ctx['saleId'],
			'before' => ['STATUS' => $product['status'], 'OWNER_DEAL' => $product['ownerDeal'], 'DEAL_RESPONSIBLE' => $product['dealResponsible'],
				'OWNER_PERSONAL_CONTACT' => $product['ownerContact']],
			'at' => date('d/m/Y H:i:s'),
		];
		\CIBlockElement::SetPropertyValuesEx($product['id'], self::PRODUCT_IBLOCK, [
			\ContractCancel::P_STATUS => self::RESERVED_STATUS,
			'OWNER_DEAL' => (string)(int)$ctx['saleId'],
			'DEAL_RESPONSIBLE' => (string)(int)($ctx['sale']['ASSIGNED_BY_ID'] ?? 0),
			'OWNER_PERSONAL_CONTACT' => (string)(int)($ctx['contacts'][0] ?? 0),
		]);
		self::log("request $requestId: product {$product['id']} held (reserved for deal {$ctx['saleId']})");

		return $hold;
	}

	/** ჯავშნის მოხსნა (უარყოფა / შეცდომა): მხოლოდ თუ პროდუქტი ისევ ამ მოთხოვნისთვისაა დაჯავშნილი */
	private static function releaseProduct($requestId, $hold)
	{
		if (!is_array($hold) || empty($hold['productId']))
		{
			return '';
		}
		$product = self::product($hold['productId']);
		if (!$product)
		{
			return '';
		}
		if ($product['status'] !== self::RESERVED_STATUS || (int)preg_replace('/\D/', '', $product['ownerDeal']) !== (int)$hold['saleId'])
		{
			self::log("request $requestId: product {$hold['productId']} not released - status {$product['status']}, owner {$product['ownerDeal']}");

			return 'ახალი პროდუქტი ჯავშნიდან არ მოიხსნა - მისი სტატუსი უკვე შეცვლილია (' . $product['status'] . ').';
		}
		\CIBlockElement::SetPropertyValuesEx($hold['productId'], self::PRODUCT_IBLOCK, [
			\ContractCancel::P_STATUS => self::FREE_STATUS,
			'OWNER_DEAL' => '',
			'DEAL_RESPONSIBLE' => '',
			'OWNER_PERSONAL_CONTACT' => '',
		]);
		self::log("request $requestId: product {$hold['productId']} released");

		return \ContractCancel::propertyText(self::productInfo($product)) . ' -> „' . self::FREE_STATUS . '"';
	}

	// ================================================================ BP

	private static function isTestDeal($saleId)
	{
		$ids = array_filter(array_map('intval', explode(',', (string)\COption::GetOptionString('crm', self::TEST_OPTION, ''))));

		return in_array((int)$saleId, $ids, true);
	}

	/** ['user_198', ...]; სატესტო დილზე - მხოლოდ ადმინი */
	private static function bpUsers(array $ids, $test)
	{
		$ids = $test ? [self::TEST_USER] : array_values(array_unique(array_filter(array_map('intval', $ids))));

		return array_map(function ($id) {
			return 'user_' . $id;
		}, $ids);
	}

	private static function bpErrors($errors)
	{
		$msgs = [];
		foreach ((array)$errors as $e)
		{
			$msgs[] = is_array($e) ? ($e['message'] ?? json_encode($e, JSON_UNESCAPED_UNICODE)) : (string)$e;
		}

		return implode('; ', $msgs);
	}

	private static function startWorkflow($elementId, array $ctx, array $snap, array $old, array $new, array $calc, $userId, $info, &$error, array $extra = [])
	{
		$templateId = (int)\COption::GetOptionString('crm', self::BP_OPTION, '0');
		if ($templateId <= 0)
		{
			$error = 'BP შაბლონი არ არის მითითებული';

			return '';
		}
		if (!Loader::includeModule('bizproc') || !Loader::includeModule('lists'))
		{
			$error = 'bizproc/lists მოდული არ ჩაიტვირთა';

			return '';
		}
		$test = self::isTestDeal($ctx['saleId']);
		$notify = [];
		foreach (['sale', 'as'] as $key)
		{
			$assigned = $ctx[$key] ? (int)$ctx[$key]['ASSIGNED_BY_ID'] : 0;
			if ($assigned > 0 && $assigned !== (int)$userId)
			{
				$notify[] = $assigned;
			}
		}
		if (!$notify)
		{
			$notify[] = (int)$userId;
		}
		$pay = $snap['payments'];
		$errors = [];
		$wfId = \CBPDocument::StartWorkflow(
			$templateId,
			['lists', 'Bitrix\Lists\BizprocDocumentLists', $elementId],
			[
				'TargetUser' => 'user_' . (int)$userId,
				'requestId' => (string)$elementId,
				'dealId' => (string)$ctx['saleId'],
				'requestLink' => self::viewUrl($elementId),
				'dealLink' => self::BASE_URL . '/crm/deal/details/' . (int)$ctx['saleId'] . '/',
				'afterSaleDealLink' => $ctx['asId'] ? self::BASE_URL . '/crm/deal/details/' . (int)$ctx['asId'] . '/' : '-',
				'requestInfo' => $info,
				'clientName' => $snap['client'] !== '' ? $snap['client'] : '-',
				'oldProperty' => \ContractCancel::propertyText($old),
				'newProperty' => \ContractCancel::propertyText($new),
				'resultText' => $calc['verdictLabel'] . ' (' . self::signedMoney($calc['result']) . ')',
				'creditOptions' => 'სრული თანხა: ' . self::money($pay['paid']) . "\nმხოლოდ ძირი: " . self::money($pay['paidPrincipal'])
					. "\nმხოლოდ პროცენტი: " . self::money($pay['paidInterest']) . "\nსხვა თანხა: ჩაწერეთ ველში „თანხა (სხვა თანხისთვის)\"",
				'notifyUsers' => self::bpUsers($notify, $test),
				'approvers1' => self::bpUsers(self::APPROVERS_1, $test),
				'approvers2' => self::bpUsers(self::APPROVERS_2, $test),
				// ფასის გადამოწმება გადაცვლის შემდეგ - ძველი (გათავისუფლებული) პროდუქტი
				'priceCheckers' => self::bpUsers(self::PRICE_CHECKERS, $test),
				'productsLink' => \ContractCancel::PRODUCTS_URL,
				'productType' => ($old['productType'] ?? '') !== '' ? $old['productType'] : 'პროდუქტი',
				'block' => ($old['block'] ?? '') !== '' ? $old['block'] : '-',
				'floor' => ($old['floor'] ?? '') !== '' ? $old['floor'] : '-',
				'flat' => ($old['number'] ?? '') !== '' ? $old['number'] : '-',
			] + $extra,
			$errors
		);
		if (!$wfId)
		{
			$error = self::bpErrors($errors);

			return '';
		}

		return (string)$wfId;
	}

	private static function bpElementId($activity)
	{
		$docId = $activity->GetRootActivity()->GetDocumentId();

		return (int)(is_array($docId) ? end($docId) : $docId);
	}

	private static function bpUserId($value)
	{
		if (is_array($value))
		{
			$value = reset($value);
		}
		$id = (int)preg_replace('/\D/', '', (string)$value);
		if ($id <= 0)
		{
			global $USER;
			$id = is_object($USER) ? (int)$USER->GetID() : 0;
		}

		return $id;
	}

	private static function bpSet($root, $name, $value)
	{
		try
		{
			$root->SetVariable($name, $value);
		}
		catch (\Throwable $e)
		{
			self::log("BP variable $name: " . $e->getMessage());
		}
	}

	/** მოთხოვნის მიმდინარე გადახდები (გადახდილი შეიძლება გაიზარდოს მოთხოვნის შემდეგ) */
	private static function currentPayments(array $request)
	{
		return \ContractCancel::paymentsInfo((int)$request['DEAL_ID']);
	}

	/**
	 * I ეტაპის დასტური: PropertyExchange::bpFirstApproval($this).
	 * ცვლადები: decisionUser, decisionComment, creditType (full/principal/interest/custom), creditAmount.
	 * იწერება STAGE1_*, CREDIT_*, RETAINED, შედეგი ჩათვლით; ცვლადები stage1Info (BB) / stage1InfoText - II ეტაპისთვის.
	 */
	public static function bpFirstApproval($activity)
	{
		$root = $activity->GetRootActivity();
		$elementId = self::bpElementId($activity);
		$userId = self::bpUserId($root->GetVariable('decisionUser'));
		$comment = trim((string)$root->GetVariable('decisionComment'));
		$type = (string)$root->GetVariable('creditType');
		if (!isset(self::CREDIT_TYPES[$type]))
		{
			$type = 'full';
		}
		$custom = self::num($root->GetVariable('creditAmount'));
		$request = self::getRequest($elementId);
		if (!$request || $request['STATUS'] !== self::STATUS_STAGE1)
		{
			return;
		}
		$pay = self::currentPayments($request);
		$credited = self::creditAmount($type, $custom, $pay);
		$d = $request['DATA'];
		$calc = self::calculate($d['old'] ?? [], $d['new'] ?? [], $pay, $credited);
		self::setProps($elementId, [
			'STATUS' => self::STATUS_STAGE2,
			'STAGE1_APPROVER' => $userId,
			'STAGE1_DATE' => \ConvertTimeStamp(time(), 'FULL'),
			'STAGE1_COMMENT' => $comment,
			'CREDIT_TYPE' => self::CREDIT_TYPES[$type],
			'CREDIT_AMOUNT' => $credited,
			'RETAINED' => $calc['retained'],
			'RESULT_AMOUNT' => $calc['result'],
			'RESULT' => $calc['verdictLabel'],
			'CALC_JSON' => json_encode(['type' => $type, 'custom' => $custom, 'payments' => $pay, 'calc' => $calc], JSON_UNESCAPED_UNICODE),
		]);
		$creditText = self::CREDIT_TYPES[$type] . ': ' . self::money($credited) . ' (გადახდილი ' . self::money($pay['paid']) . ')'
			. ($calc['retained'] > 0.004 ? ', შეკავებული ' . self::money($calc['retained']) : '');
		self::addHistory($elementId, 'I ეტაპი დადასტურდა, ჩაითვლება ' . $creditText . ' - გაიგზავნა II ეტაპზე', $userId, $comment);
		$approvedBy = 'I ეტაპი დაადასტურა: ' . self::userName($userId) . ' (' . date('d/m/Y H:i') . ')';
		$resultLine = 'მოგება / წაგება ჩათვლით: ' . $calc['verdictLabel'] . ' (' . self::signedMoney($calc['result']) . ')';
		$commentLine = "\nკომენტარი: " . ($comment !== '' ? $comment : '-');
		self::bpSet($root, 'stage1Info', $approvedBy . "\n[B]ჩაითვლება: " . $creditText . '[/B]' . "\n[B]" . $resultLine . '[/B]' . $commentLine);
		self::bpSet($root, 'stage1InfoText', $approvedBy . "\nჩაითვლება: " . $creditText . "\n" . $resultLine . $commentLine);
		self::comment(self::dealIds($request['DEAL_ID'], $request['AS_DEAL_ID']), 'გადაცვლის მოთხოვნა #' . $elementId
			. ': I ეტაპი დადასტურდა (' . self::userName($userId) . ').'
			. "\n[B]ჩაითვლება: " . $creditText . '[/B]'
			. "\n" . $resultLine
			. ($comment !== '' ? "\nკომენტარი: " . $comment : '')
			. "\nგაიგზავნა II ეტაპზე (" . \ContractCancel::usersText(self::APPROVERS_2) . ')'
			. "\n" . self::viewUrl($elementId), $userId ?: 1);
		self::log("request $elementId stage 1 approved by $userId, credit $type = $credited");
	}

	/**
	 * II ეტაპი („დადასტურება") ან უარყოფა ნებისმიერ ეტაპზე: PropertyExchange::bpDecision($this, true|false).
	 * ცვლადები: decisionUser, decisionComment. შედეგი: decisionResult, exchangeDone (Y/N).
	 */
	public static function bpDecision($activity, $approved)
	{
		$root = $activity->GetRootActivity();
		$elementId = self::bpElementId($activity);
		$userId = self::bpUserId($root->GetVariable('decisionUser'));
		$comment = trim((string)$root->GetVariable('decisionComment'));
		$result = $approved ? self::approve($elementId, $userId, $comment) : self::reject($elementId, $userId, $comment);
		self::bpSet($root, 'decisionResult', $result['text']);
		self::bpSet($root, 'exchangeDone', !empty($result['done']) ? 'Y' : 'N');

		return $result['text'];
	}

	/**
	 * ფასის გადამოწმება (გადაცვლის შემდეგ, ძველი - გათავისუფლებული პროდუქტი): PropertyExchange::bpPriceCheck($this, true|false).
	 * როგორც ContractCancel::bpPriceCheck - იწერება ძველ დილებზე (თაიმლაინი) და მოთხოვნის ისტორიაში, პროდუქტის მიმდინარე ფასით.
	 */
	public static function bpPriceCheck($activity, $approved)
	{
		$root = $activity->GetRootActivity();
		$elementId = self::bpElementId($activity);
		$userId = self::bpUserId($root->GetVariable('decisionUser'));
		$comment = trim((string)$root->GetVariable('decisionComment'));
		$request = self::getRequest($elementId);
		if (!$request)
		{
			return;
		}
		$resultText = $approved ? self::PRICE_OK : self::PRICE_NO;
		self::setProps($elementId, [
			'PRICE_CHECK' => $resultText,
			'PRICE_CHECK_USER' => $userId,
			'PRICE_CHECK_DATE' => \ConvertTimeStamp(time(), 'FULL'),
			'PRICE_CHECK_COMMENT' => $comment,
		]);
		// გათავისუფლებული პროდუქტ(ებ)ი (APPLIED_JSON), თუ არ არის - მოთხოვნის ძველი პროდუქტები
		$productIds = array_column($request['APPLIED']['products'] ?? [], 'id');
		if (!$productIds)
		{
			$productIds = explode(',', (string)$request['OLD_PRODUCT_IDS']);
		}
		$prices = [];
		foreach (\ContractCancel::loadProducts($productIds) as $p)
		{
			$prices[] = trim($p['productType'] . ' #' . $p['number']) . ': ' . self::money($p['price'])
				. ($p['kvmPrice'] > 0 ? ' (კვ.მ ' . self::money($p['kvmPrice']) . ')' : '') . ', სტატუსი: ' . ($p['status'] !== '' ? $p['status'] : '-');
		}
		$priceText = $prices ? implode('; ', $prices) : '-';
		self::addHistory($elementId, 'ახალი ფასის გადამოწმება (ძველი პროდუქტი): ' . mb_strtolower($resultText) . ' (ფასი: ' . $priceText . ')', $userId, $comment);
		self::comment(self::dealIds($request['DEAL_ID'], $request['AS_DEAL_ID']), '[B]გადაცვლით გათავისუფლებული პროდუქტის ახალი ფასის გადამოწმება: ' . $resultText . '[/B]'
			. "\nგადაამოწმა: " . self::userName($userId)
			. "\nკომენტარი: " . ($comment !== '' ? $comment : '-')
			. "\nპროდუქტის ფასი ამ მომენტში: " . $priceText
			. "\nგადაცვლის მოთხოვნა #" . $elementId . ': ' . self::viewUrl($elementId), $userId ?: 1);
		self::log("request $elementId price check " . ($approved ? 'approved' : 'rejected') . " by $userId");
	}

	/** @return array ['text', 'done'] */
	public static function approve($elementId, $userId, $comment = '')
	{
		$request = self::getRequest($elementId);
		if (!$request)
		{
			return ['text' => 'მოთხოვნა #' . (int)$elementId . ' ვერ მოიძებნა.', 'done' => false];
		}
		if (!in_array($request['STATUS'], [self::STATUS_STAGE1, self::STATUS_STAGE2], true))
		{
			return ['text' => 'მოთხოვნა #' . (int)$elementId . ' უკვე განხილულია (' . $request['STATUS'] . ').', 'done' => false];
		}
		self::setProps($elementId, [
			'APPROVER' => $userId,
			'DECISION_DATE' => \ConvertTimeStamp(time(), 'FULL'),
			'DECISION_COMMENT' => $comment,
		]);
		self::addHistory($elementId, 'II ეტაპი დადასტურდა (საბოლოო)', $userId, $comment);
		$request = self::getRequest($elementId);
		$oldText = (string)$request['OLD_PROPERTY'];
		$newText = (string)$request['NEW_PROPERTY'];

		try
		{
			$applied = self::execute($request, $userId);
			self::setProps($elementId, [
				'STATUS' => self::STATUS_DONE,
				'EXCHANGE_DATE' => \ConvertTimeStamp(time(), 'FULL'),
				'PRICE_CHECK' => self::PRICE_WAITING,
				'CREDIT_AMOUNT' => $applied['credited'],
				'RETAINED' => $applied['retained'],
				'APPLIED_JSON' => json_encode($applied, JSON_UNESCAPED_UNICODE),
			]);
			$summary = self::appliedText($applied);
			self::addHistory($elementId, 'გადაცვლა შესრულდა: ' . $summary, 0, '');

			$creditLine = 'ჩათვლილი თანხა: ' . self::money($applied['credited']) . ' (' . ($request['CREDIT_TYPE'] !== '' ? $request['CREDIT_TYPE'] : 'სრული თანხა')
				. ', გადახდილი ' . self::money($applied['paid']) . ($applied['retained'] > 0.004 ? ', შეკავებული ' . self::money($applied['retained']) : '') . ')';
			$lines = [
				'[B]ქონება გადაიცვალა[/B]: ' . $oldText . ' -> ' . $newText,
				'ძველი ხელშეკრულების ფასი: ' . self::money($request['OLD_PRICE']) . ', ახალი ფასი: ' . self::money($request['NEW_PRICE'])
					. ' (სხვაობა ' . self::signedMoney($request['PRICE_DIFF']) . ')',
				$creditLine,
				'ახალი გაყიდვის პირობა: ' . ($request['NEW_TERMS'] !== '' ? $request['NEW_TERMS'] : '-'),
				'მოგება / წაგება: ' . $request['RESULT'] . ' (' . self::signedMoney($request['RESULT_AMOUNT']) . ')',
				'გადაცვლის მიზეზი: ' . $request['REASON'],
				'I ეტაპი: ' . self::userName($request['STAGE1_APPROVER']) . ($request['STAGE1_COMMENT'] !== '' ? ' - ' . $request['STAGE1_COMMENT'] : ''),
				'II ეტაპი: ' . self::userName($userId) . ($comment !== '' ? ' - ' . $comment : ''),
				$summary,
				'შემდეგი ნაბიჯი: ახალი გრაფიკი (კალკულატორი) და ხელშეკრულების განახლება',
				'ინიციატორი: ' . self::userName($request['INITIATOR']),
				'დეტალურად: ' . self::viewUrl($elementId),
			];
			$contacts = array_filter(array_map('intval', explode(',', (string)$request['CONTACT_IDS'])));
			self::comment(self::dealIds($request['DEAL_ID'], $request['AS_DEAL_ID']), implode("\n", $lines), $userId ?: 1, $contacts);
			self::log("request $elementId approved by $userId: $summary");

			return [
				'text' => 'ქონება გადაიცვალა (' . $oldText . ' -> ' . $newText . ') იმავე დილზე #' . (int)$request['DEAL_ID'] . ".\n" . $creditLine,
				'done' => true,
			];
		}
		catch (\Throwable $e)
		{
			self::setProps($elementId, ['STATUS' => self::STATUS_FAILED]);
			self::addHistory($elementId, 'შეცდომა: გადაცვლა ვერ შესრულდა', 0, $e->getMessage());
			self::comment(self::dealIds($request['DEAL_ID'], $request['AS_DEAL_ID']), 'გადაცვლის მოთხოვნა #' . $elementId
				. ' დადასტურდა (' . self::userName($userId) . '), მაგრამ გადაცვლა ვერ შესრულდა: ' . $e->getMessage()
				. "\nახალი პროდუქტი ისევ დაჯავშნილია მოთხოვნისთვის - საჭიროა ადმინისტრატორის ჩარევა."
				. "\n" . self::viewUrl($elementId), $userId ?: 1);
			self::log("request $elementId approve FAILED: " . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());

			return ['text' => 'მოთხოვნა #' . $elementId . ' დადასტურდა, მაგრამ გადაცვლა ვერ შესრულდა: ' . $e->getMessage(), 'done' => false];
		}
	}

	/** @return array ['text', 'done' => false] */
	public static function reject($elementId, $userId, $comment = '')
	{
		$request = self::getRequest($elementId);
		if (!$request)
		{
			return ['text' => 'მოთხოვნა #' . (int)$elementId . ' ვერ მოიძებნა.', 'done' => false];
		}
		if (!in_array($request['STATUS'], [self::STATUS_STAGE1, self::STATUS_STAGE2], true))
		{
			return ['text' => 'მოთხოვნა #' . (int)$elementId . ' უკვე განხილულია (' . $request['STATUS'] . ').', 'done' => false];
		}
		$stageText = $request['STATUS'] === self::STATUS_STAGE1 ? 'I ეტაპზე' : 'II ეტაპზე';
		self::setProps($elementId, [
			'STATUS' => self::STATUS_REJECTED,
			'APPROVER' => $userId,
			'DECISION_DATE' => \ConvertTimeStamp(time(), 'FULL'),
			'DECISION_COMMENT' => $comment,
		]);
		$released = self::releaseProduct($elementId, json_decode((string)$request['HOLD_JSON'], true));
		self::addHistory($elementId, 'უარყოფილია ' . $stageText . ($released !== '' ? '; ' . $released : ''), $userId, $comment);
		self::comment(self::dealIds($request['DEAL_ID'], $request['AS_DEAL_ID']), 'გადაცვლის მოთხოვნა #' . $elementId . ' უარყოფილია ' . $stageText
			. ' - ხელშეკრულება რჩება.'
			. "\nუარყო: " . self::userName($userId)
			. ($comment !== '' ? "\nკომენტარი: " . $comment : '')
			. ($released !== '' ? "\nახალი პროდუქტი: " . $released : '')
			. "\n" . self::viewUrl($elementId), $userId ?: 1);
		self::log("request $elementId rejected ($stageText) by $userId");

		return ['text' => 'მოთხოვნა #' . $elementId . ' უარყოფილია ' . $stageText . ' - ხელშეკრულება რჩება.', 'done' => false];
	}

	// ================================================================ execute

	/**
	 * გადაცვლა იმავე დილებზე, ერთ DB ტრანზაქციაში. @return array რა შეიცვალა (APPLIED_JSON - დასაბრუნებლად)
	 */
	public static function execute(array $request, $userId)
	{
		$saleId = (int)$request['DEAL_ID'];
		$dealSelect = array_merge(['ID', 'TITLE', 'STAGE_ID', 'CATEGORY_ID', 'ASSIGNED_BY_ID', 'OPPORTUNITY', 'CURRENCY_ID', self::UF_KVM_PRICE], array_keys(self::DEAL_PRODUCT_FIELDS));
		$sale = \CCrmDeal::GetListEx([], ['ID' => $saleId, 'CHECK_PERMISSIONS' => 'N'], false, false, $dealSelect)->Fetch();
		if (!$sale || (int)$sale['CATEGORY_ID'] !== self::SALE_CATEGORY)
		{
			throw new \RuntimeException('გაყიდული დილი #' . $saleId . ' ვერ მოიძებნა');
		}
		if ($sale['STAGE_ID'] !== self::SALE_STAGE)
		{
			throw new \RuntimeException('დილი #' . $saleId . ' აღარ არის „გაყიდული" სტადიაზე (ამჟამად: ' . \ContractCancel::stageName($sale['STAGE_ID'], self::SALE_CATEGORY) . ')');
		}
		$asId = (int)$request['AS_DEAL_ID'];
		$as = $asId > 0 ? \CCrmDeal::GetListEx([], ['ID' => $asId, 'CHECK_PERMISSIONS' => 'N'], false, false, $dealSelect)->Fetch() : null;
		if ($as && (int)$as['CATEGORY_ID'] !== self::AS_CATEGORY)
		{
			$as = null;
		}
		$newProductId = (int)$request['NEW_PRODUCT_ID'];
		$newProduct = self::product($newProductId);
		if (!$newProduct)
		{
			throw new \RuntimeException('ახალი ქონება (პროდუქტი #' . $newProductId . ') ვერ მოიძებნა');
		}
		$heldByUs = $newProduct['status'] === self::RESERVED_STATUS && (int)preg_replace('/\D/', '', $newProduct['ownerDeal']) === $saleId;
		if ($newProduct['status'] !== self::FREE_STATUS && !$heldByUs)
		{
			throw new \RuntimeException('ახალი ქონება აღარ არის თავისუფალი (სტატუსი: ' . $newProduct['status'] . ', Owner Deal: ' . ($newProduct['ownerDeal'] ?: '-') . ')');
		}
		$d = $request['DATA'];
		$newPrice = round((float)$request['NEW_PRICE'], 2);
		if ($newPrice <= 0)
		{
			$newPrice = round((float)($d['new']['price'] ?? 0), 2);
		}
		if ($newPrice <= 0)
		{
			throw new \RuntimeException('ახალი ფასი არ არის');
		}
		$contacts = \ContractCancel::dealContacts($saleId);
		// ახალი პროდუქტი განხილვისას ამ დილზეა დაჯავშნილი (OWNER_DEAL) - ძველ პროდუქტებში არ ითვლება
		$oldProducts = array_values(array_filter(\ContractCancel::dealProducts($saleId), function ($p) use ($newProductId) {
			return (int)$p['id'] !== $newProductId;
		}));
		$oldIds = array_column($oldProducts, 'id');
		$payBefore = \ContractCancel::paymentsInfo($saleId);
		$calcData = json_decode((string)($request['CALC_JSON'] ?? ''), true) ?: [];
		$creditType = (string)($calcData['type'] ?? 'full');
		$credited = self::creditAmount($creditType, $calcData['custom'] ?? 0, $payBefore);
		$responsible = (int)$sale['ASSIGNED_BY_ID'];

		// დილის ქონების ველები ახალი პროდუქტიდან
		$dealFields = [];
		foreach (self::DEAL_PRODUCT_FIELDS as $uf => $code)
		{
			$dealFields[$uf] = self::productRawProp($newProductId, $code);
		}
		$dealFields[self::UF_KVM_PRICE] = $newProduct['totalArea'] > 0 ? (string)round($newPrice / $newProduct['totalArea'], 2) : '';
		$newRow = [
			'PRODUCT_ID' => $newProductId,
			'PRODUCT_NAME' => (string)$newProduct['name'],
			'PRICE' => $newPrice,
			'PRICE_EXCLUSIVE' => $newPrice,
			'PRICE_NETTO' => $newPrice,
			'PRICE_BRUTTO' => $newPrice,
			'QUANTITY' => 1,
			'CUSTOMIZED' => 'Y',
			'MEASURE_CODE' => 796,
		];

		$applied = [
			'at' => date('d/m/Y H:i:s'),
			'saleId' => $saleId,
			'deals' => [],
			'products' => [],
			'skipped' => [],
			'newProduct' => [],
			'lists' => [],
			'paid' => round((float)$payBefore['paid'], 2),
			'credited' => $credited,
			'retained' => round((float)$payBefore['paid'] - $credited, 2),
			'creditType' => $creditType,
			'newPrice' => $newPrice,
		];
		$conn = Application::getConnection();
		$conn->startTransaction();
		try
		{
			// 1. დილები: ძველი პროდუქტის სტრიქონი -> ახალი (ახალი ფასით), თანხა, ქონების ველები. სტადია არ იცვლება.
			foreach ([$sale, $as] as $deal)
			{
				if (!$deal)
				{
					continue;
				}
				$id = (int)$deal['ID'];
				$rows = (array)\CCrmDeal::LoadProductRows($id);
				$keep = [];
				foreach ($rows as $r)
				{
					// სხვა (არა ამ ქონების) სტრიქონები რჩება
					if ((int)$r['PRODUCT_ID'] > 0 && !in_array((int)$r['PRODUCT_ID'], $oldIds, true) && (int)$r['PRODUCT_ID'] !== $newProductId)
					{
						$keep[] = $r;
					}
				}
				$isSale = $id === $saleId;
				$replace = $isSale || count($keep) !== count($rows);
				if ($replace && !\CCrmDeal::SaveProductRows($id, array_merge([$newRow], $keep), false, true, true))
				{
					throw new \RuntimeException('დილი #' . $id . ': პროდუქტის სტრიქონი ვერ შეიცვალა');
				}
				$before = ['OPPORTUNITY' => $deal['OPPORTUNITY']];
				foreach ($dealFields as $uf => $v)
				{
					$before[$uf] = $deal[$uf] ?? '';
				}
				$fields = $dealFields;
				if ($replace)
				{
					$keepSum = 0.0;
					foreach ($keep as $r)
					{
						$keepSum += (float)$r['PRICE'] * (float)$r['QUANTITY'];
					}
					$fields['OPPORTUNITY'] = round($newPrice + $keepSum, 2);
				}
				self::updateDeal($id, $fields, $userId);
				$applied['deals'][] = [
					'id' => $id,
					'category' => (int)$deal['CATEGORY_ID'],
					'stage' => $deal['STAGE_ID'],
					'rowsReplaced' => $replace,
					'before' => $before,
					'rows' => array_map(function ($r) {
						return ['PRODUCT_ID' => (int)$r['PRODUCT_ID'], 'PRODUCT_NAME' => (string)$r['PRODUCT_NAME'], 'PRICE' => (float)$r['PRICE'], 'QUANTITY' => (float)$r['QUANTITY']];
					}, $rows),
				];
			}

			// 2. ძველი პროდუქტ(ებ)ი -> NFS, მფლობელი იშლება
			foreach ($oldProducts as $p)
			{
				$owner = (int)preg_replace('/\D/', '', $p['ownerDeal']);
				if ($owner > 0 && $owner !== $saleId)
				{
					$applied['skipped'][] = ['id' => $p['id'], 'ownerDeal' => $owner];
					continue;
				}
				\CIBlockElement::SetPropertyValuesEx($p['id'], self::PRODUCT_IBLOCK, [
					\ContractCancel::P_STATUS => self::OLD_PRODUCT_STATUS,
					'OWNER_DEAL' => '',
					'DEAL_RESPONSIBLE' => '',
					'OWNER_PERSONAL_CONTACT' => '',
					\ContractCancel::P_OWNER_DEAL_2 => '',
					\ContractCancel::P_OWNER_CONTACT_2 => '',
					'QUEUE' => str_replace('|' . $saleId, '', (string)$p['queue']),
				]);
				$applied['products'][] = [
					'id' => $p['id'],
					'label' => trim($p['productType'] . ' #' . $p['number']) . ($p['block'] !== '' ? ', ბლოკი ' . $p['block'] : ''),
					'before' => [
						\ContractCancel::P_STATUS => $p['status'], 'OWNER_DEAL' => $p['ownerDeal'], 'DEAL_RESPONSIBLE' => $p['dealResponsible'],
						'OWNER_PERSONAL_CONTACT' => $p['ownerContact'], \ContractCancel::P_OWNER_DEAL_2 => $p['ownerDeal2'],
						\ContractCancel::P_OWNER_CONTACT_2 => $p['ownerContact2'], 'QUEUE' => $p['queue'],
					],
				];
			}

			// 3. ახალი პროდუქტი -> გაყიდული, მფლობელი = გაყიდული დილი და კლიენტი
			$contactId = (string)(int)($contacts[0] ?? 0);
			\CIBlockElement::SetPropertyValuesEx($newProductId, self::PRODUCT_IBLOCK, [
				\ContractCancel::P_STATUS => self::SOLD_STATUS,
				'OWNER_DEAL' => (string)$saleId,
				'DEAL_RESPONSIBLE' => (string)$responsible,
				'OWNER_PERSONAL_CONTACT' => $contactId,
				\ContractCancel::P_OWNER_DEAL_2 => (string)$saleId,
				\ContractCancel::P_OWNER_CONTACT_2 => $contactId,
				'QUEUE' => str_replace('|' . $saleId, '', (string)$newProduct['queue']),
			]);
			$applied['newProduct'] = [
				'id' => $newProductId,
				'label' => trim($newProduct['productType'] . ' #' . $newProduct['number']) . ($newProduct['block'] !== '' ? ', ბლოკი ' . $newProduct['block'] : ''),
				'before' => [\ContractCancel::P_STATUS => $newProduct['status'], 'OWNER_DEAL' => $newProduct['ownerDeal'], 'DEAL_RESPONSIBLE' => $newProduct['dealResponsible'],
					'OWNER_PERSONAL_CONTACT' => $newProduct['ownerContact'], \ContractCancel::P_OWNER_DEAL_2 => $newProduct['ownerDeal2'],
					\ContractCancel::P_OWNER_CONTACT_2 => $newProduct['ownerContact2'], 'QUEUE' => $newProduct['queue']],
				'catalogPrice' => $newProduct['price'],
			];

			// 4. გადახდები (23) და გრაფიკი (22): ქონების ველები ახალი პროდუქტიდან (დილი იგივე რჩება)
			$newProps = [];
			foreach (self::LIST_PRODUCT_PROPS as $code => $prodCode)
			{
				$newProps[$code] = self::productRawProp($newProductId, $prodCode);
			}
			foreach ([self::PAYMENTS_IBLOCK => 'PROPERTY_DEAL_ID', self::SCHEDULE_IBLOCK => 'PROPERTY_DEAL'] as $iblock => $filterKey)
			{
				$res = \CIBlockElement::GetList(['ID' => 'ASC'], ['IBLOCK_ID' => $iblock, $filterKey => $saleId, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'IBLOCK_ID']);
				while ($ob = $res->GetNextElement())
				{
					$f = $ob->GetFields();
					$pp = $ob->GetProperties();
					$before = [];
					$set = [];
					foreach ($newProps as $code => $value)
					{
						if (!isset($pp[$code]) || $value === '')
						{
							continue;
						}
						$before[$code] = self::propRaw($pp[$code]);
						if ($before[$code] !== $value)
						{
							$set[$code] = $value;
						}
					}
					if ($set)
					{
						\CIBlockElement::SetPropertyValuesEx((int)$f['ID'], $iblock, $set);
						$applied['lists'][] = ['iblock' => $iblock, 'id' => (int)$f['ID'], 'before' => $before];
					}
				}
			}

			$conn->commitTransaction();
		}
		catch (\Throwable $e)
		{
			$conn->rollbackTransaction();
			throw $e;
		}

		return $applied;
	}

	/** დილის განახლება კოდით (BP / რობოტები არ ეშვება) */
	private static function updateDeal($dealId, array $fields, $userId)
	{
		$entity = new \CCrmDeal(false);
		if (!$entity->Update((int)$dealId, $fields, true, true, [
			'CURRENT_USER' => (int)$userId ?: 1,
			'DISABLE_USER_FIELD_CHECK' => true,
			'DISABLE_REQUIRED_USER_FIELD_CHECK' => true,
		]))
		{
			throw new \RuntimeException('დილი #' . (int)$dealId . ': განახლება ვერ მოხერხდა - ' . ($entity->LAST_ERROR ?: 'შეცდომა'));
		}
	}

	/** პროდუქტის თვისების ნედლი მნიშვნელობა (iblock 14) */
	private static function productRawProp($productId, $code)
	{
		static $cache = [];
		$productId = (int)$productId;
		if (!isset($cache[$productId]))
		{
			$cache[$productId] = [];
			$ob = \CIBlockElement::GetList([], ['IBLOCK_ID' => self::PRODUCT_IBLOCK, 'ID' => $productId, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'IBLOCK_ID'])->GetNextElement();
			if ($ob)
			{
				foreach ($ob->GetProperties() as $c => $prop)
				{
					$cache[$productId][$c] = self::propRaw($prop);
				}
			}
		}

		return (string)($cache[$productId][$code] ?? '');
	}

	private static function propRaw($prop)
	{
		if (!is_array($prop))
		{
			return '';
		}
		$v = array_key_exists('~VALUE', $prop) ? $prop['~VALUE'] : ($prop['VALUE'] ?? '');
		if (is_array($v))
		{
			$v = implode(',', $v);
		}

		return trim((string)$v);
	}

	public static function appliedText(array $applied)
	{
		$parts = [];
		foreach ($applied['deals'] ?? [] as $d)
		{
			$parts[] = ($d['category'] === self::SALE_CATEGORY ? 'გაყიდული დილი' : 'After Sales დილი') . ' #' . $d['id']
				. (!empty($d['rowsReplaced']) ? ' - პროდუქტი შეიცვალა, თანხა ' . self::money($applied['newPrice'] ?? 0) : ' - ქონების ველები განახლდა');
		}
		foreach ($applied['products'] ?? [] as $p)
		{
			$parts[] = $p['label'] . ' -> „' . self::OLD_PRODUCT_STATUS . '"';
		}
		foreach ($applied['skipped'] ?? [] as $s)
		{
			$parts[] = 'პროდუქტი #' . $s['id'] . ' არ შეცვლილა - უკვე დილ #' . $s['ownerDeal'] . '-ზეა';
		}
		if (!empty($applied['newProduct']['id']))
		{
			$parts[] = $applied['newProduct']['label'] . ' -> „' . self::SOLD_STATUS . '"';
		}
		$count = count($applied['lists'] ?? []);
		if ($count)
		{
			$parts[] = 'გადახდებსა და გრაფიკში ქონების ველები განახლდა (' . $count . ' ჩანაწერი)';
		}

		return implode('; ', $parts);
	}

	// ================================================================ read / history

	public static function getRequest($elementId)
	{
		$iblockId = self::iblockId();
		if (!$iblockId || (int)$elementId <= 0)
		{
			return null;
		}
		$ob = \CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId, 'ID' => (int)$elementId, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'IBLOCK_ID', 'NAME', 'DATE_CREATE'])->GetNextElement();

		return $ob ? self::requestFromElement($ob) : null;
	}

	/** დილის მოთხოვნები (გაყიდული ან After Sales დილის ID), ახალი ზემოთ */
	public static function getDealRequests($dealId)
	{
		$out = [];
		$iblockId = self::iblockId();
		if (!$iblockId || (int)$dealId <= 0)
		{
			return $out;
		}
		$res = \CIBlockElement::GetList(['ID' => 'DESC'], [
			'IBLOCK_ID' => $iblockId,
			'CHECK_PERMISSIONS' => 'N',
			['LOGIC' => 'OR', ['PROPERTY_DEAL_ID' => (int)$dealId], ['PROPERTY_AS_DEAL_ID' => (int)$dealId]],
		], false, false, ['ID', 'IBLOCK_ID', 'NAME', 'DATE_CREATE']);
		while ($ob = $res->GetNextElement())
		{
			$req = self::requestFromElement($ob);
			if ($req['STATUS'] !== self::STATUS_DRAFT)
			{
				$out[] = $req;
			}
		}

		return $out;
	}

	private static function requestFromElement($ob)
	{
		$f = $ob->GetFields();
		$req = ['ID' => (int)$f['ID'], 'NAME' => $f['~NAME'] ?? $f['NAME'], 'DATE_CREATE' => $f['DATE_CREATE'], 'FILE_IDS' => []];
		foreach ($ob->GetProperties() as $code => $prop)
		{
			$value = array_key_exists('~VALUE', $prop) ? $prop['~VALUE'] : ($prop['VALUE'] ?? '');
			if ($code === 'FILES')
			{
				$req['FILE_IDS'] = array_values(array_filter(array_map('intval', (array)$value)));
				continue;
			}
			$req[$code] = is_array($value) ? implode(', ', $value) : (string)$value;
		}
		foreach (['DEAL_ID', 'AS_DEAL_ID', 'NEW_PRODUCT_ID'] as $code)
		{
			$req[$code] = (int)($req[$code] ?? 0);
		}
		$req['HISTORY'] = json_decode((string)($req['HISTORY_JSON'] ?? ''), true) ?: [];
		$req['DATA'] = json_decode((string)($req['DATA_JSON'] ?? ''), true) ?: [];
		$req['APPLIED'] = json_decode((string)($req['APPLIED_JSON'] ?? ''), true) ?: [];
		$req['CALC'] = json_decode((string)($req['CALC_JSON'] ?? ''), true) ?: [];

		return $req;
	}

	/**
	 * @param string $which 'FILE_IDS'
	 * @return array [['id', 'name', 'url', 'size'], ...]
	 */
	public static function files(array $request, $which = 'FILE_IDS')
	{
		$out = [];
		foreach ($request[$which] ?? [] as $fid)
		{
			$f = \CFile::GetFileArray($fid);
			if ($f)
			{
				$out[] = ['id' => (int)$fid, 'name' => (string)($f['ORIGINAL_NAME'] ?: $f['FILE_NAME']), 'url' => (string)$f['SRC'], 'size' => (int)$f['FILE_SIZE']];
			}
		}

		return $out;
	}

	private static function historyEntry($action, $userId, $comment = '')
	{
		return [
			't' => date('d/m/Y H:i:s'),
			'u' => (int)$userId,
			'n' => $userId ? self::userName($userId) : 'სისტემა',
			'a' => (string)$action,
			'c' => (string)$comment,
		];
	}

	public static function addHistory($elementId, $action, $userId, $comment = '')
	{
		$request = self::getRequest($elementId);
		if (!$request)
		{
			return;
		}
		$history = $request['HISTORY'];
		$history[] = self::historyEntry($action, $userId, $comment);
		self::setProps($elementId, ['HISTORY_JSON' => json_encode($history, JSON_UNESCAPED_UNICODE)]);
	}

	private static function setProps($elementId, array $props)
	{
		self::$internalWrite = true;
		\CIBlockElement::SetPropertyValuesEx((int)$elementId, self::iblockId(), $props);
		self::$internalWrite = false;
	}

	/** მიმდინარე დავალების ბმული */
	public static function pendingTaskUrl(array $request)
	{
		if (empty($request['WORKFLOW_ID']) || !Loader::includeModule('bizproc'))
		{
			return '';
		}
		$task = \CBPTaskService::GetList(['ID' => 'DESC'], ['WORKFLOW_ID' => $request['WORKFLOW_ID'], 'STATUS' => \CBPTaskStatus::Running], false, ['nTopCount' => 1], ['ID'])->Fetch();

		return $task ? '/company/personal/bizproc/' . (int)$task['ID'] . '/' : '';
	}

	public static function statusClass($status)
	{
		if (in_array($status, [self::STATUS_STAGE1, self::STATUS_STAGE2], true))
		{
			return 'pending';
		}
		if ($status === self::STATUS_DONE)
		{
			return 'done';
		}
		if ($status === self::STATUS_REJECTED)
		{
			return 'rejected';
		}

		return 'failed';
	}

	// ================================================================ deal card tab

	/** დილის ბარათი: სიის სტანდარტული ტაბი იმალება; „გადაცვლა" ემატება, თუ მოთხოვნა არსებობს */
	public static function filterDetailTabs(array $tabs, $entityTypeId, $entityId, $categoryId)
	{
		if ((int)$entityTypeId !== \CCrmOwnerType::Deal)
		{
			return $tabs;
		}
		$iblockId = self::iblockId();
		if (!$iblockId)
		{
			return $tabs;
		}
		$tabs = array_values(array_filter($tabs, function ($tab) use ($iblockId) {
			return ($tab['id'] ?? '') !== 'tab_lists_' . $iblockId;
		}));
		if ((int)$entityId <= 0 || !in_array((int)$categoryId, [self::SALE_CATEGORY, self::AS_CATEGORY], true) || !self::getDealRequests($entityId))
		{
			return $tabs;
		}
		$tabs[] = [
			'id' => 'property_exchange',
			'name' => 'გადაცვლა',
			'loader' => ['serviceUrl' => self::PAGES . '/tab.php?dealid=' . (int)$entityId],
		];

		return $tabs;
	}

	// ================================================================ list protection

	public static function onBeforeElementDelete($elementId)
	{
		if (self::$internalWrite)
		{
			return true;
		}
		$iblockId = self::iblockId();
		if ($iblockId <= 0 || (int)\CIBlockElement::GetIBlockByID((int)$elementId) !== $iblockId || self::isAdmin())
		{
			return true;
		}
		global $APPLICATION;
		$APPLICATION->ThrowException('გადაცვლის ისტორიის წაშლა შეუძლია მხოლოდ ადმინისტრატორს.');

		return false;
	}

	public static function onBeforeElementUpdate(&$fields)
	{
		if (self::$internalWrite)
		{
			return true;
		}
		$iblockId = self::iblockId();
		if ($iblockId <= 0)
		{
			return true;
		}
		$elementIblockId = (int)($fields['IBLOCK_ID'] ?? 0);
		if ($elementIblockId <= 0 && (int)($fields['ID'] ?? 0) > 0)
		{
			$elementIblockId = (int)\CIBlockElement::GetIBlockByID((int)$fields['ID']);
		}
		if ($elementIblockId !== $iblockId || self::isAdmin())
		{
			return true;
		}
		global $APPLICATION;
		$APPLICATION->ThrowException('გადაცვლის ისტორიის შეცვლა შეუძლია მხოლოდ ადმინისტრატორს.');

		return false;
	}

	// ================================================================ helpers

	private static function dealIds($saleId, $asId)
	{
		return array_values(array_filter([(int)$saleId, (int)$asId]));
	}

	/** თაიმლაინის კომენტარი დილებზე (და კონტაქტებზე) */
	private static function comment(array $dealIds, $text, $authorId = 1, array $contactIds = [])
	{
		$dealIds = array_values(array_unique(array_filter(array_map('intval', $dealIds))));
		if (!$dealIds || !Loader::includeModule('crm'))
		{
			return;
		}
		$bindings = [];
		foreach ($dealIds as $id)
		{
			$bindings[] = ['ENTITY_TYPE_ID' => \CCrmOwnerType::Deal, 'ENTITY_ID' => $id];
		}
		foreach ($contactIds as $id)
		{
			if ((int)$id > 0)
			{
				$bindings[] = ['ENTITY_TYPE_ID' => \CCrmOwnerType::Contact, 'ENTITY_ID' => (int)$id];
			}
		}
		try
		{
			\Bitrix\Crm\Timeline\CommentEntry::create([
				'TEXT' => $text,
				'AUTHOR_ID' => (int)$authorId ?: 1,
				'BINDINGS' => $bindings,
			]);
		}
		catch (\Throwable $e)
		{
			self::log('timeline comment for deals ' . implode(',', $dealIds) . ' failed: ' . $e->getMessage());
		}
	}

	private static function collectFiles(array $files, &$error)
	{
		$values = [];
		if (empty($files['name']))
		{
			return $values;
		}
		$blocked = ['php', 'php3', 'php4', 'php5', 'php7', 'phtml', 'phar', 'pl', 'py', 'cgi', 'asp', 'aspx', 'jsp', 'sh', 'exe', 'bat', 'cmd', 'js', 'htaccess', 'html', 'htm', 'svg'];
		$n = 0;
		foreach ((array)$files['name'] as $i => $name)
		{
			$err = (int)((array)$files['error'])[$i];
			if ($err === UPLOAD_ERR_NO_FILE || (string)$name === '')
			{
				continue;
			}
			if ($err !== UPLOAD_ERR_OK)
			{
				$error = 'ფაილი „' . $name . '" ვერ აიტვირთა (შეცდომა ' . $err . ').';

				return null;
			}
			$size = (int)((array)$files['size'])[$i];
			if ($size > self::MAX_FILE_SIZE)
			{
				$error = 'ფაილი „' . $name . '" 25 MB-ზე დიდია.';

				return null;
			}
			$ext = strtolower(pathinfo((string)$name, PATHINFO_EXTENSION));
			if (in_array($ext, $blocked, true))
			{
				$error = 'ფაილის ტიპი „.' . $ext . '" დაუშვებელია.';

				return null;
			}
			if (++$n > self::MAX_FILES)
			{
				$error = 'მაქსიმუმ ' . self::MAX_FILES . ' ფაილი შეიძლება.';

				return null;
			}
			$values['n' . ($n - 1)] = [
				'VALUE' => [
					'name' => (string)$name,
					'type' => (string)((array)$files['type'])[$i],
					'tmp_name' => (string)((array)$files['tmp_name'])[$i],
					'error' => 0,
					'size' => $size,
					'MODULE_ID' => 'iblock',
				],
				'DESCRIPTION' => '',
			];
		}

		return $values;
	}

	public static function viewUrl($elementId)
	{
		return self::BASE_URL . self::PAGES . '/view.php?id=' . (int)$elementId;
	}

	public static function userName($userId)
	{
		return \ContractCancel::userName($userId);
	}

	public static function num($value)
	{
		return \ContractCancel::num($value);
	}

	public static function money($value)
	{
		return \ContractCancel::money($value);
	}

	public static function signedMoney($value)
	{
		$value = round((float)$value, 2);

		return ($value > 0 ? '+' : '') . self::money($value);
	}

	public static function signedNum($value)
	{
		$value = round((float)$value, 2);

		return ($value > 0 ? '+' : ($value < 0 ? '-' : '')) . \ContractCancel::numStr(abs($value));
	}

	private static function cleanText($value, $max)
	{
		$value = trim(str_replace("\r\n", "\n", (string)$value));

		return mb_substr($value, 0, $max);
	}

	public static function log($message)
	{
		@file_put_contents(dirname(Application::getDocumentRoot()) . '/' . self::LOG_NAME, date('Y-m-d H:i:s') . ' ' . $message . "\n", FILE_APPEND);
	}
}