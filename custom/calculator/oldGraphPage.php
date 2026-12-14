<?php
/**
 * ძველი განვადების გრაფიკის ნახვა (სია „ძველი გრაფიკები", local/php_interface/plan_archive.php).
 * ?docID=<არქივის ჩანაწერის ID>
 */
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');

CModule::IncludeModule('iblock');
CModule::IncludeModule('crm');

global $APPLICATION;

$docId = intval($_GET['docID'] ?? $_GET['docId'] ?? 0);
$iblockId = class_exists('PlanArchive') ? PlanArchive::iblockId() : 0;
$element = null;
$json = null;
if ($docId > 0 && $iblockId > 0) {
    $ob = CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId, 'ID' => $docId, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'IBLOCK_ID', 'NAME', 'DATE_CREATE', 'CREATED_BY'])->GetNextElement();
    if ($ob) {
        $element = $ob->GetFields();
        $props = $ob->GetProperties();
        $json = json_decode((string)($props['JSON']['~VALUE'] ?? ''), true);
    }
}

$APPLICATION->SetTitle('ძველი გრაფიკი #' . $docId);

$money = function ($v) {
    return number_format((float)$v, 2, '.', ',');
};
$rows = is_array($json['rows'] ?? null) ? $json['rows'] : [];
$hasCovered = !empty($json['covered']);
$dealId = (int)($json['dealId'] ?? 0);
$calcId = (int)($json['calcId'] ?? 0);
$author = '';
if ($element && (int)$element['CREATED_BY'] > 0) {
    $u = CUser::GetByID((int)$element['CREATED_BY'])->Fetch();
    $author = $u ? trim($u['NAME'] . ' ' . $u['LAST_NAME']) : '';
}
?>
<!DOCTYPE html>
<html lang="ka">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body { font-family: 'Inter', 'Noto Sans Georgian', sans-serif; background: #f1f5f9; color: #0f172a; margin: 0; padding: 16px; font-size: 13px; }
        body.in-sidepanel { padding: 12px; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; margin-bottom: 16px; box-shadow: 0 1px 4px rgba(15, 23, 42, 0.06); }
        h1 { font-size: 20px; margin: 0 0 8px; }
        .meta { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-top: 16px; }
        .meta-item label { display: block; font-size: 11px; color: #64748b; text-transform: uppercase; margin-bottom: 4px; }
        .meta-item span { font-weight: 600; }
        .deal-link { color: #4f46e5; font-weight: 700; text-decoration: none; }
        .deal-link:hover { text-decoration: underline; }
        .status { display: inline-block; padding: 4px 10px; border-radius: 20px; background: #fef3c7; color: #92400e; font-size: 12px; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #e2e8f0; padding: 8px 10px; text-align: center; }
        th { background: #64748b; color: #fff; }
        td.num { text-align: right; }
        tr.paid td { background: #ecfdf5; }
        tr.part td { background: #fffbeb; }
        tfoot td { font-weight: 700; background: #f8fafc; }
        .legend { margin-top: 10px; color: #64748b; font-size: 12px; }
        .legend span { display: inline-block; width: 12px; height: 12px; border: 1px solid #cbd5e1; vertical-align: middle; margin: 0 4px 0 12px; }
        .empty { color: #dc2626; font-weight: 600; }
        @media (max-width: 700px) { .meta { grid-template-columns: 1fr 1fr; } }
    </style>
</head>
<body>
<?php if (!$element || !$json): ?>
<div class="card"><p class="empty">ძველი გრაფიკი ვერ მოიძებნა</p></div>
<?php else: ?>
<div class="card">
    <h1>ძველი განვადების გრაფიკი</h1>
    <div class="meta">
        <div class="meta-item">
            <label>დილი</label>
            <span><a class="deal-link" href="/crm/deal/details/<?= $dealId ?>/" target="_blank">#<?= $dealId ?></a></span>
        </div>
        <div class="meta-item">
            <label>რატომ შეიცვალა</label>
            <span class="status"><?= htmlspecialcharsbx((string)($json['reason'] ?? '')) ?></span>
        </div>
        <div class="meta-item">
            <label>შეცვლის დრო</label>
            <span><?= htmlspecialcharsbx((string)($json['archivedAt'] ?? '')) ?><?= $author !== '' ? ' (' . htmlspecialcharsbx($author) . ')' : '' ?></span>
        </div>
        <div class="meta-item">
            <label>ახალი გრაფიკი</label>
            <span><?php if ($calcId): ?><a class="deal-link" href="/custom/calculator/calculatorGraphPage.php?docID=<?= $calcId ?>" target="_blank">#<?= $calcId ?></a><?php else: ?>-<?php endif; ?></span>
        </div>
        <div class="meta-item">
            <label>გრაფიკის ჯამი ($)</label>
            <span><?= $money($json['total'] ?? 0) ?></span>
        </div>
        <div class="meta-item">
            <label>დილის ფასი მაშინ ($)</label>
            <span><?= isset($json['dealPrice']) ? $money($json['dealPrice']) : '-' ?></span>
        </div>
        <div class="meta-item">
            <label>სტრიქონები</label>
            <span><?= count($rows) ?></span>
        </div>
    </div>
</div>

<div class="card">
    <h2 style="font-size:14px;margin:0 0 12px;text-transform:uppercase;color:#64748b;">გრაფიკი შეცვლამდე</h2>
    <table>
        <thead><tr>
            <th>#</th><th>თარიღი</th><th>თანხა ($)</th><th>თანხა (GEL)</th><th>დარჩენილი ძირი</th>
            <?php if ($hasCovered): ?><th>გადახდილი ($)</th><?php endif; ?>
        </tr></thead>
        <tbody>
        <?php $sum = 0.0; $paidSum = 0.0; foreach ($rows as $r): $sum += (float)$r['a'];
            $c = isset($r['c']) ? (float)$r['c'] : null;
            if ($c !== null) { $paidSum += $c; }
            $cls = $c === null ? '' : ($c >= (float)$r['a'] - 0.005 ? 'paid' : ($c > 0.004 ? 'part' : ''));
        ?>
            <tr class="<?= $cls ?>">
                <td><?= htmlspecialcharsbx((string)$r['n']) ?></td>
                <td><?= htmlspecialcharsbx((string)$r['d']) ?></td>
                <td class="num"><?= $money($r['a']) ?></td>
                <td class="num"><?= (float)($r['g'] ?? 0) > 0 ? $money($r['g']) : '' ?></td>
                <td class="num"><?= ($r['rem'] ?? '') !== '' ? $money(str_replace(',', '', (string)$r['rem'])) : '' ?></td>
                <?php if ($hasCovered): ?><td class="num"><?= $c !== null && $c > 0.004 ? $money($c) : '' ?></td><?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr>
            <td colspan="2">ჯამი</td><td class="num"><?= $money($sum) ?></td><td></td><td></td>
            <?php if ($hasCovered): ?><td class="num"><?= $money($paidSum) ?></td><?php endif; ?>
        </tr></tfoot>
    </table>
    <?php if ($hasCovered): ?>
        <div class="legend">შეცვლის მომენტისთვის:<span style="background:#ecfdf5"></span>გადახდილი<span style="background:#fffbeb"></span>ნაწილობრივ გადახდილი</div>
    <?php endif; ?>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('header.app__header, header.page__header').forEach(h => h.style.display = 'none');
    if (window !== window.top || (typeof BX !== 'undefined' && BX.SidePanel && BX.SidePanel.Instance.getTopSlider())) {
        document.body.classList.add('in-sidepanel');
    }
});
</script>
</body>
</html>
<?php require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php'); ?>
