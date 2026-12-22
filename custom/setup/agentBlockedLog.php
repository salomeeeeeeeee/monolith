<?php
/**
 * აგენტის ფორმის დაბლოკილი ნომრების სია - იდემპოტენტური სკრიპტი.
 *
 * URL: https://crm.monolith.ge/custom/setup/agentBlockedLog.php
 *
 * ქმნის სიას AGENT_BLOCKED_LOG: 1 ჩანაწერი = აგენტმა ფორმაში ჩაწერა ნომერი, რომელიც ბაზაში უკვე არის
 * (დილს ვერ დაარეგისტრირებს). მონოლითი ამ სიიდან ხედავს ნომერს, ბაზაში არსებულ დილს და მის
 * პასუხისმგებელს, რომ კლიენტს თვითონ დაურეკოს. სიაში წერს rest/public/addAgentLead.php.
 *
 * ველები Lists-ის API-ით (CList::AddField) იქმნება - იგივე წესით, რაც custom/setup/siteLeads.php-ში.
 * უფლებები: ადმინი - სრული, ყველა თანამშრომელი - წაკითხვა (როგორც SITE_LEAD_LOG-ზე).
 */
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');

CModule::IncludeModule('iblock');
$listsModule = CModule::IncludeModule('lists');

global $USER, $APPLICATION;

$APPLICATION->SetTitle('აგენტის ფორმა - დაბლოკილი ნომრების სია');

if (!is_object($USER) || !$USER->IsAdmin()) {
    echo '<p style="color:#c0392b">ეს გვერდი მხოლოდ ადმინისტრატორისთვისაა.</p>';
    require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
    die();
}

$crmDeal    = ['DEAL' => 'Y', 'VISIBLE' => 'Y', 'LEAD' => 'N', 'CONTACT' => 'N', 'COMPANY' => 'N'];
$crmContact = ['CONTACT' => 'Y', 'VISIBLE' => 'Y', 'LEAD' => 'N', 'DEAL' => 'N', 'COMPANY' => 'N'];

$LIST = [
    'CODE'  => 'AGENT_BLOCKED_LOG',
    'NAME'  => 'აგენტის ფორმა - დაბლოკილი ნომრები',
    'PROPS' => [
        ['CODE' => 'DATE_CREATE', 'NAME' => 'თარიღი',                     'TYPE' => 'DATE_CREATE'],
        ['CODE' => 'PHONE',       'NAME' => 'ნომერი',                     'TYPE' => 'S'],
        ['CODE' => 'CLIENT',      'NAME' => 'კლიენტი (აგენტის მითითებით)', 'TYPE' => 'S'],
        ['CODE' => 'AGENCY',      'NAME' => 'სააგენტო / აგენტი',          'TYPE' => 'S'],
        ['CODE' => 'COMMENT',     'NAME' => 'სააგენტოს კომენტარი',        'TYPE' => 'S', 'ROWS' => 2],
        ['CODE' => 'DEAL',        'NAME' => 'ბაზაში არსებული დილი',       'TYPE' => 'S:ECrm', 'SETTINGS' => $crmDeal, 'MULTIPLE' => 'Y'],
        ['CODE' => 'CONTACT',     'NAME' => 'კონტაქტი',                   'TYPE' => 'S:ECrm', 'SETTINGS' => $crmContact, 'MULTIPLE' => 'Y'],
        ['CODE' => 'RESPONSIBLE', 'NAME' => 'პასუხისმგებელი',             'TYPE' => 'S:employee', 'MULTIPLE' => 'Y'],
        ['CODE' => 'STEP',        'NAME' => 'ცდა',                        'TYPE' => 'S'],
        ['CODE' => 'ATTEMPT',     'NAME' => 'ცდის ID',                    'TYPE' => 'S'],
    ],
];

/** CODE => თვისების ID */
function agentBlockedSetupPropertyMap($iblockId)
{
    $map = [];
    $res = CIBlockProperty::GetList(['SORT' => 'ASC'], ['IBLOCK_ID' => $iblockId, 'CHECK_PERMISSIONS' => 'N']);
    while ($row = $res->Fetch()) {
        if (!empty($row['CODE'])) {
            $map[$row['CODE']] = (int)$row['ID'];
        }
    }
    return $map;
}

$entry = ['ID' => 0, 'CREATED' => false, 'ADDED' => [], 'KEPT' => [], 'LIST_FIELDS' => [], 'ERRORS' => []];

$row = CIBlock::GetList([], ['CODE' => $LIST['CODE'], 'CHECK_PERMISSIONS' => 'N'])->Fetch();
$iblockId = $row ? (int)$row['ID'] : 0;

if ($iblockId <= 0) {
    $ib = new CIBlock();
    $iblockId = (int)$ib->Add([
        'ACTIVE'         => 'Y',
        'NAME'           => $LIST['NAME'],
        'CODE'           => $LIST['CODE'],
        'XML_ID'         => $LIST['CODE'],
        'IBLOCK_TYPE_ID' => 'lists',
        'SITE_ID'        => ['s1'],
        'SORT'           => 500,
        'VERSION'        => 1,
        'BIZPROC'        => 'N',
        'INDEX_ELEMENT'  => 'N',
        'INDEX_SECTION'  => 'N',
        'WORKFLOW'       => 'N',
        'GROUP_ID'       => [1 => 'X', 2 => 'R'],
    ]);
    if ($iblockId <= 0) {
        $entry['ERRORS'][] = 'სია ვერ შეიქმნა: ' . $ib->LAST_ERROR;
    } else {
        $entry['CREATED'] = true;
    }
}

if ($iblockId > 0) {
    $entry['ID'] = $iblockId;

    if (!$listsModule || !class_exists('CList')) {
        $entry['ERRORS'][] = 'Lists მოდული მიუწვდომელია';
    } else {
        $obList = new CList($iblockId);
        $existing = $obList->GetFields();
        $propertyMap = agentBlockedSetupPropertyMap($iblockId);
        $sort = 100;

        foreach ($LIST['PROPS'] as $property) {
            $code = $property['CODE'];
            $isSystem = $property['TYPE'] === 'DATE_CREATE';
            $known = $isSystem
                ? isset($existing['DATE_CREATE'])
                : isset($propertyMap[$code]);

            if ($known) {
                $entry['KEPT'][] = $code;
            } else {
                $fields = [
                    'NAME'        => $property['NAME'],
                    'TYPE'        => $property['TYPE'],
                    'SORT'        => $sort,
                    'IS_REQUIRED' => 'N',
                    'MULTIPLE'    => $property['MULTIPLE'] ?? 'N',
                    'FILTRABLE'   => 'Y',
                    'SEARCHABLE'  => 'N',
                ];
                if (!$isSystem) {
                    $fields['CODE'] = $code;
                    $fields['ACTIVE'] = 'Y';
                }
                if (!empty($property['ROWS'])) {
                    $fields['ROW_COUNT'] = (int)$property['ROWS'];
                    $fields['COL_COUNT'] = 60;
                }
                if (!empty($property['SETTINGS'])) {
                    $fields['USER_TYPE_SETTINGS'] = $property['SETTINGS'];
                }
                if ($obList->AddField($fields)) {
                    $entry['ADDED'][] = $code;
                } else {
                    $entry['ERRORS'][] = $code . ' - CList::AddField ჩავარდა';
                }
            }
            $sort += 100;
        }

        $obList->Save();
        $verify = new CList($iblockId);
        $entry['LIST_FIELDS'] = array_keys($verify->GetFields());
    }
}
?>
<div style="font: 14px/1.6 Arial, sans-serif; max-width: 900px; padding: 16px 0;">
    <p><b>სია:</b> <?= htmlspecialcharsbx($LIST['NAME']) ?> (ID <?= (int)$entry['ID'] ?>)
        <?= $entry['CREATED'] ? ' - <span style="color:#1a8f3c">შეიქმნა</span>' : '' ?></p>
    <?php if ($entry['ID'] > 0): ?>
        <p><a href="/services/lists/<?= (int)$entry['ID'] ?>/view/0/">სიის გახსნა</a></p>
    <?php endif ?>
    <p><b>დაემატა:</b> <?= htmlspecialcharsbx(implode(', ', $entry['ADDED']) ?: '-') ?></p>
    <p><b>უკვე იყო:</b> <?= htmlspecialcharsbx(implode(', ', $entry['KEPT']) ?: '-') ?></p>
    <p><b>სიის ველები:</b> <?= htmlspecialcharsbx(implode(', ', $entry['LIST_FIELDS'])) ?></p>
    <?php foreach ($entry['ERRORS'] as $error): ?>
        <p style="color:#c0392b"><?= htmlspecialcharsbx($error) ?></p>
    <?php endforeach ?>
</div>
<?php require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php'); ?>
