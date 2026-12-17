<?php
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');
require_once($_SERVER['DOCUMENT_ROOT'] . '/rest/local/api/calculator/helpers.php');

CModule::IncludeModule('crm');
CJSCore::Init(['jquery', 'date']);

global $USER;

$APPLICATION->SetTitle('განვადების კალკულატორი');

$dealID = null;
$prod_ID = $_GET['ProductID'] ?? null;

$dealIdParam = $_GET['dealid'] ?? $_GET['dealId'] ?? $_GET['DEAL_ID'] ?? null;
if (!empty($dealIdParam) && $dealIdParam !== 'UNDEFINED') {
    $dealID = intval($dealIdParam);
}

if (!$dealID && !$prod_ID) {
    exit('არასწორი პარამეტრები — საჭიროა dealid ან ProductID');
}

// რესტრუქტურიზაცია (After Sales დილის ღილაკი, &restruct=Y): გაყიდული დილის გრაფიკი, გადახდილი ნაწილი რჩება,
// დარჩენილი ვალი ნაწილდება; გაგზავნა დასადასტურებლად (local/php_interface/restructuring.php)
$restruct = null;
if (($_GET['restruct'] ?? '') === 'Y' && $dealID) {
    if (!class_exists('Restructuring')) {
        exit('რესტრუქტურიზაციის მოდული არ არის ჩართული');
    }
    $restruct = Restructuring::pageData($dealID);
    if ($restruct['error'] !== '') {
        echo '<div style="font-family:\'Noto Sans Georgian\',sans-serif;padding:24px;max-width:900px;">'
            . '<h2 style="margin:0 0 14px;font-size:20px;">რესტრუქტურიზაცია</h2>'
            . '<div style="padding:14px 16px;border-radius:8px;background:#fdecea;color:#c0392b;font-size:14px;">'
            . htmlspecialcharsbx($restruct['error']) . '</div></div>';
        require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
        exit;
    }
    $restructOpenedFrom = (int)$dealID;
    $dealID = (int)$restruct['ctx']['saleId'];
}

$dealData = [];
$dealProds = [];
if ($dealID) {
    // რესტრუქტურიზაცია: უფლება After Sales დილზე შემოწმდა (Restructuring::pageData), გაყიდული დილი უფლების გარეშე იკითხება
    $dealData = $restruct
        ? CCrmDeal::GetListEx([], ['ID' => $dealID, 'CHECK_PERMISSIONS' => 'N'], false, false, ['*', 'UF_*'])->Fetch()
        : calcGetDealInfoByID($dealID);
    if (!$dealData) {
        exit('დილი ვერ მოიძებნა');
    }
    $dealProds = CCrmDeal::LoadProductRows($dealID);
}
$productInfo = [];

if ($prod_ID) {
    $productInfo = calcGetProductDataByID($prod_ID);
} elseif (!empty($dealProds[0]['PRODUCT_ID'])) {
    $prod_ID = $dealProds[0]['PRODUCT_ID'];
    $productInfo = calcGetProductDataByID($prod_ID);
}

if (empty($productInfo[0])) {
    exit('დილზე პროდუქტი არ არის მიბმული');
}

$prod = $productInfo[0];
$totalKVM = $prod['TOTAL_AREA'] > 0 ? $prod['TOTAL_AREA'] : 1;
$oldPrice = floatval(($dealData['UF_CRM_1761658642424'] ?? null) ?: $prod['PRICE']);
$startSqmPrice = floatval(($dealData['UF_CRM_1761658662573'] ?? null) ?: $prod['KVM_PRICE']);
$projectName = ($dealData['UF_CRM_1779277729207'] ?? null) ?: $prod['PROJECT'];
if (!$projectName && !empty($prod['IBLOCK_SECTION_ID'])) {
    $sectionRes = CIBlockSection::GetByID($prod['IBLOCK_SECTION_ID']);
    if ($section = $sectionRes->GetNext()) {
        $projectName = $section['NAME'];
    }
}
$binisNomeri = ($dealData['UF_CRM_1779277613798'] ?? null) ?: $prod['Number'];

// რესტრუქტურიზაცია: საწყისი ღირებულება = მოქმედი გრაფიკის ჯამი (გრაფიკი თუ არ აქვს - დილის ფასი)
if ($restruct) {
    $oldPrice = (float)$restruct['state']['total'];
    $startSqmPrice = $totalKVM > 0 ? round($oldPrice / $totalKVM, 2) : $oldPrice;
    $restructPaidRows = [];
    foreach ($restruct['state']['paidRows'] as $i => $pr) {
        $restructPaidRows[] = ['d' => $pr['d'], 'a' => round((float)$pr['a'], 2), 'label' => Restructuring::paidRowLabel($restruct['state'], $pr, $i)];
    }
}

$dateForNBG = date('Y-m-d');
$nbgKursi = calcGetNbgRate($dateForNBG);

// ── განვადების პირობები (ლისტი 20) — პროექტის და ფართის ტიპის მიხედვით ფილტრაცია ──
$productType = $prod['PRODUCT_TYPE'] ?? '';
$conditionElements = calcGetInstallmentConditions($projectName, 20, $productType);

$instalmentPlanArr = [];
$scheduleTypeArr = [];

$scheduleTypeArr['customType'] = [
    'price' => $oldPrice,
    'kvmPrice' => $startSqmPrice,
    'discountAmount' => 0,
    'discountPerSqm' => 0,
    'discountPct' => 0,
    'oldPrice' => $oldPrice,
    'TOTAL_AREA' => $totalKVM,
    'startSqmPrice' => $startSqmPrice,
];

// ერთიანი გადახდის ფასდაკლება ლისტი 20-ის "ერთიანი" ჩანაწერიდან (DISCOUNT_PERCENT ან DISCOUNT, 0-იც ითვლება);
// ჩანაწერი არ არის ან ორივე ველი ცარიელია → ძველებურად 70$ კვ.მ.-ზე
$allCashDiscount = ['perSqm' => 70, 'pct' => $startSqmPrice > 0 ? round(70 / $startSqmPrice * 100, 2) : 0];
foreach ($conditionElements as $element) {
    if (mb_strpos((string)$element['NAME'], 'ერთიანი') === false) {
        continue;
    }
    $hasDiscount = trim(calcGetIblockPropText($element['DISCOUNT'] ?? '')) !== ''
        || trim(calcGetIblockPropText($element['DISCOUNT_PERCENT'] ?? '')) !== '';
    if ($hasDiscount) {
        $allCashDiscount = calcResolveDiscountPerSqm($element, $startSqmPrice);
    }
    break;
}
$allCashPerSqm = $allCashDiscount['perSqm'];

$scheduleTypeArr['allCash'] = [
    'price' => round($oldPrice - ($allCashPerSqm * $totalKVM), 2),
    'kvmPrice' => round($startSqmPrice - $allCashPerSqm, 2),
    'discountAmount' => round($allCashPerSqm * $totalKVM, 2),
    'discountPerSqm' => $allCashPerSqm,
    'discountPct' => $allCashDiscount['pct'],
    'oldPrice' => $oldPrice,
    'TOTAL_AREA' => $totalKVM,
    'startSqmPrice' => $startSqmPrice,
    'advancePaymentPct' => 100,
    'lastPaymentPct' => 0,
];

$instalmentPlanArr['allCash'] = 'ერთიანი გადახდა';

// გეგმების ფასები პროდუქტის ველებიდან: ნიუ დეპო (ერთიანი, 0/20/80, 60 თვიანი),
// დიღომი (ერთიანი, 50%-ზე მეტი, 50%-ზე ნაკლები)
$planPriceProject = calcPlanPriceProject($projectName);
if ($planPriceProject) {
    $planPrice = calcProductPlanPrice($prod, 'ერთიანი გადახდა', $planPriceProject);
    if ($planPrice) {
        $scheduleTypeArr['allCash'] = calcApplyPlanPrice($scheduleTypeArr['allCash'], $planPrice, $oldPrice, $totalKVM, $startSqmPrice);
    }
}

foreach ($conditionElements as $element) {
    // ერთიანი გადახდა ცალკე ტიპია, შიდა განვადების გრაფიკებში არ ჩანს
    if (mb_strpos((string)$element['NAME'], 'ერთიანი') !== false) {
        continue;
    }

    $planPrice = $planPriceProject ? calcProductPlanPrice($prod, $element['NAME'], $planPriceProject) : null;
    if ($planPrice === false) {
        continue; // 60 თვიანი ამ ფართზე დაშვებული არ არის
    }

    // ფასდაკლება: DISCOUNT_PERCENT (%) უპირატესია, სხვა შემთხვევაში DISCOUNT ($)
    $discountInfo = calcResolveDiscountPerSqm($element, $startSqmPrice);
    $discountPerSqm = $discountInfo['perSqm'];
    $discountPct = $discountInfo['pct'];
    $advancePct = calcGetConditionPercent(
        $element,
        ['ADVANCE_PAYNMENT', 'ADVANCE_PAYMENT', 'PIRVELADI_SHENETANI', 'FIRST_PAYMENT', 'ADVANCE_PERCENT'],
        'calcParseAdvancePctFromName'
    );
    $lastPct = calcGetConditionPercent(
        $element,
        ['LAST_PAYMENT', 'Bolo_SHENETANI', 'LAST_PAYMENT_PERCENT', 'BOLO_SHENETANI'],
        'calcParseLastPctFromName'
    );
    $discountAmount = round($discountPerSqm * $totalKVM, 2);
    $price = round($oldPrice - $discountAmount, 2);
    $kvmPrice = $totalKVM > 0 ? round($price / $totalKVM, 2) : 0;
    $months = calcParseMonthsFromName($element['NAME']);
    $endDateFixed = calcFormatBitrixDate($element['END_DATE'] ?? '');
    // MONTH_AMOUNT შევსებულია → END_DATE იგნორირდება, გრაფიკი ამდენი შენატანისგან შედგება
    $monthAmount = calcGetMonthAmount($element);

    $instalmentPlanArr[$element['ID']] = $element['NAME'];

    $scheduleTypeArr[$element['ID']] = [
        'name' => $element['NAME'],
        'price' => $price,
        'kvmPrice' => $kvmPrice,
        'discountAmount' => $discountAmount,
        'discountPerSqm' => $discountPerSqm,
        'discountPct' => $discountPct,
        'oldPrice' => $oldPrice,
        'TOTAL_AREA' => $totalKVM,
        'startSqmPrice' => $startSqmPrice,
        'advancePaymentPct' => $advancePct,
        'lastPaymentPct' => $lastPct,
        'months' => $months,
        'endDateFixed' => $endDateFixed,
        'monthAmount' => $monthAmount,
    ];
    if ($planPrice) {
        $scheduleTypeArr[$element['ID']] = calcApplyPlanPrice($scheduleTypeArr[$element['ID']], $planPrice, $oldPrice, $totalKVM, $startSqmPrice);
    }
    // დიღომი 50%-ზე მეტი/ნაკლები: პირველადი და ბოლო % ხელით, პირველადი ზღვარში
    $matchedPlan = $planPriceProject ? calcMatchProductPlan($element['NAME'], $planPriceProject) : null;
    if (!empty($matchedPlan['advanceRange'])) {
        $scheduleTypeArr[$element['ID']]['advanceRange'] = $matchedPlan['advanceRange'];
    }
}
?>
<!DOCTYPE html>
<html lang="ka">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <style>
        :root {
            --primary: #4f46e5;
            --primary-dark: #3730a3;
            --accent: #06b6d4;
            --bg: #f1f5f9;
            --card: #ffffff;
            --border: #e2e8f0;
            --text: #0f172a;
            --muted: #64748b;
        }
        * { box-sizing: border-box; }
        body {
            font-family: 'Inter', 'Noto Sans Georgian', sans-serif;
            background: var(--bg);
            color: var(--text);
            margin: 0;
            padding: 16px;
            font-size: 13px;
        }
        body.in-sidepanel { padding: 12px; }
        body.in-sidepanel .calc-header { padding: 18px 20px; margin-bottom: 16px; }
        body.in-sidepanel .calc-header h1 { font-size: 18px; }
        .calc-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 60%, #1e1b4b 100%);
            color: #fff;
            border-radius: 16px;
            padding: 28px 32px;
            margin-bottom: 24px;
            box-shadow: 0 8px 32px rgba(79, 70, 229, 0.25);
        }
        .calc-header h1 { font-size: 24px; font-weight: 700; margin: 0 0 6px; }
        .calc-header p { margin: 0; opacity: 0.8; font-size: 13px; }
        .card-panel {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 16px;
            box-shadow: 0 1px 4px rgba(15, 23, 42, 0.06);
        }
        .card-panel h3 {
            font-size: 11px; font-weight: 600; text-transform: uppercase;
            letter-spacing: 0.08em; color: var(--muted); margin: 0 0 16px;
        }
        .form-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 14px;
        }
        /* ბოლო ორი (ფასის) სვეტი უფრო განიერია, რომ "... ჯამური ღირებულება ($)" ერთ ხაზზე დაეტიოს */
        .form-grid.grid-5 { grid-template-columns: repeat(3, 1fr) repeat(2, 1.25fr); }
        @media (max-width: 1100px) { .form-grid { grid-template-columns: repeat(4, 1fr); } }
        @media (max-width: 600px)  { .form-grid { grid-template-columns: 1fr; } }
        @media (max-width: 600px)  { .form-grid.grid-5 { grid-template-columns: 1fr; } }
        /* თვეების რაოდენობა - ბოლო სვეტში, განვადების თარიღების ქვეშ */
        .form-grid .field.col-last { grid-column: 4; }
        @media (max-width: 600px)  { .form-grid .field.col-last { grid-column: auto; } }
        /* ორ ხაზზე გადასული დასახელების დროს ველები მაინც ერთ ხაზზე დარჩეს */
        .field { display: flex; flex-direction: column; justify-content: flex-end; }
        /* letter-spacing ქართულ ასოებს არაფერს მატებს და გრძელ დასახელებას მეორე ხაზზე აგდებდა */
        .field label {
            display: block; font-size: 11px; font-weight: 600;
            color: var(--muted); margin-bottom: 5px;
            text-transform: uppercase; letter-spacing: 0;
        }
        .field input, .field select, .field textarea {
            width: 100%; height: 38px; padding: 0 12px;
            border: 1.5px solid var(--border); border-radius: 8px;
            font-size: 13px; background: #fff; transition: border-color 0.15s;
        }
        .field input:focus, .field select:focus {
            outline: none; border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
        }
        .field input:disabled, .field select:disabled {
            background: #f8fafc; color: var(--text); font-weight: 600; cursor: not-allowed;
        }
        .field input.date-field {
            cursor: pointer;
            background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' fill='%2364748b' viewBox='0 0 16 16'%3E%3Cpath d='M3.5 0a.5.5 0 0 1 .5.5V1h8V.5a.5.5 0 0 1 1 0V1h1a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V3a2 2 0 0 1 2-2h1V.5a.5.5 0 0 1 .5-.5zM2 2a1 1 0 0 0-1 1v11a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V3a1 1 0 0 0-1-1H2z'/%3E%3Cpath d='M2.5 4a.5.5 0 0 1 .5-.5h10a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5H3a.5.5 0 0 1-.5-.5V4z'/%3E%3C/svg%3E") no-repeat right 10px center;
            padding-right: 34px;
        }
        .field input.date-field:disabled { cursor: not-allowed; background-color: #f8fafc; }
        .flatpickr-calendar { z-index: 99999 !important; }
        .field textarea { height: auto; padding: 10px 12px; }
        .field.frozen input { background: #f0f4ff; border-color: #c7d2fe; color: var(--primary-dark); }
        .btn-calc {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: #fff; border: none; border-radius: 10px;
            padding: 11px 28px; font-size: 14px; font-weight: 600;
            cursor: pointer; transition: transform 0.15s, box-shadow 0.15s;
        }
        .btn-calc:hover { transform: translateY(-1px); box-shadow: 0 6px 20px rgba(79,70,229,0.35); }
        .btn-save {
            background: linear-gradient(135deg, #059669, #047857);
            color: #fff; border: none; border-radius: 10px;
            padding: 11px 28px; font-size: 14px; font-weight: 600; cursor: pointer;
        }
        .btn-save:hover { box-shadow: 0 6px 20px rgba(5,150,105,0.35); }
        .btn-save:disabled { opacity: 0.6; cursor: not-allowed; box-shadow: none; }

        /* ── ოფერის ღილაკები ── */
        .btn-offer-ka {
            background: linear-gradient(135deg, #0b3860, #1a5a9a);
            color: #fff; border: none; border-radius: 10px;
            padding: 11px 28px; font-size: 14px; font-weight: 600;
            cursor: pointer; transition: box-shadow 0.15s;
            display: flex; align-items: center; gap: 7px;
        }
        .btn-offer-ka:hover { box-shadow: 0 6px 20px rgba(11,56,96,0.4); }
        .btn-offer-en {
            background: linear-gradient(135deg, #6d3a9c, #4a2570);
            color: #fff; border: none; border-radius: 10px;
            padding: 11px 28px; font-size: 14px; font-weight: 600;
            cursor: pointer; transition: box-shadow 0.15s;
            display: flex; align-items: center; gap: 7px;
        }
        .btn-offer-en:hover { box-shadow: 0 6px 20px rgba(109,58,156,0.4); }

        .table-graph {
            width: 100%; border-collapse: separate; border-spacing: 0;
            border-radius: 10px; overflow: hidden; border: 1px solid var(--border); margin-top: 8px;
        }
        .table-graph th {
            background: var(--primary-dark); color: #fff;
            padding: 10px 14px; font-size: 12px; font-weight: 600; text-align: center;
        }
        .table-graph td {
            padding: 8px 12px; text-align: center;
            border-top: 1px solid var(--border); background: #fff;
        }
        .table-graph tbody tr:hover td { background: #f8fafc; }
        .table-graph input { border: none; width: 100%; text-align: center; background: transparent; font-size: 13px; }
        .weekend-red { color: #dc2626 !important; }
        .error-msg { color: #dc2626; font-weight: 600; margin: 8px 0; }
        .confirm-msg { color: #d97706; font-weight: 600; }
        .hidden { display: none !important; }
        .actions { display: flex; gap: 12px; flex-wrap: wrap; margin-top: 8px; }
        .deal-link { color: var(--primary); font-weight: 700; text-decoration: none; }
        .deal-link:hover { text-decoration: underline; }
        .mode-badge {
            display: inline-block; background: rgba(255,255,255,0.15);
            border-radius: 20px; padding: 3px 12px; font-size: 11px; margin-top: 8px;
        }
        /* რესტრუქტურიზაცია: გადახდილი (ჩაკეტილი) სტრიქონები და შენიშვნა */
        .restruct-note { margin: 14px 0 0; font-size: 12px; color: var(--muted); line-height: 1.5; }
        .table-graph tr.paid-row td { background: #f1f5f9; color: var(--muted); }
        .table-graph tr.paid-row input { background: #f1f5f9; color: var(--muted); }
        /* რესტრუქტურიზაცია, ორი ეტაპი: ნაბიჯები, შენახული კალკულაცია, ხელმოწერილი დოკუმენტები */
        .restruct-steps { margin: 0 0 14px; padding-left: 18px; font-size: 12px; color: var(--muted); line-height: 1.6; }
        .restruct-steps b { color: var(--text); }
        .saved-calc { padding: 12px 14px; border-radius: 8px; font-size: 12.5px; line-height: 1.5; margin-bottom: 16px; }
        .saved-calc.ok { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
        .saved-calc.warn { background: #fffbeb; color: #92400e; border: 1px solid #fde68a; }
        .saved-calc a { color: inherit; font-weight: 700; }
        .doc-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; }
        @media (max-width: 1100px) { .doc-grid { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 600px)  { .doc-grid { grid-template-columns: 1fr; } }
        .doc-grid input[type=file] { height: auto; padding: 7px 8px; font-size: 12px; }
        .doc-grid .req { color: #dc2626; }
        .doc-grid .doc-field { grid-column: span 2; }
        @media (max-width: 600px) { .doc-grid .doc-field { grid-column: auto; } }
        .doc-names { margin-top: 6px; font-size: 12px; color: var(--muted); line-height: 1.5; }
        .btn-calc-save {
            background: #fff; color: var(--primary-dark); border: 1.5px solid var(--primary);
            border-radius: 10px; padding: 10px 24px; font-size: 14px; font-weight: 600; cursor: pointer;
        }
        .btn-calc-save:hover { background: #eef2ff; }
        .btn-calc-save:disabled { opacity: 0.6; cursor: not-allowed; }
        .send-hint { align-self: center; font-size: 12px; color: #b45309; }
        /* I ეტაპი გრაფიკის ქვემოთ; II ეტაპი (დოკუმენტი, ატვირთვა, გაგზავნა) - მხოლოდ შენახული კალკულაციისას */
        .restruct-save { margin: 16px 0; align-items: center; }
        .calc-hint { font-size: 12px; color: var(--muted); }
        .saved-badge { font-size: 12.5px; font-weight: 600; color: #047857; }
        .stage2-doc { margin-bottom: 16px; }
        .btn-doc {
            background: #fff; color: #047857; border: 1.5px solid #059669;
            border-radius: 10px; padding: 10px 24px; font-size: 14px; font-weight: 600; cursor: pointer;
        }
        .btn-doc:hover { background: #ecfdf5; }
        #stage2Panel .actions { margin-top: 16px; align-items: center; }

    </style>
</head>
<body>

<div class="calc-header">
    <h1><?= $restruct ? 'რესტრუქტურიზაცია' : 'განვადების კალკულატორი' ?></h1>
    <?php if ($restruct): ?>
        <p>გაყიდული დილი #<?= (int)$dealID ?><?= $restruct['ctx']['asId'] ? ' (After Sales #' . (int)$restruct['ctx']['asId'] . ')' : '' ?></p>
    <?php endif; ?>
    <span class="mode-badge" id="modeBadge">არასტანდარტული</span>
</div>

<div id="errors"></div>
<?php if ($restruct): ?>
<div id="savedCalcInfo" class="saved-calc hidden"></div>
<?php endif; ?>
<p id="confirmTXT" class="confirm-msg hidden">* განვადება საჭიროებს დასტურს</p>

<!-- საინფორმაციო ველები -->
<div class="card-panel">
    <!-- 5 სვეტი, როგორც ფასების ბლოკში: საწყისი ღირებულებები ზუსტად საბოლოოების თავზე დგას -->
    <div class="form-grid grid-5">
        <div class="field frozen">
            <label>დილი</label>
            <div style="height:38px;display:flex;align-items:center;padding:0 12px;background:#f0f4ff;border:1.5px solid #c7d2fe;border-radius:8px;">
                <?php if ($dealID): ?>
                    <a class="deal-link" href="/crm/deal/details/<?= $dealID ?>/" target="_blank">#<?= $dealID ?></a>
                <?php else: ?>
                    <span>-</span>
                <?php endif; ?>
            </div>
        </div>
        <div class="field frozen">
            <label>უძრავი ქონების №</label>
            <input value="<?= htmlspecialchars($binisNomeri) ?>" disabled>
        </div>
        <div class="field frozen">
            <label>სრული ფართი (მ²)</label>
            <input value="<?= $totalKVM ?>" disabled>
        </div>
        <div class="field frozen">
            <label>საწყისი კვ.მ ღირებულება ($)</label>
            <input id="startSqmPrice" value="<?= number_format($startSqmPrice, 2, '.', ',') ?>" disabled>
        </div>
        <div class="field frozen">
            <label><?= $restruct ? ($restruct['state']['hasSchedule'] ? 'მოქმედი გრაფიკის ჯამი ($)' : 'დილის ფასი ($)') : 'საწყისი ჯამური ღირებულება ($)' ?></label>
            <input id="startPrice" value="<?= number_format($oldPrice, 2, '.', ',') ?>" disabled>
        </div>
    </div>
</div>

<?php if ($restruct): $rs = $restruct['state']; ?>
<!-- რესტრუქტურიზაცია: მოქმედი მდგომარეობა -->
<div class="card-panel">
    <div class="form-grid grid-5">
        <div class="field frozen">
            <label>გადახდილი ($)</label>
            <input value="<?= number_format($rs['paid'], 2, '.', ',') ?>" disabled>
        </div>
        <div class="field frozen">
            <label>დარჩენილი ($)</label>
            <input value="<?= number_format($rs['remaining'], 2, '.', ',') ?>" disabled>
        </div>
        <div class="field frozen">
            <label>ვადაგადაცილებული ($)</label>
            <input value="<?= $rs['hasSchedule'] ? number_format($rs['overdue'], 2, '.', ',') : '-' ?>" disabled>
        </div>
        <div class="field frozen">
            <label>ბოლო გადახდა</label>
            <input value="<?= $rs['lastPayment'] ? htmlspecialcharsbx($rs['lastPayment']['date']) : '-' ?>" disabled>
        </div>
        <div class="field frozen">
            <label>დილის ფასი ($)</label>
            <input value="<?= number_format((float)$dealData['OPPORTUNITY'], 2, '.', ',') ?>" disabled>
        </div>
    </div>
    <p class="restruct-note">
        <?php if (!$rs['hasSchedule']): ?>
            დილს განვადების გრაფიკი (სია 22) არ აქვს - საწყისად აღებულია დილის ფასი, გადახდილი ნაწილი გრაფიკში ჩაიწერება გადახდებით (თარიღით).
        <?php else: ?>
            გადახდილი სტრიქონები (<?= count($rs['paidRows']) ?>) გრაფიკში რჩება<?= $rs['paidRows'] && !end($rs['paidRows'])['full'] ? ', ნაწილობრივ გადახდილი - გადახდილ თანხამდე' : '' ?>; გადაუხდელი სტრიქონები შეიცვლება ახალი გრაფიკით.
        <?php endif; ?>
        ფასის შესაცვლელად შეცვალეთ „ახალი ჯამური ღირებულება" (ან ფასდაკლება); დილის ფასიც შეიცვლება იმავე თანხით.
    </p>
</div>
<?php endif; ?>

<!-- გადახდის ტიპი -->
<div class="card-panel">
    <div class="form-grid">
        <div class="field">
            <label>ტიპი</label>
            <select id="paymentMode" class="green-border" onchange="onPaymentModeChange()">
                <option value="customType">არასტანდარტული</option>
                <?php if (!$restruct): ?>
                <option value="allCash">ერთიანი გადახდა</option>
                <option value="internal">შიდა განვადება</option>
                <?php endif; ?>
            </select>
        </div>
        <div class="field hidden" id="scheduleTypeField">
            <label>გრაფიკის ტიპი</label>
            <select id="type_select" onchange="onScheduleTypeChange()">
                <option value="">აირჩიეთ პირობა</option>
            </select>
        </div>
        <div class="field">
            <label>გადახდის პერიოდულობა</label>
            <select id="period" onchange="onPeriodChange()">
                <option value="1" selected>თვეში ერთხელ</option>
                <option value="3">3 თვეში ერთხელ</option>
                <option value="6">6 თვეში ერთხელ</option>
                <option value="12">წელიწადში ერთხელ</option>
            </select>
        </div>
        <div class="field hidden" id="nbgField">
            <label>NBG კურსი</label>
            <input id="nbgKursi" value="<?= $nbgKursi ?>" disabled>
        </div>
    </div>
</div>

<!-- ფასები -->
<div class="card-panel">
    <div class="form-grid grid-5">
        <div class="field frozen" style="display:none;">
            <label>სულ ($)</label>
            <input id="totalPrice" value="<?= number_format($oldPrice, 2, '.', ',') ?>" disabled>
        </div>
        <div class="field">
            <label>ფასდაკლება კვ.მ ($)</label>
            <input id="discountPerSqm" value="0" oninput="calculateDiscountPerSqm()" onblur="formatDiscountField('discountPerSqm')">
        </div>
        <div class="field">
            <label>ფასდაკლება კვ.მ (%)</label>
            <input id="discountPercent" value="0" oninput="calculateDiscountPercent()" onblur="formatDiscountField('discountPercent')">
        </div>
        <div class="field">
            <label>ფასდაკლება სრული ($)</label>
            <input id="discountNum" value="0" oninput="calculateDiscount()" onblur="formatDiscountField('discountNum')">
        </div>
        <div class="field">
            <label>საბოლოო კვ.მ ღირებულება ($)</label>
            <input id="kvmPrice" disabled>
        </div>
        <div class="field">
            <label><?= $restruct ? 'ახალი ჯამური ღირებულება ($)' : 'საბოლოო ჯამური ღირებულება ($)' ?></label>
            <?php if ($restruct): ?>
            <input id="price" class="green-border" inputmode="decimal" oninput="onRestructPriceInput()" onblur="formatDiscountField('price')">
            <?php else: ?>
            <input id="price" disabled>
            <?php endif; ?>
        </div>
        <div class="field" style="display:none;">
            <label>საბოლოო ჯამური ღირებულება (₾)</label>
            <input id="priceGel" disabled>
        </div>
    </div>
</div>

<!-- გადახდები: 1-ლი ხაზი - პირველი გადახდა და განვადების დაწყება, მის ქვეშ - ბოლო გადახდა და განვადების დასრულება -->
<div class="card-panel">
    <div class="form-grid">
        <div class="field">
            <label><?= $restruct ? 'პირველი გადახდის თარიღი' : 'პირველადი გადახდის თარიღი' ?></label>
            <input id="advancePayDate" type="text" class="date-field" placeholder="dd/mm/YYYY" autocomplete="off" readonly>
        </div>
        <div class="field">
            <label><?= $restruct ? 'პირველი გადახდა ($)' : 'პირველადი გადახდა ($)' ?></label>
            <input id="advancePayment" inputmode="decimal" oninput="onAdvanceChange('amount')" onkeypress="return isNumericKey(event)">
        </div>
        <div class="field">
            <label><?= $restruct ? 'პირველი გადახდა (% დარჩენილიდან)' : 'პირველადი გადახდა (%)' ?></label>
            <input id="advancePaymentPercent" inputmode="decimal" oninput="onAdvanceChange('percent')" onkeypress="return isNumericKey(event)">
        </div>
        <div class="field" id="fieldStartDate">
            <label>განვადების დაწყების თარიღი</label>
            <input id="startDate" type="text" class="date-field" placeholder="dd/mm/YYYY" autocomplete="off" readonly>
        </div>
        <div class="field" id="fieldLastPayDate">
            <label>ბოლო გადახდის თარიღი</label>
            <input id="lastPayDate" type="text" class="date-field" placeholder="dd/mm/YYYY" autocomplete="off" readonly>
        </div>
        <div class="field" id="fieldLastPayment">
            <label>ბოლო გადახდა ($)</label>
            <input id="lastPayment" inputmode="decimal" oninput="onLastChange('amount')" onkeypress="return isNumericKey(event)">
        </div>
        <div class="field" id="fieldLastPaymentPercent">
            <label><?= $restruct ? 'ბოლო გადახდა (% დარჩენილიდან)' : 'ბოლო გადახდა (%)' ?></label>
            <input id="lastPaymentPercent" inputmode="decimal" oninput="onLastChange('percent')" onkeypress="return isNumericKey(event)">
        </div>
        <div class="field" id="fieldEndDate">
            <label>განვადების დასრულების თარიღი</label>
            <input id="endDate" type="text" class="date-field" placeholder="dd/mm/YYYY" autocomplete="off" readonly>
        </div>
        <div class="field col-last" id="fieldMonthAmount">
            <label>გადასანაწილებელი თვეების რაოდენობა</label>
            <input id="monthAmount" inputmode="numeric" placeholder="მაგ. 60" oninput="onMonthAmountChange()" onkeypress="return isNumericKey(event)">
        </div>
    </div>
    <div class="form-grid" style="margin-top:14px;<?= $restruct ? '' : ' display:none;' ?>">
        <div class="field" style="grid-column: span 4;<?= $restruct ? '' : ' display:none;' ?>">
            <label><?= $restruct ? 'კომენტარი დამდასტურებლისთვის (არასავალდებულო)' : 'კომენტარი' ?></label>
            <textarea id="commentInput" rows="2"></textarea>
        </div>
    </div>
</div>

<?php if (!$restruct): ?>
<div style="position:fixed; top:16px; right:16px; z-index:9999; display:flex; gap:8px;">
    <button class="btn-offer-ka" onclick="openOffer('ka')">🇬🇪 ქართული ოფერი</button>
    <button class="btn-offer-en" onclick="openOffer('en')">🇬🇧 English Offer</button>
</div>
<?php endif; ?>

<div class="actions">
    <button class="btn-calc" onclick="calcAndScroll()">გამოთვლა</button>
    <?php if (!$restruct): ?>
    <button class="btn-save hidden" id="saveBTN" onclick="saveGraph()">შენახვა</button>
    <?php endif; ?>
</div>

<table id="graphData" class="table-graph"></table>

<?php if ($restruct): ?>
<!-- რესტრუქტურიზაცია, ორი ეტაპი. I - კალკულაციის შენახვა (გრაფიკის ქვემოთ, დასტურის გარეშე) -->
<div class="actions restruct-save">
    <button class="btn-calc-save hidden" id="saveCalcBTN" onclick="saveRestructCalc()">კალკულაციის შენახვა</button>
    <span class="saved-badge hidden" id="savedBadge"></span>
    <span class="calc-hint hidden" id="calcHint">დასტური არ სჭირდება. შენახვის შემდეგ გამოჩნდება დოკუმენტი, ატვირთვა და გაგზავნა.</span>
</div>

<!-- II - ჩანს მხოლოდ მაშინ, როცა ეკრანზე შენახული კალკულაციაა (შეცვლისას ქრება, სანამ თავიდან არ შეინახება) -->
<div class="card-panel hidden" id="stage2Panel">
    <h3>ხელმოწერილი დოკუმენტები და დასადასტურებლად გაგზავნა</h3>
    <ol class="restruct-steps">
        <li>ჩამოტვირთეთ <b>ხელშეკრულების ცვლილების დოკუმენტი</b> (შენახული კალკულაციით) და მოაწერინეთ ხელი.</li>
        <li>ატვირთეთ ხელმოწერილი <b>დოკუმენტები</b> - შეიძლება რამდენიმე ფაილი ერთად.</li>
        <li><b>გააგზავნეთ დასადასტურებლად</b> - დაადასტურებს ნუკი ან ადმინი, მერე შეიცვლება გრაფიკი.</li>
    </ol>
    <div class="stage2-doc">
        <button type="button" class="btn-doc" onclick="openRestructDoc()">დოკუმენტის ჩამოტვირთვა</button>
    </div>
    <div class="doc-grid">
        <div class="field doc-field">
            <label><?= htmlspecialcharsbx(Restructuring::DOC_FIELD_NAME) ?> <span class="req">*</span></label>
            <input type="file" id="docInput" multiple accept=".<?= implode(',.', Restructuring::DOC_EXT) ?>" onchange="updateSendState()">
            <div class="doc-names" id="docNames"></div>
        </div>
    </div>
    <div class="actions">
        <button class="btn-save hidden" id="saveBTN" onclick="saveGraph()">დასადასტურებლად გაგზავნა</button>
        <span class="send-hint hidden" id="sendHint"></span>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
const DATE_FIELD_IDS = ['advancePayDate', 'startDate', 'endDate', 'lastPayDate'];
const ALL_CASH_HIDDEN_FIELDS = ['fieldStartDate', 'fieldEndDate', 'fieldLastPayDate', 'fieldLastPayment', 'fieldLastPaymentPercent', 'fieldMonthAmount'];
const DATE_PICKER_OPTS = {
    dateFormat: 'd/m/Y',
    allowInput: false,
    disableMobile: true,
    locale: { firstDayOfWeek: 1 },
};
const CONFIG = {
    nbgKursi: <?= json_encode($nbgKursi) ?>,
    instalmentPlanArr: <?= json_encode($instalmentPlanArr, JSON_UNESCAPED_UNICODE) ?>,
    scheduleTypeArr: <?= json_encode($scheduleTypeArr, JSON_UNESCAPED_UNICODE) ?>,
    dealID: <?= json_encode($dealID) ?>,
    prodID: <?= json_encode($prod_ID) ?>,
    oldPrice: <?= json_encode($oldPrice) ?>,
    startSqmPrice: <?= json_encode($startSqmPrice) ?>,
    totalKVM: <?= json_encode($totalKVM) ?>,
    userID: <?= json_encode($USER->GetID()) ?>,
    projectName: <?= json_encode($projectName, JSON_UNESCAPED_UNICODE) ?>,
    productType: <?= json_encode($productType, JSON_UNESCAPED_UNICODE) ?>,
    // რესტრუქტურიზაცია (null - ჩვეულებრივი კალკულატორი)
    restruct: <?= $restruct ? json_encode([
        'openedFrom' => $restructOpenedFrom,
        'sessid' => bitrix_sessid(),
        'hash' => $restruct['state']['hash'],
        'paid' => $restruct['state']['paid'],
        'paidRows' => $restructPaidRows,
        'typed' => $restruct['typed'],
        'nextNo' => $restruct['nextNo'],
        // I ეტაპის შენახული კალკულაცია (ჩასატვირთად), null თუ არ არის
        'saved' => $restruct['saved'],
        // II ეტაპის დოკუმენტების ველი (მრავლობითი)
        'docField' => Restructuring::DOC_FIELD,
    ], JSON_UNESCAPED_UNICODE) : 'null' ?>,
};

// სია 22-ის PLAN_TYPE რეპორტებისთვის უცვლელია („შენატანი"), ეკრანზე ეწერება „გადახდა"
const PLAN_TEXT = { 'პირველადი შენატანი': 'პირველადი გადახდა', 'ბოლო შენატანი': 'ბოლო გადახდა' };
function planText(label) { return PLAN_TEXT[label] || label; }
// რესტრუქტურიზაციის კალკულაციაში შესანახი ველები (ხელახლა ჩასატვირთად)
const RESTRUCT_FORM_FIELDS = ['price', 'discountNum', 'discountPerSqm', 'discountPercent', 'period', 'advancePayDate', 'advancePayment',
    'advancePaymentPercent', 'startDate', 'endDate', 'lastPayment', 'lastPaymentPercent', 'monthAmount', 'lastPayDate'];

// Stores the saved dataID returned from saveGraphEndRunWorkflow.php
let savedDataID = null;
// შენახვა რამდენიმე წამი გრძელდება; მეორე დაჭერა ამ დროს მეორე გრაფიკს ქმნიდა
let isSaving = false;

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('header.app__header, header.page__header').forEach(h => h.style.display = 'none');
    if (window !== window.top || (typeof BX !== 'undefined' && BX.SidePanel && BX.SidePanel.Instance.getTopSlider())) {
        document.body.classList.add('in-sidepanel');
    }
    initDatePickers();
    // endDate ხელით შეიცვალა → თვეების რაოდენობა აღარ არის ძალაში
    const endDateEl = document.getElementById('endDate');
    if (endDateEl && endDateEl._flatpickr) {
        endDateEl._flatpickr.set('onChange', () => setValue('monthAmount', ''));
    }
    // startDate ხელით შეიცვალა → იმავე რაოდენობით გადაიწევს
    const startDateEl = document.getElementById('startDate');
    if (startDateEl && startDateEl._flatpickr) {
        startDateEl._flatpickr.set('onChange', () => reapplyMonthAmount());
    }
    onPaymentModeChange();
    setDateValue('startDate', dateAddMonth(today(), 1));
    setDateValue('advancePayDate', today());
    if (CONFIG.restruct && CONFIG.restruct.saved) loadSavedCalc(CONFIG.restruct.saved);
});

function openOffer(lang) {
    const base = lang === 'en'
        ? '/crm/deal/offer-calc-eng.php'
        : '/crm/deal/offer-calc.php';
    const params = new URLSearchParams();
    if (CONFIG.prodID) params.set('prod_ID', CONFIG.prodID);
    if (CONFIG.dealID) params.set('dealId', CONFIG.dealID);
    if (savedDataID)   params.set('dataID', savedDataID);

    // Collect current graph rows from the table
    const tbody = document.querySelector('#graphData tbody');
    if (tbody && tbody.rows.length > 0) {
        const rows = Array.from(tbody.rows).map(row => ({
            payment: row.dataset.payment || row.cells[0].textContent.trim(),
            date:    row.cells[1].querySelector('input').value,
            amount:  parseFormattedNumber(row.cells[2].querySelector('input').value),
        }));
        const graphMeta = {
            data:     rows,
            PRICE:    parseFormattedNumber(getValue('price')),
            kvmPrice: parseFormattedNumber(getValue('kvmPrice')),
            planType: (function() {
                const mode = getValue('paymentMode');
                if (mode === 'allCash') return 'ერთიანი გადახდა';
                if (mode === 'internal') {
                    const sel = document.getElementById('type_select');
                    return sel ? sel.options[sel.selectedIndex].text : 'შიდა განვადება';
                }
                return 'არასტანდარტული';
            })(),
        };
        params.set('graphJSON', JSON.stringify(graphMeta));
    }

    window.open(`${base}?${params.toString()}`, '_blank');
}

function onPaymentModeChange() {
    const mode = getValue('paymentMode');
    const badge = document.getElementById('modeBadge');
    const scheduleField = document.getElementById('scheduleTypeField');
    const confirmTxt = document.getElementById('confirmTXT');

    const labels = { customType: 'არასტანდარტული', allCash: 'ერთიანი', internal: 'შიდა განვადება' };
    badge.textContent = labels[mode] || mode;

    if (mode === 'internal') {
        scheduleField.classList.remove('hidden');
        ALL_CASH_HIDDEN_FIELDS.forEach(show);
        fillScheduleOptions();
        disableFields(['lastPayDate']);
        confirmTxt.classList.add('hidden');
    } else if (mode === 'allCash') {
        scheduleField.classList.add('hidden');
        ALL_CASH_HIDDEN_FIELDS.forEach(hide);
        fillAllCashData();
        confirmTxt.classList.add('hidden');
    } else {
        scheduleField.classList.add('hidden');
        ALL_CASH_HIDDEN_FIELDS.forEach(show);
        fillCustomTypeData();
        // confirmTxt.classList.remove('hidden');
    }
    updateSaveButtonText();
    clearGraph();
}

function fillScheduleOptions() {
    const sel = document.getElementById('type_select');
    sel.innerHTML = '<option value="">აირჩიეთ პირობა</option>';
    let count = 0;
    for (const [id, name] of Object.entries(CONFIG.instalmentPlanArr)) {
        if (id === 'allCash') continue;
        sel.innerHTML += `<option value="${id}">${name}</option>`;
        count++;
    }
    if (count === 0) {
        showError('ლისტ 20-ში პირობა ვერ მოიძებნა — პროექტი: ' + (CONFIG.projectName || '—')
            + ', ფართის ტიპი: ' + (CONFIG.productType || '—'));
    } else {
        showError('');
    }
}

function onScheduleTypeChange() {
    const id = getValue('type_select');
    if (!id || !CONFIG.scheduleTypeArr[id]) return;
    fillScheduleData(id);
    getAndFillGraph();
}

function fillAllCashData() {
    const d = CONFIG.scheduleTypeArr.allCash;
    setValue('discountPerSqm', formatNumber(d.discountPerSqm));
    setValue('discountPercent', formatNumber(d.discountPct || 0));
    setValue('discountNum', formatNumber(d.discountAmount));
    setValue('price', formatNumber(d.price));
    setValue('kvmPrice', formatNumber(d.kvmPrice));
    setValue('priceGel', formatNumber(d.price * CONFIG.nbgKursi));
    setValue('advancePayment', formatNumber(d.price));
    setValue('advancePaymentPercent', '100');
    setValue('advancePayDate', today());
    setValue('lastPayment', '0');
    setValue('lastPaymentPercent', '0');
    setValue('endDate', today());
    setValue('lastPayDate', today());
    setValue('monthAmount', '');
    disableFields(['discountPerSqm','discountPercent','discountNum','advancePayment','advancePaymentPercent','endDate','lastPayment','lastPaymentPercent','monthAmount']);
}

function fillCustomTypeData() {
    const d = CONFIG.scheduleTypeArr.customType;
    setValue('discountPerSqm', '0');
    setValue('discountPercent', '0');
    setValue('discountNum', '0');
    setValue('price', formatNumber(d.price));
    setValue('kvmPrice', formatNumber(d.kvmPrice));
    setValue('priceGel', formatNumber(d.price * CONFIG.nbgKursi));
    setValue('monthAmount', '');
    enableFields(['discountPerSqm','discountPercent','discountNum','advancePayment','advancePaymentPercent','endDate','lastPayment','lastPaymentPercent','startDate','advancePayDate','lastPayDate','monthAmount']);
}

function fillScheduleData(id) {
    const d = CONFIG.scheduleTypeArr[id];
    setValue('discountPerSqm', formatNumber(d.discountPerSqm || 0));
    setValue('discountPercent', formatNumber(d.discountPct || 0));
    setValue('discountNum', formatNumber(d.discountAmount));
    setValue('price', formatNumber(d.price));
    setValue('kvmPrice', formatNumber(d.kvmPrice));
    setValue('priceGel', formatNumber(d.price * CONFIG.nbgKursi));

    const calcDate = today();
    const startDate = dateAddMonth(calcDate, 1);
    const monthAmount = parseInt(d.monthAmount) || 0;
    setValue('monthAmount', monthAmount > 0 ? monthAmount : '');
    setValue('startDate', startDate);
    setValue('advancePayDate', calcDate);

    // პირველადი/ბოლო ჯერ უნდა შეივსოს — monthAmount-ის დაშლა მათზეა დამოკიდებული
    const price = d.price;
    const advancePct = parseFloat(d.advancePaymentPct) || 0;
    if (advancePct > 0) {
        const adv = (price / 100 * advancePct).toFixed(2);
        setValue('advancePayment', formatNumber(adv));
        setValue('advancePaymentPercent', formatNumber(advancePct));
    } else {
        setValue('advancePayment', '0');
        setValue('advancePaymentPercent', '0');
    }

    const lastPct = parseFloat(d.lastPaymentPct) || 0;
    if (lastPct > 0) {
        const last = (price / 100 * lastPct).toFixed(2);
        setValue('lastPayment', formatNumber(last));
        setValue('lastPaymentPercent', formatNumber(lastPct));
    } else {
        setValue('lastPayment', '0');
        setValue('lastPaymentPercent', '0');
    }

    // MONTH_AMOUNT (ლისტი 20) უპირატესია END_DATE-ზე
    if (!applyMonthAmountDates(monthAmount, startDate)) {
        applyPlanEndDates(d);
    }

    disableFields(['discountPerSqm','discountPercent','discountNum','advancePayment','advancePaymentPercent','endDate','lastPayment','lastPaymentPercent','lastPayDate','monthAmount']);
    // დიღომი 50%-ზე მეტი/ნაკლები: ფასი პროდუქტიდანაა, პირველადი და ბოლო % ხელით შეჰყავთ
    if (d.advanceRange) {
        enableFields(['advancePayment','advancePaymentPercent','lastPayment','lastPaymentPercent']);
    }
}

// დასახელებიდან ამოკითხული თვეები, შემდეგ END_DATE; ბოლო შენატანი ბოლო თარიღზე დგება, განვადება თვით ადრე მთავრდება
function applyPlanEndDates(d) {
    const endDate = d.months ? dateAddMonth(today(), d.months) : d.endDateFixed;
    const hasLast = parseFormattedNumber(getValue('lastPayment')) > 0;
    if (hasLast && endDate) {
        setValue('lastPayDate', endDate);
        setValue('endDate', dateAddMonth(endDate, -1));
    } else {
        setValue('lastPayDate', '');
        setValue('endDate', endDate);
    }
}

// შიდა განვადების არჩეული პირობა, თუ მასზე % ხელით შეჰყავთ (advanceRange); სხვა შემთხვევაში null
function getRangePlan() {
    if (getValue('paymentMode') !== 'internal') return null;
    const d = CONFIG.scheduleTypeArr[getValue('type_select')];
    return d && d.advanceRange ? d : null;
}

// აბრუნებს შეცდომის ტექსტს ან ''-ს
function validateAdvanceRange() {
    const d = getRangePlan();
    if (!d) return '';
    const r = d.advanceRange;
    const adv = parseFormattedNumber(getValue('advancePaymentPercent'));
    const last = parseFormattedNumber(getValue('lastPaymentPercent'));
    if (adv < r.min) return `"${d.name}" პირობაზე პირველადი გადახდა უნდა იყოს მინიმუმ ${r.min}%`;
    if (r.maxExclusive ? adv >= r.max : adv > r.max) {
        return `"${d.name}" პირობაზე პირველადი გადახდა უნდა იყოს `
            + (r.maxExclusive ? `${r.max}%-ზე ნაკლები` : `მაქსიმუმ ${r.max}%`);
    }
    if (adv + last > 100) return 'პირველადი და ბოლო გადახდა ერთად 100%-ს აღემატება';
    return '';
}

// ხელით შეცვლილი % → ძველი გრაფიკი აღარ ვარგა, თავიდან უნდა გამოითვალოს
function onRangePlanPctChange() {
    const d = getRangePlan();
    if (!d) return;
    if (!parseInt(d.monthAmount)) applyPlanEndDates(d);
    clearGraph();
    showError(validateAdvanceRange());
}

function applyPriceFromDiscount(discount, skipField) {
    const startPrice = CONFIG.oldPrice;
    const price = Math.max(0, startPrice - discount);
    const kvm = CONFIG.totalKVM > 0 ? price / CONFIG.totalKVM : 0;
    const perSqm = CONFIG.totalKVM > 0 ? discount / CONFIG.totalKVM : 0;
    setValue('price', formatNumber(price));
    setValue('kvmPrice', formatNumber(kvm));
    setValue('priceGel', formatNumber(price * CONFIG.nbgKursi));
    const pct = CONFIG.startSqmPrice > 0 ? (perSqm / CONFIG.startSqmPrice) * 100 : 0;
    if (skipField !== 'discountPerSqm') setValue('discountPerSqm', formatNumber(perSqm));
    if (skipField !== 'discountPercent') setValue('discountPercent', formatNumber(pct));
    if (skipField !== 'discountNum') setValue('discountNum', formatNumber(discount));
}

function calculateDiscount() {
    const mode = getValue('paymentMode');
    if (mode !== 'customType') return;
    applyPriceFromDiscount(parseFormattedNumber(getValue('discountNum')), 'discountNum');
}

function calculateDiscountPerSqm() {
    const mode = getValue('paymentMode');
    if (mode !== 'customType') return;
    const perSqm = parseFormattedNumber(getValue('discountPerSqm'));
    applyPriceFromDiscount(perSqm * CONFIG.totalKVM, 'discountPerSqm');
}

function calculateDiscountPercent() {
    const mode = getValue('paymentMode');
    if (mode !== 'customType') return;
    const pct = parseFormattedNumber(getValue('discountPercent'));
    const perSqm = CONFIG.startSqmPrice * pct / 100;
    applyPriceFromDiscount(perSqm * CONFIG.totalKVM, 'discountPercent');
}

function formatDiscountField(id) {
    setValue(id, formatNumber(parseFormattedNumber(getValue(id))));
}

function isNumericKey(e) {
    const key = e.key;
    if (e.ctrlKey || e.metaKey || e.altKey) return true;
    if (key.length !== 1) return true;
    return /[0-9.,]/.test(key);
}

function sanitizeNumericField(id) {
    const el = document.getElementById(id);
    if (!el) return;
    const cleaned = el.value.replace(/[^0-9.,]/g, '');
    if (el.value !== cleaned) el.value = cleaned;
}

// monthAmount = გრაფიკის სულ რიგების რაოდენობა — პირველადი და ბოლო შენატანიც ამაში შედის.
// გადანაწილებული = monthAmount - (პირველადი?1:0) - (ბოლო?1:0), დანარჩენი თარიღები აქედან დგება.
// ცარიელია → false და თარიღები ძველი ლოგიკით რჩება.
function applyMonthAmountDates(monthAmount, startDate) {
    const total = parseInt(monthAmount) || 0;
    if (total <= 0) return false;
    const start = startDate || getValue('startDate') || dateAddMonth(today(), 1);
    const period = parseInt(getValue('period')) || 1;
    const hasAdvance = parseFormattedNumber(getValue('advancePayment')) > 0;
    const hasLast = parseFormattedNumber(getValue('lastPayment')) > 0;
    const distributed = Math.max(1, total - (hasAdvance ? 1 : 0) - (hasLast ? 1 : 0));
    setValue('startDate', start);
    setValue('endDate', dateAddMonth(start, (distributed - 1) * period));
    setValue('lastPayDate', hasLast ? dateAddMonth(start, distributed * period) : '');
    return true;
}

function reapplyMonthAmount() {
    const ma = getValue('monthAmount');
    if (ma) applyMonthAmountDates(ma, getValue('startDate'));
}

function onMonthAmountChange() {
    const el = document.getElementById('monthAmount');
    if (!el) return;
    const cleaned = el.value.replace(/[^0-9]/g, '');
    if (el.value !== cleaned) el.value = cleaned;
    applyMonthAmountDates(cleaned, getValue('startDate'));
}

function onPeriodChange() {
    reapplyMonthAmount();
}

// გადასანაწილებელი თანხა: ჩვეულებრივ - ფასი, რესტრუქტურიზაციაში - ახალი ფასი გადახდილის გარეშე
function distBase() {
    const price = parseFormattedNumber(getValue('price'));
    if (!CONFIG.restruct) return price;
    return Math.round((price - CONFIG.restruct.paid) * 100) / 100;
}

// რესტრუქტურიზაცია: ახალი ჯამური ღირებულება ხელით (გაზრდაც და შემცირებაც); ფასდაკლების ველები მისდევს
function onRestructPriceInput() {
    sanitizeNumericField('price');
    const price = parseFormattedNumber(getValue('price'));
    const discount = CONFIG.oldPrice - price;
    const perSqm = CONFIG.totalKVM > 0 ? discount / CONFIG.totalKVM : 0;
    const pct = CONFIG.startSqmPrice > 0 ? (perSqm / CONFIG.startSqmPrice) * 100 : 0;
    setValue('discountNum', formatNumber(discount));
    setValue('discountPerSqm', formatNumber(perSqm));
    setValue('discountPercent', formatNumber(pct));
    setValue('kvmPrice', formatNumber(CONFIG.totalKVM > 0 ? price / CONFIG.totalKVM : 0));
    setValue('priceGel', formatNumber(price * CONFIG.nbgKursi));
    clearGraph();
}

function onAdvanceChange(type) {
    if (type === 'amount') sanitizeNumericField('advancePayment');
    else sanitizeNumericField('advancePaymentPercent');
    const price = distBase();
    if (!price) return;
    if (type === 'amount') {
        const amt = parseFormattedNumber(getValue('advancePayment'));
        setValue('advancePaymentPercent', ((amt / price) * 100).toFixed(2));
    } else {
        const pct = parseFormattedNumber(getValue('advancePaymentPercent'));
        setValue('advancePayment', formatNumber(price / 100 * pct));
    }
    reapplyMonthAmount();
    onRangePlanPctChange();
}

function onLastChange(type) {
    if (type === 'amount') sanitizeNumericField('lastPayment');
    else sanitizeNumericField('lastPaymentPercent');
    const price = distBase();
    if (!price) return;
    if (type === 'amount') {
        const amt = parseFormattedNumber(getValue('lastPayment'));
        setValue('lastPaymentPercent', ((amt / price) * 100).toFixed(2));
    } else {
        const pct = parseFormattedNumber(getValue('lastPaymentPercent'));
        setValue('lastPayment', formatNumber(price / 100 * pct));
    }
    reapplyMonthAmount();
    onRangePlanPctChange();
}

// ღილაკი „გამოთვლა": გამოთვლის შემდეგ გვერდი ჩადის გრაფიკზე; შეცდომისას - შეცდომაზე (ის გვერდის თავშია)
async function calcAndScroll() {
    await getAndFillGraph();
    const err = document.getElementById('errors');
    const target = err.textContent.trim() ? err : document.getElementById('graphData');
    if (target.innerHTML.trim()) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

async function getAndFillGraph() {
    const mode = getValue('paymentMode');
    const typeSelected = mode === 'internal' ? getValue('type_select') : mode;

    if (mode === 'internal' && !typeSelected) {
        showError('გთხოვთ აირჩიოთ გრაფიკის ტიპი');
        return;
    }

    const price = distBase();
    if (CONFIG.restruct && price <= 0) {
        showError('ახალი ჯამური ღირებულება გადახდილ თანხაზე (' + formatNumber(CONFIG.restruct.paid) + ') მეტი უნდა იყოს');
        clearGraph();
        return;
    }
    if (!price) { showError('ფასი არ არის შევსებული'); return; }

    const rangeError = validateAdvanceRange();
    if (rangeError) { showError(rangeError); clearGraph(); return; }

    const requestData = {
        dealId: CONFIG.dealID,
        type_selected: typeSelected,
        payment_mode: mode,
        price: price,
        startDate: getValue('startDate') || today(),
        endDate: getValue('endDate') || today(),
        advancePayment: parseFormattedNumber(getValue('advancePayment')),
        advancePayDate: getValue('advancePayDate'),
        lastPayment: parseFormattedNumber(getValue('lastPayment')),
        lastPayDate: getValue('lastPayDate'),
        period: getValue('period'),
        bookPayment: 0,
        bookPayDate: '',
    };

    if (mode !== 'allCash' && (!requestData.startDate || !requestData.endDate)) {
        showError('გთხოვთ შეავსოთ დაწყება/დასრულების თარიღი');
        return;
    }

    try {
        const res = await fetch('/rest/local/api/calculator/stageCalculateGraph.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(requestData),
        });
        const data = await res.json();
        if (data.status === 200) {
            showError('');
            fillGraph(data, mode === 'customType');
            updateSaveButtonText();
            toggleSave(!!CONFIG.dealID);
        } else {
            showError(data.errorTXT || 'გამოთვლა ვერ მოხერხდა');
            toggleSave(false);
            clearGraph();
        }
    } catch (e) {
        showError('გრაფიკის გამოთვლა ვერ მოხერხდა');
    }
}

function isAdvanceRow(row) {
    const advance = parseFormattedNumber(getValue('advancePayment'));
    const advanceDate = getValue('advancePayDate');
    return advance > 0 && row.date === advanceDate && Math.abs(row.amount - advance) < 0.05;
}

function isLastRow(row) {
    const last = parseFormattedNumber(getValue('lastPayment'));
    const lastDate = getValue('lastPayDate');
    return last > 0 && lastDate && row.date === lastDate && Math.abs(row.amount - last) < 0.05;
}

function paymentLabel(row, installmentNum) {
    if (isAdvanceRow(row)) return 'პირველადი შენატანი';
    if (isLastRow(row)) return 'ბოლო შენატანი';
    return installmentNum;
}

function fillGraph(data, editable) {
    if (CONFIG.restruct) { fillRestructGraph(data); return; }
    const rows = data.result.filter(row => row.amount > 0);
    let installmentNum = 0;
    let html = `<thead><tr><th>#</th><th>გადახდის თარიღი</th><th>თანხა ($)</th><th>დარჩენილი თანხა ($)</th></tr></thead><tbody>`;
    rows.forEach(row => {
        if (!isAdvanceRow(row) && !isLastRow(row)) installmentNum++;
        const label = paymentLabel(row, installmentNum);
        html += `<tr data-payment="${label}"><td>${planText(label)}</td>`;
        html += `<td><input type="text" class="date-field" value="${row.date}" ${editable ? '' : 'disabled'} readonly></td>`;
        html += `<td><input value="${formatNumber(row.amount)}" ${editable ? '' : 'disabled'} oninput="recalculateDebt()"></td>`;
        html += `<td>${formatNumber(row.leftToPay)}</td></tr>`;
    });
    html += '</tbody>';
    document.getElementById('graphData').innerHTML = html;
    if (editable) {
        document.querySelectorAll('#graphData .date-field').forEach(el => initDatePickerOnElement(el));
    }
}

// რესტრუქტურიზაცია: ჯერ გადახდილი (ჩაკეტილი) სტრიქონები, მერე ახალი გადახდები (რედაქტირებადი).
// წარწერა ისეთივეა, როგორც სია 22-ში ჩაიწერება: ნომერი გრძელდება გადახდილი სტრიქონების ნომრიდან.
// row.type (first|inst|last) შენახული კალკულაციიდან მოდის; სხვა შემთხვევაში ველებიდან განისაზღვრება.
function fillRestructGraph(data) {
    const R = CONFIG.restruct;
    const total = parseFormattedNumber(getValue('price'));
    const rows = data.result.filter(row => row.amount > 0);
    let left = total;
    let no = R.nextNo;
    let html = `<thead><tr><th>#</th><th>გადახდის თარიღი</th><th>თანხა ($)</th><th>დარჩენილი თანხა ($)</th></tr></thead><tbody>`;
    R.paidRows.forEach(p => {
        left -= p.a;
        const label = escHtml(p.label || 'გადახდილი');
        html += `<tr class="paid-row" data-paid="1" data-payment="${label}"><td>${planText(label)} ✓</td>`;
        html += `<td><input type="text" value="${escHtml(p.d)}" disabled></td>`;
        html += `<td><input value="${formatNumber(p.a)}" disabled></td>`;
        html += `<td>${formatNumber(left)}</td></tr>`;
    });
    rows.forEach(row => {
        const type = ['first', 'inst', 'last'].includes(row.type) ? row.type
            : (isLastRow(row) ? 'last' : (isAdvanceRow(row) ? 'first' : 'inst'));
        const label = !R.typed ? '' : (type === 'last' ? 'ბოლო შენატანი' : String(no++));
        left -= row.amount;
        html += `<tr data-type="${type}" data-payment="${label}"><td>${planText(label)}</td>`;
        html += `<td><input type="text" class="date-field" value="${row.date}" readonly></td>`;
        html += `<td><input value="${formatNumber(row.amount)}" oninput="recalculateDebt()"></td>`;
        html += `<td>${formatNumber(left)}</td></tr>`;
    });
    html += '</tbody>';
    document.getElementById('graphData').innerHTML = html;
    document.querySelectorAll('#graphData tr:not(.paid-row) .date-field').forEach(el => initDatePickerOnElement(el));
}

function updateSaveButtonText() {
    const btn = document.getElementById('saveBTN');
    if (!btn) return;
    if (!CONFIG.dealID) { hide('saveBTN'); return; }
    if (CONFIG.restruct) { btn.textContent = 'დასადასტურებლად გაგზავნა'; return; }
    btn.textContent = getValue('paymentMode') === 'customType' ? 'გაგზავნა' : 'შენახვა';
}

// შენახვის ღილაკ(ებ)ი: რესტრუქტურიზაციაში ორი - „კალკულაციის შენახვა" (I) და „დასადასტურებლად გაგზავნა" (II)
function toggleSave(on) {
    (on ? show : hide)('saveBTN');
    if (CONFIG.restruct) {
        (on ? show : hide)('saveCalcBTN');
        updateStage2();
    }
}

// I ეტაპის შენახული კალკულაცია, რომლითაც დოკუმენტი გენერირდება: {id, sig}. II ეტაპი (დოკუმენტი, ატვირთვა, გაგზავნა)
// ჩანს მხოლოდ მაშინ, როცა ეკრანზე ზუსტად ის გრაფიკია; რამე შეიცვალა - ქრება, სანამ თავიდან არ შეინახება
let savedCalc = null;

// ეკრანის გრაფიკის ანაბეჭდი (ფასი + ახალი გადახდები), იგივე, რასაც სერვერი შენახულს ადარებს; '' - გრაფიკი არ არის
function restructSig() {
    const tbody = document.querySelector('#graphData tbody');
    if (!tbody || !tbody.rows.length) return '';
    const rows = Array.from(tbody.rows).filter(row => !row.dataset.paid).map(row => [
        row.cells[1].querySelector('input').value,
        parseFormattedNumber(row.cells[2].querySelector('input').value),
        row.dataset.type || 'inst',
    ]);
    return JSON.stringify([parseFormattedNumber(getValue('price')), rows]);
}

function updateStage2() {
    if (!CONFIG.restruct) return;
    const btn = document.getElementById('saveCalcBTN');
    const sig = restructSig();
    const on = !btn.classList.contains('hidden') && !!savedCalc && sig !== '' && sig === savedCalc.sig;
    document.getElementById('stage2Panel').classList.toggle('hidden', !on);
    // შენახვა ყოველთვის შეიძლება (ახალი კალკულაცია ხდება ბოლო, დოკუმენტიც მისით გენერირდება); სტატუსი - ცალკე წარწერა
    btn.disabled = isSaving;
    const badge = document.getElementById('savedBadge');
    badge.textContent = on ? '✓ ეკრანზე შენახული კალკულაციაა (#' + savedCalc.id + ')' : '';
    badge.classList.toggle('hidden', !on);
    document.getElementById('calcHint').classList.toggle('hidden', on || btn.classList.contains('hidden'));
    updateSendState();
}

// ხელშეკრულების ცვლილების დოკუმენტი: დილის დოკუმენტების გენერაცია, მხოლოდ რესტრუქტურიზაციის შაბლონებით.
// იხსნება გვერდით პანელში (როგორც დილის ღილაკი „დოკუმენტები"); პანელის გარეშე - ახალ ტაბში, პორტალის მენიუს გარეშე
function openRestructDoc() {
    const url = '/crm/deal/docs-generation.php?dealid=' + encodeURIComponent(CONFIG.dealID) + '&restruct=Y';
    let bx = null;
    try { bx = (window.top.BX && window.top.BX.SidePanel) ? window.top.BX : null; } catch (e) {}
    if (!bx && typeof BX !== 'undefined' && BX.SidePanel) bx = BX;
    if (bx) {
        bx.SidePanel.Instance.open(location.origin + url, {
            width: 650, cacheable: false, allowChangeHistory: false, title: 'ხელშეკრულების ცვლილება'
        });
        return;
    }
    window.open(url + '&IFRAME=Y&IFRAME_TYPE=SIDE_SLIDER', '_blank');
}

// II ეტაპი: დოკუმენტების (ერთი ფაილი მაინც) გარეშე გაგზავნა არ შეიძლება
function docFiles() {
    const el = document.getElementById('docInput');
    return el ? Array.from(el.files) : [];
}
function updateSendState() {
    if (!CONFIG.restruct) return;
    const btn = document.getElementById('saveBTN');
    const hint = document.getElementById('sendHint');
    const files = docFiles();
    document.getElementById('docNames').textContent = files.length
        ? 'არჩეულია ' + files.length + ': ' + files.map(f => f.name).join(', ') : '';
    btn.disabled = isSaving || !files.length;
    hint.textContent = files.length ? '' : 'გაგზავნისთვის ატვირთეთ დოკუმენტები';
    hint.classList.toggle('hidden', btn.classList.contains('hidden') || files.length > 0);
}

// რესტრუქტურიზაციის მონაცემები სერვერისთვის (ორივე ეტაპი); null - შეცდომა (უკვე ნაჩვენებია)
function restructPayload(action) {
    const R = CONFIG.restruct;
    const price = parseFormattedNumber(getValue('price'));
    const tbody = document.querySelector('#graphData tbody');
    if (!tbody || !tbody.rows.length) { alert('გთხოვთ ჯერ გამოთვალოთ გრაფიკი'); return null; }

    const newRows = Array.from(tbody.rows).filter(row => !row.dataset.paid).map(row => ({
        date: row.cells[1].querySelector('input').value,
        amount: parseFormattedNumber(row.cells[2].querySelector('input').value),
        type: row.dataset.type || 'inst',
    }));
    if (!newRows.length) { alert('ახალი გრაფიკი ცარიელია'); return null; }
    const dist = distBase();
    const newSum = Math.round(newRows.reduce((s, r) => s + r.amount, 0) * 100) / 100;
    if (Math.abs(newSum - dist) > 0.009) {
        alert('ახალი გადახდების ჯამი (' + formatNumber(newSum) + ') არ ემთხვევა გადასანაწილებელ თანხას (' + formatNumber(dist) + ')');
        return null;
    }

    const adv = parseFormattedNumber(getValue('advancePayment'));
    const last = parseFormattedNumber(getValue('lastPayment'));
    const pct = v => dist > 0 ? ((v / dist) * 100).toFixed(2) : '0';
    const distributed = dist - adv - last;
    const form = {};
    RESTRUCT_FORM_FIELDS.forEach(id => { form[id] = getValue(id); });
    return {
        action: action,
        // II ეტაპი: რომელ შენახულ კალკულაციას აგზავნის (სერვერი ადარებს)
        savedId: savedCalc ? savedCalc.id : 0,
        sessid: R.sessid,
        dealId: R.openedFrom,
        hash: R.hash,
        paid: R.paid,
        price: price,
        kvmPrice: parseFormattedNumber(getValue('kvmPrice')),
        period: getValue('period'),
        comment: getValue('commentInput'),
        rows: newRows,
        form: form,
        advancePayment: `${adv} $ / ${pct(adv)} %`,
        lastPayment: `${last} $ / ${pct(last)} %`,
        DistributedPayment: `${distributed.toFixed(2)} $ / ${pct(distributed)} %`,
    };
}

function showLoading(title) {
    Swal.fire({
        title: title,
        text: 'გთხოვთ დაელოდოთ',
        allowOutsideClick: false,
        allowEscapeKey: false,
        showConfirmButton: false,
        didOpen: () => Swal.showLoading(),
    });
}

function graphLink(id) {
    return `<a href="/custom/calculator/calculatorGraphPage.php?docID=${parseInt(id)}" target="_blank">#${parseInt(id)}</a>`;
}

function setSavedInfo(html, warn) {
    const el = document.getElementById('savedCalcInfo');
    if (!el) return;
    el.innerHTML = html;
    el.className = 'saved-calc ' + (warn ? 'warn' : 'ok') + (html ? '' : ' hidden');
}

// I ეტაპი - კალკულაციის შენახვა (დასტურის გარეშე)
async function saveRestructCalc() {
    if (isSaving) return;
    const payload = restructPayload('save');
    if (!payload) return;

    const sig = restructSig();
    const prevId = savedCalc ? savedCalc.id : (CONFIG.restruct.saved ? parseInt(CONFIG.restruct.saved.id) : 0);
    isSaving = true;
    document.getElementById('saveCalcBTN').disabled = true;
    showLoading('ინახება...');
    let saved = false;
    try {
        const res = await fetch('/rest/local/api/calculator/saveRestructuring.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        });
        const data = await res.json();
        if (data.status === 200) {
            saved = true;
            savedCalc = { id: parseInt(data.elementId), sig: sig };
            setSavedInfo(`კალკულაცია ${graphLink(data.elementId)} შეინახა. ქვემოთ ჩამოტვირთეთ ხელშეკრულების ცვლილების დოკუმენტი, `
                + `ხელმოწერის შემდეგ ატვირთეთ დოკუმენტები და დააჭირეთ „დასადასტურებლად გაგზავნა"-ს.`
                + (prevId ? ` წინა კალკულაციით (#${prevId}) ჩამოტვირთული დოკუმენტი აღარ გამოდგება.` : ''), false);
        }
        await Swal.fire({
            icon: data.status === 200 ? 'success' : 'warning',
            title: data.TEXT,
            text: data.status === 200 ? 'ქვემოთ: დოკუმენტის ჩამოტვირთვა, ხელმოწერილი დოკუმენტების ატვირთვა და გაგზავნა.'
                + (prevId ? ' დოკუმენტი ამ კალკულაციით თავიდან ჩამოტვირთეთ.' : '') : '',
            confirmButtonColor: '#4f46e5'
        });
    } catch (e) {
        Swal.close();
        alert('შენახვა ვერ მოხერხდა');
    } finally {
        isSaving = false;
        updateStage2();
    }
    if (saved) {
        document.getElementById('stage2Panel').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

// II ეტაპი - ხელმოწერილი დოკუმენტები + ახალი გადახდები სერვერზე (სია 21 + დასტურის BP)
async function saveRestructuring() {
    if (isSaving) return;
    if (!savedCalc || restructSig() !== savedCalc.sig) { alert('ჯერ შეინახეთ კალკულაცია'); updateStage2(); return; }
    const files = docFiles();
    if (!files.length) { alert('გაგზავნისთვის ატვირთეთ დოკუმენტები'); return; }
    const payload = restructPayload('send');
    if (!payload) return;

    const fd = new FormData();
    fd.append('payload', JSON.stringify(payload));
    files.forEach(f => fd.append(CONFIG.restruct.docField + '[]', f, f.name));

    isSaving = true;
    const saveBtn = document.getElementById('saveBTN');
    const saveBtnText = saveBtn.textContent;
    saveBtn.disabled = true;
    saveBtn.textContent = 'იგზავნება...';
    document.getElementById('saveCalcBTN').disabled = true;
    showLoading('იგზავნება...');

    try {
        const res = await fetch('/rest/local/api/calculator/saveRestructuring.php', {
            method: 'POST',
            credentials: 'same-origin',
            body: fd,
        });
        const data = await res.json();
        const swalResult = await Swal.fire({
            icon: data.status === 200 ? 'success' : 'warning',
            title: data.TEXT,
            confirmButtonColor: '#4f46e5'
        });
        if (data.status === 200) {
            savedCalc = null;
            toggleSave(false);
            setSavedInfo('', false);
            if (swalResult.isConfirmed) {
                refreshDealPage();
            }
        }
    } catch (e) {
        Swal.close();
        alert('გაგზავნა ვერ მოხერხდა');
    } finally {
        isSaving = false;
        saveBtn.textContent = saveBtnText;
        updateStage2();
    }
}

// შენახული კალკულაციის (I ეტაპი) ჩატვირთვა: ველები და გრაფიკი, როგორც შეინახა
function loadSavedCalc(s) {
    const when = escHtml(s.date) + (s.author ? ', ' + escHtml(s.author) : '');
    if (s.stale) {
        setSavedInfo(`შენახული კალკულაცია ${graphLink(s.id)} (${when}) მოძველდა - შენახვის შემდეგ დილის გრაფიკი ან გადახდები შეიცვალა. `
            + 'გამოთვალეთ და შეინახეთ თავიდან (ხელშეკრულების ცვლილების დოკუმენტიც თავიდან უნდა დაგენერირდეს).', true);
        return;
    }
    if (s.form.price) {
        setValue('price', s.form.price);
        onRestructPriceInput();
    }
    RESTRUCT_FORM_FIELDS.forEach(id => {
        if (id !== 'price' && s.form[id] !== undefined) setValue(id, s.form[id]);
    });
    if (s.form.period === undefined && s.period) setValue('period', s.period);
    setValue('commentInput', s.comment || '');
    fillRestructGraph({ result: s.rows });
    updateSaveButtonText();
    // გასული თარიღით გაგზავნა არ შეიძლება (სერვერი უარყოფს) - II ეტაპი არ ჩანს, სანამ თავიდან არ შეინახება
    savedCalc = s.past ? null : { id: parseInt(s.id), sig: restructSig() };
    toggleSave(true);
    let html = `ჩატვირთულია შენახული კალკულაცია ${graphLink(s.id)} (${when}). ქვემოთ ჩამოტვირთეთ დოკუმენტი, ატვირთეთ ხელმოწერილი დოკუმენტები და გააგზავნეთ დასადასტურებლად; `
        + 'გრაფიკის შესაცვლელად გამოთვალეთ და შეინახეთ თავიდან.';
    if (s.past) {
        html = `შენახული კალკულაცია ${graphLink(s.id)} (${when}) ჩატვირთულია, მაგრამ <b>ახალი გრაფიკის პირველი გადახდის თარიღი უკვე გავიდა</b> - `
            + 'შეცვალეთ თარიღი, გამოთვალეთ და შეინახეთ თავიდან (დოკუმენტიც თავიდან უნდა დაგენერირდეს).';
    }
    setSavedInfo(html, !!s.past);
}

// რესტრუქტურიზაცია: ველის ან გრაფიკის ნებისმიერი ცვლილება შენახულ კალკულაციასთან შედარდება (II ეტაპი ქრება/ჩნდება)
if (CONFIG.restruct) {
    ['input', 'change'].forEach(type => document.addEventListener(type, e => {
        const id = e.target && e.target.id;
        if (id !== 'docInput' && id !== 'commentInput') updateStage2();
    }));
}

async function saveGraph() {
    if (!CONFIG.dealID) { hide('saveBTN'); return; }
    if (CONFIG.restruct) { return saveRestructuring(); }
    if (isSaving) return;

    const mode = getValue('paymentMode');
    const typeSelected = mode === 'internal' ? getValue('type_select') : mode;
    const price = parseFormattedNumber(getValue('price'));
    const table = document.getElementById('graphData');
    const tbody = table.querySelector('tbody');
    if (!tbody || !tbody.rows.length) { alert('გთხოვთ ჯერ გამოთვალოთ გრაფიკი'); return; }
    const rangeError = validateAdvanceRange();
    if (rangeError) { alert(rangeError); return; }

    const paymentPlan = Array.from(tbody.rows).map(row => ({
        payment: row.dataset.payment || row.cells[0].textContent,
        date: row.cells[1].querySelector('input').value,
        amount: parseFormattedNumber(row.cells[2].querySelector('input').value),
    }));

    const total = paymentPlan.reduce((s, r) => s + r.amount, 0);
    if (Math.abs(total - price) > 0.05) {
        alert('გრაფიკის ჯამი (' + formatNumber(total) + ') არ ემთხვევა საბოლოო ჯამურ ღირებულებას (' + formatNumber(price) + ')');
        return;
    }

    const advancePayment = parseFormattedNumber(getValue('advancePayment'));
    const advancePaymentPercent = parseFormattedNumber(getValue('advancePaymentPercent'));
    const lastPayment = parseFormattedNumber(getValue('lastPayment'));
    const lastPaymentPercent = parseFormattedNumber(getValue('lastPaymentPercent'));
    const distributed = (price - advancePayment - lastPayment).toFixed(2);
    const distributedPct = price > 0 ? ((distributed / price) * 100).toFixed(2) : '0';

    const graphLabel = mode === 'internal'
        ? (CONFIG.instalmentPlanArr[typeSelected] || '')
        : (mode === 'allCash' ? 'ერთიანი გადახდა' : 'არასტანდარტული');

    const savingJson = {
        dealId: CONFIG.dealID,
        data: paymentPlan,
        selected_type: typeSelected,
        payment_mode: mode,
        graph: graphLabel,
        planType: graphLabel,
        PRICE: price,
        kvmPrice: parseFormattedNumber(getValue('kvmPrice')),
        commentInput: getValue('commentInput'),
        period: getValue('period'),
        author: CONFIG.userID,
        PROD_ID: CONFIG.prodID,
        oldPrice: CONFIG.oldPrice,
        advancePayment: `${advancePayment} $ / ${advancePaymentPercent} %`,
        lastPayment: `${lastPayment} $ / ${lastPaymentPercent} %`,
        DistributedPayment: `${distributed} $ / ${distributedPct} %`,
        discountAmount: `${parseFormattedNumber(getValue('discountNum'))} $`,
        discountPerSqm: `${parseFormattedNumber(getValue('discountPerSqm'))} $`,
        discountPercent: `${parseFormattedNumber(getValue('discountPercent'))} %`,
        lastAmount: `${formatNumber(price)} $`,
    };

    isSaving = true;
    const saveBtn = document.getElementById('saveBTN');
    const saveBtnText = saveBtn.textContent;
    saveBtn.disabled = true;
    saveBtn.textContent = 'ინახება...';
    Swal.fire({
        title: 'ინახება...',
        text: 'გთხოვთ დაელოდოთ',
        allowOutsideClick: false,
        allowEscapeKey: false,
        showConfirmButton: false,
        didOpen: () => Swal.showLoading(),
    });

    try {
        const res = await fetch('/rest/local/api/calculator/saveGraphEndRunWorkflow.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(savingJson),
        });
        const data = await res.json();

        const swalResult = await Swal.fire({
            icon: data.status === 200 ? 'success' : 'warning',
            title: data.TEXT,
            confirmButtonColor: '#4f46e5'
        });

        if (data.status === 200) {
            savedDataID = data.elementID ?? data.dataID ?? data.ELEMENT_ID ?? null;
            if (swalResult.isConfirmed) {
                refreshDealPage();
            }
        }
    } catch (e) {
        Swal.close();
        alert('შენახვა ვერ მოხერხდა');
    } finally {
        isSaving = false;
        saveBtn.disabled = false;
        saveBtn.textContent = saveBtnText;
    }
}

function refreshDealPage() {
    try {
        if (typeof BX !== 'undefined' && BX.SidePanel) {
            const slider = BX.SidePanel.Instance.getSliderByWindow(window);
            if (slider && slider.getParentSlider) {
                const parentSlider = slider.getParentSlider();
                if (parentSlider) {
                    const parentWin = parentSlider.getWindow();
                    if (parentWin && parentWin.location) { parentWin.location.reload(); return; }
                }
            }
        }
    } catch (e) {}
    if (window.opener && !window.opener.closed) {
        window.opener.location.reload();
    } else if (window.top && window.top !== window) {
        window.top.location.reload();
    }
}

function recalculateDebt() {
    const price = parseFormattedNumber(getValue('price'));
    const table = document.getElementById('graphData');
    const tbody = table.querySelector('tbody');
    if (!tbody) return;
    let sum = 0, paid = 0;
    Array.from(tbody.rows).forEach(row => {
        const amt = parseFormattedNumber(row.cells[2].querySelector('input').value);
        sum += amt; paid += amt;
        if (row.cells[3]) row.cells[3].textContent = formatNumber(Math.max(0, price - paid));
    });
    if (!CONFIG.dealID) { hide('saveBTN'); return; }
    toggleSave(Math.abs(sum - price) <= 0.05);
}

// ── helpers ──
function formatNumber(num) {
    const n = parseFloat(String(num).replace(/,/g, ''));
    if (isNaN(n)) return '0.00';
    return n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
function parseFormattedNumber(str) {
    if (typeof str !== 'string') return parseFloat(str) || 0;
    return parseFloat(str.replace(/,/g, '')) || 0;
}
function today() {
    const d = new Date();
    return `${String(d.getDate()).padStart(2,'0')}/${String(d.getMonth()+1).padStart(2,'0')}/${d.getFullYear()}`;
}
function dateAddMonth(date, months) {
    const [day, month, year] = date.split('/').map(Number);
    const d = new Date(year, month - 1, day);
    d.setMonth(d.getMonth() + parseInt(months));
    return `${String(d.getDate()).padStart(2,'0')}/${String(d.getMonth()+1).padStart(2,'0')}/${d.getFullYear()}`;
}
function getValue(id) { return document.getElementById(id).value; }
function setValue(id, val) {
    const el = document.getElementById(id);
    if (!el) return;
    if (DATE_FIELD_IDS.includes(id)) { setDateValue(id, val); return; }
    el.value = val;
}
function setDateValue(id, val) {
    const el = document.getElementById(id);
    if (!el) return;
    if (el._flatpickr) {
        if (val) el._flatpickr.setDate(val, false, 'd/m/Y');
        else el._flatpickr.clear();
    } else { el.value = val || ''; }
}
function initDatePickers() {
    DATE_FIELD_IDS.forEach(id => {
        const el = document.getElementById(id);
        if (el) initDatePickerOnElement(el);
    });
}
function initDatePickerOnElement(el) {
    if (!el || el._flatpickr) return;
    flatpickr(el, DATE_PICKER_OPTS);
}
function show(id) { document.getElementById(id).classList.remove('hidden'); }
function hide(id) { document.getElementById(id).classList.add('hidden'); }
function escHtml(s) {
    return String(s).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
}
function showError(msg) {
    const el = document.getElementById('errors');
    el.innerHTML = msg ? `<p class="error-msg">* ${msg}</p>` : '';
}
function clearGraph() {
    document.getElementById('graphData').innerHTML = '';
    toggleSave(false);
    savedDataID = null;
}
function disableFields(ids) {
    ids.forEach(id => {
        const el = document.getElementById(id);
        if (!el) return;
        el.disabled = true;
        if (el._flatpickr) el._flatpickr.set('clickOpens', false);
    });
}
function enableFields(ids) {
    ids.forEach(id => {
        const el = document.getElementById(id);
        if (!el) return;
        el.disabled = false;
        if (el._flatpickr) el._flatpickr.set('clickOpens', true);
    });
}
</script>
</body>
</html>
<?php require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php'); ?>