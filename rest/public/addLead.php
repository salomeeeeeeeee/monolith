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

// AI Human: AI-მ საუბარი ოპერატორს გადასცა ("type": "handoff"). ველებს და წყაროს ქმნის custom/setup/dailoHandoff.php
const HANDOFF_SOURCE_ID  = "UC_AI_HUMAN";             // წყარო "AI Human": დილი გადაცემიდან შეიქმნა, ლიდი ჯერ არ მოსულა
const F_HANDOFF_STATUS   = "UF_CRM_HANDOFF_STATUS";   // სია; მნიშვნელობის XML_ID = Dailo-ს სტატუსი
const F_HANDOFF_URL      = "UF_CRM_HANDOFF_URL";      // მიმოწერის ბმული (ბარათის ღილაკი "მიმოწერის გაგრძელება")
const F_HANDOFF_REASON   = "UF_CRM_HANDOFF_REASON";
const F_HANDOFF_AT       = "UF_CRM_HANDOFF_AT";       // datetime
const F_HANDOFF_ANSWERED = "UF_CRM_HANDOFF_ANSWERED"; // ვინ და როდის უპასუხა
const F_HANDOFF_CHANNEL  = "UF_CRM_HANDOFF_CHANNEL";  // არხი + კლიენტის ID ამ არხზე
const F_HANDOFF_ID       = "UF_CRM_HANDOFF_ID";       // ბოლო გადაცემის ID
const HANDOFF_STATUSES   = ['waiting', 'answered', 'returned_to_ai'];

const LEAD_DISTRIBUTION_BP_ID = 86; // დაილოს გადანაწილების პროცესი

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

/**
 * Dailo-ს დრო Unix timestamp-ად; 0 - თუ ვერ წაიკითხა.
 * Dailo დროს UTC-ით აგზავნის, სარტყლის გარეშე ("2026-12-23T11:07:40"): ასეთი ჩანაწერი UTC-დ იკითხება
 * (სერვერის სარტყლით წაკითხული 4 საათით ნაკლებს აჩვენებდა). თუ ტექსტში სარტყელი წერია (Z, +04:00), ის გამოიყენება.
 */
function leadParseTime($value)
{
    if ($value === '' || $value === null) {
        return 0;
    }
    if (is_numeric($value)) {
        $timestamp = (int)$value;
        // მილიწამები
        return $timestamp > 9999999999 ? (int)($timestamp / 1000) : $timestamp;
    }
    try {
        return (int)(new DateTime(trim((string)$value), new DateTimeZone('UTC')))->getTimestamp();
    } catch (\Throwable $e) {
        return 0;
    }
}

function leadFormatDate($value)
{
    $timestamp = leadParseTime($value);

    if ($timestamp <= 0) {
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

    // "=": ზუსტი დამთხვევა (პრეფიქსის გარეშე ფილტრი ნაწილობრივ ემთხვევა და სხვა საუბრის დილს იპოვიდა)
    $res = CCrmDeal::GetListEx(
        ['ID' => 'DESC'],
        ['=' . F_CONVERSATION_ID => $conversationId, 'CHECK_PERMISSIONS' => 'N'],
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

// ── Handoff: AI-მ საუბარი ოპერატორს გადასცა ─────────────────────────────
// მოთხოვნა "type": "handoff". თუ ამ საუბრის დილი უკვე არის (conversation_id), ინფორმაცია მას ემატება და
// პასუხისმგებელს ეცნობება; თუ არა - იქმნება დილი წყაროთი "AI Human" და რიგითობით ნაწილდება (BP 86).
// სტატუსის ცვლილება (answered / returned_to_ai) იმავე handoff_id-ით მოდის და მხოლოდ ველებს ანახლებს.

/** სტატუსის ველის მნიშვნელობები: Dailo-ს სტატუსი (XML_ID) => სიის მნიშვნელობის ID */
function handoffStatusEnumMap()
{
    static $map = null;
    if ($map !== null) {
        return $map;
    }

    $map = [];
    $field = CUserTypeEntity::GetList([], ['ENTITY_ID' => 'CRM_DEAL', 'FIELD_NAME' => F_HANDOFF_STATUS])->Fetch();
    if ($field) {
        $enum = new CUserFieldEnum();
        $res = $enum->GetList(['SORT' => 'ASC'], ['USER_FIELD_ID' => (int)$field['ID']]);
        while ($row = $res->Fetch()) {
            $map[(string)$row['XML_ID']] = (int)$row['ID'];
        }
    }
    return $map;
}

/** თარიღი და დრო დილის datetime ველის ფორმატში (სერვერის დრო, თბილისი); '' - თუ ვერ წაიკითხა */
function handoffFormatDateTime($value)
{
    $timestamp = leadParseTime($value);
    return $timestamp > 0 ? ConvertTimeStamp($timestamp, 'FULL') : '';
}

/** ბმული ბარათის ღილაკისთვის: მხოლოდ http(s) */
function handoffCleanUrl($url)
{
    $url = trim((string)$url);
    return preg_match('#^https?://[^\s<>"\']+$#i', $url) ? $url : '';
}

/** დილი ამ საუბრისთვის: ჯერ conversation_id-ით, მერე handoff_id-ით */
function handoffFindDeal($conversationId, $handoffId)
{
    $select = [
        'ID', 'TITLE', 'STAGE_ID', 'ASSIGNED_BY_ID', 'SOURCE_ID', F_MESSAGES, F_CONVERSATION_ID,
        F_HANDOFF_STATUS, F_HANDOFF_URL, F_HANDOFF_REASON, F_HANDOFF_AT, F_HANDOFF_ANSWERED, F_HANDOFF_CHANNEL, F_HANDOFF_ID,
    ];

    // "=": ზუსტი დამთხვევა. პრეფიქსის გარეშე ტექსტურ ველზე ფილტრი ნაწილობრივ ემთხვევა
    // ("chat-1" იპოვიდა "chat-1-2"-ის დილს და მის მიმოწერას გადაწერდა)
    $filters = [];
    if ($conversationId !== '') {
        $filters[] = ['=' . F_CONVERSATION_ID => $conversationId];
    }
    if ($handoffId !== '') {
        $filters[] = ['=' . F_HANDOFF_ID => $handoffId];
    }

    foreach ($filters as $filter) {
        $deal = CCrmDeal::GetListEx(
            ['ID' => 'DESC'],
            $filter + ['CHECK_PERMISSIONS' => 'N'],
            false,
            ['nTopCount' => 1],
            $select
        )->Fetch();
        if ($deal) {
            return $deal;
        }
    }
    return null;
}

/**
 * კონტაქტი გადაცემული საუბრისთვის: ნომრით ვეძებთ; თუ არ არის - ვქმნით (ნომრით ან მეილით).
 * ნომერიც და მეილიც ცარიელია - დილი კონტაქტის გარეშე იქმნება (სახელი სათაურშია, კლიენტთან კავშირი მიმოწერის ბმულით).
 */
function handoffResolveContact($phone, $email, $firstName, $lastName, &$created)
{
    $created = false;

    if ($phone !== '') {
        $contactId = leadFindContactByPhone($phone);
        if ($contactId > 0) {
            return $contactId;
        }
    } elseif ($email === '') {
        return 0;
    }

    // კონტაქტს სახელი ან გვარი სავალდებულოდ სჭირდება
    if ($firstName === '' && $lastName === '') {
        $firstName = $phone !== '' ? $phone : $email;
    }

    $fields = [
        'NAME'           => $firstName,
        'LAST_NAME'      => $lastName,
        'ASSIGNED_BY_ID' => LEAD_ASSIGNED_BY_ID,
        'OPENED'         => 'Y',
        'FM'             => [],
    ];
    if ($phone !== '') {
        $fields['FM']['PHONE'] = ['n0' => ['VALUE' => $phone, 'VALUE_TYPE' => 'WORK']];
    }
    if ($email !== '') {
        $fields['FM']['EMAIL'] = ['n0' => ['VALUE' => $email, 'VALUE_TYPE' => 'WORK']];
    }

    $contact = new CCrmContact(false);
    $contactId = (int)$contact->Add($fields, true, [
        'DISABLE_USER_FIELD_CHECK' => true,
        'REGISTER_SONET_EVENT'     => true,
        'CURRENT_USER'             => LEAD_ASSIGNED_BY_ID,
    ]);

    if ($contactId > 0) {
        $created = true;
    }
    return $contactId > 0 ? $contactId : 0;
}

/** დილის პასუხისმგებელს ეცნობება, რომ კლიენტი ოპერატორის პასუხს ელოდება */
function handoffNotifyAssigned($dealId, $assignedById, $reason)
{
    if ((int)$assignedById <= 0 || (int)$assignedById === LEAD_ASSIGNED_BY_ID || !CModule::IncludeModule('im')) {
        return false;
    }

    $text = 'კლიენტი ოპერატორის პასუხს ელოდება: AI-მ საუბარი გადმოგცათ.';
    $reason = trim(str_replace(['[', ']'], ['(', ')'], (string)$reason));
    if ($reason !== '') {
        $text .= ' მიზეზი: ' . mb_substr($reason, 0, 200) . '.';
    }

    try {
        CIMNotify::Add([
            'TO_USER_ID'     => (int)$assignedById,
            'FROM_USER_ID'   => 0,
            'NOTIFY_TYPE'    => IM_NOTIFY_SYSTEM,
            'NOTIFY_MODULE'  => 'crm',
            'NOTIFY_EVENT'   => 'changeAssignedBy',
            'NOTIFY_TAG'     => 'DAILO_HANDOFF|DEAL|' . (int)$dealId . '|' . time(),
            'NOTIFY_MESSAGE' => $text . ' [url=/crm/deal/details/' . (int)$dealId . '/]დილი #' . (int)$dealId . '[/url]',
        ]);
        return true;
    } catch (\Throwable $e) {
        // შეტყობინების შეცდომამ პასუხი არ უნდა ჩააგდოს
        return false;
    }
}

/** აბრუნებს [პასუხი, HTTP კოდი, შექმნილი დილის ID ან null] */
function handoffHandle(array $input)
{
    $lead = (isset($input['lead']) && is_array($input['lead'])) ? $input['lead'] : [];

    // გადაცემის ველები მხოლოდ მოთხოვნის ზედა დონიდან; კლიენტის ველები - ცარიელი თუა, "lead"-იდან
    $top = static function (array $keys) use ($input) {
        $value = leadPickValue($input, $keys);
        return is_array($value) ? '' : $value;
    };
    $any = static function (array $keys) use ($input, $lead) {
        foreach ([$input, $lead] as $source) {
            $value = leadPickValue($source, $keys);
            if (!is_array($value) && $value !== '') {
                return $value;
            }
        }
        return '';
    };

    $handoffId      = $top(['handoff_id', 'handoffId']);
    $conversationId = $any(['conversation_id', 'conversationId']);
    $channel        = $top(['channel']);
    if ($channel === '') {
        $channel = $any(['source_type', 'sourceType']);
    }
    $firstName  = $any(['first_name', 'firstName', 'name']);
    $lastName   = $any(['last_name', 'lastName', 'surname']);
    $phone      = leadNormalizePhone($any(['phone_number', 'phoneNumber', 'phone', 'mobileNum']));
    $email      = $any(['email', 'mail']);
    $senderId   = $top(['sender_id', 'senderId']);
    $handoffRaw = $top(['handoff_at', 'handoffAt']);
    $reason     = $top(['reason']);
    $status     = strtolower($top(['status']));
    $answeredTs = leadParseTime($top(['answered_at', 'answeredAt']));
    $answeredAt = $answeredTs > 0 ? date('d/m/Y H:i', $answeredTs) : '';
    $answeredBy = $top(['answered_by', 'answeredBy']);
    $messages   = leadBuildMessages($input['messages'] ?? ($lead['messages'] ?? ''));

    // პირდაპირი ბმული მიმოწერაზე; თუ არ მოვიდა - კლიენტის პროფილი
    $chatUrl = handoffCleanUrl($top(['conversation_url', 'conversationUrl']));
    if ($chatUrl === '') {
        $chatUrl = handoffCleanUrl($top(['profile_url', 'profileUrl']));
    }

    if ($conversationId === '' && $handoffId === '') {
        return [['status' => 400, 'message' => 'conversation_id or handoff_id is required'], 400, null];
    }
    if ($status === '') {
        $status = 'waiting';
    }
    if (!in_array($status, HANDOFF_STATUSES, true)) {
        return [[
            'status'  => 400,
            'message' => 'Unknown status "' . $status . '". Expected: ' . implode(', ', HANDOFF_STATUSES),
        ], 400, null];
    }

    $statusMap = handoffStatusEnumMap();
    if (!isset($statusMap[$status])) {
        return [['status' => 500, 'message' => 'Handoff fields are not configured in CRM'], 500, null];
    }

    $answered = '';
    if ($status === 'answered') {
        $answered = trim($answeredBy . ($answeredAt !== '' ? ', ' . $answeredAt : ''), ' ,');
    }

    $values = [
        F_HANDOFF_STATUS   => $statusMap[$status],
        F_HANDOFF_ID       => $handoffId,
        F_HANDOFF_URL      => $chatUrl,
        F_HANDOFF_REASON   => $reason,
        F_HANDOFF_AT       => handoffFormatDateTime($handoffRaw),
        F_HANDOFF_CHANNEL  => trim($channel . ($senderId !== '' ? ' / ID ' . $senderId : ''), ' /'),
        F_HANDOFF_ANSWERED => $answered,
    ];

    // ── ამ საუბრის დილი უკვე არის: იმავე დილს ემატება ──────────────────

    $deal = handoffFindDeal($conversationId, $handoffId);

    if ($deal) {
        $dealId          = (int)$deal['ID'];
        $storedHandoffId = trim((string)($deal[F_HANDOFF_ID] ?? ''));
        $storedStatusId  = (int)($deal[F_HANDOFF_STATUS] ?? 0);

        // ძველი გადაცემის დაგვიანებული სტატუსი ("უპასუხეს" / "AI-ს დაუბრუნდა") ახალ გადაცემას არ გადაწერს
        $stale = $status !== 'waiting'
            && $handoffId !== '' && $storedHandoffId !== '' && $storedHandoffId !== $handoffId;

        // ახალი გადაცემა (და არა იმავე "ელოდება"-ს გამეორება): პასუხისმგებელს ეცნობება
        $isNewWaiting = $status === 'waiting'
            && ($storedStatusId !== $statusMap['waiting'] || ($handoffId !== '' && $storedHandoffId !== $handoffId));

        $dealUpdate = [];
        if (!$stale) {
            foreach ($values as $code => $value) {
                $existingValue = (string)($deal[$code] ?? '');
                // ცარიელი მნიშვნელობით არსებულს არ ვშლით; "ვინ უპასუხა" ახალ გადაცემაზე სუფთავდება
                if ((string)$value === '' && $code !== F_HANDOFF_ANSWERED) {
                    continue;
                }
                $changed = $code === F_HANDOFF_AT
                    ? (int)MakeTimeStamp($existingValue) !== (int)MakeTimeStamp((string)$value)
                    : $existingValue !== (string)$value;
                if ($changed) {
                    $dealUpdate[$code] = $value;
                }
            }
        }

        // მიმოწერა: იგივე წესი, რაც ლიდებზე - უფრო მოკლე ტექსტით არ ვცვლით
        $existingMessages = (string)($deal[F_MESSAGES] ?? '');
        if ($messages !== ''
            && $messages !== $existingMessages
            && mb_strlen($messages) >= mb_strlen($existingMessages)
        ) {
            $dealUpdate[F_MESSAGES] = $messages;
        }

        $updatedFields = array_keys($dealUpdate);
        if (!empty($dealUpdate)) {
            $updater = new CCrmDeal(false);
            $ok = $updater->Update($dealId, $dealUpdate, true, true, [
                'DISABLE_USER_FIELD_CHECK' => true,
                'CURRENT_USER'             => LEAD_ASSIGNED_BY_ID,
            ]);
            if (!$ok) {
                return [[
                    'status'  => 500,
                    'message' => 'Failed to update deal: ' . $updater->LAST_ERROR,
                    'dealId'  => $dealId,
                ], 500, null];
            }
        }

        $notified = false;
        if ($isNewWaiting) {
            // "Leads" ეტაპზე ნუკიზე დარჩენილი ლიდი თავიდან სეილების რიგში (local/php_interface/lead_worktime.php)
            if (function_exists('monolithLeadRequeue')) {
                monolithLeadRequeue($dealId);
            }
            $assignedById = leadSyncContactAssignedToDeal($dealId, 0, false);
            $notified = handoffNotifyAssigned($dealId, $assignedById, $reason);
        } else {
            $assignedById = (int)($deal['ASSIGNED_BY_ID'] ?? 0);
        }

        return [[
            'status'            => 200,
            'message'           => $stale
                ? 'Status ignored: the deal already has a newer handoff'
                : 'Handoff saved on the existing deal',
            'created'           => false,
            'dealId'            => $dealId,
            'handoffId'         => $handoffId,
            'handoffStatus'     => $status,
            'ignored'           => $stale,
            'assignedById'      => $assignedById,
            'notified'          => $notified,
            'updatedDealFields' => $updatedFields,
        ], 200, null];
    }

    // ── დილი არ არის: იქმნება ახალი, წყარო "AI Human", რიგითობით ნაწილდება ──

    $contactCreated = false;
    $contactId = handoffResolveContact($phone, $email, $firstName, $lastName, $contactCreated);

    $clientName = trim($firstName . ' ' . $lastName);
    if ($clientName === '') {
        $clientName = $phone !== '' ? $phone : trim($channel . ' ' . $senderId);
    }
    if ($clientName === '') {
        $clientName = $conversationId !== '' ? $conversationId : $handoffId;
    }

    $dealFields = $values + [
        F_MESSAGES        => $messages,
        F_CONVERSATION_ID => $conversationId,
        F_CREATED_AT      => leadFormatDate($handoffRaw !== '' ? leadParseTime($handoffRaw) : time()),
        F_TOPIC           => $any(['topic']),
        F_INTEREST        => $any(['interest']),
    ];
    foreach ($dealFields as $code => $value) {
        if ((string)$value === '') {
            unset($dealFields[$code]);
        }
    }

    $dealFields += [
        'TITLE'          => 'Dailo Human - ' . $clientName,
        'CATEGORY_ID'    => LEAD_CATEGORY_ID,
        'STAGE_ID'       => LEAD_STAGE_ID,
        'SOURCE_ID'      => HANDOFF_SOURCE_ID,
        'ASSIGNED_BY_ID' => LEAD_ASSIGNED_BY_ID,
        'OPENED'         => 'Y',
        // ავტომატურად შექმნილი დილი - წყაროს მხოლოდ ადმინი ცვლის (local/php_interface/deal_source_lock.php)
        'ORIGINATOR_ID'  => 'monolith_auto',
        'ORIGIN_ID'      => 'dailo',
    ];
    if ($contactId > 0) {
        $dealFields['CONTACT_ID'] = $contactId;
    }

    $deal = new CCrmDeal(false);
    $dealId = (int)$deal->Add($dealFields, true, [
        'DISABLE_USER_FIELD_CHECK' => true,
        'REGISTER_SONET_EVENT'     => true,
        'CURRENT_USER'             => LEAD_ASSIGNED_BY_ID,
    ]);

    if ($dealId <= 0) {
        return [[
            'status'    => 500,
            'message'   => 'Failed to create deal: ' . $deal->LAST_ERROR,
            'contactId' => (int)$contactId,
        ], 500, null];
    }

    // რიგითობით განაწილება, როგორც ლიდებზე: BP პირველ მენეჯერს სინქრონულად აწერს
    $workflowErrors = [];
    try {
        CBPDocument::StartWorkflow(
            LEAD_DISTRIBUTION_BP_ID,
            ['crm', 'CCrmDocumentDeal', 'DEAL_' . $dealId],
            [],
            $workflowErrors
        );
    } catch (\Throwable $e) {
        $workflowErrors[] = $e->getMessage();
    }

    // ამ მოთხოვნაში შექმნილი კონტაქტიც იმ მენეჯერზე, ვისაც დილი დაეწერა
    $assignedById = leadSyncContactAssignedToDeal($dealId, $contactId, $contactCreated);
    $notified = $status === 'waiting' ? handoffNotifyAssigned($dealId, $assignedById, $reason) : false;

    $response = [
        'status'         => 200,
        'message'        => 'OK',
        'created'        => true,
        'dealId'         => $dealId,
        'contactId'      => (int)$contactId,
        'contactCreated' => $contactCreated,
        'handoffId'      => $handoffId,
        'handoffStatus'  => $status,
        'assignedById'   => $assignedById,
        'notified'       => $notified,
    ];
    if (!empty($workflowErrors)) {
        $response['distributionErrors'] = $workflowErrors;
    }

    return [$response, 200, $dealId];
}

function handoffProcess(array $input)
{
    global $USER;

    $authorizedHere = false;
    if (!$USER->IsAuthorized()) {
        $USER->Authorize(LEAD_ASSIGNED_BY_ID);
        $authorizedHere = true;
    }

    try {
        [$payload, $httpCode, $createdDealId] = handoffHandle($input);
    } catch (\Throwable $e) {
        $payload = ['status' => 500, 'message' => 'Handoff failed: ' . $e->getMessage()];
        $httpCode = 500;
        $createdDealId = null;
    }

    if ($authorizedHere) {
        $USER->Logout();
    }

    leadRespond($payload, $httpCode, $createdDealId);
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

// AI-მ საუბარი ოპერატორს გადასცა: ცალკე დამუშავება (ნომერი სავალდებულო არ არის), აქვე მთავრდება
if (isset($input['type']) && is_string($input['type']) && strtolower(trim($input['type'])) === 'handoff') {
    handoffProcess($input);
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

    // წყარო "AI Human" დილს მხოლოდ მაშინ აქვს, როცა ის ოპერატორზე გადაცემიდან შეიქმნა და ლიდი ჯერ არ მოსულა.
    // ლიდი რომ მოვა, წყარო არხი ხდება (Instagram / Facebook / Widget), რომ რეპორტებში არხს ლიდი არ დააკლდეს.
    $existingSourceId = trim((string)($existingDeal['SOURCE_ID'] ?? ''));
    if ($existingSourceId === '' || $existingSourceId === HANDOFF_SOURCE_ID) {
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
