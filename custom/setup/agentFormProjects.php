<?php
/**
 * აგენტების რეესტრი (სია 24): ველი "აგენტის ლინკზე ჩანს" - იდემპოტენტური სკრიპტი.
 *
 * URL: https://crm.monolith.ge/custom/setup/agentFormProjects.php
 *
 * რეესტრში ერთ სააგენტოს თითო პროექტზე თითო ჩანაწერი აქვს. ეს ველი წყვეტს, გამოჩნდეს თუ არა ის პროექტი
 * სააგენტოს პირადი ფორმის (/custom/agent-landing/?k=...) პროექტების ჩამონათვალში - ჩანაწერის არააქტიურზე
 * გადაყვანის გარეშე. ცარიელი ან "დიახ" = ჩანს, "არა" = არ ჩანს. იმართება აგენტების მოდულის რეესტრის ჩანართიდან.
 *
 * ველის და მნიშვნელობების ID-ები კოდში წერია: custom/agent-links/lib.php (AGENT_LINKS_PROP_FORM, AGENT_LINKS_FORM_NO),
 * custom/agents/api.php (AGENTS_MODULE_FORM_*), custom/agents/index.php (BITRIX_CONFIG.fieldMap.formVisible, formEnum).
 */
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');

CModule::IncludeModule('iblock');

global $USER, $APPLICATION;

$APPLICATION->SetTitle('აგენტების რეესტრი - ველი "აგენტის ლინკზე ჩანს"');

if (!is_object($USER) || !$USER->IsAdmin()) {
    echo '<p style="color:#c0392b">ეს გვერდი მხოლოდ ადმინისტრატორისთვისაა.</p>';
    require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
    die();
}

const AGENT_FORM_SETUP_IBLOCK = 24;
const AGENT_FORM_SETUP_CODE   = '_form';
const AGENT_FORM_SETUP_NAME   = 'აგენტის ლინკზე ჩანს';
const AGENT_FORM_SETUP_VALUES = ['form_yes' => 'დიახ', 'form_no' => 'არა'];
const AGENT_FORM_SETUP_ACTIVE_PROPERTY = 181;   // ველი "აქტიური"

$report = ['ID' => 0, 'CREATED' => false, 'ENUM' => [], 'ERROR' => '', 'LIST_FIELD' => ''];

$existing = CIBlockProperty::GetList([], ['IBLOCK_ID' => AGENT_FORM_SETUP_IBLOCK, 'CODE' => AGENT_FORM_SETUP_CODE])->Fetch();
if ($existing) {
    $report['ID'] = (int)$existing['ID'];
} else {
    $values = [];
    $sort = 10;
    foreach (AGENT_FORM_SETUP_VALUES as $xmlId => $value) {
        $values[] = ['VALUE' => $value, 'XML_ID' => $xmlId, 'DEF' => 'N', 'SORT' => $sort];
        $sort += 10;
    }
    $property = new CIBlockProperty();
    $id = (int)$property->Add([
        'IBLOCK_ID'     => AGENT_FORM_SETUP_IBLOCK,
        'NAME'          => AGENT_FORM_SETUP_NAME,
        'CODE'          => AGENT_FORM_SETUP_CODE,
        'ACTIVE'        => 'Y',
        'SORT'          => 115,   // "აქტიური"-ს (110) შემდეგ
        'PROPERTY_TYPE' => 'L',
        'LIST_TYPE'     => 'L',
        'MULTIPLE'      => 'N',
        'IS_REQUIRED'   => 'N',
        'VALUES'        => $values,
    ]);
    if ($id > 0) {
        $report['ID'] = $id;
        $report['CREATED'] = true;
    } else {
        $report['ERROR'] = (string)$property->LAST_ERROR;
    }
}

// ველი სიის (lists მოდულის) ველადაც უნდა იყოს რეგისტრირებული: სხვაგვარად lists.element.update / სიის ჩვეულებრივი
// ფორმა მას ვერ ხედავს და ჩანაწერის ყოველ შენახვაზე მნიშვნელობა იშლება. CList::AddField არსებულ ველს (ID) ამატებს
// სიის ველებში და ფორმის განლაგებაში; პარამეტრები იგივეა, რაც ველ "აქტიური"-ს აქვს.
if ($report['ID'] > 0 && CModule::IncludeModule('lists')) {
    $fieldId = 'PROPERTY_' . $report['ID'];
    $list = new CList(AGENT_FORM_SETUP_IBLOCK);
    $listFields = $list->GetFields();
    if (isset($listFields[$fieldId])) {
        $report['LIST_FIELD'] = 'უკვე იყო';
        // ველს თავიდან სხვა სახელი ერქვა: სწორდება მხოლოდ სახელი, ID, კოდი და მნიშვნელობები იგივე რჩება
        if ((string)$listFields[$fieldId]['NAME'] !== AGENT_FORM_SETUP_NAME) {
            $renamed = $list->UpdateField($fieldId, [
                'NAME' => AGENT_FORM_SETUP_NAME,
                'CODE' => AGENT_FORM_SETUP_CODE,
                'SORT' => (int)$listFields[$fieldId]['SORT'],
            ]);
            $report['LIST_FIELD'] .= $renamed === $fieldId ? ', სახელი გასწორდა' : ', სახელი ვერ გასწორდა';
        }
    } else {
        $settings = $listFields['PROPERTY_' . AGENT_FORM_SETUP_ACTIVE_PROPERTY]['SETTINGS'] ?? null;
        $added = $list->AddField([
            'ID'       => $report['ID'],
            'TYPE'     => 'L',
            'NAME'     => AGENT_FORM_SETUP_NAME,
            'CODE'     => '',
            'SORT'     => 115,
            'SETTINGS' => is_array($settings) ? $settings : [
                'SHOW_ADD_FORM'        => 'Y',
                'SHOW_EDIT_FORM'       => 'Y',
                'ADD_READ_ONLY_FIELD'  => 'N',
                'EDIT_READ_ONLY_FIELD' => 'N',
                'SHOW_FIELD_PREVIEW'   => 'N',
            ],
        ]);
        $report['LIST_FIELD'] = $added === $fieldId ? 'ახლა დაემატა' : 'ვერ დაემატა';
    }
}

if ($report['ID'] > 0) {
    $res = CIBlockPropertyEnum::GetList(['SORT' => 'ASC'], ['PROPERTY_ID' => $report['ID']]);
    while ($row = $res->Fetch()) {
        $report['ENUM'][] = $row['XML_ID'] . ' = ' . $row['ID'] . ' (' . $row['VALUE'] . ')';
    }
}
?>
<div style="max-width:760px;font-size:14px;line-height:1.6">
  <?php if ($report['ERROR'] !== ''): ?>
    <p style="color:#c0392b">ველი ვერ შეიქმნა: <?= htmlspecialcharsbx($report['ERROR']) ?></p>
  <?php else: ?>
    <p>სია <?= AGENT_FORM_SETUP_IBLOCK ?>, ველი "<?= htmlspecialcharsbx(AGENT_FORM_SETUP_NAME) ?>":
      ID <b><?= (int)$report['ID'] ?></b> (PROPERTY_<?= (int)$report['ID'] ?>),
      <?= $report['CREATED'] ? 'ახლა შეიქმნა' : 'უკვე არსებობდა' ?>.</p>
    <p>მნიშვნელობები: <?= htmlspecialcharsbx(implode('; ', $report['ENUM'])) ?></p>
    <p>სიის ველად რეგისტრაცია: <?= htmlspecialcharsbx($report['LIST_FIELD'] !== '' ? $report['LIST_FIELD'] : 'არ შესრულდა') ?></p>
  <?php endif ?>
</div>
<?php require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php'); ?>
