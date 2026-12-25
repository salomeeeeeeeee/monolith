<?php
/**
 * crm.monolith.ge — ხელშეკრულების გაუქმება (avenew-ის ContractCancel-ის ადაპტაცია).
 * გაყიდული (WON, კატ. 0) და After Sales (კატ. 2) დილი; ღილაკი After Sales დილის ტულბარში (მომხმარებელი 3).
 * After Sales -> გაყიდული: UF_CRM_1796377659 („Sales deal"); გაყიდული -> After Sales: უკუძებნით.
 * გაუქმება: გაყიდული -> LOSE, After Sales -> C2:LOSE. გრაფიკი: სია 22, გადახდები: სია 23 (Restructuring-ის გარეშე).
 * ყველა ეტაპის დამდასტურებელი: მომხმარებელი 3. გვერდები: /custom/contractcancel/.
 * ჩართვა: /local/php_interface/init.php -> require_once __DIR__ . '/contract_cancel.php';
 * სია contract_cancellations იქმნება /custom/contractcancel/install.php-ით, BP - ამ სიაზე (იხ. README).
 *
 * ორიგინალი აღწერა (avenew):
 * ხელშეკრულების გაუქმება გაყიდულ (WON, კატ. 0) და After Sale (კატ. 1) დილზე.
 *
 * - ღილაკი „ხელშეკრულების გაუქმება" (toolbar) -> /custom/contractCancel/index.php (სლაიდერი): პროდუქტის ინფორმაცია
 *   (ბლოკი, სართული, ნომერი, ფართი ჩაშლილად, ხელშეკრულების ფასი/თარიღი), აქტიური გრაფიკი (ბმული) და გადახდები
 *   (ჯამი/ძირი/პროცენტი, თვეები), მსგავსი ტიპის პროდუქტები (იგივე ბლოკი + ტიპი A, B...: თავისუფალი - ფასით,
 *   დაჯავშნილი და NFS - რაოდენობით), ხელით: გაუქმების მიზეზი, კლიენტის კომენტარი; მოთხოვნის თარიღი - დღევანდელი.
 * - მოთხოვნა = სიის ელემენტი (lists, CODE contract_cancellations). გაგზავნისას ეშვება BP (option
 *   crm/contract_cancel_bp_template): შეტყობინება (Bitrix + ელფოსტა) ორივე დილის პასუხისმგებელს ->
 *   I ეტაპი (ნიკოლოზ თავლალაშვილი, ნინო კობახიძე, ადმინი; დადასტურებისას ჯარიმის თანხა სავალდებულოა) ->
 *   II ეტაპი (თემურ გიგნაძე, ნინო კობახიძე, ადმინი), შემდეგ III ეტაპი - ინიციატორის დასტური (ელენე ელიეშვილი, ნინო,
 *   ადმინი; 2026-12-07-დან), შემდეგ გაუქმება და დავალება „პროდუქტი გაუქმდა, გთხოვთ გადაამოწმოთ ახალი ფასი"
 *   (ნიკოლოზი, ნინო, ადმინი; კომენტარი სავალდებულოა ორივე ვარიანტში).
 *   ველები: I ეტაპი - STAGE1_*, II ეტაპი - APPROVER / DECISION_*, III ეტაპი - STAGE3_*; უარყოფა I/II ეტაპზე იწერება
 *   APPROVER / DECISION_*-ში, III ეტაპზე - STAGE3_*-ში.
 * - გაუქმება (ერთ DB ტრანზაქციაში): გაყიდული დილი -> „ხელშეკრულების გაუქმება" (UC_UU3YRD), After Sale დილი ->
 *   „ხელშეკრულების გაუქმება" (C1:LOSE), ორივე დილიდან პროდუქტის სტრიქონი იხსნება (დილის ფასი და პროდუქტის ველები რჩება),
 *   პროდუქტი (iblock 14) -> „NFS" (CANCEL_PRODUCT_STATUS), მფლობელი იშლება; პროდუქტზე ინახება რომელ დილზე და მერამდენედ გაუქმდა
 *   (CANCEL_DEALS, CANCEL_COUNT - სხვაგან არ ჩანს). სტადია იცვლება კოდით, ამიტომ პროდუქტის სტატუსის BP
 *   (რომელიც დილის ველებსაც შლის) არ ეშვება. სია 21/23 (გრაფიკი/გადახდები) არ იცვლება.
 * - ისტორია: სიის ელემენტი (ყველა ეტაპი, HISTORY_JSON), თაიმლაინის კომენტარი ორივე დილზე და კონტაქტ(ებ)ზე
 *   (რა პროდუქტი ჰქონდა, ფასი, გადახდილი, ჯარიმა), დილის ტაბი „ხელშეკრულების გაუქმება".
 * - გვერდები: /custom/contractCancel/ (index.php ფორმა, api.php გაგზავნა, view.php ნახვა, tab.php ტაბი, schedule.php გრაფიკი).
 */

use Bitrix\Main\Application;
use Bitrix\Main\EventManager;
use Bitrix\Main\Loader;

EventManager::getInstance()->addEventHandlerCompatible('iblock', 'OnBeforeIBlockElementDelete', ['ContractCancel', 'onBeforeElementDelete']);
EventManager::getInstance()->addEventHandlerCompatible('iblock', 'OnBeforeIBlockElementUpdate', ['ContractCancel', 'onBeforeElementUpdate']);

class ContractCancel
{
	const IBLOCK_CODE = 'contract_cancellations';
	/** BP შაბლონის ID (სიაზე contract_cancellations). 0 = აიღება option crm/contract_cancel_bp_template-დან */
	const BP_TEMPLATE_ID = 0;
	const BP_OPTION = 'contract_cancel_bp_template';
	/** სატესტო გაყიდული დილები (მძიმით): დამდასტურებლები და შეტყობინების მიმღებები = მხოლოდ ადმინი */
	const TEST_OPTION = 'contract_cancel_test_deals';
	const TEST_USER = 1;

	const SALE_CATEGORY = 0;
	const SALE_STAGE = 'WON';
	const SALE_CANCEL_STAGE = 'LOSE';      // გაუქმებული ხელშეკრულება
	const AS_CATEGORY = 2;
	const AS_CANCEL_STAGE = 'C2:LOSE';     // გაუქმებული ხელშეკრულბა

	/** ღილაკი / მოთხოვნის შექმნა (ადმინის გარდა) */
	const USERS = [3];
	/** I ეტაპი (ჯარიმა) */
	const APPROVERS_1 = [3];
	/** II ეტაპი */
	const APPROVERS_2 = [3];
	/** III ეტაპი - ინიციატორის დასტური (საბოლოო) */
	const APPROVERS_3 = [3];
	/** გაუქმების შემდეგ ფასის გადამოწმება */
	const PRICE_CHECKERS = [3];

	/** ერთი დასტური (BP: შეტყობინება -> დადასტურება/უარყოფა). II/III ეტაპის სტატუსები ძველი ჩანაწერებისთვის რჩება */
	const STATUS_STAGE1 = 'განხილვაში';
	const STATUS_STAGE2 = 'განხილვაში - II ეტაპი';
	const STATUS_STAGE3 = 'განხილვაში - III ეტაპი';
	/** განსახილველი სტატუსები (ერთ დილზე ერთი მოთხოვნა) */
	const PENDING_STATUSES = [self::STATUS_STAGE1, self::STATUS_STAGE2, self::STATUS_STAGE3];
	/** მომზადება: ეტაპი 1 შენახულია / დოკუმენტი დაგენერირდა, BP ჯერ არ გაშვებულა */
	const STATUS_DRAFT = 'მომზადება';
	const STATUS_DONE = 'გაუქმდა';
	const STATUS_REJECTED = 'უარყოფილი';
	const STATUS_FAILED = 'დადასტურდა, გაუქმება ვერ შესრულდა';
	const PRICE_WAITING = 'ელოდება გადამოწმებას';
	const PRICE_OK = 'დადასტურდა';
	const PRICE_NO = 'უარყოფილია';
	/** ჯარიმის თანხის ფერი II ეტაპის დავალებაში, ნახვასა და ტაბში */
	const PENALTY_COLOR = '#d92d20';

	const PRODUCT_IBLOCK = 14;
	/** პროდუქტის (iblock 14) თვისებების კოდები - monolith */
	const P_STATUS = '_P64GYD';
	const P_PRODUCT_TYPE = '__X1GCRZ';
	const P_PROJECT = '__VO9RG4';
	const P_BLOCK = '_L24CUB';
	const P_FLOOR = '_FTRIDL';
	const P_NUMBER = '__6KWOWZ';
	const P_TOTAL_AREA = '__173JA5';
	const P_LIVING_AREA = '__US58ND';   // შიდა ფართი
	const P_BALCONY_AREA = '__BL1XXK';  // საზაფხულო ფართი
	const P_PRICE = '__9YCWGZ';         // ჯამური ღირებულება $ (თუ კატალოგის ფასი არ არის)
	const P_KVM_PRICE = '__6ZWTER';
	/** ბინის ტიპი (A, B...) - ამ პორტალზე არ არის */
	const P_TYPE = '';
	/** სად და მერამდენედ გაუქმდა - ამ პორტალზე არ ინახება */
	const P_CANCEL_DEALS = '';
	const P_CANCEL_COUNT = '';
	/** მფლობელის დუბლიკატი თვისებები (ownerDeal / ownerContact) - გაუქმებისას ესეც იშლება */
	const P_OWNER_DEAL_2 = 'ownerDeal';
	const P_OWNER_CONTACT_2 = 'ownerContact';
	const FREE_STATUS = 'თავისუფალი';
	const SOLD_STATUS = 'გაყიდული';
	const RESERVED_STATUSES = ['დაჯავშნილი', 'ჯავშნის რიგი'];
	const NFS_STATUS = 'NFS';
	/** გაუქმებისას პროდუქტის სტატუსი */
	const CANCEL_PRODUCT_STATUS = 'NFS';

	/** გრაფიკი და გადახდები (monolith): სია 22 - განვადება, სია 23 - გადახდები, სია 21 - განვადების ისტორია */
	const SCHEDULE_IBLOCK = 22;
	const PAYMENTS_IBLOCK = 23;
	const SCHEDULE_HISTORY_IBLOCK = 21;
	const SCHEDULE_APPROVED = 'დადასტურებული';

	const BASE_URL = 'https://crm.monolith.ge';
	const PRODUCTS_URL = 'https://crm.monolith.ge/crm/catalog/';
	const PAGES = '/custom/contractcancel';
	/** ლოგი DOCUMENT_ROOT-ის ზემოთ, მაგ. /home/bitrix/contract_cancel.log */
	const LOG_NAME = 'contract_cancel.log';

	/** ეტაპი 2: დოკუმენტის შაბლონი - Disk-ის ფაილი (b_disk_object.ID). დროებით იგივე, რაც კლიენტის ცვლილებაში */
	const DOC_ID = 4469;
	/** ეტაპი 3: BP-ის პარამეტრი (ტიპი: ფაილი) - ატვირთული ხელმოწერილი დოკუმენტი */
	const BP_DOC_PARAM = 'CancelDoc';
	const SIGNED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];
	const MAX_FILE_SIZE = 26214400; // 25 MB

	/** დილის ველები */
	/** გაყიდულ დილზე After Sales დილის ველი - არ არის (უკუძებნა F_SRC_DEAL-ით) */
	const F_AS_DEAL = '';
	/** After Sales დილზე: გაყიდული დილი („Sales deal", crm ტიპი) */
	const F_SRC_DEAL = 'UF_CRM_1796377659';
	const UF_PROJECT = 'UF_CRM_1779277729207';
	const UF_BLOCK = 'UF_CRM_1779277644355';
	const UF_FLOOR = 'UF_CRM_1779277828822';
	const UF_NUMBER = 'UF_CRM_1779277613798';
	const UF_PROP_TYPE = 'UF_CRM_1779277898205';
	const UF_AREA = 'UF_CRM_1779277886804';         // სრული ფართი
	const UF_LIVING_AREA = 'UF_CRM_1779277919090';  // შიდა ფართი
	const UF_BALCONY_AREA = 'UF_CRM_1779277786379'; // საზაფხულო ფართი
	const UF_KVM_PRICE = 'UF_CRM_1779277671391';    // კვ/მ ღირებულება $
	const UF_CONTRACT_DATE = 'UF_CRM_1779278774084'; // ხელშეკრულების გაფორმების თარიღი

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

	/** crm ტიპის ველი („123", „D_123", [..]) -> დილის ID */
	public static function dealIdFromValue($value)
	{
		foreach ((array)$value as $v)
		{
			if (preg_match('/^(?:D_)?(\d+)$/i', trim((string)$v), $m))
			{
				return (int)$m[1];
			}
		}

		return 0;
	}

	/** After Sales დილი -> გაყიდული დილის ID */
	public static function saleIdOf(array $asDeal)
	{
		return self::dealIdFromValue($asDeal[self::F_SRC_DEAL] ?? null);
	}

	/** გაყიდული დილი -> After Sales დილის ID (F_AS_DEAL ან უკუძებნა F_SRC_DEAL-ით) */
	public static function asIdOf(array $saleDeal)
	{
		if (self::F_AS_DEAL !== '' && (int)($saleDeal[self::F_AS_DEAL] ?? 0) > 0)
		{
			return (int)$saleDeal[self::F_AS_DEAL];
		}
		$saleId = (int)($saleDeal['ID'] ?? 0);
		if ($saleId <= 0 || !Loader::includeModule('crm'))
		{
			return 0;
		}
		$row = \CCrmDeal::GetListEx(['ID' => 'DESC'], [
			'CATEGORY_ID' => self::AS_CATEGORY,
			self::F_SRC_DEAL => [(string)$saleId, 'D_' . $saleId],
			'CHECK_PERMISSIONS' => 'N',
		], false, ['nTopCount' => 1], ['ID'])->Fetch();

		return $row ? (int)$row['ID'] : 0;
	}

	/** მოთხოვნის შექმნის უფლება: USERS და ადმინი */
	public static function canCreate($userId, $ctx = null)
	{
		$userId = (int)$userId;

		return $userId > 0 && (in_array($userId, self::USERS, true) || self::isAdmin());
	}

	/** ნახვის უფლება (ტაბი/მოთხოვნა/გრაფიკი): ვისაც შექმნა შეუძლია, დამდასტურებლები ან ვისაც დილის ნახვა შეუძლია */
	public static function canView($userId, $dealId)
	{
		$userId = (int)$userId;
		$all = array_merge(self::USERS, self::APPROVERS_1, self::APPROVERS_2, self::APPROVERS_3, self::PRICE_CHECKERS);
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

	/** ტულბარის ღილაკი: After Sales დილი (კატ. 2, არა „გაუქმებული"), USERS ან ადმინი */
	public static function buttonVisible($userId, $deal)
	{
		$deal = is_array($deal) && (int)($deal['ID'] ?? 0) > 0 ? self::loadDeal((int)$deal['ID']) : null;
		if (!$deal || (int)$deal['CATEGORY_ID'] !== self::AS_CATEGORY || $deal['STAGE_ID'] === self::AS_CANCEL_STAGE)
		{
			return false;
		}

		return self::canCreate($userId);
	}

	public static function loadDeal($dealId)
	{
		if ((int)$dealId <= 0 || !Loader::includeModule('crm'))
		{
			return null;
		}
		$deal = \CCrmDeal::GetListEx([], ['ID' => (int)$dealId, 'CHECK_PERMISSIONS' => 'N'], false, false, array_values(array_filter([
			'ID', 'TITLE', 'STAGE_ID', 'CATEGORY_ID', 'CONTACT_ID', 'COMPANY_ID', 'ASSIGNED_BY_ID', 'OPPORTUNITY', 'CURRENCY_ID',
			self::F_AS_DEAL, self::F_SRC_DEAL, self::UF_PROJECT, self::UF_BLOCK, self::UF_FLOOR, self::UF_NUMBER, self::UF_PROP_TYPE,
			self::UF_AREA, self::UF_LIVING_AREA, self::UF_BALCONY_AREA, self::UF_KVM_PRICE, self::UF_CONTRACT_DATE,
		])))->Fetch();

		return $deal ?: null;
	}

	/**
	 * ნებისმიერი დილიდან (გაყიდული ან After Sale) -> ორივე დილი, პროდუქტ(ებ)ი, კონტაქტები.
	 * @param bool $forCreate true - გაყიდული დილი „გაყიდულია" სტადიაზე უნდა იყოს
	 * @return array ['error', 'saleId', 'asId', 'sale', 'as', 'products' => [...], 'contacts' => [ids]]
	 */
	public static function context($dealId, $forCreate = true)
	{
		$ctx = ['error' => '', 'saleId' => 0, 'asId' => 0, 'sale' => null, 'as' => null, 'products' => [], 'contacts' => []];
		$deal = self::loadDeal($dealId);
		if (!$deal)
		{
			$ctx['error'] = 'დილი ვერ მოიძებნა.';

			return $ctx;
		}
		$category = (int)$deal['CATEGORY_ID'];
		if ($category === self::AS_CATEGORY)
		{
			$ctx['as'] = $deal;
			$src = self::saleIdOf($deal);
			$sale = $src > 0 ? self::loadDeal($src) : null;
			if ($sale && (int)$sale['CATEGORY_ID'] === self::SALE_CATEGORY)
			{
				$ctx['sale'] = $sale;
			}
		}
		elseif ($category === self::SALE_CATEGORY)
		{
			$ctx['sale'] = $deal;
			$asId = self::asIdOf($deal);
			$as = $asId > 0 ? self::loadDeal($asId) : null;
			if ($as && (int)$as['CATEGORY_ID'] === self::AS_CATEGORY)
			{
				$ctx['as'] = $as;
			}
		}
		else
		{
			$ctx['error'] = 'ხელშეკრულების გაუქმება შესაძლებელია მხოლოდ გაყიდულ (WON) ან After Sales დილზე.';

			return $ctx;
		}
		if (!$ctx['sale'])
		{
			$ctx['error'] = 'After Sales დილს გაყიდული დილი არ აქვს მიბმული (ველი „Sales deal").';

			return $ctx;
		}
		$ctx['saleId'] = (int)$ctx['sale']['ID'];
		$ctx['asId'] = $ctx['as'] ? (int)$ctx['as']['ID'] : 0;
		if ($forCreate && $ctx['sale']['STAGE_ID'] !== self::SALE_STAGE)
		{
			$ctx['error'] = 'გაყიდული დილი #' . $ctx['saleId'] . ' არ არის „გაყიდულია" სტადიაზე (ამჟამად: '
				. self::stageName($ctx['sale']['STAGE_ID'], self::SALE_CATEGORY) . ') - ხელშეკრულების გაუქმება შეუძლებელია.';

			return $ctx;
		}
		$ctx['products'] = self::dealProducts($ctx['saleId']);
		$ctx['contacts'] = self::dealContacts($ctx['saleId']);

		return $ctx;
	}

	/** დილის კონტაქტები (პირველადი პირველი) */
	public static function dealContacts($dealId)
	{
		if ((int)$dealId <= 0 || !Loader::includeModule('crm'))
		{
			return [];
		}
		$rows = \Bitrix\Crm\Binding\DealContactTable::getDealBindings((int)$dealId);
		usort($rows, function ($a, $b) {
			$pa = ($a['IS_PRIMARY'] ?? 'N') === 'Y';
			$pb = ($b['IS_PRIMARY'] ?? 'N') === 'Y';
			if ($pa !== $pb)
			{
				return $pa ? -1 : 1;
			}

			return (int)($a['SORT'] ?? 0) <=> (int)($b['SORT'] ?? 0);
		});

		return array_values(array_unique(array_map(function ($r) {
			return (int)$r['CONTACT_ID'];
		}, $rows)));
	}

	public static function contactNames(array $ids)
	{
		$ids = array_values(array_filter(array_map('intval', $ids)));
		if (!$ids || !Loader::includeModule('crm'))
		{
			return [];
		}
		$names = [];
		$res = \CCrmContact::GetListEx([], ['@ID' => $ids, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'NAME', 'LAST_NAME', 'FULL_NAME']);
		while ($c = $res->Fetch())
		{
			$n = trim($c['NAME'] . ' ' . $c['LAST_NAME']);
			$names[(int)$c['ID']] = $n !== '' ? $n : (trim((string)$c['FULL_NAME']) ?: 'კონტაქტი #' . (int)$c['ID']);
		}
		$out = [];
		foreach ($ids as $id)
		{
			if (isset($names[$id]))
			{
				$out[$id] = $names[$id];
			}
		}

		return $out;
	}

	// ================================================================ products

	/** გაყიდული დილის პროდუქტები: დილის სტრიქონები + პროდუქტები, რომელთა Owner Deal ეს დილია */
	public static function dealProducts($saleId)
	{
		$saleId = (int)$saleId;
		if ($saleId <= 0 || !Loader::includeModule('crm') || !Loader::includeModule('iblock'))
		{
			return [];
		}
		$ids = [];
		foreach ((array)\CCrmDeal::LoadProductRows($saleId) as $row)
		{
			if ((int)$row['PRODUCT_ID'] > 0)
			{
				$ids[(int)$row['PRODUCT_ID']] = true;
			}
		}
		$res = \CIBlockElement::GetList([], ['IBLOCK_ID' => self::PRODUCT_IBLOCK, 'PROPERTY_OWNER_DEAL' => (string)$saleId, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID']);
		while ($p = $res->Fetch())
		{
			$ids[(int)$p['ID']] = true;
		}

		return self::loadProducts(array_keys($ids));
	}

	/** პროდუქტების მონაცემები (iblock 14) */
	public static function loadProducts(array $ids)
	{
		$ids = array_values(array_filter(array_map('intval', $ids)));
		if (!$ids || !Loader::includeModule('iblock'))
		{
			return [];
		}
		$hasCatalog = Loader::includeModule('catalog');
		$out = [];
		$res = \CIBlockElement::GetList(['ID' => 'ASC'], ['IBLOCK_ID' => self::PRODUCT_IBLOCK, 'ID' => $ids, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'IBLOCK_ID', 'NAME', 'ACTIVE']);
		while ($ob = $res->GetNextElement())
		{
			$f = $ob->GetFields();
			$p = [];
			foreach ($ob->GetProperties() as $code => $prop)
			{
				$v = array_key_exists('~VALUE', $prop) ? $prop['~VALUE'] : ($prop['VALUE'] ?? '');
				$p[$code] = is_array($v) ? implode(',', $v) : trim((string)$v);
			}
			$price = 0.0;
			if ($hasCatalog)
			{
				$bp = \CPrice::GetBasePrice((int)$f['ID']);
				$price = $bp ? (float)$bp['PRICE'] : 0.0;
			}
			if ($price <= 0)
			{
				$price = self::num($p[self::P_PRICE] ?? 0);
			}
			$out[] = [
				'id' => (int)$f['ID'],
				'name' => (string)($f['~NAME'] ?? $f['NAME']),
				'active' => $f['ACTIVE'] === 'Y',
				'productType' => $p[self::P_PRODUCT_TYPE] ?? '',
				'project' => $p[self::P_PROJECT] ?? '',
				'block' => $p[self::P_BLOCK] ?? '',
				'floor' => $p[self::P_FLOOR] ?? '',
				'number' => $p[self::P_NUMBER] ?? '',
				'type' => self::P_TYPE !== '' ? ($p[self::P_TYPE] ?? '') : '',
				'totalArea' => self::num($p[self::P_TOTAL_AREA] ?? 0),
				'livingArea' => self::num($p[self::P_LIVING_AREA] ?? 0),
				'balconyArea' => self::num($p[self::P_BALCONY_AREA] ?? 0),
				'terraceArea' => 0.0,
				'status' => $p[self::P_STATUS] ?? '',
				'ownerDeal' => $p['OWNER_DEAL'] ?? '',
				'ownerContact' => $p['OWNER_PERSONAL_CONTACT'] ?? '',
				'ownerDeal2' => $p[self::P_OWNER_DEAL_2] ?? '',
				'ownerContact2' => $p[self::P_OWNER_CONTACT_2] ?? '',
				'dealResponsible' => $p['DEAL_RESPONSIBLE'] ?? '',
				'queue' => $p['QUEUE'] ?? '',
				'price' => round($price, 2),
				'kvmPrice' => self::num($p[self::P_KVM_PRICE] ?? 0),
				'cancelDeals' => self::P_CANCEL_DEALS !== '' ? ($p[self::P_CANCEL_DEALS] ?? '') : '',
				'cancelCount' => self::P_CANCEL_COUNT !== '' ? (int)self::num($p[self::P_CANCEL_COUNT] ?? 0) : 0,
			];
		}

		return $out;
	}

	/** მთავარი პროდუქტი (ბინა, თუ რამდენიმეა) */
	public static function mainProduct(array $products)
	{
		foreach ($products as $p)
		{
			if ($p['productType'] === 'ბინა')
			{
				return $p;
			}
		}

		return $products ? $products[0] : null;
	}

	// ================================================================ snapshot (ფორმა / მოთხოვნა)

	/** ბინის ინფორმაცია: პროდუქტიდან, ცარიელზე - დილის ველებიდან */
	public static function propertyInfo(array $ctx, $main)
	{
		$sale = $ctx['sale'];
		$pick = function ($productValue, $dealValue) {
			$productValue = trim((string)$productValue);

			return $productValue !== '' && $productValue !== '0' ? $productValue : trim((string)$dealValue);
		};
		$area = function ($productValue, $dealValue) {
			$v = (float)$productValue;

			return $v > 0 ? $v : self::num($dealValue);
		};
		$info = [
			'productId' => $main ? $main['id'] : 0,
			'productType' => $main && $main['productType'] !== '' ? $main['productType'] : ($sale ? trim((string)$sale[self::UF_PROP_TYPE]) : ''),
			'project' => $pick($main['project'] ?? '', $sale[self::UF_PROJECT] ?? ''),
			'block' => $pick($main['block'] ?? '', $sale[self::UF_BLOCK] ?? ''),
			'floor' => $pick($main['floor'] ?? '', $sale[self::UF_FLOOR] ?? ''),
			'number' => $pick($main['number'] ?? '', $sale[self::UF_NUMBER] ?? ''),
			'type' => $main ? $main['type'] : '',
			'totalArea' => $area($main['totalArea'] ?? 0, $sale[self::UF_AREA] ?? 0),
			'livingArea' => $area($main['livingArea'] ?? 0, $sale[self::UF_LIVING_AREA] ?? 0),
			'balconyArea' => $area($main['balconyArea'] ?? 0, $sale[self::UF_BALCONY_AREA] ?? 0),
			'terraceArea' => (float)($main['terraceArea'] ?? 0),
			'contractPrice' => 0.0,
			'kvmPrice' => 0.0,
			'contractDate' => $sale ? self::dateOut(self::ufValue($sale[self::UF_CONTRACT_DATE] ?? '')) : '',
		];
		$price = $sale ? (float)$sale['OPPORTUNITY'] : 0.0;
		if ($price <= 0 && $ctx['saleId'])
		{
			foreach ((array)\CCrmDeal::LoadProductRows($ctx['saleId']) as $row)
			{
				$price += (float)$row['PRICE'] * max(1, (float)$row['QUANTITY']);
			}
		}
		$info['contractPrice'] = round($price, 2);
		$kvm = $sale ? self::num($sale[self::UF_KVM_PRICE] ?? 0) : 0;
		if ($kvm <= 0 && $info['totalArea'] > 0 && $price > 0)
		{
			$kvm = $price / $info['totalArea'];
		}
		$info['kvmPrice'] = round($kvm, 2);

		return $info;
	}

	/**
	 * გრაფიკი (სია 22) და გადახდები (სია 23) გაყიდული დილისთვის; დაფარვა - გადახდების ჯამი ფარავს გრაფიკს თარიღის მიხედვით.
	 * @return array ['rows' => [[date, key, amount, principal, interest, stage, covered, status]], 'payments' => [[date, key, amount, gel, refund, comment, type]],
	 *                'total', 'paid', 'remaining', 'overdue', 'lastPayment' => [date, amount] | null]
	 */
	public static function scheduleState($saleId)
	{
		$state = ['rows' => [], 'payments' => [], 'total' => 0.0, 'paid' => 0.0, 'remaining' => 0.0, 'overdue' => 0.0, 'lastPayment' => null];
		$saleId = (int)$saleId;
		if ($saleId <= 0 || !Loader::includeModule('iblock'))
		{
			return $state;
		}
		$props = function ($ob) {
			$out = [];
			foreach ($ob->GetProperties() as $code => $prop)
			{
				$v = array_key_exists('~VALUE', $prop) ? $prop['~VALUE'] : ($prop['VALUE'] ?? '');
				$out[$code] = is_array($v) ? implode(',', $v) : trim((string)$v);
			}

			return $out;
		};

		// გრაფიკი
		$res = \CIBlockElement::GetList([], ['IBLOCK_ID' => self::SCHEDULE_IBLOCK, 'PROPERTY_DEAL' => $saleId, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'IBLOCK_ID']);
		while ($ob = $res->GetNextElement())
		{
			$p = $props($ob);
			$amount = self::num(($p['TANXA_NUMBR'] ?? '') !== '' ? $p['TANXA_NUMBR'] : ($p['TANXA'] ?? 0));
			$date = self::dateOut($p['TARIGI'] ?? '');
			$state['rows'][] = [
				'date' => $date,
				'key' => self::dateKey($date),
				'amount' => round($amount, 2),
				'principal' => round($amount, 2),
				'interest' => 0.0,
				'stage' => (string)($p['PLAN_TYPE'] ?? ''),
				'covered' => 0.0,
				'status' => 'unpaid',
			];
		}
		usort($state['rows'], function ($a, $b) {
			return [$a['key'] ?: 99999999, $a['amount']] <=> [$b['key'] ?: 99999999, $b['amount']];
		});

		// გადახდები
		$res = \CIBlockElement::GetList([], ['IBLOCK_ID' => self::PAYMENTS_IBLOCK, 'PROPERTY_DEAL_ID' => $saleId, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'IBLOCK_ID']);
		while ($ob = $res->GetNextElement())
		{
			$p = $props($ob);
			$date = self::dateOut($p['date'] ?? '');
			$state['payments'][] = [
				'date' => $date,
				'key' => self::dateKey($date),
				'amount' => round(self::num($p['TANXA'] ?? 0), 2),
				'gel' => round(self::num($p['tanxa_gel'] ?? 0), 2),
				'refund' => trim((string)($p['refund'] ?? '')) !== '',
				'comment' => (string)($p['comment'] ?? ''),
				'type' => (string)($p['pay_type'] ?? ''),
			];
		}
		usort($state['payments'], function ($a, $b) {
			return ($a['key'] ?: 0) <=> ($b['key'] ?: 0);
		});

		$paid = 0.0;
		foreach ($state['payments'] as $pm)
		{
			$paid += $pm['refund'] ? -$pm['amount'] : $pm['amount'];
			if (!$pm['refund'] && $pm['amount'] > 0 && (!$state['lastPayment'] || $pm['key'] >= $state['lastPayment']['key']))
			{
				$state['lastPayment'] = $pm;
			}
		}
		$state['paid'] = round($paid, 2);

		// დაფარვა
		$left = max(0.0, $paid);
		$today = (int)date('Ymd');
		foreach ($state['rows'] as &$r)
		{
			$state['total'] += $r['amount'];
			$cover = min($left, $r['amount']);
			$left -= $cover;
			$r['covered'] = round($cover, 2);
			$r['status'] = $cover >= $r['amount'] - 0.004 ? 'paid' : ($cover > 0.004 ? 'partial' : 'unpaid');
			if ($r['status'] !== 'paid' && $r['key'] && $r['key'] <= $today)
			{
				$state['overdue'] += $r['amount'] - $cover;
			}
		}
		unset($r);
		$state['total'] = round($state['total'], 2);
		$state['remaining'] = round(max(0.0, $state['total'] - $paid), 2);
		$state['overdue'] = round($state['overdue'], 2);

		return $state;
	}

	/** გრაფიკის ტიპი: სია 21-ის ბოლო დადასტურებული ჩანაწერის planType */
	public static function scheduleType($saleId)
	{
		if ((int)$saleId <= 0 || !Loader::includeModule('iblock'))
		{
			return '';
		}
		$row = \CIBlockElement::GetList(['ID' => 'DESC'], [
			'IBLOCK_ID' => self::SCHEDULE_HISTORY_IBLOCK, 'PROPERTY_DEAL' => (int)$saleId, 'PROPERTY_DASTURI' => self::SCHEDULE_APPROVED, 'CHECK_PERMISSIONS' => 'N',
		], false, ['nTopCount' => 1], ['ID', 'IBLOCK_ID', 'PROPERTY_planType'])->Fetch();

		return $row ? trim((string)($row['PROPERTY_PLANTYPE_VALUE'] ?? '')) : '';
	}

	/**
	 * გადახდები: სია 22 (გრაფიკი) + სია 23 (გადახდები). ამ პორტალზე გრაფიკი ძირს/პროცენტს არ ყოფს -
	 * გადახდილი მთლიანად ძირადაა, პროცენტი 0.
	 */
	public static function paymentsInfo($saleId)
	{
		$info = [
			'hasSchedule' => false, 'total' => 0.0, 'paid' => 0.0, 'paidPrincipal' => 0.0, 'paidInterest' => 0.0, 'remaining' => 0.0,
			'overdue' => 0.0, 'months' => 0, 'paymentsCount' => 0, 'paidRows' => 0, 'partialRows' => 0, 'rowsCount' => 0,
			'lastPayment' => '', 'firstPayment' => '', 'scheduleType' => '', 'restructurings' => 0,
		];
		if ((int)$saleId <= 0)
		{
			return $info;
		}
		$state = self::scheduleState((int)$saleId);
		$info['hasSchedule'] = !empty($state['rows']);
		$info['total'] = (float)$state['total'];
		$info['paid'] = (float)$state['paid'];
		$info['remaining'] = (float)$state['remaining'];
		$info['overdue'] = (float)$state['overdue'];
		$info['rowsCount'] = count($state['rows']);
		foreach ($state['rows'] as $r)
		{
			if ($r['status'] === 'paid')
			{
				$info['paidRows']++;
			}
			elseif ($r['status'] === 'partial')
			{
				$info['partialRows']++;
			}
		}
		$info['paidPrincipal'] = round(max(0.0, $info['paid']), 2);
		$info['paidInterest'] = 0.0;
		$months = [];
		$first = null;
		foreach ($state['payments'] as $p)
		{
			if ($p['refund'] || $p['amount'] <= 0)
			{
				continue;
			}
			$info['paymentsCount']++;
			if ($p['key'])
			{
				$months[substr((string)$p['key'], 0, 6)] = true;
				if ($first === null || $p['key'] < $first['key'])
				{
					$first = $p;
				}
			}
		}
		$info['months'] = count($months);
		$info['firstPayment'] = $first ? $first['date'] : '';
		if (!empty($state['lastPayment']))
		{
			$info['lastPayment'] = $state['lastPayment']['date'] . ' - ' . self::money($state['lastPayment']['amount']);
		}
		$info['scheduleType'] = self::scheduleType((int)$saleId);
		$info['restructurings'] = self::restructuringCount($saleId);

		return $info;
	}

	/** რამდენჯერ დადასტურდა რესტრუქტურიზაცია: სია 21-ის დადასტურებული ჩანაწერები, სადაც RESTRUCT შევსებულია */
	public static function restructuringCount($saleId)
	{
		if ((int)$saleId <= 0 || !Loader::includeModule('iblock'))
		{
			return 0;
		}

		return (int)\CIBlockElement::GetList([], [
			'IBLOCK_ID' => self::SCHEDULE_HISTORY_IBLOCK,
			'PROPERTY_DEAL' => (int)$saleId,
			'PROPERTY_DASTURI' => self::SCHEDULE_APPROVED,
			'!PROPERTY_RESTRUCT' => false,
			'CHECK_PERMISSIONS' => 'N',
		], []);
	}

	/**
	 * მსგავსი ტიპის ბინები: იგივე ბლოკი + იგივე ბინის ტიპი (A, B...) + იგივე ქონების ტიპი, თავად ბინის გარდა.
	 * თავისუფალი - ფასით, დაჯავშნილი და NFS - მხოლოდ რაოდენობა.
	 */
	public static function similar($product)
	{
		$out = [
			'label' => '', 'byType' => false, 'total' => 0, 'free' => [], 'reserved' => 0, 'nfs' => 0, 'sold' => 0, 'other' => 0,
			'minPrice' => 0.0, 'maxPrice' => 0.0, 'avgPrice' => 0.0, 'avgKvm' => 0.0, 'note' => '',
		];
		if (!$product || !Loader::includeModule('iblock'))
		{
			$out['note'] = 'დილზე პროდუქტი ვერ მოიძებნა - მსგავსი ტიპის ძებნა შეუძლებელია.';

			return $out;
		}
		$filter = [
			'IBLOCK_ID' => self::PRODUCT_IBLOCK,
			'ACTIVE' => 'Y',
			'CHECK_PERMISSIONS' => 'N',
			'!ID' => (int)$product['id'],
		];
		$labelParts = [];
		if ($product['project'] !== '')
		{
			$filter['PROPERTY_' . self::P_PROJECT] = $product['project'];
			$labelParts[] = $product['project'];
		}
		if ($product['block'] !== '')
		{
			$filter['PROPERTY_' . self::P_BLOCK] = $product['block'];
			$labelParts[] = 'ბლოკი ' . $product['block'];
		}
		if ($product['productType'] !== '')
		{
			$filter['PROPERTY_' . self::P_PRODUCT_TYPE] = $product['productType'];
		}
		if (self::P_TYPE !== '' && $product['type'] !== '')
		{
			$filter['PROPERTY_' . self::P_TYPE] = $product['type'];
			$labelParts[] = 'ტიპი ' . $product['type'];
			$out['byType'] = true;
		}
		$out['label'] = implode(', ', $labelParts) . ($product['productType'] !== '' ? ' (' . $product['productType'] . ')' : '');
		$hasCatalog = Loader::includeModule('catalog');
		$col = function ($code) {
			return 'PROPERTY_' . strtoupper($code) . '_VALUE';
		};
		$res = \CIBlockElement::GetList(['ID' => 'ASC'], $filter, false, false, [
			'ID', 'IBLOCK_ID', 'PROPERTY_' . self::P_STATUS, 'PROPERTY_' . self::P_NUMBER, 'PROPERTY_' . self::P_FLOOR,
			'PROPERTY_' . self::P_TOTAL_AREA, 'PROPERTY_' . self::P_PRICE, 'PROPERTY_' . self::P_KVM_PRICE,
		]);
		$sumPrice = 0.0;
		$sumArea = 0.0;
		while ($p = $res->Fetch())
		{
			$p['PROPERTY_STATUS_VALUE'] = $p[$col(self::P_STATUS)] ?? '';
			$p['PROPERTY_NUMBER_VALUE'] = $p[$col(self::P_NUMBER)] ?? '';
			$p['PROPERTY_FLOOR_VALUE'] = $p[$col(self::P_FLOOR)] ?? '';
			$p['PROPERTY_TOTAL_AREA_VALUE'] = $p[$col(self::P_TOTAL_AREA)] ?? '';
			$p['PROPERTY_PRICE_VALUE'] = $p[$col(self::P_PRICE)] ?? '';
			$p['PROPERTY_KVM_PRICE_VALUE'] = $p[$col(self::P_KVM_PRICE)] ?? '';
			$out['total']++;
			$status = trim((string)$p['PROPERTY_STATUS_VALUE']);
			if ($status === self::FREE_STATUS)
			{
				$price = 0.0;
				if ($hasCatalog)
				{
					$bp = \CPrice::GetBasePrice((int)$p['ID']);
					$price = $bp ? (float)$bp['PRICE'] : 0.0;
				}
				if ($price <= 0)
				{
					$price = self::num($p['PROPERTY_PRICE_VALUE']);
				}
				$area = self::num($p['PROPERTY_TOTAL_AREA_VALUE']);
				$kvm = self::num($p['PROPERTY_KVM_PRICE_VALUE']);
				if ($kvm <= 0 && $area > 0)
				{
					$kvm = $price / $area;
				}
				$out['free'][] = [
					'id' => (int)$p['ID'],
					'number' => trim((string)$p['PROPERTY_NUMBER_VALUE']),
					'floor' => trim((string)$p['PROPERTY_FLOOR_VALUE']),
					'area' => $area,
					'price' => round($price, 2),
					'kvm' => round($kvm, 2),
				];
				if ($price > 0)
				{
					$sumPrice += $price;
					$sumArea += $area;
					$out['minPrice'] = $out['minPrice'] > 0 ? min($out['minPrice'], $price) : $price;
					$out['maxPrice'] = max($out['maxPrice'], $price);
				}
			}
			elseif (in_array($status, self::RESERVED_STATUSES, true))
			{
				$out['reserved']++;
			}
			elseif ($status === self::NFS_STATUS)
			{
				$out['nfs']++;
			}
			elseif ($status === self::SOLD_STATUS)
			{
				$out['sold']++;
			}
			else
			{
				$out['other']++;
			}
		}
		$pricedCount = count(array_filter($out['free'], function ($f) {
			return $f['price'] > 0;
		}));
		if ($pricedCount > 0)
		{
			$out['avgPrice'] = round($sumPrice / $pricedCount, 2);
			$out['avgKvm'] = $sumArea > 0 ? round($sumPrice / $sumArea, 2) : 0.0;
		}
		usort($out['free'], function ($a, $b) {
			return [(int)$a['floor'], $a['number']] <=> [(int)$b['floor'], $b['number']];
		});
		if (!$out['free'])
		{
			if ($out['total'] === 0)
			{
				$out['note'] = 'მსგავსი ტიპის სხვა პროდუქტი არ არსებობს.';
			}
			elseif ($out['sold'] === $out['total'])
			{
				$out['note'] = 'მსგავსი ტიპის პროდუქტი აღარ არის გასაყიდი - ყველა გაყიდულია.';
			}
			else
			{
				$out['note'] = 'მსგავსი ტიპის თავისუფალი პროდუქტი აღარ არის.';
			}
		}

		return $out;
	}

	/** ფორმისა და მოთხოვნისთვის ყველა ავტომატური მონაცემი */
	public static function snapshot(array $ctx)
	{
		$main = self::mainProduct($ctx['products']);
		$contacts = self::contactNames($ctx['contacts']);
		$property = self::propertyInfo($ctx, $main);
		$similar = self::similar($main);
		if ($similar['avgKvm'] > 0 && $property['kvmPrice'] > 0)
		{
			$similar['kvmDiff'] = round($similar['avgKvm'] - $property['kvmPrice'], 2);
			$similar['kvmDiffPct'] = round(($similar['avgKvm'] - $property['kvmPrice']) * 100 / $property['kvmPrice'], 1);
		}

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
			'payments' => self::paymentsInfo($ctx['saleId']),
			'similar' => $similar,
		];
	}

	/** „ბინა #45, ბლოკი A3, სართული 5 (ტიპი A)" - პროდუქტის ტიპით (ბინა, პარკინგი...), უცნობზე „პროდუქტი" */
	public static function propertyText(array $p)
	{
		$parts = [];
		$kind = ($p['productType'] ?? '') !== '' ? $p['productType'] : 'პროდუქტი';
		$parts[] = $kind . ($p['number'] !== '' ? ' #' . $p['number'] : '');
		if ($p['block'] !== '')
		{
			$parts[] = 'ბლოკი ' . $p['block'];
		}
		if ($p['floor'] !== '')
		{
			$parts[] = 'სართული ' . $p['floor'];
		}
		$text = implode(', ', $parts);
		if (($p['type'] ?? '') !== '')
		{
			$text .= ' (ტიპი ' . $p['type'] . ')';
		}

		return $text;
	}

	public static function areaText(array $p)
	{
		$parts = [];
		if ($p['livingArea'] > 0)
		{
			$parts[] = 'საცხოვრებელი ' . self::numStr($p['livingArea']) . ' მ²';
		}
		if ($p['balconyArea'] > 0)
		{
			$parts[] = 'აივანი ' . self::numStr($p['balconyArea']) . ' მ²';
		}
		if ($p['terraceArea'] > 0)
		{
			$parts[] = 'ტერასა ' . self::numStr($p['terraceArea']) . ' მ²';
		}
		$total = $p['totalArea'] > 0 ? 'საერთო ' . self::numStr($p['totalArea']) . ' მ²' : 'საერთო -';

		return $total . ($parts ? ' (' . implode(', ', $parts) . ')' : '');
	}

	public static function paidText(array $pay)
	{
		if (!$pay['hasSchedule'] && $pay['paid'] <= 0)
		{
			return 'გრაფიკი და გადახდები არ არის';
		}

		return self::money($pay['paid']) . ' (ძირი ' . self::money($pay['paidPrincipal']) . ', პროცენტი ' . self::money($pay['paidInterest']) . '), '
			. $pay['months'] . ' თვე';
	}

	public static function similarText(array $s)
	{
		if ($s['label'] === '' && $s['note'] !== '')
		{
			return $s['note'];
		}
		$lines = [];
		if ($s['free'])
		{
			$line = 'თავისუფალი: ' . count($s['free']) . ' - ფასი ' . self::money($s['minPrice'])
				. ($s['maxPrice'] > $s['minPrice'] ? ' - ' . self::money($s['maxPrice']) : '');
			if ($s['avgKvm'] > 0)
			{
				$line .= ', საშუალო კვ.მ ' . self::money($s['avgKvm']);
				if (isset($s['kvmDiff']))
				{
					$line .= ' (ხელშეკრულებასთან ' . ($s['kvmDiff'] >= 0 ? '+' : '') . self::money($s['kvmDiff']) . ', '
						. ($s['kvmDiffPct'] >= 0 ? '+' : '') . $s['kvmDiffPct'] . '%)';
				}
			}
			$lines[] = $line;
		}
		else
		{
			$lines[] = $s['note'];
		}
		$lines[] = 'დაჯავშნილი: ' . $s['reserved'] . ', NFS: ' . $s['nfs'] . ', გაყიდული: ' . $s['sold'];

		return ($s['label'] !== '' ? $s['label'] . ': ' : '') . implode('; ', $lines);
	}

	/** მოთხოვნის მოკლე ტექსტი (BP-ის დავალება, ელფოსტა, სიის ველი) */
	public static function infoText(array $snap, $reason, $clientComment, $userId, $penalty = null, $percent = 0)
	{
		$p = $snap['property'];
		$pay = $snap['payments'];
		$lines = [
			'გაყიდული დილი #' . $snap['saleId'] . ' - ' . ($snap['client'] !== '' ? $snap['client'] : '-'),
			'ქონება: ' . self::propertyText($p),
			'ფართი: ' . self::areaText($p),
			'ხელშეკრულების ფასი: ' . self::money($p['contractPrice']) . ($p['kvmPrice'] > 0 ? ' (კვ.მ ' . self::money($p['kvmPrice']) . ')' : ''),
			'ხელშეკრულების თარიღი: ' . ($p['contractDate'] !== '' ? $p['contractDate'] : '-'),
			'გადახდილი: ' . self::paidText($pay),
		];
		if ($pay['hasSchedule'])
		{
			$lines[] = 'გრაფიკი: ჯამი ' . self::money($pay['total']) . ', დარჩენილი ' . self::money($pay['remaining'])
				. ', დაფარული გადახდები ' . $pay['paidRows'] . '/' . $pay['rowsCount']
				. ($pay['overdue'] > 0.004 ? ', ვადაგადაცილებული ' . self::money($pay['overdue']) : '');
		}
		if ($pay['restructurings'] > 0)
		{
			$lines[] = 'რესტრუქტურიზაცია: ' . $pay['restructurings'] . '-ჯერ';
		}
		$lines[] = 'მსგავსი ტიპი: ' . self::similarText($snap['similar']);
		$lines[] = '';
		if ($penalty !== null)
		{
			$lines[] = 'ჯარიმა: ' . self::penaltyText($penalty, $percent);
		}
		$lines[] = 'გაუქმების მიზეზი: ' . $reason;
		$lines[] = 'კლიენტის კომენტარი / მოთხოვნის აღწერა: ' . $clientComment;
		$lines[] = 'ინიციატორი: ' . self::userName($userId) . ', ' . $snap['at'];

		return implode("\n", $lines);
	}

	// ================================================================ create request

	public static function pendingRequestId($saleId)
	{
		$iblockId = self::iblockId();
		if (!$iblockId || (int)$saleId <= 0)
		{
			return 0;
		}
		$row = \CIBlockElement::GetList(['ID' => 'DESC'], [
			'IBLOCK_ID' => $iblockId,
			'PROPERTY_DEAL_ID' => (int)$saleId,
			'PROPERTY_STATUS' => self::PENDING_STATUSES,
			'CHECK_PERMISSIONS' => 'N',
		], false, ['nTopCount' => 1], ['ID'])->Fetch();

		return $row ? (int)$row['ID'] : 0;
	}

	/** შექმნა შეიძლება? შეცდომის ტექსტი ან '' */
	public static function createError(array $ctx, $userId)
	{
		if (!self::iblockId())
		{
			return 'ხელშეკრულების გაუქმების სია არ არის შექმნილი.';
		}
		if ($ctx['error'] !== '')
		{
			return $ctx['error'];
		}
		if (!self::canCreate($userId, $ctx))
		{
			return 'ხელშეკრულების გაუქმების მოთხოვნის უფლება არ გაქვთ.';
		}
		$pending = self::pendingRequestId($ctx['saleId']);
		if ($pending)
		{
			return 'ამ დილზე უკვე არის განსახილველი გაუქმების მოთხოვნა #' . $pending . '.';
		}
		// გადაცვლა (local/php_interface/include/propertyExchange.php) - ერთდროულად არ შეიძლება
		if (class_exists('PropertyExchange') && ($exchange = \PropertyExchange::pendingRequestId($ctx['saleId'], [\PropertyExchange::STATUS_STAGE1, \PropertyExchange::STATUS_STAGE2])))
		{
			return 'ამ დილზე განხილვაშია გადაცვლის მოთხოვნა #' . $exchange . ' - გაუქმება მის დასრულებამდე შეუძლებელია.';
		}

		return '';
	}

	/**
	 * @param array $input reason, clientComment
	 * @return array ['ok' => bool, 'id' => int, 'error' => string]
	 */
	public static function createRequest($dealId, $userId, array $input)
	{
		$userId = (int)$userId;
		$ctx = self::context($dealId, true);
		$error = self::createError($ctx, $userId);
		if ($error !== '')
		{
			return ['ok' => false, 'error' => $error];
		}
		$reason = self::cleanText($input['reason'] ?? '', 2000);
		$clientComment = self::cleanText($input['clientComment'] ?? '', 5000);
		if ($reason === '')
		{
			return ['ok' => false, 'error' => 'შეავსეთ გაუქმების მიზეზი.'];
		}
		if ($clientComment === '')
		{
			return ['ok' => false, 'error' => 'შეავსეთ კლიენტის კომენტარი / მოთხოვნის აღწერა.'];
		}

		$snap = self::snapshot($ctx);
		$p = $snap['property'];
		$pay = $snap['payments'];
		$info = self::infoText($snap, $reason, $clientComment, $userId);
		$now = \ConvertTimeStamp(time(), 'FULL');
		$history = [self::historyEntry('შეიქმნა მოთხოვნა, გაიგზავნა I ეტაპზე', $userId, '')];
		$props = [
			'DEAL' => $ctx['saleId'],
			'DEAL_ID' => $ctx['saleId'],
			'AS_DEAL_ID' => $ctx['asId'],
			'CONTACT_IDS' => implode(',', $ctx['contacts']),
			'PRODUCT_IDS' => implode(',', array_column($ctx['products'], 'id')),
			'STATUS' => self::STATUS_STAGE1,
			'PROPERTY' => self::propertyText($p),
			'REASON' => $reason,
			'CLIENT_COMMENT' => $clientComment,
			'REQUEST_DATE' => $now,
			'INITIATOR' => $userId,
			'CONTRACT_PRICE' => $p['contractPrice'],
			'PAID_AMOUNT' => $pay['paid'],
			'PAID_PRINCIPAL' => $pay['paidPrincipal'],
			'PAID_INTEREST' => $pay['paidInterest'],
			'PAID_MONTHS' => $pay['months'],
			'SIMILAR_INFO' => self::similarText($snap['similar']),
			'INFO_TEXT' => $info,
			'DATA_JSON' => json_encode($snap, JSON_UNESCAPED_UNICODE),
			'HISTORY_JSON' => json_encode($history, JSON_UNESCAPED_UNICODE),
		];
		$el = new \CIBlockElement();
		self::$internalWrite = true;
		$id = $el->Add([
			'IBLOCK_ID' => self::iblockId(),
			'NAME' => mb_substr('ხელშეკრულების გაუქმება - დილი #' . $ctx['saleId'] . ' - ' . self::propertyText($p)
				. ($snap['client'] !== '' ? ' - ' . $snap['client'] : ''), 0, 250),
			'ACTIVE' => 'Y',
			'CREATED_BY' => $userId,
			'MODIFIED_BY' => $userId,
			'PROPERTY_VALUES' => $props,
		], false, false);
		self::$internalWrite = false;
		if (!$id)
		{
			return ['ok' => false, 'error' => 'მოთხოვნის შენახვა ვერ მოხერხდა: ' . $el->LAST_ERROR];
		}
		$id = (int)$id;

		$wfError = '';
		$wfId = self::startWorkflow($id, $ctx, $snap, $userId, $reason, $info, $wfError);
		if (!$wfId)
		{
			self::$internalWrite = true;
			\CIBlockElement::Delete($id);
			self::$internalWrite = false;
			self::log("request for deal {$ctx['saleId']} not created, BP failed: $wfError");

			return ['ok' => false, 'error' => 'დასადასტურებელი ბიზნეს პროცესი ვერ გაეშვა' . ($wfError !== '' ? ': ' . $wfError : '.')];
		}
		self::setProps($id, ['WORKFLOW_ID' => $wfId]);

		self::comment(self::dealIds($ctx['saleId'], $ctx['asId']), '[B]ხელშეკრულების გაუქმების მოთხოვნა #' . $id . '[/B] - ' . self::propertyText($p)
			. "\nგაუქმების მიზეზი: " . $reason
			. "\nკლიენტის კომენტარი: " . $clientComment
			. "\nხელშეკრულების ფასი: " . self::money($p['contractPrice']) . ', გადახდილი: ' . self::paidText($pay)
			. "\nინიციატორი: " . self::userName($userId)
			. "\nგაიგზავნა I ეტაპზე (" . self::usersText(self::APPROVERS_1) . ')'
			. "\n" . self::viewUrl($id), $userId);
		self::log("request $id created for deal {$ctx['saleId']} (as {$ctx['asId']}) by $userId, wf $wfId");

		return ['ok' => true, 'id' => $id];
	}

	// ================================================================ 3 ეტაპი: მოთხოვნა -> დოკუმენტი -> ხელმოწერილი დოკუმენტი + BP

	/** „მომზადების" ჩანაწერი (სტატუსი STATUS_DRAFT) ამ გაყიდული დილისთვის, ან null */
	public static function draftRecord($saleId)
	{
		$iblockId = self::iblockId();
		if (!$iblockId || (int)$saleId <= 0)
		{
			return null;
		}
		$res = \CIBlockElement::GetList(['ID' => 'DESC'], [
			'IBLOCK_ID' => $iblockId,
			'PROPERTY_DEAL_ID' => (int)$saleId,
			'PROPERTY_STATUS' => self::STATUS_DRAFT,
			'CHECK_PERMISSIONS' => 'N',
		], false, ['nTopCount' => 1], ['ID', 'IBLOCK_ID', 'NAME', 'DATE_CREATE']);
		$ob = $res->GetNextElement();

		return $ob ? self::requestFromElement($ob) : null;
	}

	/**
	 * პროცესის მდგომარეობა (ინახება „მომზადების" ჩანაწერში, ამიტომ პოპაპის დახურვის შემდეგაც ნარჩუნდება):
	 *  stage ''         - ეტაპი 1 (ფორმა)
	 *        'form'     - მოთხოვნა შენახულია -> ეტაპი 2
	 *        'document' - დოკუმენტი დაგენერირდა -> ეტაპი 3; ეტაპი 1 დაბლოკილია
	 * BP-ის გაშვების შემდეგ ჩანაწერი აღარ არის „მომზადება" (I ეტაპი...) -> ახალი პროცესი მის დასრულებამდე შეუძლებელია (createError).
	 */
	public static function flowState($saleId)
	{
		$st = ['stage' => '', 'recordId' => 0, 'reason' => '', 'clientComment' => '', 'penaltyMode' => '', 'penalty' => 0.0, 'penaltyPercent' => 0.0, 'docs' => []];
		$draft = self::draftRecord($saleId);
		if (!$draft)
		{
			return $st;
		}
		$flow = (array)($draft['DATA']['flow'] ?? []);
		$st['stage'] = (string)($flow['stage'] ?? 'form');
		$st['recordId'] = (int)$draft['ID'];
		$st['reason'] = (string)($draft['REASON'] ?? '');
		$st['clientComment'] = (string)($draft['CLIENT_COMMENT'] ?? '');
		$st['penalty'] = round((float)($draft['PENALTY'] ?? 0), 2);
		$st['penaltyMode'] = (string)($flow['penaltyMode'] ?? ($st['penalty'] > 0 ? 'with' : 'without'));
		$st['penaltyPercent'] = round((float)($flow['penaltyPercent'] ?? 0), 2);
		$st['docs'] = array_values((array)($flow['docs'] ?? []));

		return $st;
	}

	/** „ჯარიმით - $1,500.00 (5%)" / „უჯარიმოდ" */
	public static function penaltyText($penalty, $percent = 0)
	{
		if ((float)$penalty <= 0)
		{
			return 'უჯარიმოდ';
		}
		$pct = (float)$percent > 0 ? ' (' . rtrim(rtrim(number_format((float)$percent, 2, '.', ''), '0'), '.') . '%)' : '';

		return 'ჯარიმით - ' . self::money($penalty) . $pct;
	}

	/** მოთხოვნის ჯარიმის % (DATA_JSON -> flow) */
	public static function penaltyPercent(array $request)
	{
		return (float)($request['DATA']['flow']['penaltyPercent'] ?? 0);
	}

	/** მოთხოვნის თვისებები (ეტაპი 1 და გაგზავნისას განახლება) */
	private static function requestProps(array $ctx, array $snap, $reason, $clientComment, $userId, $status, array $flow, array $history, $penalty = 0.0, $percent = 0.0)
	{
		$p = $snap['property'];
		$pay = $snap['payments'];
		$data = $snap;
		$data['flow'] = $flow;

		return [
			'DEAL' => $ctx['saleId'],
			'DEAL_ID' => $ctx['saleId'],
			'AS_DEAL_ID' => $ctx['asId'],
			'CONTACT_IDS' => implode(',', $ctx['contacts']),
			'PRODUCT_IDS' => implode(',', array_column($ctx['products'], 'id')),
			'STATUS' => $status,
			'PROPERTY' => self::propertyText($p),
			'REASON' => $reason,
			'CLIENT_COMMENT' => $clientComment,
			'REQUEST_DATE' => \ConvertTimeStamp(time(), 'FULL'),
			'INITIATOR' => (int)$userId,
			'CONTRACT_PRICE' => $p['contractPrice'],
			'PAID_AMOUNT' => $pay['paid'],
			'PAID_PRINCIPAL' => $pay['paidPrincipal'],
			'PAID_INTEREST' => $pay['paidInterest'],
			'PAID_MONTHS' => $pay['months'],
			'SIMILAR_INFO' => self::similarText($snap['similar']),
			'PENALTY' => round((float)$penalty, 2),
			'INFO_TEXT' => self::infoText($snap, $reason, $clientComment, $userId, $penalty, $percent),
			'DATA_JSON' => json_encode($data, JSON_UNESCAPED_UNICODE),
			'HISTORY_JSON' => json_encode($history, JSON_UNESCAPED_UNICODE),
		];
	}

	/** „მომზადების" ჩანაწერის flow-ს განახლება (DATA_JSON) */
	private static function updateFlow(array $draft, array $patch, array $props = [])
	{
		$data = (array)$draft['DATA'];
		$data['flow'] = array_merge((array)($data['flow'] ?? []), $patch);
		$props['DATA_JSON'] = json_encode($data, JSON_UNESCAPED_UNICODE);
		self::setProps($draft['ID'], $props);
	}

	/**
	 * ეტაპი 1: გაუქმების მიზეზი + კლიენტის კომენტარი -> „მომზადების" ჩანაწერი (BP ჯერ არ ეშვება).
	 * დოკუმენტის გენერაციის შემდეგ ეტაპი 1 დაბლოკილია.
	 */
	public static function saveDraft($dealId, $userId, array $input)
	{
		$userId = (int)$userId;
		$ctx = self::context($dealId, true);
		$error = self::createError($ctx, $userId);
		if ($error !== '')
		{
			return ['ok' => false, 'error' => $error];
		}
		$st = self::flowState($ctx['saleId']);
		if ($st['stage'] === 'document')
		{
			return ['ok' => false, 'error' => 'დოკუმენტი უკვე დაგენერირდა - მოთხოვნის შეცვლა აღარ შეიძლება. ატვირთეთ ხელმოწერილი დოკუმენტი (ეტაპი 3).'];
		}
		$reason = self::cleanText($input['reason'] ?? '', 2000);
		$clientComment = self::cleanText($input['clientComment'] ?? '', 5000);
		if ($reason === '')
		{
			return ['ok' => false, 'error' => 'შეავსეთ გაუქმების მიზეზი.'];
		}
		if ($clientComment === '')
		{
			return ['ok' => false, 'error' => 'შეავსეთ კლიენტის კომენტარი / მოთხოვნის აღწერა.'];
		}
		$penaltyMode = (string)($input['penaltyMode'] ?? '');
		if (!in_array($penaltyMode, ['with', 'without'], true))
		{
			return ['ok' => false, 'error' => 'აირჩიეთ: ჯარიმით თუ უჯარიმოდ.'];
		}
		$penalty = 0.0;
		$percent = 0.0;
		$snap = self::snapshot($ctx);
		if ($penaltyMode === 'with')
		{
			// თანხა ($) ან პროცენტი (%) ხელშეკრულების ფასიდან; ორივე შევსებულია - თანხა უპირატესია
			$penalty = round(self::num($input['penaltyAmount'] ?? 0), 2);
			$percent = round(self::num($input['penaltyPercent'] ?? 0), 2);
			$price = (float)$snap['property']['contractPrice'];
			if ($percent > 100)
			{
				return ['ok' => false, 'error' => 'პროცენტი 100-ზე მეტი ვერ იქნება.'];
			}
			if ($penalty <= 0 && $percent > 0 && $price > 0)
			{
				$penalty = round($price * $percent / 100, 2);
			}
			elseif ($penalty > 0 && $percent <= 0 && $price > 0)
			{
				$percent = round($penalty / $price * 100, 2);
			}
			if ($penalty <= 0)
			{
				return ['ok' => false, 'error' => 'მიუთითეთ ჯარიმის თანხა ან პროცენტი.'];
			}
		}
		$draft = $st['recordId'] ? self::getRequest($st['recordId']) : null;
		$history = $draft ? $draft['HISTORY'] : [];
		$history[] = self::historyEntry($draft ? 'მოთხოვნა განახლდა (მომზადება)' : 'მოთხოვნა შეიქმნა (მომზადება) - ელოდება დოკუმენტს', $userId, '');
		$props = self::requestProps($ctx, $snap, $reason, $clientComment, $userId, self::STATUS_DRAFT,
			['stage' => 'form', 'docs' => [], 'penaltyMode' => $penaltyMode, 'penaltyPercent' => $percent], $history, $penalty, $percent);
		$name = mb_substr('ხელშეკრულების გაუქმება (მომზადება) - დილი #' . $ctx['saleId'] . ' - ' . self::propertyText($snap['property'])
			. ($snap['client'] !== '' ? ' - ' . $snap['client'] : ''), 0, 250);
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

	/** ეტაპი 2: შაბლონი (მხოლოდ DOC_ID) */
	public static function docTemplates()
	{
		if (!function_exists('cc_parseDocMeta'))
		{
			require_once Application::getDocumentRoot() . '/custom/ownerchange/lib_docgen.php';
		}
		$row = Application::getConnection()->query('SELECT ID, NAME, FILE_ID FROM b_disk_object WHERE ID = ' . (int)self::DOC_ID)->fetch();
		if (!$row || (int)$row['FILE_ID'] <= 0)
		{
			return [];
		}
		$meta = cc_parseDocMeta((string)$row['NAME']) ?: ['display_name' => (string)$row['NAME'], 'filter_langs' => []];
		$meta['ID'] = (int)$row['ID'];
		$meta['FILE_ID'] = (int)$row['FILE_ID'];
		$meta['display_name'] = preg_replace('/\.docx?$/iu', '', (string)$meta['display_name']);

		return [$meta];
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

	/** ფაილი ამ დილის „მომზადების" პროცესს ეკუთვნის? */
	public static function docAllowed($saleId, $fileId)
	{
		return self::docName($saleId, $fileId) !== '';
	}

	public static function docName($saleId, $fileId)
	{
		foreach (self::flowState($saleId)['docs'] as $doc)
		{
			if ((int)$doc['fileId'] === (int)$fileId && (int)$fileId > 0)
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
	 * ეტაპი 3: ხელმოწერილი დოკუმენტი -> „მომზადება" ხდება მოთხოვნა (I ეტაპი) და ეშვება BP, პარამეტრი BP_DOC_PARAM = ფაილი.
	 * @param array $file $_FILES['signed']
	 */
	public static function submitSigned($dealId, $userId, array $file, $confirmed)
	{
		$userId = (int)$userId;
		$ctx = self::context($dealId, true);
		$error = self::createError($ctx, $userId);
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
		$fileId = (int)\CFile::SaveFile([
			'name' => $name,
			'size' => (int)$file['size'],
			'tmp_name' => (string)$file['tmp_name'],
			'type' => (string)$file['type'],
			'MODULE_ID' => 'crm',
		], 'contract_cancel');
		if ($fileId <= 0)
		{
			return ['ok' => false, 'error' => 'ფაილი ვერ შეინახა.'];
		}

		$draft = self::getRequest($st['recordId']);
		$reason = $st['reason'];
		$clientComment = $st['clientComment'];
		$snap = self::snapshot($ctx); // გადახდები გაგზავნის მომენტისთვის
		$signed = ['fileId' => $fileId, 'name' => $name, 'at' => date('d/m/Y H:i')];
		$history = $draft['HISTORY'];
		$history[] = self::historyEntry('ატვირთა ხელმოწერილი დოკუმენტი, მოთხოვნა გაიგზავნა დასადასტურებლად', $userId, $name);
		$props = self::requestProps($ctx, $snap, $reason, $clientComment, $userId, self::STATUS_STAGE1,
			['stage' => 'sent', 'docs' => $st['docs'], 'signed' => $signed, 'penaltyMode' => $st['penaltyMode'], 'penaltyPercent' => $st['penaltyPercent']],
			$history, $st['penalty'], $st['penaltyPercent']);
		$fileArr = \CFile::MakeFileArray($fileId);
		if ($fileArr && self::hasProperty('SIGNED_DOC'))
		{
			$fileArr['name'] = $name;
			$fileArr['MODULE_ID'] = 'iblock';
			$props['SIGNED_DOC'] = ['VALUE' => $fileArr];
		}
		$id = (int)$st['recordId'];
		self::$internalWrite = true;
		(new \CIBlockElement())->Update($id, [
			'NAME' => mb_substr('ხელშეკრულების გაუქმება - დილი #' . $ctx['saleId'] . ' - ' . self::propertyText($snap['property'])
				. ($snap['client'] !== '' ? ' - ' . $snap['client'] : ''), 0, 250),
			'MODIFIED_BY' => $userId,
		]);
		\CIBlockElement::SetPropertyValuesEx($id, self::iblockId(), $props);
		self::$internalWrite = false;

		$wfError = '';
		$info = $props['INFO_TEXT'];
		$wfId = self::startWorkflow($id, $ctx, $snap, $userId, $reason, $info, $wfError, [self::BP_DOC_PARAM => $fileId, 'penalty' => self::penaltyText($st['penalty'], $st['penaltyPercent'])]);
		if (!$wfId)
		{
			// უკან: „მომზადება", ეტაპი 3
			$back = self::getRequest($id);
			$data = (array)$back['DATA'];
			$data['flow'] = ['stage' => 'document', 'docs' => $st['docs'], 'penaltyMode' => $st['penaltyMode'], 'penaltyPercent' => $st['penaltyPercent']];
			self::setProps($id, ['STATUS' => self::STATUS_DRAFT, 'DATA_JSON' => json_encode($data, JSON_UNESCAPED_UNICODE)]);
			\CFile::Delete($fileId);
			self::log("request $id for deal {$ctx['saleId']}: BP failed: $wfError");

			return ['ok' => false, 'error' => 'დასადასტურებელი ბიზნეს პროცესი ვერ გაეშვა' . ($wfError !== '' ? ': ' . $wfError : '.')];
		}
		self::setProps($id, ['WORKFLOW_ID' => $wfId]);

		$p = $snap['property'];
		$pay = $snap['payments'];
		self::comment(self::dealIds($ctx['saleId'], $ctx['asId']), '[B]ხელშეკრულების გაუქმების მოთხოვნა #' . $id . '[/B] - ' . self::propertyText($p)
			. ($snap['client'] !== '' ? "\nკლიენტი: " . $snap['client'] : '')
			. "\n[B]ჯარიმა: " . self::penaltyText($st['penalty'], $st['penaltyPercent']) . '[/B]'
			. "\nგაუქმების მიზეზი: " . $reason
			. "\nკლიენტის კომენტარი: " . $clientComment
			. "\nხელშეკრულების ფასი: " . self::money($p['contractPrice']) . ', გადახდილი: ' . self::paidText($pay)
			. "\nხელმოწერილი დოკუმენტი: [URL=" . self::BASE_URL . \CFile::GetPath($fileId) . ']' . $name . '[/URL]'
			. "\nინიციატორი: " . self::userName($userId)
			. "\nგაიგზავნა დასადასტურებლად (" . self::usersText(self::APPROVERS_1) . ')'
			. "\n" . self::viewUrl($id), $userId);
		self::log("request $id sent for deal {$ctx['saleId']} (as {$ctx['asId']}) by $userId, signed file $fileId, wf $wfId");

		return ['ok' => true, 'id' => $id];
	}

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

	private static function startWorkflow($elementId, array $ctx, array $snap, $userId, $reason, $info, &$error, array $extra = [])
	{
		$templateId = self::BP_TEMPLATE_ID ?: (int)\COption::GetOptionString('crm', self::BP_OPTION, '0');
		if ($templateId <= 0)
		{
			$error = 'BP შაბლონი არ არის მითითებული (ContractCancel::BP_TEMPLATE_ID)';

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
			if ($ctx[$key] && (int)$ctx[$key]['ASSIGNED_BY_ID'] > 0)
			{
				$notify[] = (int)$ctx[$key]['ASSIGNED_BY_ID'];
			}
		}
		if (!$notify)
		{
			$notify[] = (int)$userId;
		}
		$p = $snap['property'];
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
				'productsLink' => self::PRODUCTS_URL,
				'requestInfo' => $info,
				'clientName' => $snap['client'] !== '' ? $snap['client'] : '-',
				'productType' => ($p['productType'] ?? '') !== '' ? $p['productType'] : 'პროდუქტი',
				'block' => $p['block'] !== '' ? $p['block'] : '-',
				'floor' => $p['floor'] !== '' ? $p['floor'] : '-',
				'flat' => $p['number'] !== '' ? $p['number'] : '-',
				'reason' => $reason,
				'notifyUsers' => self::bpUsers($notify, $test),
				'approvers1' => self::bpUsers(self::APPROVERS_1, $test),
				'approvers2' => self::bpUsers(self::APPROVERS_2, $test),
				'approvers3' => self::bpUsers(self::APPROVERS_3, $test),
				'priceCheckers' => self::bpUsers(self::PRICE_CHECKERS, $test),
			] + $extra,
			$errors
		);
		if (!$wfId)
		{
			$msgs = [];
			foreach ((array)$errors as $e)
			{
				$msgs[] = is_array($e) ? ($e['message'] ?? json_encode($e, JSON_UNESCAPED_UNICODE)) : (string)$e;
			}
			$error = implode('; ', $msgs);

			return '';
		}

		return (string)$wfId;
	}

	// ================================================================ BP steps (BP/contract_cancel.php)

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

	/**
	 * I ეტაპის დასტური: ContractCancel::bpFirstApproval($this).
	 * ცვლადები: decisionUser, decisionComment (I ეტაპის ბლოკის InfoUser / Comments), penaltyAmount (ჯარიმა, ბლოკის ველი).
	 * იწერება STAGE1_*, PENALTY, სტატუსი -> II ეტაპი; ცვლადი stage1Info - II ეტაპის დავალებისთვის.
	 */
	public static function bpFirstApproval($activity)
	{
		$root = $activity->GetRootActivity();
		$elementId = self::bpElementId($activity);
		$userId = self::bpUserId($root->GetVariable('decisionUser'));
		$comment = trim((string)$root->GetVariable('decisionComment'));
		$penalty = round(max(0.0, self::num($root->GetVariable('penaltyAmount'))), 2);
		$request = self::getRequest($elementId);
		if (!$request || $request['STATUS'] !== self::STATUS_STAGE1)
		{
			return;
		}
		self::setProps($elementId, [
			'STATUS' => self::STATUS_STAGE2,
			'STAGE1_APPROVER' => $userId,
			'STAGE1_DATE' => \ConvertTimeStamp(time(), 'FULL'),
			'STAGE1_COMMENT' => $comment,
			'PENALTY' => $penalty,
		]);
		$penaltyText = $penalty > 0 ? self::money($penalty) : 'უჯარიმოდ ($0)';
		self::addHistory($elementId, 'I ეტაპი დადასტურდა, ჯარიმა: ' . $penaltyText . ' - გაიგზავნა II ეტაპზე', $userId, $comment);
		$approvedBy = 'I ეტაპი დაადასტურა: ' . self::userName($userId) . ' (' . date('d/m/Y H:i') . ')';
		$commentLine = "\nკომენტარი: " . ($comment !== '' ? $comment : '-');
		// დავალების აღწერისთვის (BB-კოდი: ჯარიმა მსხვილად და წითლად) და ელფოსტა/შეტყობინებისთვის (უბრალო ტექსტი)
		self::bpSet($root, 'stage1Info', $approvedBy . "\n[B][COLOR=" . self::PENALTY_COLOR . ']ჯარიმის თანხა: ' . $penaltyText . '[/COLOR][/B]' . $commentLine);
		self::bpSet($root, 'stage1InfoText', $approvedBy . "\nჯარიმის თანხა: " . $penaltyText . $commentLine);
		self::comment(self::dealIds($request['DEAL_ID'], $request['AS_DEAL_ID']), 'ხელშეკრულების გაუქმების მოთხოვნა #' . $elementId
			. ': I ეტაპი დადასტურდა (' . self::userName($userId) . ').'
			. "\n[B]ჯარიმის თანხა: " . $penaltyText . '[/B]'
			. ($comment !== '' ? "\nკომენტარი: " . $comment : '')
			. "\nგაიგზავნა II ეტაპზე (" . self::usersText(self::APPROVERS_2) . ')'
			. "\n" . self::viewUrl($elementId), $userId ?: 1);
		self::log("request $elementId stage 1 approved by $userId, penalty $penalty");
	}

	/**
	 * II ეტაპის დასტური: ContractCancel::bpSecondApproval($this). ცვლადები: decisionUser, decisionComment.
	 * იწერება APPROVER / DECISION_*, სტატუსი ხდება „III ეტაპი" (ინიციატორის დასტური); ცვლადები stage2Info (BB-კოდით,
	 * III ეტაპის დავალებისთვის) და stage2InfoText (ელფოსტა/შეტყობინება).
	 */
	public static function bpSecondApproval($activity)
	{
		$root = $activity->GetRootActivity();
		$elementId = self::bpElementId($activity);
		$userId = self::bpUserId($root->GetVariable('decisionUser'));
		$comment = trim((string)$root->GetVariable('decisionComment'));
		$request = self::getRequest($elementId);
		if (!$request || $request['STATUS'] !== self::STATUS_STAGE2)
		{
			return;
		}
		self::setProps($elementId, [
			'STATUS' => self::STATUS_STAGE3,
			'APPROVER' => $userId,
			'DECISION_DATE' => \ConvertTimeStamp(time(), 'FULL'),
			'DECISION_COMMENT' => $comment,
		]);
		self::addHistory($elementId, 'II ეტაპი დადასტურდა - გაიგზავნა III ეტაპზე (ინიციატორის დასტური)', $userId, $comment);
		$approvedBy = 'II ეტაპი დაადასტურა: ' . self::userName($userId) . ' (' . date('d/m/Y H:i') . ')';
		$commentLine = "\nკომენტარი: " . ($comment !== '' ? $comment : '-');
		self::bpSet($root, 'stage2Info', '[B]' . $approvedBy . '[/B]' . $commentLine);
		self::bpSet($root, 'stage2InfoText', $approvedBy . $commentLine);
		self::comment(self::dealIds($request['DEAL_ID'], $request['AS_DEAL_ID']), 'ხელშეკრულების გაუქმების მოთხოვნა #' . $elementId
			. ': II ეტაპი დადასტურდა (' . self::userName($userId) . ').'
			. ($comment !== '' ? "\nკომენტარი: " . $comment : '')
			. "\nგაიგზავნა III ეტაპზე - ინიციატორის დასტური (" . self::usersText(self::APPROVERS_3) . ')'
			. "\n" . self::viewUrl($elementId), $userId ?: 1);
		self::log("request $elementId stage 2 approved by $userId");
	}

	/**
	 * III ეტაპი - ინიციატორის დასტური („დადასტურება" - გაუქმება) ან უარყოფა ნებისმიერ ეტაპზე: ContractCancel::bpDecision($this, true|false).
	 * ცვლადები: decisionUser, decisionComment. შედეგი: decisionResult (ტექსტი), cancelDone (Y - გაუქმდა,
	 * ფასის გადამოწმების დავალება მხოლოდ მაშინ იქმნება).
	 */
	public static function bpDecision($activity, $approved)
	{
		$root = $activity->GetRootActivity();
		$elementId = self::bpElementId($activity);
		$userId = self::bpUserId($root->GetVariable('decisionUser'));
		$comment = trim((string)$root->GetVariable('decisionComment'));
		$result = $approved ? self::approve($elementId, $userId, $comment) : self::reject($elementId, $userId, $comment);
		self::bpSet($root, 'decisionResult', $result['text']);
		self::bpSet($root, 'cancelDone', !empty($result['done']) ? 'Y' : 'N');

		return $result['text'];
	}

	/**
	 * ფასის გადამოწმება (გაუქმების შემდეგ): ContractCancel::bpPriceCheck($this, true|false).
	 * იწერება გაუქმებულ დილზე (თაიმლაინი) და მოთხოვნის ისტორიაში, პროდუქტის მიმდინარე ფასით.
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
		$prices = [];
		foreach (self::loadProducts(array_filter(array_map('intval', explode(',', (string)$request['PRODUCT_IDS'])))) as $p)
		{
			$prices[] = trim($p['productType'] . ' #' . $p['number']) . ': ' . self::money($p['price'])
				. ($p['kvmPrice'] > 0 ? ' (კვ.მ ' . self::money($p['kvmPrice']) . ')' : '') . ', სტატუსი: ' . ($p['status'] !== '' ? $p['status'] : '-');
		}
		$priceText = $prices ? implode('; ', $prices) : '-';
		self::addHistory($elementId, 'ახალი ფასის გადამოწმება: ' . mb_strtolower($resultText) . ' (ფასი: ' . $priceText . ')', $userId, $comment);
		self::comment(self::dealIds($request['DEAL_ID'], $request['AS_DEAL_ID']), '[B]გაუქმებული პროდუქტის ახალი ფასის გადამოწმება: ' . $resultText . '[/B]'
			. "\nგადაამოწმა: " . self::userName($userId)
			. "\nკომენტარი: " . ($comment !== '' ? $comment : '-')
			. "\nპროდუქტის ფასი ამ მომენტში: " . $priceText
			. "\nმოთხოვნა #" . $elementId . ': ' . self::viewUrl($elementId), $userId ?: 1);
		self::log("request $elementId price check " . ($approved ? 'approved' : 'rejected') . " by $userId");
	}

	/** @return array ['text' => string, 'done' => bool] */
	public static function approve($elementId, $userId, $comment = '')
	{
		$request = self::getRequest($elementId);
		if (!$request)
		{
			return ['text' => 'მოთხოვნა #' . (int)$elementId . ' ვერ მოიძებნა.', 'done' => false];
		}
		// ერთი დასტური (STATUS_STAGE1). ძველი 3-ეტაპიანი მოთხოვნები - III ეტაპზე
		$single = $request['STATUS'] === self::STATUS_STAGE1;
		if (!$single && $request['STATUS'] !== self::STATUS_STAGE3)
		{
			return ['text' => 'მოთხოვნა #' . (int)$elementId . ' არ ელოდება დასტურს (' . $request['STATUS'] . ').', 'done' => false];
		}
		self::setProps($elementId, $single
			? ['APPROVER' => $userId, 'DECISION_DATE' => \ConvertTimeStamp(time(), 'FULL'), 'DECISION_COMMENT' => $comment]
			: ['STAGE3_APPROVER' => $userId, 'STAGE3_DATE' => \ConvertTimeStamp(time(), 'FULL'), 'STAGE3_COMMENT' => $comment]);
		self::addHistory($elementId, $single ? 'დადასტურდა' : 'III ეტაპი დადასტურდა - ინიციატორის დასტური (საბოლოო)', $userId, $comment);
		$data = $request['DATA'];
		$p = $data['property'] ?? [];
		$propertyText = $p ? self::propertyText($p) : (string)$request['PROPERTY'];
		$penalty = (float)$request['PENALTY'];

		try
		{
			$applied = self::execute($request, $userId);
			self::setProps($elementId, [
				'STATUS' => self::STATUS_DONE,
				'CANCEL_DATE' => \ConvertTimeStamp(time(), 'FULL'),
				'APPLIED_JSON' => json_encode($applied, JSON_UNESCAPED_UNICODE),
			]);
			$summary = self::appliedText($applied);
			self::addHistory($elementId, 'ხელშეკრულება გაუქმდა: ' . $summary, 0, '');

			// ისტორია ორივე დილზე და კლიენტზე (კონტაქტზე) - რა პროდუქტი ჰქონდა შეძენილი
			$pay = $data['payments'] ?? null;
			$lines = ['[B]ხელშეკრულება გაუქმდა[/B] - ' . $propertyText];
			if ($p)
			{
				$lines[] = 'ფართი: ' . self::areaText($p);
				$lines[] = 'ხელშეკრულების ფასი: ' . self::money($p['contractPrice']) . ($p['kvmPrice'] > 0 ? ' (კვ.მ ' . self::money($p['kvmPrice']) . ')' : '')
					. ', ხელშეკრულების თარიღი: ' . ($p['contractDate'] !== '' ? $p['contractDate'] : '-');
			}
			if ($pay)
			{
				$lines[] = 'გადახდილი (მოთხოვნისას): ' . self::paidText($pay);
			}
			$lines[] = '[B]ჯარიმა: ' . self::penaltyText($penalty, self::penaltyPercent($request)) . '[/B]';
			$lines[] = 'გაუქმების მიზეზი: ' . $request['REASON'];
			if ($single)
			{
				$lines[] = 'დაადასტურა: ' . self::userName($userId) . ($comment !== '' ? ' - ' . $comment : '');
			}
			else
			{
				$lines[] = 'I ეტაპი: ' . self::userName($request['STAGE1_APPROVER']) . ($request['STAGE1_COMMENT'] !== '' ? ' - ' . $request['STAGE1_COMMENT'] : '');
				$lines[] = 'II ეტაპი: ' . self::userName($request['APPROVER']) . ($request['DECISION_COMMENT'] !== '' ? ' - ' . $request['DECISION_COMMENT'] : '');
				$lines[] = 'III ეტაპი (ინიციატორის დასტური): ' . self::userName($userId) . ($comment !== '' ? ' - ' . $comment : '');
			}
			$lines[] = $summary;
			$lines[] = 'ინიციატორი: ' . self::userName($request['INITIATOR']);
			$lines[] = 'დეტალურად: ' . self::viewUrl($elementId);
			$contacts = array_filter(array_map('intval', explode(',', (string)$request['CONTACT_IDS'])));
			self::comment(self::dealIds($request['DEAL_ID'], $request['AS_DEAL_ID']), implode("\n", $lines), $userId ?: 1, $contacts);
			self::log("request $elementId approved by $userId: $summary");

			return [
				'text' => 'ხელშეკრულება გაუქმდა (' . $propertyText . '): ' . $summary,
				'done' => true,
			];
		}
		catch (\Throwable $e)
		{
			self::setProps($elementId, ['STATUS' => self::STATUS_FAILED]);
			self::addHistory($elementId, 'შეცდომა: გაუქმება ვერ შესრულდა', 0, $e->getMessage());
			self::comment(self::dealIds($request['DEAL_ID'], $request['AS_DEAL_ID']), 'ხელშეკრულების გაუქმების მოთხოვნა #' . $elementId
				. ' დადასტურდა (' . self::userName($userId) . '), მაგრამ გაუქმება ვერ შესრულდა: ' . $e->getMessage()
				. "\n" . self::viewUrl($elementId), $userId ?: 1);
			self::log("request $elementId approve FAILED: " . $e->getMessage());

			return ['text' => 'მოთხოვნა #' . $elementId . ' დადასტურდა, მაგრამ გაუქმება ვერ შესრულდა: ' . $e->getMessage(), 'done' => false];
		}
	}

	/** @return array ['text' => string, 'done' => false] */
	public static function reject($elementId, $userId, $comment = '')
	{
		$request = self::getRequest($elementId);
		if (!$request)
		{
			return ['text' => 'მოთხოვნა #' . (int)$elementId . ' ვერ მოიძებნა.', 'done' => false];
		}
		if (!in_array($request['STATUS'], self::PENDING_STATUSES, true))
		{
			return ['text' => 'მოთხოვნა #' . (int)$elementId . ' უკვე განხილულია (' . $request['STATUS'] . ').', 'done' => false];
		}
		$stageTexts = [self::STATUS_STAGE1 => '', self::STATUS_STAGE2 => 'II ეტაპზე', self::STATUS_STAGE3 => 'III ეტაპზე (ინიციატორის დასტური)'];
		$stageText = $stageTexts[$request['STATUS']] ?? '';
		$now = \ConvertTimeStamp(time(), 'FULL');
		// III ეტაპზე II ეტაპის დამდასტურებელი (APPROVER) რჩება, უარყოფა იწერება STAGE3_*-ში
		self::setProps($elementId, $request['STATUS'] === self::STATUS_STAGE3
			? ['STATUS' => self::STATUS_REJECTED, 'STAGE3_APPROVER' => $userId, 'STAGE3_DATE' => $now, 'STAGE3_COMMENT' => $comment]
			: ['STATUS' => self::STATUS_REJECTED, 'APPROVER' => $userId, 'DECISION_DATE' => $now, 'DECISION_COMMENT' => $comment]);
		self::addHistory($elementId, trim('უარყოფილია ' . $stageText), $userId, $comment);
		self::comment(self::dealIds($request['DEAL_ID'], $request['AS_DEAL_ID']), 'ხელშეკრულების გაუქმების მოთხოვნა #' . $elementId . ' უარყოფილია' . ($stageText !== '' ? ' ' . $stageText : '')
			. ' - ხელშეკრულება რჩება.'
			. "\nუარყო: " . self::userName($userId)
			. ($comment !== '' ? "\nკომენტარი: " . $comment : '')
			. "\n" . self::viewUrl($elementId), $userId ?: 1);
		self::log("request $elementId rejected (" . ($stageText ?: 'single') . ") by $userId");

		return ['text' => 'მოთხოვნა #' . $elementId . ' უარყოფილია' . ($stageText !== '' ? ' ' . $stageText : '') . ' - ხელშეკრულება რჩება.', 'done' => false];
	}

	/**
	 * გაუქმება ერთ DB ტრანზაქციაში: დილების სტადია, პროდუქტის სტრიქონი დილებიდან, პროდუქტი -> CANCEL_PRODUCT_STATUS (NFS).
	 * @return array რა შეიცვალა (APPLIED_JSON - დასაბრუნებლად)
	 */
	public static function execute(array $request, $userId)
	{
		$saleId = (int)$request['DEAL_ID'];
		$sale = self::loadDeal($saleId);
		if (!$sale || (int)$sale['CATEGORY_ID'] !== self::SALE_CATEGORY)
		{
			throw new \RuntimeException('გაყიდული დილი #' . $saleId . ' ვერ მოიძებნა');
		}
		if ($sale['STAGE_ID'] !== self::SALE_STAGE)
		{
			throw new \RuntimeException('დილი #' . $saleId . ' აღარ არის „გაყიდულია" სტადიაზე (ამჟამად: ' . self::stageName($sale['STAGE_ID'], self::SALE_CATEGORY) . ')');
		}
		$asId = (int)$request['AS_DEAL_ID'] ?: self::asIdOf($sale);
		$as = $asId > 0 ? self::loadDeal($asId) : null;
		if ($as && (int)$as['CATEGORY_ID'] !== self::AS_CATEGORY)
		{
			$as = null;
		}
		$products = self::dealProducts($saleId);
		$applied = ['at' => date('d/m/Y H:i:s'), 'deals' => [], 'products' => [], 'skipped' => []];
		$conn = Application::getConnection();
		$conn->startTransaction();
		try
		{
			foreach ([[$sale, self::SALE_CANCEL_STAGE], [$as, self::AS_CANCEL_STAGE]] as $pair)
			{
				list($deal, $stage) = $pair;
				if (!$deal)
				{
					continue;
				}
				$id = (int)$deal['ID'];
				$rows = (array)\CCrmDeal::LoadProductRows($id);
				// დილის ფასი (OPPORTUNITY) და პროდუქტის ველები რჩება - $syncOwner = false
				if ($rows && !\CCrmDeal::SaveProductRows($id, [], false, true, false))
				{
					throw new \RuntimeException('დილი #' . $id . ': პროდუქტი ვერ მოიხსნა');
				}
				if ($deal['STAGE_ID'] !== $stage)
				{
					$entity = new \CCrmDeal(false);
					$fields = ['STAGE_ID' => $stage];
					if (!$entity->Update($id, $fields, true, true, [
						'CURRENT_USER' => (int)$userId ?: 1,
						'DISABLE_USER_FIELD_CHECK' => true,
						'DISABLE_REQUIRED_USER_FIELD_CHECK' => true,
					]))
					{
						throw new \RuntimeException('დილი #' . $id . ': სტადია ვერ შეიცვალა - ' . ($entity->LAST_ERROR ?: 'შეცდომა'));
					}
				}
				$applied['deals'][] = [
					'id' => $id,
					'category' => (int)$deal['CATEGORY_ID'],
					'stageBefore' => $deal['STAGE_ID'],
					'stageAfter' => $stage,
					'rows' => array_map(function ($r) {
						return ['PRODUCT_ID' => (int)$r['PRODUCT_ID'], 'PRODUCT_NAME' => (string)$r['PRODUCT_NAME'], 'PRICE' => (float)$r['PRICE'], 'QUANTITY' => (float)$r['QUANTITY']];
					}, $rows),
				];
			}

			foreach ($products as $p)
			{
				$owner = (int)preg_replace('/\D/', '', $p['ownerDeal']);
				if ($owner > 0 && $owner !== $saleId)
				{
					// პროდუქტი უკვე სხვა დილზეა - არ ვეხებით
					$applied['skipped'][] = ['id' => $p['id'], 'ownerDeal' => $owner];
					continue;
				}
				$props = [
					self::P_STATUS => self::CANCEL_PRODUCT_STATUS,
					'OWNER_DEAL' => '',
					'DEAL_RESPONSIBLE' => '',
					'OWNER_PERSONAL_CONTACT' => '',
					self::P_OWNER_DEAL_2 => '',
					self::P_OWNER_CONTACT_2 => '',
					'QUEUE' => str_replace('|' . $saleId, '', (string)$p['queue']),
				];
				if (self::P_CANCEL_DEALS !== '')
				{
					$cancelDeals = array_values(array_filter(array_map('intval', explode(',', (string)$p['cancelDeals']))));
					if (!in_array($saleId, $cancelDeals, true))
					{
						$cancelDeals[] = $saleId;
					}
					$props[self::P_CANCEL_DEALS] = implode(',', $cancelDeals);
				}
				if (self::P_CANCEL_COUNT !== '')
				{
					$props[self::P_CANCEL_COUNT] = (int)$p['cancelCount'] + 1;
				}
				\CIBlockElement::SetPropertyValuesEx($p['id'], self::PRODUCT_IBLOCK, $props);
				$applied['products'][] = [
					'id' => $p['id'],
					'label' => trim($p['productType'] . ' #' . $p['number']) . ($p['block'] !== '' ? ', ბლოკი ' . $p['block'] : ''),
					'before' => [
						self::P_STATUS => $p['status'], 'OWNER_DEAL' => $p['ownerDeal'], 'DEAL_RESPONSIBLE' => $p['dealResponsible'],
						'OWNER_PERSONAL_CONTACT' => $p['ownerContact'], self::P_OWNER_DEAL_2 => $p['ownerDeal2'],
						self::P_OWNER_CONTACT_2 => $p['ownerContact2'], 'QUEUE' => $p['queue'],
					],
					'cancelCount' => (int)$p['cancelCount'] + 1,
					'price' => $p['price'],
				];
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

	public static function appliedText(array $applied)
	{
		$parts = [];
		foreach ($applied['deals'] ?? [] as $d)
		{
			$parts[] = ($d['category'] === self::SALE_CATEGORY ? 'გაყიდული დილი' : 'After Sales დილი') . ' #' . $d['id'] . ' -> „'
				. self::stageName($d['stageAfter'], $d['category']) . '"';
		}
		foreach ($applied['products'] ?? [] as $p)
		{
			$parts[] = $p['label'] . ' -> „' . self::CANCEL_PRODUCT_STATUS . '"' . (self::P_CANCEL_COUNT !== '' ? ' (' . $p['cancelCount'] . '-ე გაუქმება)' : '');
		}
		foreach ($applied['skipped'] ?? [] as $s)
		{
			$parts[] = 'პროდუქტი #' . $s['id'] . ' არ შეცვლილა - უკვე დილ #' . $s['ownerDeal'] . '-ზეა';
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

	/** დილის მოთხოვნები (გაყიდული ან After Sale დილის ID), ახალი ზემოთ */
	public static function getDealRequests($saleId, $asId = 0, $withDrafts = false)
	{
		$out = [];
		$iblockId = self::iblockId();
		if (!$iblockId)
		{
			return $out;
		}
		$or = ['LOGIC' => 'OR'];
		if ((int)$saleId > 0)
		{
			$or[] = ['PROPERTY_DEAL_ID' => (int)$saleId];
		}
		if ((int)$asId > 0)
		{
			$or[] = ['PROPERTY_AS_DEAL_ID' => (int)$asId];
		}
		if (count($or) === 1)
		{
			return $out;
		}
		$res = \CIBlockElement::GetList(['ID' => 'DESC'], ['IBLOCK_ID' => $iblockId, 'CHECK_PERMISSIONS' => 'N', $or], false, false, ['ID', 'IBLOCK_ID', 'NAME', 'DATE_CREATE']);
		while ($ob = $res->GetNextElement())
		{
			$req = self::requestFromElement($ob);
			if (!$withDrafts && $req['STATUS'] === self::STATUS_DRAFT)
			{
				continue;
			}
			$out[] = $req;
		}

		return $out;
	}

	private static function requestFromElement($ob)
	{
		$f = $ob->GetFields();
		$req = ['ID' => (int)$f['ID'], 'NAME' => $f['~NAME'] ?? $f['NAME'], 'DATE_CREATE' => $f['DATE_CREATE']];
		foreach ($ob->GetProperties() as $code => $prop)
		{
			$value = array_key_exists('~VALUE', $prop) ? $prop['~VALUE'] : ($prop['VALUE'] ?? '');
			$req[$code] = is_array($value) ? implode(', ', $value) : (string)$value;
		}
		$req['DEAL_ID'] = (int)($req['DEAL_ID'] ?? 0);
		$req['AS_DEAL_ID'] = (int)($req['AS_DEAL_ID'] ?? 0);
		$req['HISTORY'] = json_decode((string)($req['HISTORY_JSON'] ?? ''), true) ?: [];
		$req['DATA'] = json_decode((string)($req['DATA_JSON'] ?? ''), true) ?: [];
		$req['APPLIED'] = json_decode((string)($req['APPLIED_JSON'] ?? ''), true) ?: [];

		return $req;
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

	/** მიმდინარე დავალების ბმული (თუ BP-ში დავალება ელოდება) */
	public static function pendingTaskUrl(array $request)
	{
		if (empty($request['WORKFLOW_ID']) || !Loader::includeModule('bizproc'))
		{
			return '';
		}
		$task = \CBPTaskService::GetList(['ID' => 'DESC'], ['WORKFLOW_ID' => $request['WORKFLOW_ID'], 'STATUS' => \CBPTaskStatus::Running], false, ['nTopCount' => 1], ['ID'])->Fetch();

		return $task ? '/company/personal/bizproc/' . (int)$task['ID'] . '/' : '';
	}

	// ================================================================ deal card tab

	/** დილის ბარათი: სიის სტანდარტული ტაბი იმალება; „ხელშეკრულების გაუქმება" ემატება, თუ მოთხოვნა არსებობს */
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
		$categoryId = (int)$categoryId;
		if ((int)$entityId <= 0 || !in_array($categoryId, [self::SALE_CATEGORY, self::AS_CATEGORY], true))
		{
			return $tabs;
		}
		$saleId = $categoryId === self::SALE_CATEGORY ? (int)$entityId : 0;
		$asId = $categoryId === self::AS_CATEGORY ? (int)$entityId : 0;
		if (!self::getDealRequests($saleId, $asId))
		{
			return $tabs;
		}
		$tabs[] = [
			'id' => 'contract_cancel',
			'name' => 'ხელშეკრულების გაუქმება',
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
		$APPLICATION->ThrowException('ხელშეკრულების გაუქმების ისტორიის წაშლა შეუძლია მხოლოდ ადმინისტრატორს.');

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
		$APPLICATION->ThrowException('ხელშეკრულების გაუქმების ისტორიის შეცვლა შეუძლია მხოლოდ ადმინისტრატორს.');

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
		if (!$dealIds || !Loader::includeModule('crm'))
		{
			return;
		}
		$bindings = [];
		foreach ($dealIds as $id)
		{
			$bindings[] = ['ENTITY_TYPE_ID' => \CCrmOwnerType::Deal, 'ENTITY_ID' => (int)$id];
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

	public static function viewUrl($elementId)
	{
		return self::BASE_URL . self::PAGES . '/view.php?id=' . (int)$elementId;
	}

	public static function scheduleUrl($saleId)
	{
		return self::PAGES . '/schedule.php?dealid=' . (int)$saleId;
	}

	public static function stageName($stageId, $categoryId)
	{
		static $cache = [];
		$categoryId = (int)$categoryId;
		if (!isset($cache[$categoryId]) && Loader::includeModule('crm'))
		{
			$cache[$categoryId] = \Bitrix\Crm\Category\DealCategory::getStageList($categoryId);
		}

		return $cache[$categoryId][$stageId] ?? (string)$stageId;
	}

	public static function userName($userId)
	{
		static $cache = [];
		$userId = (int)$userId;
		if ($userId <= 0)
		{
			return '';
		}
		if (!isset($cache[$userId]))
		{
			$u = \CUser::GetByID($userId)->Fetch();
			$cache[$userId] = $u ? trim($u['NAME'] . ' ' . $u['LAST_NAME']) : ('#' . $userId);
		}

		return $cache[$userId];
	}

	public static function usersText(array $ids)
	{
		return implode(', ', array_map([self::class, 'userName'], $ids));
	}

	/** UF-ის მნიშვნელობა (Date ობიექტი / მასივი / სტრიქონი) -> სტრიქონი */
	private static function ufValue($value)
	{
		if (is_array($value))
		{
			$value = reset($value);
		}
		if (is_object($value) && method_exists($value, 'toString'))
		{
			return $value->toString();
		}

		return trim((string)$value);
	}

	public static function num($value)
	{
		if (is_array($value))
		{
			$value = reset($value);
		}
		$value = explode('|', (string)$value)[0];
		$value = str_replace([' ', "\xC2\xA0", '$'], '', $value);
		if (strpos($value, ',') !== false && strpos($value, '.') === false)
		{
			$value = str_replace(',', '.', $value);
		}
		else
		{
			$value = str_replace(',', '', $value);
		}

		return (float)$value;
	}

	public static function numStr($value)
	{
		return rtrim(rtrim(number_format((float)$value, 2, '.', ''), '0'), '.');
	}

	public static function money($value)
	{
		$value = (float)$value;

		return ($value < 0 ? '-$' : '$') . number_format(abs($value), 2, '.', ',');
	}

	/** 'd/m/Y' | 'Y-m-d' | 'd.m.Y' (+ დრო) -> Ymd (int), 0 თუ არასწორია */
	public static function dateKey($value)
	{
		$value = substr(trim((string)$value), 0, 10);
		if ($value === '')
		{
			return 0;
		}
		foreach (['d/m/Y', 'Y-m-d', 'd.m.Y'] as $fmt)
		{
			$dt = \DateTime::createFromFormat('!' . $fmt, $value);
			if ($dt && $dt->format($fmt) === $value)
			{
				return (int)$dt->format('Ymd');
			}
		}

		return 0;
	}

	/** ნებისმიერი ფორმატი -> 'd/m/Y' (არასწორზე - როგორც არის) */
	public static function dateOut($value)
	{
		$key = self::dateKey($value);
		if (!$key)
		{
			return trim((string)$value);
		}
		$s = (string)$key;

		return substr($s, 6, 2) . '/' . substr($s, 4, 2) . '/' . substr($s, 0, 4);
	}

	private static function cleanText($value, $max)
	{
		$value = trim(str_replace("\r\n", "\n", (string)$value));

		return mb_substr($value, 0, $max);
	}

	public static function log($message)
	{
		$file = dirname(rtrim(Application::getDocumentRoot(), '/')) . '/' . self::LOG_NAME;
		@file_put_contents($file, date('Y-m-d H:i:s') . ' ' . $message . "\n", FILE_APPEND);
	}
}