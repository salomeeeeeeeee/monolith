<?php
/**
 * აგენტის ფორმა: დილის ველები "ლიდის ტიპი" და "IP მისამართი" - იდემპოტენტური სკრიპტი.
 *
 * URL: https://crm.monolith.ge/custom/setup/agentLeadFields.php
 *
 * 1. დილზე ქმნის ველებს:
 *      UF_CRM_AGENT_LEAD_TYPE - "აგენტის ლიდის ტიპი" (სია: ლიდის ფიქსაცია / რეფერალი; XML_ID fixation / referral)
 *      UF_CRM_AGENT_LEAD_IP   - "აგენტის ფორმა - IP მისამართი" (საიდან გაიგზავნა ფორმა)
 *      UF_CRM_AGENT_REF_BLOCK / _FLOOR / _PROP_NO - რეფერალში მითითებული ბლოკი, სართული, უძრავი ქონების №
 *    ველებს ავსებს rest/public/addAgentLead.php; ბარათში ხელით არ იცვლება (EDIT_IN_LIST = N).
 * 2. IP-ის ველს მალავს: ხედავენ მხოლოდ ადმინები და custom/agent-links/lib.php-ის AGENT_LINKS_MANAGER_IDS
 *    (ნუკი, ლევანი). გამოიყენება პორტალის შიდა ფუნქცია "ველის ხილვადობა" (b_user_field_permission) -
 *    იგივე, რაც ბარათში ველის პარამეტრებიდან ირთვება; სხვა მომხმარებელს ველი არც ბარათში უჩანს, არც სიაში.
 * 3. ორივე ველს ამატებს დილის ბარათის საერთო განლაგებაში (ძირითადი მიმართულება), ველის "აგენტის Fix" შემდეგ.
 *    ვისაც ბარათის პირადი განლაგება აქვს, ველს თვითონ ამატებს ("ველის არჩევა").
 */
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');
require_once $_SERVER['DOCUMENT_ROOT'] . '/custom/agent-links/lib.php';

CModule::IncludeModule('crm');

global $USER, $APPLICATION, $DB;

$APPLICATION->SetTitle('აგენტის ფორმა - დილის ველები (ლიდის ტიპი, IP)');

if (!is_object($USER) || !$USER->IsAdmin()) {
    echo '<p style="color:#c0392b">ეს გვერდი მხოლოდ ადმინისტრატორისთვისაა.</p>';
    require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
    die();
}

const AGENT_FIELDS_SETUP_IP          = 'UF_CRM_AGENT_LEAD_IP';
const AGENT_FIELDS_SETUP_CARD_OPTION = 'deal_details_common'; // ბარათის საერთო განლაგება, მიმართულება 0
const AGENT_FIELDS_SETUP_CARD_AFTER  = 'UF_CRM_AGENT_FIX';

$FIELDS = [
    [
        'FIELD_NAME' => 'UF_CRM_AGENT_LEAD_TYPE',
        'TYPE'       => 'enumeration',
        'LABEL'      => 'აგენტის ლიდის ტიპი',
        'SETTINGS'   => ['DISPLAY' => 'LIST', 'LIST_HEIGHT' => 1, 'CAPTION_NO_VALUE' => '', 'SHOW_NO_VALUE' => 'Y'],
        'ENUM'       => [
            'fixation' => 'ლიდის ფიქსაცია',
            'referral' => 'რეფერალი',
        ],
    ],
    [
        'FIELD_NAME' => AGENT_FIELDS_SETUP_IP,
        'TYPE'       => 'string',
        'LABEL'      => 'აგენტის ფორმა - IP მისამართი',
    ],
    // რეფერალში აგენტის მითითებული ქონება (პროექტი და ტიპი "რომლით დაინტერესდა" ველებში იწერება)
    ['FIELD_NAME' => 'UF_CRM_AGENT_REF_BLOCK',   'TYPE' => 'string', 'LABEL' => 'რეფერალი - ბლოკი'],
    ['FIELD_NAME' => 'UF_CRM_AGENT_REF_FLOOR',   'TYPE' => 'string', 'LABEL' => 'რეფერალი - სართული'],
    ['FIELD_NAME' => 'UF_CRM_AGENT_REF_PROP_NO', 'TYPE' => 'string', 'LABEL' => 'რეფერალი - უძრავი ქონების №'],
];

$stringSettings = ['SIZE' => 20, 'ROWS' => 1, 'REGEXP' => '', 'MIN_LENGTH' => 0, 'MAX_LENGTH' => 0, 'DEFAULT_VALUE' => ''];

// ── დილის ველები ────────────────────────────────────────────────────────

$report = [];
$sort = 530;

foreach ($FIELDS as $field) {
    $row = ['NAME' => $field['FIELD_NAME'], 'LABEL' => $field['LABEL'], 'ID' => 0, 'CREATED' => false, 'ENUM' => [], 'ERROR' => ''];

    $existing = CUserTypeEntity::GetList([], ['ENTITY_ID' => 'CRM_DEAL', 'FIELD_NAME' => $field['FIELD_NAME']])->Fetch();
    if ($existing) {
        $row['ID'] = (int)$existing['ID'];
    } else {
        $labels = ['en' => $field['LABEL'], 'ka' => $field['LABEL'], 'ru' => $field['LABEL']];
        $entity = new CUserTypeEntity();
        $id = (int)$entity->Add([
            'ENTITY_ID'         => 'CRM_DEAL',
            'FIELD_NAME'        => $field['FIELD_NAME'],
            'USER_TYPE_ID'      => $field['TYPE'],
            'XML_ID'            => substr($field['FIELD_NAME'], 7),
            'SORT'              => $sort,
            'MULTIPLE'          => 'N',
            'MANDATORY'         => 'N',
            'SHOW_FILTER'       => 'E',
            'SHOW_IN_LIST'      => 'Y',
            'EDIT_IN_LIST'      => 'N',
            'IS_SEARCHABLE'     => 'N',
            'SETTINGS'          => $field['SETTINGS'] ?? $stringSettings,
            'EDIT_FORM_LABEL'   => $labels,
            'LIST_COLUMN_LABEL' => $labels,
            'LIST_FILTER_LABEL' => $labels,
        ]);
        if ($id > 0) {
            $row['ID'] = $id;
            $row['CREATED'] = true;
        } else {
            $exception = $APPLICATION->GetException();
            $row['ERROR'] = $exception ? (string)$exception->GetString() : 'CUserTypeEntity::Add ჩავარდა';
        }
    }

    // სიის მნიშვნელობები: XML_ID-ით ვამოწმებთ, რაც აკლია ემატება
    if ($row['ID'] > 0 && !empty($field['ENUM'])) {
        $enum = new CUserFieldEnum();
        $have = [];
        $res = $enum->GetList(['SORT' => 'ASC'], ['USER_FIELD_ID' => $row['ID']]);
        while ($item = $res->Fetch()) {
            $have[(string)$item['XML_ID']] = (int)$item['ID'];
        }
        $add = [];
        $n = 0;
        $enumSort = 100 * (count($have) + 1);
        foreach ($field['ENUM'] as $xmlId => $value) {
            if (!isset($have[$xmlId])) {
                $add['n' . $n++] = ['XML_ID' => $xmlId, 'VALUE' => $value, 'DEF' => 'N', 'SORT' => $enumSort];
                $enumSort += 100;
            }
        }
        if (!empty($add) && !$enum->SetEnumValues($row['ID'], $add)) {
            $exception = $APPLICATION->GetException();
            $row['ERROR'] = 'სიის მნიშვნელობები: ' . ($exception ? (string)$exception->GetString() : 'SetEnumValues ჩავარდა');
        }
        $res = $enum->GetList(['SORT' => 'ASC'], ['USER_FIELD_ID' => $row['ID']]);
        while ($item = $res->Fetch()) {
            $row['ENUM'][] = $item['ID'] . ' = ' . $item['XML_ID'] . ' (' . $item['VALUE'] . ')';
        }
    }

    $report[$field['FIELD_NAME']] = $row;
    $sort += 1;
}

// ── IP-ის ველის ხილვადობა ───────────────────────────────────────────────
// ადმინი ყველა ველს ისედაც ხედავს; სიაში მაინც იწერება, რომ ბარათის პარამეტრებში სრული სია ჩანდეს.

$viewerIds = [];
$admins = \Bitrix\Main\UserGroupTable::getList([
    'select' => ['USER_ID'],
    'filter' => ['=GROUP_ID' => 1, '=USER.ACTIVE' => 'Y'],
]);
while ($admin = $admins->fetch()) {
    $viewerIds[] = (int)$admin['USER_ID'];
}
$viewerIds = array_values(array_unique(array_merge($viewerIds, AGENT_LINKS_MANAGER_IDS)));
sort($viewerIds);

$visibility = ['ERROR' => '', 'CODES' => []];
if ($report[AGENT_FIELDS_SETUP_IP]['ID'] > 0) {
    try {
        \Bitrix\Crm\UserField\Visibility\VisibilityManager::saveEntityConfiguration(
            array_map(static function ($id) { return ['ID' => 'U' . $id]; }, $viewerIds),
            AGENT_FIELDS_SETUP_IP,
            \CCrmOwnerType::Deal,
            (string)\Bitrix\Main\UserField\Access\Permission\PermissionDictionary::USER_FIELD_VIEW
        );
        $rows = \Bitrix\Main\UserField\Access\Permission\UserFieldPermissionTable::getList([
            'select' => ['ACCESS_CODE'],
            'filter' => ['=USER_FIELD_ID' => $report[AGENT_FIELDS_SETUP_IP]['ID'], '=ENTITY_TYPE_ID' => \CCrmOwnerType::Deal],
        ]);
        while ($item = $rows->fetch()) {
            $visibility['CODES'][] = $item['ACCESS_CODE'];
        }
        if (!\Bitrix\Crm\UserField\Visibility\VisibilityManager::isEnabled()) {
            $visibility['ERROR'] = 'ველის ხილვადობის ფუნქცია პორტალზე გამორთულია - ველი ყველას გამოუჩნდება';
        }
    } catch (\Throwable $e) {
        $visibility['ERROR'] = $e->getMessage();
    }
}
$viewerNames = agentLinksUserNames($viewerIds);

// ── ბარათის საერთო განლაგება ────────────────────────────────────────────

$card = ['ADDED' => [], 'KEPT' => [], 'ERROR' => ''];
$optionRow = $DB->Query(
    "SELECT VALUE FROM b_user_option WHERE CATEGORY = 'crm.entity.editor' AND NAME = '" . $DB->ForSql(AGENT_FIELDS_SETUP_CARD_OPTION)
    . "' AND COMMON = 'Y' AND USER_ID = 0"
)->Fetch();
$config = $optionRow ? unserialize($optionRow['VALUE'], ['allowed_classes' => false]) : null;

if (!is_array($config)) {
    $card['ERROR'] = 'ბარათის საერთო განლაგება ვერ მოიძებნა';
} else {
    // ველი უკვე განლაგებაშია?
    $present = [];
    array_walk_recursive($config, static function ($value, $key) use (&$present) {
        if ($key === 'name' && is_string($value)) {
            $present[$value] = true;
        }
    });
    $missing = [];
    foreach ($report as $name => $row) {
        if ($row['ID'] <= 0) {
            continue;
        }
        if (isset($present[$name])) {
            $card['KEPT'][] = $name;
        } else {
            $missing[] = ['name' => $name, 'optionFlags' => '0'];
        }
    }

    if ($missing) {
        $placed = false;
        foreach ($config as &$column) {
            $sections = &$column['elements'];
            if (!is_array($sections)) {
                continue;
            }
            foreach ($sections as &$section) {
                if (!is_array($section['elements'] ?? null)) {
                    continue;
                }
                // ახალი ველი ამ სკრიპტის უკვე ჩასმული ველების შემდეგ დგება, თუ არადა "აგენტის Fix"-ის შემდეგ
                $names = array_column($section['elements'], 'name');
                $index = false;
                foreach (array_merge(array_reverse(array_keys($report)), [AGENT_FIELDS_SETUP_CARD_AFTER]) as $anchor) {
                    $index = array_search($anchor, $names, true);
                    if ($index !== false) {
                        break;
                    }
                }
                if ($index !== false) {
                    array_splice($section['elements'], $index + 1, 0, $missing);
                    $placed = true;
                    break 2;
                }
            }
            unset($section);
        }
        unset($column, $sections);

        if (!$placed) {
            $card['ERROR'] = 'განლაგებაში ველი "' . AGENT_FIELDS_SETUP_CARD_AFTER . '" ვერ მოიძებნა - ველები ბარათში ხელით დაამატეთ';
        } else {
            CUserOptions::SetOption('crm.entity.editor', AGENT_FIELDS_SETUP_CARD_OPTION, $config, true);
            $card['ADDED'] = array_column($missing, 'name');
        }
    }
}
?>
<div style="font: 14px/1.6 Arial, sans-serif; max-width: 900px; padding: 16px 0;">
    <p><b>დილის ველები:</b></p>
    <ul>
    <?php foreach ($report as $row): ?>
        <li>
            <?= htmlspecialcharsbx($row['NAME']) ?> (ID <?= (int)$row['ID'] ?>) - <?= htmlspecialcharsbx($row['LABEL']) ?>
            <?= $row['CREATED'] ? ' - <span style="color:#1a8f3c">შეიქმნა</span>' : ($row['ID'] > 0 ? ' - უკვე იყო' : '') ?>
            <?= !empty($row['ENUM']) ? '<br>' . htmlspecialcharsbx(implode('; ', $row['ENUM'])) : '' ?>
            <?= $row['ERROR'] !== '' ? '<br><span style="color:#c0392b">' . htmlspecialcharsbx($row['ERROR']) . '</span>' : '' ?>
        </li>
    <?php endforeach ?>
    </ul>
    <p><b>IP-ის ველს ხედავენ:</b> <?= htmlspecialcharsbx(implode(', ', $viewerNames)) ?>
        (<?= htmlspecialcharsbx(implode(', ', $visibility['CODES'])) ?>)
        <?= $visibility['ERROR'] !== '' ? '<br><span style="color:#c0392b">' . htmlspecialcharsbx($visibility['ERROR']) . '</span>' : '' ?></p>
    <p><b>ბარათის საერთო განლაგება:</b>
        <?= $card['ADDED'] ? 'დაემატა ' . htmlspecialcharsbx(implode(', ', $card['ADDED'])) . '. ' : '' ?>
        <?= $card['KEPT'] ? 'უკვე იყო ' . htmlspecialcharsbx(implode(', ', $card['KEPT'])) . '. ' : '' ?>
        <?= $card['ERROR'] !== '' ? '<span style="color:#c0392b">' . htmlspecialcharsbx($card['ERROR']) . '</span>' : '' ?></p>
</div>
<?php require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php'); ?>
