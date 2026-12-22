<?php
/**
 * Dailo: AI-ს მიერ ოპერატორზე გადაცემული საუბრები ("AI Human") - იდემპოტენტური სკრიპტი.
 *
 * URL: https://crm.monolith.ge/custom/setup/dailoHandoff.php
 *
 * 1. CRM-ის წყაროების სიაში ამატებს "AI Human"-ს (STATUS_ID UC_AI_HUMAN), თუ ჯერ არ არის.
 * 2. დილზე ქმნის ველებს UF_CRM_HANDOFF_* (სტატუსი, მიმოწერის ბმული, მიზეზი, დრო, ID, ვინ უპასუხა, არხი).
 *    ველებს ავსებს rest/public/addLead.php ("type": "handoff"); ბარათში ხელით არ იცვლება (EDIT_IN_LIST = N).
 *
 * სტატუსის მნიშვნელობების XML_ID = Dailo-ს სტატუსი (waiting / answered / returned_to_ai) - კოდი ამით პოულობს.
 */
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');

CModule::IncludeModule('crm');

global $USER, $APPLICATION;

$APPLICATION->SetTitle('Dailo - AI Human (ოპერატორზე გადაცემული საუბრები)');

if (!is_object($USER) || !$USER->IsAdmin()) {
    echo '<p style="color:#c0392b">ეს გვერდი მხოლოდ ადმინისტრატორისთვისაა.</p>';
    require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
    die();
}

const HANDOFF_SETUP_SOURCE_ID   = 'UC_AI_HUMAN';
const HANDOFF_SETUP_SOURCE_NAME = 'AI Human';

$FIELDS = [
    [
        'FIELD_NAME' => 'UF_CRM_HANDOFF_STATUS',
        'TYPE'       => 'enumeration',
        'LABEL'      => 'AI Human - სტატუსი',
        'SETTINGS'   => ['DISPLAY' => 'LIST', 'LIST_HEIGHT' => 1, 'CAPTION_NO_VALUE' => '', 'SHOW_NO_VALUE' => 'Y'],
        'ENUM'       => [
            'waiting'        => 'ელოდება ოპერატორს',
            'answered'       => 'უპასუხეს',
            'returned_to_ai' => 'უპასუხოდ დაუბრუნდა AI-ს',
        ],
    ],
    [
        'FIELD_NAME' => 'UF_CRM_HANDOFF_URL',
        'TYPE'       => 'url',
        'LABEL'      => 'AI Human - მიმოწერის ბმული',
        'SETTINGS'   => ['POPUP' => 'Y', 'SIZE' => 20, 'MIN_LENGTH' => 0, 'MAX_LENGTH' => 0, 'DEFAULT_VALUE' => ''],
    ],
    [
        'FIELD_NAME' => 'UF_CRM_HANDOFF_REASON',
        'TYPE'       => 'string',
        'LABEL'      => 'AI Human - გადაცემის მიზეზი',
    ],
    [
        'FIELD_NAME' => 'UF_CRM_HANDOFF_AT',
        'TYPE'       => 'datetime',
        'LABEL'      => 'AI Human - გადაცემის დრო',
        'SETTINGS'   => ['DEFAULT_VALUE' => ['TYPE' => 'NONE', 'VALUE' => ''], 'USE_SECOND' => 'N'],
    ],
    [
        'FIELD_NAME' => 'UF_CRM_HANDOFF_ANSWERED',
        'TYPE'       => 'string',
        'LABEL'      => 'AI Human - ვინ და როდის უპასუხა',
    ],
    [
        'FIELD_NAME' => 'UF_CRM_HANDOFF_CHANNEL',
        'TYPE'       => 'string',
        'LABEL'      => 'AI Human - არხი',
    ],
    [
        'FIELD_NAME' => 'UF_CRM_HANDOFF_ID',
        'TYPE'       => 'string',
        'LABEL'      => 'AI Human - გადაცემის ID (Dailo)',
        'IN_LIST'    => 'N',
    ],
];

$stringSettings = ['SIZE' => 20, 'ROWS' => 1, 'REGEXP' => '', 'MIN_LENGTH' => 0, 'MAX_LENGTH' => 0, 'DEFAULT_VALUE' => ''];

// ── წყარო "AI Human" ────────────────────────────────────────────────────

$source = ['ID' => HANDOFF_SETUP_SOURCE_ID, 'NAME' => '', 'CREATED' => false, 'ERROR' => ''];
$sourceList = CCrmStatus::GetStatusList('SOURCE');
if (isset($sourceList[HANDOFF_SETUP_SOURCE_ID])) {
    $source['NAME'] = $sourceList[HANDOFF_SETUP_SOURCE_ID];
} else {
    $sourceStatus = new CCrmStatus('SOURCE');
    $sourceFields = ['STATUS_ID' => HANDOFF_SETUP_SOURCE_ID, 'NAME' => HANDOFF_SETUP_SOURCE_NAME, 'SORT' => 230];
    if ($sourceStatus->Add($sourceFields)) {
        $source['NAME'] = HANDOFF_SETUP_SOURCE_NAME;
        $source['CREATED'] = true;
    } else {
        $source['ERROR'] = (string)$sourceStatus->LAST_ERROR;
    }
}

// ── დილის ველები ────────────────────────────────────────────────────────

$report = [];
$sort = 510;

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
            'SHOW_IN_LIST'      => $field['IN_LIST'] ?? 'Y',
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

    $report[] = $row;
    $sort += 1;
}
?>
<div style="font: 14px/1.6 Arial, sans-serif; max-width: 900px; padding: 16px 0;">
    <p><b>წყარო:</b> <?= htmlspecialcharsbx($source['NAME'] !== '' ? $source['NAME'] : '-') ?> (<?= htmlspecialcharsbx($source['ID']) ?>)
        <?= $source['CREATED'] ? ' - <span style="color:#1a8f3c">შეიქმნა</span>' : '' ?>
        <?= $source['ERROR'] !== '' ? ' - <span style="color:#c0392b">' . htmlspecialcharsbx($source['ERROR']) . '</span>' : '' ?></p>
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
</div>
<?php require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php'); ?>
