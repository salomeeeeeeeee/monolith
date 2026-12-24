<?php
/**
 * ხელშეკრულებების ჩამოტვირთვა პროექტის მიხედვით.
 * პროექტის არჩევისას ჩანს მხოლოდ ამ პროექტის ხელშეკრულებები (სურვილისამებრ - მხოლოდ ერთი ტიპის);
 * ღილაკი არჩეულ პროექტს / ტიპს ერთ ZIP-ად ჩამოტვირთავს.
 *
 * წყარო: სია 18 (AGREEMENT - ფაილი, DEAL_ID - დილი). პროექტი იკითხება მიბმული დილიდან.
 * მომხმარებელი ხედავს მხოლოდ იმ დილების ხელშეკრულებებს, რომლებზეც CRM-ში წვდომა აქვს.
 */
require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_before.php");

global $USER, $DB, $APPLICATION;

const PA_IBLOCK_ID       = 18;
const PA_PROP_DEAL       = 'DEAL_ID';
const PA_PROP_FILE       = 'AGREEMENT';
const PA_PROP_FILE_SPARE = 'NEW_FIELD';              // გამოიყენება მხოლოდ მაშინ, თუ AGREEMENT ცარიელია
const PA_UF_PROJECT      = 'UF_CRM_1779277729207';   // დილი: პროექტი
const PA_UF_NUMBER       = 'UF_CRM_1779277613798';   // დილი: ქონების ნომერი
const PA_UF_TYPE         = 'UF_CRM_1779277898205';   // დილი: ტიპი (ბინა / საოფისე / ავტოსადგომი)
const PA_NO_PROJECT      = 'პროექტის გარეშე';

// პროექტის კოდი დოკუმენტის სახელისთვის. იძებნება დილის პროექტის დასახელებაში (რეგისტრი და ჰარები არ აქვს მნიშვნელობა),
// ე.ი. 'ETHNO' ემთხვევა „ETHNO"-საც და „Ethno City"-საც. თუ არცერთი არ დაემთხვა - სახელში პროექტის სრული დასახელება რჩება
const PA_PROJECT_CODES = array(
    'GREEN CITY COMFORT' => 'MGCC',
    'GREEN CITY PLUS'    => 'MGCP',
    'ETHNO'              => 'EC',
    'DIGHOMI'            => 'DC',
    'DEPO'               => 'ND',    // Monolith New Depo
);

// ============================================================
// HELPERS
// ============================================================

function paText($value) {
    if (is_array($value)) $value = implode(', ', array_filter($value, 'is_scalar'));
    return trim(preg_replace('/\s+/u', ' ', (string)$value));
}

/** DEAL_ID ინახება როგორც "123" ან "D_123"; ცარიელისას ვცდილობთ სახელიდან: „ხელშეკრულება — დილი #123" */
function paParseDealId($value, $elementName) {
    if (is_array($value)) $value = reset($value);
    if (preg_match('/^(?:D_)?(\d+)$/', trim((string)$value), $m)) return (int)$m[1];
    if (trim((string)$value) === '' && preg_match('/#\s*(\d+)/u', (string)$elementName, $m)) return (int)$m[1];
    return 0;
}

/** დილები ID-ით, მიმდინარე მომხმარებლის CRM უფლებებით */
function paGetDeals($dealIds) {
    $deals = array();
    foreach (array_chunk(array_values(array_unique(array_filter($dealIds))), 500) as $chunk) {
        $res = CCrmDeal::GetListEx(array('ID' => 'ASC'), array('@ID' => $chunk, 'CHECK_PERMISSIONS' => 'Y'), false, false,
            array('ID', 'TITLE', 'CONTACT_NAME', 'CONTACT_LAST_NAME', 'COMPANY_TITLE', PA_UF_PROJECT, PA_UF_NUMBER, PA_UF_TYPE));
        while ($row = $res->Fetch()) $deals[(int)$row['ID']] = $row;
    }
    return $deals;
}

/** ფაილების ჩანაწერები b_file-დან, ID-ით */
function paGetFileRows($fileIds) {
    global $DB;
    $rows = array();
    foreach (array_chunk($fileIds, 500) as $chunk) {
        $res = $DB->Query('SELECT ID, SUBDIR, FILE_NAME, ORIGINAL_NAME FROM b_file WHERE ID IN (' . implode(',', array_map('intval', $chunk)) . ')');
        while ($row = $res->Fetch()) $rows[(int)$row['ID']] = $row;
    }
    return $rows;
}

/** სია 18-ის ყველა ხელმისაწვდომი ხელშეკრულება, ახალი ზემოთ */
function paGetAgreements($isAdmin) {
    $found = array(); // file_id => array(...)
    $res = CIBlockElement::GetList(array('ID' => 'DESC'), array('IBLOCK_ID' => PA_IBLOCK_ID, 'CHECK_PERMISSIONS' => 'N'), false, false,
        array('ID', 'IBLOCK_ID', 'NAME', 'DATE_CREATE', 'PROPERTY_' . PA_PROP_DEAL, 'PROPERTY_' . PA_PROP_FILE, 'PROPERTY_' . PA_PROP_FILE_SPARE));
    while ($row = $res->Fetch()) {
        $value = $row['PROPERTY_' . PA_PROP_FILE . '_VALUE'] ?? '';
        if (empty($value)) $value = $row['PROPERTY_' . PA_PROP_FILE_SPARE . '_VALUE'] ?? '';
        foreach ((array)$value as $fileId) {
            $fileId = (int)$fileId;
            if ($fileId <= 0 || isset($found[$fileId])) continue;
            $found[$fileId] = array(
                'element' => paText($row['NAME']),
                'date'    => substr((string)$row['DATE_CREATE'], 0, 10),
                'deal_id' => paParseDealId($row['PROPERTY_' . PA_PROP_DEAL . '_VALUE'] ?? '', $row['NAME']),
            );
        }
    }
    if (!$found) return array();

    $deals    = paGetDeals(array_column($found, 'deal_id'));
    $fileRows = paGetFileRows(array_keys($found));

    $items = array();
    foreach ($found as $fileId => $f) {
        $deal = $deals[$f['deal_id']] ?? null;
        // დილი წაშლილია / მიბმული არ არის / წვდომა არ არის - მხოლოდ ადმინისტრატორს უჩანს
        if (!$deal && !$isAdmin) continue;
        $deal = $deal ?: array();

        $client = paText(($deal['CONTACT_NAME'] ?? '') . ' ' . ($deal['CONTACT_LAST_NAME'] ?? ''));
        if ($client === '') $client = paText($deal['COMPANY_TITLE'] ?? '');
        if ($client === '') $client = paText($deal['TITLE'] ?? '');
        if ($client === '') $client = $f['element'];

        $fileRow = $fileRows[$fileId] ?? null;
        $ext = $fileRow ? strtolower(pathinfo($fileRow['ORIGINAL_NAME'] ?: $fileRow['FILE_NAME'], PATHINFO_EXTENSION)) : '';
        $project = paText($deal[PA_UF_PROJECT] ?? '');
        $docName = paDocName($f['date'], paProjectCode($project), $client, $f['deal_id']);
        if ($project === '') $project = PA_NO_PROJECT;

        $items[] = array(
            'id'          => $fileId,
            'file'        => $fileRow,
            'ext'         => preg_match('/^[a-z0-9]{1,8}$/', $ext) ? $ext : '',
            'name'        => $docName,
            'client'      => $client,
            'deal_id'     => $f['deal_id'],
            'number'      => paText($deal[PA_UF_NUMBER] ?? ''),
            'type'        => paText($deal[PA_UF_TYPE] ?? ''),
            'date'        => $f['date'],
            'project'     => $project,
            'project_key' => mb_strtoupper($project, 'UTF-8'),
        );
    }
    return $items;
}

/** ფაილის გზა სერვერზე; '' - თუ ვერ მოიძებნა */
function paGetFilePath($item) {
    $row = $item['file'];
    if (!$row) return '';

    $uploadDir = COption::GetOptionString('main', 'upload_dir', 'upload');
    $path = $_SERVER['DOCUMENT_ROOT'] . '/' . $uploadDir . '/' . $row['SUBDIR'] . '/' . $row['FILE_NAME'];
    if (is_file($path)) return $path;

    // ღრუბლოვანი საცავი: Bitrix დროებით ასლს ქმნის
    $arFile = CFile::MakeFileArray((int)$item['id']);
    $tmp = is_array($arFile) ? ($arFile['tmp_name'] ?? '') : '';
    return ($tmp !== '' && is_file($tmp)) ? $tmp : '';
}

function paCleanName($name) {
    return trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1F\s]+/u', ' ', $name), ' .');
}

function paProjectCode($project) {
    $norm = function ($text) { return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtoupper($text, 'UTF-8')); };
    foreach (PA_PROJECT_CODES as $needle => $code) {
        if (strpos($norm($project), $norm($needle)) !== false) return $code;
    }
    return $project;
}

/** დოკუმენტის სახელი: თარიღი_პროექტი_კლიენტი_დილის ნომერი, მაგ. „20.12.2026_EC_გიორგი ბერიძე_1234". ცარიელი ნაწილი გამოტოვდება */
function paDocName($date, $project, $client, $dealId) {
    $client = paCleanName($client);
    if (mb_strlen($client, 'UTF-8') > 60) $client = rtrim(mb_substr($client, 0, 60, 'UTF-8'));
    $parts = array(paCleanName($date), paCleanName($project), $client, $dealId > 0 ? (string)$dealId : '');
    return implode('_', array_filter($parts, 'strlen'));
}

function paDownloadName($item, $suffix = '') {
    return ($item['name'] !== '' ? $item['name'] : 'ხელშეკრულება') . $suffix . ($item['ext'] !== '' ? '.' . $item['ext'] : '');
}

/** ფაილის გაგზავნა ბრაუზერში და დასრულება */
function paSendFile($path, $downloadName, $contentType, $deleteAfter = false) {
    while (ob_get_level() > 0) ob_end_clean();
    $ext = pathinfo($downloadName, PATHINFO_EXTENSION);
    header('Content-Type: ' . $contentType);
    // ქართული სახელი - filename* (UTF-8); filename - ძველი ბრაუზერებისთვის
    header('Content-Disposition: attachment; filename="agreement' . ($ext !== '' ? '.' . $ext : '') . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    if ($deleteAfter) @unlink($path);
    exit;
}

/** პროექტის ყველა ხელშეკრულება ერთ ZIP-ში. შეცდომისას აბრუნებს ტექსტს */
function paSendProjectZip($items, $label) {
    if (!class_exists('ZipArchive')) return 'სერვერზე PHP-ის zip გაფართოება არ არის ჩართული';

    // დიდი არქივი: დროის ლიმიტის გარეშე და სესიის დაბლოკვის გარეშე (პორტალის სხვა გვერდები არ გაიჭედება)
    @set_time_limit(0);
    ignore_user_abort(true);
    session_write_close();

    $zipPath = tempnam(sys_get_temp_dir(), 'pazip_');
    $zip = new ZipArchive();
    if ($zipPath === false || $zip->open($zipPath, ZipArchive::OVERWRITE) !== true) {
        return 'ZIP ფაილის შექმნა ვერ მოხერხდა';
    }

    $added   = 0;
    $used    = array();
    $missing = array();
    foreach ($items as $item) {
        // ერთნაირი სახელები: „... (2).pdf"
        $n = 1;
        do {
            $name = paDownloadName($item, $n > 1 ? ' (' . $n . ')' : '');
            $n++;
        } while (isset($used[mb_strtolower($name, 'UTF-8')]));

        $path = paGetFilePath($item);
        if ($path !== '' && is_readable($path) && $zip->addFile($path, $name)) {
            $used[mb_strtolower($name, 'UTF-8')] = true;
            $zip->setCompressionName($name, ZipArchive::CM_STORE); // PDF / ფოტო უკვე შეკუმშულია - ასე ბევრად სწრაფია
            $added++;
        } else {
            $missing[] = $name;
        }
    }
    if ($missing && $added) {
        $zip->addFromString('_ვერ მოიძებნა.txt', "ეს ფაილები სერვერზე ვერ მოიძებნა:\r\n" . implode("\r\n", $missing));
    }
    if (!$zip->close() || !$added) {
        @unlink($zipPath);
        return $added ? 'ZIP ფაილის შექმნა ვერ მოხერხდა (შეამოწმეთ თავისუფალი ადგილი სერვერზე)' : 'ფაილები სერვერზე ვერ მოიძებნა';
    }
    paSendFile($zipPath, paCleanName($label) . ' - ხელშეკრულებები - ' . date('d.m.Y') . '.zip', 'application/zip', true);
}

// ============================================================
// DATA + DOWNLOADS (HTML-ის გამოტანამდე)
// ============================================================

$projects   = array(); // key => array(label, files)
$errorText  = '';
$projectKey = mb_strtoupper(paText(is_string($_GET['project'] ?? null) ? $_GET['project'] : ''), 'UTF-8');
$typeFilter = paText(is_string($_GET['type'] ?? null) ? $_GET['type'] : '');

if ($USER->IsAuthorized()) {
    if (!CModule::IncludeModule('iblock') || !CModule::IncludeModule('crm')) die('iblock / crm module is not installed');

    $agreements = paGetAgreements($USER->IsAdmin());
    foreach ($agreements as $item) {
        $k = $item['project_key'];
        if (!isset($projects[$k])) $projects[$k] = array('label' => $item['project'], 'files' => array());
        $projects[$k]['files'][] = $item;
    }
    // ანბანურად, „პროექტის გარეშე" ბოლოში
    $noProjectKey = mb_strtoupper(PA_NO_PROJECT, 'UTF-8');
    uksort($projects, function ($a, $b) use ($noProjectKey) {
        return array((string)$a === $noProjectKey, (string)$a) <=> array((string)$b === $noProjectKey, (string)$b);
    });

    $download = $_GET['download'] ?? '';
    if ($download === 'all') {
        if (!isset($projects[$projectKey])) {
            $errorText = 'პროექტი ვერ მოიძებნა';
        } else {
            $zipFiles = $projects[$projectKey]['files'];
            $zipLabel = $projects[$projectKey]['label'];
            if ($typeFilter !== '') {
                $zipFiles = array_values(array_filter($zipFiles, function ($f) use ($typeFilter) { return $f['type'] === $typeFilter; }));
                $zipLabel .= ' - ' . $typeFilter;
            }
            $errorText = $zipFiles ? paSendProjectZip($zipFiles, $zipLabel) : 'ამ ტიპის ხელშეკრულება ვერ მოიძებნა';
        }
    } elseif ($download === 'one') {
        $errorText = 'ფაილი ვერ მოიძებნა';
        // მხოლოდ ამ მომხმარებლისთვის ხილული სიიდან - სხვა ფაილის ID არ იმუშავებს
        foreach ($agreements as $item) {
            if ($item['id'] !== (int)($_GET['id'] ?? 0)) continue;
            $path = paGetFilePath($item);
            if ($path !== '') paSendFile($path, paDownloadName($item), 'application/octet-stream');
        }
    }
}

// JS-ისთვის მხოლოდ საჭირო ველები
$jsProjects = array();
foreach ($projects as $k => $p) {
    $files = array();
    foreach ($p['files'] as $f) {
        $meta = array_filter(array($f['type'], $f['number'] !== '' ? 'N' . $f['number'] : '', strtoupper($f['ext'])), 'strlen');
        $files[] = array('id' => $f['id'], 'name' => $f['name'], 'type' => $f['type'],
            'search' => $f['client'] . ' ' . ($f['number'] !== '' ? 'N' . $f['number'] : '') . ' ' . ($f['deal_id'] ?: ''), 'meta' => implode(' · ', $meta));
    }
    $jsProjects[] = array('key' => (string)$k, 'label' => $p['label'], 'files' => $files);
}

// ============================================================
// PAGE
// ============================================================

require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/header.php");
$APPLICATION->SetTitle('ხელშეკრულებები პროექტის მიხედვით');
?>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">
<style>
    .pa-page, .pa-page * { box-sizing: border-box; }
    .pa-page { background: #F0F4F8; font-family: 'Inter', sans-serif; color: #1a202c; min-height: 100vh; padding: 40px 20px; }
    .pa-shell { width: 100%; max-width: 640px; margin: 0 auto; }
    .pa-head { text-align: center; margin-bottom: 28px; }
    .pa-head h1 { font-family: 'Space Grotesk', sans-serif; font-size: 22px; font-weight: 700; color: #1a202c; margin: 0 0 4px; }
    .pa-head p { font-size: 13px; color: #718096; margin: 0; }
    .pa-card { background: #fff; border-radius: 16px; padding: 32px; box-shadow: 0 2px 8px rgba(0,0,0,.06), 0 8px 32px rgba(0,0,0,.06); }
    .pa-label { display: block; font-size: 12px; font-weight: 600; letter-spacing: .7px; color: #718096; margin-bottom: 7px; }
    .pa-select {
        width: 100%; padding: 11px 36px 11px 14px; border: 1.5px solid #E2E8F0; border-radius: 10px;
        background: #F7FAFC url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' fill='none'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%23718096' stroke-width='1.6' stroke-linecap='round'/%3E%3C/svg%3E") no-repeat right 13px center;
        font-family: 'Inter', sans-serif; font-size: 14px; color: #2D3748;
        appearance: none; -webkit-appearance: none; cursor: pointer; outline: none; transition: border-color .2s, box-shadow .2s;
    }
    .pa-select:focus { border-color: #4299E1; box-shadow: 0 0 0 3px rgba(66,153,225,.15); background-color: #fff; }
    .pa-search {
        width: 100%; padding: 11px 14px; border: 1.5px solid #E2E8F0; border-radius: 10px; background: #F7FAFC;
        font-family: 'Inter', sans-serif; font-size: 14px; color: #2D3748; outline: none; transition: border-color .2s, box-shadow .2s;
    }
    .pa-search:focus { border-color: #4299E1; box-shadow: 0 0 0 3px rgba(66,153,225,.15); background-color: #fff; }
    .pa-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    @media (max-width: 480px) { .pa-row { grid-template-columns: 1fr; } }
    .pa-field { margin-top: 20px; }
    .pa-empty { padding: 16px; font-size: 13px; color: #718096; text-align: center; }
    .pa-result { margin-top: 24px; }
    .pa-list { list-style: none; margin: 0; padding: 0; border: 1.5px solid #E2E8F0; border-radius: 10px; max-height: 420px; overflow-y: auto; }
    .pa-item { display: flex; align-items: center; gap: 12px; padding: 11px 14px; border-bottom: 1px solid #EDF2F7; }
    .pa-item:last-child { border-bottom: none; }
    .pa-info { flex: 1; min-width: 0; }
    .pa-name { font-size: 14px; font-weight: 500; color: #2D3748; overflow-wrap: anywhere; }
    .pa-meta { font-size: 12px; color: #718096; margin-top: 2px; }
    .pa-one { flex-shrink: 0; display: flex; padding: 8px; border-radius: 8px; color: #3182CE; }
    .pa-one:hover { background: #EBF8FF; }
    .pa-page svg { width: 16px; height: 16px; stroke: currentColor; fill: none; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
    .pa-btn {
        width: 100%; margin-top: 20px; padding: 13px 20px; border-radius: 10px; background: #3182CE; color: #fff !important;
        font-size: 14px; font-weight: 600; text-decoration: none !important; display: flex; align-items: center; justify-content: center; gap: 8px;
        transition: background .2s, box-shadow .2s; box-shadow: 0 2px 8px rgba(49,130,206,.3);
    }
    .pa-btn:hover { background: #2B6CB0; box-shadow: 0 4px 16px rgba(49,130,206,.35); }
    .pa-btn.is-busy { opacity: .65; pointer-events: none; }
    .pa-error { background: #FFF5F5; border: 1.5px solid #FEB2B2; border-radius: 10px; padding: 14px 16px; margin-bottom: 20px; font-size: 13px; color: #C53030; text-align: center; }
    .pa-page [hidden] { display: none !important; }
</style>

<div class="pa-page">
    <div class="pa-shell">
        <div class="pa-head">
            <h1>ხელშეკრულებები პროექტის მიხედვით</h1>
            <p>აირჩიეთ პროექტი და ჩამოტვირთეთ მისი ყველა ხელშეკრულება ერთად</p>
        </div>
        <div class="pa-card">
            <?php if ($errorText): ?>
                <div class="pa-error">&#9888; <?= htmlspecialchars($errorText) ?></div>
            <?php endif; ?>
            <?php if (!$USER->IsAuthorized()): ?>
                <div class="pa-error" style="margin-bottom:0">&#9888; საჭიროა ავტორიზაცია</div>
            <?php elseif (!$jsProjects): ?>
                <div class="pa-error" style="margin-bottom:0">&#9888; თქვენთვის ხელმისაწვდომი ხელშეკრულებები ვერ მოიძებნა</div>
            <?php else: ?>
                <div class="pa-row">
                    <div>
                        <label class="pa-label" for="paProject">პროექტი</label>
                        <select id="paProject" class="pa-select">
                            <option value="">აირჩიეთ პროექტი</option>
                        </select>
                    </div>
                    <div>
                        <label class="pa-label" for="paType">ქონების ტიპი</label>
                        <select id="paType" class="pa-select">
                            <option value="">ყველა ტიპი</option>
                        </select>
                    </div>
                </div>
                <div class="pa-field">
                    <label class="pa-label" for="paSearch">ძებნა</label>
                    <input type="search" id="paSearch" class="pa-search" placeholder="კლიენტის სახელი, ქონების ან დილის ნომერი" autocomplete="off">
                </div>
                <div class="pa-result" id="paResult" hidden>
                    <ul class="pa-list" id="paList"></ul>
                    <a class="pa-btn" id="paAll" href="#">
                        <svg viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                        <span id="paAllText"></span>
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($jsProjects): ?>
<script>
(function () {
    var projects = <?= json_encode($jsProjects, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
    var initial  = <?= json_encode($projectKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>;

    var select  = document.getElementById('paProject');
    var typeSel = document.getElementById('paType');
    var search  = document.getElementById('paSearch');
    var result  = document.getElementById('paResult');
    var list    = document.getElementById('paList');
    var allBtn  = document.getElementById('paAll');
    var allText = document.getElementById('paAllText');
    var icon    = allBtn.querySelector('svg');
    var timer   = null;

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        n.className = cls;
        if (text) n.textContent = text;
        return n;
    }

    projects.forEach(function (p) {
        var opt = document.createElement('option');
        opt.value = p.key;
        opt.textContent = p.label;
        select.appendChild(opt);
    });

    // ტიპები - მხოლოდ ის, რაც ხელშეკრულებებში რეალურად გვხვდება
    var types = [];
    projects.forEach(function (p) {
        p.files.forEach(function (f) { if (f.type && types.indexOf(f.type) === -1) types.push(f.type); });
    });
    types.sort().forEach(function (t) {
        var opt = document.createElement('option');
        opt.value = t;
        opt.textContent = t;
        typeSel.appendChild(opt);
    });

    function norm(text) {
        return text.toLowerCase().replace(/\s+/g, ' ').trim();
    }

    // პროექტი არჩეულია - ტიპი / ძებნა მასში; არ არის არჩეული - ყველა პროექტში
    function render() {
        var p     = projects.filter(function (x) { return x.key === select.value; })[0];
        var type  = typeSel.value;
        var words = norm(search.value).split(' ').filter(Boolean);
        clearTimeout(timer);
        allBtn.classList.remove('is-busy');
        list.innerHTML = '';
        result.hidden = !p && !type && !words.length;
        if (result.hidden) return;

        (p ? [p] : projects).forEach(function (proj) {
            proj.files.forEach(function (f) {
                if (type && f.type !== type) return;
                var haystack = norm(f.search);
                if (!words.every(function (w) { return haystack.indexOf(w) !== -1; })) return;

                var li   = el('li', 'pa-item');
                var info = el('div', 'pa-info');
                info.appendChild(el('div', 'pa-name', f.name));
                info.appendChild(el('div', 'pa-meta', (p ? '' : proj.label + ' · ') + f.meta));
                var a = el('a', 'pa-one');
                a.href = '?download=one&id=' + f.id;
                a.title = 'მხოლოდ ამ ფაილის ჩამოტვირთვა';
                a.setAttribute('aria-label', a.title + ': ' + f.name);
                a.appendChild(icon.cloneNode(true));
                li.appendChild(info);
                li.appendChild(a);
                list.appendChild(li);
            });
        });
        // ღილაკი ჩამოტვირთავს პროექტს (არჩეული ტიპით), ტექსტურ ძებნას არ ითვალისწინებს - ამიტომ ძებნის დროს დამალულია
        allBtn.hidden = !p || words.length > 0 || !list.children.length;
        if (!list.children.length) list.appendChild(el('li', 'pa-empty', 'ხელშეკრულება ვერ მოიძებნა'));
        allText.textContent = 'ყველას ჩამოტვირთვა';
        allBtn.href = p ? '?download=all&project=' + encodeURIComponent(p.key) + (type ? '&type=' + encodeURIComponent(type) : '') : '#';
    }

    select.addEventListener('change', render);
    typeSel.addEventListener('change', render);
    search.addEventListener('input', render);
    allBtn.addEventListener('click', function () {
        // გვერდი არ განახლდება - ღილაკი თავისით ბრუნდება (ორმაგი დაჭერისგან დაცვა)
        setTimeout(function () { allBtn.classList.add('is-busy'); }, 0);
        timer = setTimeout(function () { allBtn.classList.remove('is-busy'); }, 10000);
    });

    if (projects.some(function (p) { return p.key === initial; })) select.value = initial;
    render();
})();
</script>
<?php endif; ?>
<?php require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/footer.php"); ?>