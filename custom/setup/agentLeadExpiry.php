<?php
/**
 * აგენტის ლიდის ვადა (local/php_interface/agent_lead_expiry.php) - იდემპოტენტური სკრიპტი.
 *
 * URL: https://crm.monolith.ge/custom/setup/agentLeadExpiry.php
 *
 * 1. CRM-ის წყაროების სიაში ამატებს "აგენტის ვადაგასული დილი"-ს (STATUS_ID UC_AGENT_EXPIRED), თუ ჯერ არ არის.
 * 2. არეგისტრირებს agent-ს "monolithAgentLeadExpiryAgent();" (საათში ერთხელ), თუ ჯერ არ არის.
 * 3. აჩვენებს, რამდენ დილს გაუვიდა ვადა ამ წუთას (მხოლოდ კითხვა; დილებს agent ცვლის).
 */
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');

CModule::IncludeModule('crm');

global $USER, $APPLICATION, $DB;

$APPLICATION->SetTitle('აგენტის ლიდის ვადა - წყარო "აგენტის ვადაგასული დილი"');

if (!is_object($USER) || !$USER->IsAdmin()) {
    echo '<p style="color:#c0392b">ეს გვერდი მხოლოდ ადმინისტრატორისთვისაა.</p>';
    require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
    die();
}
if (!function_exists('monolithAgentLeadExpiryAgent')) {
    echo '<p style="color:#c0392b">agent_lead_expiry.php ჩართული არ არის (local/php_interface/init.php).</p>';
    require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
    die();
}

const AGENT_EXPIRY_SETUP_SOURCE_NAME = 'აგენტის ვადაგასული დილი';
const AGENT_EXPIRY_SETUP_SOURCE_SORT = 45;   // "სააგენტო/აგენტი"-ს (40) შემდეგ
const AGENT_EXPIRY_SETUP_AGENT       = 'monolithAgentLeadExpiryAgent();';
const AGENT_EXPIRY_SETUP_INTERVAL    = 3600;

// ── წყარო ───────────────────────────────────────────────────────────────

$source = ['NAME' => '', 'CREATED' => false, 'ERROR' => ''];
$sourceList = CCrmStatus::GetStatusList('SOURCE');
if (isset($sourceList[AGENT_LEAD_EXPIRY_NEW_SOURCE])) {
    $source['NAME'] = $sourceList[AGENT_LEAD_EXPIRY_NEW_SOURCE];
} else {
    $sourceStatus = new CCrmStatus('SOURCE');
    $sourceFields = [
        'STATUS_ID' => AGENT_LEAD_EXPIRY_NEW_SOURCE,
        'NAME'      => AGENT_EXPIRY_SETUP_SOURCE_NAME,
        'SORT'      => AGENT_EXPIRY_SETUP_SOURCE_SORT,
    ];
    if ($sourceStatus->Add($sourceFields)) {
        $source['NAME'] = AGENT_EXPIRY_SETUP_SOURCE_NAME;
        $source['CREATED'] = true;
    } else {
        $source['ERROR'] = (string)$sourceStatus->LAST_ERROR;
    }
}

// ── agent ───────────────────────────────────────────────────────────────

$agent = ['ID' => 0, 'CREATED' => false, 'NEXT_EXEC' => ''];
$row = CAgent::GetList([], ['NAME' => AGENT_EXPIRY_SETUP_AGENT])->Fetch();
if ($row) {
    $agent['ID'] = (int)$row['ID'];
    $agent['NEXT_EXEC'] = (string)$row['NEXT_EXEC'];
} elseif ($source['ERROR'] === '') {
    $agent['ID'] = (int)CAgent::AddAgent(AGENT_EXPIRY_SETUP_AGENT, '', 'N', AGENT_EXPIRY_SETUP_INTERVAL);
    $agent['CREATED'] = $agent['ID'] > 0;
    $row = $agent['ID'] > 0 ? CAgent::GetList([], ['ID' => $agent['ID']])->Fetch() : null;
    $agent['NEXT_EXEC'] = (string)($row['NEXT_EXEC'] ?? '');
}

// ── ამ წუთას ვადაგასული დილები ──────────────────────────────────────────

$cutoff = date('Y-m-d H:i:s', agentLeadExpiryCutoff());
$count = $DB->Query(
    "SELECT COUNT(*) C FROM b_crm_deal WHERE CATEGORY_ID = 0 AND STAGE_ID = '" . AGENT_LEAD_EXPIRY_STAGE . "'"
    . " AND SOURCE_ID = '" . AGENT_LEAD_EXPIRY_SOURCE . "' AND DATE_CREATE <= '" . $cutoff . "'"
)->Fetch();
?>
<div style="max-width:760px;font-size:14px;line-height:1.6">
  <?php if ($source['ERROR'] !== ''): ?>
    <p style="color:#c0392b">წყარო ვერ შეიქმნა: <?= htmlspecialcharsbx($source['ERROR']) ?></p>
  <?php else: ?>
    <p>წყარო "<?= htmlspecialcharsbx($source['NAME']) ?>" (<?= AGENT_LEAD_EXPIRY_NEW_SOURCE ?>):
      <?= $source['CREATED'] ? 'ახლა შეიქმნა' : 'უკვე არსებობდა' ?>.</p>
  <?php endif ?>
  <p>agent <?= htmlspecialcharsbx(AGENT_EXPIRY_SETUP_AGENT) ?>:
    <?= $agent['ID'] > 0 ? 'ID ' . (int)$agent['ID'] . ($agent['CREATED'] ? ', ახლა დარეგისტრირდა' : ', უკვე არსებობდა') . ', შემდეგი გაშვება ' . htmlspecialcharsbx($agent['NEXT_EXEC']) : 'არ არის დარეგისტრირებული' ?>.</p>
  <p>ვადაგასული დილები ამ წუთას (შექმნილი <?= htmlspecialcharsbx($cutoff) ?>-მდე, ისევ "Agent Leads"-ზე): <b><?= (int)($count['C'] ?? 0) ?></b>.</p>
</div>
<?php require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php'); ?>
