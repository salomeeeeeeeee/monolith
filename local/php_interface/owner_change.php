<?php
/**
 * crm.monolith.ge — „კლიენტის ცვლილება" (avenew-ის „მესაკუთრის ცვლილების" ადაპტაცია).
 * გაყიდული (WON, კატ. 0) და After Sales (კატ. 2) დილი. ღილაკი: After Sales დილის ტულბარი (crm.interface.toolbar template).
 * After Sales -> გაყიდული: UF_CRM_1796377659 („Sales deal"); გაყიდული -> After Sales: უკუძებნით.
 * ჩართვა: /local/php_interface/init.php -> require_once __DIR__ . '/owner_change.php';
 * სია owner_changes იქმნება /custom/ownerchange/install.php-ით.
 *
 * ორიგინალი აღწერა:
 * მესაკუთრის ცვლილება გაყიდულ (WON, კატ. 0) და After Sale დილზე.
 *
 * - ღილაკი „მესაკუთრის ცვლილება" (toolbar) -> /custom/ownerchange/index.php (სლაიდერი): მიმდინარე მესაკუთრე(ები),
 *   ახალი მესაკუთრის ძებნა (სახელი/გვარი, ID, პირადი ნომერი, პასპორტი, ტელეფონი, ელფოსტა) ან ახალი კონტაქტის შექმნა,
 *   ორივეს მონაცემები, ცვლილების თარიღი, კომენტარი, ფაილები, იგივე მესაკუთრის სხვა გაყიდული პროდუქტები.
 * - ცვლილება (ერთ DB ტრანზაქციაში): გაყიდული დილის და After Sale დილის კონტაქტები (ძველი -> ახალი, თანამესაკუთრე
 *   რჩება), „კალკულატორში მოინიშნა კლიენტი" (UF_CRM_1787045120), პროდუქტის (iblock 14) OWNER_PERSONAL_CONTACT.
 *   ძველი კონტაქტი სისტემაში რჩება. განვადება/გადახდები (სია 21/23) დილზეა მიბმული და არ იცვლება.
 * - ისტორია: სია (CODE owner_changes) - ორივე მესაკუთრის მონაცემები ცვლილების მომენტისთვის, ფაილები, ინიციატორი;
 *   თაიმლაინის კომენტარი (ფაილებით) ორივე დილზე და ორივე კონტაქტზე; დილის ტაბი „მესაკუთრის ცვლილება".
 * - შეტყობინება (Bitrix + ელფოსტა) - BP (option crm/owner_change_bp_template), ტექსტი/მიმღები BP-ის ბლოკებშია.
 */

use Bitrix\Main\Application;
use Bitrix\Main\EventManager;
use Bitrix\Main\Loader;

EventManager::getInstance()->addEventHandlerCompatible('iblock', 'OnBeforeIBlockElementDelete', ['OwnerChange', 'onBeforeElementDelete']);
EventManager::getInstance()->addEventHandlerCompatible('iblock', 'OnBeforeIBlockElementUpdate', ['OwnerChange', 'onBeforeElementUpdate']);

class OwnerChange
{
	const IBLOCK_CODE = 'owner_changes';
	const BP_OPTION = 'owner_change_bp_template';
	const SALE_CATEGORY = 0;
	const SALE_STAGE = 'WON';
	const AS_CATEGORY = 2;
	/** ცვლილების უფლება (ადმინის გარდა) */
	const USERS = [3];
	/** წარწერები: 'client' - კლიენტის ცვლილება, 'owner' - მესაკუთრის ცვლილება */
	const LABEL_MODE = 'client';
	const BASE_URL = 'https://crm.monolith.ge';
	/** ლოგი DOCUMENT_ROOT-ის ზემოთ (საჯაროდ არ ჩანს), მაგ. /home/bitrix/owner_change.log */
	const LOG_NAME = 'owner_change.log';
	const MAX_FILES = 10;
	const MAX_FILE_SIZE = 26214400; // 25 MB
	const SEARCH_LIMIT = 20;
	const PRODUCT_IBLOCK = 14;

	/** კონტაქტის ველები */
	const C_PID = 'UF_CRM_1781244744534';
	const C_PASSPORT = 'UF_CRM_1790776088';
	const C_LEGAL_ADDR = 'UF_CRM_1781244764612';
	const C_ACTUAL_ADDR = 'UF_CRM_1781244776179';
	/** კონტაქტის დამატებითი ტელეფონის UF ველი - ამ პორტალზე არ არის (მხოლოდ სტანდარტული ტელეფონი) */
	const C_PHONE_UF = '';

	/** დილის ველები */
	/** გაყიდულ დილზე After Sales დილის ველი - არ არის, After Sales დილი იძებნება F_SRC_DEAL-ით */
	const F_AS_DEAL = '';
	/** After Sales დილზე: გაყიდული დილი („Sales deal", crm ტიპი) */
	const F_SRC_DEAL = 'UF_CRM_1796377659';
	/** „კალკულატორში მოინიშნა კლიენტი" - ამ პორტალზე არ არის */
	const F_CALC_CLIENT = '';
	/** ბინის მონაცემები - (მონოლითი) ველები */
	const UF_PROJECT = 'UF_CRM_1779277729207';
	const UF_BLOCK = 'UF_CRM_1779277644355';
	const UF_FLOOR = 'UF_CRM_1779277828822';
	const UF_NUMBER = 'UF_CRM_1779277613798';
	const UF_PROP_TYPE = 'UF_CRM_1779277898205';

	/** პროდუქტის (iblock 14) თვისებები - როცა დილზე ბინის ველი ცარიელია */
	const P_BLOCK = '_L24CUB';
	const P_FLOOR = '_FTRIDL';
	const P_NUMBER = '__6KWOWZ';
	const P_TYPE = '__X1GCRZ';
	/** ბინის დეტალები თაიმლაინის კომენტარისთვის (პროდუქტის თვისებები, კატალოგი 14) */
	const P_PROJECT = '__VO9RG4';
	const P_AREA = '__173JA5';
	const P_LIVING_AREA = '__US58ND';
	const P_BALCONY = '__BL1XXK';
	const P_PRICE = '__9YCWGZ';
	const P_PRICE_M2 = '__6ZWTER';

	/**
	 * კლიენტის ცვლილება (3 ეტაპი): ახალი კლიენტის მონაცემები After Sales დილის ველებში.
	 * '' = ველი ჯერ არ არის (არ ინახება). კოდებს ავსებს Salome.
	 */
	const NEW_CLIENT_FIELDS = [
		'fullName' => 'UF_CRM_1797500232', // ახალი კლიენტი - CRM ელემენტის ბმული (კონტაქტი/კომპანია): იწერება „C_<კონტაქტის ID>"
		'pid' => '',                       // პირადი ნომერი
		'passport' => '',                  // პასპორტის ნომერი
		'phone' => '',                     // ტელეფონი
		'email' => '',                     // ელფოსტა
		'birthdate' => '',                 // დაბადების თარიღი (date ველი)
		'legalAddress' => '',              // იურიდიული მისამართი
		'actualAddress' => '',             // ფაქტიური მისამართი
	];
	/** დოკუმენტის შაბლონი: Disk-ის ფაილი (b_disk_object.ID). მხოლოდ ეს ერთი ჩანს ეტაპ 2-ში. */
	const DOC_ID = 4469;
	/** ბიზნეს-პროცესი და მისი პარამეტრი (ტიპი: ფაილი), რომელშიც გადაეცემა დაგენერირებული დოკუმენტი */
	const BP_TEMPLATE_ID = 113;
	const BP_DOC_PARAM = 'ClientChangeDoc';
	/** BP 113-ის პარამეტრი (ტიპი: ტექსტი): მოთხოვნის დეტალები - ძველი კლიენტი, ახალი კლიენტი, ბინა */
	const BP_INFO_PARAM = 'ClientChangeInfo';
	/** დადასტურების შემდეგ: ძველი კლიენტი დილის ამ ველში (CRM-ბმული -> C_<ID>, ტექსტური ველი -> სახელი და გვარი). '' = არ ინახება */
	const F_OLD_CLIENT = 'UF_CRM_1797851657';
	/** ეტაპი 3: ხელმოწერილი დოკუმენტის დაშვებული ფორმატები */
	const SIGNED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];

	/** ფორმის ველები (ახალი მესაკუთრე) => წარწერა */
	const FIELDS = [
		'name' => 'სახელი',
		'lastName' => 'გვარი',
		'pid' => 'პირადი ნომერი',
		'passport' => 'პასპორტის ნომერი',
		'phone' => 'ტელეფონი',
		'email' => 'ელფოსტა',
		'birthdate' => 'დაბადების თარიღი',
		'legalAddress' => 'იურიდიული მისამართი',
		'actualAddress' => 'ფაქტიური მისამართი',
	];
	/** ფორმის ველი => კონტაქტის ველი (ტელეფონი/ელფოსტა - FM) */
	const CONTACT_MAP = [
		'name' => 'NAME',
		'lastName' => 'LAST_NAME',
		'pid' => self::C_PID,
		'passport' => self::C_PASSPORT,
		'birthdate' => 'BIRTHDATE',
		'legalAddress' => self::C_LEGAL_ADDR,
		'actualAddress' => self::C_ACTUAL_ADDR,
	];


	private static $iblockId = null;
	private static $internalWrite = false;

	// ================================================================ labels

	/** წარწერები: client - კლიენტის ცვლილება, owner - მესაკუთრის ცვლილება */
	public static function labels($mode = null)
	{
		$mode = $mode ?: self::LABEL_MODE;
		$client = $mode === 'client';

		return [
			'mode' => $client ? 'client' : 'owner',
			'title' => $client ? 'კლიენტის ცვლილება' : 'მესაკუთრის ცვლილება',
			'whoGen' => $client ? 'კლიენტის' : 'მესაკუთრის',
			'current' => $client ? 'მიმდინარე კლიენტი' : 'მიმდინარე მესაკუთრე',
			'currentPlural' => $client ? 'მიმდინარე კლიენტები' : 'მიმდინარე მესაკუთრეები',
			'old' => $client ? 'ძველი კლიენტი' : 'ძველი მესაკუთრე',
			'new' => $client ? 'ახალი კლიენტი' : 'ახალი მესაკუთრე',
			'newGen' => $client ? 'ახალი კლიენტის' : 'ახალი მესაკუთრის',
			'toReplace' => $client ? 'შესაცვლელი კლიენტი' : 'შესაცვლელი მესაკუთრე',
			'coOwner' => $client ? 'ამ დილის კონტაქტი' : 'ამ დილის თანამესაკუთრე',
			'saleDeal' => 'გაყიდული დილი',
			'saleDealGen' => 'გაყიდული დილის',
			'changed' => $client ? 'შეიცვალა კლიენტი' : 'შეიცვალა მესაკუთრე',
			'done' => $client ? 'კლიენტი შეიცვალა' : 'მესაკუთრე შეიცვალა',
			'submit' => $client ? 'კლიენტის შეცვლა' : 'მესაკუთრის შეცვლა',
			'people' => $client ? 'კლიენტები' : 'მესაკუთრეები',
		];
	}

	/** tab.php-სთვის (ამ პორტალზე ყველგან ერთი რეჟიმია) */
	public static function modeForCategory($categoryId)
	{
		return self::LABEL_MODE;
	}

	// ================================================================ crm field helpers

	/** crm ტიპის ველის მნიშვნელობა („123", „D_123", [..]) -> დილის ID */
	public static function dealIdFromValue($value)
	{
		foreach ((array)$value as $v)
		{
			$v = trim((string)$v);
			if (preg_match('/^(?:D_)?(\d+)$/i', $v, $m))
			{
				return (int)$m[1];
			}
		}

		return 0;
	}

	/** გაყიდული დილის After Sales დილი (F_AS_DEAL ან უკუძებნა F_SRC_DEAL-ით) */
	public static function asDealIdFor(array $saleDeal)
	{
		if (self::F_AS_DEAL !== '' && (int)($saleDeal[self::F_AS_DEAL] ?? 0) > 0)
		{
			return (int)$saleDeal[self::F_AS_DEAL];
		}
		$saleId = (int)$saleDeal['ID'];
		if ($saleId <= 0 || self::F_SRC_DEAL === '')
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

	/** ცვლილების უფლება: USERS და ადმინი */
	public static function canUse($userId, $ctx = null)
	{
		$userId = (int)$userId;
		if ($userId <= 0)
		{
			return false;
		}
		return in_array($userId, self::USERS, true) || self::isAdmin();
	}

	/** ტულბარის ღილაკი: გაყიდული დილი (კატ. 0, WON) ან After Sales დილი (კატ. 2) - USERS და ადმინი */
	public static function buttonVisible($userId, $deal)
	{
		// ტულბარის CCrmDeal::GetList-ის მასივში CATEGORY_ID არ მოდის - დილს თავიდან ვკითხულობთ
		$deal = is_array($deal) && (int)($deal['ID'] ?? 0) > 0 ? self::loadDeal((int)$deal['ID']) : null;
		if (!$deal)
		{
			return false;
		}
		$category = (int)$deal['CATEGORY_ID'];
		$isSale = $category === self::SALE_CATEGORY && $deal['STAGE_ID'] === self::SALE_STAGE;
		$isAs = $category === self::AS_CATEGORY;
		if (!$isSale && !$isAs)
		{
			return false;
		}
		return in_array((int)$userId, self::USERS, true) || self::isAdmin();
	}

	/** ნახვის უფლება (ტაბი/ისტორია): ვისაც ცვლილება შეუძლია ან დილის ნახვა შეუძლია */
	public static function canView($userId, $dealId)
	{
		if (in_array((int)$userId, self::USERS, true) || self::isAdmin())
		{
			return true;
		}
		if (!Loader::includeModule('crm'))
		{
			return false;
		}

		return \CCrmDeal::CheckReadPermission((int)$dealId, \CCrmPerms::GetCurrentUserPermissions());
	}

	public static function loadDeal($dealId)
	{
		if ((int)$dealId <= 0 || !Loader::includeModule('crm'))
		{
			return null;
		}
		$select = array_values(array_unique(array_filter(array_merge([
			'ID', 'TITLE', 'STAGE_ID', 'CATEGORY_ID', 'CONTACT_ID', 'COMPANY_ID', 'ASSIGNED_BY_ID',
			self::F_AS_DEAL, self::F_SRC_DEAL, self::F_CALC_CLIENT,
			self::UF_PROJECT, self::UF_BLOCK, self::UF_FLOOR, self::UF_NUMBER, self::UF_PROP_TYPE,
		], array_values(self::NEW_CLIENT_FIELDS)))));
		$deal = \CCrmDeal::GetListEx([], ['ID' => (int)$dealId, 'CHECK_PERMISSIONS' => 'N'], false, false, $select)->Fetch();

		return $deal ?: null;
	}

	/**
	 * ნებისმიერი დილიდან (გაყიდული ან After Sale) -> ორივე დილი, მესაკუთრეები, პროდუქტი.
	 * @return array ['error' => '', 'saleId', 'asId', 'sale', 'as', 'mainId', 'owners' => [contactData], 'bindings', 'property']
	 */
	public static function context($dealId)
	{
		$ctx = ['error' => '', 'mode' => self::LABEL_MODE, 'saleId' => 0, 'asId' => 0, 'sale' => null, 'as' => null, 'mainId' => 0, 'owners' => [], 'bindings' => [], 'property' => []];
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
			$ctx['asId'] = (int)$deal['ID'];
			$src = self::dealIdFromValue($deal[self::F_SRC_DEAL] ?? null);
			$sale = $src > 0 ? self::loadDeal($src) : null;
			if ($sale && (int)$sale['CATEGORY_ID'] === self::SALE_CATEGORY)
			{
				if ($sale['STAGE_ID'] !== self::SALE_STAGE)
				{
					$ctx['error'] = 'გაყიდული დილი #' . (int)$sale['ID'] . ' აღარ არის „გაყიდულია" სტადიაზე - ' . self::labels()['whoGen'] . ' ცვლილება შეუძლებელია.';

					return $ctx;
				}
				$ctx['sale'] = $sale;
				$ctx['saleId'] = (int)$sale['ID'];
			}
		}
		elseif ($category === self::SALE_CATEGORY)
		{
			if ($deal['STAGE_ID'] !== self::SALE_STAGE)
			{
				$ctx['error'] = self::labels()['title'] . ' შესაძლებელია მხოლოდ გაყიდულ (WON) ან After Sales დილზე.';

				return $ctx;
			}
			$ctx['sale'] = $deal;
			$ctx['saleId'] = (int)$deal['ID'];
			$asId = self::asDealIdFor($deal);
			$as = $asId > 0 ? self::loadDeal($asId) : null;
			if ($as && (int)$as['CATEGORY_ID'] === self::AS_CATEGORY)
			{
				$ctx['as'] = $as;
				$ctx['asId'] = (int)$as['ID'];
			}
		}
		else
		{
			$ctx['error'] = self::labels()['title'] . ' შესაძლებელია მხოლოდ გაყიდულ (WON) ან After Sales დილზე.';

			return $ctx;
		}

		$ctx['mainId'] = $ctx['saleId'] ?: $ctx['asId'];
		$main = $ctx['sale'] ?: $ctx['as'];
		$ctx['bindings'] = self::bindings($ctx['mainId']);
		$ctx['owners'] = self::contactsData(array_column($ctx['bindings'], 'CONTACT_ID'));
		$ctx['property'] = self::propertyInfo($main);
		if (!$ctx['owners'])
		{
			$ctx['error'] = 'დილზე ' . (self::LABEL_MODE === 'client' ? 'კლიენტი' : 'მესაკუთრე') . ' (კონტაქტი) არ არის მიბმული.';
		}

		return $ctx;
	}

	/** დილის კონტაქტები (პირველადი პირველი) */
	public static function bindings($dealId)
	{
		if ((int)$dealId <= 0 || !Loader::includeModule('crm'))
		{
			return [];
		}
		$out = [];
		foreach (\Bitrix\Crm\Binding\DealContactTable::getDealBindings((int)$dealId) as $b)
		{
			$out[] = [
				'CONTACT_ID' => (int)$b['CONTACT_ID'],
				'SORT' => (int)($b['SORT'] ?? 0),
				'ROLE_ID' => (int)($b['ROLE_ID'] ?? 0),
				'IS_PRIMARY' => ($b['IS_PRIMARY'] ?? 'N') === 'Y' ? 'Y' : 'N',
			];
		}
		usort($out, function ($a, $b) {
			if ($a['IS_PRIMARY'] !== $b['IS_PRIMARY'])
			{
				return $a['IS_PRIMARY'] === 'Y' ? -1 : 1;
			}

			return $a['SORT'] <=> $b['SORT'];
		});

		return $out;
	}

	/** პროდუქტი: პროექტი, ტიპი, ბლოკი, სართული, ნომერი (დილის ველებიდან, ცარიელზე - პროდუქტიდან) */
	public static function propertyInfo($deal)
	{
		$info = ['project' => '', 'type' => '', 'block' => '', 'floor' => '', 'number' => '', 'productIds' => []];
		if (!$deal)
		{
			return $info;
		}
		$info['project'] = trim((string)$deal[self::UF_PROJECT]);
		$info['type'] = trim((string)$deal[self::UF_PROP_TYPE]);
		$info['block'] = trim((string)$deal[self::UF_BLOCK]);
		$info['floor'] = trim((string)$deal[self::UF_FLOOR]);
		$info['number'] = trim((string)$deal[self::UF_NUMBER]);
		$rows = \CCrmDeal::LoadProductRows((int)$deal['ID']);
		foreach ((array)$rows as $row)
		{
			if ((int)$row['PRODUCT_ID'] > 0)
			{
				$info['productIds'][] = (int)$row['PRODUCT_ID'];
			}
		}
		if (($info['block'] === '' || $info['floor'] === '' || $info['number'] === '') && $info['productIds'] && Loader::includeModule('iblock'))
		{
			$propMap = ['block' => self::P_BLOCK, 'floor' => self::P_FLOOR, 'number' => self::P_NUMBER, 'type' => self::P_TYPE];
			$select = ['ID', 'IBLOCK_ID'];
			foreach ($propMap as $code)
			{
				$select[] = 'PROPERTY_' . $code;
			}
			$p = \CIBlockElement::GetList([], ['ID' => $info['productIds'][0], 'CHECK_PERMISSIONS' => 'N'], false, false, $select)->Fetch();
			if ($p)
			{
				$cols = [];
				foreach ($propMap as $k => $code)
				{
					$cols[$k] = 'PROPERTY_' . strtoupper($code) . '_VALUE';
				}
				foreach ($cols as $k => $col)
				{
					if ($info[$k] === '' && trim((string)($p[$col] ?? '')) !== '')
					{
						$info[$k] = trim((string)$p[$col]);
					}
				}
			}
		}

		return $info;
	}

	/** „ბინა #376, ბლოკი A3, სართული 22" */
	public static function propertyText(array $p)
	{
		$parts = [];
		if ($p['number'] !== '')
		{
			$parts[] = ($p['type'] !== '' ? $p['type'] : 'პროდუქტი') . ' #' . $p['number'];
		}
		if ($p['block'] !== '')
		{
			$parts[] = 'ბლოკი ' . $p['block'];
		}
		if ($p['floor'] !== '')
		{
			$parts[] = 'სართული ' . $p['floor'];
		}
		if ($p['project'] !== '')
		{
			$parts[] = $p['project'];
		}

		return implode(', ', $parts);
	}

	/**
	 * ბინის დეტალები თაიმლაინისთვის: პროექტი, ტიპი, ბლოკი, სართული, ნომერი, ფართები, ფასი, დილის თანხა.
	 * დილის ველები (After Sales, ცარიელზე - გაყიდული) + პროდუქტის თვისებები.
	 * @return string[] სტრიქონები „წარწერა: მნიშვნელობა"
	 */
	public static function apartmentLines(array $ctx)
	{
		$p = (array)($ctx['property'] ?? []);
		$prod = [];
		$productId = (int)(($p['productIds'] ?? [])[0] ?? 0);
		if ($productId > 0 && Loader::includeModule('iblock'))
		{
			$map = ['project' => self::P_PROJECT, 'type' => self::P_TYPE, 'block' => self::P_BLOCK, 'floor' => self::P_FLOOR, 'number' => self::P_NUMBER,
				'area' => self::P_AREA, 'living' => self::P_LIVING_AREA, 'balcony' => self::P_BALCONY, 'price' => self::P_PRICE, 'priceM2' => self::P_PRICE_M2];
			$select = ['ID', 'IBLOCK_ID', 'NAME'];
			foreach ($map as $code)
			{
				$select[] = 'PROPERTY_' . $code;
			}
			$row = \CIBlockElement::GetList([], ['ID' => $productId, 'CHECK_PERMISSIONS' => 'N'], false, false, $select)->Fetch();
			if ($row)
			{
				$prod['name'] = trim((string)$row['NAME']);
				foreach ($map as $k => $code)
				{
					$prod[$k] = trim((string)($row['PROPERTY_' . strtoupper($code) . '_VALUE'] ?? ''));
				}
			}
		}
		$val = function ($k) use ($p, $prod) {
			$v = trim((string)($p[$k] ?? ''));

			return $v !== '' ? $v : (string)($prod[$k] ?? '');
		};
		$num = function ($v) {
			$v = str_replace([' ', ','], ['', '.'], (string)$v);

			return is_numeric($v) ? rtrim(rtrim(number_format((float)$v, 2, '.', ','), '0'), '.') : (string)$v;
		};

		// დილის თანხა: After Sales, ცარიელზე - გაყიდული
		$amount = '';
		foreach ([(int)($ctx['asId'] ?? 0), (int)($ctx['saleId'] ?? 0)] as $id)
		{
			if ($id <= 0)
			{
				continue;
			}
			$d = \CCrmDeal::GetListEx([], ['ID' => $id, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'OPPORTUNITY', 'CURRENCY_ID'])->Fetch();
			if ($d && (float)$d['OPPORTUNITY'] > 0)
			{
				$amount = $num($d['OPPORTUNITY']) . ' ' . $d['CURRENCY_ID'];
				break;
			}
		}

		$rows = [
			'პროექტი' => $val('project'),
			'ტიპი' => $val('type'),
			'ბლოკი' => $val('block'),
			'სართული' => $val('floor'),
			'ნომერი' => $val('number'),
			'საერთო ფართი' => ($prod['area'] ?? '') !== '' ? $num($prod['area']) . ' მ²' : '',
			'საცხოვრებელი ფართი' => ($prod['living'] ?? '') !== '' ? $num($prod['living']) . ' მ²' : '',
			'აივანი' => ($prod['balcony'] ?? '') !== '' ? $num($prod['balcony']) . ' მ²' : '',
			'კვ.მ ფასი' => ($prod['priceM2'] ?? '') !== '' ? $num($prod['priceM2']) : '',
			'ფასი (კატალოგი)' => ($prod['price'] ?? '') !== '' ? $num($prod['price']) : '',
			'ხელშეკრულების თანხა' => $amount,
		];
		$lines = [];
		foreach ($rows as $label => $v)
		{
			if (trim((string)$v) !== '')
			{
				$lines[] = $label . ': ' . $v;
			}
		}
		if ($productId > 0)
		{
			$lines[] = 'პროდუქტი: #' . $productId . (($prod['name'] ?? '') !== '' ? ' - ' . $prod['name'] : '');
		}

		return $lines;
	}

	/** „[B]ბინა[/B]" ბლოკი კომენტარისთვის */
	private static function apartmentBlock(array $ctx)
	{
		$lines = self::apartmentLines($ctx);

		return $lines ? array_merge(['[B]ბინა:[/B]'], $lines) : [];
	}

	/** კლიენტის ბლოკი: სათაური + ბმული + მონაცემები */
	private static function clientBlock($title, $c, $note = '')
	{
		if (!$c)
		{
			return ['[B]' . $title . ':[/B] -'];
		}
		$id = (int)($c['id'] ?? 0);
		$name = (string)($c['fullName'] ?? '');

		return [
			'[B]' . $title . ':[/B] ' . ($id > 0 ? '[URL=/crm/contact/details/' . $id . '/]' . $name . '[/URL]' : $name) . ($note !== '' ? ' (' . $note . ')' : ''),
			self::ownerText($c, false),
		];
	}

	/**
	 * მოთხოვნაში შეყვანილი ახალი კლიენტი: კონტაქტის მონაცემები + ეტაპ 1-ში შეყვანილი (შეყვანილი უპირატესია).
	 * კონტაქტში ეს მონაცემები იწერება მხოლოდ დადასტურების შემდეგ.
	 */
	private static function proposedClient($contactId, array $input)
	{
		$c = (int)$contactId > 0 ? self::contactData((int)$contactId) : null;
		$c = $c ?: ['id' => (int)$contactId, 'name' => '', 'lastName' => '', 'fullName' => '', 'pid' => '', 'passport' => '', 'phone' => '', 'phones' => [],
			'email' => '', 'emails' => [], 'birthdate' => '', 'legalAddress' => '', 'actualAddress' => ''];
		foreach (['name', 'lastName', 'pid', 'passport', 'birthdate', 'legalAddress', 'actualAddress'] as $k)
		{
			$v = trim((string)($input[$k] ?? ''));
			if ($v !== '')
			{
				$c[$k] = $k === 'birthdate' ? (self::dateOut($v) ?: $v) : $v;
			}
		}
		$full = trim($c['name'] . ' ' . $c['lastName']);
		if ($full !== '')
		{
			$c['fullName'] = $full;
		}
		foreach (['phone' => 'phones', 'email' => 'emails'] as $one => $many)
		{
			$v = trim((string)($input[$one] ?? ''));
			if ($v !== '' && !in_array($v, (array)$c[$many], true))
			{
				array_unshift($c[$many], $v);
			}
		}

		return $c;
	}

	/**
	 * ძველი კლიენტი დილის ველში F_OLD_CLIENT. ველის ტიპი მოწმდება:
	 *  crm (კონტაქტი/კომპანია ბმული) -> C_<ID> (მრავლობითზე ყველა ძველი კლიენტი, ერთზე - პირველი)
	 *  სხვა (string და ა.შ.) -> „სახელი გვარი (პირადი ნომერი)", რამდენიმე - „ / "-ით
	 * შეცდომა მხოლოდ ლოგში იწერება - კლიენტის ცვლილება ამ დროს უკვე შესრულებულია.
	 */
	private static function saveOldClientField(array $ctx, array $oldData, $userId)
	{
		$code = self::F_OLD_CLIENT;
		if ($code === '' || !$oldData)
		{
			return;
		}
		$uf = \CUserTypeEntity::GetList([], ['ENTITY_ID' => 'CRM_DEAL', 'FIELD_NAME' => $code])->Fetch();
		if (!$uf)
		{
			self::log('old client field ' . $code . ' not found on deals');

			return;
		}
		$multiple = ($uf['MULTIPLE'] ?? 'N') === 'Y';
		if ($uf['USER_TYPE_ID'] === 'crm')
		{
			$values = array_map(function ($c) {
				return 'C_' . (int)$c['id'];
			}, $oldData);
			$value = $multiple ? $values : $values[0];
		}
		else
		{
			$values = array_map(function ($c) {
				return trim($c['fullName'] . (($c['pid'] ?? '') !== '' ? ' (' . $c['pid'] . ')' : ''));
			}, $oldData);
			$value = $multiple ? $values : implode(' / ', $values);
		}
		foreach (array_unique([(int)$ctx['asId'], (int)$ctx['saleId']]) as $id)
		{
			if ($id <= 0)
			{
				continue;
			}
			$fields = [$code => $value];
			$entity = new \CCrmDeal(false);
			if (!$entity->Update($id, $fields, true, true, [
				'CURRENT_USER' => (int)$userId,
				'DISABLE_USER_FIELD_CHECK' => true,
				'DISABLE_REQUIRED_USER_FIELD_CHECK' => true,
				'REGISTER_SONET_EVENT' => false,
			]))
			{
				self::log('old client field ' . $code . ' on deal ' . $id . ' failed: ' . $entity->LAST_ERROR);
			}
		}
	}

	/** BB-კოდის გარეშე ტექსტი BP-სთვის: [B] იშლება, [URL=..]სახელი[/URL] -> სახელი */
	private static function plainText(array $lines)
	{
		$text = implode("\n", $lines);
		$text = preg_replace('~\[URL=[^\]]*\](.*?)\[/URL\]~su', '$1', $text);
		$text = preg_replace('~\[/?B\]~u', '', $text);

		return trim(preg_replace("~\n{3,}~", "\n\n", $text));
	}

	/** კომენტარი ორივე დილზე (After Sales + გაყიდული) */
	private static function dealComment(array $ctx, array $lines, $userId, array $contactIds = [])
	{
		$bindings = [];
		foreach (array_unique([(int)($ctx['asId'] ?? 0), (int)($ctx['saleId'] ?? 0), (int)($ctx['dealId'] ?? 0)]) as $id)
		{
			if ($id > 0)
			{
				$bindings[] = ['ENTITY_TYPE_ID' => \CCrmOwnerType::Deal, 'ENTITY_ID' => $id];
			}
		}
		foreach (array_unique(array_map('intval', $contactIds)) as $cid)
		{
			if ($cid > 0)
			{
				$bindings[] = ['ENTITY_TYPE_ID' => \CCrmOwnerType::Contact, 'ENTITY_ID' => $cid];
			}
		}
		try
		{
			\Bitrix\Crm\Timeline\CommentEntry::create([
				'TEXT' => implode("\n", $lines),
				'AUTHOR_ID' => (int)$userId ?: 1,
				'BINDINGS' => $bindings,
			]);
		}
		catch (\Throwable $e)
		{
			self::log('client change comment for deal ' . (int)($ctx['dealId'] ?? $ctx['mainId'] ?? 0) . ' failed: ' . $e->getMessage());
		}
	}

	// ================================================================ contacts

	/** კონტაქტის მონაცემები (ერთი) */
	public static function contactData($contactId)
	{
		$list = self::contactsData([(int)$contactId]);

		return $list ? $list[0] : null;
	}

	/**
	 * კონტაქტების მონაცემები იმავე რიგით, რა რიგითაც $ids.
	 * @return array [['id', 'name', 'lastName', 'fullName', 'pid', 'passport', 'phone', 'phones', 'email', 'emails',
	 *                 'birthdate', 'legalAddress', 'actualAddress', 'assignedById'], ...]
	 */
	public static function contactsData(array $ids)
	{
		$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
		if (!$ids || !Loader::includeModule('crm'))
		{
			return [];
		}
		$rows = [];
		$res = \CCrmContact::GetListEx([], ['@ID' => $ids, 'CHECK_PERMISSIONS' => 'N'], false, false, array_values(array_filter([
			'ID', 'NAME', 'LAST_NAME', 'SECOND_NAME', 'FULL_NAME', 'BIRTHDATE', 'ASSIGNED_BY_ID',
			self::C_PID, self::C_PASSPORT, self::C_LEGAL_ADDR, self::C_ACTUAL_ADDR, self::C_PHONE_UF,
		])));
		while ($c = $res->Fetch())
		{
			$rows[(int)$c['ID']] = $c;
		}
		$fm = [];
		if ($rows)
		{
			$conn = Application::getConnection();
			$q = $conn->query("SELECT ELEMENT_ID, TYPE_ID, VALUE FROM b_crm_field_multi WHERE ENTITY_ID = 'CONTACT' AND TYPE_ID IN ('PHONE', 'EMAIL') AND ELEMENT_ID IN (" . implode(',', array_keys($rows)) . ") ORDER BY ID");
			while ($r = $q->fetch())
			{
				$v = trim((string)$r['VALUE']);
				if ($v !== '')
				{
					$fm[(int)$r['ELEMENT_ID']][$r['TYPE_ID']][] = $v;
				}
			}
		}
		$out = [];
		foreach ($ids as $id)
		{
			if (!isset($rows[$id]))
			{
				continue;
			}
			$c = $rows[$id];
			$name = trim((string)$c['NAME']);
			$last = trim((string)$c['LAST_NAME']);
			$full = trim($name . ' ' . $last);
			if ($full === '')
			{
				$full = trim((string)$c['FULL_NAME']);
			}
			$phones = $fm[$id]['PHONE'] ?? [];
			$ufPhone = self::C_PHONE_UF !== '' ? trim((string)($c[self::C_PHONE_UF] ?? '')) : '';
			if (!$phones && $ufPhone !== '')
			{
				$phones = [$ufPhone];
			}
			$emails = $fm[$id]['EMAIL'] ?? [];
			$out[] = [
				'id' => $id,
				'name' => $name,
				'lastName' => $last,
				'fullName' => $full !== '' ? $full : ('კონტაქტი #' . $id),
				'pid' => trim((string)$c[self::C_PID]),
				'passport' => trim((string)$c[self::C_PASSPORT]),
				'phone' => $phones[0] ?? '',
				'phones' => $phones,
				'email' => $emails[0] ?? '',
				'emails' => $emails,
				'birthdate' => self::dateOut($c['BIRTHDATE']),
				'legalAddress' => trim((string)$c[self::C_LEGAL_ADDR]),
				'actualAddress' => trim((string)$c[self::C_ACTUAL_ADDR]),
				'assignedById' => (int)$c['ASSIGNED_BY_ID'],
			];
		}

		return $out;
	}

	/**
	 * კონტაქტის ძებნა: ID, სახელი/გვარი (სიტყვები ნებისმიერი რიგით), პირადი ნომერი, პასპორტი, ტელეფონი, ელფოსტა.
	 */
	public static function search($query)
	{
		$query = trim(preg_replace('/\s+/u', ' ', (string)$query));
		if (mb_strlen($query) < 2 || !Loader::includeModule('crm'))
		{
			return [];
		}
		$conn = Application::getConnection();
		$sql = $conn->getSqlHelper();
		$like = function ($v) use ($sql) {
			return "'%" . $sql->forSql(str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $v)) . "%'";
		};
		$limit = self::SEARCH_LIMIT;
		$ids = [];
		$add = function ($q) use ($conn, &$ids) {
			$r = $conn->query($q);
			while ($row = $r->fetch())
			{
				$ids[(int)reset($row)] = true;
			}
		};

		// ID
		if (ctype_digit($query) && $query[0] !== '0' && strlen($query) <= 9)
		{
			$add('SELECT ID FROM b_crm_contact WHERE ID = ' . (int)$query);
		}
		// სახელი / გვარი - ყველა სიტყვა უნდა შეიცავდეს
		$words = array_slice(array_filter(explode(' ', $query), function ($w) {
			return mb_strlen($w) >= 1;
		}), 0, 4);
		if ($words && !preg_match('/^[\d\s+\-()]+$/', $query) && strpos($query, '@') === false)
		{
			$cond = [];
			foreach ($words as $w)
			{
				$cond[] = "CONCAT_WS(' ', NAME, LAST_NAME, FULL_NAME) LIKE " . $like($w);
			}
			$add('SELECT ID FROM b_crm_contact WHERE ' . implode(' AND ', $cond) . ' ORDER BY ID DESC LIMIT ' . $limit);
		}
		// პირადი ნომერი / პასპორტი
		if (mb_strlen($query) >= 3 && strpos($query, ' ') === false)
		{
			$add('SELECT VALUE_ID FROM b_uts_crm_contact WHERE ' . self::C_PID . ' LIKE ' . $like($query) . ' OR ' . self::C_PASSPORT . ' LIKE ' . $like($query) . ' ORDER BY VALUE_ID DESC LIMIT ' . $limit);
		}
		// ელფოსტა
		if (strpos($query, '@') !== false || preg_match('/^[\w.\-]+$/u', $query) && !ctype_digit($query))
		{
			$add("SELECT ELEMENT_ID FROM b_crm_field_multi WHERE ENTITY_ID = 'CONTACT' AND TYPE_ID = 'EMAIL' AND VALUE LIKE " . $like($query) . ' ORDER BY ID DESC LIMIT ' . $limit);
		}
		// ტელეფონი (ციფრები, ფორმატის გარეშე)
		$digits = preg_replace('/\D/', '', $query);
		if (strlen($digits) >= 5 && preg_match('/^[\d\s+\-()]+$/', $query))
		{
			$clean = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(VALUE, ' ', ''), '-', ''), '+', ''), '(', ''), ')', '')";
			$add("SELECT ELEMENT_ID FROM b_crm_field_multi WHERE ENTITY_ID = 'CONTACT' AND TYPE_ID = 'PHONE' AND " . $clean . ' LIKE ' . $like($digits) . ' ORDER BY ID DESC LIMIT ' . $limit);
			if (self::C_PHONE_UF !== '')
			{
				$add('SELECT VALUE_ID FROM b_uts_crm_contact WHERE ' . self::C_PHONE_UF . ' LIKE ' . $like($digits) . ' ORDER BY VALUE_ID DESC LIMIT ' . $limit);
			}
		}

		return self::contactsData(array_slice(array_keys($ids), 0, $limit));
	}

	/** სხვა კონტაქტი იგივე პირადი ნომრით / პასპორტით (დუბლიკატის შემოწმება) */
	private static function contactByDocument($pid, $passport, $exceptId = 0)
	{
		$conn = Application::getConnection();
		$sql = $conn->getSqlHelper();
		foreach ([self::C_PID => $pid, self::C_PASSPORT => $passport] as $code => $value)
		{
			$value = trim((string)$value);
			if ($value === '')
			{
				continue;
			}
			$row = $conn->query('SELECT u.VALUE_ID FROM b_uts_crm_contact u INNER JOIN b_crm_contact c ON c.ID = u.VALUE_ID WHERE u.' . $code . " = '" . $sql->forSql($value) . "'"
				. ((int)$exceptId > 0 ? ' AND u.VALUE_ID <> ' . (int)$exceptId : '') . ' ORDER BY u.VALUE_ID DESC LIMIT 1')->fetch();
			if ($row)
			{
				return ['id' => (int)$row['VALUE_ID'], 'field' => $code === self::C_PID ? 'პირადი ნომრით' : 'პასპორტის ნომრით'];
			}
		}

		return null;
	}

	/**
	 * იგივე მესაკუთრ(ებ)ის სხვა გაყიდული (WON, კატ. 0) პროდუქტები - „ასევე შეიცვალოს" სიისთვის.
	 * @return array [['id', 'label', 'contactIds' => [მიბმული ძველი მესაკუთრეები]], ...]
	 */
	public static function otherDeals(array $contactIds, $exceptSaleId)
	{
		$contactIds = array_values(array_unique(array_filter(array_map('intval', $contactIds))));
		if (!$contactIds || !Loader::includeModule('crm'))
		{
			return [];
		}
		$byDeal = [];
		$res = \Bitrix\Crm\Binding\DealContactTable::getList(['select' => ['DEAL_ID', 'CONTACT_ID'], 'filter' => ['@CONTACT_ID' => $contactIds]]);
		while ($row = $res->fetch())
		{
			if ((int)$row['DEAL_ID'] !== (int)$exceptSaleId)
			{
				$byDeal[(int)$row['DEAL_ID']][] = (int)$row['CONTACT_ID'];
			}
		}
		if (!$byDeal)
		{
			return [];
		}
		$out = [];
		$res = \CCrmDeal::GetListEx(['ID' => 'DESC'], [
			'@ID' => array_keys($byDeal), 'CATEGORY_ID' => self::SALE_CATEGORY, 'STAGE_ID' => self::SALE_STAGE, 'CHECK_PERMISSIONS' => 'N',
		], false, false, array_values(array_filter(['ID', 'TITLE', self::UF_PROJECT, self::UF_BLOCK, self::UF_FLOOR, self::UF_NUMBER, self::UF_PROP_TYPE, self::F_AS_DEAL])));
		while ($d = $res->Fetch())
		{
			$label = self::propertyText([
				'project' => '', 'type' => trim((string)$d[self::UF_PROP_TYPE]), 'block' => trim((string)$d[self::UF_BLOCK]),
				'floor' => trim((string)$d[self::UF_FLOOR]), 'number' => trim((string)$d[self::UF_NUMBER]),
			]);
			$out[] = [
				'id' => (int)$d['ID'],
				'asId' => self::asDealIdFor($d),
				'label' => $label !== '' ? $label : (string)$d['TITLE'],
				'contactIds' => array_values(array_unique($byDeal[(int)$d['ID']])),
			];
		}

		return $out;
	}

	// ================================================================ client change: 3 ეტაპი (ველები -> დოკუმენტი -> BP 113)

	/**
	 * After Sales დილი -> მიმდინარე კლიენტ(ებ)ი, გაყიდული დილი, ბინა, უკვე შენახული ახალი კლიენტი.
	 * კონტაქტები არ იცვლება - ეს მხოლოდ ფორმისთვისაა.
	 */
	public static function clientContext($dealId)
	{
		$ctx = ['error' => '', 'mode' => 'client', 'dealId' => 0, 'deal' => null, 'saleId' => 0, 'sale' => null, 'asId' => 0, 'as' => null,
			'mainId' => 0, 'owners' => [], 'bindings' => [], 'property' => [], 'savedName' => ''];
		$deal = self::loadDeal($dealId);
		if (!$deal)
		{
			$ctx['error'] = 'დილი ვერ მოიძებნა.';

			return $ctx;
		}
		if ((int)$deal['CATEGORY_ID'] !== self::AS_CATEGORY)
		{
			$ctx['error'] = 'კლიენტის ცვლილება შესაძლებელია მხოლოდ After Sales დილზე.';

			return $ctx;
		}
		$ctx['deal'] = $ctx['as'] = $deal;
		$ctx['dealId'] = $ctx['asId'] = $ctx['mainId'] = (int)$deal['ID'];
		$saleId = self::dealIdFromValue($deal[self::F_SRC_DEAL] ?? null);
		$sale = $saleId > 0 ? self::loadDeal($saleId) : null;
		if ($sale)
		{
			$ctx['sale'] = $sale;
			$ctx['saleId'] = (int)$sale['ID'];
		}
		$ctx['bindings'] = self::bindings($ctx['dealId']);
		$ctx['owners'] = self::contactsData(array_column($ctx['bindings'], 'CONTACT_ID'));
		$ctx['property'] = self::propertyInfo($deal);
		if ($sale && ($ctx['property']['project'] === '' || $ctx['property']['number'] === ''))
		{
			$saleProp = self::propertyInfo($sale);
			foreach (['project', 'type', 'block', 'floor', 'number'] as $k)
			{
				if ($ctx['property'][$k] === '')
				{
					$ctx['property'][$k] = $saleProp[$k];
				}
			}
			if (!$ctx['property']['productIds'])
			{
				$ctx['property']['productIds'] = $saleProp['productIds'];
			}
		}
		// დილზე შენახული ახალი კლიენტი: CRM-ბმული (C_<ID>) -> კონტაქტის სახელი
		$nameCode = self::NEW_CLIENT_FIELDS['fullName'];
		$ctx['savedName'] = '';
		$ctx['savedContactId'] = 0;
		if ($nameCode !== '')
		{
			foreach ((array)($deal[$nameCode] ?? []) as $v)
			{
				if (preg_match('/^(?:C_)?(\d+)$/i', trim((string)$v), $m))
				{
					$saved = self::contactData((int)$m[1]);
					if ($saved)
					{
						$ctx['savedContactId'] = (int)$saved['id'];
						$ctx['savedName'] = $saved['fullName'];
						break;
					}
				}
			}
		}

		return $ctx;
	}

	/** მოლოდინში ჩანაწერის DATA_JSON-ის განახლება (+ სხვა თვისებები) */
	private static function updatePending(array $pending, array $dataPatch, array $props = [])
	{
		$data = array_merge((array)$pending['DATA'], $dataPatch);
		$props['DATA_JSON'] = json_encode($data, JSON_UNESCAPED_UNICODE);
		self::setProps($pending['ID'], $props);

		return $data;
	}

	/** BP ჯერ მიმდინარეობს? (b_bp_workflow_instance-ში მხოლოდ დაუსრულებელი პროცესებია) */
	private static function workflowRunning($wfId)
	{
		$wfId = trim((string)$wfId);
		if ($wfId === '')
		{
			return false;
		}
		$conn = Application::getConnection();

		return (bool)$conn->query("SELECT ID FROM b_bp_workflow_instance WHERE ID = '" . $conn->getSqlHelper()->forSql($wfId) . "'")->fetch();
	}

	/**
	 * კლიენტის ცვლილების მდგომარეობა დილზე - ინახება „მოლოდინში" ჩანაწერში (სია owner_changes), არა სესიაში,
	 * ამიტომ სლაიდერის დახურვის/ხელახლა გახსნის შემდეგაც ნარჩუნდება.
	 * stage: ''         - პროცესი არ არის (ეტაპი 1)
	 *        'client'   - ახალი კლიენტი შენახულია (ეტაპი 2)
	 *        'document' - დოკუმენტი დაგენერირდა (ეტაპი 3; ეტაპი 1 დაბლოკილია)
	 *        'sent'     - ხელმოწერილი დოკუმენტი აიტვირთა, BP 113 მიმდინარეობს (ყველაფერი დაბლოკილია)
	 * BP-ის დასრულების (დადასტურება / უარყოფა / შეწყვეტა) შემდეგ ჩანაწერი აღარ არის „მოლოდინში" -> stage ''.
	 */
	public static function clientState($dealId)
	{
		$st = ['stage' => '', 'recordId' => 0, 'data' => [], 'contactId' => 0, 'docs' => [], 'signed' => null, 'wfId' => '', 'sentAt' => ''];
		$pending = self::pendingRecord($dealId);
		if (!$pending)
		{
			return $st;
		}
		$d = $pending['DATA'];
		$stage = (string)($d['stage'] ?? 'client');
		$wfId = (string)($d['wfId'] ?? ($pending['WORKFLOW_ID'] ?? ''));
		if ($stage === 'sent' && !self::workflowRunning($wfId))
		{
			// BP დასრულდა PHP ბლოკის გარეშე (მაგ. უარყოფა ან შეწყვეტა) - ჩანაწერი იხურება, შეიძლება თავიდან დაწყება
			self::updatePending($pending, ['status' => 'closed', 'closedAt' => date('d/m/Y H:i:s')]);
			self::log('client change: deal ' . (int)$dealId . ' record ' . $pending['ID'] . ' closed (workflow ' . $wfId . ' finished)');

			return $st;
		}
		$input = (array)($d['input'] ?? []);
		$st['stage'] = $stage;
		$st['recordId'] = (int)$pending['ID'];
		$st['contactId'] = (int)($d['contactId'] ?? 0);
		$st['data'] = ['fullName' => trim(($input['name'] ?? '') . ' ' . ($input['lastName'] ?? ''))] + $input + ['id' => $st['contactId']];
		$st['docs'] = array_values((array)($d['docs'] ?? []));
		$st['signed'] = $d['signed'] ?? null;
		$st['wfId'] = $wfId;
		$st['sentAt'] = (string)($d['sentAt'] ?? '');

		return $st;
	}

	/**
	 * ეტაპი 1: ახალი კლიენტის მონაცემები -> After Sales დილის ველებში (NEW_CLIENT_FIELDS).
	 * დილის კონტაქტები არ იცვლება. ახალი კონტაქტი („ახალი კონტაქტი" რეჟიმში) იქმნება CRM-ში, დილზე არ ებმება.
	 * @param array $input newContactId (0 = ახალი), contact (FIELDS)
	 */
	public static function saveNewClient($dealId, $userId, array $input)
	{
		$userId = (int)$userId;
		$ctx = self::clientContext($dealId);
		if ($ctx['error'] !== '')
		{
			return ['ok' => false, 'error' => $ctx['error']];
		}
		if (!self::canUse($userId, $ctx))
		{
			return ['ok' => false, 'error' => 'კლიენტის ცვლილების უფლება არ გაქვთ.'];
		}
		// დოკუმენტის გენერაციის შემდეგ ახალი კლიენტის შეცვლა აღარ შეიძლება, სანამ BP არ დასრულდება
		$state = self::clientState($ctx['dealId']);
		if (in_array($state['stage'], ['document', 'sent'], true))
		{
			return ['ok' => false, 'error' => 'კლიენტის ცვლილების პროცესი უკვე მიმდინარეობს (დოკუმენტი დაგენერირებულია) - ახალი კლიენტის შეცვლა შეიძლება მხოლოდ პროცესის დასრულების შემდეგ.'];
		}

		$newId = (int)($input['newContactId'] ?? 0);
		$current = null;
		if ($newId > 0)
		{
			if (in_array($newId, array_column($ctx['owners'], 'id'), true))
			{
				return ['ok' => false, 'error' => 'არჩეული კონტაქტი ამ დილის მიმდინარე კლიენტია.'];
			}
			$current = self::contactData($newId);
			if (!$current)
			{
				return ['ok' => false, 'error' => 'არჩეული კონტაქტი #' . $newId . ' ვერ მოიძებნა.'];
			}
		}
		$contact = self::inputContact((array)($input['contact'] ?? []));
		$effective = $contact;
		if ($current)
		{
			foreach (self::FIELDS as $k => $label)
			{
				if ($effective[$k] === '')
				{
					$effective[$k] = (string)$current[$k];
				}
			}
		}
		$error = self::validateContact($effective);
		if ($error !== '')
		{
			return ['ok' => false, 'error' => $error];
		}

		// ახალი კონტაქტი: დუბლიკატის შემოწმება და შექმნა (დილზე არ ებმება)
		$created = false;
		if (!$current)
		{
			$dup = self::contactByDocument($contact['pid'], $contact['passport'], 0);
			if ($dup)
			{
				$dupData = self::contactData($dup['id']);

				return [
					'ok' => false,
					'error' => 'ამ ' . $dup['field'] . ' უკვე არსებობს კონტაქტი #' . $dup['id'] . ($dupData ? ' (' . $dupData['fullName'] . ')' : '') . ' - აირჩიეთ ის ძებნიდან.',
					'duplicate' => $dupData,
				];
			}
			$changes = [];
			$newId = self::saveContact(0, $contact, (int)$ctx['deal']['ASSIGNED_BY_ID'] ?: $userId, $userId, $changes, $error);
			if (!$newId)
			{
				return ['ok' => false, 'error' => $error];
			}
			$created = true;
		}

		// After Sales დილის ველები
		$fullName = trim($effective['name'] . ' ' . $effective['lastName']);
		$values = ['fullName' => $fullName] + $effective;
		$fields = [];
		foreach (self::NEW_CLIENT_FIELDS as $k => $code)
		{
			if ($code === '')
			{
				continue;
			}
			$v = (string)($values[$k] ?? '');
			// CRM-ბმულის ველი (კონტაქტი + კომპანია) - მნიშვნელობა პრეფიქსით: C_<ID>
			if ($k === 'fullName')
			{
				$v = 'C_' . (int)$newId;
			}
			if ($k === 'birthdate' && $v !== '')
			{
				$ts = MakeTimeStamp($v, 'DD/MM/YYYY');
				$v = $ts ? ConvertTimeStamp($ts, 'SHORT') : '';
			}
			$fields[$code] = $v;
		}
		if ($fields)
		{
			$entity = new \CCrmDeal(false);
			if (!$entity->Update($ctx['dealId'], $fields, true, true, [
				'CURRENT_USER' => $userId,
				'DISABLE_USER_FIELD_CHECK' => true,
				'DISABLE_REQUIRED_USER_FIELD_CHECK' => true,
				'REGISTER_SONET_EVENT' => false,
			]))
			{
				return ['ok' => false, 'error' => 'დილის ველები ვერ შეინახა: ' . ($entity->LAST_ERROR ?: 'შეცდომა')
					. ($created ? ' (ახალი კონტაქტი #' . $newId . ' შეიქმნა)' : '')];
			}
		}

		// თაიმლაინი: After Sales დილზე და ახალ კონტაქტზე
		try
		{
			$lines = ['[B]კლიენტის ცვლილება - ახალი კლიენტი შენახულია[/B] (კონტაქტები ჯერ არ შეცვლილა)'];
			$lines[] = 'ახალი კლიენტი: [URL=/crm/contact/details/' . $newId . '/]' . $fullName . '[/URL]' . ($created ? ' (ახალი კონტაქტი)' : '');
			$lines[] = 'პირადი ნომერი / პასპორტი: ' . self::documentText($effective);
			$lines[] = 'ტელეფონი: ' . ($effective['phone'] !== '' ? $effective['phone'] : '-');
			$lines[] = 'შეინახა: ' . self::userName($userId);
			\Bitrix\Crm\Timeline\CommentEntry::create([
				'TEXT' => implode("\n", $lines),
				'AUTHOR_ID' => $userId ?: 1,
				'BINDINGS' => [
					['ENTITY_TYPE_ID' => \CCrmOwnerType::Deal, 'ENTITY_ID' => $ctx['dealId']],
					['ENTITY_TYPE_ID' => \CCrmOwnerType::Contact, 'ENTITY_ID' => $newId],
				],
			]);
		}
		catch (\Throwable $e)
		{
			self::log('client change comment for deal ' . $ctx['dealId'] . ' failed: ' . $e->getMessage());
		}
		// მოლოდინში ჩანაწერი: BP 113 აქედან იღებს ახალ კლიენტს (finalizeClientChange)
		$pendingId = self::savePending($ctx, $userId, $newId, $effective, $created);
		self::log('client change: deal ' . $ctx['dealId'] . ' new client ' . $newId . ($created ? ' (created)' : '') . ' saved by ' . $userId . ', pending record ' . $pendingId);
		if (!$pendingId)
		{
			return ['ok' => false, 'error' => 'ჩანაწერი სიაში ვერ შეინახა (სია owner_changes).'];
		}

		return ['ok' => true, 'contactId' => $newId, 'fullName' => $fullName, 'created' => $created];
	}

	/**
	 * ეტაპი 2: შაბლონი - მხოლოდ Disk-ის ფაილი DOC_ID (საქაღალდის მიუხედავად).
	 * სახელი თუ „SALE$ენა$პროექტი$ტიპი$სახელი" ფორმატშია, ნაჩვენებია მხოლოდ ბოლო ნაწილი.
	 * @return array [['ID', 'FILE_ID', 'display_name', 'filter_langs'], ...] (ცარიელი, თუ ფაილი ვერ მოიძებნა)
	 */
	public static function docTemplates(array $ctx = [])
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

	/** ეტაპი 2: დაგენერირებული ფაილი (b_file ID) -> მოლოდინში ჩანაწერში; მდგომარეობა „document" (ეტაპი 1 იბლოკება) */
	public static function rememberDoc($dealId, $fileId, $name)
	{
		$pending = self::pendingRecord($dealId);
		if (!$pending)
		{
			return;
		}
		$docs = array_values((array)($pending['DATA']['docs'] ?? []));
		$docs[] = ['fileId' => (int)$fileId, 'name' => (string)$name, 'at' => date('d/m/Y H:i')];
		self::updatePending($pending, ['docs' => $docs, 'stage' => 'document']);
	}

	/** ფაილი ამ დილის პროცესს ეკუთვნის? (დაგენერირებული ან ატვირთული ხელმოწერილი) */
	public static function docAllowed($dealId, $fileId)
	{
		$fileId = (int)$fileId;
		if ($fileId <= 0)
		{
			return false;
		}
		$st = self::clientState($dealId);
		foreach ($st['docs'] as $doc)
		{
			if ((int)$doc['fileId'] === $fileId)
			{
				return true;
			}
		}

		return $st['signed'] && (int)$st['signed']['fileId'] === $fileId;
	}

	/** ფაილის სახელი პროცესიდან (ჩამოტვირთვისთვის) */
	public static function docName($dealId, $fileId)
	{
		$st = self::clientState($dealId);
		foreach (array_merge($st['docs'], $st['signed'] ? [$st['signed']] : []) as $doc)
		{
			if ((int)$doc['fileId'] === (int)$fileId)
			{
				return (string)$doc['name'];
			}
		}

		return '';
	}

	/**
	 * ეტაპი 3: ხელმოწერილი დოკუმენტის ატვირთვა + BP 113 After Sales დილზე, პარამეტრი BP_DOC_PARAM = ატვირთული ფაილი.
	 * @param array $file $_FILES['signed']
	 * @param bool $confirmed მომხმარებელმა დაადასტურა, რომ დოკუმენტი ხელმოწერილია
	 */
	public static function startClientWorkflow($dealId, $userId, array $file, $confirmed)
	{
		$userId = (int)$userId;
		$ctx = self::clientContext($dealId);
		if ($ctx['error'] !== '')
		{
			return ['ok' => false, 'error' => $ctx['error']];
		}
		if (!self::canUse($userId, $ctx))
		{
			return ['ok' => false, 'error' => 'უფლება არ გაქვთ.'];
		}
		$st = self::clientState($ctx['dealId']);
		if ($st['stage'] === 'sent')
		{
			return ['ok' => false, 'error' => 'მოთხოვნა უკვე გაგზავნილია და ელოდება ბიზნეს-პროცესს.'];
		}
		if ($st['stage'] !== 'document')
		{
			return ['ok' => false, 'error' => 'ჯერ დააგენერირეთ და ჩამოტვირთეთ დოკუმენტი (ეტაპი 2).'];
		}
		if (!$confirmed)
		{
			return ['ok' => false, 'error' => 'დაადასტურეთ, რომ ატვირთული დოკუმენტი ხელმოწერილია.'];
		}

		// ხელმოწერილი ფაილი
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
		$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
		if (!in_array($ext, self::SIGNED_EXTENSIONS, true))
		{
			return ['ok' => false, 'error' => 'დაშვებულია მხოლოდ: ' . implode(', ', self::SIGNED_EXTENSIONS) . '.'];
		}
		$fileId = (int)\CFile::SaveFile([
			'name' => $name,
			'size' => (int)$file['size'],
			'tmp_name' => (string)$file['tmp_name'],
			'type' => (string)$file['type'],
			'MODULE_ID' => 'crm',
		], 'client_change');
		if ($fileId <= 0)
		{
			return ['ok' => false, 'error' => 'ფაილი ვერ შეინახა.'];
		}

		if (!Loader::includeModule('bizproc'))
		{
			\CFile::Delete($fileId);

			return ['ok' => false, 'error' => 'ბიზნეს-პროცესების მოდული არ არის ჩართული.'];
		}
		// სანამ BP გაეშვება: ჩანაწერი -> „sent" (BP შეიძლება მაშინვე დასრულდეს და ჩანაწერი დახუროს)
		$pending = self::pendingRecord($ctx['dealId']);
		$signed = ['fileId' => $fileId, 'name' => $name, 'at' => date('d/m/Y H:i')];
		if ($pending)
		{
			$fileArr = \CFile::MakeFileArray($fileId);
			$props = [];
			if ($fileArr)
			{
				$fileArr['name'] = $name;
				$fileArr['MODULE_ID'] = 'iblock';
				$props['FILES'] = ['n0' => ['VALUE' => $fileArr, 'DESCRIPTION' => 'ხელმოწერილი']];
			}
			self::updatePending($pending, ['stage' => 'sent', 'signed' => $signed, 'sentAt' => date('d/m/Y H:i'), 'sentBy' => $userId], $props);
		}

		// დეტალები: ძველი კლიენტი, ახალი კლიენტი, ბინა -> BP პარამეტრი ClientChangeInfo და თაიმლაინი
		$pendingNow = self::pendingRecord($ctx['dealId']);
		$input = (array)(($pendingNow['DATA']['input'] ?? null) ?: ($st['data'] ?? []));
		$newClient = self::proposedClient($st['contactId'], $input);
		$created = !empty($pendingNow['DATA']['created']);
		$lines = ['[B]კლიენტის ცვლილება - მოთხოვნა გაიგზავნა[/B]', 'თარიღი: ' . date('d/m/Y H:i'), ''];
		foreach ($ctx['owners'] as $i => $c)
		{
			$lines = array_merge($lines, self::clientBlock('ძველი კლიენტი' . (count($ctx['owners']) > 1 ? ' ' . ($i + 1) : ''), $c), ['']);
		}
		$lines = array_merge($lines, self::clientBlock('ახალი კლიენტი', $newClient, $created ? 'ახალი კონტაქტი' : ''), ['']);
		$apt = self::apartmentBlock($ctx);
		if ($apt)
		{
			$lines = array_merge($lines, $apt, ['']);
		}
		$dealLinks = ['After Sales დილი #' . $ctx['dealId']];
		if ($ctx['saleId'])
		{
			$dealLinks[] = 'გაყიდული დილი #' . $ctx['saleId'];
		}
		$lines[] = 'დილი: ' . implode(', ', $dealLinks) . ' (' . self::BASE_URL . '/crm/deal/details/' . $ctx['dealId'] . '/)';
		$lines[] = 'გაგზავნა: ' . self::userName($userId);
		$infoText = self::plainText($lines);
		$lines[] = 'ხელმოწერილი დოკუმენტი: [URL=' . self::BASE_URL . \CFile::GetPath($fileId) . ']' . $name . '[/URL]';

		$errors = [];
		$wfId = \CBPDocument::StartWorkflow(
			self::BP_TEMPLATE_ID,
			['crm', 'CCrmDocumentDeal', 'DEAL_' . $ctx['dealId']],
			[self::BP_DOC_PARAM => $fileId, self::BP_INFO_PARAM => $infoText, \CBPDocument::PARAM_TAGRET_USER => 'user_' . $userId],
			$errors
		);
		if (!$wfId)
		{
			$msgs = [];
			foreach ((array)$errors as $e)
			{
				$msgs[] = is_array($e) ? ($e['message'] ?? json_encode($e, JSON_UNESCAPED_UNICODE)) : (string)$e;
			}
			self::log('client change BP ' . self::BP_TEMPLATE_ID . ' for deal ' . $ctx['dealId'] . ' failed: ' . implode('; ', $msgs));
			// უკან: ეტაპი 3 (ხელახლა ატვირთვა)
			$pending = self::pendingRecord($ctx['dealId']);
			if ($pending)
			{
				self::updatePending($pending, ['stage' => 'document', 'signed' => null, 'sentAt' => '']);
			}
			\CFile::Delete($fileId);

			return ['ok' => false, 'error' => 'ბიზნეს-პროცესი ვერ გაეშვა: ' . ($msgs ? implode('; ', $msgs) : 'უცნობი შეცდომა')];
		}
		// ჩანაწერი ჯერ კიდევ მოლოდინშია (BP-მ თუ უკვე დაასრულა, აღარ ვეხებით)
		$pending = self::pendingRecord($ctx['dealId']);
		if ($pending)
		{
			self::updatePending($pending, ['wfId' => (string)$wfId], ['WORKFLOW_ID' => (string)$wfId]);
		}
		// თაიმლაინი (იგივე დეტალები + BP ID)
		$lines[] = 'ბიზნეს-პროცესი #' . self::BP_TEMPLATE_ID . ' - ელოდება დადასტურებას';
		self::dealComment($ctx, $lines, $userId);
		self::log('client change BP ' . self::BP_TEMPLATE_ID . ' started on deal ' . $ctx['dealId'] . ' by ' . $userId . ', signed file ' . $fileId . ', wf ' . $wfId);

		return ['ok' => true, 'workflowId' => (string)$wfId, 'fileName' => $name];
	}

	// ================================================================ client change: მოლოდინში ჩანაწერი + დასრულება (BP 113)

	/** ბოლო „მოლოდინში" ჩანაწერი (სია owner_changes) ამ After Sales დილისთვის, ან null */
	public static function pendingRecord($dealId)
	{
		$iblockId = self::iblockId();
		if (!$iblockId || (int)$dealId <= 0)
		{
			return null;
		}
		$res = \CIBlockElement::GetList(['ID' => 'DESC'], ['IBLOCK_ID' => $iblockId, 'CHECK_PERMISSIONS' => 'N', 'PROPERTY_AS_DEAL_ID' => (int)$dealId],
			false, ['nTopCount' => 10], ['ID', 'IBLOCK_ID', 'NAME', 'DATE_CREATE']);
		while ($ob = $res->GetNextElement())
		{
			$item = self::itemFromElement($ob);
			if (($item['DATA']['status'] ?? '') === 'pending')
			{
				return $item;
			}
		}

		return null;
	}

	/** ეტაპი 1: ახალი კლიენტის მონაცემები -> „მოლოდინში" ჩანაწერი (ძველი მოლოდინში ჩანაწერი იცვლება) */
	private static function savePending(array $ctx, $userId, $newId, array $input, $created)
	{
		if (!self::iblockId())
		{
			return 0;
		}
		$newData = self::contactData($newId);
		$data = ['status' => 'pending', 'stage' => 'client', 'mode' => 'client', 'contactId' => (int)$newId, 'input' => $input, 'created' => (bool)$created,
			'new' => $newData, 'docs' => [], 'signed' => null];
		$props = [
			'DEAL' => $ctx['dealId'],
			'DEAL_ID' => $ctx['saleId'],
			'AS_DEAL_ID' => $ctx['dealId'],
			'OLD_CONTACT_IDS' => implode(',', array_column($ctx['owners'], 'id')),
			'NEW_CONTACT_ID' => (int)$newId,
			'NEW_OWNER' => self::ownerText($newData),
			'PROPERTY' => self::propertyText($ctx['property']),
			'INITIATOR' => (int)$userId,
			'CREATED_AT' => \ConvertTimeStamp(time(), 'FULL'),
			'DATA_JSON' => json_encode($data, JSON_UNESCAPED_UNICODE),
		];
		$name = mb_substr('კლიენტის ცვლილება (მოლოდინში) - დილი #' . $ctx['dealId'] . ' -> ' . trim($input['name'] . ' ' . $input['lastName']), 0, 250);
		$pending = self::pendingRecord($ctx['dealId']);
		$el = new \CIBlockElement();
		self::$internalWrite = true;
		if ($pending)
		{
			$el->Update($pending['ID'], ['NAME' => $name, 'MODIFIED_BY' => (int)$userId]);
			\CIBlockElement::SetPropertyValuesEx($pending['ID'], self::iblockId(), $props);
			$id = (int)$pending['ID'];
		}
		else
		{
			$id = (int)$el->Add([
				'IBLOCK_ID' => self::iblockId(),
				'NAME' => $name,
				'ACTIVE' => 'Y',
				'CREATED_BY' => (int)$userId,
				'MODIFIED_BY' => (int)$userId,
				'PROPERTY_VALUES' => $props,
			], false, false);
		}
		self::$internalWrite = false;
		if (!$id)
		{
			self::log('client change pending record for deal ' . $ctx['dealId'] . ' failed: ' . $el->LAST_ERROR);
		}

		return $id;
	}

	/**
	 * ბიზნეს-პროცესიდან (BP 113, „PHP კოდი" ბლოკი, დადასტურების შემდეგ):
	 * კლიენტის ცვლილების შესრულება „მოლოდინში" ჩანაწერის მიხედვით.
	 *  1. ახალი კლიენტის კონტაქტი: ეტაპ 1-ში შეყვანილი მონაცემები იწერება კონტაქტში (ცარიელი არაფერს შლის, ტელეფონი/ელფოსტა ემატება).
	 *  2. After Sales და გაყიდული დილი: ძველი კონტაქტ(ებ)ი -> ახალი (ერთ ტრანზაქციაში), პროდუქტის OWNER_PERSONAL_CONTACT.
	 *  3. ჩანაწერი -> „შესრულებულია" (ძველი/ახალი კლიენტის მონაცემები ცვლილების მომენტისთვის), თაიმლაინის კომენტარი.
	 * @return array ['ok' => bool, 'error' => '', 'contactId', 'elementId']
	 */
	public static function finalizeClientChange($dealId, $userId = 1)
	{
		$dealId = (int)$dealId;
		$userId = (int)$userId ?: 1;
		$pending = self::pendingRecord($dealId);
		if (!$pending)
		{
			return ['ok' => false, 'error' => 'დილზე #' . $dealId . ' კლიენტის ცვლილების მოლოდინში ჩანაწერი ვერ მოიძებნა.'];
		}
		$d = $pending['DATA'];
		$newId = (int)($d['contactId'] ?? 0);
		$input = (array)($d['input'] ?? []);
		$ctx = self::context($dealId);
		if ($ctx['error'] !== '')
		{
			return ['ok' => false, 'error' => $ctx['error']];
		}
		$oldIds = array_values(array_diff(array_column($ctx['owners'], 'id'), [$newId]));
		if ($newId <= 0 || !self::contactData($newId))
		{
			return ['ok' => false, 'error' => 'ახალი კლიენტის კონტაქტი #' . $newId . ' ვერ მოიძებნა.'];
		}
		if (!$oldIds)
		{
			return ['ok' => false, 'error' => 'დილზე შესაცვლელი კლიენტი არ არის (ახალი კლიენტი უკვე მიბმულია?).'];
		}
		$oldData = self::contactsData($oldIds);

		// 1. კონტაქტის მონაცემები
		$contact = [];
		foreach (array_keys(self::FIELDS) as $k)
		{
			$contact[$k] = (string)($input[$k] ?? '');
		}
		$contactChanges = [];
		$error = '';
		if (!self::saveContact($newId, $contact, 0, $userId, $contactChanges, $error))
		{
			return ['ok' => false, 'error' => $error];
		}

		// 2. დილები + პროდუქტი
		try
		{
			$applied = self::applyToDeal($ctx, $oldIds, $newId, $userId);
		}
		catch (\Throwable $e)
		{
			self::log('client change finalize deal ' . $dealId . ' failed: ' . $e->getMessage());

			return ['ok' => false, 'error' => 'კლიენტი ვერ შეიცვალა: ' . $e->getMessage()];
		}

		// 2.1 ძველი კლიენტი -> დილის ველი F_OLD_CLIENT (After Sales + გაყიდული)
		self::saveOldClientField($ctx, $oldData, $userId);

		// 3. ჩანაწერი -> შესრულებულია
		$newData = self::contactData($newId);
		$changeDate = date('d/m/Y');
		$data = [
			'status' => 'done',
			'mode' => 'client',
			'contactId' => $newId,
			'input' => $input,
			'old' => $oldData,
			'new' => $newData,
			'created' => !empty($d['created']),
			'contactChanges' => $contactChanges,
			'property' => $ctx['property'],
			'applied' => $applied,
			'docs' => $d['docs'] ?? [],
			'signed' => $d['signed'] ?? null,
			'wfId' => $d['wfId'] ?? '',
		];
		$names = implode(' / ', array_column($oldData, 'fullName'));
		self::$internalWrite = true;
		(new \CIBlockElement())->Update($pending['ID'], [
			'NAME' => mb_substr('კლიენტის ცვლილება - დილი #' . $ctx['mainId'] . ' - ' . $names . ' -> ' . $newData['fullName'], 0, 250),
			'MODIFIED_BY' => $userId,
		]);
		\CIBlockElement::SetPropertyValuesEx($pending['ID'], self::iblockId(), [
			'DEAL' => $ctx['mainId'],
			'DEAL_ID' => $ctx['saleId'],
			'AS_DEAL_ID' => $ctx['asId'],
			'OLD_CONTACT_IDS' => implode(',', $oldIds),
			'NEW_CONTACT_ID' => $newId,
			'OLD_OWNER' => implode("\n\n", array_map([self::class, 'ownerText'], $oldData)),
			'NEW_OWNER' => self::ownerText($newData),
			'PROPERTY' => self::propertyText($ctx['property']),
			'CHANGE_DATE' => $changeDate,
			'DATA_JSON' => json_encode($data, JSON_UNESCAPED_UNICODE),
		]);
		self::$internalWrite = false;

		$base = [
			'userId' => $userId,
			'changeDate' => $changeDate,
			'comment' => 'დადასტურებულია ბიზნეს-პროცესით #' . self::BP_TEMPLATE_ID,
			'newData' => $newData,
			'created' => !empty($d['created']),
			'contactChanges' => $contactChanges,
			'signed' => $d['signed'] ?? null,
		];
		self::addComment($ctx, $oldData, $base, $applied, (int)$pending['ID'], []);
		self::log('client change finalized: deal ' . $dealId . ' (sale ' . $ctx['saleId'] . '): ' . implode(',', $oldIds) . ' -> ' . $newId . ', record ' . $pending['ID']);

		return ['ok' => true, 'error' => '', 'contactId' => $newId, 'elementId' => (int)$pending['ID']];
	}

	/**
	 * ბიზნეს-პროცესიდან (BP 113, უარყოფის შტო, „PHP კოდი"): კლიენტის ცვლილება უარყოფილია.
	 * კონტაქტები არ იცვლება; ჩანაწერი იხურება და შემდეგ პოპაპი ისევ პირველი ეტაპიდან იწყება.
	 */
	public static function rejectClientChange($dealId, $userId = 1, $comment = '')
	{
		$dealId = (int)$dealId;
		$userId = (int)$userId ?: 1;
		$pending = self::pendingRecord($dealId);
		if (!$pending)
		{
			return ['ok' => false, 'error' => 'დილზე #' . $dealId . ' კლიენტის ცვლილების მოლოდინში ჩანაწერი ვერ მოიძებნა.'];
		}
		$comment = self::cleanText($comment, 2000);
		self::updatePending($pending, ['status' => 'rejected', 'rejectedAt' => date('d/m/Y H:i:s'), 'rejectedBy' => $userId, 'rejectComment' => $comment]);
		$ctx = self::clientContext($dealId);
		$newClient = self::proposedClient((int)($pending['DATA']['contactId'] ?? 0), (array)($pending['DATA']['input'] ?? []));
		$lines = ['[B]კლიენტის ცვლილება უარყოფილია[/B] - კლიენტი არ შეიცვალა', 'თარიღი: ' . date('d/m/Y H:i'), ''];
		$owners = $ctx['error'] === '' ? $ctx['owners'] : [];
		foreach ($owners as $i => $c)
		{
			$lines = array_merge($lines, self::clientBlock('მიმდინარე კლიენტი (რჩება)' . (count($owners) > 1 ? ' ' . ($i + 1) : ''), $c), ['']);
		}
		$lines = array_merge($lines, self::clientBlock('შემოთავაზებული ახალი კლიენტი', $newClient), ['']);
		$apt = $ctx['error'] === '' ? self::apartmentBlock($ctx) : [];
		if ($apt)
		{
			$lines = array_merge($lines, $apt, ['']);
		}
		$lines[] = 'უარყო: ' . self::userName($userId);
		if ($comment !== '')
		{
			$lines[] = 'კომენტარი: ' . $comment;
		}
		self::dealComment($ctx['error'] === '' ? $ctx : ['dealId' => $dealId], $lines, $userId);
		self::log('client change rejected: deal ' . $dealId . ', record ' . $pending['ID'] . ' by ' . $userId);

		return ['ok' => true, 'error' => ''];
	}

	// ================================================================ change

	/**
	 * მესაკუთრის ცვლილება.
	 * @param array $input oldContactIds[], newContactId (0 = ახალი კონტაქტი), contact (FIELDS), changeDate, comment, extraDeals[]
	 * @return array ['ok' => bool, 'error' => '', 'id' => ისტორიის ელემენტი, 'contactId', 'deals' => [...], 'warnings' => [...]]
	 */
	public static function submit($dealId, $userId, array $input, array $files = [])
	{
		$userId = (int)$userId;
		if (!self::iblockId())
		{
			return ['ok' => false, 'error' => self::labels()['whoGen'] . ' ცვლილების სია არ არის შექმნილი (გაუშვით /custom/ownerchange/install.php).'];
		}
		$ctx = self::context($dealId);
		if ($ctx['error'] !== '')
		{
			return ['ok' => false, 'error' => $ctx['error']];
		}
		if (!self::canUse($userId, $ctx))
		{
			return ['ok' => false, 'error' => self::labels()['whoGen'] . ' ცვლილების უფლება არ გაქვთ.'];
		}

		// ძველი მესაკუთრე(ები) - მხოლოდ დილზე მიბმულებიდან
		$ownerIds = array_column($ctx['owners'], 'id');
		$oldIds = array_values(array_intersect($ownerIds, array_map('intval', (array)($input['oldContactIds'] ?? []))));
		if (!$oldIds)
		{
			return ['ok' => false, 'error' => 'აირჩიეთ, რომელი მესაკუთრე იცვლება.'];
		}

		// ახალი მესაკუთრე
		$newId = (int)($input['newContactId'] ?? 0);
		$current = null;
		if ($newId > 0)
		{
			if (in_array($newId, $oldIds, true))
			{
				return ['ok' => false, 'error' => 'ახალი მესაკუთრე იგივეა, რაც ძველი.'];
			}
			$current = self::contactData($newId);
			if (!$current)
			{
				return ['ok' => false, 'error' => 'არჩეული კონტაქტი #' . $newId . ' ვერ მოიძებნა.'];
			}
		}
		$contact = self::inputContact((array)($input['contact'] ?? []));
		$effective = $contact;
		if ($current)
		{
			foreach (self::FIELDS as $k => $label)
			{
				if ($effective[$k] === '')
				{
					$effective[$k] = (string)$current[$k];
				}
			}
		}
		$error = self::validateContact($effective);
		if ($error !== '')
		{
			return ['ok' => false, 'error' => $error];
		}
		// დუბლიკატი: ახალი კონტაქტის ან არსებულში შეცვლილი პირადი ნომერი/პასპორტი სხვა კონტაქტს უკვე აქვს
		$checkPid = $contact['pid'];
		$checkPassport = $contact['passport'];
		if ($current)
		{
			$checkPid = $checkPid === $current['pid'] ? '' : $checkPid;
			$checkPassport = $checkPassport === $current['passport'] ? '' : $checkPassport;
		}
		$dup = self::contactByDocument($checkPid, $checkPassport, $newId);
		if ($dup)
		{
			$dupData = self::contactData($dup['id']);

			return [
				'ok' => false,
				'error' => 'ამ ' . $dup['field'] . ' უკვე არსებობს კონტაქტი #' . $dup['id'] . ($dupData ? ' (' . $dupData['fullName'] . ')' : '') . ' - აირჩიეთ ის ძებნიდან.',
				'duplicate' => $dupData,
			];
		}

		$changeDate = self::dateOut($input['changeDate'] ?? '');
		$changeKey = self::dateKey($changeDate);
		if (!$changeKey)
		{
			return ['ok' => false, 'error' => 'მიუთითეთ ცვლილების თარიღი (დდ/თთ/წწწწ).'];
		}
		if ($changeKey > (int)date('Ymd'))
		{
			return ['ok' => false, 'error' => 'ცვლილების თარიღი მომავალში ვერ იქნება.'];
		}
		$comment = self::cleanText($input['comment'] ?? '', 5000);

		// იგივე მესაკუთრის სხვა პროდუქტები
		$extra = [];
		$wanted = array_map('intval', (array)($input['extraDeals'] ?? []));
		if ($wanted)
		{
			foreach (self::otherDeals($oldIds, $ctx['saleId']) as $od)
			{
				if (in_array($od['id'], $wanted, true))
				{
					$extra[] = $od['id'];
				}
			}
		}

		$fileValues = self::collectFiles($files, $error);
		if ($fileValues === null)
		{
			return ['ok' => false, 'error' => $error];
		}

		// ძველი მესაკუთრეების მონაცემები ცვლილებამდე (ისტორიისთვის)
		$oldData = self::contactsData($oldIds);

		// 1. ახალი კონტაქტი (შექმნა) ან არსებულის მონაცემების შევსება/განახლება
		$contactChanges = [];
		$assignedBy = (int)(($ctx['sale'] ?: $ctx['as'])['ASSIGNED_BY_ID'] ?? 0);
		$newId = self::saveContact($newId, $contact, $assignedBy ?: $userId, $userId, $contactChanges, $error);
		if (!$newId)
		{
			return ['ok' => false, 'error' => $error];
		}
		$created = !$current;
		$newData = self::contactData($newId);

		// 2. დილები: მთავარი + არჩეული სხვა პროდუქტები
		$base = [
			'userId' => $userId,
			'changeDate' => $changeDate,
			'comment' => $comment,
			'newData' => $newData,
			'created' => $created,
			'contactChanges' => $contactChanges,
		];
		$results = [];
		$warnings = [];
		$firstElementId = 0;
		$diskFiles = null;
		$targets = array_merge([['ctx' => $ctx, 'oldIds' => $oldIds]], array_map(function ($id) use ($oldIds) {
			return ['ctxDealId' => $id, 'oldIds' => $oldIds];
		}, $extra));
		foreach ($targets as $i => $t)
		{
			$tctx = $t['ctx'] ?? self::context($t['ctxDealId']);
			if ($tctx['error'] !== '')
			{
				$warnings[] = 'დილი #' . (int)$t['ctxDealId'] . ': ' . $tctx['error'];
				continue;
			}
			$tOld = array_values(array_intersect($t['oldIds'], array_column($tctx['owners'], 'id')));
			if (!$tOld)
			{
				$warnings[] = 'დილი #' . $tctx['mainId'] . ': ძველი მესაკუთრე აღარ არის მიბმული.';
				continue;
			}
			try
			{
				$applied = self::applyToDeal($tctx, $tOld, $newId, $userId);
			}
			catch (\Throwable $e)
			{
				self::log('deal ' . $tctx['mainId'] . ' change failed: ' . $e->getMessage());
				if ($i === 0)
				{
					return [
						'ok' => false,
						'error' => (self::LABEL_MODE === 'client' ? 'კლიენტი' : 'მესაკუთრე') . ' ვერ შეიცვალა: ' . $e->getMessage() . ($created ? ' (ახალი კონტაქტი #' . $newId . ' შეიქმნა და სისტემაში დარჩა)' : ''),
					];
				}
				$warnings[] = 'დილი #' . $tctx['mainId'] . ': მესაკუთრე ვერ შეიცვალა - ' . $e->getMessage();
				continue;
			}

			// ისტორია (პირველ ელემენტში ატვირთული ფაილები, დანარჩენებში - მათი ასლი)
			$tOldData = array_values(array_filter($oldData, function ($c) use ($tOld) {
				return in_array($c['id'], $tOld, true);
			}));
			$elementFiles = $i === 0 || !$firstElementId ? $fileValues : self::copyElementFiles($firstElementId);
			$elementId = self::addHistory($tctx, $tOldData, $base, $applied, $elementFiles);
			if (!$elementId)
			{
				$warnings[] = 'დილი #' . $tctx['mainId'] . ': ისტორიის ჩანაწერი ვერ შეიქმნა (მესაკუთრე შეიცვალა).';
			}
			if (!$firstElementId && $elementId)
			{
				$firstElementId = $elementId;
			}
			if ($diskFiles === null)
			{
				$diskFiles = $firstElementId ? self::diskAttachments(self::elementFileIds($firstElementId), $userId) : [];
			}

			self::addComment($tctx, $tOldData, $base, $applied, $elementId, $diskFiles);
			$wfId = self::startNotification($tctx, $tOldData, $base, $elementId);
			if ($elementId && $wfId)
			{
				self::setProps($elementId, ['WORKFLOW_ID' => $wfId]);
			}
			// null = BP არ არის მითითებული (შეტყობინება გამორთულია) - გაფრთხილება არ ჩანს
			if ($wfId === '')
			{
				$warnings[] = 'დილი #' . $tctx['mainId'] . ': შეტყობინება ვერ გაიგზავნა (იხ. ლოგი).';
			}
			$results[] = [
				'saleId' => $tctx['saleId'],
				'asId' => $tctx['asId'],
				'property' => self::propertyText($tctx['property']),
				'elementId' => $elementId,
			];
			self::log('deal ' . $tctx['mainId'] . ' (as ' . $tctx['asId'] . '): owner ' . implode(',', $tOld) . ' -> ' . $newId
				. ' by ' . $userId . ', element ' . $elementId . ', wf ' . $wfId);
		}

		return [
			'ok' => true,
			'id' => $firstElementId,
			'contactId' => $newId,
			'contactName' => $newData ? $newData['fullName'] : '',
			'created' => $created,
			'contactChanges' => $contactChanges,
			'deals' => $results,
			'warnings' => $warnings,
		];
	}

	/**
	 * ერთი პროდუქტის (გაყიდული + After Sale დილი) ცვლილება ერთ ტრანზაქციაში.
	 * @return array ['sale' => [before, after], 'as' => [before, after], 'products' => [id => old], 'calc' => bool]
	 */
	private static function applyToDeal(array $ctx, array $oldIds, $newId, $userId)
	{
		$conn = Application::getConnection();
		$out = ['sale' => null, 'as' => null, 'products' => []];
		$conn->startTransaction();
		try
		{
			$mainAfter = null;
			foreach (['sale', 'as'] as $key)
			{
				$deal = $ctx[$key];
				if (!$deal)
				{
					continue;
				}
				$id = (int)$deal['ID'];
				$before = self::bindings($id);
				$beforeIds = array_column($before, 'CONTACT_ID');
				if (array_intersect($oldIds, $beforeIds))
				{
					$after = self::replaceBindings($before, $oldIds, $newId);
				}
				elseif ($mainAfter !== null)
				{
					// After Sale დილზე ძველი მესაკუთრე არ ეწერა - გაყიდული დილის ახალ კონტაქტებს ვიმეორებთ
					$after = $mainAfter;
				}
				else
				{
					continue;
				}
				$fields = ['CONTACT_BINDINGS' => $after];
				$calc = self::F_CALC_CLIENT !== '' ? self::replaceCalcClient($deal[self::F_CALC_CLIENT] ?? null, $oldIds, $newId) : null;
				if ($calc !== null)
				{
					$fields[self::F_CALC_CLIENT] = $calc;
				}
				$entity = new \CCrmDeal(false);
				if (!$entity->Update($id, $fields, true, true, [
					'CURRENT_USER' => (int)$userId,
					'DISABLE_USER_FIELD_CHECK' => true,
					'DISABLE_REQUIRED_USER_FIELD_CHECK' => true,
					'REGISTER_SONET_EVENT' => false,
				]))
				{
					throw new \RuntimeException('დილი #' . $id . ': ' . ($entity->LAST_ERROR ?: 'განახლება ვერ მოხერხდა'));
				}
				$check = array_column(self::bindings($id), 'CONTACT_ID');
				if (!in_array((int)$newId, $check, true) || array_intersect($oldIds, $check))
				{
					throw new \RuntimeException('დილი #' . $id . ': კონტაქტი ვერ შეიცვალა');
				}
				$out[$key] = ['id' => $id, 'before' => $beforeIds, 'after' => $check];
				if ($key === 'sale' || $mainAfter === null)
				{
					$mainAfter = $after;
				}
			}
			if (!$out['sale'] && !$out['as'])
			{
				throw new \RuntimeException('დილზე ძველი მესაკუთრე ვერ მოიძებნა');
			}

			// პროდუქტი (ბინა): Owner (ფიზიკური პირი) = დილის პირველადი კონტაქტი
			if ($ctx['saleId'] && $ctx['property']['productIds'] && Loader::includeModule('iblock'))
			{
				$primary = self::primaryContact($ctx['saleId']);
				$res = \CIBlockElement::GetList([], ['IBLOCK_ID' => self::PRODUCT_IBLOCK, 'ID' => $ctx['property']['productIds'], 'CHECK_PERMISSIONS' => 'N'], false, false,
					['ID', 'IBLOCK_ID', 'PROPERTY_OWNER_DEAL', 'PROPERTY_OWNER_PERSONAL_CONTACT']);
				while ($p = $res->Fetch())
				{
					$ownerDeal = (int)preg_replace('/\D/', '', (string)$p['PROPERTY_OWNER_DEAL_VALUE']);
					$oldOwner = (string)$p['PROPERTY_OWNER_PERSONAL_CONTACT_VALUE'];
					if ($ownerDeal === (int)$ctx['saleId'] && $primary > 0 && $oldOwner !== (string)$primary)
					{
						\CIBlockElement::SetPropertyValuesEx((int)$p['ID'], self::PRODUCT_IBLOCK, ['OWNER_PERSONAL_CONTACT' => (string)$primary]);
						$out['products'][(int)$p['ID']] = $oldOwner;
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

		return $out;
	}

	/** ძველი კონტაქტ(ებ)ის ადგილას ახალი; თუ ახალი უკვე თანამესაკუთრეა - ძველი უბრალოდ იშლება */
	private static function replaceBindings(array $bindings, array $oldIds, $newId)
	{
		$newId = (int)$newId;
		$newAlready = in_array($newId, array_column($bindings, 'CONTACT_ID'), true);
		$out = [];
		$placed = false;
		foreach ($bindings as $b)
		{
			$cid = (int)$b['CONTACT_ID'];
			if (in_array($cid, $oldIds, true))
			{
				if (!$placed && !$newAlready)
				{
					$out[] = ['CONTACT_ID' => $newId, 'SORT' => (int)$b['SORT'], 'ROLE_ID' => (int)$b['ROLE_ID'], 'IS_PRIMARY' => $b['IS_PRIMARY']];
					$placed = true;
				}
				continue;
			}
			$out[] = ['CONTACT_ID' => $cid, 'SORT' => (int)$b['SORT'], 'ROLE_ID' => (int)$b['ROLE_ID'], 'IS_PRIMARY' => $b['IS_PRIMARY']];
		}
		// პირველადი ზუსტად ერთი: თუ წაიშალა - ახალი მესაკუთრე ხდება პირველადი
		$primaries = array_keys(array_filter($out, function ($b) {
			return $b['IS_PRIMARY'] === 'Y';
		}));
		if (count($primaries) !== 1)
		{
			$target = 0;
			foreach ($out as $k => $b)
			{
				if ($b['CONTACT_ID'] === $newId)
				{
					$target = $k;
				}
			}
			foreach ($out as $k => $b)
			{
				$out[$k]['IS_PRIMARY'] = $k === $target ? 'Y' : 'N';
			}
		}

		return $out;
	}

	/** „კალკულატორში მოინიშნა კლიენტი" (C_<id>): ძველი -> ახალი; null - ცვლილება არ არის */
	private static function replaceCalcClient($value, array $oldIds, $newId)
	{
		$values = array_values(array_filter((array)$value, function ($v) {
			return trim((string)$v) !== '';
		}));
		if (!$values)
		{
			return null;
		}
		$out = [];
		foreach ($values as $v)
		{
			$v = trim((string)$v);
			if (preg_match('/^C_(\d+)$/i', $v, $m) && in_array((int)$m[1], $oldIds, true))
			{
				$v = 'C_' . (int)$newId;
			}
			elseif (ctype_digit($v) && in_array((int)$v, $oldIds, true))
			{
				$v = 'C_' . (int)$newId;
			}
			$out[$v] = $v;
		}
		$out = array_values($out);

		return $out === $values ? null : $out;
	}

	private static function primaryContact($dealId)
	{
		$b = self::bindings($dealId);

		return $b ? (int)$b[0]['CONTACT_ID'] : 0;
	}

	/**
	 * ახალი კონტაქტის შექმნა ან არსებულის განახლება: შევსებული ველი წერს (ცარიელი არსებულ მნიშვნელობას არ შლის),
	 * ტელეფონი/ელფოსტა ემატება, თუ კონტაქტს ასეთი ჯერ არ აქვს (ძველი არ იშლება).
	 * @return int კონტაქტის ID ან 0 (შეცდომა $error-ში)
	 */
	private static function saveContact($contactId, array $data, $assignedBy, $userId, &$changes, &$error)
	{
		$entity = new \CCrmContact(false);
		$options = ['CURRENT_USER' => (int)$userId, 'DISABLE_USER_FIELD_CHECK' => true, 'DISABLE_REQUIRED_USER_FIELD_CHECK' => true, 'REGISTER_SONET_EVENT' => false];
		$changes = [];
		if ($contactId > 0)
		{
			$cur = self::contactData($contactId);
			$fields = [];
			foreach (self::CONTACT_MAP as $k => $code)
			{
				if ($data[$k] !== '' && $data[$k] !== (string)$cur[$k])
				{
					$fields[$code] = $data[$k];
					$changes[] = ['f' => $k, 'o' => (string)$cur[$k], 'n' => $data[$k]];
				}
			}
			$fm = [];
			if ($data['phone'] !== '' && !self::phoneIn($data['phone'], $cur['phones']))
			{
				$fm['PHONE'] = ['n0' => ['VALUE' => $data['phone'], 'VALUE_TYPE' => 'MOBILE']];
				$changes[] = ['f' => 'phone', 'o' => implode(', ', $cur['phones']), 'n' => $data['phone']];
			}
			if ($data['email'] !== '' && !in_array(mb_strtolower($data['email']), array_map('mb_strtolower', $cur['emails']), true))
			{
				$fm['EMAIL'] = ['n0' => ['VALUE' => $data['email'], 'VALUE_TYPE' => 'WORK']];
				$changes[] = ['f' => 'email', 'o' => implode(', ', $cur['emails']), 'n' => $data['email']];
			}
			if ($fm)
			{
				$fields['FM'] = $fm;
			}
			if ($fields && !$entity->Update((int)$contactId, $fields, true, true, $options))
			{
				$error = 'კონტაქტის #' . (int)$contactId . ' მონაცემები ვერ განახლდა: ' . ($entity->LAST_ERROR ?: 'შეცდომა');
				$changes = [];

				return 0;
			}

			return (int)$contactId;
		}

		$fields = [
			'NAME' => $data['name'],
			'LAST_NAME' => $data['lastName'],
			'OPENED' => 'Y',
			'ASSIGNED_BY_ID' => (int)$assignedBy,
			'FM' => ['PHONE' => ['n0' => ['VALUE' => $data['phone'], 'VALUE_TYPE' => 'MOBILE']]],
		];
		foreach (['pid', 'passport', 'birthdate', 'legalAddress', 'actualAddress'] as $k)
		{
			if ($data[$k] !== '')
			{
				$fields[self::CONTACT_MAP[$k]] = $data[$k];
			}
		}
		if ($data['email'] !== '')
		{
			$fields['FM']['EMAIL'] = ['n0' => ['VALUE' => $data['email'], 'VALUE_TYPE' => 'WORK']];
		}
		$id = (int)$entity->Add($fields, true, $options);
		if ($id <= 0)
		{
			$error = 'ახალი კონტაქტი ვერ შეიქმნა: ' . ($entity->LAST_ERROR ?: 'შეცდომა');

			return 0;
		}
		self::log("contact $id created by $userId");

		return $id;
	}

	private static function phoneIn($phone, array $phones)
	{
		$d = preg_replace('/\D/', '', (string)$phone);
		$tail = substr($d, -9);
		foreach ($phones as $p)
		{
			$pd = preg_replace('/\D/', '', (string)$p);
			if ($pd === $d || ($tail !== '' && strlen($tail) >= 9 && substr($pd, -9) === $tail))
			{
				return true;
			}
		}

		return false;
	}

	private static function inputContact(array $in)
	{
		$out = [];
		foreach (self::FIELDS as $k => $label)
		{
			$out[$k] = self::cleanText(str_replace("\n", ' ', (string)($in[$k] ?? '')), in_array($k, ['legalAddress', 'actualAddress'], true) ? 500 : 150);
		}
		$out['email'] = mb_strtolower($out['email']);
		if ($out['birthdate'] !== '')
		{
			$key = self::dateKey($out['birthdate']);
			$out['birthdate'] = $key ? self::dateOut($out['birthdate']) : '!' . $out['birthdate'];
		}

		return $out;
	}

	private static function validateContact(array $c)
	{
		if ($c['name'] === '' || $c['lastName'] === '')
		{
			return 'შეავსეთ ახალი მესაკუთრის სახელი და გვარი.';
		}
		if ($c['pid'] === '' && $c['passport'] === '')
		{
			return 'შეავსეთ ახალი მესაკუთრის პირადი ნომერი ან პასპორტის ნომერი.';
		}
		if (strlen(preg_replace('/\D/', '', $c['phone'])) < 6)
		{
			return 'შეავსეთ ახალი მესაკუთრის ტელეფონი.';
		}
		if ($c['email'] !== '' && !filter_var($c['email'], FILTER_VALIDATE_EMAIL))
		{
			return 'ელფოსტა არასწორია.';
		}
		if ($c['birthdate'] !== '')
		{
			$key = self::dateKey($c['birthdate']);
			if (!$key || $key < 19000101 || $key > (int)date('Ymd'))
			{
				return 'დაბადების თარიღი არასწორია (დდ/თთ/წწწწ).';
			}
		}

		return '';
	}

	// ================================================================ history / timeline / notification

	private static function addHistory(array $ctx, array $oldData, array $base, array $applied, array $fileValues)
	{
		$newData = $base['newData'];
		$props = [
			'DEAL' => $ctx['mainId'],
			'DEAL_ID' => $ctx['saleId'],
			'AS_DEAL_ID' => $ctx['asId'],
			'OLD_CONTACT_IDS' => implode(',', array_column($oldData, 'id')),
			'NEW_CONTACT_ID' => (int)$newData['id'],
			'OLD_OWNER' => implode("\n\n", array_map([self::class, 'ownerText'], $oldData)),
			'NEW_OWNER' => self::ownerText($newData),
			'PROPERTY' => self::propertyText($ctx['property']),
			'CHANGE_DATE' => $base['changeDate'],
			'COMMENT' => $base['comment'],
			'INITIATOR' => (int)$base['userId'],
			'CREATED_AT' => \ConvertTimeStamp(time(), 'FULL'),
			'DATA_JSON' => json_encode([
				'old' => $oldData,
				'new' => $newData,
				'created' => $base['created'],
				'contactChanges' => $base['contactChanges'],
				'property' => $ctx['property'],
				'applied' => $applied,
				'mode' => self::LABEL_MODE,
			], JSON_UNESCAPED_UNICODE),
		];
		if ($fileValues)
		{
			$props['FILES'] = $fileValues;
		}
		$names = implode(' / ', array_column($oldData, 'fullName'));
		$el = new \CIBlockElement();
		self::$internalWrite = true;
		$id = $el->Add([
			'IBLOCK_ID' => self::iblockId(),
			'NAME' => mb_substr(self::labels()['title'] . ' - დილი #' . $ctx['mainId'] . ' - ' . $names . ' -> ' . $newData['fullName'], 0, 250),
			'ACTIVE' => 'Y',
			'CREATED_BY' => (int)$base['userId'],
			'MODIFIED_BY' => (int)$base['userId'],
			'PROPERTY_VALUES' => $props,
		], false, false);
		self::$internalWrite = false;
		if (!$id)
		{
			self::log('history for deal ' . $ctx['mainId'] . ' failed: ' . $el->LAST_ERROR);

			return 0;
		}

		return (int)$id;
	}

	/** ერთი კომენტარი ორივე დილზე და ძველ/ახალ კონტაქტებზე (ფაილებით) */
	private static function addComment(array $ctx, array $oldData, array $base, array $applied, $elementId, array $diskFiles)
	{
		$newData = $base['newData'];
		$L = self::labels();
		$propText = self::propertyText($ctx['property']);
		$lines = ['[B]' . $L['changed'] . '[/B]' . ($propText !== '' ? ' - ' . $propText : '')];
		$lines[] = 'ცვლილების თარიღი: ' . $base['changeDate'];
		$lines[] = '';
		$apt = self::apartmentBlock($ctx);
		if ($apt)
		{
			$lines = array_merge($lines, $apt, ['']);
		}
		foreach ($oldData as $i => $c)
		{
			$lines[] = '[B]' . $L['old'] . (count($oldData) > 1 ? ' ' . ($i + 1) : '') . ':[/B] [URL=/crm/contact/details/' . $c['id'] . '/]' . $c['fullName'] . '[/URL]';
			$lines[] = self::ownerText($c, false);
			$lines[] = '';
		}
		$lines[] = '[B]' . $L['new'] . ':[/B] [URL=/crm/contact/details/' . (int)$newData['id'] . '/]' . $newData['fullName'] . '[/URL]' . ($base['created'] ? ' (ახალი კონტაქტი)' : '');
		$lines[] = self::ownerText($newData, false);
		if ($base['contactChanges'])
		{
			$lines[] = 'კონტაქტში შეივსო/განახლდა: ' . implode(', ', array_map(function ($ch) {
				return mb_strtolower(self::FIELDS[$ch['f']] ?? $ch['f']);
			}, $base['contactChanges']));
		}
		$lines[] = '';
		if ($base['comment'] !== '')
		{
			$lines[] = 'კომენტარი: ' . $base['comment'];
		}
		$dealLinks = [];
		if ($ctx['saleId'])
		{
			$dealLinks[] = 'გაყიდული დილი [URL=/crm/deal/details/' . $ctx['saleId'] . '/]#' . $ctx['saleId'] . '[/URL]';
		}
		if ($ctx['asId'])
		{
			$dealLinks[] = 'After Sales დილი [URL=/crm/deal/details/' . $ctx['asId'] . '/]#' . $ctx['asId'] . '[/URL]';
		}
		$lines[] = 'შეიცვალა: ' . implode(', ', $dealLinks) . '. ძველი კონტაქტი სისტემაში რჩება.';
		if (!empty($base['signed']['fileId']))
		{
			$lines[] = 'ხელმოწერილი დოკუმენტი: [URL=' . self::BASE_URL . \CFile::GetPath((int)$base['signed']['fileId']) . ']' . ($base['signed']['name'] ?? 'ფაილი') . '[/URL]';
		}
		$lines[] = 'შეცვალა: ' . self::userName($base['userId']);
		if ($elementId)
		{
			$lines[] = 'დეტალურად: ' . self::viewUrl($elementId);
		}

		$bindings = [];
		foreach ([$ctx['saleId'], $ctx['asId']] as $dealId)
		{
			if ((int)$dealId > 0)
			{
				$bindings[] = ['ENTITY_TYPE_ID' => \CCrmOwnerType::Deal, 'ENTITY_ID' => (int)$dealId];
			}
		}
		foreach (array_merge(array_column($oldData, 'id'), [(int)$newData['id']]) as $cid)
		{
			$bindings[] = ['ENTITY_TYPE_ID' => \CCrmOwnerType::Contact, 'ENTITY_ID' => (int)$cid];
		}
		$params = [
			'TEXT' => implode("\n", $lines),
			'AUTHOR_ID' => (int)$base['userId'] ?: 1,
			'BINDINGS' => $bindings,
		];
		if ($diskFiles)
		{
			$params['SETTINGS'] = ['HAS_FILES' => 'Y'];
			$params['FILES'] = $diskFiles;
		}
		try
		{
			\Bitrix\Crm\Timeline\CommentEntry::create($params);
		}
		catch (\Throwable $e)
		{
			self::log('timeline comment for deal ' . $ctx['mainId'] . ' failed: ' . $e->getMessage());
		}
	}

	/** შეტყობინება (Bitrix + ელფოსტა) - BP-ით, რომ ტექსტი და მიმღები მომხმარებელმა თვითონ შეცვალოს */
	private static function startNotification(array $ctx, array $oldData, array $base, $elementId)
	{
		$templateId = (int)\COption::GetOptionString('crm', self::BP_OPTION, '0');
		// BP-ს მიეწოდება კატეგორიის მიუხედავად; ცარიელი = შეტყობინება გამორთულია
		if ($templateId <= 0 || !Loader::includeModule('bizproc'))
		{
			self::log('notification skipped: BP template not set');

			return null;
		}
		$newData = $base['newData'];
		$recipients = [];
		foreach ([$ctx['sale'], $ctx['as']] as $deal)
		{
			if ($deal && (int)$deal['ASSIGNED_BY_ID'] > 0)
			{
				$recipients['user_' . (int)$deal['ASSIGNED_BY_ID']] = 'user_' . (int)$deal['ASSIGNED_BY_ID'];
			}
		}
		$p = $ctx['property'];
		$docId = (int)$ctx['mainId'];
		$errors = [];
		$wfId = \CBPDocument::StartWorkflow(
			$templateId,
			['crm', 'CCrmDocumentDeal', 'DEAL_' . $docId],
			[
				'recipients' => array_values($recipients),
				'dealId' => (string)$docId,
				'newOwnerName' => $newData['fullName'],
				'newOwnerPid' => self::documentText($newData),
				'newOwnerPhone' => $newData['phone'] !== '' ? $newData['phone'] : '-',
				'newOwnerEmail' => $newData['email'] !== '' ? $newData['email'] : '-',
				'project' => $p['project'] !== '' ? $p['project'] : '-',
				'propertyType' => $p['type'] !== '' ? $p['type'] : 'პროდუქტი',
				'block' => $p['block'] !== '' ? $p['block'] : '-',
				'floor' => $p['floor'] !== '' ? $p['floor'] : '-',
				'flat' => $p['number'] !== '' ? $p['number'] : '-',
				'oldOwnerName' => implode(' / ', array_column($oldData, 'fullName')),
				'oldOwnerPhone' => implode(' / ', array_map(function ($c) {
					return $c['phone'] !== '' ? $c['phone'] : '-';
				}, $oldData)),
				'oldOwnerPid' => implode(' / ', array_map([self::class, 'documentText'], $oldData)),
				'saleDealLink' => $ctx['saleId'] ? self::BASE_URL . '/crm/deal/details/' . $ctx['saleId'] . '/' : '-',
				'afterSaleDealLink' => $ctx['asId'] ? self::BASE_URL . '/crm/deal/details/' . $ctx['asId'] . '/' : '-',
				'changeDate' => $base['changeDate'],
				'comment' => $base['comment'] !== '' ? $base['comment'] : '-',
				'initiator' => self::userName($base['userId']),
				'historyLink' => $elementId ? self::viewUrl($elementId) : '-',
			],
			$errors
		);
		if (!$wfId)
		{
			$msgs = [];
			foreach ((array)$errors as $e)
			{
				$msgs[] = is_array($e) ? ($e['message'] ?? json_encode($e, JSON_UNESCAPED_UNICODE)) : (string)$e;
			}
			self::log('notification BP for deal ' . $docId . ' failed: ' . implode('; ', $msgs));

			return '';
		}

		return (string)$wfId;
	}

	/** ფაილები თაიმლაინის კომენტარისთვის: ისტორიის ფაილები -> ინიციატორის დისკი („ატვირთული ფაილები") -> 'n<id>' */
	private static function diskAttachments(array $fileIds, $userId)
	{
		$out = [];
		if (!$fileIds || !Loader::includeModule('disk'))
		{
			return $out;
		}
		try
		{
			$storage = \Bitrix\Disk\Driver::getInstance()->getStorageByUserId((int)$userId);
			$folder = $storage ? $storage->getFolderForUploadedFiles() : null;
			if (!$folder)
			{
				return $out;
			}
			foreach ($fileIds as $fid)
			{
				$info = \CFile::GetFileArray((int)$fid);
				$arr = \CFile::MakeFileArray((int)$fid);
				if (!$info || !$arr)
				{
					continue;
				}
				$arr['name'] = $info['ORIGINAL_NAME'] ?: $arr['name'];
				$file = $folder->uploadFile($arr, ['CREATED_BY' => (int)$userId], [], true);
				if ($file)
				{
					$out[] = 'n' . $file->getId();
				}
			}
		}
		catch (\Throwable $e)
		{
			self::log('disk attachments failed: ' . $e->getMessage());
		}

		return $out;
	}

	private static function elementFileIds($elementId)
	{
		$ids = [];
		$res = \CIBlockElement::GetProperty(self::iblockId(), (int)$elementId, [], ['CODE' => 'FILES']);
		while ($p = $res->Fetch())
		{
			if ((int)$p['VALUE'] > 0)
			{
				$ids[] = (int)$p['VALUE'];
			}
		}

		return $ids;
	}

	private static function copyElementFiles($elementId)
	{
		$values = [];
		foreach (self::elementFileIds($elementId) as $i => $fid)
		{
			$arr = \CFile::MakeFileArray($fid);
			$info = \CFile::GetFileArray($fid);
			if ($arr)
			{
				$arr['name'] = $info['ORIGINAL_NAME'] ?? $arr['name'];
				$arr['MODULE_ID'] = 'iblock';
				$values['n' . $i] = ['VALUE' => $arr, 'DESCRIPTION' => ''];
			}
		}

		return $values;
	}

	private static function collectFiles(array $files, &$error)
	{
		$values = [];
		if (empty($files['name']))
		{
			return $values;
		}
		$names = (array)$files['name'];
		$blocked = ['php', 'php3', 'php4', 'php5', 'php7', 'phtml', 'phar', 'pl', 'py', 'cgi', 'asp', 'aspx', 'jsp', 'sh', 'exe', 'bat', 'cmd', 'js', 'htaccess', 'html', 'htm', 'svg'];
		$n = 0;
		foreach ($names as $i => $name)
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

	// ================================================================ read

	public static function getItem($elementId)
	{
		$iblockId = self::iblockId();
		if (!$iblockId || (int)$elementId <= 0)
		{
			return null;
		}
		$ob = \CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId, 'ID' => (int)$elementId, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'IBLOCK_ID', 'NAME', 'DATE_CREATE'])->GetNextElement();

		return $ob ? self::itemFromElement($ob) : null;
	}

	/** დილის (გაყიდული ან After Sale) ისტორია, ახალი ზემოთ */
	public static function getDealHistory($saleId, $asId = 0)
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
			$item = self::itemFromElement($ob);
			// კლიენტის ცვლილება, რომელიც ჯერ BP-ში არ დადასტურებულა - ისტორიაში არ ჩანს
			if (($item['DATA']['status'] ?? '') === 'pending')
			{
				continue;
			}
			$out[] = $item;
		}

		return $out;
	}

	private static function itemFromElement($ob)
	{
		$f = $ob->GetFields();
		$item = ['ID' => (int)$f['ID'], 'NAME' => $f['~NAME'] ?? $f['NAME'], 'DATE_CREATE' => $f['DATE_CREATE']];
		foreach ($ob->GetProperties() as $code => $prop)
		{
			$value = array_key_exists('~VALUE', $prop) ? $prop['~VALUE'] : ($prop['VALUE'] ?? '');
			if ($prop['PROPERTY_TYPE'] === 'F')
			{
				$item[$code] = array_values(array_filter(array_map('intval', (array)$value)));
			}
			else
			{
				$item[$code] = is_array($value) ? implode(', ', $value) : (string)$value;
			}
		}
		$item['DATA'] = json_decode((string)($item['DATA_JSON'] ?? ''), true) ?: [];

		return $item;
	}

	// ================================================================ deal card tab

	/** დილის ბარათი: სიის სტანდარტული ტაბი იმალება; „მესაკუთრის ცვლილება" ემატება, თუ ისტორია არსებობს */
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
		if (!self::getDealHistory($saleId, $asId))
		{
			return $tabs;
		}
		$tabs[] = [
			'id' => 'owner_change',
			'name' => self::labels()['title'],
			'loader' => ['serviceUrl' => '/custom/ownerchange/tab.php?dealid=' . (int)$entityId],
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
		$APPLICATION->ThrowException(self::labels()['whoGen'] . ' ცვლილების ისტორიის წაშლა შეუძლია მხოლოდ ადმინისტრატორს.');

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
		$APPLICATION->ThrowException(self::labels()['whoGen'] . ' ცვლილების ისტორიის შეცვლა შეუძლია მხოლოდ ადმინისტრატორს.');

		return false;
	}

	private static function setProps($elementId, array $props)
	{
		self::$internalWrite = true;
		\CIBlockElement::SetPropertyValuesEx((int)$elementId, self::iblockId(), $props);
		self::$internalWrite = false;
	}

	// ================================================================ helpers

	/** მესაკუთრის მონაცემები ტექსტად (ისტორია/კომენტარი) */
	public static function ownerText($c, $withName = true)
	{
		if (!$c)
		{
			return '';
		}
		$address = $c['legalAddress'];
		if ($c['actualAddress'] !== '' && $c['actualAddress'] !== $c['legalAddress'])
		{
			$address = ($address !== '' ? 'იურიდიული: ' . $address . '; ' : '') . 'ფაქტიური: ' . $c['actualAddress'];
		}
		$lines = [];
		if ($withName)
		{
			$lines[] = 'სახელი და გვარი: ' . $c['fullName'] . ' (კონტაქტი #' . (int)$c['id'] . ')';
		}
		$lines[] = 'პირადი ნომერი / პასპორტი: ' . self::documentText($c);
		$lines[] = 'ტელეფონი: ' . ($c['phones'] ? implode(', ', $c['phones']) : '-');
		$lines[] = 'ელფოსტა: ' . ($c['emails'] ? implode(', ', $c['emails']) : '-');
		// $lines[] = 'დაბადების თარიღი: ' . ($c['birthdate'] !== '' ? $c['birthdate'] : '-');
		// $lines[] = 'მისამართი: ' . ($address !== '' ? $address : '-');

		return implode("\n", $lines);
	}

	/** „01234567890" / „პასპ. AB123" / „01234567890, პასპ. AB123" / „-" */
	public static function documentText($c)
	{
		$parts = [];
		if (($c['pid'] ?? '') !== '')
		{
			$parts[] = $c['pid'];
		}
		if (($c['passport'] ?? '') !== '')
		{
			$parts[] = 'პასპ. ' . $c['passport'];
		}

		return $parts ? implode(', ', $parts) : '-';
	}

	public static function viewUrl($elementId)
	{
		return self::BASE_URL . '/custom/ownerchange/view.php?id=' . (int)$elementId;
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

	/** ნებისმიერი ფორმატი -> 'd/m/Y' ('' თუ ცარიელი/არასწორი) */
	public static function dateOut($value)
	{
		$key = self::dateKey($value);
		if (!$key)
		{
			return '';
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