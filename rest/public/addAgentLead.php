<?php
ob_start();
define("STOP_STATISTICS",       true);
define("NO_KEEP_STATISTIC",     "Y");
define("NO_AGENT_STATISTIC",    "Y");
define("NO_AGENT_CHECK",        true);
define("DisableEventsCheck",    true);
define("NOT_CHECK_PERMISSIONS", true);
// წყაროს დაცვა (local/php_interface/deal_source_lock.php) ამ სკრიპტს არ ეხება - ფორმაზე შესული მენეჯერის სესიითაც
define("MONOLITH_AUTO_DEAL_SOURCE", true);

require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_before.php");

CModule::IncludeModule('crm');
CModule::IncludeModule('bizproc');

const AGENT_LEAD_CATEGORY_ID    = 0;
const AGENT_LEAD_SOURCE_ID      = "UC_HN9W32";
const AGENT_LEAD_ASSIGNED_BY_ID = 1;

// ლიდის სტატუსი ფორმიდან (არასავალდებულო მონიშვნა):
//   fix     - სეილი დაუკავშირდება, აგენტიც ემუშავება კლიენტს და დეტალურად აცნობს კომპანიას
//   contact - (ან ცარიელი) სეილი სრულად მოემსახურება, აგენტის ჩართულობის გარეშე
const AGENT_LEAD_STATUS_FIX     = 'fix';
const AGENT_LEAD_STATUS_CONTACT = 'contact';

// ყველა ლიდი: "Agent Leads" ეტაპი, BP 89 პასუხისმგებელს გაყიდვების ჯგუფზე (group 17) მორიგეობით ანაწილებს
const AGENT_LEAD_STAGE_ID       = "UC_0WHVSO";
const AGENT_LEAD_WORKFLOW_ID    = 89;

// Fix-ის აღმნიშვნელი ველი დილზე "აგენტის Fix" (სია, ერთი მნიშვნელობა "კი")
const AGENT_LEAD_F_FIX          = "UF_CRM_AGENT_FIX";
const AGENT_LEAD_FIX_ENUM_ID    = 519;
const AGENT_LEAD_TITLE_PREFIX   = "აგენტის ფორმა - ";
// ნომრის დაკავების წესი:
//   true  - ნომერი დაკავებულია, თუ ბაზაში რომელიმე კონტაქტზე ფიქსირდება (დილის სტადიას მნიშვნელობა არ აქვს)
//   false - ძველი წესი: იკავებს მხოლოდ მიმდინარე დილი, აგენტის დილი - შექმნიდან AGENT_LEAD_FIXATION_MONTHS თვემდე
const AGENT_LEAD_ANY_CONTACT_HOLDS_PHONE = true;
// აგენტის მიერ დაფიქსირებული ნომერი ამდენი თვის შემდეგ თავისუფლდება (მხოლოდ ძველ წესში)
const AGENT_LEAD_FIXATION_MONTHS = 3;
const AGENT_LEAD_F_AGENCY_AGENT  = "UF_CRM_1790340288"; // string: სააგენტო/აგენტი ფორმიდან

// ერთ ლიდზე მაქსიმუმ ამდენი ტელეფონი (2026-12-18, მოთხოვნა: აგენტი ბევრ ნომერს ერთად ვეღარ დაიკავებს)
const AGENT_LEAD_MAX_PHONES = 2;

// კლიენტის პირადი ნომერი ან პასპორტის ნომერი - სავალდებულო (2026-12-18). კონტაქტის ველებში იწერება.
const AGENT_LEAD_ID_PERSONAL      = 'personal';
const AGENT_LEAD_ID_PASSPORT      = 'passport';
const AGENT_LEAD_C_PERSONAL_ID    = "UF_CRM_1781244744534"; // კონტაქტი: პირადი ნომერი
const AGENT_LEAD_C_PASSPORT       = "UF_CRM_1790776088";    // კონტაქტი: პასპორტის ნომერი

// პირადი ლინკის ფორმა (custom/agent-links, 2026-12-23): Fix-ის ნაცვლად სავალდებულო "ლიდის ტიპი".
//   fixation - ლიდის ფიქსაცია: სახელი და ტელეფონი; პირადი / პასპორტის ნომერი არ მოითხოვება
//   referral - რეფერალი: დამატებით პირადი / პასპორტის ნომერი (სავალდებულო) და, სურვილისამებრ, პროექტი,
//              უძრავი ქონების ტიპი (დილის ველების ჩამონათვალიდან), ბლოკი, სართული, უძრავი ქონების №
// საერთო ფორმა (ლინკის გარეშე) ძველი წესით მუშაობს: Fix და სავალდებულო პირადი ნომერი.
// ველები იქმნება custom/setup/agentLeadFields.php-ით; ტიპის მნიშვნელობა XML_ID-ით იძებნება.
const AGENT_LEAD_F_TYPE           = "UF_CRM_AGENT_LEAD_TYPE";
const AGENT_LEAD_TYPE_NAMES       = ['fixation' => 'ლიდის ფიქსაცია', 'referral' => 'რეფერალი'];
const AGENT_LEAD_REFERRAL_MAX_LEN = 50;

// IP, საიდანაც ფორმა გაიგზავნა - დილზე იწერება; ველს ხედავენ მხოლოდ ადმინები, ნუკი და ლევანი
// (უფლება: custom/setup/agentLeadFields.php). კომენტარში და ტაიმლაინში IP არ იწერება.
const AGENT_LEAD_F_IP             = "UF_CRM_AGENT_LEAD_IP";

// ავტომატურად შექმნილი დილის ნიშანი - მისი წყარო მენეჯერს ვერ შეცვლის (local/php_interface/deal_source_lock.php)
const AGENT_LEAD_ORIGINATOR_ID    = 'monolith_auto';
const AGENT_LEAD_ORIGIN_ID        = 'agent_form';

// დაკავებულ ნომერზე აგენტი დილს ვერ არეგისტრირებს, მაგრამ ცდა იწერება სიაში, რომ მონოლითმა ნომერი
// ნახოს და კლიენტს თვითონ დაურეკოს (2026-12-18). სია: custom/setup/agentBlockedLog.php
const AGENT_LEAD_BLOCKED_LOG_CODE = 'AGENT_BLOCKED_LOG';
const AGENT_LEAD_STEP_CHECK       = 'ნომრის შემოწმება';
const AGENT_LEAD_STEP_SUBMIT      = 'დილის შექმნის ცდა';

function agentLeadRespond(array $payload, $httpCode = 200)
{
    ob_end_clean();
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    agentLeadRespond(['status' => 200, 'message' => 'OK']);
}

function agentLeadReadInput()
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    if (!empty($_POST)) {
        return $_POST;
    }

    $raw = file_get_contents('php://input');
    if ($raw !== '' && $raw !== false) {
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

function agentLeadPick($input, array $keys, $default = '')
{
    foreach ($keys as $key) {
        if (!isset($input[$key])) {
            continue;
        }
        if (is_array($input[$key])) {
            return $input[$key];
        }
        $value = trim((string)$input[$key]);
        if ($value !== '') {
            return $value;
        }
    }
    return $default;
}

function agentLeadNormalizePhone($phone)
{
    $digits = preg_replace('/\D+/', '', (string)$phone);
    if ($digits === '') {
        return '';
    }
    return '+' . $digits;
}

function agentLeadPhoneSearchPart($phone)
{
    $digits = preg_replace('/\D+/', '', (string)$phone);
    return strlen($digits) > 9 ? substr($digits, -9) : $digits;
}

function agentLeadCollectPhones($input)
{
    $phones = [];
    $raw = agentLeadPick($input, ['phones', 'phone_numbers', 'phoneNumbers'], []);

    if (is_string($raw) && $raw !== '') {
        $raw = preg_split('/[\n,;]+/', $raw);
    }

    if (!is_array($raw)) {
        $raw = [];
    }

    $single = agentLeadPick($input, ['phone', 'phone_number', 'phoneNumber', 'mobile']);
    if ($single !== '') {
        array_unshift($raw, $single);
    }

    foreach ($raw as $item) {
        if (is_array($item)) {
            $item = $item['value'] ?? $item['phone'] ?? '';
        }
        $normalized = agentLeadNormalizePhone($item);
        if ($normalized === '') {
            continue;
        }
        if (!in_array($normalized, $phones, true)) {
            $phones[] = $normalized;
        }
    }

    return $phones;
}

function agentLeadFindContactIdsByPhone($phone)
{
    global $DB;

    $search = agentLeadPhoneSearchPart($phone);
    if ($search === '') {
        return [];
    }

    // ციფრებს შორის ნებისმიერი სიმბოლო - „558 20 46 71“ ფორმატით შენახული ნომრებიც რომ მოიძებნოს
    $pattern = '%' . implode('%', str_split($search)) . '%';
    $res = $DB->Query(
        "SELECT ELEMENT_ID, VALUE FROM b_crm_field_multi
         WHERE ENTITY_ID = 'CONTACT' AND TYPE_ID = 'PHONE' AND VALUE LIKE '" . $DB->ForSql($pattern) . "'
         ORDER BY ELEMENT_ID"
    );

    $ids = [];
    while ($row = $res->Fetch()) {
        // ერთ ველში რამდენიმე ნომერიც წერია („5XXXXXXXX/5XXXXXXXX“)
        foreach (preg_split('/[\/,;]+/', (string)$row['VALUE']) as $part) {
            if (agentLeadPhoneSearchPart($part) === $search) {
                $ids[(int)$row['ELEMENT_ID']] = true;
                break;
            }
        }
    }

    return array_keys($ids);
}

function agentLeadFindContactByPhone($phone)
{
    $ids = agentLeadFindContactIdsByPhone($phone);
    return $ids ? $ids[0] : 0;
}

function agentLeadFindDealsByPhone($phone)
{
    $contactIds = agentLeadFindContactIdsByPhone($phone);
    if (empty($contactIds)) {
        return [];
    }

    $filters = [['CONTACT_ID' => $contactIds]];
    if (class_exists('\Bitrix\Crm\Binding\DealContactTable')) {
        $dealIds = [];
        $res = \Bitrix\Crm\Binding\DealContactTable::getList([
            'select' => ['DEAL_ID'],
            'filter' => ['@CONTACT_ID' => $contactIds],
        ]);
        while ($row = $res->fetch()) {
            $dealIds[] = (int)$row['DEAL_ID'];
        }
        if (!empty($dealIds)) {
            $filters[] = ['ID' => array_values(array_unique($dealIds))];
        }
    }

    $deals = [];
    foreach ($filters as $filter) {
        $res = CCrmDeal::GetListEx(
            [],
            $filter + ['CHECK_PERMISSIONS' => 'N'],
            false,
            false,
            ['ID', 'STAGE_SEMANTIC_ID', 'SOURCE_ID', 'DATE_CREATE']
        );
        while ($row = $res->Fetch()) {
            $deals[(int)$row['ID']] = $row;
        }
    }

    return array_values($deals);
}

/** ნომერს იკავებს მხოლოდ მიმდინარე (in progress) დილი; აგენტის დილი - დაფიქსირებიდან AGENT_LEAD_FIXATION_MONTHS თვემდე. */
function agentLeadDealHoldsPhone(array $deal, $fixationExpiredBefore)
{
    if (strtoupper((string)$deal['STAGE_SEMANTIC_ID']) !== 'P') {
        return false;
    }
    if ((string)$deal['SOURCE_ID'] === AGENT_LEAD_SOURCE_ID
        && MakeTimeStamp((string)$deal['DATE_CREATE']) < $fixationExpiredBefore) {
        return false;
    }
    return true;
}

/** ნომრები (ბოლო 9 ციფრი), რომლებიც უკვე ფიქსირდება სისტემაში. */
function agentLeadBusyPhones(array $phones)
{
    $fixationExpiredBefore = strtotime('-' . AGENT_LEAD_FIXATION_MONTHS . ' months');
    $busy = [];
    foreach ($phones as $phone) {
        if (AGENT_LEAD_ANY_CONTACT_HOLDS_PHONE) {
            if (agentLeadFindContactIdsByPhone($phone)) {
                $busy[] = agentLeadPhoneSearchPart($phone);
            }
            continue;
        }
        foreach (agentLeadFindDealsByPhone($phone) as $deal) {
            if (agentLeadDealHoldsPhone($deal, $fixationExpiredBefore)) {
                $busy[] = agentLeadPhoneSearchPart($phone);
                break;
            }
        }
    }
    return array_values(array_unique($busy));
}

function agentLeadBlockedLogIblockId()
{
    static $id = null;
    if ($id === null) {
        $id = 0;
        if (CModule::IncludeModule('iblock')) {
            $row = CIBlock::GetList([], ['CODE' => AGENT_LEAD_BLOCKED_LOG_CODE, 'CHECK_PERMISSIONS' => 'N'])->Fetch();
            $id = $row ? (int)$row['ID'] : 0;
        }
    }
    return $id;
}

/** ნომრის კონტაქტები, მათი დილები (ახალი პირველი) და პასუხისმგებლები (დილების, ან დილი თუ არ არის - კონტაქტის). */
function agentLeadPhoneOwners($phone)
{
    $contactIds = agentLeadFindContactIdsByPhone($phone);
    $dealIds = [];
    $userIds = [];
    if (empty($contactIds)) {
        return [$contactIds, $dealIds, $userIds];
    }

    $bound = [];
    $res = \Bitrix\Crm\Binding\DealContactTable::getList([
        'select' => ['DEAL_ID'],
        'filter' => ['@CONTACT_ID' => $contactIds],
    ]);
    while ($row = $res->fetch()) {
        $bound[(int)$row['DEAL_ID']] = true;
    }
    if (!empty($bound)) {
        $res = CCrmDeal::GetListEx(
            ['ID' => 'DESC'],
            ['ID' => array_keys($bound), 'CHECK_PERMISSIONS' => 'N'],
            false,
            false,
            ['ID', 'ASSIGNED_BY_ID']
        );
        while ($row = $res->Fetch()) {
            $dealIds[] = (int)$row['ID'];
            if ((int)$row['ASSIGNED_BY_ID'] > 0) {
                $userIds[(int)$row['ASSIGNED_BY_ID']] = true;
            }
        }
    }
    if (empty($userIds)) {
        $res = CCrmContact::GetListEx([], ['ID' => $contactIds, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'ASSIGNED_BY_ID']);
        while ($row = $res->Fetch()) {
            if ((int)$row['ASSIGNED_BY_ID'] > 0) {
                $userIds[(int)$row['ASSIGNED_BY_ID']] = true;
            }
        }
    }

    return [$contactIds, $dealIds, array_keys($userIds)];
}

/**
 * დაკავებული ნომრის ცდა სიაში. ერთი ცდა (ფორმის ერთი შევსება = attempt_id) + ერთი ნომერი = ერთი ჩანაწერი:
 * ნომრის შემოწმებისას იქმნება, გაგზავნის ცდისას იმავე ჩანაწერს ემატება სააგენტო / კომენტარი.
 */
function agentLeadLogBlocked(array $phones, array $busyKeys, array $ctx, $submitted)
{
    try {
        $iblockId = agentLeadBlockedLogIblockId();
        if ($iblockId <= 0 || empty($busyKeys)) {
            return;
        }

        foreach ($phones as $phone) {
            if (!in_array(agentLeadPhoneSearchPart($phone), $busyKeys, true)) {
                continue;
            }

            [$contactIds, $dealIds, $userIds] = agentLeadPhoneOwners($phone);
            $props = [
                'PHONE'   => $phone,
                'ATTEMPT' => $ctx['attempt'],
            ];
            if ($submitted) {
                $props['STEP'] = AGENT_LEAD_STEP_SUBMIT;
            }
            foreach (['CLIENT' => 'client', 'AGENCY' => 'agency', 'COMMENT' => 'comment'] as $code => $key) {
                if ($ctx[$key] !== '') {
                    $props[$code] = mb_substr($ctx[$key], 0, 2000);
                }
            }
            if (!empty($dealIds)) {
                $props['DEAL'] = $dealIds;
            }
            if (!empty($contactIds)) {
                $props['CONTACT'] = $contactIds;
            }
            if (!empty($userIds)) {
                $props['RESPONSIBLE'] = $userIds;
            }

            $existingId = 0;
            if ($ctx['attempt'] !== '') {
                $row = CIBlockElement::GetList(
                    ['ID' => 'DESC'],
                    [
                        'IBLOCK_ID'         => $iblockId,
                        '=PROPERTY_ATTEMPT' => $ctx['attempt'],
                        '=PROPERTY_PHONE'   => $phone,
                        'CHECK_PERMISSIONS' => 'N',
                    ],
                    false,
                    ['nTopCount' => 1],
                    ['ID']
                )->Fetch();
                $existingId = $row ? (int)$row['ID'] : 0;
            }

            $name = mb_substr($phone . ($ctx['client'] !== '' ? ' - ' . $ctx['client'] : ''), 0, 250);
            $el = new CIBlockElement();
            if ($existingId > 0) {
                CIBlockElement::SetPropertyValuesEx($existingId, $iblockId, $props);
                if ($ctx['client'] !== '') {
                    $el->Update($existingId, ['NAME' => $name]);
                }
            } else {
                if (!$submitted) {
                    $props['STEP'] = AGENT_LEAD_STEP_CHECK;
                }
                $el->Add([
                    'IBLOCK_ID'       => $iblockId,
                    'NAME'            => $name,
                    'ACTIVE'          => 'Y',
                    'PROPERTY_VALUES' => $props,
                ]);
            }
        }
    } catch (\Throwable $e) {
        // ლოგის შეცდომამ ფორმის პასუხი არ უნდა შეცვალოს
    }
}

function agentLeadGetPhones($contactId)
{
    $values = [];
    $res = \CCrmFieldMulti::GetList(
        [],
        ['ENTITY_ID' => 'CONTACT', 'TYPE_ID' => 'PHONE', 'ELEMENT_ID' => $contactId]
    );
    while ($row = $res->Fetch()) {
        if (!empty($row['VALUE'])) {
            $values[] = agentLeadNormalizePhone($row['VALUE']);
        }
    }
    return array_values(array_filter($values));
}

/**
 * პირადი ნომერი: ზუსტად 11 ციფრი (საქართველოს პირადი ნომრის ფორმატი).
 * პასპორტი: 5-20 ლათინური ასო ან ციფრი (ჰარი / ტირე იშლება).
 * აბრუნებს [ნორმალიზებული ნომერი, შეცდომის ტექსტი].
 */
function agentLeadNormalizeIdNumber($idType, $idNumber)
{
    $idNumber = trim((string)$idNumber);
    if ($idNumber === '') {
        return ['', 'მიუთითეთ კლიენტის პირადი ნომერი ან პასპორტის ნომერი'];
    }
    if ($idType === AGENT_LEAD_ID_PASSPORT) {
        $value = strtoupper(preg_replace('/[\s\-]+/u', '', $idNumber));
        if (!preg_match('/^[A-Z0-9]{5,20}$/', $value)) {
            return ['', 'პასპორტის ნომერი უნდა შედგებოდეს 5-20 ლათინური ასოსგან ან ციფრისგან'];
        }
        return [$value, ''];
    }
    $value = preg_replace('/\D+/', '', $idNumber);
    if (strlen($value) !== 11) {
        return ['', 'პირადი ნომერი უნდა შედგებოდეს 11 ციფრისგან'];
    }
    return [$value, ''];
}

function agentLeadIdLine($idType, $idNumber)
{
    if ($idNumber === '') {
        return '';
    }
    return ($idType === AGENT_LEAD_ID_PASSPORT ? 'პასპორტის ნომერი: ' : 'პირადი ნომერი: ') . $idNumber;
}

/** მოკლე ტექსტური ველი ფორმიდან (ბლოკი, სართული, №): ერთ ხაზად, AGENT_LEAD_REFERRAL_MAX_LEN სიმბოლომდე. */
function agentLeadShortText($input, array $keys)
{
    $value = agentLeadPick($input, $keys);
    if (!is_string($value)) {
        return '';
    }
    return mb_substr(trim((string)preg_replace('/\s+/u', ' ', $value)), 0, AGENT_LEAD_REFERRAL_MAX_LEN);
}

/** "ლიდის ტიპი" ველის მნიშვნელობის ID (XML_ID = fixation / referral); 0, თუ ველი ჯერ არ არის შექმნილი. */
function agentLeadTypeEnumId($leadType)
{
    $field = CUserTypeEntity::GetList([], ['ENTITY_ID' => 'CRM_DEAL', 'FIELD_NAME' => AGENT_LEAD_F_TYPE])->Fetch();
    if (!$field) {
        return 0;
    }
    $row = CUserFieldEnum::GetList([], ['USER_FIELD_ID' => (int)$field['ID'], 'XML_ID' => (string)$leadType])->Fetch();
    return $row ? (int)$row['ID'] : 0;
}

/** IP, საიდანაც მოთხოვნა მოვიდა; თუ X-Forwarded-For სხვა მისამართს აჩვენებს, ისიც ემატება. */
function agentLeadClientIp()
{
    $ip = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    $forwarded = trim((string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
    if ($forwarded !== '' && $forwarded !== $ip) {
        $ip .= ' (გადამისამართებით: ' . $forwarded . ')';
    }
    return mb_substr($ip, 0, 250);
}

/** $headLines - კომენტარის პირველი ხაზები (ლიდის ტიპი), $extraLines - რეფერალის ხაზები (პროექტი, ბლოკი ...). */
function agentLeadBuildComments($agency, $agent, $agencyComment, $leadStatus = '', $idLine = '', array $headLines = [], array $extraLines = [])
{
    $lines = $headLines;
    if ($leadStatus !== '') {
        $lines[] = 'ლიდის სტატუსი: ' . ($leadStatus === AGENT_LEAD_STATUS_FIX
            ? 'Fix (სეილი დაუკავშირდება, აგენტიც ემუშავება კლიენტს)'
            : 'სეილი სრულად მოემსახურება (აგენტის ჩართულობის გარეშე)');
    }
    if ($idLine !== '') {
        $lines[] = $idLine;
    }
    foreach ($extraLines as $line) {
        $lines[] = $line;
    }
    if ($agency !== '') {
        $lines[] = 'სააგენტო: ' . $agency;
    }
    if ($agent !== '') {
        $lines[] = 'აგენტი: ' . $agent;
    }
    if ($agencyComment !== '') {
        $lines[] = 'სააგენტოს კომენტარი: ' . $agencyComment;
    }
    return implode("\n", $lines);
}

function agentLeadBuildCommentsHtml($agency, $agent, $agencyComment, $leadStatus = '', $idLine = '', array $headLines = [], array $extraLines = [])
{
    $text = agentLeadBuildComments($agency, $agent, $agencyComment, $leadStatus, $idLine, $headLines, $extraLines);
    if ($text === '') {
        return '';
    }
    return nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'), false);
}

function agentLeadAddTimelineComment($dealId, $text, $authorId)
{
    $dealId = (int)$dealId;
    $authorId = (int)$authorId;
    if ($dealId <= 0 || trim((string)$text) === '') {
        return 0;
    }

    $commentId = 0;

    if (class_exists('\Bitrix\Crm\Timeline\CommentEntry')) {
        try {
            $commentId = (int)\Bitrix\Crm\Timeline\CommentEntry::create([
                'TEXT'      => $text,
                'AUTHOR_ID' => $authorId > 0 ? $authorId : 1,
                'BINDINGS'  => [
                    [
                        'ENTITY_TYPE_ID' => \CCrmOwnerType::Deal,
                        'ENTITY_ID'      => $dealId,
                    ],
                ],
            ]);
        } catch (\Throwable $e) {
            $commentId = 0;
        }
    }

    if ($commentId <= 0 && class_exists('\CCrmEvent')) {
        $event = new \CCrmEvent();
        $eventId = (int)$event->Add([
            'ENTITY_TYPE'  => \CCrmOwnerType::DealName,
            'ENTITY_ID'    => $dealId,
            'EVENT_TYPE'   => 1,
            'EVENT_NAME'   => 'აგენტის ფორმა',
            'EVENT_TEXT_1' => $text,
            'USER_ID'      => $authorId > 0 ? $authorId : 1,
        ], false);
        if ($eventId > 0) {
            $commentId = $eventId;
        }
    }

    return $commentId;
}

$input = agentLeadReadInput();
if (empty($input)) {
    agentLeadRespond(['status' => 400, 'message' => 'ცარიელი მოთხოვნა'], 400);
}

$clientName     = agentLeadPick($input, ['client_name', 'clientName', 'full_name', 'fullName', 'name']);
$firstName      = agentLeadPick($input, ['first_name', 'firstName']);
$lastName       = agentLeadPick($input, ['last_name', 'lastName', 'surname']);
$agency         = agentLeadPick($input, ['agency', 'agency_name', 'agencyName']);
$agent          = agentLeadPick($input, ['agent', 'agent_name', 'agentName']);
$agencyComment  = agentLeadPick($input, ['agency_comment', 'agencyComment', 'comment']);
$leadStatus     = strtolower((string)agentLeadPick($input, ['lead_status', 'leadStatus']));
$idType         = strtolower((string)agentLeadPick($input, ['id_type', 'idType'])) === AGENT_LEAD_ID_PASSPORT
    ? AGENT_LEAD_ID_PASSPORT
    : AGENT_LEAD_ID_PERSONAL;
$idNumberRaw    = agentLeadPick($input, ['id_number', 'idNumber']);
$phones         = agentLeadCollectPhones($input);

// პირადი ლინკი (custom/agent-links): მისამართში ?link=<გასაღები>-ს მხოლოდ პირადი გვერდი აყოლებს. სააგენტო
// რეესტრიდან მოდის (ფორმაში ჩაწერილი არ მიიღება), IP კი ლოგში იწერება. ?link-ის გარეშე ეს ბლოკი არ სრულდება.
$agentLink = null;
if (isset($_GET['link'])) {
    require_once $_SERVER['DOCUMENT_ROOT'] . '/custom/agent-links/lib.php';
    $agentLink = agentLinksApiAuth($_GET['link']);
    if (!$agentLink) {
        agentLeadRespond([
            'status'  => 401,
            'message' => 'შესვლის ვადა ამოიწურა - გადატვირთეთ გვერდი და შეიყვანეთ პაროლი თავიდან.',
        ], 401);
    }
    $agency = $agentLink['AGENCY'];
}

// დაბლოკილი ნომრის ჩანაწერისთვის: ფორმის ერთი შევსების ID და ფორმაში იმ დროს ჩაწერილი მონაცემები
$attemptId = (string)agentLeadPick($input, ['attempt_id', 'attemptId']);
$blockedLogCtx = [
    'attempt' => preg_match('/^[A-Za-z0-9]{8,64}$/', $attemptId) ? $attemptId : '',
    'client'  => is_string($clientName) ? $clientName : '',
    'agency'  => implode(' / ', array_filter([is_string($agency) ? $agency : '', is_string($agent) ? $agent : ''], 'strlen')),
    'comment' => is_string($agencyComment) ? $agencyComment : '',
];

// ფორმის მხრიდან ნომრის წინასწარი შემოწმება - დილი არ იქმნება.
// blocked_submit: აგენტმა დაკავებული ნომრით გაგზავნა სცადა (ფორმამ თვითონ შეაჩერა) - მხოლოდ ჩანაწერისთვის.
if (!empty($input['check_only'])) {
    $busyPhones = agentLeadBusyPhones($phones);
    agentLeadLogBlocked($phones, $busyPhones, $blockedLogCtx, !empty($input['blocked_submit']));
    if ($agentLink && !empty($input['blocked_submit']) && !empty($busyPhones)) {
        agentLinksLog($agentLink['ID'], $agentLink['AGENCY'], 'blocked', ['INFO' => implode(', ', $phones)]);
    }
    agentLeadRespond(['status' => 200, 'busyPhones' => $busyPhones]);
}

if ($clientName !== '' && ($firstName === '' && $lastName === '')) {
    $parts = preg_split('/\s+/u', $clientName, 2);
    $firstName = trim((string)($parts[0] ?? ''));
    $lastName  = trim((string)($parts[1] ?? ''));
}

// პირადი ლინკი: ლიდის ტიპი სავალდებულოა. ძველი (განახლებამდე გახსნილი) გვერდი ტიპს არ აგზავნის.
$leadType = '';
if ($agentLink) {
    $leadType = strtolower((string)agentLeadShortText($input, ['lead_type', 'leadType']));
    if (!isset(AGENT_LEAD_TYPE_NAMES[$leadType])) {
        agentLeadRespond([
            'status'  => 400,
            'message' => 'აირჩიეთ ლიდის ტიპი: ლიდის ფიქსაცია ან რეფერალი. თუ არჩევანი არ ჩანს, გადატვირთეთ გვერდი.',
        ], 400);
    }
}
$isReferral = $leadType === 'referral';

if ($firstName === '' && $lastName === '' && $clientName === '') {
    agentLeadRespond(['status' => 400, 'message' => 'კლიენტის სახელი/გვარი სავალდებულოა'], 400);
}

// პირადი / პასპორტის ნომერი: საერთო ფორმაზე და რეფერალზე სავალდებულოა, ლიდის ფიქსაციაზე არ მოითხოვება
$idNumber = '';
if (!$agentLink || $isReferral) {
    [$idNumber, $idError] = agentLeadNormalizeIdNumber($idType, is_array($idNumberRaw) ? '' : $idNumberRaw);
    if ($idError !== '') {
        agentLeadRespond(['status' => 400, 'message' => $idError], 400);
    }
}

// რეფერალი: პროექტი და ქონების ტიპი დილის ველების ჩამონათვალიდან (ID მოწმდება), დანარჩენი - ტექსტი. არცერთი არ არის სავალდებულო.
// პროექტი მხოლოდ ის მიიღება, რომელიც სააგენტოს ფორმაზე ჩანს: რეესტრში აქტიური ჩანაწერი აქვს და ფორმიდან დამალული არ არის.
$referralLines = [];
$referralDealFields = [];
if ($isReferral) {
    $lists = [
        ['პროექტი', AGENT_LINKS_F_PROJECT, ['project_id', 'projectId']],
        ['უძრავი ქონების ტიპი', AGENT_LINKS_F_PROPERTY_TYPE, ['property_type_id', 'propertyTypeId']],
    ];
    foreach ($lists as [$label, $fieldName, $keys]) {
        $enumId = (int)agentLeadShortText($input, $keys);
        if ($enumId <= 0) {
            continue;
        }
        $options = agentLinksDealEnum($fieldName);
        if (!isset($options[$enumId])) {
            agentLeadRespond(['status' => 400, 'message' => $label . ': აირჩიეთ მნიშვნელობა ჩამონათვალიდან'], 400);
        }
        if ($fieldName === AGENT_LINKS_F_PROJECT && !isset(agentLinksFormProjects($agentLink['AGENCY'])[$enumId])) {
            agentLeadRespond([
                'status'  => 400,
                'message' => 'პროექტი "' . $options[$enumId] . '" თქვენი სააგენტოსთვის მიუწვდომელია. გადატვირთეთ გვერდი და აირჩიეთ პროექტი ჩამონათვალიდან.',
            ], 400);
        }
        $referralDealFields[$fieldName] = $enumId;
        $referralLines[] = $label . ': ' . $options[$enumId];
    }
    // ტექსტური ველები კომენტარის გარდა დილის საკუთარ ველებშიც იწერება (ფილტრისა და სიის სვეტებისთვის).
    // უძრავი ქონების "(მონოლითი)" ველებს არ ვეხებით: ისინი მიბმული ბინიდან ივსება (ინვოისი, ხელშეკრულება, რეპორტი).
    $texts = [
        ['ბლოკი', ['block'], 'UF_CRM_AGENT_REF_BLOCK'],
        ['სართული', ['floor'], 'UF_CRM_AGENT_REF_FLOOR'],
        ['უძრავი ქონების №', ['property_no', 'propertyNo'], 'UF_CRM_AGENT_REF_PROP_NO'],
    ];
    foreach ($texts as [$label, $keys, $fieldName]) {
        $value = agentLeadShortText($input, $keys);
        if ($value !== '') {
            $referralDealFields[$fieldName] = $value;
            $referralLines[] = $label . ': ' . $value;
        }
    }
}

if (empty($phones)) {
    agentLeadRespond(['status' => 400, 'message' => 'მიუთითეთ მინიმუმ ერთი ტელეფონის ნომერი'], 400);
}

if (count($phones) > AGENT_LEAD_MAX_PHONES) {
    agentLeadRespond([
        'status'  => 400,
        'message' => 'ერთ კლიენტზე მაქსიმუმ ' . AGENT_LEAD_MAX_PHONES . ' ტელეფონის ნომრის მითითება შეიძლება',
    ], 400);
}

if ($agency === '' && $agent === '') {
    agentLeadRespond(['status' => 400, 'message' => 'მიუთითეთ სააგენტო ან აგენტი'], 400);
}

// Fix არასავალდებულოა: მოუნიშნავი = contact
$isFix = $leadStatus === AGENT_LEAD_STATUS_FIX;
$leadStatus = $isFix ? AGENT_LEAD_STATUS_FIX : AGENT_LEAD_STATUS_CONTACT;
$assignedById = AGENT_LEAD_ASSIGNED_BY_ID;

// დაკავებულ ნომერზე აგენტი დილს ვერ არეგისტრირებს.
// კონტაქტისა და დილის შექმნამდე ვამოწმებთ, თორემ თავად ისინი დაიკავებდნენ ნომერს.
$busyPhones = agentLeadBusyPhones($phones);
if (!empty($busyPhones)) {
    agentLeadLogBlocked($phones, $busyPhones, $blockedLogCtx, true);
    if ($agentLink) {
        agentLinksLog($agentLink['ID'], $agentLink['AGENCY'], 'blocked', ['INFO' => implode(', ', $phones)]);
    }
    agentLeadRespond([
        'status'     => 409,
        'message'    => (count($busyPhones) > 1 ? 'ნომრები ' : 'ნომერი ') . implode(', ', $busyPhones)
            . ' უკვე დამუშავებაშია - დილის რეგისტრაცია შეუძლებელია.',
        'busyPhones' => $busyPhones,
    ], 409);
}

$displayName = trim($firstName . ' ' . $lastName);
if ($displayName === '') {
    $displayName = $clientName;
}

$idLine = agentLeadIdLine($idType, $idNumber);
$idField = $idType === AGENT_LEAD_ID_PASSPORT ? AGENT_LEAD_C_PASSPORT : AGENT_LEAD_C_PERSONAL_ID;
// პირად ლინკზე Fix აღარ არის: "ლიდის სტატუსის" ხაზის ნაცვლად კომენტარი ლიდის ტიპით იწყება
$commentStatus = $agentLink ? '' : $leadStatus;
$commentHead = $leadType !== '' ? ['ლიდის ტიპი: ' . AGENT_LEAD_TYPE_NAMES[$leadType]] : [];
$comments = agentLeadBuildComments($agency, $agent, $agencyComment, $commentStatus, $idLine, $commentHead, $referralLines);
$commentsHtml = agentLeadBuildCommentsHtml($agency, $agent, $agencyComment, $commentStatus, $idLine, $commentHead, $referralLines);

global $USER;
$authorizedHere = false;
if (!$USER->IsAuthorized()) {
    $USER->Authorize(AGENT_LEAD_ASSIGNED_BY_ID);
    $authorizedHere = true;
}

$contactCreated = false;
$contactId = 0;
foreach ($phones as $phone) {
    $contactId = agentLeadFindContactByPhone($phone);
    if ($contactId > 0) {
        break;
    }
}

if ($contactId > 0) {
    $existing = CCrmContact::GetList(
        ['ID' => 'ASC'],
        ['ID' => $contactId, 'CHECK_PERMISSIONS' => 'N'],
        ['ID', 'NAME', 'LAST_NAME']
    )->Fetch();

    $contactFields = [];
    if ($firstName !== '' && trim((string)($existing['NAME'] ?? '')) === '') {
        $contactFields['NAME'] = $firstName;
    }
    if ($lastName !== '' && trim((string)($existing['LAST_NAME'] ?? '')) === '') {
        $contactFields['LAST_NAME'] = $lastName;
    }
    // პირადი / პასპორტის ნომერი - მხოლოდ თუ კონტაქტზე ჯერ არ წერია
    global $USER_FIELD_MANAGER;
    if ($idNumber !== '' && trim((string)$USER_FIELD_MANAGER->GetUserFieldValue('CRM_CONTACT', $idField, $contactId)) === '') {
        $contactFields[$idField] = $idNumber;
    }

    if (!empty($contactFields)) {
        $contact = new CCrmContact(false);
        $contact->Update($contactId, $contactFields, true, true, [
            'DISABLE_USER_FIELD_CHECK' => true,
            'CURRENT_USER'             => AGENT_LEAD_ASSIGNED_BY_ID,
        ]);
    }

    $existingPhones = agentLeadGetPhones($contactId);
    $fieldMulti = new CCrmFieldMulti();
    $n = 0;
    foreach ($phones as $phone) {
        $already = false;
        foreach ($existingPhones as $existingPhone) {
            if (agentLeadPhoneSearchPart($existingPhone) === agentLeadPhoneSearchPart($phone)) {
                $already = true;
                break;
            }
        }
        if ($already) {
            continue;
        }
        $fieldMulti->Add([
            'ENTITY_ID'  => 'CONTACT',
            'ELEMENT_ID' => $contactId,
            'TYPE_ID'    => 'PHONE',
            'VALUE_TYPE' => $n === 0 ? 'WORK' : 'MOBILE',
            'VALUE'      => $phone,
        ]);
        $n++;
    }
} else {
    $fmPhones = [];
    foreach ($phones as $index => $phone) {
        $fmPhones['n' . $index] = [
            'VALUE'      => $phone,
            'VALUE_TYPE' => $index === 0 ? 'WORK' : 'MOBILE',
        ];
    }

    $contactFields = [
        'NAME'           => $firstName !== '' ? $firstName : $displayName,
        'LAST_NAME'      => $lastName,
        'ASSIGNED_BY_ID' => $assignedById,
        'OPENED'         => 'Y',
        'FM'             => ['PHONE' => $fmPhones],
    ];
    if ($idNumber !== '') {
        $contactFields[$idField] = $idNumber;
    }

    $contact = new CCrmContact(false);
    $contactId = $contact->Add($contactFields, true, [
        'DISABLE_USER_FIELD_CHECK' => true,
        'REGISTER_SONET_EVENT'     => true,
        'CURRENT_USER'             => AGENT_LEAD_ASSIGNED_BY_ID,
    ]);

    if (!$contactId) {
        if ($authorizedHere) {
            $USER->Logout();
        }
        agentLeadRespond([
            'status'  => 500,
            'message' => 'კონტაქტის შექმნა ვერ მოხერხდა: ' . $contact->LAST_ERROR,
        ], 500);
    }

    $contactCreated = true;
}

$dealTitle = AGENT_LEAD_TITLE_PREFIX . ($displayName !== '' ? $displayName : $phones[0]);

$dealFields = [
    'TITLE'          => $dealTitle,
    'CATEGORY_ID'    => AGENT_LEAD_CATEGORY_ID,
    'STAGE_ID'       => AGENT_LEAD_STAGE_ID,
    'SOURCE_ID'      => AGENT_LEAD_SOURCE_ID,
    'CONTACT_ID'     => (int)$contactId,
    'ASSIGNED_BY_ID' => $assignedById,
    'OPENED'         => 'Y',
    'COMMENTS'       => $commentsHtml !== '' ? $commentsHtml : $comments,
    // ფორმაში ჩაწერილი სააგენტო/აგენტი - ორივე თუ მიუთითეს, „სააგენტო / აგენტი“
    AGENT_LEAD_F_AGENCY_AGENT => implode(' / ', array_filter([$agency, $agent], 'strlen')),
    // ავტომატურად შექმნილი დილი - წყაროს მხოლოდ ადმინი ცვლის
    'ORIGINATOR_ID'  => AGENT_LEAD_ORIGINATOR_ID,
    'ORIGIN_ID'      => AGENT_LEAD_ORIGIN_ID,
];
if ($isFix && !$agentLink) {
    $dealFields[AGENT_LEAD_F_FIX] = AGENT_LEAD_FIX_ENUM_ID;
}
// პირადი ლინკი: ლიდის ტიპი და, რეფერალზე, არჩეული პროექტი / ქონების ტიპი ("რომლით დაინტერესდა" ველებში)
if ($leadType !== '') {
    $typeEnumId = agentLeadTypeEnumId($leadType);
    if ($typeEnumId > 0) {
        $dealFields[AGENT_LEAD_F_TYPE] = $typeEnumId;
    }
    $dealFields += $referralDealFields;
}
$clientIp = agentLeadClientIp();
if ($clientIp !== '') {
    $dealFields[AGENT_LEAD_F_IP] = $clientIp;
}

$deal = new CCrmDeal(false);
$dealId = $deal->Add($dealFields, true, [
    'DISABLE_USER_FIELD_CHECK' => true,
    'REGISTER_SONET_EVENT'     => true,
    'CURRENT_USER'             => AGENT_LEAD_ASSIGNED_BY_ID,
]);

if (!is_numeric($dealId) || $dealId <= 0) {
    if ($authorizedHere) {
        $USER->Logout();
    }
    agentLeadRespond([
        'status'    => 500,
        'message'   => 'დილის შექმნა ვერ მოხერხდა: ' . $deal->LAST_ERROR,
        'contactId' => (int)$contactId,
    ], 500);
}

// პირადი ლინკით შექმნილი ლიდი: ვინ, რომელი IP-დან (ჩანს /custom/agent-links/ გვერდის ლოგში)
if ($agentLink) {
    agentLinksLog($agentLink['ID'], $agentLink['AGENCY'], $isReferral ? 'referral' : 'lead', ['DEAL_ID' => (int)$dealId, 'INFO' => implode(', ', $phones)]);
}

// ტაიმლაინის კომენტარი - UI-ში ეს ჩანს, არა მხოლოდ COMMENTS ველი
$timelineCommentId = agentLeadAddTimelineComment(
    (int)$dealId,
    $comments,
    AGENT_LEAD_ASSIGNED_BY_ID
);

// თუ Add-ზე COMMENTS არ ჩაჯდა, განახლებით მეორედ ვცდილობთ
if ($commentsHtml !== '') {
    $dealCheck = CCrmDeal::GetListEx(
        [],
        ['ID' => (int)$dealId, 'CHECK_PERMISSIONS' => 'N'],
        false,
        ['nTopCount' => 1],
        ['ID', 'COMMENTS']
    )->Fetch();

    $existingComments = trim((string)($dealCheck['COMMENTS'] ?? ''));
    if ($existingComments === '') {
        $dealUpdateFields = ['COMMENTS' => $commentsHtml];
        $dealUpdater = new CCrmDeal(false);
        $dealUpdater->Update((int)$dealId, $dealUpdateFields, true, true, [
            'DISABLE_USER_FIELD_CHECK' => true,
            'CURRENT_USER'             => AGENT_LEAD_ASSIGNED_BY_ID,
        ]);
    }
}

$workflowErrors = [];
$startedWorkflow = null;

// ყველა ლიდი (Fix-იც) სეილებზე თანაბრად ნაწილდება
try {
    $startedWorkflow = CBPDocument::StartWorkflow(
        AGENT_LEAD_WORKFLOW_ID,
        ['crm', 'CCrmDocumentDeal', 'DEAL_' . $dealId],
        [],
        $workflowErrors
    );
} catch (Exception $e) {
    $workflowErrors[] = $e->getMessage();
}

// ახალი კონტაქტიც იმ მენეჯერზე, ვისაც BP 89-მა დილი მიაწერა (BP სინქრონულად სრულდება)
if ($contactCreated) {
    $assignedDeal = CCrmDeal::GetListEx(
        [],
        ['ID' => (int)$dealId, 'CHECK_PERMISSIONS' => 'N'],
        false,
        ['nTopCount' => 1],
        ['ID', 'ASSIGNED_BY_ID']
    )->Fetch();

    $dealAssignedById = (int)($assignedDeal['ASSIGNED_BY_ID'] ?? 0);
    if ($dealAssignedById > 0 && $dealAssignedById !== $assignedById) {
        $contactAssignFields = ['ASSIGNED_BY_ID' => $dealAssignedById];
        $contactUpdater = new CCrmContact(false);
        $contactUpdater->Update((int)$contactId, $contactAssignFields, true, true, [
            'DISABLE_USER_FIELD_CHECK' => true,
            'CURRENT_USER'             => AGENT_LEAD_ASSIGNED_BY_ID,
        ]);
    }
}

if ($authorizedHere) {
    $USER->Logout();
}

$response = [
    'status'         => 200,
    'message'        => $agentLink ? ($isReferral ? 'რეფერალი გაიგზავნა' : 'ლიდი გაიგზავნა') : 'დილი წარმატებით შეიქმნა',
    'leadType'       => $leadType,
    'dealCreated'    => true,
    'contactCreated' => $contactCreated,
    'dealId'         => (int)$dealId,
    'contactId'      => (int)$contactId,
    'dealTitle'      => $dealTitle,
    'leadStatus'     => $leadStatus,
    'workflowId'     => AGENT_LEAD_WORKFLOW_ID,
    'commentId'      => (int)$timelineCommentId,
];

if (!$startedWorkflow) {
    $response['workflowWarning'] = 'პროცესი შესაძლოა არ გაეშვა';
    $response['workflowErrors']  = $workflowErrors;
}

agentLeadRespond($response);
