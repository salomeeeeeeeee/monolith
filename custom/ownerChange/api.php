<?php
/**
 * კლიენტის ცვლილება - AJAX (index.php):
 *  action=search      (q, dealId)                        - კონტაქტის ძებნა
 *  action=save_client (dealId, newContactId, c_*)        - ეტაპი 1: ახალი კლიენტი -> After Sales დილის ველებში
 *  action=start_bp    (dealId, fileId)                   - ეტაპი 3: ბიზნეს-პროცესი 113 (პარამეტრი ClientChangeDoc)
 * დოკუმენტის გენერაცია (ეტაპი 2): docgen.php. ლოგიკა: local/php_interface/owner_change.php (OwnerChange).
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
if (!class_exists('OwnerChange'))
{
	$send(['ok' => false, 'error' => 'კლიენტის ცვლილების მოდული არ არის ჩართული.'], 500);
}

$userId = (int)$USER->GetID();
$dealId = (int)($_POST['dealId'] ?? 0);
$action = (string)($_POST['action'] ?? '');

try
{
	if ($action === 'search')
	{
		$ctx = OwnerChange::clientContext($dealId);
		if ($ctx['error'] !== '' || !OwnerChange::canUse($userId, $ctx))
		{
			$send(['ok' => false, 'error' => $ctx['error'] ?: 'უფლება არ გაქვთ.'], 403);
		}
		$send(['ok' => true, 'items' => OwnerChange::search((string)($_POST['q'] ?? ''))]);
	}

	if ($action === 'save_client')
	{
		$contact = [];
		foreach (array_keys(OwnerChange::FIELDS) as $k)
		{
			$contact[$k] = (string)($_POST['c_' . $k] ?? '');
		}
		$send(OwnerChange::saveNewClient($dealId, $userId, [
			'newContactId' => (int)($_POST['newContactId'] ?? 0),
			'contact' => $contact,
		]));
	}

	if ($action === 'start_bp')
	{
		$send(OwnerChange::startClientWorkflow($dealId, $userId, (int)($_POST['fileId'] ?? 0)));
	}
}
catch (\Throwable $e)
{
	OwnerChange::log('api ' . $action . ' error: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
	$send(['ok' => false, 'error' => 'შეცდომა: ' . $e->getMessage()], 500);
}

$send(['ok' => false, 'error' => 'უცნობი მოქმედება.'], 400);