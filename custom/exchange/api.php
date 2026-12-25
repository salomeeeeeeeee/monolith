<?php
/**
 * ქონების გადაცვლა - AJAX (index.php ფორმიდან):
 *   products     - თავისუფალი პროდუქტები (ახალი ქონების ასარჩევად)
 *   calc         - მოგება / წაგების გამოთვლა (dealId, newProductId, newPrice, oldCurrentPrice)
 *   save_draft   - ეტაპი 1: მოთხოვნა -> „მომზადება" (+ termsType, termsMonths, termsText, reason, comment), BP ჯერ არ ეშვება
 *   submit_signed - ეტაპი 3: ხელმოწერილი დოკუმენტი (signed, confirmSigned=Y) -> I ეტაპი + BP. ეტაპი 2 - docgen.php
 * ლოგიკა: local/php_interface/property_exchange.php (PropertyExchange).
 */
define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_CHECK', true);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');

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
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !check_bitrix_sessid())
{
	$send(['ok' => false, 'error' => 'სესია ამოიწურა - განაახლეთ გვერდი.'], 400);
}
if (!class_exists('PropertyExchange') || !class_exists('ContractCancel'))
{
	$send(['ok' => false, 'error' => 'გადაცვლის მოდული არ არის ჩართული.'], 500);
}

$userId = (int)$USER->GetID();
$dealId = (int)($_POST['dealId'] ?? 0);
$action = (string)($_POST['action'] ?? '');
$input = [
	'newProductId' => (int)($_POST['newProductId'] ?? 0),
	'newPrice' => (string)($_POST['newPrice'] ?? ''),
	'oldCurrentPrice' => (string)($_POST['oldCurrentPrice'] ?? ''),
	'termsType' => (string)($_POST['termsType'] ?? ''),
	'termsMonths' => (string)($_POST['termsMonths'] ?? ''),
	'termsText' => (string)($_POST['termsText'] ?? ''),
	'reason' => (string)($_POST['reason'] ?? ''),
	'comment' => (string)($_POST['comment'] ?? ''),
];

try
{
	if ($action === 'products' || $action === 'calc')
	{
		$ctx = PropertyExchange::context($dealId, true);
		if ($ctx['error'] !== '')
		{
			$send(['ok' => false, 'error' => $ctx['error']]);
		}
		if (PropertyExchange::mode($userId, $ctx) !== 'request')
		{
			$send(['ok' => false, 'error' => 'გადაცვლის დაწყების უფლება არ გაქვთ.'], 403);
		}
		if ($action === 'products')
		{
			$send(['ok' => true, 'items' => PropertyExchange::freeProducts()]);
		}
		$prep = PropertyExchange::prepare($dealId, $input);
		if ($prep['error'] !== '')
		{
			$send(['ok' => false, 'error' => $prep['error']]);
		}
		$send([
			'ok' => true,
			'calc' => $prep['calc'],
			'old' => $prep['old'] + ['text' => ContractCancel::propertyText($prep['old']), 'areaText' => ContractCancel::areaText($prep['old'])],
			'new' => $prep['new'] + ['text' => ContractCancel::propertyText($prep['new']), 'areaText' => ContractCancel::areaText($prep['new'])],
		]);
	}
	if ($action === 'save_draft')
	{
		$send(PropertyExchange::saveDraft($dealId, $userId, $input));
	}
	if ($action === 'submit_signed')
	{
		$result = PropertyExchange::submitSigned($dealId, $userId, (array)($_FILES['signed'] ?? []), ($_POST['confirmSigned'] ?? '') === 'Y');
		if (!empty($result['ok']) && $result['id'])
		{
			$result['viewUrl'] = PropertyExchange::PAGES . '/view.php?id=' . (int)$result['id'];
		}
		$send($result);
	}
}
catch (\Throwable $e)
{
	PropertyExchange::log('api ' . $action . ' error: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
	$send(['ok' => false, 'error' => 'შეცდომა: ' . $e->getMessage()], 500);
}

$send(['ok' => false, 'error' => 'უცნობი მოქმედება.'], 400);