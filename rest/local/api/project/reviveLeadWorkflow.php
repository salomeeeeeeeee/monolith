<?php
/**
 * ლიდის გაცოცხლება:
 *   1) თუ პასუხისმგებელი პირი შეიცვალა — ვინახავთ დილზე
 *   2) ვუშვებთ ბიზნეს-პროცესს #112
 *
 * მდებარეობა: /rest/local/api/projects/reviveLeadWorkflow.php
 */
define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_CHECK', true);

ob_start();
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');

use Bitrix\Main\Loader;

const REVIVE_LEAD_WORKFLOW_TEMPLATE_ID = 112;
const REVIVE_LEAD_STAGE_ID             = 'UC_QFL99J';
const REVIVE_LEAD_ALLOWED_USERS        = [3, 9]; // იგივე სია უნდა იყოს toolbar-ის template.php-ში

function reviveLeadRespond($status, $message = '', $extra = [])
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array_merge(['status' => $status, 'message' => $message], $extra), JSON_UNESCAPED_UNICODE);
    die();
}

function reviveLeadGetDeal($dealId)
{
    $res = CCrmDeal::GetList(
        [],
        ['ID' => $dealId, 'CHECK_PERMISSIONS' => 'N'],
        ['ID', 'STAGE_ID', 'ASSIGNED_BY_ID']
    );
    return $res ? $res->Fetch() : false;
}

global $USER;

// ── შემოწმებები ──
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reviveLeadRespond('error', 'არასწორი მოთხოვნა');
}
if (!is_object($USER) || !$USER->IsAuthorized()) {
    reviveLeadRespond('error', 'ავტორიზაცია საჭიროა');
}
if (!check_bitrix_sessid()) {
    reviveLeadRespond('error', 'სესიის ვადა ამოიწურა, განაახლეთ გვერდი');
}

$currentUserId = (int)$USER->GetID();
if (!in_array($currentUserId, REVIVE_LEAD_ALLOWED_USERS, true)) {
    reviveLeadRespond('error', 'თქვენ არ გაქვთ ამ მოქმედების უფლება');
}
if (!Loader::includeModule('crm') || !Loader::includeModule('bizproc')) {
    reviveLeadRespond('error', 'CRM ან ბიზნეს-პროცესების მოდული ვერ ჩაიტვირთა');
}

$dealId        = (int)($_POST['deal_id'] ?? 0);
$responsibleId = (int)($_POST['responsible_id'] ?? 0);

if ($dealId <= 0) {
    reviveLeadRespond('error', 'დილის ID არასწორია');
}
if ($responsibleId <= 0) {
    reviveLeadRespond('error', 'გთხოვთ აირჩიოთ პასუხისმგებელი პირი');
}

$deal = reviveLeadGetDeal($dealId);
if (!$deal) {
    reviveLeadRespond('error', 'დილი ვერ მოიძებნა');
}
if ($deal['STAGE_ID'] !== REVIVE_LEAD_STAGE_ID) {
    reviveLeadRespond('error', 'დილი უკვე სხვა ეტაპზეა, განაახლეთ გვერდი');
}

// ── 1. პასუხისმგებელი პირი (მხოლოდ თუ შეიცვალა) ──
$responsibleChanged = ((int)$deal['ASSIGNED_BY_ID'] !== $responsibleId);

if ($responsibleChanged) {
    $newUser = CUser::GetByID($responsibleId)->Fetch();
    if (!$newUser || $newUser['ACTIVE'] !== 'Y') {
        reviveLeadRespond('error', 'არჩეული თანამშრომელი ვერ მოიძებნა ან არააქტიურია');
    }

    $dealEntity = new CCrmDeal(false);
    $fields     = ['ASSIGNED_BY_ID' => $responsibleId];
    $updated    = $dealEntity->Update($dealId, $fields, true, true, [
        'CURRENT_USER'             => $currentUserId,
        'REGISTER_SONET_EVENT'     => true,
        // სხვა სავალდებულო ველების სიცარიელემ არ უნდა დაბლოკოს პასუხისმგებლის შეცვლა
        'DISABLE_USER_FIELD_CHECK' => true,
    ]);

    $saved = reviveLeadGetDeal($dealId);
    if (!$updated || !$saved || (int)$saved['ASSIGNED_BY_ID'] !== $responsibleId) {
        $details = trim(strip_tags((string)$dealEntity->LAST_ERROR));
        reviveLeadRespond(
            'error',
            'პასუხისმგებელი პირი ვერ შეიცვალა, პროცესი არ გაეშვა' . ($details !== '' ? ': ' . $details : '')
        );
    }
}

// ── 2. ბიზნეს-პროცესი #112 ──
$errors     = [];
$messages   = [];
$workflowId = null;

try {
    $workflowId = CBPDocument::StartWorkflow(
        REVIVE_LEAD_WORKFLOW_TEMPLATE_ID,
        ['crm', 'CCrmDocumentDeal', 'DEAL_' . $dealId],
        [CBPDocument::PARAM_TAGRET_USER => 'user_' . $currentUserId],
        $errors
    );
} catch (\Throwable $e) {
    $messages[] = $e->getMessage();
}

foreach ((array)$errors as $err) {
    $messages[] = is_array($err) ? (string)($err['message'] ?? '') : (string)$err;
}

if (!empty($messages) || !$workflowId) {
    $details = implode('; ', array_filter($messages));
    reviveLeadRespond(
        'error',
        ($responsibleChanged ? 'პასუხისმგებელი პირი შეიცვალა, მაგრამ პროცესი ვერ გაეშვა' : 'პროცესი ვერ გაეშვა')
            . ($details !== '' ? ': ' . $details : '')
    );
}

reviveLeadRespond('success', 'პროცესი გაეშვა', ['workflow_id' => $workflowId]);