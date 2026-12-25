<?php
/**
 * ხელშეკრულების გაუქმება — ეტაპი 2: დოკუმენტის გენერაცია (შაბლონი: Disk ფაილი ContractCancel::DOC_ID).
 *  POST action=generate (dealId, docId, type=pdf|docx, sessid) -> JSON {ok, fileId, name, downloadUrl}
 *       ფაილი ინახება (b_file) „მომზადების" ჩანაწერში; ამის შემდეგ ეტაპი 1 იბლოკება.
 *  GET  action=download (dealId, fileId, sessid) -> ფაილის ჩამოტვირთვა (მხოლოდ ამ პროცესის ფაილი).
 * ფუნქციები: /custom/ownerchange/lib_docgen.php (იგივე გენერატორი, რაც კლიენტის ცვლილებაში).
 *
 * ცვლადები შაბლონში:
 *  $<დილის ველი>$                    - დილის ველები (After Sales დილი, თუ არ არის - გაყიდული)
 *  $..._USER$, $..._USER_1$..        - კლიენტ(ებ)ი (დილის კონტაქტები); $..._COM$ - კომპანია
 *  პროექტის კოდები (IBlock 47), $TODAY_DATE$, grapik_geo/eng/rus, products_geo/eng
 *  $CANCEL_REASON$, $CANCEL_CLIENT_COMMENT$, $CANCEL_PENALTY$ (თანხა, 0.00 უჯარიმოდ), $CANCEL_PENALTY_TEXT$ (ჯარიმით - $X (Y%) / უჯარიმოდ), $CANCEL_PENALTY_PERCENT$ (%), $CANCEL_PROPERTY$, $CANCEL_CLIENT$,
 *  $CANCEL_CONTRACT_PRICE$, $CANCEL_CONTRACT_DATE$, $CANCEL_PAID$, $CANCEL_PAID_PRINCIPAL$, $CANCEL_PAID_INTEREST$,
 *  $CANCEL_PAID_MONTHS$, $CANCEL_SCHEDULE_TOTAL$, $CANCEL_REMAINING$, $CANCEL_OVERDUE$, $CANCEL_LAST_PAYMENT$,
 *  $CANCEL_TOTAL_AREA$, $CANCEL_LIVING_AREA$, $CANCEL_BALCONY_AREA$, $CANCEL_KVM_PRICE$,
 *  $CANCEL_PROJECT$, $CANCEL_BLOCK$, $CANCEL_FLOOR$, $CANCEL_NUMBER$, $CANCEL_PRODUCT_TYPE$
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
if (!class_exists('ContractCancel') || !Loader::includeModule('crm') || !Loader::includeModule('iblock'))
{
	$send(['ok' => false, 'error' => 'ხელშეკრულების გაუქმების მოდული არ არის ჩართული.'], 500);
}

$userId = (int)$USER->GetID();
$action = (string)($_REQUEST['action'] ?? '');
$dealId = (int)($_REQUEST['dealId'] ?? 0);

$ctx = ContractCancel::context($dealId, true);
$error = ContractCancel::createError($ctx, $userId);
if ($error !== '')
{
	$send(['ok' => false, 'error' => $error], 400);
}
$saleId = (int)$ctx['saleId'];

// ---------------------------------------------------------------- ჩამოტვირთვა
if ($action === 'download')
{
	$fileId = (int)($_GET['fileId'] ?? 0);
	$name = ContractCancel::docName($saleId, $fileId);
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
foreach (ContractCancel::docTemplates() as $t)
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

$state = ContractCancel::flowState($saleId);
if ($state['stage'] === '')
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
	$snap = ContractCancel::snapshot($ctx);
	$p = $snap['property'];
	$pay = $snap['payments'];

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
	$cancelVars = [
		'CANCEL_REASON' => $state['reason'],
		'CANCEL_CLIENT_COMMENT' => $state['clientComment'],
		'CANCEL_PENALTY' => $state['penalty'] > 0 ? number_format((float)$state['penalty'], 2, '.', ',') : '0.00',
		'CANCEL_PENALTY_TEXT' => ContractCancel::penaltyText($state['penalty'], $state['penaltyPercent']),
		'CANCEL_PENALTY_PERCENT' => $state['penaltyPercent'] > 0 ? rtrim(rtrim(number_format((float)$state['penaltyPercent'], 2, '.', ''), '0'), '.') : '0',
		'CANCEL_PROPERTY' => ContractCancel::propertyText($p),
		'CANCEL_CLIENT' => $snap['client'],
		'CANCEL_PRODUCT_TYPE' => $p['productType'] ?? '',
		'CANCEL_PROJECT' => $p['project'] ?? '',
		'CANCEL_BLOCK' => $p['block'] ?? '',
		'CANCEL_FLOOR' => $p['floor'] ?? '',
		'CANCEL_NUMBER' => $p['number'] ?? '',
		'CANCEL_TOTAL_AREA' => $num($p['totalArea'] ?? 0),
		'CANCEL_LIVING_AREA' => $num($p['livingArea'] ?? 0),
		'CANCEL_BALCONY_AREA' => $num($p['balconyArea'] ?? 0),
		'CANCEL_KVM_PRICE' => $num($p['kvmPrice'] ?? 0),
		'CANCEL_CONTRACT_PRICE' => number_format((float)($p['contractPrice'] ?? 0), 2, '.', ','),
		'CANCEL_CONTRACT_DATE' => $p['contractDate'] ?? '',
		'CANCEL_PAID' => number_format((float)$pay['paid'], 2, '.', ','),
		'CANCEL_PAID_PRINCIPAL' => number_format((float)$pay['paidPrincipal'], 2, '.', ','),
		'CANCEL_PAID_INTEREST' => number_format((float)$pay['paidInterest'], 2, '.', ','),
		'CANCEL_PAID_MONTHS' => (string)(int)$pay['months'],
		'CANCEL_SCHEDULE_TOTAL' => number_format((float)($pay['total'] ?? 0), 2, '.', ','),
		'CANCEL_REMAINING' => number_format((float)($pay['remaining'] ?? 0), 2, '.', ','),
		'CANCEL_OVERDUE' => number_format((float)($pay['overdue'] ?? 0), 2, '.', ','),
		'CANCEL_LAST_PAYMENT' => (string)($pay['lastPayment'] ?? ''),
	];
	foreach ($cancelVars as $k => $v)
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
	$total = (float)$dealRow['OPPORTUNITY'] ?: (float)($p['contractPrice'] ?? 0);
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
	], 'contract_cancel');
	if ($fileId <= 0)
	{
		throw new \RuntimeException('დაგენერირებული ფაილი ვერ შეინახა.');
	}
	ContractCancel::rememberDoc($saleId, $fileId, $name);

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
	ContractCancel::log('cancel doc: deal ' . $saleId . ' template ' . $docId . ' -> file ' . $fileId . ' by ' . $userId);

	$send([
		'ok' => true,
		'fileId' => $fileId,
		'name' => $name,
		'downloadUrl' => ContractCancel::PAGES . '/docgen.php?action=download&dealId=' . $dealId . '&fileId=' . $fileId . '&sessid=' . bitrix_sessid(),
	]);
}
catch (\Throwable $e)
{
	ContractCancel::log('cancel doc error (deal ' . $saleId . '): ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
	$send(['ok' => false, 'error' => 'დოკუმენტის გენერაციის შეცდომა: ' . $e->getMessage()], 500);
}