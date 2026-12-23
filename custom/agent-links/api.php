<?php
/**
 * აგენტის პირადი ლინკების მართვის მოქმედებები (მხოლოდ ადმინი). index.php აგზავნის JSON-ს: {action, ...}.
 *   generate {key}          ახალი ლინკი და პაროლი სააგენტოსთვის
 *   generateAll             ლინკი ყველა აქტიურ სააგენტოს, რომელსაც ჯერ არ აქვს
 *   password {id}           ახალი პაროლი (ძველი შესვლები უქმდება)
 *   toggle {id, active}     ლინკის ჩართვა / გათიშვა
 *   delete {id}             ლინკის წაშლა
 * მიმდინარე პაროლი მართვის გვერდზეც ჩანს (ცხრილში და ღილაკით "ლინკი და პაროლი").
 */
define('NO_KEEP_STATISTIC', 'Y');
define('NO_AGENT_STATISTIC', 'Y');
define('NO_AGENT_CHECK', true);
define('DisableEventsCheck', true);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');
require_once __DIR__ . '/lib.php';

function agentLinksApiRespond(array $payload, $httpCode = 200)
{
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function agentLinksApiError($message, $httpCode = 400)
{
    agentLinksApiRespond(['ok' => false, 'error' => $message], $httpCode);
}

function agentLinksApiFullUrl($token)
{
    return agentLinksBaseUrl() . agentLinksUrl($token);
}

global $USER;
if (!is_object($USER) || !$USER->IsAuthorized() || !$USER->IsAdmin()) {
    agentLinksApiError('წვდომა არ გაქვთ', 403);
}
if (!check_bitrix_sessid()) {
    agentLinksApiError('სესია ამოიწურა - გადატვირთეთ გვერდი', 401);
}

$input = json_decode((string)file_get_contents('php://input'), true);
$action = is_array($input) ? (string)($input['action'] ?? '') : '';
$id = is_array($input) ? (int)($input['id'] ?? 0) : 0;

if ($action === 'generate') {
    $result = agentLinksCreate((string)($input['key'] ?? ''), (int)$USER->GetID());
    if (isset($result['error'])) {
        agentLinksApiError($result['error']);
    }
    agentLinksApiRespond(['ok' => true, 'items' => [[
        'name'     => $result['link']['AGENCY_NAME'],
        'url'      => agentLinksApiFullUrl($result['link']['TOKEN']),
        'password' => $result['password'],
    ]]]);
}

if ($action === 'generateAll') {
    $links = agentLinksAll();
    $items = [];
    $errors = [];
    foreach (agentLinksRegistry() as $key => $agency) {
        if ($agency['ACTIVE_ROWS'] <= 0 || isset($links[$key])) {
            continue;
        }
        $result = agentLinksCreate((string)$key, (int)$USER->GetID());
        if (isset($result['error'])) {
            $errors[] = $agency['NAME'] . ': ' . $result['error'];
            continue;
        }
        $items[] = [
            'name'     => $result['link']['AGENCY_NAME'],
            'url'      => agentLinksApiFullUrl($result['link']['TOKEN']),
            'password' => $result['password'],
        ];
    }
    agentLinksApiRespond(['ok' => true, 'items' => $items, 'errors' => $errors]);
}

$link = $id > 0 ? agentLinksById($id) : null;
if (!$link) {
    agentLinksApiError($action === '' ? 'მოქმედება მითითებული არ არის' : 'ლინკი ვერ მოიძებნა', 404);
}

if ($action === 'password') {
    $password = agentLinksResetPassword($id, (int)$USER->GetID());
    if ($password === '') {
        agentLinksApiError('პაროლი ვერ შეიცვალა', 500);
    }
    agentLinksApiRespond(['ok' => true, 'items' => [[
        'name'     => $link['AGENCY_NAME'],
        'url'      => agentLinksApiFullUrl($link['TOKEN']),
        'password' => $password,
    ]]]);
}

if ($action === 'toggle') {
    if (!agentLinksSetActive($id, ($input['active'] ?? '') === 'Y')) {
        agentLinksApiError('ვერ შეინახა', 500);
    }
    agentLinksApiRespond(['ok' => true]);
}

if ($action === 'delete') {
    if (!agentLinksDelete($id)) {
        agentLinksApiError('ვერ წაიშალა', 500);
    }
    agentLinksApiRespond(['ok' => true]);
}

agentLinksApiError('მოქმედება დაშვებული არ არის: ' . $action);
