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
// რეესტრის ველი "აგენტის ლინკზე ჩანს": 142 = დიახ, 143 = არა, ცარიელი = ჩანს (index.php: BITRIX_CONFIG.formEnum;
// ველს ქმნის custom/setup/agentFormProjects.php). პროექტი სააგენტოს პირადი ფორმის ჩამონათვალში ჩანს, თუ
// ჩანაწერი აქტიურია და ეს ველი "არა" არ არის (custom/agent-links/lib.php: agentLinksFormProjects).
const AGENTS_MODULE_FORM_PROPERTY = 570;
const AGENTS_MODULE_FORM_ENUM     = ['yes' => 142, 'no' => 143];
// რეესტრის ველები, რომლებსაც მოდული კითხულობს (index.php: BITRIX_CONFIG.fieldMap); სიის ტიპის ველებში მნიშვნელობის ID
const AGENTS_MODULE_REGISTRY_PROPERTIES      = [172, 173, 174, 175, 176, 179, 180, 181, 183, 184, 186, 570];
const AGENTS_MODULE_REGISTRY_ENUM_PROPERTIES = [181, 570];

// რეპორტი (index.php: BITRIX_CRM_CONFIG): გაყიდული დილები წყაროთი "სააგენტო/აგენტი"
const AGENTS_MODULE_REPORT_FILTER = ['=STAGE_ID' => 'WON', '=SOURCE_ID' => 'UC_HN9W32', '=CATEGORY_ID' => 0];
const AGENTS_MODULE_REPORT_DATE_FIELD = 'UF_CRM_1779278774084';   // ხელშეკრულების გაფორმების თარიღი
const AGENTS_MODULE_REPORT_SELECT = [
    'ID', 'OPPORTUNITY', 'CONTACT_ID', 'COMPANY_ID', 'STAGE_ID', 'SOURCE_ID', 'COMMENTS', 'ASSIGNED_BY_ID',
    'UF_CRM_1779277729207',
    'UF_CRM_1779277898205',
    'UF_CRM_1779277613798',
    'UF_CRM_1779278774084',
    'UF_CRM_1785491867',
    'UF_CRM_1790340288',
    'UF_CRM_AGT_COMMENT',
];
// "აგენტის საკომისიო დახურული" (index.php-ის ensureCommissionSettledField ქმნის, თუ არ არსებობს)
const AGENTS_MODULE_SETTLED_FIELD  = 'UF_CRM_AGT_SETTLED';
const AGENTS_MODULE_SETTLED_XML_ID = 'MONOLITH_AGT_SETTLED';
// გადახდები (სია 23): 153 დილი, 156 თანხა. აგენტზე გადახდილი საკომისიო (სია 25): 189 დილი, 188 თანხა, 190 კომენტარი
const AGENTS_MODULE_PAYMENTS    = ['iblock' => 23, 'deal' => 153, 'fields' => ['amount' => 156]];
const AGENTS_MODULE_COMMISSIONS = ['iblock' => 25, 'deal' => 189, 'fields' => ['amount' => 188, 'comment' => 190]];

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

/** მომხმარებლების სახელები: [id => "სახელი გვარი"] */
function agentsModuleUserNames(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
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
    return $names;
}

/**
 * რეესტრის მონიშნული ჩანაწერების ერთი "დიახ / არა" ველის შეცვლა: {ids: [..], <$paramName>: true|false}.
 * იცვლება მხოლოდ ეს ველი, დანარჩენ ველებს არ ეხება. თუ რომელიმე ID რეესტრის ჩანაწერი არ არის, არაფერი იცვლება.
 * პასუხი: {<$paramName>, updated: [id..], failed: [id..]} - ბაზიდან გადამოწმებული.
 */
function agentsModuleSetRegistryFlag(array $params, $paramName, $propertyId, array $enum)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($params['ids'] ?? [])))));
    if (!$ids) {
        agentsModuleError('EMPTY_LIST', 'ჩანაწერი მონიშნული არ არის', 400);
    }
    if (!is_bool($params[$paramName] ?? null)) {
        agentsModuleError('INVALID_VALUE', 'მიუთითეთ ' . $paramName . ': true ან false', 400);
    }
    if (!Loader::includeModule('iblock')) {
        agentsModuleError('IBLOCK_NOT_AVAILABLE', 'სიების მოდული მიუწვდომელია', 500);
    }
    $enumId = $enum[$params[$paramName] ? 'yes' : 'no'];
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
        \CIBlockElement::SetPropertyValuesEx($id, AGENTS_MODULE_REGISTRY_IBLOCK, [$propertyId => $enumId]);
    }

    $updated = [];
    $failed = [];
    $res = \CIBlockElement::GetList([], $registryFilter, false, false, ['ID', 'PROPERTY_' . $propertyId]);
    while ($row = $res->Fetch()) {
        if ((int)$row['PROPERTY_' . $propertyId . '_ENUM_ID'] === $enumId) {
            $updated[] = (string)$row['ID'];
        } else {
            $failed[] = (string)$row['ID'];
        }
    }
    agentsModuleRespond(['result' => [$paramName => $params[$paramName], 'updated' => $updated, 'failed' => $failed]]);
}

/** დილის ველის მნიშვნელობა ისე, როგორც REST აბრუნებს: ტექსტად, ცარიელი = null, თარიღი ISO ფორმატით */
function agentsModuleRestValue($value)
{
    if ($value instanceof \Bitrix\Main\Type\DateTime) {
        return $value->format('Y-m-d\TH:i:sP');
    }
    if ($value instanceof \Bitrix\Main\Type\Date) {
        return $value->format('Y-m-d');
    }
    if (is_bool($value)) {
        return $value ? '1' : '0';
    }
    if ($value === null || $value === '' || is_array($value)) {
        return null;
    }
    return (string)$value;
}

/**
 * სიის ჩანაწერები დილების მიხედვით: [დილის ID => [[ველი => მნიშვნელობა], ..]], ჩანაწერის ID-ის ზრდადობით.
 * $config: ['iblock' => სია, 'deal' => დილის ველის ID, 'fields' => [სახელი => ველის ID]]
 */
function agentsModuleListRowsByDeal(array $config, array $dealIds)
{
    $rows = [];
    if (!$dealIds) {
        return $rows;
    }
    $dealKey = 'PROPERTY_' . $config['deal'];
    $select = ['ID', $dealKey];
    foreach ($config['fields'] as $propertyId) {
        $select[] = 'PROPERTY_' . $propertyId;
    }
    $res = \CIBlockElement::GetList(
        ['ID' => 'ASC'],
        ['IBLOCK_ID' => $config['iblock'], 'CHECK_PERMISSIONS' => 'N', $dealKey => array_map('strval', $dealIds)],
        false,
        false,
        $select
    );
    while ($row = $res->Fetch()) {
        $item = [];
        foreach ($config['fields'] as $name => $propertyId) {
            $value = $row['PROPERTY_' . $propertyId . '_VALUE'] ?? null;
            $item[$name] = $value === null ? null : (string)$value;
        }
        $rows[(string)$row[$dealKey . '_VALUE']][] = $item;
    }
    return $rows;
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
    agentsModuleRespond(['result' => agentsModuleUserNames((array)($params['ids'] ?? []))]);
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

// რეესტრის მონიშნული ჩანაწერების ერთიანად გადაყვანა აქტიურზე / არააქტიურზე: {ids: [..], active: true|false}
if ($method === 'agents.active.set') {
    agentsModuleSetRegistryFlag($params, 'active', AGENTS_MODULE_ACTIVE_PROPERTY, AGENTS_MODULE_ACTIVE_ENUM);
}
// პროექტის ჩვენება / დამალვა სააგენტოს პირადი ფორმის ჩამონათვალში: {ids: [..], visible: true|false}
if ($method === 'agents.form.set') {
    agentsModuleSetRegistryFlag($params, 'visible', AGENTS_MODULE_FORM_PROPERTY, AGENTS_MODULE_FORM_ENUM);
}

// რეესტრის ყველა ჩანაწერი ერთი მოთხოვნით (ადრე lists.element.get 50-50 ჩანაწერად, რიგრიგობით მოდიოდა).
// გასაღებები იგივეა, რაც REST-ში (ID, NAME, PROPERTY_<ID>); მნიშვნელობა პირდაპირ, ცარიელი ველი პასუხში არ არის.
if ($method === 'agents.registry.load') {
    if (!Loader::includeModule('iblock')) {
        agentsModuleError('IBLOCK_NOT_AVAILABLE', 'სიების მოდული მიუწვდომელია', 500);
    }
    $select = ['ID', 'NAME'];
    foreach (AGENTS_MODULE_REGISTRY_PROPERTIES as $propertyId) {
        $select[] = 'PROPERTY_' . $propertyId;
    }
    $elements = [];
    $res = \CIBlockElement::GetList(
        ['ID' => 'ASC'],
        ['IBLOCK_ID' => AGENTS_MODULE_REGISTRY_IBLOCK, 'CHECK_PERMISSIONS' => 'N'],
        false,
        false,
        $select
    );
    while ($row = $res->Fetch()) {
        $element = ['ID' => (string)$row['ID'], 'NAME' => (string)$row['NAME']];
        foreach (AGENTS_MODULE_REGISTRY_PROPERTIES as $propertyId) {
            $key = 'PROPERTY_' . $propertyId;
            $suffix = in_array($propertyId, AGENTS_MODULE_REGISTRY_ENUM_PROPERTIES, true) ? '_ENUM_ID' : '_VALUE';
            $value = $row[$key . $suffix] ?? null;
            if ($value !== null && $value !== '') {
                $element[$key] = (string)$value;
            }
        }
        $elements[] = $element;
    }
    agentsModuleRespond(['result' => ['elements' => $elements]]);
}

// რეპორტის ყველა მონაცემი ერთი მოთხოვნით. ადრე ბრაუზერი თითო დილზე ორ მოთხოვნას აგზავნიდა (გადახდები და
// აგენტზე გადახდილი საკომისიო) და დილებს 50-50-ად კითხულობდა - 450 დილზე დაახლოებით 930 მოთხოვნა.
// დილების ველები იმავე სახითაა, როგორც crm.deal.list-ში; გამოთვლები ისევ index.php-შია.
if ($method === 'agents.report.load') {
    if (!Loader::includeModule('crm') || !Loader::includeModule('iblock')) {
        agentsModuleError('CRM_NOT_AVAILABLE', 'CRM მოდული მიუწვდომელია', 500);
    }

    $settledField = '';
    foreach ([['XML_ID' => AGENTS_MODULE_SETTLED_XML_ID], ['FIELD_NAME' => AGENTS_MODULE_SETTLED_FIELD]] as $ufFilter) {
        $uf = \CUserTypeEntity::GetList([], ['ENTITY_ID' => 'CRM_DEAL'] + $ufFilter)->Fetch();
        if ($uf) {
            $settledField = (string)$uf['FIELD_NAME'];
            break;
        }
    }
    $select = AGENTS_MODULE_REPORT_SELECT;
    if ($settledField !== '') {
        $select[] = $settledField;
    }

    $deals = [];
    $dealIds = [];
    $contactIds = [];
    $companyIds = [];
    $userIds = [];
    $rows = DealTable::getList([
        'select' => $select,
        'filter' => AGENTS_MODULE_REPORT_FILTER,
        'order'  => [AGENTS_MODULE_REPORT_DATE_FIELD => 'DESC', 'ID' => 'DESC'],
    ]);
    while ($row = $rows->fetch()) {
        $deal = [];
        foreach ($select as $field) {
            $deal[$field] = agentsModuleRestValue($row[$field] ?? null);
        }
        $deals[] = $deal;
        $dealIds[] = (int)$row['ID'];
        $contactIds[(int)$row['CONTACT_ID']] = true;
        $companyIds[(int)$row['COMPANY_ID']] = true;
        $userIds[] = (int)$row['ASSIGNED_BY_ID'];
    }
    unset($contactIds[0], $companyIds[0]);

    $contacts = [];
    if ($contactIds) {
        $rows = \Bitrix\Crm\ContactTable::getList([
            'select' => ['ID', 'NAME', 'LAST_NAME', 'SECOND_NAME'],
            'filter' => ['@ID' => array_keys($contactIds)],
        ]);
        while ($row = $rows->fetch()) {
            $contacts[] = [
                'ID'          => (string)$row['ID'],
                'NAME'        => agentsModuleRestValue($row['NAME']),
                'LAST_NAME'   => agentsModuleRestValue($row['LAST_NAME']),
                'SECOND_NAME' => agentsModuleRestValue($row['SECOND_NAME']),
            ];
        }
    }
    $companies = [];
    if ($companyIds) {
        $rows = \Bitrix\Crm\CompanyTable::getList([
            'select' => ['ID', 'TITLE'],
            'filter' => ['@ID' => array_keys($companyIds)],
        ]);
        while ($row = $rows->fetch()) {
            $companies[] = ['ID' => (string)$row['ID'], 'TITLE' => agentsModuleRestValue($row['TITLE'])];
        }
    }

    agentsModuleRespond(['result' => [
        'settledField' => $settledField,
        'deals'        => $deals,
        'contacts'     => $contacts,
        'companies'    => $companies,
        'payments'     => (object)agentsModuleListRowsByDeal(AGENTS_MODULE_PAYMENTS, $dealIds),
        'commissions'  => (object)agentsModuleListRowsByDeal(AGENTS_MODULE_COMMISSIONS, $dealIds),
        'users'        => (object)agentsModuleUserNames($userIds),
    ]]);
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

// lists.element.update გაუგზავნელ ველს ასუფთავებს. განახლებამდე გახსნილი (გადაუტვირთავი) გვერდი "აგენტის ლინკზე ჩანს"
// ველს არ აგზავნის, ამიტომ ასეთ დროს შენახული მნიშვნელობა რჩება - დამალული პროექტი ფორმაზე თავისით არ ბრუნდება.
if ($method === 'lists.element.update' && is_array($params['FIELDS'] ?? null)) {
    $formKey   = 'PROPERTY_' . AGENTS_MODULE_FORM_PROPERTY;
    $elementId = (int)($params['ELEMENT_ID'] ?? 0);
    if (!array_key_exists($formKey, $params['FIELDS']) && $elementId > 0 && Loader::includeModule('iblock')) {
        $row = \CIBlockElement::GetList(
            [],
            ['IBLOCK_ID' => AGENTS_MODULE_REGISTRY_IBLOCK, 'ID' => $elementId, 'CHECK_PERMISSIONS' => 'N'],
            false,
            false,
            ['ID', $formKey]
        )->Fetch();
        $enumId = (int)($row[$formKey . '_ENUM_ID'] ?? 0);
        if ($enumId > 0) {
            $params['FIELDS'][$formKey] = $enumId;
        }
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
