<?php
/**
 * ქონების გადაცვლა — ეტაპი 2: დოკუმენტის გენერაცია (შაბლონი: Disk ფაილი PropertyExchange::DOC_ID).
 *  POST action=generate (dealId, docId, type=pdf|docx, sessid) -> JSON {ok, fileId, name, downloadUrl}
 *       ფაილი ინახება (b_file) „მომზადების" ჩანაწერში; ამის შემდეგ ეტაპი 1 იბლოკება.
 *  GET  action=download (dealId, fileId, sessid) -> ფაილის ჩამოტვირთვა (მხოლოდ ამ პროცესის ფაილი).
 * ფუნქციები: /custom/ownerchange/lib_docgen.php (იგივე გენერატორი, რაც კლიენტის ცვლილებაში).
 *
 * ცვლადები შაბლონში:
 *  $<დილის ველი>$                    - დილის ველები (After Sales დილი, თუ არ არის - გაყიდული)
 *  $..._USER$, $..._USER_1$..        - კლიენტ(ებ)ი (დილის კონტაქტები); $..._COM$ - კომპანია
 *  პროექტის კოდები (IBlock 47), $TODAY_DATE$, grapik_geo/eng/rus, products_geo/eng
 *  $EXCHANGE_OLD_PROPERTY$, $EXCHANGE_NEW_PROPERTY$, $EXCHANGE_CLIENT$, $EXCHANGE_REASON$, $EXCHANGE_COMMENT$,
 *  $EXCHANGE_OLD_PRICE$, $EXCHANGE_NEW_PRICE$, $EXCHANGE_NEW_LIST_PRICE$, $EXCHANGE_PRICE_DIFF$, $EXCHANGE_AREA_DIFF$,
 *  $EXCHANGE_OLD_KVM$, $EXCHANGE_NEW_KVM$, $EXCHANGE_PAID$, $EXCHANGE_CLIENT_PAYS$ (ახალ ქონებაზე დარჩენილი სრული ჩათვლისას),
 *  $EXCHANGE_TERMS$, $EXCHANGE_CURRENT_TERMS$, $EXCHANGE_CONTRACT_DATE$,
 *  $EXCHANGE_OLD_PROJECT$/_BLOCK$/_FLOOR$/_NUMBER$/_TYPE$/_AREA$/_LIVING_AREA$/_BALCONY_AREA$ და იგივე $EXCHANGE_NEW_...$
 */
define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_CHECK', true);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');
require_once $_SERVER['DOCUMENT_ROOT'] . '/custom/ownerchange/lib_docgen.php';

use Bitrix\Main\Loader;

global $USER;

$send = function ($data, $code = 200) {
	while (ob_get_level() > 0)
	{
		ob_end_clean();
	}
	http_response_code($code);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode($data, JSON_UNESCAPED_UNICODE);
	die();
};

if (!is_object($USER) || !$USER->IsAuthorized())
{
	$send(['ok' => false, 'error' => 'ავტორიზაცია საჭიროა.'], 401);
}
if (!check_bitrix_sessid())
{
	$send(['ok' => false, 'error' => 'სესია ამოიწურა - განაახლეთ გვერდი.'], 400);
}
if (!class_exists('PropertyExchange') || !class_exists('ContractCancel') || !Loader::includeModule('crm') || !Loader::includeModule('iblock'))
{
	$send(['ok' => false, 'error' => 'გადაცვლის მოდული არ არის ჩართული.'], 500);
}

$userId = (int)$USER->GetID();
$action = (string)($_REQUEST['action'] ?? '');
$dealId = (int)($_REQUEST['dealId'] ?? 0);

$ctx = PropertyExchange::context($dealId, true);
$error = PropertyExchange::openError($ctx, $userId);
if ($error !== '')
{
	$send(['ok' => false, 'error' => $error], 400);
}
$saleId = (int)$ctx['saleId'];

// ---------------------------------------------------------------- ჩამოტვირთვა
if ($action === 'download')
{
	$fileId = (int)($_GET['fileId'] ?? 0);
	$name = PropertyExchange::docName($saleId, $fileId);
	$file = $name !== '' ? \CFile::GetFileArray($fileId) : null;
	$path = $file ? $_SERVER['DOCUMENT_ROOT'] . \CFile::GetPath($fileId) : '';
	if (!$file || !is_file($path))
	{
		$send(['ok' => false, 'error' => 'ფაილი ვერ მოიძებნა.'], 404);
	}
	while (ob_get_level() > 0)
	{
		ob_end_clean();
	}
	header('Content-Type: ' . ($file['CONTENT_TYPE'] ?: 'application/octet-stream'));
	header("Content-Disposition: attachment; filename=\"document." . pathinfo($name, PATHINFO_EXTENSION) . "\"; filename*=UTF-8''" . rawurlencode($name));
	header('Content-Length: ' . filesize($path));
	readfile($path);
	die();
}

if ($action !== 'generate' || $_SERVER['REQUEST_METHOD'] !== 'POST')
{
	$send(['ok' => false, 'error' => 'უცნობი მოქმედება.'], 400);
}

// ---------------------------------------------------------------- გენერაცია
$docId = (int)($_POST['docId'] ?? 0);
$asPdf = ($_POST['type'] ?? 'pdf') !== 'docx';

$template = null;
foreach (PropertyExchange::docTemplates() as $t)
{
	if ($t['ID'] === $docId)
	{
		$template = $t;
		break;
	}
}
if (!$template)
{
	$send(['ok' => false, 'error' => 'შაბლონი ვერ მოიძებნა.'], 400);
}

$state = PropertyExchange::flowState($saleId);
$draft = $state['recordId'] ? PropertyExchange::getRequest($state['recordId']) : null;
if ($state['stage'] === '' || !$draft)
{
	$send(['ok' => false, 'error' => 'ჯერ შეინახეთ მოთხოვნა (ეტაპი 1).'], 400);
}

try
{
	// დილი: After Sales, თუ არ არის - გაყიდული
	$docDealId = (int)$ctx['asId'] ?: $saleId;
	$dealRow = \CCrmDeal::GetList(['ID' => 'ASC'], ['ID' => $docDealId, 'CHECK_PERMISSIONS' => 'N'], [])->Fetch();
	if (!$dealRow)
	{
		throw new \RuntimeException('დილი ვერ მოიძებნა.');
	}
	$d = $draft['DATA'];
	$old = (array)($d['old'] ?? []);
	$new = (array)($d['new'] ?? []);
	$calc = (array)($d['calc'] ?? []);
	$terms = (array)($d['terms'] ?? []);
	$snap = ['client' => (string)($d['client'] ?? '')];
	$p = $old;

	// კლიენტ(ებ)ი = დილის კონტაქტები
	$contactIds = \Bitrix\Crm\Binding\DealContactTable::getDealContactIDs($docDealId);
	if (!$contactIds && $docDealId !== $saleId)
	{
		$contactIds = \Bitrix\Crm\Binding\DealContactTable::getDealContactIDs($saleId);
	}
	$contacts = [];
	foreach ($contactIds as $cid)
	{
		$info = cc_contactInfo($cid);
		if ($info)
		{
			$contacts[] = $info;
		}
	}
	$combine = function (array $list) {
		$out = [];
		foreach ($list as $info)
		{
			foreach ($info as $k => $v)
			{
				if (is_array($v))
				{
					continue;
				}
				$out[$k] = isset($out[$k]) ? $out[$k] . ',' . $v : $v;
			}
		}

		return $out;
	};
	$currentArr = $combine($contacts);
	$companyArr = (int)$dealRow['COMPANY_ID'] > 0 ? cc_companyInfo($dealRow['COMPANY_ID']) : [];

	$vars = [];
	$add = function ($name, $value, $type = null) use (&$vars) {
		$row = ['VarName' => $name, 'VarValue' => $value];
		if ($type)
		{
			$row['VarType'] = $type;
		}
		$vars[] = $row;
	};
	$addArr = function (array $arr, $suffix) use ($add) {
		foreach ($arr as $k => $v)
		{
			if (!is_array($v))
			{
				$add('$' . $k . $suffix . '$', $v ?? '');
			}
		}
	};

	foreach ($dealRow as $k => $v)
	{
		if (!is_array($v))
		{
			$add('$' . $k . '$', $v === null ? '' : (string)$v);
		}
	}
	$project = (string)($dealRow[ContractCancel::UF_PROJECT] ?? '') ?: (string)($p['project'] ?? '');
	if ($project !== '')
	{
		foreach (cc_iblockElements(['IBLOCK_ID' => 47, 'PROPERTY_PROJECT_NAME' => $project]) as $code)
		{
			$add('$' . $code['NAME'] . '$', htmlspecialchars_decode($code['TEXT'] ?? ''));
		}
	}
	$addArr($currentArr, '_USER');
	if (count($contacts) > 1)
	{
		foreach ($contacts as $i => $info)
		{
			$addArr($info, '_USER_' . ($i + 1));
		}
	}
	$addArr($companyArr, '_COM');

	$num = function ($v) {
		return (float)$v > 0 ? ContractCancel::numStr($v) : '';
	};
	$m = function ($v) {
		return number_format((float)$v, 2, '.', ',');
	};
	$exVars = [
		'EXCHANGE_OLD_PROPERTY' => ContractCancel::propertyText($old),
		'EXCHANGE_NEW_PROPERTY' => ContractCancel::propertyText($new),
		'EXCHANGE_CLIENT' => $snap['client'],
		'EXCHANGE_REASON' => (string)$draft['REASON'],
		'EXCHANGE_COMMENT' => (string)$draft['COMMENT'],
		'EXCHANGE_OLD_PRICE' => $m($calc['oldPrice'] ?? 0),
		'EXCHANGE_NEW_PRICE' => $m($calc['newPrice'] ?? 0),
		'EXCHANGE_NEW_LIST_PRICE' => $m($calc['newList'] ?? 0),
		'EXCHANGE_PRICE_DIFF' => PropertyExchange::signedMoney($calc['priceDiff'] ?? 0),
		'EXCHANGE_AREA_DIFF' => PropertyExchange::signedNum($calc['areaDiff'] ?? 0),
		'EXCHANGE_OLD_KVM' => $m($calc['oldKvm'] ?? 0),
		'EXCHANGE_NEW_KVM' => $m($calc['newKvm'] ?? 0),
		'EXCHANGE_PAID' => $m($calc['paid'] ?? 0),
		'EXCHANGE_CLIENT_PAYS' => $m($calc['clientPays'] ?? 0),
		'EXCHANGE_TERMS' => PropertyExchange::newTermsText($terms),
		'EXCHANGE_CURRENT_TERMS' => (string)$draft['CURRENT_TERMS'],
		'EXCHANGE_CONTRACT_DATE' => (string)($old['contractDate'] ?? ''),
	];
	foreach (['OLD' => $old, 'NEW' => $new] as $pre => $x)
	{
		$exVars['EXCHANGE_' . $pre . '_PROJECT'] = (string)($x['project'] ?? '');
		$exVars['EXCHANGE_' . $pre . '_BLOCK'] = (string)($x['block'] ?? '');
		$exVars['EXCHANGE_' . $pre . '_FLOOR'] = (string)($x['floor'] ?? '');
		$exVars['EXCHANGE_' . $pre . '_NUMBER'] = (string)($x['number'] ?? '');
		$exVars['EXCHANGE_' . $pre . '_TYPE'] = (string)($x['productType'] ?? '');
		foreach (['AREA' => 'totalArea', 'LIVING_AREA' => 'livingArea', 'BALCONY_AREA' => 'balconyArea'] as $k => $f)
		{
			$exVars['EXCHANGE_' . $pre . '_' . $k] = (float)($x[$f] ?? 0) > 0 ? ContractCancel::numStr($x[$f]) : '';
		}
	}
	foreach ($exVars as $k => $v)
	{
		$add('$' . $k . '$', (string)$v);
	}
	$add('$TODAY_DATE$', date('d/m/Y'));

	// გრაფიკი (IBlock 22) და პროდუქტები: After Sales დილზე, თუ არ არის - გაყიდულ დილზე
	$scheduleRows = cc_iblockElements(['IBLOCK_ID' => 22, 'PROPERTY_DEAL' => $docDealId]);
	if (!$scheduleRows && $saleId > 0 && $saleId !== $docDealId)
	{
		$scheduleRows = cc_iblockElements(['IBLOCK_ID' => 22, 'PROPERTY_DEAL' => $saleId]);
	}
	usort($scheduleRows, function ($a, $b) {
		$da = \DateTime::createFromFormat('d/m/Y', $a['TARIGI'] ?? '');
		$db = \DateTime::createFromFormat('d/m/Y', $b['TARIGI'] ?? '');
		if (!$da || !$db)
		{
			return $da ? -1 : ($db ? 1 : 0);
		}

		return $da <=> $db;
	});
	$schedule = [];
	foreach ($scheduleRows as $row)
	{
		$schedule[] = ['payment' => $row['PLAN_TYPE'] ?? '', 'date' => $row['TARIGI'] ?? '', 'amount' => (float)explode('|', $row['TANXA'] ?? '')[0]];
	}
	$total = (float)$dealRow['OPPORTUNITY'] ?: (float)($old['contractPrice'] ?? 0);
	$add('grapik_geo', $schedule ? cc_scheduleTable($schedule, $total, 'GEO') : '', 'T');
	$add('grapik_eng', $schedule ? cc_scheduleTable($schedule, $total, 'ENG') : '', 'T');
	$add('grapik_rus', $schedule ? cc_scheduleTable($schedule, $total, 'RUS') : '', 'T');
	$productsDealId = \CCrmDeal::LoadProductRows($docDealId) ? $docDealId : $saleId;
	$add('products_geo', cc_productsTable($productsDealId, true), 'T');
	$add('products_eng', cc_productsTable($productsDealId, false), 'T');

	// შაბლონი Disk-იდან
	$path = $_SERVER['DOCUMENT_ROOT'] . \CFile::GetPath((int)$template['FILE_ID']);
	$fileData = $path !== '' && is_file($path) ? file_get_contents($path) : '';
	if (strlen($fileData) < 100)
	{
		throw new \RuntimeException('შაბლონის ფაილი ვერ ჩაიტვირთა.');
	}
	$generated = cc_generateDocument($fileData, $vars, $asPdf);

	$ext = $asPdf ? 'pdf' : 'docx';
	$name = trim($template['display_name']) . ' - ' . ($snap['client'] !== '' ? $snap['client'] : ('დილი ' . $saleId)) . '.' . $ext;
	$name = preg_replace('/[\\\\\/:*?"<>|]+/u', ' ', $name);
	$fileId = (int)\CFile::SaveFile([
		'name' => $name,
		'type' => $asPdf ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'content' => $generated,
		'MODULE_ID' => 'crm',
	], 'property_exchange');
	if ($fileId <= 0)
	{
		throw new \RuntimeException('დაგენერირებული ფაილი ვერ შეინახა.');
	}
	PropertyExchange::rememberDoc($saleId, $fileId, $name);

	// გენერაციის ლოგი (IBlock 53), როგორც დოკუმენტების გენერატორში
	try
	{
		cc_addIblockElement(['IBLOCK_ID' => 53, 'NAME' => 'გენერაცია', 'ACTIVE' => 'Y'], [
			'DATE_CREATION' => date('d/m/Y H:i:s'),
			'DOC_NAME' => $template['display_name'],
			'USER' => $userId,
			'DEAL' => $docDealId,
			'CLIENT' => $currentArr['ID'] ?? '',
		]);
	}
	catch (\Throwable $e)
	{
	}
	PropertyExchange::log('exchange doc: deal ' . $saleId . ' template ' . $docId . ' -> file ' . $fileId . ' by ' . $userId);

	$send([
		'ok' => true,
		'fileId' => $fileId,
		'name' => $name,
		'downloadUrl' => PropertyExchange::PAGES . '/docgen.php?action=download&dealId=' . $dealId . '&fileId=' . $fileId . '&sessid=' . bitrix_sessid(),
	]);
}
catch (\Throwable $e)
{
	PropertyExchange::log('exchange doc error (deal ' . $saleId . '): ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
	$send(['ok' => false, 'error' => 'დოკუმენტის გენერაციის შეცდომა: ' . $e->getMessage()], 500);
}