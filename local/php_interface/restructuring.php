<?php
/**
 * crm.monolith.ge - გრაფიკის რესტრუქტურიზაცია ჩვეულებრივი განვადების კალკულატორით (როგორც სხვა პროექტებში:
 * გაყიდულ დილზე კალკულატორი გადახდილ ნაწილს ტოვებს და დარჩენილ ვალს ანაწილებს).
 *
 * - ღილაკი „რესტრუქტურიზაცია" After Sales (კატ. 2) დილის ტულბარში, ყველას, ვინც დილს ხედავს. იხსნება
 *   /custom/calculator/?dealid=<After Sales დილი>&restruct=Y. კალკულატორი მუშაობს After Sales დილზე მიბმულ
 *   გაყიდულ (WON, კატ. 0) დილზე (UF_CRM_1796377659 „Sales deal"): გრაფიკი (სია 22) და გადახდები (სია 23) იქაა.
 * - კალკულატორში: გადახდილი ნაწილი ჩაკეტილია, ფასი შეიძლება შეიცვალოს (გაზრდა / შემცირება), დარჩენილი
 *   (ახალი ფასი - გადახდილი) ნაწილდება ჩვეულებრივად (stageCalculateGraph.php).
 * - ორი ეტაპი (Homer-ის ლოგიკით), ორივე rest/local/api/calculator/saveRestructuring.php-ით:
 *   I. „კალკულაციის შენახვა" (Restructuring::saveCalculation): ჩანაწერი სია 21-ში DASTURI „შენახული კალკულაცია",
 *      დასტურის გარეშე. მისით გენერირდება ხელშეკრულების ცვლილების დოკუმენტი (კალკულატორის ღილაკი „დოკუმენტის
 *      ჩამოტვირთვა" -> crm/deal/docs-generation.php?restruct=Y, მხოლოდ RESTRUCT$... შაბლონები; ცვლადები
 *      Restructuring::docVariables). კალკულატორი მას ხელახლა გახსნისას ჩატვირთავს.
 *   II. „დასადასტურებლად გაგზავნა" (Restructuring::saveFromCalculator) - მხოლოდ ბოლო შენახული კალკულაცია (savedId),
 *      ზუსტად იგივე ფასი და გადახდები, რითაც დოკუმენტი დაგენერირდა: ხელმოწერილი დოკუმენტები (ველი „დოკუმენტები",
 *      DOC_FIELD, მრავლობითი; ერთი ფაილი მაინც) + ჩანაწერი სია 21-ში, როგორც კალკულატორის ყველა გრაფიკი
 *      (planType „არასტანდარტული", SELECTID_GRAPH „რესტრუქტურიზაცია", ველი RESTRUCT „კი",
 *      DASTURI „დასადასტურებელი"), და ეშვება
 *   BP (option crm/restructuring_bp_template, bitrix/bp/restructuring-template.php): ნუკი (9) ან ადმინი (1, 3),
 *   ერთის დასტური საკმარისია. BP-ის PHP კოდი იძახებს Restructuring::bpDecision($this, true|false).
 * - დადასტურებისას სია 22 იცვლება: გადახდილი ნაწილი რჩება (ძველი გრაფიკის დაფარული სტრიქონები უცვლელად,
 *   ნაწილობრივ დაფარული - გადახდილ თანხამდე; გრაფიკი თუ არ ჰქონდა - გადახდები სია 23-დან, გადახდის თარიღით),
 *   გადაუხდელი სტრიქონები იშლება და ემატება ახალი გადახდები. გადახდილი ნაწილის სტრიქონებს ველი
 *   RESTRUCT_PAID „კი" („გადახდილი (რესტრუქტურიზაცია)"). ფასი თუ შეიცვალა - იმავე ტრანზაქციაში
 *   იცვლება გაყიდული და After Sales დილის ფასი (პროდუქტი, OPPORTUNITY, კვ.მ. ფასი), მერე ფასი სიტყვიერად (BP 25).
 * - ჩართვა: local/php_interface/init.php.
 */

use Bitrix\Main\Application;
use Bitrix\Main\Loader;

class Restructuring
{
	const BP_OPTION = 'restructuring_bp_template';
	/** კალკულატორის გრაფიკების სია (ისტორია და დასტური) */
	const CALC_IBLOCK = 21;
	const PLAN_IBLOCK = 22;
	const PAYMENTS_IBLOCK = 23;
	const SALE_CATEGORY = 0;
	const WON_STAGE = 'WON';
	const AS_CATEGORY = 2;
	/** After Sales დილზე: გაყიდული დილი („Sales deal", crm ტიპი) */
	const F_SRC_DEAL = 'UF_CRM_1796377659';

	/** სია 21: რესტრუქტურიზაციის ნიშანი (SELECTID_GRAPH) და გრაფიკის ტიპი (planType, როგორც კალკულატორის „არასტანდარტული") */
	const GRAPH_LABEL = 'რესტრუქტურიზაცია';
	const PLAN_TYPE_LABEL = 'არასტანდარტული';
	/** სია 21: ველი „რესტრუქტურიზაცია" („კი" რესტრუქტურიზაციის ჩანაწერზე);
	 *  სია 22: ველი „გადახდილი (რესტრუქტურიზაცია)" („კი" სტრიქონზე, რომელიც გრაფიკში რესტრუქტურიზაციისას
	 *  გადახდილი თანხის გამო დარჩა ან ჩაჯდა) */
	const F21_RESTRUCT = 'RESTRUCT';
	/** სია 21: After Sales დილი (CRM-ის ბმა) - კალკულაციები After Sales დილის ჩანართშიც („განვადების ისტორია") ჩანს;
	 *  DEAL (გაყიდული დილი) უცვლელია, მას იყენებს ყველა დანარჩენი */
	const F21_AS_DEAL = 'AS_DEAL';
	const F22_PAID = 'RESTRUCT_PAID';
	const YES = 'კი';
	/** სია 21-ის DASTURI - იგივე მნიშვნელობები, რასაც კალკულატორის BP 22 წერს */
	const ST_PENDING = 'დასადასტურებელი';
	const ST_APPROVED = 'დადასტურებული';
	const ST_REJECTED = 'უარყოფილი';
	const ST_FAILED = 'დადასტურდა, გრაფიკი ვერ შეიცვალა';
	/** I ეტაპი: შენახული კალკულაცია (დასტურის გარეშე, ხელშეკრულების ცვლილების დოკუმენტისთვის) */
	const ST_CALC = 'შენახული კალკულაცია';

	/** II ეტაპი: ხელმოწერილი დოკუმენტები - სია 21-ის ერთი მრავლობითი ფაილის ველი (ensureDocField ქმნის);
	 *  გაგზავნისთვის ერთი ფაილი მაინც აუცილებელია */
	const DOC_FIELD = 'RESTRUCT_DOCS';
	const DOC_FIELD_NAME = 'დოკუმენტები';
	const DOC_EXT = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];
	const DOC_MAX_SIZE = 20971520;
	const DOC_MAX_FILES = 20;
	/** სია 18 „ხელშეკრულებები" (დილის ტაბი): DEAL_ID - გაყიდული დილი (უპრეფიქსო ID), AGREEMENT - ფაილი, სახელი „#ბინის ნომერი".
	 *  დადასტურებული რესტრუქტურიზაციის დოკუმენტები აქაც ემატება (copyDocsToContracts); AS_DEAL_ID - After Sales დილი
	 *  (ensureContractsAsDealField), რომ იგივე ჩანაწერი After Sales დილის „ხელშეკრულებების" ტაბშიც ჩანდეს */
	const CONTRACTS_IBLOCK = 18;
	const F18_DEAL = 'DEAL_ID';
	const F18_FILE = 'AGREEMENT';
	const F18_AS_DEAL = 'AS_DEAL_ID';
	/** კალკულატორის ველები, რომლებიც შენახულ კალკულაციაში ინახება (ხელახლა ჩასატვირთად) */
	const FORM_FIELDS = ['price', 'discountNum', 'discountPerSqm', 'discountPercent', 'period', 'advancePayDate', 'advancePayment',
		'advancePaymentPercent', 'startDate', 'endDate', 'lastPayment', 'lastPaymentPercent', 'monthAmount', 'lastPayDate'];

	/** სია 22-ის PLAN_TYPE: პირველი / ბოლო სტრიქონი, შუაში 1..N (რეპორტები ამას კითხულობს - მნიშვნელობა არ იცვლება;
	 *  ეკრანზე და დოკუმენტში ეწერება „გადახდა", PLAN_TEXT / planText) */
	const PLAN_FIRST = 'პირველადი შენატანი';
	const PLAN_LAST = 'ბოლო შენატანი';
	const PLAN_TEXT = [self::PLAN_FIRST => 'პირველადი გადახდა', self::PLAN_LAST => 'ბოლო გადახდა'];
	const BASE_URL = 'https://crm.monolith.ge';
	/** ლოგი DOCUMENT_ROOT-ის ზემოთ (საჯაროდ არ ჩანს) */
	const LOG_NAME = 'restructuring.log';
	const MAX_ROWS = 400;
	/** სია 21-ის JSON ველი text-ია (64 KB) */
	const MAX_JSON = 60000;
	/** იგივე lock, რასაც კალკულატორის შენახვა (addPlanFromApproval.php) - ერთ დილზე გრაფიკს ერთდროულად ერთი წერს */
	const PLAN_LOCK_PREFIX = 'calc_plan_deal_';

	/** დილის ველები */
	const UF_PROJECT = 'UF_CRM_1779277729207';
	const UF_BLOCK = 'UF_CRM_1779277644355';
	const UF_FLOOR = 'UF_CRM_1779277828822';
	const UF_NUMBER = 'UF_CRM_1779277613798';
	const UF_PROP_TYPE = 'UF_CRM_1779277898205';
	const UF_CONTRACT_DATE = 'UF_CRM_1779278774084';
	const UF_CONTRACT_NO = 'UF_CRM_1791205458297';
	/** კვ.მ. ფასი (ფასი / ფართი) - იცვლება ფასის ცვლილებისას */
	const UF_KVM_PRICE = 'UF_CRM_1779277671391';

	/** სია 22-ის ველები, რომლებიც ერთნაირია დილის ყველა სტრიქონში (ახალ სტრიქონებზე გადაეცემა) */
	const PLAN_COMMON_PROPS = ['PROJECT', 'KORPUSI', 'BINIS_NOMERI', 'ZETIPI', 'KONTRAKT_DATE', 'floor', 'xelshNum', 'CONTACT'];

	// ================================================================ access

	private static function canReadDeal($dealId)
	{
		global $USER;
		if ((int)$dealId <= 0 || !Loader::includeModule('crm'))
		{
			return false;
		}
		if (is_object($USER) && $USER->IsAdmin())
		{
			return true;
		}

		return \CCrmDeal::CheckReadPermission((int)$dealId, \CCrmPerms::GetCurrentUserPermissions());
	}

	// ================================================================ deals

	public static function loadDeal($dealId)
	{
		if ((int)$dealId <= 0 || !Loader::includeModule('crm'))
		{
			return null;
		}
		$deal = \CCrmDeal::GetListEx([], ['ID' => (int)$dealId, 'CHECK_PERMISSIONS' => 'N'], false, false, [
			'ID', 'TITLE', 'STAGE_ID', 'CATEGORY_ID', 'CONTACT_ID', 'COMPANY_ID', 'ASSIGNED_BY_ID', 'OPPORTUNITY', 'CURRENCY_ID',
			self::F_SRC_DEAL, self::UF_PROJECT, self::UF_BLOCK, self::UF_FLOOR, self::UF_NUMBER, self::UF_PROP_TYPE,
			self::UF_CONTRACT_DATE, self::UF_CONTRACT_NO, self::UF_KVM_PRICE,
		])->Fetch();

		return $deal ?: null;
	}

	public static function isSoldDeal($deal)
	{
		return is_array($deal) && (int)$deal['CATEGORY_ID'] === self::SALE_CATEGORY && $deal['STAGE_ID'] === self::WON_STAGE;
	}

	/** crm ტიპის ველის მნიშვნელობა („123", „D_123", [..]), შედეგი - დილის ID */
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

	/**
	 * ნებისმიერი დილიდან: ['saleId', 'asId', 'sale', 'as', 'error'].
	 * After Sales დილიდან მისი გაყიდული დილი (UF_CRM_1796377659), გაყიდული დილიდან მისი After Sales დილი (უკუძებნით).
	 */
	public static function context($dealId)
	{
		$ctx = ['saleId' => 0, 'asId' => 0, 'sale' => null, 'as' => null, 'error' => ''];
		$deal = self::loadDeal($dealId);
		if (!$deal)
		{
			$ctx['error'] = 'დილი ვერ მოიძებნა.';

			return $ctx;
		}
		if ((int)$deal['CATEGORY_ID'] === self::AS_CATEGORY)
		{
			$ctx['as'] = $deal;
			$ctx['asId'] = (int)$deal['ID'];
			$saleId = self::dealIdFromValue($deal[self::F_SRC_DEAL] ?? null);
			$sale = $saleId > 0 ? self::loadDeal($saleId) : null;
			if (!$sale || (int)$sale['CATEGORY_ID'] !== self::SALE_CATEGORY)
			{
				$ctx['error'] = 'After Sales დილზე გაყიდული დილი („Sales deal") არ არის მიბმული.';

				return $ctx;
			}
			$ctx['sale'] = $sale;
			$ctx['saleId'] = (int)$sale['ID'];
		}
		elseif ((int)$deal['CATEGORY_ID'] === self::SALE_CATEGORY)
		{
			$ctx['sale'] = $deal;
			$ctx['saleId'] = (int)$deal['ID'];
			$asId = self::asDealIdFor($deal['ID']);
			if ($asId > 0)
			{
				$ctx['asId'] = $asId;
				$ctx['as'] = self::loadDeal($asId);
			}
		}
		else
		{
			$ctx['error'] = 'რესტრუქტურიზაცია შესაძლებელია მხოლოდ After Sales დილიდან.';
		}

		return $ctx;
	}

	/** გაყიდული დილის After Sales დილი (უკუძებნა UF_CRM_1796377659-ით), 0 თუ არ არის */
	public static function asDealIdFor($saleId)
	{
		$saleId = (int)$saleId;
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

	// ================================================================ calculator (restruct mode)

	/**
	 * კალკულატორის რესტრუქტურიზაციის რეჟიმის მონაცემები.
	 * @param int $dealId URL-ის დილი (After Sales ან გაყიდული)
	 * @return array ['ctx', 'state', 'error', 'typed', 'nextNo', 'saved']
	 *   typed / nextNo - ახალი სტრიქონების PLAN_TYPE (როგორც writeSchedule ჩაწერს): ნომერი გაგრძელდება nextNo-დან
	 *   saved - შენახული კალკულაცია (I ეტაპი) ჩასატვირთად (lastSavedCalc), null თუ არ არის
	 */
	public static function pageData($dealId)
	{
		$ctx = self::context($dealId);
		$out = ['ctx' => $ctx, 'state' => null, 'error' => '', 'typed' => true, 'nextNo' => 1, 'saved' => null];
		if ($ctx['error'] === '' && !self::canReadDeal((int)$dealId))
		{
			$out['error'] = 'ამ დილის ნახვის უფლება არ გაქვთ.';

			return $out;
		}
		if ($ctx['error'] === '' && $ctx['sale'])
		{
			$out['state'] = self::state($ctx['sale']);
			[$out['typed'], $out['nextNo']] = self::numbering($out['state']);
		}
		$out['error'] = self::calcError($ctx, $out['state']);
		if ($out['error'] === '')
		{
			$out['saved'] = self::lastSavedCalc($ctx['saleId'], $out['state']);
		}

		return $out;
	}

	/** დილის ბოლო რესტრუქტურიზაციის ჩანაწერი (სია 21, ნებისმიერი სტატუსით): ['ID', 'DASTURI', 'DATE_CREATE'] ან null */
	private static function lastRecord($saleId, array $statuses = [])
	{
		if ((int)$saleId <= 0 || !Loader::includeModule('iblock'))
		{
			return null;
		}
		$filter = [
			'IBLOCK_ID' => self::CALC_IBLOCK,
			'PROPERTY_DEAL' => (string)(int)$saleId,
			'PROPERTY_SELECTID_GRAPH' => self::GRAPH_LABEL,
			'CHECK_PERMISSIONS' => 'N',
		];
		if ($statuses)
		{
			$filter['PROPERTY_DASTURI'] = $statuses;
		}
		$row = \CIBlockElement::GetList(['ID' => 'DESC'], $filter, false, ['nTopCount' => 1], ['ID', 'DATE_CREATE', 'PROPERTY_DASTURI'])->Fetch();

		return $row ? ['ID' => (int)$row['ID'], 'DASTURI' => trim((string)$row['PROPERTY_DASTURI_VALUE']), 'DATE_CREATE' => (string)$row['DATE_CREATE']] : null;
	}

	/**
	 * I ეტაპის კალკულაცია, თუ დილზე ბოლო რესტრუქტურიზაციის ჩანაწერი სწორედ ისაა (მის შემდეგ არაფერი გაგზავნილა).
	 * stale - შენახვის შემდეგ დილის გრაფიკი ან გადახდები შეიცვალა (თავიდან უნდა გამოითვალოს).
	 * @return array|null ['id', 'date', 'author', 'price', 'form', 'rows' => [{date, amount, type}], 'stale', 'past']
	 */
	public static function lastSavedCalc($saleId, array $state)
	{
		$last = self::lastRecord($saleId);
		if (!$last || $last['DASTURI'] !== self::ST_CALC)
		{
			return null;
		}
		$el = self::calcElement($last['ID']);
		$json = $el['json'] ?? [];
		$new = $json['restruct']['new']['rows'] ?? null;
		if (!is_array($new) || !$new)
		{
			return null;
		}
		$old = $json['restruct']['old'] ?? [];
		$stale = (string)($old['hash'] ?? '') !== $state['hash'] || abs(round((float)($old['paid'] ?? 0), 2) - $state['paid']) > 0.009;
		$today = (int)date('Ymd');
		$rows = [];
		$past = false;
		foreach ($new as $r)
		{
			$rows[] = ['date' => (string)$r['d'], 'amount' => round((float)$r['a'], 2), 'type' => (string)$r['t']];
			$past = $past || (int)$r['k'] < $today;
		}
		$form = [];
		foreach (self::FORM_FIELDS as $f)
		{
			if (isset($json['restruct']['form'][$f]))
			{
				$form[$f] = (string)$json['restruct']['form'][$f];
			}
		}

		return [
			'id' => (int)$last['ID'],
			'date' => $last['DATE_CREATE'],
			'author' => self::userName((int)($json['author'] ?? 0)),
			'price' => round((float)($json['PRICE'] ?? 0), 2),
			'period' => (string)($json['period'] ?? '1'),
			'comment' => (string)($json['commentInput'] ?? ''),
			'form' => $form,
			'rows' => $rows,
			'stale' => $stale,
			'past' => $past,
		];
	}

	/** რესტრუქტურიზაცია შეიძლება? აბრუნებს შეცდომის ტექსტს ან ''-ს */
	public static function calcError($ctx, $state = null)
	{
		if ($ctx['error'] !== '')
		{
			return $ctx['error'];
		}
		if (!self::isSoldDeal($ctx['sale']))
		{
			return 'გაყიდული დილი #' . (int)$ctx['saleId'] . ' არ არის „გაყიდულია" სტადიაზე - რესტრუქტურიზაცია შეუძლებელია.';
		}
		if ((int)\COption::GetOptionString('crm', self::BP_OPTION, '0') <= 0)
		{
			return 'რესტრუქტურიზაციის დასტურის ბიზნეს პროცესი არ არის მითითებული.';
		}
		$pending = self::pendingId($ctx['saleId']);
		if ($pending)
		{
			return 'ამ დილზე რესტრუქტურიზაცია უკვე გაგზავნილია დასადასტურებლად (გრაფიკი #' . $pending . ') - ჯერ ის უნდა დადასტურდეს ან უარყოფილ იქნას.';
		}
		$state = $state ?: self::state($ctx['sale']);
		if ($state['paid'] < -0.009)
		{
			return 'დილის გადახდებში უკუგატარება აღემატება გადახდებს - შეამოწმეთ გადახდები (სია 23).';
		}
		if ($state['total'] <= 0.009)
		{
			return 'დილზე არც განვადების გრაფიკია (სია 22) და არც ფასი.';
		}
		if ($state['remaining'] <= 0.009)
		{
			return 'დილზე დარჩენილი ვალი არ არის - თანხა სრულად გადახდილია.';
		}

		return '';
	}

	/** დასადასტურებელი რესტრუქტურიზაცია (სია 21) ამ გაყიდულ დილზე, 0 თუ არ არის */
	public static function pendingId($saleId)
	{
		if ((int)$saleId <= 0 || !Loader::includeModule('iblock'))
		{
			return 0;
		}
		$row = \CIBlockElement::GetList(['ID' => 'DESC'], [
			'IBLOCK_ID' => self::CALC_IBLOCK,
			'PROPERTY_DEAL' => (string)(int)$saleId,
			'PROPERTY_SELECTID_GRAPH' => self::GRAPH_LABEL,
			'PROPERTY_DASTURI' => self::ST_PENDING,
			'CHECK_PERMISSIONS' => 'N',
		], false, ['nTopCount' => 1], ['ID'])->Fetch();

		return $row ? (int)$row['ID'] : 0;
	}

	/**
	 * ახალი სტრიქონების ნუმერაცია, როგორც writeSchedule წერს: ძველ (იმპორტირებულ) გრაფიკს ტიპი თუ საერთოდ
	 * არ აქვს - ტიპის გარეშე, სხვა შემთხვევაში ნომერი გრძელდება დარჩენილი (გადახდილი) სტრიქონების ნომრიდან.
	 * @return array [typed (bool), nextNo (int)]
	 */
	private static function numbering(array $state)
	{
		$typed = !$state['rows'];
		$no = 0;
		foreach ($state['rows'] as $r)
		{
			$typed = $typed || $r['type'] !== '';
			if ($r['covered'] > 0.005 && ctype_digit($r['type']))
			{
				$no = max($no, (int)$r['type']);
			}
		}
		if (!$state['hasSchedule'])
		{
			$no += count($state['paidRows']);
		}

		return [$typed, $no + 1];
	}

	/** გადახდილი სტრიქონის წარწერა (სია 22-ის PLAN_TYPE, რაც დარჩება) */
	public static function paidRowLabel(array $state, array $row, $index)
	{
		if ($state['hasSchedule'])
		{
			return (string)$row['n'];
		}

		return (string)($index + 1);
	}

	/**
	 * კალკულატორიდან მოსული რესტრუქტურიზაციის შემოწმება და სია 21-ის ჩანაწერის მომზადება (ორივე ეტაპისთვის).
	 * @param array $in dealId (URL-ის დილი), hash, paid, price (ახალი ჯამი: გადახდილი + ახალი გადახდები),
	 *                  rows [{date, amount, type: first|inst|last}], kvmPrice, period, comment,
	 *                  advancePayment, lastPayment, DistributedPayment (კალკულატორის ტექსტები), form (ველები ჩასატვირთად)
	 * @return array ['error' => string] ან ['ctx', 'state', 'newRows', 'change', 'target', 'dealPriceBefore', 'comment', 'props']
	 */
	private static function prepare(array $in, $userId)
	{
		$userId = (int)$userId;
		$data = self::pageData((int)($in['dealId'] ?? 0));
		if ($data['error'] !== '')
		{
			return ['error' => $data['error']];
		}
		$ctx = $data['ctx'];
		$state = $data['state'];
		$sale = $ctx['sale'];
		$saleId = (int)$ctx['saleId'];
		if ((string)($in['hash'] ?? '') !== $state['hash'] || abs(round(self::num($in['paid'] ?? 0), 2) - $state['paid']) > 0.009)
		{
			return ['error' => 'კალკულატორის გახსნის შემდეგ დილის გრაფიკი ან გადახდები შეიცვალა - განაახლეთ გვერდი და გრაფიკი თავიდან გამოთვალეთ.'];
		}

		$price = round(self::num($in['price'] ?? 0), 2);
		$change = round($price - $state['total'], 2);
		$target = round($price - $state['paid'], 2);
		if ($target <= 0.009)
		{
			return ['error' => 'ახალი ჯამური ღირებულება გადახდილ თანხაზე (' . self::money($state['paid']) . ') მეტი უნდა იყოს.'];
		}
		$dealPriceBefore = round((float)$sale['OPPORTUNITY'], 2);
		if (abs($change) >= 0.005 && $dealPriceBefore + $change <= 0.009)
		{
			return ['error' => 'დილის ახალი ფასი 0-ზე ნაკლები გამოდის.'];
		}
		$error = '';
		$newRows = self::normalizeNewRows($in['rows'] ?? [], $target, $error, count($state['paidRows']));
		if ($newRows === null)
		{
			return ['error' => $error];
		}
		$comment = self::cleanText($in['comment'] ?? '', 2000);
		$form = [];
		foreach (self::FORM_FIELDS as $f)
		{
			if (isset($in['form'][$f]) && is_scalar($in['form'][$f]))
			{
				$form[$f] = self::cleanText($in['form'][$f], 30);
			}
		}

		// გრაფიკი, როგორც დადასტურების შემდეგ სია 22-ში იქნება (კალკულატორის გრაფიკის გვერდისთვის)
		$display = [];
		foreach ($state['paidRows'] as $i => $pr)
		{
			$display[] = ['payment' => self::paidRowLabel($state, $pr, $i), 'date' => $pr['d'], 'amount' => round((float)$pr['a'], 2), 'paid' => 'Y'];
		}
		$no = $data['nextNo'];
		foreach ($newRows as $nr)
		{
			$label = !$data['typed'] ? '' : ($nr['t'] === 'last' ? self::PLAN_LAST : (string)($no++));
			$display[] = ['payment' => $label, 'date' => $nr['d'], 'amount' => $nr['a']];
		}

		$old = json_decode(self::encodeOldGraph($state), true);
		$new = [
			'mode' => $state['hasSchedule'] ? 'schedule' : 'payments',
			'change' => $change,
			'target' => $target,
			'paid' => $state['paidRows'],
			'rows' => $newRows,
		];
		$json = [
			'dealId' => $saleId,
			'data' => $display,
			'selected_type' => 'customType',
			'payment_mode' => 'customType',
			'graph' => self::GRAPH_LABEL,
			'planType' => self::PLAN_TYPE_LABEL,
			'PRICE' => $price,
			'kvmPrice' => round(self::num($in['kvmPrice'] ?? 0), 2),
			'commentInput' => $comment,
			'period' => (string)(int)($in['period'] ?? 1),
			'author' => $userId,
			'oldPrice' => $state['total'],
			'advancePayment' => self::cleanText($in['advancePayment'] ?? '', 100),
			'lastPayment' => self::cleanText($in['lastPayment'] ?? '', 100),
			'DistributedPayment' => self::cleanText($in['DistributedPayment'] ?? '', 100),
			'lastAmount' => self::numStr($price) . ' $',
			'restruct' => [
				'asDealId' => (int)$ctx['asId'],
				'openedFrom' => (int)$in['dealId'],
				'dealPriceBefore' => $dealPriceBefore,
				'totalBefore' => $state['total'],
				'paid' => $state['paid'],
				'remainingBefore' => $state['remaining'],
				'old' => $old,
				'new' => $new,
				'form' => $form,
			],
		];
		$jsonText = json_encode($json, JSON_UNESCAPED_UNICODE);
		if (strlen($jsonText) > self::MAX_JSON)
		{
			return ['error' => 'გრაფიკი ძალიან დიდია შესანახად (' . count($state['rows']) . ' ძველი სტრიქონი).'];
		}

		require_once $_SERVER['DOCUMENT_ROOT'] . '/rest/local/api/calculator/helpers.php';
		$product = [];
		$prodRows = \CCrmDeal::LoadProductRows($saleId);
		if (!empty($prodRows[0]['PRODUCT_ID']))
		{
			$product = calcGetProductDataByID($prodRows[0]['PRODUCT_ID'])[0] ?? [];
		}
		$props = [
			'JSON' => $jsonText,
			'document' => calcBuildScheduleHtml($display, $price),
			'SELECTID_GRAPH' => self::GRAPH_LABEL,
			self::F21_RESTRUCT => self::YES,
			self::F21_AS_DEAL => (int)$ctx['asId'] > 0 ? (int)$ctx['asId'] : false,
			'planType' => self::PLAN_TYPE_LABEL,
			'AUTHOR' => $userId,
			'DASTURI' => self::ST_PENDING,
			'DEAL' => $saleId,
			'project' => $product['PROJECT'] ?? (string)($sale[self::UF_PROJECT] ?? ''),
			'prodType' => $product['PRODUCT_TYPE'] ?? '',
			'FLOOR' => $product['FLOOR'] ?? (string)($sale[self::UF_FLOOR] ?? ''),
			'number' => $product['Number'] ?? (string)($sale[self::UF_NUMBER] ?? ''),
			'advancePayment' => $json['advancePayment'],
			'lastPayment' => $json['lastPayment'],
			'DistributedPayment' => $json['DistributedPayment'],
			'PERIOD' => max(1, (int)$json['period']),
			'DISCOUNT_AMOUNT' => abs($change) >= 0.005 ? ($change > 0 ? '+' : '') . self::numStr($change) . ' $' : '0 $',
			'LAST_AMOUNT' => $json['lastAmount'],
			'APPROVED_BY' => '',
		];

		return [
			'error' => '',
			'ctx' => $ctx,
			'state' => $state,
			'newRows' => $newRows,
			'price' => $price,
			'change' => $change,
			'target' => $target,
			'dealPriceBefore' => $dealPriceBefore,
			'comment' => $comment,
			'props' => $props,
		];
	}

	/** II ეტაპი: გაგზავნილი გრაფიკი = შენახული კალკულაცია (ფასი და ახალი გადახდები; კომენტარი შეიძლება განსხვავდებოდეს) */
	private static function sameAsSaved(array $saved, $price, array $newRows)
	{
		if (abs($saved['price'] - $price) > 0.009 || count($saved['rows']) !== count($newRows))
		{
			return false;
		}
		foreach (array_values($newRows) as $i => $r)
		{
			$s = $saved['rows'][$i];
			if ($s['date'] !== (string)$r['d'] || abs($s['amount'] - round((float)$r['a'], 2)) > 0.009 || $s['type'] !== (string)$r['t'])
			{
				return false;
			}
		}

		return true;
	}

	/** სია 21-ში ჩანაწერის დამატება (+ გრაფიკის გვერდის ბმული); აბრუნებს ID-ს ან 0-ს ($error) */
	private static function addRecord($saleId, array $props, $userId, &$error)
	{
		$el = new \CIBlockElement();
		$id = (int)$el->Add([
			'IBLOCK_ID' => self::CALC_IBLOCK,
			'NAME' => 'რესტრუქტურიზაცია ' . (int)$saleId . ' - ' . date('d/m/Y H:i'),
			'ACTIVE' => 'Y',
			'CREATED_BY' => (int)$userId,
			'MODIFIED_BY' => (int)$userId,
			'PROPERTY_VALUES' => $props,
		], false, false);
		if (!$id)
		{
			$error = (string)$el->LAST_ERROR;

			return 0;
		}
		// იგივე ბმული, რასაც კალკულატორის BP 22 წერს
		\CIBlockElement::SetPropertyValuesEx($id, self::CALC_IBLOCK, [
			'document' => '<a href="/custom/calculator/calculatorGraphPage.php?docID=' . $id . '" target="_blank">გრაფიკი</a>',
		]);

		return $id;
	}

	/**
	 * I ეტაპი - „კალკულაციის შენახვა": ჩანაწერი სია 21-ში (DASTURI „შენახული კალკულაცია"), დასტურის გარეშე.
	 * მისით გენერირდება ხელშეკრულების ცვლილების დოკუმენტი; კალკულატორი მას ხელახლა გახსნისას ჩატვირთავს.
	 * @return array ['status' => 200|400, 'TEXT' => string, 'elementId' => int]
	 */
	public static function saveCalculation(array $in, $userId)
	{
		$userId = (int)$userId;
		$p = self::prepare($in, $userId);
		if ($p['error'] !== '')
		{
			return ['status' => 400, 'TEXT' => $p['error']];
		}
		$ctx = $p['ctx'];
		$state = $p['state'];
		$saleId = (int)$ctx['saleId'];
		$props = $p['props'];
		$props['DASTURI'] = self::ST_CALC;
		$error = '';
		$id = self::addRecord($saleId, $props, $userId, $error);
		if (!$id)
		{
			return ['status' => 400, 'TEXT' => 'კალკულაცია ვერ შეინახა: ' . $error];
		}

		self::comment([$saleId, $ctx['asId']], 'რესტრუქტურიზაციის კალკულაცია #' . $id . ' შეინახა (I ეტაპი, დასტურის გარეშე).'
			. "\nშეინახა: " . self::userName($userId)
			. "\nგადახდილი: " . self::money($state['paid']) . ', დარჩენილი ვალი: ' . self::money($state['remaining'])
			. self::priceText($p['change'], $p['dealPriceBefore'], "\n")
			. "\nახალი გრაფიკი: " . self::newRowsText($p['newRows'])
			. "\nშემდეგი ნაბიჯი: ხელშეკრულების ცვლილების დოკუმენტი, ხელმოწერილი დოკუმენტების ატვირთვა და დასადასტურებლად გაგზავნა (ღილაკი „რესტრუქტურიზაცია\")."
			. "\n" . self::graphLinkBb($id), $userId);
		self::log("restructuring calc $id saved for deal $saleId (as {$ctx['asId']}) by $userId, change {$p['change']}");

		return [
			'status' => 200,
			'TEXT' => 'კალკულაცია შეინახა (#' . $id . ')',
			'elementId' => $id,
		];
	}

	/**
	 * II ეტაპის დოკუმენტები ($_FILES[DOC_FIELD], მრავლობითი): ერთი ფაილი მაინც; ფორმატი, ზომა და რაოდენობა შემოწმდება.
	 * @return array|null [DOC_FIELD => ['n0' => ['VALUE' => ფაილის მასივი], ...]] (CIBlockElement-ისთვის), null შეცდომაზე ($error)
	 */
	private static function collectDocs(array $files, &$error)
	{
		$f = $files[self::DOC_FIELD] ?? null;
		$list = [];
		if (is_array($f) && isset($f['name']))
		{
			// name[] - მასივები; ერთი ფაილი - სკალარები
			foreach ((array)$f['name'] as $i => $n)
			{
				$list[] = [
					'name' => (string)$n,
					'type' => (string)(((array)($f['type'] ?? []))[$i] ?? ''),
					'tmp_name' => (string)(((array)($f['tmp_name'] ?? []))[$i] ?? ''),
					'error' => (int)(((array)($f['error'] ?? []))[$i] ?? UPLOAD_ERR_NO_FILE),
					'size' => (int)(((array)($f['size'] ?? []))[$i] ?? 0),
				];
			}
		}
		$list = array_values(array_filter($list, function ($x) {
			return $x['error'] !== UPLOAD_ERR_NO_FILE;
		}));
		if (!$list)
		{
			$error = 'ატვირთეთ ხელმოწერილი დოკუმენტები (ველი „' . self::DOC_FIELD_NAME . '").';

			return null;
		}
		if (count($list) > self::DOC_MAX_FILES)
		{
			$error = 'ერთად მაქსიმუმ ' . self::DOC_MAX_FILES . ' დოკუმენტი შეიძლება.';

			return null;
		}
		$values = [];
		foreach ($list as $i => $x)
		{
			$name = trim(str_replace(['/', '\\', "\0"], '_', $x['name']));
			if ($x['error'] !== UPLOAD_ERR_OK || $x['tmp_name'] === '' || !is_uploaded_file($x['tmp_name']))
			{
				$error = '„' . $name . '" ვერ აიტვირთა - სცადეთ თავიდან.';

				return null;
			}
			$ext = mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));
			if (!in_array($ext, self::DOC_EXT, true))
			{
				$error = '„' . $name . '": დასაშვებია მხოლოდ ' . implode(', ', self::DOC_EXT) . ' ფაილი.';

				return null;
			}
			if ($x['size'] <= 0 || $x['size'] > self::DOC_MAX_SIZE)
			{
				$error = '„' . $name . '": ფაილი ცარიელია ან 20 MB-ზე დიდია.';

				return null;
			}
			$values['n' . $i] = ['VALUE' => [
				'name' => $name,
				'size' => $x['size'],
				'tmp_name' => $x['tmp_name'],
				'type' => $x['type'],
				'MODULE_ID' => 'iblock',
			]];
		}

		return [self::DOC_FIELD => $values];
	}

	/**
	 * სია 21-ის ჩანაწერის დოკუმენტები (II ეტაპი).
	 * @return array [['file' => ფაილის სახელი, 'url' => სრული ბმული], ...]
	 */
	public static function docLinks($elementId)
	{
		$out = [];
		if ((int)$elementId <= 0 || !Loader::includeModule('iblock'))
		{
			return $out;
		}
		$ob = \CIBlockElement::GetList([], ['IBLOCK_ID' => self::CALC_IBLOCK, 'ID' => (int)$elementId, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'IBLOCK_ID'])->GetNextElement();
		if (!$ob)
		{
			return $out;
		}
		$props = $ob->GetProperties();
		foreach ((array)self::rawValue($props[self::DOC_FIELD] ?? []) as $fileId)
		{
			$file = (int)$fileId > 0 ? \CFile::GetFileArray((int)$fileId) : null;
			if ($file)
			{
				// ქართული სახელი და ჰარი ბმულში - კოდირებით, რომ კომენტარში / BP-ში ბმული არ გაწყდეს
				$path = implode('/', array_map('rawurlencode', explode('/', (string)$file['SRC'])));
				$out[] = [
					'file' => (string)$file['ORIGINAL_NAME'],
					'url' => self::BASE_URL . $path,
				];
			}
		}

		return $out;
	}

	/**
	 * დადასტურების შემდეგ II ეტაპის (ხელმოწერილი) დოკუმენტები „ხელშეკრულებების" ტაბში (სია 18): თითო ფაილზე ერთი
	 * ჩანაწერი („#ბინის ნომერი - რესტრუქტურიზაცია #ID"), ფაილის ასლით - რესტრუქტურიზაციის ჩანაწერისგან დამოუკიდებლად.
	 * ჩანაწერი მიბმულია გაყიდულ დილზე (DEAL_ID) და After Sales დილზე (AS_DEAL_ID) - ჩანს ორივე დილის ტაბში.
	 * შეცდომა დადასტურებას არ აჩერებს (მხოლოდ ლოგში). აბრუნებს დამატებული ფაილების რაოდენობას.
	 */
	private static function copyDocsToContracts($elementId, $saleId, $asId, $userId)
	{
		$added = 0;
		try
		{
			if ($elementId <= 0 || $saleId <= 0 || !Loader::includeModule('iblock'))
			{
				return 0;
			}
			$ob = \CIBlockElement::GetList([], ['IBLOCK_ID' => self::CALC_IBLOCK, 'ID' => $elementId, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'IBLOCK_ID'])->GetNextElement();
			if (!$ob)
			{
				return 0;
			}
			$props = $ob->GetProperties();
			$sale = self::loadDeal($saleId);
			$number = trim((string)($sale[self::UF_NUMBER] ?? ''));
			$name = ($number !== '' ? '#' . $number . ' - ' : '') . 'რესტრუქტურიზაცია #' . $elementId;
			foreach ((array)self::rawValue($props[self::DOC_FIELD] ?? []) as $fileId)
			{
				$file = (int)$fileId > 0 ? \CFile::MakeFileArray((int)$fileId) : null;
				if (!is_array($file) || empty($file['tmp_name']))
				{
					self::log("restructuring $elementId: file $fileId not found for contracts list");
					continue;
				}
				$file['MODULE_ID'] = 'iblock';
				$values = [self::F18_DEAL => $saleId, self::F18_FILE => $file];
				if ($asId > 0)
				{
					$values[self::F18_AS_DEAL] = $asId;
				}
				$el = new \CIBlockElement();
				$id = (int)$el->Add([
					'IBLOCK_ID' => self::CONTRACTS_IBLOCK,
					'NAME' => $name,
					'ACTIVE' => 'Y',
					'CREATED_BY' => (int)$userId ?: 1,
					'MODIFIED_BY' => (int)$userId ?: 1,
					'PROPERTY_VALUES' => $values,
				], false, false);
				if ($id > 0)
				{
					$added++;
				}
				else
				{
					self::log("restructuring $elementId: contracts list add failed: " . $el->LAST_ERROR);
				}
			}
			self::log("restructuring $elementId: $added document(s) added to contracts list (deal $saleId, as $asId)");
		}
		catch (\Throwable $e)
		{
			self::log("restructuring $elementId: contracts list copy failed: " . $e->getMessage());
		}

		return $added;
	}

	/** დოკუმენტების ტექსტი BP-სა და კომენტარისთვის: „- ხელშეკრულება.pdf: https://..." */
	private static function docLinksText(array $links)
	{
		$lines = [];
		foreach ($links as $l)
		{
			$lines[] = '- ' . $l['file'] . ': ' . $l['url'];
		}

		return $lines ? "დოკუმენტები:\n" . implode("\n", $lines) : 'დოკუმენტები: -';
	}

	/** ტაიმლაინის კომენტარისთვის (BBCode): ფაილის სახელი თვითონ არის ბმული, გრძელი მისამართის გარეშე */
	private static function docLinksBb(array $links)
	{
		$lines = [];
		foreach ($links as $l)
		{
			$lines[] = '- [URL=' . $l['url'] . ']' . self::bbText($l['file']) . '[/URL]';
		}

		return $lines ? "დოკუმენტები:\n" . implode("\n", $lines) : 'დოკუმენტები: -';
	}

	/** ტაიმლაინის კომენტარისთვის (BBCode): „გრაფიკი #ID" - ბმული გრაფიკის გვერდზე */
	private static function graphLinkBb($elementId)
	{
		return '[URL=' . self::graphUrl($elementId) . ']გრაფიკი #' . (int)$elementId . '[/URL]';
	}

	/** ფაილის სახელში [ ] BBCode-ს არ უნდა დაარღვიოს */
	private static function bbText($text)
	{
		return str_replace(['[', ']'], ['(', ')'], (string)$text);
	}

	/**
	 * II ეტაპი - „დასადასტურებლად გაგზავნა": ხელმოწერილი დოკუმენტები + ჩანაწერი სია 21-ში + დასტურის BP.
	 * @param array $in იხ. prepare
	 * @param array $files $_FILES (ველი DOC_FIELD, მრავლობითი)
	 * @return array ['status' => 200|400, 'TEXT' => string, 'elementId' => int]
	 */
	public static function saveFromCalculator(array $in, $userId, array $files = [])
	{
		$userId = (int)$userId;
		$p = self::prepare($in, $userId);
		if ($p['error'] !== '')
		{
			return ['status' => 400, 'TEXT' => $p['error']];
		}
		// ხელმოწერილი დოკუმენტი შენახული კალკულაციით დაგენერირდა - იგზავნება მხოლოდ ის, უცვლელად
		$saved = self::lastSavedCalc((int)$p['ctx']['saleId'], $p['state']);
		if (!$saved || $saved['stale'] || (int)($in['savedId'] ?? 0) <= 0)
		{
			return ['status' => 400, 'TEXT' => 'ჯერ შეინახეთ კალკულაცია („კალკულაციის შენახვა") და მისით ჩამოტვირთეთ ხელშეკრულების ცვლილების დოკუმენტი.'];
		}
		if ((int)($in['savedId'] ?? 0) !== $saved['id'])
		{
			return ['status' => 400, 'TEXT' => 'ამ დილზე სხვა კალკულაცია შეინახა (#' . $saved['id'] . ') - განაახლეთ გვერდი.'];
		}
		if (!self::sameAsSaved($saved, $p['price'], $p['newRows']))
		{
			return ['status' => 400, 'TEXT' => 'გრაფიკი შენახულ კალკულაციას (#' . $saved['id'] . ') არ ემთხვევა - შეინახეთ თავიდან და დოკუმენტიც თავიდან ჩამოტვირთეთ.'];
		}
		$error = '';
		$docs = self::collectDocs($files, $error);
		if ($docs === null)
		{
			return ['status' => 400, 'TEXT' => $error];
		}
		$ctx = $p['ctx'];
		$state = $p['state'];
		$saleId = (int)$ctx['saleId'];
		$newRows = $p['newRows'];
		$change = $p['change'];
		$comment = $p['comment'];
		$props = $p['props'] + $docs;
		$props['DASTURI'] = self::ST_PENDING;

		// ორი ერთდროული „გაგზავნა" ერთ დილზე: მეორე პირველს ელოდება და მერე ხედავს, რომ უკვე გაგზავნილია
		$connection = Application::getConnection();
		$lockName = 'restruct_save_' . $saleId;
		if (!$connection->lock($lockName, 30))
		{
			return ['status' => 400, 'TEXT' => 'ამ დილზე გრაფიკი ახლა იგზავნება - სცადეთ თავიდან.'];
		}
		try
		{
			$pending = self::pendingId($saleId);
			if ($pending)
			{
				return ['status' => 400, 'TEXT' => 'ამ დილზე რესტრუქტურიზაცია უკვე გაგზავნილია დასადასტურებლად (გრაფიკი #' . $pending . ').'];
			}
			$id = self::addRecord($saleId, $props, $userId, $error);
			if (!$id)
			{
				return ['status' => 400, 'TEXT' => 'გრაფიკი ვერ შეინახა: ' . $error];
			}
			$links = self::docLinks($id);

			$wfError = '';
			$wfId = self::startWorkflow($id, $ctx, $state, $userId, $newRows, $change, $p['dealPriceBefore'], $p['target'], $comment, $links, $wfError);
			if (!$wfId)
			{
				\CIBlockElement::Delete($id);
				self::log("restructuring for deal $saleId not sent, BP failed: $wfError");

				return ['status' => 400, 'TEXT' => 'დასადასტურებელი ბიზნეს პროცესი ვერ გაეშვა' . ($wfError !== '' ? ': ' . $wfError : '.')];
			}
		}
		finally
		{
			$connection->unlock($lockName);
		}

		self::comment([$saleId, $ctx['asId']], 'რესტრუქტურიზაციის გრაფიკი #' . $id . ' გაიგზავნა დასადასტურებლად (II ეტაპი, ხელმოწერილი დოკუმენტებით).'
			. "\nგაგზავნა: " . self::userName($userId)
			. "\nგადახდილი: " . self::money($state['paid']) . ', დარჩენილი ვალი: ' . self::money($state['remaining'])
			. self::priceText($change, $p['dealPriceBefore'], "\n")
			. "\nახალი გრაფიკი: " . self::newRowsText($newRows)
			. ($comment !== '' ? "\nკომენტარი: " . $comment : '')
			. "\n" . self::docLinksBb($links)
			. "\n" . self::graphLinkBb($id), $userId);
		self::log("restructuring $id sent for deal $saleId (as {$ctx['asId']}) by $userId, wf $wfId, change $change, docs " . count($links));

		return ['status' => 200, 'TEXT' => 'რესტრუქტურიზაცია გაიგზავნა დასადასტურებლად', 'elementId' => $id];
	}

	private static function startWorkflow($elementId, $ctx, $state, $userId, $newRows, $change, $dealPriceBefore, $target, $comment, array $links, &$error)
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
		$info = [
			'გაყიდული დილი #' . $ctx['saleId'] . ' - ' . self::clientName($ctx['sale']) . ', ' . self::propertyText($ctx['sale']),
			'გაგზავნა: ' . self::userName($userId),
			'გადახდილი: ' . self::money($state['paid']) . ', დარჩენილი ვალი: ' . self::money($state['remaining'])
				. ($state['hasSchedule'] ? ', ვადაგადაცილებული: ' . self::money($state['overdue']) : ''),
		];
		if (!$state['hasSchedule'])
		{
			$info[] = 'დილს განვადების გრაფიკი არ ჰქონდა - გადახდილი ნაწილი ჩაიწერება გადახდებით (თარიღით).';
		}
		$priceLine = self::priceText($change, $dealPriceBefore, '');
		if ($priceLine !== '')
		{
			$info[] = $priceLine;
		}
		$info[] = 'გადასანაწილებელი: ' . self::money($target);
		$info[] = 'ახალი გრაფიკი: ' . self::newRowsText($newRows);
		if ($comment !== '')
		{
			$info[] = 'კომენტარი: ' . $comment;
		}
		$info[] = self::docLinksText($links);
		$errors = [];
		$wfId = \CBPDocument::StartWorkflow(
			$templateId,
			['lists', 'Bitrix\Lists\BizprocDocumentLists', $elementId],
			[
				'TargetUser' => 'user_' . (int)$userId,
				'dealId' => (string)$ctx['saleId'],
				'dealLink' => self::BASE_URL . '/crm/deal/details/' . (int)($ctx['asId'] ?: $ctx['saleId']) . '/',
				'graphLink' => self::graphUrl($elementId),
				'requestInfo' => implode("\n", $info),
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
			$error = implode('; ', $msgs);

			return '';
		}

		return (string)$wfId;
	}

	// ================================================================ BP decision

	/**
	 * BP-ის „PHP კოდი" ბლოკიდან: Restructuring::bpDecision($this, true) / ($this, false).
	 * დამდასტურებელი და კომენტარი მოდის BP ცვლადებიდან decisionUser / decisionComment (დასტურის ბლოკის
	 * LastApprover / LastApproverComment). შედეგის ტექსტი იწერება ცვლადში decisionResult (შეტყობინებისთვის).
	 */
	public static function bpDecision($activity, $approved)
	{
		$root = $activity->GetRootActivity();
		$docId = $root->GetDocumentId();
		$elementId = (int)(is_array($docId) ? end($docId) : $docId);
		$userId = self::bpUserId($root->GetVariable('decisionUser'));
		$comment = trim((string)$root->GetVariable('decisionComment'));
		$result = $approved ? self::approve($elementId, $userId, $comment) : self::reject($elementId, $userId, $comment);
		$root->SetVariable('decisionResult', $result);

		return $result;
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

	/** სია 21-ის ჩანაწერი: ['ID', 'DASTURI', 'json'] */
	public static function calcElement($elementId)
	{
		if ((int)$elementId <= 0 || !Loader::includeModule('iblock'))
		{
			return null;
		}
		$ob = \CIBlockElement::GetList([], ['IBLOCK_ID' => self::CALC_IBLOCK, 'ID' => (int)$elementId, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'IBLOCK_ID'])->GetNextElement();
		if (!$ob)
		{
			return null;
		}
		$p = $ob->GetProperties();
		$json = json_decode((string)self::rawValue($p['JSON'] ?? []), true);

		return [
			'ID' => (int)$elementId,
			'DASTURI' => trim((string)self::rawValue($p['DASTURI'] ?? [])),
			'json' => is_array($json) ? $json : [],
		];
	}

	private static function decisionProps($status, $userId)
	{
		return [
			'DASTURI' => $status,
			'APPROVED_BY' => $userId ? self::userName($userId) . ' [' . (int)$userId . ']' : '',
			'dadasturebisDro' => \ConvertTimeStamp(time(), 'FULL'),
		];
	}

	public static function approve($elementId, $userId, $comment = '')
	{
		$el = self::calcElement($elementId);
		if (!$el || empty($el['json']['restruct']))
		{
			return 'რესტრუქტურიზაციის გრაფიკი #' . (int)$elementId . ' ვერ მოიძებნა.';
		}
		if ($el['DASTURI'] !== self::ST_PENDING)
		{
			return 'რესტრუქტურიზაციის გრაფიკი #' . (int)$elementId . ' უკვე განხილულია (' . $el['DASTURI'] . ').';
		}
		$dealIds = [(int)$el['json']['dealId'], (int)($el['json']['restruct']['asDealId'] ?? 0)];
		$by = self::userName($userId);
		try
		{
			$summary = self::applySchedule($el['json'], (int)$elementId);
			\CIBlockElement::SetPropertyValuesEx($elementId, self::CALC_IBLOCK, self::decisionProps(self::ST_APPROVED, $userId));
			$result = 'რესტრუქტურიზაცია #' . $elementId . ' დადასტურდა, განვადების გრაფიკი შეიცვალა (' . $summary . ').';
			$copied = self::copyDocsToContracts((int)$elementId, (int)$el['json']['dealId'], (int)($el['json']['restruct']['asDealId'] ?? 0), $userId);
			self::comment($dealIds, 'რესტრუქტურიზაციის გრაფიკი #' . $elementId . ' დადასტურდა.'
				. "\nდაადასტურა: " . $by
				. ($comment !== '' ? "\nკომენტარი: " . $comment : '')
				. "\nგრაფიკი შეიცვალა: " . $summary
				. ($copied > 0 ? "\nხელმოწერილი დოკუმენტი დაემატა „ხელშეკრულებებში“ (" . $copied . ' ფაილი).' : '')
				. "\n" . self::graphLinkBb($elementId), $userId ?: 1);
			self::log("restructuring $elementId approved by $userId: $summary");
		}
		catch (\Throwable $e)
		{
			\CIBlockElement::SetPropertyValuesEx($elementId, self::CALC_IBLOCK, self::decisionProps(self::ST_FAILED, $userId));
			$result = 'რესტრუქტურიზაცია #' . $elementId . ' დადასტურდა, მაგრამ გრაფიკი ვერ შეიცვალა: ' . $e->getMessage();
			self::comment($dealIds, 'რესტრუქტურიზაციის გრაფიკი #' . $elementId . ' დადასტურდა (' . $by . '), მაგრამ გრაფიკი ვერ შეიცვალა: '
				. $e->getMessage() . "\n" . self::graphLinkBb($elementId), $userId ?: 1);
			self::log("restructuring $elementId approve FAILED: " . $e->getMessage());
		}

		return $result . "\n" . self::graphUrl($elementId);
	}

	public static function reject($elementId, $userId, $comment = '')
	{
		$el = self::calcElement($elementId);
		if (!$el || empty($el['json']['restruct']))
		{
			return 'რესტრუქტურიზაციის გრაფიკი #' . (int)$elementId . ' ვერ მოიძებნა.';
		}
		if ($el['DASTURI'] !== self::ST_PENDING)
		{
			return 'რესტრუქტურიზაციის გრაფიკი #' . (int)$elementId . ' უკვე განხილულია (' . $el['DASTURI'] . ').';
		}
		\CIBlockElement::SetPropertyValuesEx($elementId, self::CALC_IBLOCK, self::decisionProps(self::ST_REJECTED, $userId));
		self::comment([(int)$el['json']['dealId'], (int)($el['json']['restruct']['asDealId'] ?? 0)],
			'რესტრუქტურიზაციის გრაფიკი #' . $elementId . ' უარყოფილია.'
			. "\nუარყო: " . self::userName($userId)
			. ($comment !== '' ? "\nკომენტარი: " . $comment : '')
			. "\n" . self::graphLinkBb($elementId), $userId ?: 1);
		self::log("restructuring $elementId rejected by $userId");

		return 'რესტრუქტურიზაცია #' . $elementId . ' უარყოფილია.' . ($comment !== '' ? "\nკომენტარი: " . $comment : '')
			. "\n" . self::graphUrl($elementId);
	}

	/**
	 * სია 22-ში ახალი გრაფიკის ჩაწერა (დასტურის შემდეგ). გადახდილი ნაწილი რჩება: ძველი გრაფიკის დაფარული
	 * სტრიქონები უცვლელად, ნაწილობრივ დაფარული - გადახდილ თანხამდე, გადაუხდელი იშლება (ასლი: სია 21-ის JSON და სია „ძველი გრაფიკები").
	 * გრაფიკი თუ არ ჰქონდა - გადახდილი ნაწილი იწერება გადახდებით (სია 23, გადახდის თარიღით).
	 * შემდეგ ემატება ახალი გადახდები; ბოლოს „დარჩენილი ძირი" ყველა სტრიქონზე თავიდან ითვლება.
	 * @param array $json სია 21-ის JSON (dealId, restruct.old, restruct.new)
	 * @return string მოკლე შედეგი
	 */
	public static function applySchedule(array $json, $elementId = 0)
	{
		$dealId = (int)($json['dealId'] ?? 0);
		$asId = (int)($json['restruct']['asDealId'] ?? 0);
		$old = $json['restruct']['old'] ?? null;
		$new = $json['restruct']['new'] ?? null;
		if (!is_array($old) || !is_array($new) || empty($new['rows']))
		{
			throw new \RuntimeException('სია 21-ის ჩანაწერში გრაფიკი ვერ წაიკითხა');
		}
		$sale = self::loadDeal($dealId);
		if (!self::isSoldDeal($sale))
		{
			throw new \RuntimeException('დილი #' . $dealId . ' აღარ არის „გაყიდულია" სტადიაზე');
		}

		$connection = Application::getConnection();
		$lockName = self::PLAN_LOCK_PREFIX . $dealId;
		if (!$connection->lock($lockName, 60))
		{
			throw new \RuntimeException('ამ დილზე გრაფიკი ახლა ინახება (კალკულატორი) - სცადეთ თავიდან');
		}
		try
		{
			$summary = self::writeSchedule($dealId, $asId, $sale, $old, $new, (int)$elementId);
		}
		finally
		{
			$connection->unlock($lockName);
		}

		// ფასი სიტყვიერად (BP 25) - კოდიდან ფასის ცვლილებაზე თვითონ არ ეშვება
		if (abs((float)($new['change'] ?? 0)) >= 0.005)
		{
			require_once $_SERVER['DOCUMENT_ROOT'] . '/rest/local/api/calculator/helpers.php';
			foreach ([$dealId, $asId] as $id)
			{
				if ($id > 0)
				{
					calcRefreshDealAmountWords($id);
				}
			}
		}

		return $summary;
	}

	/** „დილის ფასი: ძველი X, ახალი Y" ('' თუ ფასი არ იცვლება) */
	public static function priceText($change, $priceBefore, $separator = "\n")
	{
		$change = round((float)$change, 2);
		if (abs($change) < 0.005)
		{
			return '';
		}

		return $separator . 'დილის ფასი: ძველი ' . self::money($priceBefore) . ', ახალი ' . self::money((float)$priceBefore + $change)
			. ' (' . ($change > 0 ? '+' : '') . self::money($change) . ')';
	}

	/** ახალი გრაფიკის მოკლე აღწერა: „12 გადახდა (10/01/2027 - 10/12/2027), სულ $12,000.00" */
	public static function newRowsText(array $newRows)
	{
		if (!$newRows)
		{
			return '-';
		}
		$sum = 0.0;
		foreach ($newRows as $r)
		{
			$sum += (float)$r['a'];
		}
		$first = $newRows[0]['d'];
		$last = $newRows[count($newRows) - 1]['d'];

		return count($newRows) . ' გადახდა (' . ($first === $last ? $first : $first . ' - ' . $last) . '), სულ ' . self::money($sum);
	}

	public static function graphUrl($elementId)
	{
		return self::BASE_URL . '/custom/calculator/calculatorGraphPage.php?docID=' . (int)$elementId;
	}

	/** მოქმედი გრაფიკის არქივი (კომპაქტური): საერთო ველები ერთხელ + სტრიქონები */
	private static function encodeOldGraph($state)
	{
		$common = [];
		if (!empty($state['rows']))
		{
			foreach (self::PLAN_COMMON_PROPS as $code)
			{
				$common[$code] = (string)($state['rows'][0]['props'][$code] ?? '');
			}
			$common['NBG'] = (string)($state['rows'][0]['props']['NBG'] ?? '');
		}
		$rows = [];
		foreach ($state['rows'] as $r)
		{
			$rows[] = ['id' => $r['id'], 'd' => $r['date'], 'n' => $r['type'], 'a' => $r['amount'], 'c' => $r['covered']];
		}

		return json_encode([
			'hash' => $state['hash'],
			'hasSchedule' => $state['hasSchedule'],
			'total' => $state['total'],
			'paid' => $state['paid'],
			'remaining' => $state['remaining'],
			'overdue' => $state['overdue'],
			'common' => $common,
			'rows' => $rows,
		], JSON_UNESCAPED_UNICODE);
	}

	/**
	 * ახალი გრაფიკის სტრიქონები (კალკულატორიდან): თარიღი >= დღეს, თანხა > 0, ჯამი = გადასანაწილებელი თანხა.
	 * @param array|string $rows [{date, amount, type}] type: first | last | სხვა = შუალედური
	 * @param int $offset გადახდილი სტრიქონების რაოდენობა - შეცდომაში სტრიქონის ნომერი ცხრილის ნომერს ემთხვევა
	 * @return array|null [['d' => 'd/m/Y', 'k' => Ymd, 'a' => თანხა, 't' => first|inst|last], ...]
	 */
	public static function normalizeNewRows($rows, $target, &$error, $offset = 0)
	{
		if (is_string($rows))
		{
			$rows = json_decode($rows, true);
		}
		if (!is_array($rows) || !$rows)
		{
			$error = 'ახალი გრაფიკი ცარიელია - ჯერ გამოთვალეთ გრაფიკი.';

			return null;
		}
		if (count($rows) > self::MAX_ROWS)
		{
			$error = 'ახალ გრაფიკში მაქსიმუმ ' . self::MAX_ROWS . ' გადახდა შეიძლება.';

			return null;
		}
		$today = (int)date('Ymd');
		$out = [];
		$sum = 0.0;
		foreach (array_values($rows) as $i => $row)
		{
			$n = (int)$offset + $i + 1;
			$key = self::dateKey($row['date'] ?? '');
			$amount = round(self::num($row['amount'] ?? 0), 2);
			$type = in_array($row['type'] ?? '', ['first', 'last'], true) ? $row['type'] : 'inst';
			if (!$key)
			{
				$error = 'ახალი გრაფიკის ' . $n . '-ე სტრიქონში თარიღი არასწორია.';

				return null;
			}
			if ($key < $today)
			{
				$error = 'ახალი გრაფიკის ' . $n . '-ე სტრიქონის თარიღი წარსულშია.';

				return null;
			}
			if ($amount <= 0)
			{
				$error = 'ახალი გრაფიკის ' . $n . '-ე სტრიქონში თანხა უნდა იყოს 0-ზე მეტი.';

				return null;
			}
			$out[] = ['d' => self::dateOut($row['date']), 'k' => $key, 'a' => $amount, 't' => $type];
			$sum += $amount;
		}
		if (abs(round($sum, 2) - round($target, 2)) > 0.009)
		{
			$error = 'ახალი გრაფიკის ჯამი (' . self::money($sum) . ') არ ემთხვევა გადასანაწილებელ თანხას (' . self::money($target) . ').';

			return null;
		}
		usort($out, function ($a, $b) {
			$rank = ['first' => 0, 'inst' => 1, 'last' => 2];

			return [$a['k'], $rank[$a['t']]] <=> [$b['k'], $rank[$b['t']]];
		});

		return $out;
	}

	// ================================================================ current schedule

	/** სია 22 - დილის განვადების გრაფიკი, დალაგებული თარიღით */
	public static function planRows($dealId)
	{
		$rows = [];
		if (!Loader::includeModule('iblock'))
		{
			return $rows;
		}
		$res = \CIBlockElement::GetList(['ID' => 'ASC'], [
			'IBLOCK_ID' => self::PLAN_IBLOCK,
			'PROPERTY_DEAL' => (string)(int)$dealId,
			'CHECK_PERMISSIONS' => 'N',
		], false, false, ['ID', 'IBLOCK_ID', 'NAME']);
		while ($ob = $res->GetNextElement())
		{
			$f = $ob->GetFields();
			$p = [];
			foreach ($ob->GetProperties() as $code => $prop)
			{
				$value = self::rawValue($prop);
				$p[$code] = is_array($value) ? $value : (string)$value;
			}
			$amount = ($p['TANXA_NUMBR'] ?? '') !== '' ? self::num($p['TANXA_NUMBR']) : self::num($p['TANXA'] ?? 0);
			$rows[] = [
				'id' => (int)$f['ID'],
				'date' => self::dateOut($p['TARIGI'] ?? ''),
				'key' => self::dateKey($p['TARIGI'] ?? ''),
				'type' => trim((string)($p['PLAN_TYPE'] ?? '')),
				'amount' => round($amount, 2),
				'gel' => round(self::num($p['amount_GEL'] ?? 0), 2),
				'props' => $p,
			];
		}
		usort($rows, function ($a, $b) {
			return [$a['key'], self::typeRank($a['type']), $a['id']] <=> [$b['key'], self::typeRank($b['type']), $b['id']];
		});

		return $rows;
	}

	/** ერთ თარიღზე: პირველადი შენატანი წინ, ბოლო შენატანი ბოლოს */
	private static function typeRank($type)
	{
		if ($type === self::PLAN_FIRST)
		{
			return 0;
		}

		return $type === self::PLAN_LAST ? 2 : 1;
	}

	/** სია 23 - დილის გადახდები (USD), უკუგატარება აკლდება */
	public static function payments($dealId)
	{
		$rows = [];
		if (!Loader::includeModule('iblock'))
		{
			return $rows;
		}
		$res = \CIBlockElement::GetList(['ID' => 'ASC'], [
			'IBLOCK_ID' => self::PAYMENTS_IBLOCK,
			'PROPERTY_DEAL' => (string)(int)$dealId,
			'CHECK_PERMISSIONS' => 'N',
		], false, false, ['ID', 'IBLOCK_ID']);
		while ($ob = $res->GetNextElement())
		{
			$f = $ob->GetFields();
			$p = $ob->GetProperties();
			$value = function ($code) use ($p) {
				return isset($p[$code]) ? self::rawValue($p[$code]) : '';
			};
			$rows[] = [
				'id' => (int)$f['ID'],
				'date' => self::dateOut($value('date')),
				'key' => self::dateKey($value('date')),
				'amount' => round(self::num($value('TANXA')), 2),
				'gel' => round(self::num($value('tanxa_gel')), 2),
				'nbg' => (string)$value('NBG'),
				'refund' => self::isRefund($value('refund')),
				'comment' => (string)$value('comment'),
			];
		}
		usort($rows, function ($a, $b) {
			return [$a['key'], $a['id']] <=> [$b['key'], $b['id']];
		});

		return $rows;
	}

	/**
	 * მოქმედი გრაფიკის მდგომარეობა: ჯამი, გადახდილი, დარჩენილი, ვადაგადაცილება, თითო სტრიქონის დაფარვა.
	 * დაფარვა ითვლება თანმიმდევრულად: გადახდების ჯამი ფარავს გრაფიკს თარიღის მიხედვით.
	 * გრაფიკი თუ არ აქვს (სია 22 ცარიელია), ჯამი = დილის ფასი (OPPORTUNITY).
	 */
	public static function state($sale)
	{
		$dealId = (int)$sale['ID'];
		$rows = self::planRows($dealId);
		$payments = self::payments($dealId);
		$hasSchedule = (bool)$rows;
		$total = 0.0;
		foreach ($rows as $r)
		{
			$total += $r['amount'];
		}
		if (!$hasSchedule)
		{
			$total = (float)$sale['OPPORTUNITY'];
		}
		$paid = 0.0;
		$lastPayment = null;
		foreach ($payments as $p)
		{
			$paid += $p['refund'] ? -$p['amount'] : $p['amount'];
			if (!$p['refund'] && $p['amount'] > 0 && ($lastPayment === null || $p['key'] >= $lastPayment['key']))
			{
				$lastPayment = $p;
			}
		}
		$total = round($total, 2);
		$paid = round($paid, 2);
		$today = (int)date('Ymd');
		$due = 0.0;
		$cum = 0.0;
		$next = null;
		$unpaidCount = 0;
		$overdueCount = 0;
		foreach ($rows as &$r)
		{
			$covered = max(0.0, min($r['amount'], $paid - $cum));
			$cum += $r['amount'];
			$r['covered'] = round($covered, 2);
			$r['status'] = $covered >= $r['amount'] - 0.005 ? 'paid' : ($covered > 0.005 ? 'partial' : 'unpaid');
			if ($r['key'] <= $today)
			{
				$due += $r['amount'];
			}
			if ($r['status'] !== 'paid')
			{
				$unpaidCount++;
				if ($next === null)
				{
					$next = $r;
				}
				if ($r['key'] <= $today)
				{
					$overdueCount++;
				}
			}
		}
		unset($r);
		$last = $rows ? $rows[count($rows) - 1] : null;

		return [
			'dealId' => $dealId,
			'hasSchedule' => $hasSchedule,
			'rows' => $rows,
			'payments' => $payments,
			'total' => $total,
			'paid' => $paid,
			'remaining' => round($total - $paid, 2),
			'dueToday' => round($due, 2),
			'overdue' => $hasSchedule ? max(0.0, round($due - $paid, 2)) : 0.0,
			'overdueCount' => $overdueCount,
			'lastPayment' => $lastPayment,
			'next' => $next,
			'unpaidCount' => $unpaidCount,
			'endDate' => $last ? $last['date'] : '',
			'hash' => self::rowsHash($rows),
			'paidRows' => $hasSchedule ? self::keptRows($rows) : self::paymentRows($payments),
		];
	}

	/**
	 * გადახდილი ნაწილი, როცა გრაფიკი არის: ძველი გრაფიკის დაფარული სტრიქონები (უცვლელად), ნაწილობრივ დაფარული -
	 * გადახდილ თანხამდე. @return array [['id', 'd', 'n' => PLAN_TYPE, 'a' => გადახდილი USD, 'full' => bool], ...]
	 */
	private static function keptRows(array $rows)
	{
		$out = [];
		foreach ($rows as $r)
		{
			if ($r['covered'] > 0.005)
			{
				$out[] = ['id' => $r['id'], 'd' => $r['date'], 'n' => $r['type'], 'a' => $r['covered'], 'full' => $r['status'] === 'paid'];
			}
		}

		return $out;
	}

	/**
	 * გადახდილი ნაწილი, როცა გრაფიკი არ არის: თითო გადახდა = სტრიქონი გადახდის თარიღით და თანხით.
	 * უკუგატარება აკლდება ბოლო გადახდებს (ბოლოდან), ჯამი = გადახდილი (net).
	 * @return array [['id' => 0, 'd' => 'd/m/Y', 'n' => '', 'a' => USD, 'g' => GEL, 'r' => NBG], ...]
	 */
	private static function paymentRows(array $payments)
	{
		$rows = [];
		foreach ($payments as $p)
		{
			if (!$p['refund'])
			{
				if ($p['amount'] > 0)
				{
					$rows[] = ['id' => 0, 'd' => $p['date'], 'n' => '', 'a' => round($p['amount'], 2), 'g' => round($p['gel'], 2), 'r' => $p['nbg']];
				}
				continue;
			}
			$left = round($p['amount'], 2);
			for ($i = count($rows) - 1; $i >= 0 && $left > 0.004; $i--)
			{
				$take = min($rows[$i]['a'], $left);
				$ratio = $rows[$i]['a'] > 0 ? ($rows[$i]['a'] - $take) / $rows[$i]['a'] : 0;
				$rows[$i]['g'] = round($rows[$i]['g'] * $ratio, 2);
				$rows[$i]['a'] = round($rows[$i]['a'] - $take, 2);
				$left = round($left - $take, 2);
			}
			$rows = array_values(array_filter($rows, function ($r) {
				return $r['a'] > 0.004;
			}));
		}

		return $rows;
	}

	public static function rowsHash(array $rows)
	{
		$parts = [];
		foreach ($rows as $r)
		{
			$parts[] = $r['id'] . ':' . $r['key'] . ':' . number_format($r['amount'], 2, '.', '');
		}

		return md5(implode('|', $parts));
	}

	private static function writeSchedule($dealId, $asId, $sale, array $old, array $new, $elementId = 0)
	{
		$rows = self::planRows($dealId);
		if (self::rowsHash($rows) !== (string)$old['hash'])
		{
			throw new \RuntimeException('გაგზავნის შემდეგ დილის განვადების გრაფიკი (სია 22) შეიცვალა - რესტრუქტურიზაცია თავიდან უნდა გაიგზავნოს კალკულატორიდან');
		}
		$paidNow = 0.0;
		foreach (self::payments($dealId) as $p)
		{
			$paidNow += $p['refund'] ? -$p['amount'] : $p['amount'];
		}
		$paid = round((float)$old['paid'], 2);
		if (round($paidNow, 2) < $paid - 0.009)
		{
			throw new \RuntimeException('გაგზავნის შემდეგ დილის გადახდები შემცირდა: იყო ' . self::money($paid) . ', არის ' . self::money($paidNow) . ' - რესტრუქტურიზაცია თავიდან უნდა გაიგზავნოს კალკულატორიდან');
		}
		$change = round((float)($new['change'] ?? 0), 2);
		$target = round((float)$old['remaining'] + $change, 2);
		$newSum = 0.0;
		foreach ($new['rows'] as $nr)
		{
			$newSum += (float)$nr['a'];
		}
		if (abs(round($newSum, 2) - $target) > 0.009)
		{
			throw new \RuntimeException('ახალი გრაფიკის ჯამი არ ემთხვევა გადასანაწილებელ თანხას');
		}
		$paidRows = is_array($new['paid'] ?? null) ? $new['paid'] : [];
		$paidSum = 0.0;
		foreach ($paidRows as $pr)
		{
			$paidSum += (float)$pr['a'];
		}
		if (abs(round($paidSum, 2) - $paid) > 0.009)
		{
			throw new \RuntimeException('გადახდილი ნაწილის ჯამი არ ემთხვევა გადახდილ თანხას');
		}

		$byId = [];
		foreach ($rows as $r)
		{
			$byId[$r['id']] = $r;
		}
		$keep = [];
		foreach ($paidRows as $pr)
		{
			if ((int)($pr['id'] ?? 0) > 0)
			{
				if (!isset($byId[(int)$pr['id']]))
				{
					throw new \RuntimeException('გრაფიკის სტრიქონი #' . (int)$pr['id'] . ' ვერ მოიძებნა');
				}
				$keep[(int)$pr['id']] = round((float)$pr['a'], 2);
			}
		}

		// ეროვნული ბანკის დღევანდელი კურსი ახალი სტრიქონების ლარის თანხისთვის (როგორც კალკულატორი); ვერ მოვიდა - ძველი სტრიქონის კურსი
		require_once $_SERVER['DOCUMENT_ROOT'] . '/rest/local/api/calculator/helpers.php';
		$rate = (float)calcGetNbgRate();
		if ($rate <= 0)
		{
			$rate = self::num($old['common']['NBG'] ?? 0);
		}
		$common = is_array($old['common'] ?? null) ? $old['common'] : [];
		$meta = calcGetDealMetaForPlan($sale);
		foreach (self::PLAN_COMMON_PROPS as $code)
		{
			if (($common[$code] ?? '') === '' && ($meta[$code] ?? '') !== '')
			{
				$common[$code] = (string)$meta[$code];
			}
		}

		$deleted = 0;
		$trimmed = 0;
		$addedPaid = 0;
		$el = new \CIBlockElement();
		$conn = Application::getConnection();
		$conn->startTransaction();
		try
		{
			// 0. ძველი გრაფიკის ასლი სიაში „ძველი გრაფიკები" (plan_archive.php), გადახდით დაფარული თანხით.
			// ასლი ვერ შეინახა - ტრანზაქცია უქმდება და გრაფიკი არ იცვლება
			if (!class_exists('PlanArchive'))
			{
				require_once __DIR__ . '/plan_archive.php';
			}
			$covered = [];
			foreach (($old['rows'] ?? []) as $or)
			{
				$covered[(int)$or['id']] = (float)($or['c'] ?? 0);
			}
			PlanArchive::save($dealId, PlanArchive::REASON_RESTRUCT, $elementId, $covered);

			// 1. გადაუხდელი სტრიქონები იშლება, ნაწილობრივ დაფარული - გადახდილ თანხამდე
			foreach ($rows as $r)
			{
				if (!isset($keep[$r['id']]))
				{
					if (!\CIBlockElement::Delete($r['id']))
					{
						throw new \RuntimeException('სტრიქონი #' . $r['id'] . ' ვერ წაიშალა');
					}
					$deleted++;
					continue;
				}
				// დარჩენილ (გადახდილ) სტრიქონს ნიშანი „გადახდილი (რესტრუქტურიზაცია)"
				$amount = $keep[$r['id']];
				$upd = [self::F22_PAID => self::YES];
				if ($amount < $r['amount'] - 0.005)
				{
					$upd['TANXA'] = self::numStr($amount) . '|USD';
					$upd['TANXA_NUMBR'] = self::numStr($amount);
					$upd['amount_GEL'] = $r['amount'] > 0 ? round($r['gel'] * $amount / $r['amount'], 2) : 0;
					$trimmed++;
				}
				\CIBlockElement::SetPropertyValuesEx($r['id'], self::PLAN_IBLOCK, $upd);
			}

			// 2. გრაფიკი არ ჰქონდა - გადახდილი ნაწილი გადახდებით
			$no = 0;
			$typed = !$rows;
			foreach ($rows as $r)
			{
				$typed = $typed || $r['type'] !== '';
				if (isset($keep[$r['id']]) && ctype_digit($r['type']))
				{
					$no = max($no, (int)$r['type']);
				}
			}
			$write = [];
			if (($new['mode'] ?? '') === 'payments')
			{
				foreach ($paidRows as $pr)
				{
					$amount = round((float)$pr['a'], 2);
					$gel = round((float)($pr['g'] ?? 0), 2);
					$write[] = [
						'd' => $pr['d'], 'a' => $amount, 'n' => (string)(++$no),
						'g' => $gel > 0 ? $gel : ($rate > 0 ? round($amount * $rate, 2) : 0),
						'r' => ($pr['r'] ?? '') !== '' ? (string)$pr['r'] : ($rate > 0 ? (string)$rate : ''),
						'paid' => true,
					];
					$addedPaid++;
				}
			}
			// 3. ახალი გადახდები: ბოლო შენატანი - „ბოლო შენატანი", დანარჩენი - რიგითი ნომერი (გაგრძელება).
			// ძველ (იმპორტირებულ) გრაფიკს ტიპი საერთოდ არ აქვს - ახალი სტრიქონებიც ტიპის გარეშე, რომ რეპორტებმა
			// პირველი / ბოლო გადახდა ისევ თარიღით ამოიცნონ
			foreach ($new['rows'] as $nr)
			{
				$amount = round((float)$nr['a'], 2);
				$write[] = [
					'd' => $nr['d'], 'a' => $amount,
					'n' => !$typed ? '' : (($nr['t'] ?? '') === 'last' ? self::PLAN_LAST : (string)(++$no)),
					'g' => $rate > 0 ? round($amount * $rate, 2) : 0,
					'r' => $rate > 0 ? (string)$rate : '',
				];
			}
			foreach ($write as $w)
			{
				$props = [
					'DEAL' => $dealId,
					'PLAN_TYPE' => $w['n'],
					'TARIGI' => self::dateOut($w['d']),
					'TANXA' => self::numStr($w['a']) . '|USD',
					'TANXA_NUMBR' => self::numStr($w['a']),
					'amount_GEL' => $w['g'],
					'NBG' => $w['r'],
				];
				if (!empty($w['paid']))
				{
					$props[self::F22_PAID] = self::YES;
				}
				foreach (self::PLAN_COMMON_PROPS as $code)
				{
					if (($common[$code] ?? '') !== '')
					{
						$props[$code] = $common[$code];
					}
				}
				$id = $el->Add(['IBLOCK_ID' => self::PLAN_IBLOCK, 'NAME' => 'განვადება', 'ACTIVE' => 'Y', 'PROPERTY_VALUES' => $props], false, false);
				if (!$id)
				{
					throw new \RuntimeException('ახალი სტრიქონი ვერ დაემატა: ' . $el->LAST_ERROR);
				}
			}

			// 4. „დარჩენილი ძირი" ყველა სტრიქონზე: ახალი ჯამი - დაგროვილი
			$all = self::planRows($dealId);
			$left = round($paid + $target, 2);
			$check = 0.0;
			foreach ($all as $r)
			{
				$left = round($left - $r['amount'], 2);
				$check += $r['amount'];
				if (($r['props']['remainingrincipal'] ?? '') === '' || abs(round(self::num($r['props']['remainingrincipal']), 2) - $left) > 0.004)
				{
					\CIBlockElement::SetPropertyValuesEx($r['id'], self::PLAN_IBLOCK, ['remainingrincipal' => self::numStr($left)]);
				}
			}
			if (abs(round($check, 2) - round($paid + $target, 2)) > 0.009)
			{
				throw new \RuntimeException('ახალი გრაფიკის ჯამი (' . self::money($check) . ') არ უდრის გადახდილს + გადასანაწილებელს (' . self::money($paid + $target) . ')');
			}

			// 5. ჯამური თანხის ცვლილებისას იცვლება დილის ფასიც (იმავე ტრანზაქციაში: თუ ვერ შეიცვალა, გრაფიკიც უკან ბრუნდება)
			$priceText = '';
			if (abs($change) >= 0.005)
			{
				$price = self::changeDealPrice($dealId, $change);
				$priceText = '; დილის ფასი: ძველი ' . self::money($price['old']) . ', ახალი ' . self::money($price['new']);
				if ($asId > 0)
				{
					$asPrice = self::changeDealPrice($asId, $change);
					$priceText .= ' (After Sales დილზეც: ძველი ' . self::money($asPrice['old']) . ', ახალი ' . self::money($asPrice['new']) . ')';
				}
			}
			$conn->commitTransaction();
		}
		catch (\Throwable $e)
		{
			$conn->rollbackTransaction();
			throw $e;
		}

		$summary = count($rows) . ' სტრიქონიდან ' . (count($rows) - $deleted) . ' გადახდილი დარჩა'
			. ($trimmed ? ' (' . $trimmed . ' - გადახდილ თანხამდე)' : '')
			. ($addedPaid ? ', ' . $addedPaid . ' გადახდილი სტრიქონი დაემატა გადახდებიდან' : '')
			. ', ' . $deleted . ' წაიშალა, დაემატა ' . count($new['rows']) . ' ახალი გადახდა'
			. ' (' . $new['rows'][0]['d'] . ' - ' . $new['rows'][count($new['rows']) - 1]['d'] . ', სულ ' . self::money($target) . ')'
			. $priceText;

		return $summary;
	}

	/**
	 * დილის ფასის შეცვლა ცვლილების თანხით: პროდუქტის სტრიქონის ფასი (თუ ერთი სტრიქონია), OPPORTUNITY და
	 * კვ.მ. ფასი (UF_CRM_1779277671391 = ფასი / პროდუქტის ფართი) - როგორც კალკულატორის შენახვა.
	 * @return array ['old' => ძველი ფასი, 'new' => ახალი ფასი]
	 */
	private static function changeDealPrice($dealId, $change)
	{
		$deal = \CCrmDeal::GetListEx([], ['ID' => (int)$dealId, 'CHECK_PERMISSIONS' => 'N'], false, false,
			['ID', 'OPPORTUNITY', 'CURRENCY_ID'])->Fetch();
		if (!$deal)
		{
			throw new \RuntimeException('დილი #' . (int)$dealId . ' ვერ მოიძებნა');
		}
		$old = round((float)$deal['OPPORTUNITY'], 2);
		$new = round($old + (float)$change, 2);
		if ($new <= 0)
		{
			throw new \RuntimeException('დილის #' . (int)$dealId . ' ახალი ფასი 0-ზე ნაკლები გამოდის');
		}
		$area = 0.0;
		$productRows = \CCrmDeal::LoadProductRows((int)$dealId);
		foreach ($productRows as $row)
		{
			$product = calcGetProductDataByID($row['PRODUCT_ID'] ?? 0);
			$productArea = (float)($product[0]['TOTAL_AREA'] ?? 0);
			// TOTAL_AREA = 1, როცა პროდუქტს ფართი არ აქვს (calcGetProductDataByID) - ასეთი ფართი არ ითვლება
			if ($productArea > 1)
			{
				$area += $productArea;
			}
		}
		if (count($productRows) === 1)
		{
			$row = $productRows[0];
			$qty = (float)$row['QUANTITY'] > 0 ? (float)$row['QUANTITY'] : 1.0;
			$productRows[0]['PRICE'] = round($new / $qty, 2);
			$productRows[0]['QUANTITY'] = $qty;
			if (!\CCrmDeal::SaveProductRows((int)$dealId, $productRows, false))
			{
				throw new \RuntimeException('დილის #' . (int)$dealId . ' პროდუქტის ფასი ვერ შეიცვალა');
			}
		}
		$fields = [
			'IS_MANUAL_OPPORTUNITY' => 'Y',
			'OPPORTUNITY' => $new,
			'CURRENCY_ID' => $deal['CURRENCY_ID'] ?: 'USD',
		];
		if ($area > 0)
		{
			$fields[self::UF_KVM_PRICE] = round($new / $area, 2);
		}
		$entity = new \CCrmDeal(false);
		if (!$entity->Update((int)$dealId, $fields, true, true, ['DISABLE_USER_FIELD_CHECK' => true, 'DISABLE_REQUIRED_USER_FIELD_CHECK' => true]))
		{
			throw new \RuntimeException('დილის #' . (int)$dealId . ' ფასი ვერ შეიცვალა: ' . $entity->LAST_ERROR);
		}
		self::log("deal $dealId price $old to $new");

		return ['old' => $old, 'new' => $new];
	}

	// ================================================================ document generation

	/**
	 * ხელშეკრულების ცვლილების დოკუმენტის ცვლადები (crm/deal/docs-generation.php): დილის (After Sales ან გაყიდული)
	 * ბოლო რესტრუქტურიზაცია - შენახული კალკულაცია, გაგზავნილი ან დადასტურებული.
	 * @return array|null ['vars' => [სახელი => ტექსტი], 'rows' => სრული გრაფიკი, 'newRows' => მხოლოდ ახალი გადახდები,
	 *                     'price' => ახალი ჯამი, 'target' => ახალი გადახდების ჯამი] (rows: [{payment, date, amount}])
	 */
	public static function docVariables($dealId)
	{
		$ctx = self::context($dealId);
		if ($ctx['error'] !== '' || $ctx['saleId'] <= 0)
		{
			return null;
		}
		$last = self::lastRecord($ctx['saleId'], [self::ST_CALC, self::ST_PENDING, self::ST_APPROVED]);
		$el = $last ? self::calcElement($last['ID']) : null;
		$json = $el['json'] ?? [];
		$r = $json['restruct'] ?? null;
		$new = $r['new']['rows'] ?? null;
		if (!is_array($r) || !is_array($new) || !$new)
		{
			return null;
		}
		$fmt = function ($v) {
			return number_format((float)$v, 2, '.', ',');
		};
		$rows = [];
		$newRows = [];
		foreach ((array)($json['data'] ?? []) as $d)
		{
			// წარწერა როგორც სია 22-ში („პირველადი შენატანი" / „ბოლო შენატანი"): docs-generation ENG/RUS-ზე თარგმნის,
			// GEO-ზე planText-ით „გადახდა" ხდება
			$row = [
				'payment' => (string)($d['payment'] ?? ''),
				'date' => (string)($d['date'] ?? ''),
				'amount' => round((float)($d['amount'] ?? 0), 2),
			];
			$rows[] = $row;
			if (($d['paid'] ?? '') !== 'Y')
			{
				$newRows[] = $row;
			}
		}
		$first = $new[0];
		$lastRow = $new[count($new) - 1];
		$change = round((float)($r['new']['change'] ?? 0), 2);
		$price = round((float)($json['PRICE'] ?? 0), 2);
		$target = round((float)($r['new']['target'] ?? 0), 2);

		return [
			'vars' => [
				'RESTR_NO' => (string)$last['ID'],
				'RESTR_DATE' => substr($last['DATE_CREATE'], 0, 10),
				'RESTR_STATUS' => $last['DASTURI'],
				'RESTR_OLD_PRICE' => $fmt($r['totalBefore'] ?? ($json['oldPrice'] ?? 0)),
				'RESTR_NEW_PRICE' => $fmt($price),
				'RESTR_PRICE_CHANGE' => ($change > 0 ? '+' : '') . $fmt($change),
				'RESTR_PAID' => $fmt($r['paid'] ?? 0),
				'RESTR_REMAINING_OLD' => $fmt($r['remainingBefore'] ?? 0),
				'RESTR_REMAINING_NEW' => $fmt($target),
				'RESTR_FIRST_PAYMENT' => $fmt($first['a']),
				'RESTR_FIRST_PAYMENT_DATE' => (string)$first['d'],
				'RESTR_LAST_PAYMENT' => $fmt($lastRow['a']),
				'RESTR_LAST_PAYMENT_DATE' => (string)$lastRow['d'],
				'RESTR_PAYMENTS_COUNT' => (string)count($new),
			],
			'rows' => $rows,
			'newRows' => $newRows,
			'price' => $price,
			'target' => $target,
		];
	}

	/**
	 * სია 21-ში II ეტაპის დოკუმენტების ველი „დოკუმენტები" (DOC_FIELD, მრავლობითი ფაილი), თუ არ არის.
	 * ერთჯერადი დაყენება კონსოლიდან: Restructuring::ensureDocField(); აბრუნებს ველის ID-ს (0 - ვერ შეიქმნა).
	 */
	public static function ensureDocField()
	{
		if (!Loader::includeModule('iblock'))
		{
			return 0;
		}
		$exists = \CIBlockProperty::GetList([], ['IBLOCK_ID' => self::CALC_IBLOCK, 'CODE' => self::DOC_FIELD])->Fetch();
		if ($exists)
		{
			self::registerListField((int)$exists['ID'], self::DOC_FIELD_NAME, 240);

			return (int)$exists['ID'];
		}
		$prop = new \CIBlockProperty();
		$id = (int)$prop->Add([
			'IBLOCK_ID' => self::CALC_IBLOCK,
			'NAME' => self::DOC_FIELD_NAME,
			'CODE' => self::DOC_FIELD,
			'PROPERTY_TYPE' => 'F',
			'MULTIPLE' => 'Y',
			'FILE_TYPE' => implode(', ', self::DOC_EXT),
			'ACTIVE' => 'Y',
			'SORT' => 310,
		]);
		if (!$id)
		{
			self::log('ensureDocField failed: ' . $prop->LAST_ERROR);
		}
		else
		{
			self::registerListField($id, self::DOC_FIELD_NAME, 240);
		}

		return $id;
	}

	/**
	 * iblock-ის თვისება Lists-ის ველებში: მის გარეშე ველი არ ჩანს სიის ელემენტის ფორმაში და დილის
	 * „განვადების ისტორიის" ტაბის სვეტებში. რედაქტირების ფორმაში ჩანს, მხოლოდ საკითხავად.
	 * Lists ველების შემადგენლობას ფორმის საერთო განლაგებიდან (form_element_<ID>) კითხულობს და b_lists_field-ის
	 * ჩანაწერს, რომელიც იქ არ არის, შლის - ამიტომ ჯერ განლაგებაში ემატება, მერე ჩანაწერი და პარამეტრები.
	 */
	private static function registerListField($propId, $name, $sort, $iblockId = self::CALC_IBLOCK)
	{
		if ($propId <= 0 || !Loader::includeModule('lists') || !class_exists('\CListPropertyField'))
		{
			return;
		}
		$fieldId = 'PROPERTY_' . $propId;
		$formId = 'form_element_' . (int)$iblockId;
		$layout = \CUserOptions::GetOption('form', $formId, false, 0);
		if (is_array($layout) && !empty($layout['tabs']) && strpos($layout['tabs'], $fieldId . '--#--') === false)
		{
			$tabs = explode('--;--', $layout['tabs']);
			$tabs[0] .= '--,--' . $fieldId . '--#--' . str_replace('-', '', $name);
			$layout['tabs'] = implode('--;--', $tabs);
			\CUserOptions::SetOption('form', $formId, $layout, true);
		}
		$field = new \CListPropertyField((int)$iblockId, $fieldId, $name, $sort);
		$field->SetSettings([
			'SHOW_ADD_FORM' => 'N',
			'SHOW_EDIT_FORM' => 'Y',
			'ADD_READ_ONLY_FIELD' => 'N',
			'EDIT_READ_ONLY_FIELD' => 'Y',
			'SHOW_FIELD_PREVIEW' => 'N',
		]);
	}

	/** სია 21-ის ველი F21_AS_DEAL („After Sales დილი", CRM-ის ბმა დილზე, უპრეფიქსო ID - როგორც DEAL); აბრუნებს ID-ს */
	public static function ensureAsDealField()
	{
		return self::ensureDealLinkField(self::CALC_IBLOCK, self::F21_AS_DEAL, 'After Sales დილი', 305, 250);
	}

	/** სია 18-ის („ხელშეკრულებები") ველი F18_AS_DEAL („After Sales დილი"); აბრუნებს ID-ს */
	public static function ensureContractsAsDealField()
	{
		return self::ensureDealLinkField(self::CONTRACTS_IBLOCK, self::F18_AS_DEAL, 'After Sales დილი', 500, 50);
	}

	/** სიაში CRM-ის ბმის ველი დილზე (ECrm, უპრეფიქსო ID), თუ არ არის, + Lists-ის ველებში; აბრუნებს ID-ს (0 - ვერ შეიქმნა) */
	private static function ensureDealLinkField($iblockId, $code, $name, $propSort, $listSort)
	{
		if (!Loader::includeModule('iblock'))
		{
			return 0;
		}
		$exists = \CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId, 'CODE' => $code])->Fetch();
		if ($exists)
		{
			self::registerListField((int)$exists['ID'], $name, $listSort, $iblockId);

			return (int)$exists['ID'];
		}
		$prop = new \CIBlockProperty();
		$id = (int)$prop->Add([
			'IBLOCK_ID' => $iblockId,
			'NAME' => $name,
			'CODE' => $code,
			'PROPERTY_TYPE' => 'S',
			'USER_TYPE' => 'ECrm',
			'USER_TYPE_SETTINGS' => ['DEAL' => 'Y', 'VISIBLE' => 'Y', 'LEAD' => 'N', 'CONTACT' => 'N', 'COMPANY' => 'N'],
			'MULTIPLE' => 'N',
			'ACTIVE' => 'Y',
			'SORT' => $propSort,
		]);
		if (!$id)
		{
			self::log("ensureDealLinkField $iblockId/$code failed: " . $prop->LAST_ERROR);
		}
		else
		{
			self::registerListField($id, $name, $listSort, $iblockId);
		}

		return $id;
	}

	// ================================================================ helpers

	/** სია 22-ის PLAN_TYPE-ის ქართული წარწერა („პირველადი შენატანი" -> „პირველადი გადახდა"); სხვა უცვლელად */
	public static function planText($label)
	{
		$label = (string)$label;

		return self::PLAN_TEXT[$label] ?? $label;
	}

	/** ბინის მოკლე აღწერა: „New Depo, ბლოკი ბ, სართ. 3, #28, ბინა" */
	public static function propertyText($deal)
	{
		if (!$deal)
		{
			return '';
		}
		$parts = [];
		foreach ([
			self::UF_PROJECT => '',
			self::UF_BLOCK => 'ბლოკი ',
			self::UF_FLOOR => 'სართ. ',
			self::UF_NUMBER => '#',
			self::UF_PROP_TYPE => '',
		] as $code => $prefix)
		{
			$value = self::ufDisplay($code, $deal[$code] ?? '');
			if ($value !== '')
			{
				$parts[] = $prefix . $value;
			}
		}

		return implode(', ', $parts);
	}

	public static function clientName($deal)
	{
		if (!$deal || !Loader::includeModule('crm'))
		{
			return '';
		}
		if ((int)$deal['COMPANY_ID'] > 0)
		{
			$c = \CCrmCompany::GetListEx([], ['ID' => (int)$deal['COMPANY_ID'], 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'TITLE'])->Fetch();
			if ($c && trim((string)$c['TITLE']) !== '')
			{
				return trim((string)$c['TITLE']);
			}
		}
		if ((int)$deal['CONTACT_ID'] > 0)
		{
			$c = \CCrmContact::GetListEx([], ['ID' => (int)$deal['CONTACT_ID'], 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'NAME', 'LAST_NAME'])->Fetch();
			if ($c)
			{
				return trim($c['NAME'] . ' ' . $c['LAST_NAME']);
			}
		}

		return '';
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

	/** UF ველის საჩვენებელი მნიშვნელობა (სიის ტიპის ველზე - ვარიანტის ტექსტი) */
	public static function ufDisplay($code, $value)
	{
		global $USER_FIELD_MANAGER;
		static $fields = null;
		if ($fields === null)
		{
			$fields = is_object($USER_FIELD_MANAGER) ? $USER_FIELD_MANAGER->GetUserFields('CRM_DEAL', 0, LANGUAGE_ID) : [];
		}
		$values = is_array($value) ? $value : [$value];
		$out = [];
		foreach ($values as $v)
		{
			$v = trim((string)$v);
			if ($v === '')
			{
				continue;
			}
			if (($fields[$code]['USER_TYPE_ID'] ?? '') === 'enumeration' && ctype_digit($v))
			{
				$enum = \CUserFieldEnum::GetList([], ['ID' => (int)$v])->Fetch();
				$v = $enum ? $enum['VALUE'] : $v;
			}
			$out[] = $v;
		}

		return implode(', ', $out);
	}

	/** სიის ველის ნედლი მნიშვნელობა (GetNextElement-ის VALUE HTML-escaped არის) */
	private static function rawValue(array $prop)
	{
		return array_key_exists('~VALUE', $prop) ? $prop['~VALUE'] : ($prop['VALUE'] ?? '');
	}

	public static function num($value)
	{
		if (is_array($value))
		{
			$value = reset($value);
		}
		$value = explode('|', (string)$value)[0];
		$value = str_replace([' ', "\xC2\xA0"], '', $value);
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

	private static function numStr($value)
	{
		return rtrim(rtrim(number_format((float)$value, 2, '.', ''), '0'), '.');
	}

	public static function money($value)
	{
		$value = (float)$value;

		return ($value < 0 ? '-$' : '$') . number_format(abs($value), 2, '.', ',');
	}

	/** 'd/m/Y' | 'Y-m-d' | 'd.m.Y', შედეგი Ymd (int), 0 თუ არასწორია */
	public static function dateKey($value)
	{
		$value = trim((string)$value);
		if ($value === '')
		{
			return 0;
		}
		$value = substr($value, 0, 10);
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

	/** ნებისმიერი ფორმატიდან 'd/m/Y' (სია 22-ის ფორმატი) */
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

	private static function isRefund($value)
	{
		if (is_array($value))
		{
			$value = $value['VALUE'] ?? reset($value);
		}
		$text = mb_strtoupper(trim((string)$value), 'UTF-8');

		return in_array($text, ['YES', 'Y', '1', 'კი', 'TRUE', 'დიახ'], true);
	}

	private static function cleanText($value, $max)
	{
		$value = trim(str_replace("\r\n", "\n", (string)$value));

		return mb_substr($value, 0, $max);
	}

	/** თაიმლაინის კომენტარი დილებზე (გაყიდული + After Sales) */
	private static function comment(array $dealIds, $text, $authorId = 1)
	{
		$bindings = [];
		foreach (array_unique(array_map('intval', $dealIds)) as $dealId)
		{
			if ($dealId > 0)
			{
				$bindings[] = ['ENTITY_TYPE_ID' => \CCrmOwnerType::Deal, 'ENTITY_ID' => $dealId];
			}
		}
		if (!$bindings || !Loader::includeModule('crm'))
		{
			return;
		}
		try
		{
			// რესტრუქტურიზაციის ყველა კომენტარი ავტომატურია - ჩანს, რომ ადამიანს არ დაუწერია
			\Bitrix\Crm\Timeline\CommentEntry::create([
				'TEXT' => "[B]სისტემური კომენტარი[/B]\n" . $text,
				'AUTHOR_ID' => (int)$authorId ?: 1,
				'BINDINGS' => $bindings,
			]);
		}
		catch (\Throwable $e)
		{
			self::log('timeline comment for deals ' . implode(',', $dealIds) . ' failed: ' . $e->getMessage());
		}
	}

	public static function log($message)
	{
		$file = dirname(rtrim(Application::getDocumentRoot(), '/')) . '/' . self::LOG_NAME;
		@file_put_contents($file, date('Y-m-d H:i:s') . ' ' . $message . "\n", FILE_APPEND);
	}
}
