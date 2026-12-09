<?php
/**
 * დილის ბარათის ტაბი „მესაკუთრის ცვლილება" (crm.entity.details loader, HTML ფრაგმენტი).
 * ?dealid=<ID> (გაყიდული ან After Sale დილი). ტაბი ემატება OwnerChange::filterDetailTabs-ით.
 */
define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_CHECK', true);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');

global $USER;

$h = function ($v) {
	return htmlspecialcharsbx((string)$v);
};

while (ob_get_level() > 0)
{
	ob_end_clean();
}
header('Content-Type: text/html; charset=utf-8');

$dealId = (int)($_GET['dealid'] ?? 0);
$userId = is_object($USER) ? (int)$USER->GetID() : 0;
if (!class_exists('OwnerChange') || !$userId || !OwnerChange::canView($userId, $dealId))
{
	echo '<div style="padding:20px;color:#c0392b">ნახვის უფლება არ გაქვთ.</div>';
	die();
}

$deal = OwnerChange::loadDeal($dealId);
$isAs = $deal && (int)$deal['CATEGORY_ID'] === OwnerChange::AS_CATEGORY;
$items = $deal ? OwnerChange::getDealHistory($isAs ? 0 : $dealId, $isAs ? $dealId : 0) : [];
$L = OwnerChange::labels($deal ? OwnerChange::modeForCategory($deal['CATEGORY_ID']) : 'owner');
?>
<div id="ocTab" style="padding:16px 20px">
<style>
#ocTab { font: 14px/1.45 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Noto Sans Georgian", sans-serif; color: #1f2a37; }
#ocTab h3 { margin: 0 0 14px; font-size: 17px; }
#ocTab .oc-card { background: #fff; border: 1px solid #e3e8ee; border-radius: 12px; padding: 14px 16px; margin-bottom: 12px; }
#ocTab .oc-top { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 10px; color: #6b7785; font-size: 12px; }
#ocTab .oc-link { margin-left: auto; color: #2f6fdb; cursor: pointer; font-size: 13px; }
#ocTab .oc-swap { display: flex; align-items: stretch; gap: 10px; flex-wrap: wrap; }
#ocTab .oc-p { flex: 1 1 240px; border: 1px solid #e3e8ee; border-radius: 10px; padding: 10px 12px; font-size: 13px; }
#ocTab .oc-p.new { background: #f3faf6; border-color: #b9e0c9; }
#ocTab .oc-p .l { font-size: 11px; color: #6b7785; text-transform: uppercase; letter-spacing: .02em; }
#ocTab .oc-p .n { font-weight: 600; font-size: 14px; margin: 2px 0 4px; }
#ocTab .oc-p .n a { color: inherit; text-decoration: none; }
#ocTab .oc-p .d { color: #525c69; }
#ocTab .oc-ar { align-self: center; color: #4f46e5; font-size: 20px; }
#ocTab .oc-foot { margin-top: 10px; font-size: 13px; color: #525c69; display: flex; flex-wrap: wrap; gap: 4px 18px; }
</style>
	<h3><?= $h($L['whoGen']) ?> ცვლილების ისტორია</h3>
	<?php if (!$items): ?><div style="color:#6b7785">ცვლილება ჯერ არ ყოფილა.</div><?php endif; ?>
	<?php foreach ($items as $it):
		$d = $it['DATA'];
		$new = $d['new'] ?? null;
		?>
		<div class="oc-card">
			<div class="oc-top">
				<span><?= $h($it['CREATED_AT']) ?> - <?= $h(OwnerChange::userName($it['INITIATOR'])) ?></span>
				<a class="oc-link" onclick="window.OwnerChangeTab.open('/custom/ownerchange/view.php?id=<?= (int)$it['ID'] ?>')">დეტალურად<?= $it['FILES'] ? ' (ფაილები: ' . count($it['FILES']) . ')' : '' ?></a>
			</div>
			<div class="oc-swap">
				<?php foreach (($d['old'] ?? []) as $o): ?>
					<div class="oc-p"><div class="l"><?= $h($L['old']) ?></div>
						<div class="n"><a href="/crm/contact/details/<?= (int)$o['id'] ?>/"><?= $h($o['fullName']) ?></a></div>
						<div class="d"><?= $h(OwnerChange::documentText($o)) ?><?= $o['phone'] !== '' ? ' &middot; ' . $h($o['phone']) : '' ?></div></div>
				<?php endforeach; ?>
				<div class="oc-ar">&rarr;</div>
				<?php if ($new): ?>
					<div class="oc-p new"><div class="l"><?= $h($L['new']) ?></div>
						<div class="n"><a href="/crm/contact/details/<?= (int)$new['id'] ?>/"><?= $h($new['fullName']) ?></a></div>
						<div class="d"><?= $h(OwnerChange::documentText($new)) ?><?= $new['phone'] !== '' ? ' &middot; ' . $h($new['phone']) : '' ?></div></div>
				<?php endif; ?>
			</div>
			<div class="oc-foot">
				<span>ცვლილების თარიღი: <b><?= $h($it['CHANGE_DATE']) ?></b></span>
				<?php if ($it['COMMENT'] !== ''): ?><span>კომენტარი: <?= $h($it['COMMENT']) ?></span><?php endif; ?>
			</div>
		</div>
	<?php endforeach; ?>
</div>
<script>
window.OwnerChangeTab = window.OwnerChangeTab || {
	open: function (url) {
		if (window.BX && BX.SidePanel) {
			BX.SidePanel.Instance.open(url, { width: 1000, cacheable: false, allowChangeHistory: false });
		} else {
			window.open(url, '_blank');
		}
	}
};
</script>