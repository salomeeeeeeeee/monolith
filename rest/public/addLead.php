<?php
ob_start();
define("STOP_STATISTICS",       true);
define("NO_KEEP_STATISTIC",     "Y");
define("NO_AGENT_STATISTIC",    "Y");
define("NO_AGENT_CHECK",        true);
define("DisableEventsCheck",    true);
define("NOT_CHECK_PERMISSIONS", true);
// წყაროს დაცვა (local/php_interface/deal_source_lock.php) ამ სკრიპტს არ ეხება
define("MONOLITH_AUTO_DEAL_SOURCE", true);

require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_before.php");

CModule::IncludeModule('crm');
CModule::IncludeModule('bizproc');
CModule::IncludeModule('iblock');

// ── Configuration ───────────────────────────────────────────────────────

const DAILO_LOG_IBLOCK_ID = 26;

const LEAD_CATEGORY_ID    = 0;
const LEAD_STAGE_ID       = "NEW";
const LEAD_ASSIGNED_BY_ID = 3;

const F_SOURCE_NAME     = "UF_CRM_1785330209796"; // list: 480 = the page, 481 = campaign name
const F_TOPIC           = "UF_CRM_1785482520";
const F_INTEREST        = "UF_CRM_1785482547";
const F_GENDER_AGE      = "UF_CRM_1785330326014";
const F_MESSAGES        = "UF_CRM_1785332399202";
const F_CREATED_AT      = "UF_CRM_1780473089474"; // date
const F_CONVERSATION_ID = "UF_CRM_1785332437403";

$SOURCE_ID_MAP = [
    "facebook"      => "REPEAT_SALE",
    "fb"            => "REPEAT_SALE",
    "messenger"     => "REPEAT_SALE",
    "fb-messenger"  => "REPEAT_SALE",
    "instagram"     => "WEBFORM",
    "ig"            => "WEBFORM",
    "widget"        => "UC_TDG7W5",
    "whatsapp"      => "CALL",
    "tiktok"        => "UC_GY61WN",
];
const DEFAULT_SOURCE_ID = "UC_WA3ZO7"; // Other

$WORKFLOW_ID_MAP = [
    "REPEAT_SALE" => 777,
    "WEBFORM"     => 888,
    "UC_TDG7W5"   => 999,
    "CALL"        => 111,
    "UC_GY61WN"   => 222,
    "UC_WA3ZO7"   => 333,
];

$SOURCE_NAME_ENUM_MAP = [
    "the page"      => 480,
    "page"          => 480,
    "campaign name" => 481,
    "campaign"      => 481,
];
const SOURCE_NAME_ENUM_OTHER = 482;

// ამ სტადიებზე კონტაქტი მყიდველია (ხელშეკრულება, გადახდები) - განმეორებითი მოთხოვნა კონტაქტს არ ცვლის, მხოლოდ მიმოწერას:
// მოთხოვნილი / დადასტურებული რეზერვაცია, ხელშეკრულება, დადასტურებული ხელშეკრულება, მოთხოვნილი გაყიდვა, გაყიდული, გაუქმებული ხელშეკრულება
const BUYER_CONTACT_STAGES = ['PREPAYMENT_INVOICE', 'FINAL_INVOICE', 'EXECUTING', 'UC_NSTB3H', 'UC_NJ7A78', 'WON', 'LOSE'];

// ── Helpers ─────────────────────────────────────────────────────────────

function leadReadInput()
{
    global $leadRequestRaw;
    $leadRequestRaw = '';

    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $leadRequestRaw = is_string($raw) ? $raw : '';
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    if (!empty($_POST)) {
        $leadRequestRaw = json_encode($_POST, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $_POST;
    }

    $raw = file_get_contents('php://input');
    if ($raw !== '' && $raw !== false) {
        $leadRequestRaw = $raw;
        $data = json_decode($raw, true);
        if (is_array($data)) {
            return $data;
        }
        parse_str($raw, $parsed);
        if (is_array($parsed) && !empty($parsed)) {
            return $parsed;
        }
    }

    return [];
}

function leadPickValue(array $input, array $keys)
{
    foreach ($keys as $key) {
        if (isset($input[$key]) && !is_array($input[$key]) && trim((string)$input[$key]) !== '') {
            return trim((string)$input[$key]);
        }
        if (isset($input[$key]) && is_array($input[$key])) {
            return $input[$key];
        }
    }
    return '';
}

function leadNormalizePhone($phone)
{
    $digits = preg_replace('/\D+/', '', (string)$phone);
    if ($digits === '') {
        return '';
    }
    return '+' . $digits;
}

function leadPhoneSearchPart($phone)
{
    $digits = preg_replace('/\D+/', '', (string)$phone);
    return strlen($digits) > 9 ? substr($digits, -9) : $digits;
}

function leadFindContactByPhone($phone)
{
    $search = leadPhoneSearchPart($phone);
    if ($search === '') {
        return 0;
    }

    $res = \CCrmFieldMulti::GetList(
        [],
        [
            'ENTITY_ID' => 'CONTACT',
            'TYPE_ID'   => 'PHONE',
            '%VALUE'    => $search,
        ]
    );

    while ($row = $res->Fetch()) {
        if (!empty($row['ELEMENT_ID'])) {
            return (int)$row['ELEMENT_ID'];
        }
    }

    return 0;
}

function leadGetMultiValues($entityId, $elementId, $typeId)
{
    $values = [];
    $res = \CCrmFieldMulti::GetList(
        [],
        ['ENTITY_ID' => $entityId, 'TYPE_ID' => $typeId, 'ELEMENT_ID' => $elementId]
    );
    while ($row = $res->Fetch()) {
        if (!empty($row['VALUE'])) {
            $values[] = $row['VALUE'];
        }
    }
    return $values;
}

function leadBuildMessages($messages)
{
    if (is_string($messages)) {
        return trim($messages);
    }

    if (!is_array($messages)) {
        return '';
    }

    $lines = [];
    foreach ($messages as $message) {
        if (is_string($message)) {
            $lines[] = trim($message);
            continue;
        }
        if (!is_array($message)) {
            continue;
        }

        $author = (string)($message['role'] ?? $message['author'] ?? $message['from'] ?? $message['sender'] ?? '');
        $text   = (string)($message['text'] ?? $message['message'] ?? $message['content'] ?? $message['body'] ?? '');
        $time   = (string)($message['created_at'] ?? $message['time'] ?? $message['timestamp'] ?? '');

        if (trim($text) === '') {
            continue;
        }

        $line = '';
        if ($time !== '') {
            $line .= '[' . $time . '] ';
        }
        if ($author !== '') {
            $line .= $author . ': ';
        }
        $lines[] = $line . trim($text);
    }

    return implode("\n", $lines);
}

function leadFormatDate($value)
{
    if ($value === '' || $value === null) {
        return '';
    }

    if (is_numeric($value)) {
        $timestamp = (int)$value;
    } else {
        $timestamp = strtotime((string)$value);
    }

    if (!$timestamp) {
        return '';
    }

    return CDatabase::FormatDate(
        date('Y-m-d', $timestamp),
        'YYYY-MM-DD',
        CSite::GetDateFormat('SHORT')
    );
}

function leadResolveSourceId($sourceType)
{
    global $SOURCE_ID_MAP;

    $key = strtolower(trim((string)$sourceType));
    $key = preg_replace('/[\s_]+/', '-', $key);

    return $SOURCE_ID_MAP[$key] ?? DEFAULT_SOURCE_ID;
}

function leadResolveSourceNameEnum($sourceName)
{
    global $SOURCE_NAME_ENUM_MAP;

    $value = trim((string)$sourceName);
    if ($value === '') {
        return '';
    }

    if (ctype_digit($value)) {
        return (int)$value;
    }

    $key = strtolower($value);
    if (isset($SOURCE_NAME_ENUM_MAP[$key])) {
        return $SOURCE_NAME_ENUM_MAP[$key];
    }

    foreach ($SOURCE_NAME_ENUM_MAP as $needle => $enumId) {
        if (strpos($key, $needle) !== false) {
            return $enumId;
        }
    }

    return SOURCE_NAME_ENUM_OTHER;
}

function leadFindDealByConversationId($conversationId)
{
    if ($conversationId === '') {
        return null;
    }

    $res = CCrmDeal::GetListEx(
        ['ID' => 'DESC'],
        [F_CONVERSATION_ID => $conversationId, 'CHECK_PERMISSIONS' => 'N'],
        false,
        ['nTopCount' => 1],
        [
            'ID',
            'TITLE',
            'STAGE_ID',
            'SOURCE_ID',
            'CONTACT_ID',
            F_SOURCE_NAME,
            F_TOPIC,
            F_INTEREST,
            F_GENDER_AGE,
            F_MESSAGES,
            F_CREATED_AT,
            F_CONVERSATION_ID,
        ]
    );

    $deal = $res->Fetch();
    return $deal ?: null;
}

function leadIsEmptyValue($value)
{
    if (is_array($value)) {
        return empty($value);
    }
    return trim((string)$value) === '';
}

// კონტაქტი იმავე პასუხისმგებელზე, ვისზეც დილია (BP-ს შემდეგ ვკითხულობთ, რომ განაწილება გათვალისწინებული იყოს).
// $syncContact = false როცა კონტაქტი ადრე არსებობდა და ნომრით მოიძებნა: მას პასუხისმგებელი არ ეცვლება.
// აბრუნებს დილის პასუხისმგებლის ID-ს, 0 - თუ ვერ დადგინდა.
function leadSyncContactAssignedToDeal($dealId, $contactId, $syncContact)
{
    $dealId    = (int)$dealId;
    $contactId = (int)$contactId;
    if ($dealId <= 0) {
        return 0;
    }

    $deal = CCrmDeal::GetListEx(
        [],
        ['ID' => $dealId, 'CHECK_PERMISSIONS' => 'N'],
        false,
        ['nTopCount' => 1],
        ['ID', 'ASSIGNED_BY_ID']
    )->Fetch();

    $dealAssignedById = (int)($deal['ASSIGNED_BY_ID'] ?? 0);
    if ($dealAssignedById <= 0 || $contactId <= 0 || !$syncContact) {
        return $dealAssignedById;
    }

    $contact = CCrmContact::GetListEx(
        [],
        ['ID' => $contactId, 'CHECK_PERMISSIONS' => 'N'],
        false,
        ['nTopCount' => 1],
        ['ID', 'ASSIGNED_BY_ID']
    )->Fetch();

    if ((int)($contact['ASSIGNED_BY_ID'] ?? 0) === $dealAssignedById) {
        return $dealAssignedById;
    }

    // Update() ველებს reference-ით იღებს, ლიტერალი მასივი Error-ს აგდებს
    $assignFields = ['ASSIGNED_BY_ID' => $dealAssignedById];
    $updater = new CCrmContact(false);
    $updater->Update($contactId, $assignFields, true, true, [
        'DISABLE_USER_FIELD_CHECK' => true,
        'CURRENT_USER'             => LEAD_ASSIGNED_BY_ID,
    ]);

    return $dealAssignedById;
}

function leadLogApiCall(array $input, array $response, $createdDealId = null)
{
    global $leadRequestRaw;

    $jsonValue = trim((string)$leadRequestRaw);
    if ($jsonValue === '') {
        $jsonValue = json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    $dealIdValue = (is_numeric($createdDealId) && (int)$createdDealId > 0)
        ? (string)(int)$createdDealId
        : 'დილი არ შეიქმნა';

    $el = new CIBlockElement();
    $el->Add([
        'IBLOCK_ID'         => DAILO_LOG_IBLOCK_ID,
        'NAME'              => 'Dailo API - ' . date('d/m/Y H:i:s'),
        'ACTIVE'            => 'Y',
        'PROPERTY_VALUES'   => [
            'JSON'          => $jsonValue,
            'DEAL_ID'       => $dealIdValue,
            'API_RESPONSE'  => json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ],
    ]);
}

function leadRespond(array $payload, $httpCode = 200, $createdDealId = null)
{
    global $leadRequestInput;

    if (isset($leadRequestInput)) {
        leadLogApiCall($leadRequestInput, $payload, $createdDealId);
    }

    ob_end_clean();
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

// ── Request ─────────────────────────────────────────────────────────────

$input = leadReadInput();
$leadRequestInput = $input;

if (empty($input)) {
    leadRespond(['status' => 400, 'message' => 'Empty or invalid request body'], 400);
}

$firstName      = leadPickValue($input, ['first_name', 'firstName', 'name']);
$lastName       = leadPickValue($input, ['last_name', 'lastName', 'surname']);
$phoneRaw       = leadPickValue($input, ['phone_number', 'phoneNumber', 'phone', 'mobileNum']);
$email          = leadPickValue($input, ['email', 'mail']);
$sourceType     = leadPickValue($input, ['source_type', 'sourceType', 'source']);
$sourceName     = leadPickValue($input, ['source_name', 'sourceName']);
$topic          = leadPickValue($input, ['topic']);
$interest       = leadPickValue($input, ['interest']);
$gender         = leadPickValue($input, ['gender']);
$age            = leadPickValue($input, ['age']);
$genderAge      = leadPickValue($input, ['gender_age', 'genderAge']);
$createdAt      = leadPickValue($input, ['created_at', 'createdAt', 'date']);
$conversationId = leadPickValue($input, ['conversation_id', 'conversationId']);

$messages = leadBuildMessages($input['messages'] ?? ($input['conversation'] ?? ''));

$phone = leadNormalizePhone($phoneRaw);
if ($phone === '') {
    leadRespond(['status' => 400, 'message' => 'phone_number is required'], 400);
}

if ($genderAge === '') {
    $genderAge = trim(implode(', ', array_filter([$gender, $age], function ($part) {
        return trim((string)$part) !== '';
    })));
}

$sourceId       = leadResolveSourceId($sourceType);
$sourceNameEnum = leadResolveSourceNameEnum($sourceName);

global $USER;
$authorizedHere = false;
if (!$USER->IsAuthorized()) {
    $USER->Authorize(LEAD_ASSIGNED_BY_ID);
    $authorizedHere = true;
}

// ── Contact: reuse by phone, otherwise create ───────────────────────────

$contactCreated = false;
$contactUpdatedFields = [];
$contactId = leadFindContactByPhone($phone);

if ($contactId > 0) {
    $existing = CCrmContact::GetList(
        ['ID' => 'ASC'],
        ['ID' => $contactId, 'CHECK_PERMISSIONS' => 'N'],
        ['ID', 'NAME', 'LAST_NAME']
    )->Fetch();

    $contactFields = [];

    if ($firstName !== '' && leadIsEmptyValue($existing['NAME'] ?? '')) {
        $contactFields['NAME'] = $firstName;
    }
    if ($lastName !== '' && leadIsEmptyValue($existing['LAST_NAME'] ?? '')) {
        $contactFields['LAST_NAME'] = $lastName;
    }

    if ($email !== '') {
        $existingEmails = leadGetMultiValues('CONTACT', $contactId, 'EMAIL');
        $alreadyThere = false;
        foreach ($existingEmails as $existingEmail) {
            if (strcasecmp(trim($existingEmail), $email) === 0) {
                $alreadyThere = true;
                break;
            }
        }
        if (!$alreadyThere && empty($existingEmails)) {
            $fieldMulti = new CCrmFieldMulti();
            $fieldMulti->Add([
                'ENTITY_ID'  => 'CONTACT',
                'ELEMENT_ID' => $contactId,
                'TYPE_ID'    => 'EMAIL',
                'VALUE_TYPE' => 'WORK',
                'VALUE'      => $email,
            ]);
            $contactUpdatedFields[] = 'EMAIL';
        }
    }

    if (!empty($contactFields)) {
        $contact = new CCrmContact(false);
        $contact->Update($contactId, $contactFields, true, true, [
            'DISABLE_USER_FIELD_CHECK' => true,
            'CURRENT_USER'             => LEAD_ASSIGNED_BY_ID,
        ]);
        $contactUpdatedFields = array_merge($contactUpdatedFields, array_keys($contactFields));
    }
} else {
    $contactFields = [
        'NAME'           => $firstName,
        'LAST_NAME'      => $lastName,
        'ASSIGNED_BY_ID' => LEAD_ASSIGNED_BY_ID,
        'OPENED'         => 'Y',
        'FM'             => [
            'PHONE' => [
                'n0' => ['VALUE' => $phone, 'VALUE_TYPE' => 'WORK'],
            ],
        ],
    ];

    if ($email !== '') {
        $contactFields['FM']['EMAIL'] = [
            'n0' => ['VALUE' => $email, 'VALUE_TYPE' => 'WORK'],
        ];
    }

    $contact = new CCrmContact(false);
    $contactId = $contact->Add($contactFields, true, [
        'DISABLE_USER_FIELD_CHECK' => true,
        'REGISTER_SONET_EVENT'     => true,
        'CURRENT_USER'             => LEAD_ASSIGNED_BY_ID,
    ]);

    if (!$contactId) {
        if ($authorizedHere) {
            $USER->Logout();
        }
        leadRespond([
            'status'  => 500,
            'message' => 'Failed to create contact: ' . $contact->LAST_ERROR,
        ], 500);
    }

    $contactCreated = true;
}

// ── Deal: update existing one for this conversation, otherwise create ───

$dealValues = [
    F_SOURCE_NAME     => $sourceNameEnum,
    F_TOPIC           => $topic,
    F_INTEREST        => $interest,
    F_GENDER_AGE      => $genderAge,
    F_MESSAGES        => $messages,
    F_CREATED_AT      => leadFormatDate($createdAt),
    F_CONVERSATION_ID => $conversationId,
];

$existingDeal = leadFindDealByConversationId($conversationId);

if ($existingDeal) {
    $dealId = (int)$existingDeal['ID'];
    $dealUpdate = [];

    foreach ($dealValues as $code => $value) {
        if (!leadIsEmptyValue($value) && leadIsEmptyValue($existingDeal[$code] ?? '')) {
            $dealUpdate[$code] = $value;
        }
    }

    // Dailo იმავე საუბარს თავიდან აგზავნის სრული, გაზრდილი მიმოწერით - ყოველ ჯერზე ვანახლებთ.
    // უფრო მოკლე ტექსტით არ ვცვლით, რომ ძველი შეტყობინებები არ დაიკარგოს.
    $existingMessages = (string)($existingDeal[F_MESSAGES] ?? '');
    if ($messages !== ''
        && $messages !== $existingMessages
        && mb_strlen($messages) >= mb_strlen($existingMessages)
    ) {
        $dealUpdate[F_MESSAGES] = $messages;
    }

    if (leadIsEmptyValue($existingDeal['SOURCE_ID'] ?? '')) {
        $dealUpdate['SOURCE_ID'] = $sourceId;
    }

    // ამ მოთხოვნის ნომრის კონტაქტი (ახალი ან ნომრით ნაპოვნი) დილზე მთავარ კონტაქტად ებმება,
    // დილზე უკვე მიბმული კონტაქტები რჩება. რეზერვაციის, ხელშეკრულების და გაყიდულ დილზე კონტაქტს არ ვეხებით.
    $buyerStage = in_array((string)($existingDeal['STAGE_ID'] ?? ''), BUYER_CONTACT_STAGES, true);
    $dealContactIds = array_map('intval', \Bitrix\Crm\Binding\DealContactTable::getDealContactIDs($dealId));
    if (!$buyerStage && $contactId > 0 && !in_array((int)$contactId, $dealContactIds, true)) {
        $dealUpdate['CONTACT_IDS'] = array_merge([(int)$contactId], $dealContactIds);
    }

    if (!empty($dealUpdate)) {
        $deal = new CCrmDeal(false);
        $deal->Update($dealId, $dealUpdate, true, true, [
            'DISABLE_USER_FIELD_CHECK' => true,
            'CURRENT_USER'             => LEAD_ASSIGNED_BY_ID,
        ]);
    }

    // ძველი ლიდი "Leads" ეტაპზე ჯერ კიდევ ნუკიზეა -> თავიდან სეილების რიგში (local/php_interface/lead_worktime.php)
    if (function_exists('monolithLeadRequeue')) {
        monolithLeadRequeue($dealId);
    }

    // მხოლოდ ამ მოთხოვნაში შექმნილი კონტაქტი გადადის დილის პასუხისმგებელზე
    $assignedById = leadSyncContactAssignedToDeal($dealId, $contactId, $contactCreated);

    if ($authorizedHere) {
        $USER->Logout();
    }

    leadRespond([
        'status'               => 200,
        'message'              => 'Deal already exists, existing record updated',
        'created'              => false,
        'dealId'               => $dealId,
        'contactId'            => (int)$contactId,
        'contactCreated'       => $contactCreated,
        'assignedById'         => $assignedById,
        'contactAssignSynced'  => $contactCreated,
        'updatedDealFields'    => array_keys($dealUpdate),
        'updatedContactFields' => $contactUpdatedFields,
    ]);
}

$dealTitle = trim($firstName . ' ' . $lastName);
if ($dealTitle === '') {
    $dealTitle = $phone;
}
$dealTitle = 'Dailo Lead - ' . $dealTitle;

$dealFields = array_merge($dealValues, [
    'TITLE'          => $dealTitle,
    'CATEGORY_ID'    => LEAD_CATEGORY_ID,
    'STAGE_ID'       => LEAD_STAGE_ID,
    'SOURCE_ID'      => $sourceId,
    'CONTACT_ID'     => $contactId,
    'ASSIGNED_BY_ID' => LEAD_ASSIGNED_BY_ID,
    'OPENED'         => 'Y',
    // ავტომატურად შექმნილი დილი - წყაროს მხოლოდ ადმინი ცვლის (local/php_interface/deal_source_lock.php)
    'ORIGINATOR_ID'  => 'monolith_auto',
    'ORIGIN_ID'      => 'dailo',
]);

$deal = new CCrmDeal(false);
$dealId = $deal->Add($dealFields, true, [
    'DISABLE_USER_FIELD_CHECK' => true,
    'REGISTER_SONET_EVENT'     => true,
    'CURRENT_USER'             => LEAD_ASSIGNED_BY_ID,
]);

if (!is_numeric($dealId) || $dealId <= 0) {
    if ($authorizedHere) {
        $USER->Logout();
    }
    leadRespond([
        'status'    => 500,
        'message'   => 'Failed to create deal: ' . $deal->LAST_ERROR,
        'contactId' => (int)$contactId,
    ], 500);
}

// ── Start the workflow matching the lead source ─────────────────────────

// $workflowId = $WORKFLOW_ID_MAP[$sourceId] ?? $WORKFLOW_ID_MAP[DEFAULT_SOURCE_ID];
$workflowId = 86;
$workflowErrors = [];
$startedWorkflow = null;

try {
    $startedWorkflow = CBPDocument::StartWorkflow(
        $workflowId,
        ['crm', 'CCrmDocumentDeal', 'DEAL_' . $dealId],
        [],
        $workflowErrors
    );
} catch (Exception $e) {
    $workflowErrors[] = $e->getMessage();
}

// ახალი კონტაქტიც იმ მენეჯერზე, ვისაც BP-მ დილი მიაწერა (BP სინქრონულად სრულდება).
// ადრე არსებული, ნომრით ნაპოვნი კონტაქტი თავის პასუხისმგებელზე რჩება.
$assignedById = leadSyncContactAssignedToDeal($dealId, $contactId, $contactCreated);

if ($authorizedHere) {
    $USER->Logout();
}

$response = [
    'status'              => 200,
    'message'             => 'OK',
    'dealCreated'         => true,
    'contactCreated'      => $contactCreated,
    'dealId'              => (int)$dealId,
    'contactId'           => (int)$contactId,
    'assignedById'        => $assignedById,
    'contactAssignSynced' => $contactCreated,

    // 'sourceId'       => $sourceId,
    // 'workflowId'     => $workflowId,
];

// if (!$startedWorkflow) {
//     $response['workflowWarning'] = 'Workflow may not have started';
//     $response['workflowErrors']  = $workflowErrors;
// }

leadRespond($response, 200, $dealId);
