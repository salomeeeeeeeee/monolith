<?php
/**
 * აგენტების მოდულის REST proxy: index.php-ის bitrixCall() აქ აგზავნის {method, params}-ს,
 * აქედან კი მოთხოვნა webhook-ზე მიდის. პასუხი უცვლელად ბრუნდება ({result} ან {error, error_description}).
 */
define('NO_KEEP_STATISTIC', 'Y');
define('NO_AGENT_STATISTIC', 'Y');
define('NO_AGENT_CHECK', true);
define('DisableEventsCheck', true);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');
require_once __DIR__ . '/config.php';

use Bitrix\Crm\DealTable;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\UserTable;
use Bitrix\Main\Web\HttpClient;

// მხოლოდ ის მეთოდები, რასაც მოდული იძახებს
const AGENTS_MODULE_METHODS = [
    'lists.field.get',
    'lists.element.get',
    'lists.element.add',
    'lists.element.update',
    'lists.element.delete',
    'crm.deal.list',
    'crm.deal.update',
    'crm.deal.userfield.list',
    'crm.deal.userfield.add',
    'crm.contact.list',
    'crm.company.list',
];
// წაშლის ღილაკი მოდულში მხოლოდ ადმინს უჩანს
const AGENTS_MODULE_ADMIN_METHODS = ['lists.element.delete'];
// სიები: 24 სააგენტოები (წერაც), 23 გადახდები და 25 აგენტზე გადახდილი საკომისიო (მხოლოდ კითხვა)
const AGENTS_MODULE_READ_IBLOCKS  = [23, 24, 25];
const AGENTS_MODULE_WRITE_IBLOCKS = [24];
// პროექტების სია ყველა მომხმარებლისთვის საერთოა და b_option-ში ინახება (ადრე თითო ბრაუზრის localStorage-ში იყო)
const AGENTS_MODULE_PROJECTS_OPTION = 'agents_module_projects';
// დილის ველი რეპორტის კომენტარისთვის
const AGENTS_MODULE_COMMENT_FIELD = 'UF_CRM_AGT_COMMENT';
// რეესტრის (სია 24) ველი "აქტიური": 98 = დიახ, 99 = არა (იგივე მნიშვნელობებია index.php-ის BITRIX_CONFIG.activeEnum-ში)
const AGENTS_MODULE_REGISTRY_IBLOCK = 24;
const AGENTS_MODULE_ACTIVE_PROPERTY = 181;
const AGENTS_MODULE_ACTIVE_ENUM     = ['yes' => 98, 'no' => 99];

function agentsModuleRespond(array $payload, $httpCode = 200)
{
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function agentsModuleError($code, $description, $httpCode)
{
    agentsModuleRespond(['error' => $code, 'error_description' => $description], $httpCode);
}

function agentsModuleText($value, $maxLength)
{
    return is_scalar($value) ? mb_substr(trim((string)$value), 0, $maxLength) : '';
}

/** პროექტების სია ბრაუზრიდან: მხოლოდ ცნობილი ველები, სახელი სავალდებულოა და არ მეორდება. */
function agentsModuleCleanProjects($list)
{
    if (!is_array($list)) {
        return null;
    }
    $result = [];
    $names = [];
    foreach ($list as $p) {
        if (!is_array($p)) {
            continue;
        }
        $name = agentsModuleText($p['name'] ?? '', 200);
        if ($name === '' || isset($names[$name])) {
            continue;
        }
        $names[$name] = true;
        $history = [];
        foreach (is_array($p['activeHistory'] ?? null) ? $p['activeHistory'] : [] as $h) {
            if (!is_array($h)) {
                continue;
            }
            $history[] = [
                'active'    => !empty($h['active']) && $h['active'] !== 'false',
                'comment'   => agentsModuleText($h['comment'] ?? '', 1000),
                'changedAt' => agentsModuleText($h['changedAt'] ?? '', 40),
            ];
        }
        $result[] = [
            'id'            => agentsModuleText($p['id'] ?? '', 64),
            'name'          => $name,
            'idCode'        => agentsModuleText($p['idCode'] ?? '', 50),
            'director'      => agentsModuleText($p['director'] ?? '', 200),
            'active'        => !(isset($p['active']) && ($p['active'] === false || $p['active'] === 'false')),
            'activeHistory' => $history,
        ];
    }
    return $result;
}

global $USER;
if (!agentsModuleCanAccess()) {
    agentsModuleError('ACCESS_DENIED', 'წვდომა არ გაქვთ', 403);
}
if (!check_bitrix_sessid()) {
    agentsModuleError('INVALID_SESSID', 'სესია ამოიწურა - გადატვირთეთ გვერდი', 401);
}
$isAdmin = $USER->IsAdmin();
// 15 პარალელური მოთხოვნა ერთმანეთს სესიის ლოკზე რომ არ დაელოდოს
session_write_close();

$input = json_decode(file_get_contents('php://input'), true);
$method = is_array($input) ? (string)($input['method'] ?? '') : '';
$params = is_array($input) && is_array($input['params'] ?? null) ? $input['params'] : [];

if ($method === 'agents.projects.get') {
    $stored = json_decode(Option::get('main', AGENTS_MODULE_PROJECTS_OPTION, ''), true);
    agentsModuleRespond(['result' => is_array($stored) ? $stored : []]);
}
if ($method === 'agents.projects.save') {
    $projects = agentsModuleCleanProjects($params['projects'] ?? null);
    if (!$projects) {
        agentsModuleError('INVALID_PROJECTS', 'პროექტების სია ცარიელია ან არასწორია', 400);
    }
    Option::set('main', AGENTS_MODULE_PROJECTS_OPTION, json_encode($projects, JSON_UNESCAPED_UNICODE));
    agentsModuleRespond(['result' => $projects]);
}
// დილების პასუხისმგებლების სახელები რეპორტისთვის: {ids: [..]} -> {id: "სახელი გვარი"}
if ($method === 'agents.users.names') {
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($params['ids'] ?? [])))));
    $names = [];
    if ($ids) {
        $users = UserTable::getList([
            'select' => ['ID', 'NAME', 'LAST_NAME', 'LOGIN'],
            'filter' => ['@ID' => $ids],
        ]);
        while ($u = $users->fetch()) {
            $name = trim($u['NAME'] . ' ' . $u['LAST_NAME']);
            $names[(string)$u['ID']] = $name !== '' ? $name : $u['LOGIN'];
        }
    }
    agentsModuleRespond(['result' => $names]);
}

// რეპორტის კომენტარი: {dealId, comment}. მხოლოდ ამ ველში იწერება, დილის განახლების გარეშე,
// რომ კომენტარმა დილის ბიზნეს-პროცესები და ეტაპის შემოწმებები არ გაუშვას
if ($method === 'agents.comment.save') {
    $dealId = (int)($params['dealId'] ?? 0);
    $comment = is_scalar($params['comment'] ?? null) ? trim((string)$params['comment']) : '';
    if (!Loader::includeModule('crm')) {
        agentsModuleError('CRM_NOT_AVAILABLE', 'CRM მოდული მიუწვდომელია', 500);
    }
    if ($dealId <= 0 || !DealTable::getList(['select' => ['ID'], 'filter' => ['=ID' => $dealId]])->fetch()) {
        agentsModuleError('DEAL_NOT_FOUND', 'დილი ვერ მოიძებნა', 404);
    }
    global $USER_FIELD_MANAGER;
    $USER_FIELD_MANAGER->Update('CRM_DEAL', $dealId, [AGENTS_MODULE_COMMENT_FIELD => $comment]);
    $saved = DealTable::getList([
        'select' => [AGENTS_MODULE_COMMENT_FIELD],
        'filter' => ['=ID' => $dealId],
    ])->fetch();
    if ((string)($saved[AGENTS_MODULE_COMMENT_FIELD] ?? '') !== $comment) {
        agentsModuleError('NOT_SAVED', 'კომენტარი არ შეინახა', 500);
    }
    agentsModuleRespond(['result' => ['dealId' => (string)$dealId, 'comment' => $comment]]);
}

// რეესტრის მონიშნული ჩანაწერების ერთიანად გადაყვანა აქტიურზე / არააქტიურზე: {ids: [..], active: true|false}.
// იცვლება მხოლოდ ველი "აქტიური", დანარჩენ ველებს არ ეხება. თუ რომელიმე ID რეესტრის ჩანაწერი არ არის,
// არაფერი იცვლება. პასუხი: {active, updated: [id..], failed: [id..]} - ბაზიდან გადამოწმებული.
if ($method === 'agents.active.set') {
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($params['ids'] ?? [])))));
    if (!$ids) {
        agentsModuleError('EMPTY_LIST', 'ჩანაწერი მონიშნული არ არის', 400);
    }
    if (!is_bool($params['active'] ?? null)) {
        agentsModuleError('INVALID_ACTIVE', 'მიუთითეთ active: true ან false', 400);
    }
    if (!Loader::includeModule('iblock')) {
        agentsModuleError('IBLOCK_NOT_AVAILABLE', 'სიების მოდული მიუწვდომელია', 500);
    }
    $enumId = AGENTS_MODULE_ACTIVE_ENUM[$params['active'] ? 'yes' : 'no'];
    $registryFilter = ['IBLOCK_ID' => AGENTS_MODULE_REGISTRY_IBLOCK, 'ID' => $ids, 'CHECK_PERMISSIONS' => 'N'];

    $found = [];
    $res = \CIBlockElement::GetList([], $registryFilter, false, false, ['ID']);
    while ($row = $res->Fetch()) {
        $found[] = (int)$row['ID'];
    }
    $missing = array_diff($ids, $found);
    if ($missing) {
        agentsModuleError('NOT_FOUND', 'რეესტრში ვერ მოიძებნა: ' . implode(', ', $missing), 404);
    }

    foreach ($found as $id) {
        \CIBlockElement::SetPropertyValuesEx($id, AGENTS_MODULE_REGISTRY_IBLOCK, [AGENTS_MODULE_ACTIVE_PROPERTY => $enumId]);
    }

    $updated = [];
    $failed = [];
    $res = \CIBlockElement::GetList([], $registryFilter, false, false, ['ID', 'PROPERTY_' . AGENTS_MODULE_ACTIVE_PROPERTY]);
    while ($row = $res->Fetch()) {
        if ((int)$row['PROPERTY_' . AGENTS_MODULE_ACTIVE_PROPERTY . '_ENUM_ID'] === $enumId) {
            $updated[] = (string)$row['ID'];
        } else {
            $failed[] = (string)$row['ID'];
        }
    }
    agentsModuleRespond(['result' => ['active' => $params['active'], 'updated' => $updated, 'failed' => $failed]]);
}

if (!in_array($method, AGENTS_MODULE_METHODS, true)) {
    agentsModuleError('METHOD_NOT_ALLOWED', 'მეთოდი დაშვებული არ არის: ' . $method, 400);
}
if (in_array($method, AGENTS_MODULE_ADMIN_METHODS, true) && !$isAdmin) {
    agentsModuleError('ACCESS_DENIED', 'წაშლა მხოლოდ ადმინს შეუძლია', 403);
}
if (strpos($method, 'lists.') === 0) {
    $allowed = in_array($method, ['lists.field.get', 'lists.element.get'], true)
        ? AGENTS_MODULE_READ_IBLOCKS
        : AGENTS_MODULE_WRITE_IBLOCKS;
    if (!in_array((int)($params['IBLOCK_ID'] ?? 0), $allowed, true)) {
        agentsModuleError('ACCESS_DENIED', 'ეს სია მოდულისთვის დაშვებული არ არის', 403);
    }
}

$webhookUrl = agentsModuleWebhookUrl();
if ($webhookUrl === '') {
    agentsModuleError('NOT_CONFIGURED', 'webhook არ არის მითითებული (custom/agents/credentials.php)', 500);
}

$http = new HttpClient(['socketTimeout' => 30, 'streamTimeout' => 120]);
$http->setHeader('Content-Type', 'application/json');
$body = $http->post($webhookUrl . $method . '.json', json_encode($params, JSON_UNESCAPED_UNICODE));
$status = (int)$http->getStatus();

if ($body === false || $status === 0) {
    agentsModuleError('UPSTREAM_ERROR', 'Bitrix REST-თან კავშირი ვერ დამყარდა', 502);
}

http_response_code($status);
header('Content-Type: application/json; charset=utf-8');
echo $body;
exit;
