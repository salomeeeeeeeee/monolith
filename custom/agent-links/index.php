<?php
/**
 * აგენტის პირადი ლინკების მართვა - https://crm.monolith.ge/custom/agent-links/ (ადმინი და lib.php-ის
 * AGENT_LINKS_MANAGER_IDS). იხსნება აგენტების მოდულის ჩანართიდანაც (/custom/agents/, იქ ?embed=1-ით, სათაურის გარეშე).
 * რეესტრის (სია 24) თითო სააგენტოზე: ლინკის და პაროლის გენერაცია, ახალი პაროლი, გათიშვა, წაშლა;
 * ორი ჩანართი: "სააგენტოები" (მიმდინარე პაროლი, ვინ დააგენერირა ლინკი და ვინ შეცვალა პაროლი, აგენტისთვის გასაგზავნი
 * ტექსტი) და "ლოგი" - ვინ, როდის, რომელი IP-დან და რა მოწყობილობით შევიდა, რომელი ლიდი გააგზავნა.
 * ლოგიკა: lib.php, მოქმედებები: api.php
 */
define('NO_KEEP_STATISTIC', 'Y');
define('NO_AGENT_STATISTIC', 'Y');

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');
require_once __DIR__ . '/lib.php';

global $USER, $APPLICATION;
if (!$USER->IsAuthorized()) {
    LocalRedirect('/auth/?backurl=' . urlencode($APPLICATION->GetCurPageParam()));
}
header('Content-Type: text/html; charset=utf-8');
if (!agentLinksCanManage()) {
    http_response_code(403);
    echo 'ამ გვერდზე წვდომა არ გაქვთ.';
    exit;
}
// აგენტების მოდულის ჩანართში (iframe) გვერდი საკუთარი სათაურის გარეშე იხატება
$embed = isset($_GET['embed']);

$installFailed = agentLinksInstall();
$registry = agentLinksRegistry();
$links = agentLinksAll();
$logRows = agentLinksLogRows(300);
$baseUrl = agentLinksBaseUrl();

$orphans = array_diff_key($links, $registry);
$withoutLink = 0;
foreach ($registry as $key => $agency) {
    if ($agency['ACTIVE_ROWS'] > 0 && !isset($links[$key])) {
        $withoutLink++;
    }
}

// ვინ დააგენერირა ლინკი / ვინ შეცვალა პაროლი
$authorIds = [];
foreach ($links as $link) {
    $authorIds[] = (int)$link['CREATED_BY'];
    $authorIds[] = (int)$link['PASS_SET_BY'];
}
$authorNames = agentLinksUserNames($authorIds);

// ლოგის IP-ები: იგივე IP სხვა სააგენტოზე და იგივე IP პორტალის თანამშრომლის შესვლებში
$agenciesByIp = agentLinksAgenciesByIp();
$staffByIp = agentLinksStaffByIp(array_column($logRows, 'IP'));

$actionNames = [
    'login'      => 'შესვლა',
    'login_fail' => 'არასწორი პაროლი',
    'lock'       => 'დაიბლოკა (არასწორი პაროლები)',
    'logout'     => 'გასვლა',
    'lead'       => 'ლიდი გაიგზავნა',
    'referral'   => 'რეფერალი გაიგზავნა',
    'blocked'    => 'დაკავებული ნომერი',
];

function agentLinksPageDate($value)
{
    $ts = $value ? strtotime((string)$value) : 0;
    return $ts ? date('d/m/Y H:i', $ts) : '';
}

/** ვინ დააგენერირა ლინკი და ვინ შეცვალა პაროლი - ცხრილის სტრიქონები (HTML). */
function agentLinksPageAuthors(array $link, array $names)
{
    $createdBy = $names[(int)$link['CREATED_BY']] ?? 'უცნობი მომხმარებელი';
    $html = '<div class="small">დააგენერირა: <b>' . htmlspecialcharsbx($createdBy) . '</b>, ' . agentLinksPageDate($link['CREATED_AT']) . '</div>';
    if ((string)$link['PASS_SET_AT'] === (string)$link['CREATED_AT']) {
        return $html . '<div class="small">პაროლი არ შეცვლილა</div>';
    }
    // PASS_SET_BY = 0: პაროლი შეიცვალა მანამდე, სანამ შემცვლელის ჩაწერა დაიწყებოდა
    if ((int)$link['PASS_SET_BY'] <= 0) {
        return $html . '<div class="small">პაროლი შეიცვალა ' . agentLinksPageDate($link['PASS_SET_AT']) . ' (ვინ შეცვალა, მაშინ არ იწერებოდა)</div>';
    }
    $setBy = $names[(int)$link['PASS_SET_BY']] ?? 'უცნობი მომხმარებელი';
    return $html . '<div class="small">პაროლი შეცვალა: <b>' . htmlspecialcharsbx($setBy) . '</b>, ' . agentLinksPageDate($link['PASS_SET_AT']) . '</div>';
}

/** სახელების სია ერთ სტრიქონად: 5-ზე მეტი იჭრება, სრული სია მინიშნებაში (title) რჩება. */
function agentLinksPageNames(array $names)
{
    $shown = array_slice($names, 0, 5);
    $text = implode(', ', $shown) . (count($names) > 5 ? ' და კიდევ ' . (count($names) - 5) : '');
    return '<span title="' . htmlspecialcharsbx(implode(', ', $names)) . '">' . htmlspecialcharsbx($text) . '</span>';
}

/** ლინკის მდგომარეობა ცხრილისთვის: [კლასი, ტექსტი]. */
function agentLinksPageState(array $link, $agency)
{
    if (!$agency) {
        return ['off', 'რეესტრში აღარ არის'];
    }
    if ($agency['ACTIVE_ROWS'] <= 0) {
        return ['off', 'სააგენტო არააქტიურია'];
    }
    if ($link['ACTIVE'] !== 'Y') {
        return ['off', 'გათიშულია'];
    }
    if (!empty($link['LOCK_UNTIL']) && strtotime((string)$link['LOCK_UNTIL']) > time()) {
        return ['warn', 'დაბლოკილია ' . date('H:i', strtotime((string)$link['LOCK_UNTIL'])) . '-მდე'];
    }
    return ['ok', 'მუშაობს'];
}

function agentLinksPageLinkButtons(array $link, $baseUrl)
{
    $id = (int)$link['ID'];
    $name = htmlspecialcharsbx($link['AGENCY_NAME']);
    $url = htmlspecialcharsbx($baseUrl . agentLinksUrl($link['TOKEN']));
    // ძველი წესით შექმნილ ლინკს პაროლი შენახული არ აქვს - მხოლოდ ლინკი კოპირდება, პაროლი თავიდან გენერირდება
    $html = (string)$link['PASS_PLAIN'] !== ''
        ? '<button type="button" data-show="1" data-name="' . $name . '" data-url="' . $url . '" data-password="' . htmlspecialcharsbx($link['PASS_PLAIN']) . '">ლინკი და პაროლი</button>'
        : '<button type="button" data-copy="' . $url . '">ლინკის კოპირება</button>';
    $html .= '<button type="button" data-action="password" data-id="' . $id . '" data-name="' . $name . '">ახალი პაროლი</button>';
    $html .= $link['ACTIVE'] === 'Y'
        ? '<button type="button" data-action="toggle" data-active="N" data-id="' . $id . '">გათიშვა</button>'
        : '<button type="button" data-action="toggle" data-active="Y" data-id="' . $id . '">ჩართვა</button>';
    $html .= '<button type="button" class="danger" data-action="delete" data-id="' . $id . '" data-name="' . $name . '">წაშლა</button>';
    return $html;
}
?>
<!DOCTYPE html>
<html lang="ka">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>აგენტის პირადი ლინკები - მონოლითი</title>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: "Segoe UI", system-ui, sans-serif; background: #e7eef3; color: #003557; line-height: 1.45; font-size: 14px; }
    .wrap { max-width: 1280px; margin: 0 auto; padding: 22px 18px 60px; }
    h1 { font-size: 20px; margin-bottom: 4px; }
    h2 { font-size: 16px; margin: 26px 0 10px; }
    .lead { color: #5a7382; margin-bottom: 14px; max-width: 900px; }
    .bar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-bottom: 10px; }
    .bar input[type="search"] { flex: 1; min-width: 220px; max-width: 360px; padding: 8px 10px; border: 1px solid #a8bbc8; border-radius: 8px; font: inherit; }
    .count { color: #5a7382; }
    table { width: 100%; border-collapse: collapse; background: #fffdfe; border: 1px solid #a8bbc8; border-radius: 10px; overflow: hidden; }
    th, td { padding: 8px 10px; text-align: left; border-bottom: 1px solid #d5e0e8; vertical-align: middle; }
    th { background: #d5e0e8; font-size: 12px; text-transform: uppercase; letter-spacing: 0.03em; }
    tr:last-child td { border-bottom: 0; }
    td.actions { white-space: nowrap; }
    td.small, .small { font-size: 12px; color: #5a7382; }
    button { font: inherit; font-size: 13px; padding: 6px 10px; margin: 2px 4px 2px 0; border: 1px solid #a8bbc8; border-radius: 7px; background: #fffdfe; color: #003557; cursor: pointer; }
    button:hover { background: #e8eef3; }
    button.primary { background: #003557; border-color: #003557; color: #fff; }
    button.primary:hover { background: #214767; }
    button.danger { color: #b42318; border-color: #e3b4ae; }
    button:disabled { opacity: 0.5; cursor: default; }
    .badge { display: inline-block; padding: 2px 9px; border-radius: 999px; font-size: 12px; font-weight: 600; }
    .badge.ok { background: #dcefe6; color: #1f6b4a; }
    .badge.off { background: #f3dcd9; color: #9b2c2c; }
    .badge.warn { background: #f8ecd0; color: #8a5a00; }
    .badge.none { background: #e8eef3; color: #5a7382; }
    .error { background: #f3dcd9; color: #9b2c2c; padding: 10px 12px; border-radius: 8px; margin-bottom: 12px; }
    .result { display: none; background: #fffdfe; border: 2px solid #2f574e; border-radius: 10px; padding: 14px 16px; margin: 14px 0; }
    .result.show { display: block; }
    .result h3 { font-size: 15px; margin-bottom: 4px; }
    .result textarea { width: 100%; min-height: 110px; margin: 10px 0 6px; padding: 10px; border: 1px solid #a8bbc8; border-radius: 8px; font: 13px/1.5 Consolas, monospace; color: #003557; }
    .toast { position: fixed; right: 18px; bottom: 18px; background: #003557; color: #fff; padding: 10px 14px; border-radius: 8px; opacity: 0; transition: opacity 0.2s; pointer-events: none; }
    .toast.show { opacity: 1; }
    code { font: 12px Consolas, monospace; }
    code.pass { font-size: 13px; color: #003557; background: #e8eef3; padding: 1px 6px; border-radius: 5px; user-select: all; }
    .note { font-size: 12px; color: #8a5a00; }
    .legend { background: #fffdfe; border: 1px solid #a8bbc8; border-radius: 10px; padding: 10px 14px; margin-bottom: 12px; font-size: 13px; color: #5a7382; }
    .legend b { color: #003557; }
    #log td { vertical-align: top; }
    .tabs { display: flex; gap: 4px; margin: 6px 0 16px; border-bottom: 2px solid #a8bbc8; }
    .tabs button { margin: 0 0 -2px; padding: 9px 18px; border: 2px solid transparent; border-bottom: 0; border-radius: 9px 9px 0 0; background: transparent; font-size: 14px; font-weight: 600; color: #5a7382; }
    .tabs button:hover { background: #d5e0e8; }
    .tabs button.active { background: #fffdfe; border-color: #a8bbc8; color: #003557; }
    [data-pane][hidden] { display: none; }
  </style>
</head>
<body>
<div class="wrap"<?= $embed ? ' style="padding-top: 4px;"' : '' ?>>
  <?php if (!$embed): ?>
  <h1>აგენტის პირადი ლინკები</h1>
  <?php endif ?>
  <p class="lead">
    აგენტების რეესტრის თითო სააგენტოს თავისი ლინკი და პაროლი აქვს აგენტის ფორმაზე. პირად ლინკზე სააგენტოს
    დასახელება რეესტრიდან მოდის და ხელით არ იცვლება. ლინკი მუშაობს, სანამ ჩართულია და სააგენტოს რეესტრში
    ერთი მაინც აქტიური ჩანაწერი აქვს. საერთო ფორმა
    (<a href="<?= htmlspecialcharsbx(AGENT_LINKS_PAGE_URL) ?>" target="_blank"><?= htmlspecialcharsbx(AGENT_LINKS_PAGE_URL) ?></a>)
    ჯერჯერობით, გადამოწმებამდე, ამ გვერდისგან დამოუკიდებლად, უცვლელად მუშაობს.
  </p>

  <?php if ($installFailed): ?>
    <div class="error">ცხრილები ვერ შეიქმნა: <?= htmlspecialcharsbx(implode(', ', $installFailed)) ?></div>
  <?php endif ?>

  <div class="tabs" role="tablist">
    <button type="button" role="tab" class="active" data-tab="agencies">სააგენტოები (<?= count($registry) ?>)</button>
    <button type="button" role="tab" data-tab="log">ლოგი (<?= count($logRows) ?>)</button>
  </div>

  <section data-pane="agencies">
  <div class="result" id="result">
    <h3 id="resultTitle"></h3>
    <p class="small">ეს ტექსტი შეგიძლიათ პირდაპირ გაუგზავნოთ აგენტს. მიმდინარე პაროლი ცხრილშიც ჩანს.</p>
    <textarea id="resultText" readonly></textarea>
    <button type="button" class="primary" id="resultCopy">ტექსტის კოპირება</button>
    <button type="button" id="resultCsv">CSV ფაილი</button>
    <button type="button" id="resultClose">დახურვა</button>
  </div>

  <div class="bar">
    <input type="search" id="filter" placeholder="სააგენტოს ძებნა">
    <span class="count">სააგენტო: <?= count($registry) ?>, ლინკი აქვს: <?= count($links) - count($orphans) ?>, ლინკის გარეშე (აქტიური): <?= $withoutLink ?></span>
    <button type="button" class="primary" data-action="generateAll" <?= $withoutLink ? '' : 'disabled' ?>>ლინკი ყველას, ვისაც არ აქვს (<?= $withoutLink ?>)</button>
  </div>

  <table id="agencies">
    <thead>
      <tr>
        <th>სააგენტო</th>
        <th>ს/კ</th>
        <th>რეესტრი</th>
        <th style="min-width: 290px;">ლინკი</th>
        <th>ბოლო შესვლა</th>
        <th>მოქმედება</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($registry as $key => $agency): ?>
      <?php
      $link = $links[$key] ?? null;
      $state = $link ? agentLinksPageState($link, $agency) : ['none', $agency['ACTIVE_ROWS'] > 0 ? 'ლინკი არ აქვს' : 'არააქტიური'];
      ?>
      <tr data-search="<?= htmlspecialcharsbx($key . ' ' . $agency['ID_CODE']) ?>">
        <td><?= htmlspecialcharsbx($agency['NAME']) ?></td>
        <td class="small"><?= htmlspecialcharsbx($agency['ID_CODE']) ?></td>
        <td class="small" style="white-space: nowrap;">აქტიური <?= (int)$agency['ACTIVE_ROWS'] ?> / <?= (int)$agency['ROWS'] ?></td>
        <td>
          <span class="badge <?= $state[0] ?>"><?= htmlspecialcharsbx($state[1]) ?></span>
          <?php if ($link): ?>
            <div class="small">
              პაროლი:
              <?php if ((string)$link['PASS_PLAIN'] !== ''): ?>
                <code class="pass"><?= htmlspecialcharsbx($link['PASS_PLAIN']) ?></code>
              <?php else: ?>
                არ ჩანს (შეიქმნა ძველი წესით), დააგენერირეთ ახალი
              <?php endif ?>
            </div>
            <?= agentLinksPageAuthors($link, $authorNames) ?>
          <?php endif ?>
        </td>
        <td class="small">
          <?php if ($link && $link['LAST_LOGIN_AT']): ?>
            <?= agentLinksPageDate($link['LAST_LOGIN_AT']) ?><br><?= htmlspecialcharsbx($link['LAST_IP']) ?>
          <?php endif ?>
        </td>
        <td class="actions">
          <?php if ($link): ?>
            <?= agentLinksPageLinkButtons($link, $baseUrl) ?>
          <?php elseif ($agency['ACTIVE_ROWS'] > 0): ?>
            <button type="button" class="primary" data-action="generate" data-key="<?= htmlspecialcharsbx($key) ?>">ლინკის გენერაცია</button>
          <?php endif ?>
        </td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>

  <?php if ($orphans): ?>
    <h2>ლინკები, რომელთა სააგენტო რეესტრში აღარ არის (არ მუშაობს)</h2>
    <table>
      <thead><tr><th>სააგენტო (ლინკის შექმნისას)</th><th>ვინ დააგენერირა</th><th>მოქმედება</th></tr></thead>
      <tbody>
      <?php foreach ($orphans as $link): ?>
        <tr>
          <td><?= htmlspecialcharsbx($link['AGENCY_NAME']) ?></td>
          <td><?= agentLinksPageAuthors($link, $authorNames) ?></td>
          <td class="actions"><button type="button" class="danger" data-action="delete" data-id="<?= (int)$link['ID'] ?>" data-name="<?= htmlspecialcharsbx($link['AGENCY_NAME']) ?>">წაშლა</button></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  <?php endif ?>
  </section>

  <section data-pane="log" hidden>
  <div class="bar">
    <input type="search" id="logFilter" placeholder="ძებნა ლოგში: სააგენტო, IP, ნომერი, მოწყობილობა">
    <span class="count">ბოლო <?= count($logRows) ?> ჩანაწერი: ვინ, როდის, რომელი IP-დან და რა მოწყობილობით შევიდა, რომელი ლიდი გააგზავნა</span>
  </div>
  <div class="legend">
    <b>ნომერი</b> - კლიენტის ნომერი, რომელიც აგენტმა ფორმაში ჩაწერა.
    <b>IP</b> - ინტერნეტის მისამართი, საიდანაც გვერდი გაიხსნა; ქვეყანა IP-ით დგინდება და დაახლოებითია.
    <b>მოწყობილობა</b> - რით გაიხსნა გვერდი (ტელეფონი თუ კომპიუტერი, სისტემა, ბრაუზერი) და ბრაუზერის ენა. ამას ბრაუზერი
    თვითონ გვატყობინებს, ამიტომ მინიშნებაა და არა მტკიცებულება.
    <b>იგივე IP სხვა სააგენტოზე</b> - ამ მისამართიდან სხვა სააგენტოს ლინკითაც შევიდნენ.
    <b>ამ IP-დან პორტალზე შედის</b> - იგივე მისამართიდან ბოლო დაახლოებით 7 დღეში პორტალზე თანამშრომელი შევიდა.
  </div>
  <table id="log">
    <thead>
      <tr>
        <th>თარიღი</th>
        <th>სააგენტო</th>
        <th>მოქმედება</th>
        <th>ნომერი</th>
        <th>დილი</th>
        <th>IP</th>
        <th>მოწყობილობა</th>
      </tr>
    </thead>
    <tbody>
    <?php if (!$logRows): ?>
      <tr><td colspan="7" class="small">ჩანაწერი ჯერ არ არის.</td></tr>
    <?php endif ?>
    <?php foreach ($logRows as $row): ?>
      <?php
      $actionName = $actionNames[$row['ACTION']] ?? $row['ACTION'];
      $device = agentLinksDevice($row['UA']);
      $language = agentLinksLanguageName($row['LANG'] ?? '');
      $country = agentLinksCountry($row['IP']);
      $otherAgencies = array_values(array_diff($agenciesByIp[$row['IP']] ?? [], [$row['AGENCY_NAME']]));
      $staff = $staffByIp[$row['IP']] ?? [];
      $search = implode(' ', array_merge(
          [$row['AGENCY_NAME'], $actionName, $row['IP'], $row['IP_FWD'], $row['INFO'], $device, $language, $country, (int)$row['DEAL_ID'] > 0 ? (string)$row['DEAL_ID'] : ''],
          $otherAgencies,
          $staff
      ));
      ?>
      <tr data-search="<?= htmlspecialcharsbx(mb_strtolower($search)) ?>">
        <td class="small" style="white-space: nowrap;"><?= agentLinksPageDate($row['CREATED_AT']) ?></td>
        <td><?= htmlspecialcharsbx($row['AGENCY_NAME']) ?></td>
        <td><?= htmlspecialcharsbx($actionName) ?></td>
        <td><?= htmlspecialcharsbx($row['INFO']) ?></td>
        <td>
          <?php if ((int)$row['DEAL_ID'] > 0): ?>
            <a href="/crm/deal/details/<?= (int)$row['DEAL_ID'] ?>/" target="_blank">#<?= (int)$row['DEAL_ID'] ?></a>
          <?php endif ?>
        </td>
        <td>
          <code><?= htmlspecialcharsbx($row['IP']) ?></code>
          <?php if ($country !== ''): ?>
            <div class="small">ქვეყანა: <?= htmlspecialcharsbx($country) ?></div>
          <?php endif ?>
          <?php if ($row['IP_FWD'] !== '' && $row['IP_FWD'] !== $row['IP']): ?>
            <div class="small">გადამისამართებით: <?= htmlspecialcharsbx($row['IP_FWD']) ?></div>
          <?php endif ?>
          <?php if ($otherAgencies): ?>
            <div class="note">იგივე IP სხვა სააგენტოზე: <?= agentLinksPageNames($otherAgencies) ?></div>
          <?php endif ?>
          <?php if ($staff): ?>
            <div class="note">ამ IP-დან პორტალზე შედის: <?= agentLinksPageNames($staff) ?></div>
          <?php endif ?>
        </td>
        <td class="small">
          <div title="<?= htmlspecialcharsbx($row['UA']) ?>"><?= htmlspecialcharsbx($device !== '' ? $device : 'უცნობია') ?></div>
          <?php if ($language !== ''): ?>
            <div>ბრაუზერის ენა: <?= htmlspecialcharsbx($language) ?></div>
          <?php endif ?>
        </td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  </section>
</div>
<div class="toast" id="toast"></div>

<script>
(function () {
  const API_URL = 'api.php?sessid=' + <?= json_encode(bitrix_sessid()) ?>;
  const result = document.getElementById('result');
  const resultText = document.getElementById('resultText');
  const resultTitle = document.getElementById('resultTitle');
  let resultItems = [];
  let reloadOnClose = false;

  function toast(message) {
    const el = document.getElementById('toast');
    el.textContent = message;
    el.classList.add('show');
    setTimeout(function () { el.classList.remove('show'); }, 2200);
  }

  function copyText(text, done) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(function () { toast(done); }, function () { toast('კოპირება ვერ მოხერხდა'); });
      return;
    }
    const area = document.createElement('textarea');
    area.value = text;
    document.body.appendChild(area);
    area.select();
    document.execCommand('copy');
    area.remove();
    toast(done);
  }

  async function call(payload) {
    const response = await fetch(API_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json; charset=utf-8' },
      body: JSON.stringify(payload)
    });
    const data = await response.json().catch(function () { return {}; });
    if (!response.ok || !data.ok) {
      throw new Error(data.error || 'შეცდომა (' + response.status + ')');
    }
    return data;
  }

  // ჩანართები: სააგენტოები / ლოგი. მისამართში #log რჩება, რომ გადატვირთვისას იგივე ჩანართი გაიხსნას
  function showTab(name) {
    document.querySelectorAll('.tabs button').forEach(function (tab) {
      tab.classList.toggle('active', tab.dataset.tab === name);
    });
    document.querySelectorAll('[data-pane]').forEach(function (pane) {
      pane.hidden = pane.dataset.pane !== name;
    });
    history.replaceState(null, '', name === 'log' ? '#log' : location.pathname + location.search);
  }
  if (location.hash === '#log') {
    showTab('log');
  }

  // ლინკი და პაროლი ტექსტად, რომელიც აგენტს პირდაპირ გაეგზავნება.
  // changed: მონაცემი შეიცვალა (ახალი ლინკი / პაროლი) - დახურვისას გვერდი გადაიტვირთება
  function showResult(title, items, errors, changed) {
    resultItems = items;
    reloadOnClose = changed;
    resultTitle.textContent = title;
    const blocks = items.map(function (item) {
      return 'მონოლით ჯგუფი - აგენტის ფორმა\nსააგენტო: ' + item.name + '\nლინკი: ' + item.url + '\nპაროლი: ' + item.password;
    });
    (errors || []).forEach(function (error) { blocks.push('ვერ შეიქმნა: ' + error); });
    resultText.value = blocks.join('\n\n');
    resultText.style.minHeight = Math.min(420, 110 + 90 * Math.max(0, items.length - 1)) + 'px';
    document.getElementById('resultCsv').style.display = items.length > 1 ? '' : 'none';
    result.classList.add('show');
    result.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  document.getElementById('resultCopy').addEventListener('click', function () {
    copyText(resultText.value, 'დაკოპირდა');
  });

  document.getElementById('resultCsv').addEventListener('click', function () {
    const quote = function (value) { return '"' + String(value).replace(/"/g, '""') + '"'; };
    const lines = ['სააგენტო;ლინკი;პაროლი'].concat(resultItems.map(function (item) {
      return [item.name, item.url, item.password].map(quote).join(';');
    }));
    const blob = new Blob(['\ufeff' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'agent-links.csv';
    a.click();
    URL.revokeObjectURL(a.href);
  });

  document.getElementById('resultClose').addEventListener('click', function () {
    if (reloadOnClose) {
      location.reload();
    } else {
      result.classList.remove('show');
    }
  });

  document.addEventListener('click', async function (event) {
    const button = event.target.closest('button');
    if (!button) return;

    if (button.dataset.tab) {
      showTab(button.dataset.tab);
      return;
    }
    if (button.dataset.copy) {
      copyText(button.dataset.copy, 'ლინკი დაკოპირდა');
      return;
    }
    if (button.dataset.show) {
      showResult('ლინკი და პაროლი', [{
        name: button.dataset.name,
        url: button.dataset.url,
        password: button.dataset.password
      }], [], false);
      return;
    }

    const action = button.dataset.action;
    if (!action) return;
    const name = button.dataset.name || '';

    if (action === 'password' && !confirm(name + '\n\nახალი პაროლის შემდეგ ძველი აღარ იმუშავებს და აგენტს თავიდან მოუწევს შესვლა. გავაგრძელო?')) return;
    if (action === 'delete' && !confirm(name + '\n\nლინკი წაიშლება და აღარ იმუშავებს. გავაგრძელო?')) return;
    if (action === 'generateAll' && !confirm('ლინკი და პაროლი შეექმნება ყველა აქტიურ სააგენტოს, რომელსაც ჯერ არ აქვს. გავაგრძელო?')) return;

    button.disabled = true;
    try {
      const data = await call({
        action: action,
        id: Number(button.dataset.id || 0),
        key: button.dataset.key || '',
        active: button.dataset.active || ''
      });
      if (action === 'generate') {
        showResult('ლინკი შეიქმნა', data.items, [], true);
      } else if (action === 'generateAll') {
        showResult('შეიქმნა ' + data.items.length + ' ლინკი', data.items, data.errors, true);
      } else if (action === 'password') {
        showResult('ახალი პაროლი', data.items, [], true);
      } else {
        location.reload();
      }
    } catch (error) {
      alert(error.message);
      button.disabled = false;
    }
  });

  function bindFilter(inputId, tableId) {
    const input = document.getElementById(inputId);
    input.addEventListener('input', function () {
      const query = input.value.trim().toLowerCase();
      document.querySelectorAll('#' + tableId + ' tbody tr').forEach(function (row) {
        row.style.display = !query || (row.dataset.search || '').indexOf(query) !== -1 ? '' : 'none';
      });
    });
  }
  bindFilter('filter', 'agencies');
  bindFilter('logFilter', 'log');
})();
</script>
</body>
</html>
