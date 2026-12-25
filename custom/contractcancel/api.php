<?php
/**
 * ხელშეკრულების გაუქმება - AJAX (index.php): action=save_draft (dealId, reason, clientComment) - ეტაპი 1;
 *   action=submit_signed (dealId, signed=ფაილი, confirmSigned=Y) - ეტაპი 3, BP-ის გაშვება. ეტაპი 2 - docgen.php.
 * ლოგიკა: local/php_interface/contract_cancel.php (ContractCancel).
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
if (!class_exists('ContractCancel'))
{
	$send(['ok' => false, 'error' => 'ხელშეკრულების გაუქმების მოდული არ არის ჩართული.'], 500);
}

$userId = (int)$USER->GetID();
$dealId = (int)($_POST['dealId'] ?? 0);
$action = (string)($_POST['action'] ?? '');

try
{
	// ეტაპი 1: მოთხოვნა -> „მომზადება" (BP ჯერ არ ეშვება)
	if ($action === 'save_draft')
	{
		$send(ContractCancel::saveDraft($dealId, $userId, [
			'reason' => (string)($_POST['reason'] ?? ''),
			'clientComment' => (string)($_POST['clientComment'] ?? ''),
			'penaltyMode' => (string)($_POST['penaltyMode'] ?? ''),
			'penaltyAmount' => (string)($_POST['penaltyAmount'] ?? ''),
			'penaltyPercent' => (string)($_POST['penaltyPercent'] ?? ''),
		]));
	}
	// ეტაპი 3: ხელმოწერილი დოკუმენტი + BP
	if ($action === 'submit_signed')
	{
		$result = ContractCancel::submitSigned($dealId, $userId, (array)($_FILES['signed'] ?? []), ($_POST['confirmSigned'] ?? '') === 'Y');
		if (!empty($result['ok']) && $result['id'])
		{
			$result['viewUrl'] = ContractCancel::PAGES . '/view.php?id=' . (int)$result['id'];
		}
		$send($result);
	}
}
catch (\Throwable $e)
{
	ContractCancel::log('api ' . $action . ' error: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
	$send(['ok' => false, 'error' => 'შეცდომა: ' . $e->getMessage()], 500);
}

$send(['ok' => false, 'error' => 'უცნობი მოქმედება.'], 400);