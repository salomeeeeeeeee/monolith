<?php
/**
 * კლიენტის ცვლილება — ეტაპი 2: დოკუმენტის გენერაცია (შაბლონი: Disk ფაილი OwnerChange::DOC_ID).
 *  POST action=generate (dealId, docId, type=pdf|docx, sessid) -> JSON {ok, fileId, name, downloadUrl}
 *       ფაილი ინახება (b_file), რომ ეტაპ 3-ში ბიზნეს-პროცესს გადაეცეს.
 *  GET  action=download (dealId, fileId, sessid) -> ფაილის ჩამოტვირთვა (მხოლოდ ამ სესიაში დაგენერირებული).
 * ცვლადები შაბლონში — როგორც დოკუმენტების გენერატორში, + ახალი კლიენტის ცვლადები (_NEW_CON, $NEW_CLIENT_...$).
 */
define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_CHECK', true);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');
require_once __DIR__ . '/lib_docgen.php';

use Bitrix\Main\Loader;

global $USER, $DB;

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
if (!class_exists('OwnerChange') || !Loader::includeModule('crm') || !Loader::includeModule('iblock'))
{
	$send(['ok' => false, 'error' => 'კლიენტის ცვლილების მოდული არ არის ჩართული.'], 500);
}

$userId = (int)$USER->GetID();
$action = (string)($_REQUEST['action'] ?? '');
$dealId = (int)($_REQUEST['dealId'] ?? 0);

$ctx = OwnerChange::clientContext($dealId);
if ($ctx['error'] !== '')
{
	$send(['ok' => false, 'error' => $ctx['error']], 400);
}
if (!OwnerChange::canUse($userId, $ctx))
{
	$send(['ok' => false, 'error' => 'უფლება არ გაქვთ.'], 403);
}

// ---------------------------------------------------------------- ჩამოტვირთვა
if ($action === 'download')
{
	$fileId = (int)($_GET['fileId'] ?? 0);
	$state = OwnerChange::sessionState($dealId);
	if (!OwnerChange::docAllowed($dealId, $fileId))
	{
		$send(['ok' => false, 'error' => 'ფაილი ვერ მოიძებნა.'], 404);
	}
	$file = \CFile::GetFileArray($fileId);
	$path = $file ? $_SERVER['DOCUMENT_ROOT'] . \CFile::GetPath($fileId) : '';
	if (!$file || !is_file($path))
	{
		$send(['ok' => false, 'error' => 'ფაილი ვერ მოიძებნა.'], 404);
	}
	$name = $state['docs'][$fileId] ?? $file['ORIGINAL_NAME'];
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
foreach (OwnerChange::docTemplates($ctx) as $t)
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

$state = OwnerChange::sessionState($dealId);
$newContactId = (int)($state['contactId'] ?? 0);
$newData = (array)($state['data'] ?? []);

try
{
	$dealRow = \CCrmDeal::GetList(['ID' => 'ASC'], ['ID' => $dealId, 'CHECK_PERMISSIONS' => 'N'], [])->Fetch();
	if (!$dealRow)
	{
		throw new \RuntimeException('დილი ვერ მოიძებნა.');
	}
	$saleId = (int)$ctx['saleId'];

	// მიმდინარე (ძველი) კლიენტ(ებ)ი = დილის კონტაქტები
	$contactIds = \Bitrix\Crm\Binding\DealContactTable::getDealContactIDs($dealId);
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
	$newArr = $newContactId > 0 ? cc_contactInfo($newContactId) : [];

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

	// დილის ველები: $FIELD$
	foreach ($dealRow as $k => $v)
	{
		if (!is_array($v))
		{
			$add('$' . $k . '$', $v === null ? '' : (string)$v);
		}
	}
	// პროექტის კოდები (IBlock 47)
	$project = (string)($dealRow[OwnerChange::UF_PROJECT] ?? '') ?: (string)$ctx['property']['project'];
	if ($project !== '')
	{
		foreach (cc_iblockElements(['IBLOCK_ID' => 47, 'PROPERTY_PROJECT_NAME' => $project]) as $code)
		{
			$add('$' . $code['NAME'] . '$', htmlspecialchars_decode($code['TEXT'] ?? ''));
		}
	}
	// მიმდინარე კლიენტი: _USER, _USER_1.. და _OLD_CON (ძველი კლიენტი); კომპანია: _COM
	$addArr($currentArr, '_USER');
	$addArr($currentArr, '_OLD_CON');
	if (count($contacts) > 1)
	{
		foreach ($contacts as $i => $info)
		{
			$addArr($info, '_USER_' . ($i + 1));
		}
	}
	$addArr($companyArr, '_COM');
	// ახალი კლიენტი: კონტაქტის ველები _NEW_CON + ეტაპ 1-ში შეყვანილი მონაცემები $NEW_CLIENT_...$
	$addArr($newArr, '_NEW_CON');
	$newClientVars = [
		'NEW_CLIENT_NAME' => $newData['fullName'] ?? ($ctx['savedName'] ?? ''),
		'NEW_CLIENT_FIRST_NAME' => $newData['name'] ?? '',
		'NEW_CLIENT_LAST_NAME' => $newData['lastName'] ?? '',
		'NEW_CLIENT_PID' => $newData['pid'] ?? '',
		'NEW_CLIENT_PASSPORT' => $newData['passport'] ?? '',
		'NEW_CLIENT_PHONE' => $newData['phone'] ?? '',
		'NEW_CLIENT_EMAIL' => $newData['email'] ?? '',
		'NEW_CLIENT_BIRTHDATE' => $newData['birthdate'] ?? '',
		'NEW_CLIENT_LEGAL_ADDRESS' => $newData['legalAddress'] ?? '',
		'NEW_CLIENT_ACTUAL_ADDRESS' => $newData['actualAddress'] ?? '',
	];
	foreach ($newClientVars as $k => $v)
	{
		$add('$' . $k . '$', (string)$v);
	}
	$add('$TODAY_DATE$', date('d/m/Y'));

	// გრაფიკი (IBlock 22) და პროდუქტები: After Sales დილზე, თუ არ არის — გაყიდულ დილზე
	$scheduleDealId = $dealId;
	$scheduleRows = cc_iblockElements(['IBLOCK_ID' => 22, 'PROPERTY_DEAL' => $dealId]);
	if (!$scheduleRows && $saleId > 0)
	{
		$scheduleRows = cc_iblockElements(['IBLOCK_ID' => 22, 'PROPERTY_DEAL' => $saleId]);
		$scheduleDealId = $saleId;
	}
	usort($scheduleRows, function ($a, $b) {
		$da = \DateTime::createFromFormat('d/m/Y', $a['TARIGI'] ?? '');
		$db = \DateTime::createFromFormat('d/m/Y', $b['TARIGI'] ?? '');
		if (!$da && !$db)
		{
			return 0;
		}
		if (!$da)
		{
			return 1;
		}
		if (!$db)
		{
			return -1;
		}

		return $da <=> $db;
	});
	$schedule = [];
	foreach ($scheduleRows as $row)
	{
		$schedule[] = ['payment' => $row['PLAN_TYPE'] ?? '', 'date' => $row['TARIGI'] ?? '', 'amount' => (float)explode('|', $row['TANXA'] ?? '')[0]];
	}
	$total = (float)$dealRow['OPPORTUNITY'];
	if ($total <= 0 && $saleId > 0)
	{
		$saleRow = \CCrmDeal::GetList([], ['ID' => $saleId, 'CHECK_PERMISSIONS' => 'N'], ['ID', 'OPPORTUNITY'])->Fetch();
		$total = (float)($saleRow['OPPORTUNITY'] ?? 0);
	}
	$first = $schedule ? (float)$schedule[0]['amount'] : 0;
	$last = $schedule ? (float)end($schedule)['amount'] : 0;
	$add('$FIRST_PAYMENT$', $schedule ? number_format($first, 2, '.', ',') : '');
	$add('$FIRST_PAYMENT_DATE$', $schedule ? $schedule[0]['date'] : '');
	$add('$LAST_PAYMENT$', $schedule ? number_format($last, 2, '.', ',') : '');
	$add('$LAST_PAYMENT_DATE$', $schedule ? end($schedule)['date'] : '');
	$add('$PAYMENT_DIFFERENCE$', number_format($total - $last - $first, 2, '.', ','));
	$add('grapik_geo', $schedule ? cc_scheduleTable($schedule, $total, 'GEO') : '', 'T');
	$add('grapik_eng', $schedule ? cc_scheduleTable($schedule, $total, 'ENG') : '', 'T');
	$add('grapik_rus', $schedule ? cc_scheduleTable($schedule, $total, 'RUS') : '', 'T');
	$productsDealId = \CCrmDeal::LoadProductRows($dealId) ? $dealId : ($saleId ?: $dealId);
	$add('products_geo', cc_productsTable($productsDealId, true), 'T');
	$add('products_eng', cc_productsTable($productsDealId, false), 'T');

	// შაბლონის ფაილი Disk-იდან
	$path = $_SERVER['DOCUMENT_ROOT'] . \CFile::GetPath((int)$template['FILE_ID']);
	$fileData = $path !== '' && is_file($path) ? file_get_contents($path) : '';
	if (strlen($fileData) < 100)
	{
		throw new \RuntimeException('შაბლონის ფაილი ვერ ჩაიტვირთა.');
	}

	$generated = cc_generateDocument($fileData, $vars, $asPdf);

	// შენახვა (ეტაპ 3-ში BP-ს გადაეცემა)
	$ext = $asPdf ? 'pdf' : 'docx';
	$name = trim($template['display_name']) . ' - ' . ($newData['fullName'] ?? $ctx['savedName']) . '.' . $ext;
	$name = preg_replace('/[\\\\\/:*?"<>|]+/u', ' ', $name);
	$fileId = (int)\CFile::SaveFile([
		'name' => $name,
		'type' => $asPdf ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'content' => $generated,
		'MODULE_ID' => 'crm',
	], 'client_change');
	if ($fileId <= 0)
	{
		throw new \RuntimeException('დაგენერირებული ფაილი ვერ შეინახა.');
	}
	OwnerChange::rememberDoc($dealId, $fileId, $name);

	// გენერაციის ლოგი (IBlock 53), როგორც დოკუმენტების გენერატორში
	try
	{
		cc_addIblockElement(['IBLOCK_ID' => 53, 'NAME' => 'გენერაცია', 'ACTIVE' => 'Y'], [
			'DATE_CREATION' => date('d/m/Y H:i:s'),
			'DOC_NAME' => $template['display_name'],
			'USER' => $userId,
			'DEAL' => $dealId,
			'CLIENT' => $newContactId ?: ($currentArr['ID'] ?? ''),
		]);
	}
	catch (\Throwable $e)
	{
	}
	OwnerChange::log('client change doc: deal ' . $dealId . ' template ' . $docId . ' -> file ' . $fileId . ' by ' . $userId);

	$send([
		'ok' => true,
		'fileId' => $fileId,
		'name' => $name,
		'downloadUrl' => '/custom/ownerchange/docgen.php?action=download&dealId=' . $dealId . '&fileId=' . $fileId . '&sessid=' . bitrix_sessid(),
	]);
}
catch (\Throwable $e)
{
	OwnerChange::log('client change doc error (deal ' . $dealId . '): ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
	$send(['ok' => false, 'error' => 'დოკუმენტის გენერაციის შეცდომა: ' . $e->getMessage()], 500);
}