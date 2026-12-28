<?php
/**
 * აგენტის პირადი ლინკები: აგენტების რეესტრის (სია 24) თითო სააგენტოს თავისი ლინკი და პაროლი აგენტის ფორმაზე.
 *
 *   /custom/agent-landing/?k=<გასაღები>            პირადი ფორმა პაროლით (გვერდს page.php ამზადებს)
 *   /rest/public/addAgentLead.php?link=<გასაღები>  იგივე API: სააგენტო რეესტრიდან მოდის, IP ლოგში იწერება
 *   /custom/agent-links/                           მართვის გვერდი (ადმინი + AGENT_LINKS_MANAGER_IDS): გენერაცია, პაროლი, გათიშვა, ლოგი
 *
 * საერთო ფორმა (/custom/agent-landing/ გასაღების გარეშე) უცვლელად მუშაობს.
 * მონაცემები საკუთარ ცხრილებშია (mono_agent_link, _session, _log) და პორტალის სიებში არ ჩანს.
 * მიმდინარე პაროლი მართვის გვერდზე ჩანს (ველი PASS_PLAIN, მხოლოდ მართვის გვერდის მომხმარებლებისთვის); შესვლისას ჰეშით (PASS_HASH) მოწმდება.
 *
 * ლინკი მუშაობს, თუ ჩართულია და სააგენტოს რეესტრში ერთი მაინც აქტიური ჩანაწერი აქვს; სააგენტო რეესტრში
 * დასახელებით იძებნება (რეგისტრი და ზედმეტი ჰარები არ ითვლება), ისევე როგორც აგენტების მოდულში.
 *
 * ტექნიკური დაცვა (ბიზნეს წესი არ არის): AGENT_LINKS_MAX_FAILS არასწორი პაროლი ზედიზედ ლინკს
 * AGENT_LINKS_LOCK_MINUTES წუთით კეტავს; შესვლა ბრაუზერში AGENT_LINKS_SESSION_DAYS დღე ინახება.
 */

const AGENT_LINKS_REGISTRY_IBLOCK = 24;   // სააგენტოები
const AGENT_LINKS_PROP_ACTIVE     = 181;  // "აქტიური"
const AGENT_LINKS_ACTIVE_YES      = 98;   // "დიახ"
const AGENT_LINKS_PROP_ID_CODE    = 172;  // საიდენტიფიკაციო კოდი
const AGENT_LINKS_PROP_PROJECT    = 186;  // პროექტი (ტექსტი)
const AGENT_LINKS_PROP_FORM       = 570;  // "აგენტის ლინკზე ჩანს": ცარიელი ან "დიახ" = ჩანს (ქმნის custom/setup/agentFormProjects.php)
const AGENT_LINKS_FORM_NO         = 143;  // "არა"

const AGENT_LINKS_PAGE_URL        = '/custom/agent-landing/';
const AGENT_LINKS_COOKIE          = 'MAL_S';
const AGENT_LINKS_SESSION_DAYS    = 30;
const AGENT_LINKS_MAX_FAILS       = 5;
const AGENT_LINKS_LOCK_MINUTES    = 15;
const AGENT_LINKS_PASSWORD_LENGTH = 10;

// მართვის გვერდს (/custom/agent-links/) ადმინების გარდა ხსნიან: ნუკი პაიჭაძე (9), ლევან არქანია (12).
// იგივე სია ხედავს დილზე ფორმის IP-ის ველს (custom/setup/agentLeadFields.php). მოთხოვნა 2026-12-23.
const AGENT_LINKS_MANAGER_IDS = [9, 12];

// პირადი ფორმის რეფერალის ჩამონათვალები - დილის არსებული ველების მნიშვნელობები (წესები: rest/public/addAgentLead.php)
const AGENT_LINKS_F_PROJECT       = 'UF_CRM_1779276363555'; // დილი: რომელი პროექტით დაინტერესდა
const AGENT_LINKS_F_PROPERTY_TYPE  = 'UF_CRM_1779276558335'; // დილი: რა ტიპის ფართით დაინტერესდა

const AGENT_LINKS_T_LINK    = 'mono_agent_link';
const AGENT_LINKS_T_SESSION = 'mono_agent_link_session';
const AGENT_LINKS_T_LOG     = 'mono_agent_link_log';

/** მართვის გვერდის წვდომა: ადმინი ან AGENT_LINKS_MANAGER_IDS-ის მომხმარებელი. */
function agentLinksCanManage()
{
    global $USER;
    if (!is_object($USER) || !$USER->IsAuthorized()) {
        return false;
    }
    return $USER->IsAdmin() || in_array((int)$USER->GetID(), AGENT_LINKS_MANAGER_IDS, true);
}

/** დილის სიის ტიპის ველის მნიშვნელობები: ID => დასახელება (ფორმის ჩამონათვალისთვის და შემოწმებისთვის). */
function agentLinksDealEnum($fieldName)
{
    static $cache = [];
    if (isset($cache[$fieldName])) {
        return $cache[$fieldName];
    }
    $cache[$fieldName] = [];
    $field = \CUserTypeEntity::GetList([], ['ENTITY_ID' => 'CRM_DEAL', 'FIELD_NAME' => (string)$fieldName])->Fetch();
    if ($field) {
        $res = \CUserFieldEnum::GetList(['SORT' => 'ASC', 'ID' => 'ASC'], ['USER_FIELD_ID' => (int)$field['ID']]);
        while ($row = $res->Fetch()) {
            $cache[$fieldName][(int)$row['ID']] = (string)$row['VALUE'];
        }
    }
    return $cache[$fieldName];
}

/* ------------------------------------------------------------------ */
/* ბაზა                                                                */
/* ------------------------------------------------------------------ */

function agentLinksNow()
{
    return date('Y-m-d H:i:s');
}

function agentLinksQ($value)
{
    global $DB;
    return "'" . $DB->ForSql((string)$value) . "'";
}

function agentLinksExec($sql)
{
    global $DB;
    return (bool)$DB->Query($sql, true);
}

function agentLinksRows($sql)
{
    global $DB;
    $rows = [];
    $res = $DB->Query($sql, true);
    if ($res) {
        while ($row = $res->Fetch()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function agentLinksRow($sql)
{
    $rows = agentLinksRows($sql);
    return $rows ? $rows[0] : null;
}

/** ცხრილების შექმნა, თუ არ არსებობს. აბრუნებს ვერ შექმნილი ცხრილების სახელებს. */
function agentLinksInstall()
{
    $tables = [
        AGENT_LINKS_T_LINK => "
            ID INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            AGENT_KEY VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
            AGENCY_NAME VARCHAR(255) NOT NULL,
            TOKEN CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            PASS_HASH VARCHAR(255) NOT NULL,
            PASS_PLAIN VARCHAR(64) NOT NULL DEFAULT '',
            ACTIVE CHAR(1) NOT NULL DEFAULT 'Y',
            FAIL_COUNT INT NOT NULL DEFAULT 0,
            LOCK_UNTIL DATETIME NULL,
            CREATED_AT DATETIME NOT NULL,
            CREATED_BY INT NOT NULL DEFAULT 0,
            PASS_SET_AT DATETIME NOT NULL,
            PASS_SET_BY INT NOT NULL DEFAULT 0,
            LAST_LOGIN_AT DATETIME NULL,
            LAST_IP VARCHAR(64) NOT NULL DEFAULT '',
            UNIQUE KEY ux_agent_link_token (TOKEN),
            UNIQUE KEY ux_agent_link_agent (AGENT_KEY)",
        AGENT_LINKS_T_SESSION => "
            ID INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            LINK_ID INT UNSIGNED NOT NULL,
            SID_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            CREATED_AT DATETIME NOT NULL,
            EXPIRES_AT DATETIME NOT NULL,
            IP VARCHAR(64) NOT NULL DEFAULT '',
            UNIQUE KEY ux_agent_link_sid (SID_HASH),
            KEY ix_agent_link_session_link (LINK_ID)",
        AGENT_LINKS_T_LOG => "
            ID INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            LINK_ID INT UNSIGNED NOT NULL DEFAULT 0,
            AGENCY_NAME VARCHAR(255) NOT NULL DEFAULT '',
            ACTION VARCHAR(20) NOT NULL,
            IP VARCHAR(64) NOT NULL DEFAULT '',
            IP_FWD VARCHAR(255) NOT NULL DEFAULT '',
            UA VARCHAR(255) NOT NULL DEFAULT '',
            LANG VARCHAR(64) NOT NULL DEFAULT '',
            DEAL_ID INT UNSIGNED NOT NULL DEFAULT 0,
            INFO VARCHAR(500) NOT NULL DEFAULT '',
            CREATED_AT DATETIME NOT NULL,
            KEY ix_agent_link_log_link (LINK_ID, ID),
            KEY ix_agent_link_log_ip (IP)",
    ];

    $failed = [];
    foreach ($tables as $name => $columns) {
        $sql = 'CREATE TABLE IF NOT EXISTS ' . $name . ' (' . $columns . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
        if (!agentLinksExec($sql)) {
            $failed[] = $name;
        }
    }

    // 2026-12-23-მდე შექმნილ ცხრილს პაროლის ველი აკლია (პაროლი მხოლოდ ჰეშად ინახებოდა)
    if (!in_array(AGENT_LINKS_T_LINK, $failed, true)
        && !agentLinksRow('SHOW COLUMNS FROM ' . AGENT_LINKS_T_LINK . " LIKE 'PASS_PLAIN'")
        && !agentLinksExec('ALTER TABLE ' . AGENT_LINKS_T_LINK . " ADD COLUMN PASS_PLAIN VARCHAR(64) NOT NULL DEFAULT '' AFTER PASS_HASH")) {
        $failed[] = AGENT_LINKS_T_LINK . '.PASS_PLAIN';
    }
    // ვინ შეცვალა პაროლი: ველი მოგვიანებით დაემატა. სადაც პაროლი არ შეცვლილა, ავტორი ლინკის შემქმნელია;
    // მანამდე შეცვლილ პაროლებზე ავტორი უცნობია (0) და გვერდზე სახელი არ ჩანს
    if (!in_array(AGENT_LINKS_T_LINK, $failed, true)
        && !agentLinksRow('SHOW COLUMNS FROM ' . AGENT_LINKS_T_LINK . " LIKE 'PASS_SET_BY'")) {
        if (agentLinksExec('ALTER TABLE ' . AGENT_LINKS_T_LINK . ' ADD COLUMN PASS_SET_BY INT NOT NULL DEFAULT 0 AFTER PASS_SET_AT')) {
            agentLinksExec('UPDATE ' . AGENT_LINKS_T_LINK . ' SET PASS_SET_BY = CREATED_BY WHERE PASS_SET_AT = CREATED_AT');
        } else {
            $failed[] = AGENT_LINKS_T_LINK . '.PASS_SET_BY';
        }
    }
    // ლოგს თავიდან ბრაუზერის ენის ველი არ ჰქონდა
    if (!in_array(AGENT_LINKS_T_LOG, $failed, true)
        && !agentLinksRow('SHOW COLUMNS FROM ' . AGENT_LINKS_T_LOG . " LIKE 'LANG'")
        && !agentLinksExec('ALTER TABLE ' . AGENT_LINKS_T_LOG . " ADD COLUMN LANG VARCHAR(64) NOT NULL DEFAULT '' AFTER UA")) {
        $failed[] = AGENT_LINKS_T_LOG . '.LANG';
    }
    return $failed;
}

/* ------------------------------------------------------------------ */
/* რეესტრი (სია 24)                                                    */
/* ------------------------------------------------------------------ */

function agentLinksCleanName($name)
{
    return trim((string)preg_replace('/\s+/u', ' ', (string)$name));
}

/** სააგენტოს გასაღები: დასახელება პატარა ასოებით, ზედმეტი ჰარების გარეშე (როგორც აგენტების მოდულში). */
function agentLinksKey($name)
{
    return mb_substr(mb_strtolower(agentLinksCleanName($name)), 0, 255);
}

/** პროექტის სახელი შედარებისთვის (როგორც აგენტების მოდულში): რეესტრში "Green City" წერია, დილის ველში "Green city". */
function agentLinksProjectKey($name)
{
    return mb_strtolower(agentLinksCleanName($name));
}

/**
 * რეესტრის სააგენტოები: გასაღები => ['KEY', 'NAME', 'ID_CODE', 'ROWS', 'ACTIVE_ROWS', 'FORM_PROJECTS'].
 * რეესტრში ერთ სააგენტოს თითო პროექტზე თითო ჩანაწერი აქვს; აქტიურია, თუ ერთი მაინც აქტიურია.
 * FORM_PROJECTS: პროექტები, რომლებიც სააგენტოს პირად ფორმაზე ჩანს (agentLinksProjectKey => true): ჩანაწერი
 * აქტიურია და ველი "აგენტის ლინკზე ჩანს" არ არის "არა".
 */
function agentLinksRegistry()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = [];
    if (!CModule::IncludeModule('iblock')) {
        return $cache;
    }

    $activeField = 'PROPERTY_' . AGENT_LINKS_PROP_ACTIVE;
    $codeField   = 'PROPERTY_' . AGENT_LINKS_PROP_ID_CODE;
    $projectField = 'PROPERTY_' . AGENT_LINKS_PROP_PROJECT;
    $formField   = 'PROPERTY_' . AGENT_LINKS_PROP_FORM;
    $res = CIBlockElement::GetList(
        ['NAME' => 'ASC', 'ID' => 'ASC'],
        ['IBLOCK_ID' => AGENT_LINKS_REGISTRY_IBLOCK, 'CHECK_PERMISSIONS' => 'N'],
        false,
        false,
        ['ID', 'NAME', $activeField, $codeField, $projectField, $formField]
    );
    while ($row = $res->Fetch()) {
        $name = agentLinksCleanName($row['NAME']);
        $key = agentLinksKey($name);
        if ($key === '') {
            continue;
        }
        if (!isset($cache[$key])) {
            $cache[$key] = ['KEY' => $key, 'NAME' => $name, 'ID_CODE' => '', 'ROWS' => 0, 'ACTIVE_ROWS' => 0, 'FORM_PROJECTS' => []];
        }
        $cache[$key]['ROWS']++;
        if ((int)($row[$activeField . '_ENUM_ID'] ?? 0) === AGENT_LINKS_ACTIVE_YES) {
            $cache[$key]['ACTIVE_ROWS']++;
            $projectKey = agentLinksProjectKey($row[$projectField . '_VALUE'] ?? '');
            if ($projectKey !== '' && (int)($row[$formField . '_ENUM_ID'] ?? 0) !== AGENT_LINKS_FORM_NO) {
                $cache[$key]['FORM_PROJECTS'][$projectKey] = true;
            }
        }
        $code = trim((string)($row[$codeField . '_VALUE'] ?? ''));
        if ($cache[$key]['ID_CODE'] === '' && $code !== '') {
            $cache[$key]['ID_CODE'] = $code;
        }
    }
    return $cache;
}

/**
 * პროექტები, რომლებიც სააგენტოს პირად ფორმაზე ჩანს: რეესტრში ამ პროექტზე აქტიური ჩანაწერი აქვს და ის
 * ფორმიდან დამალული არ არის (ველი "აგენტის ლინკზე ჩანს", იმართება აგენტების მოდულის რეესტრიდან).
 * დილის პროექტის ველის ID => დასახელება. პირადი ფორმის რეფერალის პროექტების ჩამონათვალი და მისი შემოწმება
 * (addAgentLead.php) ამას იყენებს. სახელები ზუსტად უნდა ემთხვეოდეს (ასოების ზომისა და ზედმეტი ჰარების გარდა).
 */
function agentLinksFormProjects($agencyName)
{
    $agency = agentLinksRegistry()[agentLinksKey($agencyName)] ?? null;
    if (!$agency) {
        return [];
    }
    $projects = [];
    foreach (agentLinksDealEnum(AGENT_LINKS_F_PROJECT) as $id => $name) {
        if (isset($agency['FORM_PROJECTS'][agentLinksProjectKey($name)])) {
            $projects[$id] = $name;
        }
    }
    return $projects;
}

/* ------------------------------------------------------------------ */
/* ლინკები                                                             */
/* ------------------------------------------------------------------ */

function agentLinksByToken($token)
{
    if (!is_string($token) || !preg_match('/^[a-f0-9]{32}$/', $token)) {
        return null;
    }
    return agentLinksRow('SELECT * FROM ' . AGENT_LINKS_T_LINK . ' WHERE TOKEN = ' . agentLinksQ($token));
}

function agentLinksById($id)
{
    return agentLinksRow('SELECT * FROM ' . AGENT_LINKS_T_LINK . ' WHERE ID = ' . (int)$id);
}

/** ყველა ლინკი: სააგენტოს გასაღები => ჩანაწერი. */
function agentLinksAll()
{
    $links = [];
    foreach (agentLinksRows('SELECT * FROM ' . AGENT_LINKS_T_LINK . ' ORDER BY AGENCY_NAME') as $row) {
        $links[$row['AGENT_KEY']] = $row;
    }
    return $links;
}

/** სააგენტოს დასახელება რეესტრიდან, თუ ლინკი მუშაობს (ჩართულია და სააგენტო აქტიურია); თუ არა - ''. */
function agentLinksUsableName(array $link)
{
    if ($link['ACTIVE'] !== 'Y') {
        return '';
    }
    $agency = agentLinksRegistry()[$link['AGENT_KEY']] ?? null;
    if (!$agency || $agency['ACTIVE_ROWS'] <= 0) {
        return '';
    }
    return $agency['NAME'];
}

function agentLinksUrl($token)
{
    return AGENT_LINKS_PAGE_URL . '?k=' . $token;
}

/** პორტალის მისამართი სრული ლინკისთვის (სერვერი Host-ში ზოგჯერ პორტსაც აყოლებს: "crm.monolith.ge:443"). */
function agentLinksBaseUrl()
{
    return 'https://' . preg_replace('/:(443|80)$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
}

function agentLinksNewPassword()
{
    // მსგავსი სიმბოლოების გარეშე (0/O, 1/l/I)
    $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $password = '';
    for ($i = 0; $i < AGENT_LINKS_PASSWORD_LENGTH; $i++) {
        $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $password;
}

/**
 * ახალი ლინკი სააგენტოსთვის. აბრუნებს ['link' => ჩანაწერი, 'password' => პაროლი] ან ['error' => ტექსტი].
 * პაროლი ინახება ჰეშად (შესვლისთვის) და ღიად (მართვის გვერდზე საჩვენებლად).
 */
function agentLinksCreate($key, $userId)
{
    global $DB;
    $agency = agentLinksRegistry()[(string)$key] ?? null;
    if (!$agency) {
        return ['error' => 'სააგენტო რეესტრში ვერ მოიძებნა'];
    }
    if ($agency['ACTIVE_ROWS'] <= 0) {
        return ['error' => 'სააგენტოს რეესტრში აქტიური ჩანაწერი არ აქვს'];
    }
    if (agentLinksRow('SELECT ID FROM ' . AGENT_LINKS_T_LINK . ' WHERE AGENT_KEY = ' . agentLinksQ($agency['KEY']))) {
        return ['error' => 'ამ სააგენტოს ლინკი უკვე აქვს'];
    }

    $password = agentLinksNewPassword();
    $now = agentLinksNow();
    $ok = agentLinksExec(
        'INSERT INTO ' . AGENT_LINKS_T_LINK . ' (AGENT_KEY, AGENCY_NAME, TOKEN, PASS_HASH, PASS_PLAIN, ACTIVE, CREATED_AT, CREATED_BY, PASS_SET_AT, PASS_SET_BY) VALUES ('
        . agentLinksQ($agency['KEY']) . ', '
        . agentLinksQ(mb_substr($agency['NAME'], 0, 255)) . ', '
        . agentLinksQ(bin2hex(random_bytes(16))) . ', '
        . agentLinksQ(password_hash($password, PASSWORD_DEFAULT)) . ', '
        . agentLinksQ($password) . ", 'Y', "
        . agentLinksQ($now) . ', ' . (int)$userId . ', ' . agentLinksQ($now) . ', ' . (int)$userId . ')'
    );
    $link = $ok ? agentLinksById((int)$DB->LastID()) : null;
    if (!$link) {
        return ['error' => 'ლინკი ვერ შეიქმნა'];
    }
    return ['link' => $link, 'password' => $password];
}

/** ახალი პაროლი ($userId - ვინ შეცვალა): ძველი შესვლები უქმდება, დაბლოკვა იხსნება. აბრუნებს პაროლს ან ''. */
function agentLinksResetPassword($id, $userId)
{
    $id = (int)$id;
    if (!agentLinksById($id)) {
        return '';
    }
    $password = agentLinksNewPassword();
    $ok = agentLinksExec(
        'UPDATE ' . AGENT_LINKS_T_LINK . ' SET PASS_HASH = ' . agentLinksQ(password_hash($password, PASSWORD_DEFAULT))
        . ', PASS_PLAIN = ' . agentLinksQ($password) . ', PASS_SET_AT = ' . agentLinksQ(agentLinksNow())
        . ', PASS_SET_BY = ' . (int)$userId . ', FAIL_COUNT = 0, LOCK_UNTIL = NULL WHERE ID = ' . $id
    );
    if (!$ok) {
        return '';
    }
    agentLinksExec('DELETE FROM ' . AGENT_LINKS_T_SESSION . ' WHERE LINK_ID = ' . $id);
    return $password;
}

/** ლინკის ჩართვა / გათიშვა. გათიშვისას მიმდინარე შესვლებიც უქმდება. */
function agentLinksSetActive($id, $active)
{
    $id = (int)$id;
    $ok = agentLinksExec('UPDATE ' . AGENT_LINKS_T_LINK . " SET ACTIVE = '" . ($active ? 'Y' : 'N') . "' WHERE ID = " . $id);
    if ($ok && !$active) {
        agentLinksExec('DELETE FROM ' . AGENT_LINKS_T_SESSION . ' WHERE LINK_ID = ' . $id);
    }
    return $ok;
}

/** ლინკის წაშლა შესვლებთან ერთად. ლოგი რჩება. */
function agentLinksDelete($id)
{
    $id = (int)$id;
    agentLinksExec('DELETE FROM ' . AGENT_LINKS_T_SESSION . ' WHERE LINK_ID = ' . $id);
    return agentLinksExec('DELETE FROM ' . AGENT_LINKS_T_LINK . ' WHERE ID = ' . $id);
}

/* ------------------------------------------------------------------ */
/* IP და ლოგი                                                          */
/* ------------------------------------------------------------------ */

/** [IP, რომლითაც მოთხოვნა სერვერზე მოვიდა; X-Forwarded-For სათაური, როგორც მოვიდა]. */
function agentLinksClientIp()
{
    return [
        mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64),
        mb_substr((string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''), 0, 255),
    ];
}

/** ლოგის ჩანაწერი. მოქმედებები: login, login_fail, lock, logout, lead, referral, blocked. შეცდომა ფორმას არ აჩერებს. */
function agentLinksLog($linkId, $agencyName, $action, array $extra = [])
{
    try {
        [$ip, $forwarded] = agentLinksClientIp();
        agentLinksExec(
            'INSERT INTO ' . AGENT_LINKS_T_LOG . ' (LINK_ID, AGENCY_NAME, ACTION, IP, IP_FWD, UA, LANG, DEAL_ID, INFO, CREATED_AT) VALUES ('
            . (int)$linkId . ', '
            . agentLinksQ(mb_substr((string)$agencyName, 0, 255)) . ', '
            . agentLinksQ(mb_substr((string)$action, 0, 20)) . ', '
            . agentLinksQ($ip) . ', '
            . agentLinksQ($forwarded) . ', '
            . agentLinksQ(mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)) . ', '
            . agentLinksQ(mb_substr((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), 0, 64)) . ', '
            . (int)($extra['DEAL_ID'] ?? 0) . ', '
            . agentLinksQ(mb_substr((string)($extra['INFO'] ?? ''), 0, 500)) . ', '
            . agentLinksQ(agentLinksNow()) . ')'
        );
    } catch (\Throwable $e) {
        // ლოგის შეცდომამ ფორმის მუშაობა არ უნდა შეცვალოს
    }
}

function agentLinksLogRows($limit)
{
    return agentLinksRows('SELECT * FROM ' . AGENT_LINKS_T_LOG . ' ORDER BY ID DESC LIMIT ' . max(1, (int)$limit));
}

/* ------------------------------------------------------------------ */
/* ლოგის წაკითხვა: რა ჩანს შესვლიდან                                    */
/* ------------------------------------------------------------------ */

/**
 * ბრაუზერის ხელმოწერა (User-Agent) გასაგებად: "კომპიუტერი, Windows 10/11, Chrome 131".
 * ხელმოწერას ბრაუზერი თვითონ აგზავნის და მისი შეცვლა შეიძლება - ეს მინიშნებაა, არა მტკიცებულება.
 */
function agentLinksDevice($ua)
{
    $ua = (string)$ua;
    if ($ua === '') {
        return '';
    }

    if (preg_match('/iPad|Tablet|Android(?!.*Mobile)/i', $ua)) {
        $type = 'ტაბლეტი';
    } elseif (preg_match('/iPhone|iPod|Android|Mobile|Windows Phone/i', $ua)) {
        $type = 'ტელეფონი';
    } else {
        $type = 'კომპიუტერი';
    }

    $os = '';
    if (preg_match('/Windows NT (\d+\.\d+)/', $ua, $m)) {
        $os = ['10.0' => 'Windows 10/11', '6.3' => 'Windows 8', '6.2' => 'Windows 8', '6.1' => 'Windows 7'][$m[1]] ?? 'Windows';
    } elseif (preg_match('/(?:iPhone|CPU) OS (\d+)/', $ua, $m)) {
        $os = 'iOS ' . $m[1];
    } elseif (preg_match('/Android (\d+)/', $ua, $m)) {
        $os = 'Android ' . $m[1];
    } elseif (strpos($ua, 'Mac OS X') !== false) {
        $os = 'macOS';
    } elseif (stripos($ua, 'Linux') !== false) {
        $os = 'Linux';
    }

    // თანმიმდევრობას მნიშვნელობა აქვს: Edge / Opera / Yandex ხელმოწერაში "Chrome"-საც წერენ, Chrome კი "Safari"-ს
    $browser = '';
    $known = [
        '/(?:FBAN|FBAV)/'                  => 'Facebook-ის აპლიკაცია',
        '/Instagram/'                      => 'Instagram-ის აპლიკაცია',
        '/(?:Edg|EdgA|EdgiOS)\/(\d+)/'     => 'Edge',
        '/OPR\/(\d+)/'                     => 'Opera',
        '/YaBrowser\/(\d+)/'               => 'Yandex',
        '/SamsungBrowser\/(\d+)/'          => 'Samsung Internet',
        '/(?:Firefox|FxiOS)\/(\d+)/'       => 'Firefox',
        '/(?:Chrome|CriOS)\/(\d+)/'        => 'Chrome',
        '/Version\/(\d+)[^ ]* .*Safari/'   => 'Safari',
    ];
    foreach ($known as $pattern => $name) {
        if (preg_match($pattern, $ua, $m)) {
            $browser = $name . (isset($m[1]) ? ' ' . $m[1] : '');
            break;
        }
    }
    if ($browser === '' && preg_match('/^(curl|Wget|python|Go-http|okhttp|PostmanRuntime|Java)|WindowsPowerShell/i', $ua, $m)) {
        // ფორმა ბრაუზერით კი არა, პროგრამით ივსება
        $browser = 'პროგრამა, არა ბრაუზერი';
    }

    return implode(', ', array_filter([$type, $os, $browser], 'strlen'));
}

/** ბრაუზერის პირველი ენა (Accept-Language სათაურიდან) ქართულად; უცნობი კოდი ისე ბრუნდება, როგორც მოვიდა. */
function agentLinksLanguageName($header)
{
    if (!preg_match('/^\s*([a-zA-Z]{2,3})\b/', (string)$header, $m)) {
        return '';
    }
    $code = strtolower($m[1]);
    $names = [
        'ka' => 'ქართული', 'ru' => 'რუსული', 'en' => 'ინგლისური', 'tr' => 'თურქული', 'hy' => 'სომხური',
        'az' => 'აზერბაიჯანული', 'uk' => 'უკრაინული', 'he' => 'ებრაული', 'ar' => 'არაბული', 'fa' => 'სპარსული',
        'de' => 'გერმანული', 'fr' => 'ფრანგული', 'zh' => 'ჩინური', 'kk' => 'ყაზახური', 'be' => 'ბელარუსული',
    ];
    return $names[$code] ?? $code;
}

/**
 * ქვეყანა IP-ით, სერვერზე დაყენებული ადგილობრივი ბაზიდან (PHP geoip). გარე სერვისს არ მიმართავს, ამიტომ
 * მხოლოდ ქვეყანაა (ქალაქი ამ ბაზაში არ არის) და დაახლოებითია. ვერ დადგინდა - ''.
 */
function agentLinksCountry($ip)
{
    static $cache = [];
    $ip = (string)$ip;
    if ($ip === '' || !function_exists('geoip_country_name_by_name') || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return '';
    }
    if (!isset($cache[$ip])) {
        $name = @geoip_country_name_by_name($ip);
        $cache[$ip] = is_string($name) ? ($name === 'Georgia' ? 'საქართველო' : $name) : '';
    }
    return $cache[$ip];
}

/** პორტალის მომხმარებლების სახელები: ID => "სახელი გვარი" (სახელის გარეშე - ლოგინი). */
function agentLinksUserNames(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $names = [];
    if (!$ids) {
        return $names;
    }
    $users = \Bitrix\Main\UserTable::getList([
        'select' => ['ID', 'NAME', 'LAST_NAME', 'LOGIN'],
        'filter' => ['@ID' => $ids],
    ]);
    while ($user = $users->fetch()) {
        $name = trim($user['NAME'] . ' ' . $user['LAST_NAME']);
        $names[(int)$user['ID']] = $name !== '' ? $name : $user['LOGIN'];
    }
    return $names;
}

/**
 * პორტალის თანამშრომლები, რომლებიც ამ IP-ებიდან შევიდნენ პორტალზე: IP => [სახელი გვარი, ...].
 * წყარო: პორტალის ჟურნალი b_event_log (USER_AUTHORIZE), რომელიც დაახლოებით ბოლო 7 დღეს ინახავს.
 * /rest/ მისამართები არ ითვლება: იქ საჯარო სკრიპტები და ვებჰუკები ადმინის სახელით ავტორიზდება ნებისმიერი IP-დან
 * (მათ შორის თავად აგენტის ფორმა), ამიტომ ისინი თანამშრომლის შესვლას არ ნიშნავს. არც ის ითვლება, როცა ადმინი
 * მომხმარებლების სიიდან სხვა თანამშრომლის სახელით შედის (user_admin.php ... action=authorize): ჟურნალში ეს იმ
 * თანამშრომლის შესვლად იწერება, თუმცა IP ადმინისაა.
 */
function agentLinksStaffByIp(array $ips)
{
    $ips = array_values(array_unique(array_filter(array_map('strval', $ips), 'strlen')));
    if (!$ips) {
        return [];
    }
    $rows = agentLinksRows(
        "SELECT REMOTE_ADDR, ITEM_ID FROM b_event_log WHERE AUDIT_TYPE_ID = 'USER_AUTHORIZE'"
        . ' AND REMOTE_ADDR IN (' . implode(', ', array_map('agentLinksQ', $ips)) . ')'
        . " AND REQUEST_URI NOT LIKE '/rest/%' AND REQUEST_URI NOT LIKE '%action=authorize%' GROUP BY REMOTE_ADDR, ITEM_ID"
    );
    $names = agentLinksUserNames(array_column($rows, 'ITEM_ID'));

    $result = [];
    foreach ($rows as $row) {
        $name = $names[(int)$row['ITEM_ID']] ?? '';
        if ($name !== '') {
            $result[$row['REMOTE_ADDR']][] = $name;
        }
    }
    foreach ($result as $ip => $list) {
        sort($list);
        $result[$ip] = $list;
    }
    return $result;
}

/** IP => სააგენტოები, რომლებიც ლოგში ამ IP-დან ფიქსირდება (მთელი ლოგით, არა მხოლოდ ბოლო ჩანაწერებით). */
function agentLinksAgenciesByIp()
{
    $result = [];
    $rows = agentLinksRows(
        'SELECT IP, AGENCY_NAME FROM ' . AGENT_LINKS_T_LOG . " WHERE IP <> '' AND AGENCY_NAME <> '' GROUP BY IP, AGENCY_NAME ORDER BY AGENCY_NAME"
    );
    foreach ($rows as $row) {
        $result[$row['IP']][] = $row['AGENCY_NAME'];
    }
    return $result;
}

/* ------------------------------------------------------------------ */
/* შესვლა                                                              */
/* ------------------------------------------------------------------ */

function agentLinksSetCookie($value, $expires)
{
    setcookie(AGENT_LINKS_COOKIE, $value, [
        'expires'  => $expires,
        'path'     => '/',
        'secure'   => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function agentLinksCookieHash()
{
    $sid = (string)($_COOKIE[AGENT_LINKS_COOKIE] ?? '');
    return preg_match('/^[a-f0-9]{48}$/', $sid) ? hash('sha256', $sid) : '';
}

/** ლინკის ჩანაწერი, რომელზეც ეს ბრაუზერი შესულია (cookie-ით), ან null. */
function agentLinksSessionLink()
{
    $hash = agentLinksCookieHash();
    if ($hash === '') {
        return null;
    }
    return agentLinksRow(
        'SELECT L.* FROM ' . AGENT_LINKS_T_SESSION . ' S INNER JOIN ' . AGENT_LINKS_T_LINK . ' L ON L.ID = S.LINK_ID'
        . ' WHERE S.SID_HASH = ' . agentLinksQ($hash) . ' AND S.EXPIRES_AT > ' . agentLinksQ(agentLinksNow())
    );
}

/** პაროლის შემოწმება და შესვლა. აბრუნებს '' (შევიდა) ან შეცდომის ტექსტს. */
function agentLinksLogin(array $link, $agencyName, $password)
{
    $id = (int)$link['ID'];
    $lockText = 'პაროლი რამდენჯერმე არასწორად შეიყვანეს. სცადეთ ' . AGENT_LINKS_LOCK_MINUTES . ' წუთის შემდეგ.';

    if (!empty($link['LOCK_UNTIL']) && strtotime((string)$link['LOCK_UNTIL']) > time()) {
        return $lockText;
    }

    if (!is_string($password) || $password === '' || !password_verify($password, (string)$link['PASS_HASH'])) {
        $fails = (int)$link['FAIL_COUNT'] + 1;
        if ($fails >= AGENT_LINKS_MAX_FAILS) {
            agentLinksExec(
                'UPDATE ' . AGENT_LINKS_T_LINK . ' SET FAIL_COUNT = 0, LOCK_UNTIL = '
                . agentLinksQ(date('Y-m-d H:i:s', time() + 60 * AGENT_LINKS_LOCK_MINUTES)) . ' WHERE ID = ' . $id
            );
            agentLinksLog($id, $agencyName, 'lock');
            return $lockText;
        }
        agentLinksExec('UPDATE ' . AGENT_LINKS_T_LINK . ' SET FAIL_COUNT = ' . $fails . ' WHERE ID = ' . $id);
        agentLinksLog($id, $agencyName, 'login_fail');
        return 'პაროლი არასწორია.';
    }

    [$ip] = agentLinksClientIp();
    $sid = bin2hex(random_bytes(24));
    $expires = time() + 86400 * AGENT_LINKS_SESSION_DAYS;
    $ok = agentLinksExec(
        'INSERT INTO ' . AGENT_LINKS_T_SESSION . ' (LINK_ID, SID_HASH, CREATED_AT, EXPIRES_AT, IP) VALUES ('
        . $id . ', ' . agentLinksQ(hash('sha256', $sid)) . ', ' . agentLinksQ(agentLinksNow()) . ', '
        . agentLinksQ(date('Y-m-d H:i:s', $expires)) . ', ' . agentLinksQ($ip) . ')'
    );
    if (!$ok) {
        return 'შესვლა ვერ მოხერხდა. სცადეთ თავიდან.';
    }
    agentLinksSetCookie($sid, $expires);
    agentLinksExec(
        'UPDATE ' . AGENT_LINKS_T_LINK . ' SET FAIL_COUNT = 0, LOCK_UNTIL = NULL, LAST_LOGIN_AT = ' . agentLinksQ(agentLinksNow())
        . ', LAST_IP = ' . agentLinksQ($ip) . ' WHERE ID = ' . $id
    );
    // ვადაგასული შესვლების გასუფთავება
    agentLinksExec('DELETE FROM ' . AGENT_LINKS_T_SESSION . ' WHERE EXPIRES_AT < ' . agentLinksQ(agentLinksNow()));
    agentLinksLog($id, $agencyName, 'login');
    return '';
}

function agentLinksLogout()
{
    $hash = agentLinksCookieHash();
    if ($hash !== '') {
        $link = agentLinksSessionLink();
        agentLinksExec('DELETE FROM ' . AGENT_LINKS_T_SESSION . ' WHERE SID_HASH = ' . agentLinksQ($hash));
        if ($link) {
            agentLinksLog((int)$link['ID'], (string)$link['AGENCY_NAME'], 'logout');
        }
    }
    agentLinksSetCookie('', time() - 86400);
}

function agentLinksAuthResult(array $link, $agencyName)
{
    return ['ID' => (int)$link['ID'], 'TOKEN' => (string)$link['TOKEN'], 'AGENCY' => (string)$agencyName];
}

/**
 * API-ის მოთხოვნა (?link=<გასაღები> + შესვლის cookie). აბრუნებს ['ID', 'TOKEN', 'AGENCY'] ან null,
 * თუ ბრაუზერი ამ ლინკზე შესული არ არის, ლინკი გათიშულია ან სააგენტო აღარ არის აქტიური.
 */
function agentLinksApiAuth($token)
{
    $link = agentLinksSessionLink();
    if (!$link || !is_string($token) || !hash_equals((string)$link['TOKEN'], $token)) {
        return null;
    }
    $name = agentLinksUsableName($link);
    return $name === '' ? null : agentLinksAuthResult($link, $name);
}

/* ------------------------------------------------------------------ */
/* პირადი გვერდი                                                       */
/* ------------------------------------------------------------------ */

function agentLinksEsc($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/** პატარა გვერდი ფორმის სტილში (პაროლის ფანჯარა, "ლინკი არ მუშაობს"). სკრიპტს ასრულებს. */
function agentLinksScreen($title, $innerHtml)
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    ?>
<!DOCTYPE html>
<html lang="ka">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>მონოლით ჯგუფი - აგენტის ფორმა</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Georgian:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    html, body { min-height: 100%; }
    body {
      font-family: "Noto Sans Georgian", sans-serif;
      color: #0b2438;
      background:
        radial-gradient(1200px 600px at 10% -10%, rgba(33, 71, 102, 0.18), transparent 55%),
        radial-gradient(900px 500px at 100% 0%, rgba(1, 53, 88, 0.14), transparent 50%),
        linear-gradient(165deg, #f4f7fa, #e8eef4);
      line-height: 1.45;
    }
    .page { width: min(440px, calc(100% - 32px)); margin: 0 auto; padding: 56px 0 64px; }
    .brand { text-align: center; margin-bottom: 28px; }
    .brand img { width: min(240px, 70vw); height: auto; display: inline-block; }
    .brand p { margin-top: 14px; color: rgb(33, 71, 102); font-size: 0.98rem; font-weight: 500; }
    .panel {
      background: #fff;
      border: 1px solid rgba(1, 53, 88, 0.08);
      border-radius: 22px;
      box-shadow: 0 18px 50px rgba(1, 53, 88, 0.12);
      padding: 28px 28px 26px;
    }
    h1 { font-size: 1.12rem; font-weight: 700; color: rgb(1, 53, 88); margin-bottom: 6px; }
    .agency { color: rgb(33, 71, 102); font-weight: 600; margin-bottom: 18px; overflow-wrap: anywhere; }
    p.text { color: #5a7388; font-size: 0.95rem; }
    label { display: block; margin-bottom: 7px; font-size: 0.86rem; font-weight: 600; color: rgb(33, 71, 102); }
    input[type="password"] {
      width: 100%;
      border: 1px solid rgba(1, 53, 88, 0.16);
      background: #fbfcfd;
      color: #0b2438;
      border-radius: 14px;
      padding: 13px 14px;
      font: inherit;
      font-size: 1rem;
      outline: none;
    }
    input[type="password"]:focus { border-color: rgb(33, 71, 102); background: #fff; box-shadow: 0 0 0 4px rgba(1, 53, 88, 0.08); }
    button {
      width: 100%;
      margin-top: 16px;
      border: 0;
      border-radius: 14px;
      padding: 14px 16px;
      background: rgb(1, 53, 88);
      color: #fff;
      font: inherit;
      font-weight: 700;
      cursor: pointer;
    }
    button:hover { background: rgb(33, 71, 102); }
    .error {
      margin-top: 14px;
      padding: 11px 13px;
      border-radius: 12px;
      background: rgba(155, 44, 44, 0.08);
      border: 1px solid rgba(155, 44, 44, 0.18);
      color: #9b2c2c;
      font-size: 0.92rem;
      font-weight: 600;
    }
  </style>
</head>
<body>
  <main class="page">
    <header class="brand">
      <img src="<?= agentLinksEsc(AGENT_LINKS_PAGE_URL) ?>assets/logo.png" alt="მონოლით ჯგუფი">
      <p>აგენტებისა და ბროკერებისთვის</p>
    </header>
    <section class="panel">
      <h1><?= agentLinksEsc($title) ?></h1>
      <?= $innerHtml ?>
    </section>
  </main>
</body>
</html>
    <?php
    exit;
}

/**
 * პირადი გვერდის გახსნა (?k=<გასაღები>): არასწორ / გათიშულ ლინკზე ან არააქტიურ სააგენტოზე აჩვენებს
 * შეტყობინებას, შეუსვლელ ბრაუზერს - პაროლის ფანჯარას (ორივე შემთხვევაში სკრიპტი აქ სრულდება).
 * შესულ ბრაუზერზე აბრუნებს ['ID', 'TOKEN', 'AGENCY'] და ფორმა ჩვეულებრივ იხატება.
 */
function agentLinksPage($token)
{
    $link = agentLinksByToken($token);
    $name = $link ? agentLinksUsableName($link) : '';
    if (!$link || $name === '') {
        agentLinksScreen(
            'ლინკი არ მუშაობს',
            '<p class="text">ეს ლინკი არასწორია ან გათიშულია. ახალი ლინკისთვის დაუკავშირდით მონოლით ჯგუფს.</p>'
        );
    }

    $self = agentLinksUrl($link['TOKEN']);
    if (isset($_GET['logout'])) {
        agentLinksLogout();
        header('Location: ' . $self);
        exit;
    }

    $error = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $error = agentLinksLogin($link, $name, $_POST['password'] ?? '');
        if ($error === '') {
            header('Location: ' . $self);
            exit;
        }
    } else {
        $session = agentLinksSessionLink();
        if ($session && (int)$session['ID'] === (int)$link['ID']) {
            return agentLinksAuthResult($link, $name);
        }
    }

    agentLinksScreen(
        'აგენტის ფორმა',
        '<p class="agency">' . agentLinksEsc($name) . '</p>'
        . '<form method="post" action="' . agentLinksEsc($self) . '" autocomplete="off">'
        . '<label for="password">პაროლი</label>'
        . '<input type="password" id="password" name="password" autocomplete="current-password" required autofocus>'
        . '<button type="submit">შესვლა</button>'
        . ($error !== '' ? '<div class="error" role="alert">' . agentLinksEsc($error) . '</div>' : '')
        . '</form>'
    );
}
