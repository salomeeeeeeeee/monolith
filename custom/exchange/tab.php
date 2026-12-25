<?php
/**
 * დილის ბარათის ტაბი „გადაცვლა" (crm.entity.details loader, HTML ფრაგმენტი).
 * ?dealid=<ID> - გაყიდული ან After Sales დილი.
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
if (!class_exists('PropertyExchange') || !class_exists('ContractCancel') || !$userId || !PropertyExchange::canView($userId, $dealId))
{
	echo '<div style="padding:20px;color:#c0392b">ნახვის უფლება არ გაქვთ.</div>';
	die();
}

$items = PropertyExchange::getDealRequests($dealId);
$dt = function ($v) {
	$v = trim((string)$v);

	if ($v === '')
	{
		return '';
	}
	// საიტის ფორმატი (am/pm-ით) -> d/m/Y H:i
	$ts = MakeTimeStamp($v);

	return $ts ? date(strlen($v) > 10 ? 'd/m/Y H:i' : 'd/m/Y', $ts) : $v;
};
$money = function ($v) {
	return ContractCancel::money($v);
};
?>
<div id="exTab" style="padding:16px 20px">
<style>
#exTab { font: 14px/1.45 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Noto Sans Georgian", sans-serif; color: #1f2a37; }
#exTab h3 { margin: 0 0 14px; font-size: 17px; }
#exTab .ex-card { background: #fff; border: 1px solid #e3e8ee; border-radius: 12px; padding: 14px 16px; margin-bottom: 12px; }
#exTab .ex-top { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 8px; color: #6b7785; font-size: 12px; }
#exTab .ex-top b { color: #1f2a37; font-size: 14px; }
#exTab .ex-link { margin-left: auto; color: #2f6fdb; cursor: pointer; font-size: 13px; }
#exTab .ex-st { display: inline-block; padding: 2px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; background: #eef1f5; color: #6b7785; }
#exTab .ex-st.pending { background: #fdf3e1; color: #b7700b; }
#exTab .ex-st.done { background: #e8f5ee; color: #2d6a4f; }
#exTab .ex-st.failed { background: #fdecea; color: #c0392b; }
#exTab .ex-grid { display: grid; grid-template-columns: 200px 1fr; gap: 4px 12px; font-size: 13px; }
#exTab .ex-grid .k { color: #6b7785; }
#exTab .ex-grid .v { white-space: pre-wrap; word-break: break-word; }
#exTab .plus { color: #2d6a4f; font-weight: 600; }
#exTab .minus { color: #c0392b; font-weight: 600; }
</style>
	<h3>გადაცვლა</h3>
	<?php if (!$items): ?><div style="color:#6b7785">გადაცვლის მოთხოვნა არ ყოფილა.</div><?php endif; ?>
	<?php foreach ($items as $r):
		$resCls = (float)$r['RESULT_AMOUNT'] > 0.004 || $r['RESULT'] === 'მომგებიანი' ? 'plus' : ($r['RESULT'] === 'წამგებიანი' ? 'minus' : '');
		?>
		<div class="ex-card">
			<div class="ex-top">
				<span class="ex-st <?= PropertyExchange::statusClass($r['STATUS']) ?>"><?= $h($r['STATUS']) ?></span>
				<b>#<?= (int)$r['ID'] ?> &middot; <?= $h($r['OLD_PROPERTY'] . ' -> ' . $r['NEW_PROPERTY']) ?></b>
				<span><?= $h($dt($r['REQUEST_DATE'])) ?> - <?= $h(PropertyExchange::userName($r['INITIATOR'])) ?></span>
				<a class="ex-link" onclick="window.PropertyExchangeTab.open('/custom/exchange/view.php?id=<?= (int)$r['ID'] ?>')">დეტალურად</a>
			</div>
			<div class="ex-grid">
				<?php if ($r['NEW_PROPERTY'] !== ''): ?>
					<div class="k">ფასი</div><div class="v"><?= $money($r['OLD_PRICE']) ?> -> <?= $money($r['NEW_PRICE']) ?> (<?= $h(PropertyExchange::signedMoney($r['PRICE_DIFF'])) ?>)</div>
					<div class="k">მოგება / წაგება</div><div class="v"><span class="<?= $resCls ?>"><?= $h($r['RESULT']) ?> (<?= $h(PropertyExchange::signedMoney($r['RESULT_AMOUNT'])) ?>)</span></div>
					<div class="k">გადაცვლის მიზეზი</div><div class="v"><?= $h($r['REASON']) ?></div>
					<div class="k">ახალი გაყიდვის პირობა</div><div class="v"><?= $h($r['NEW_TERMS']) ?></div>
					<div class="k">გადახდილი</div><div class="v"><?= $money($r['PAID_AMOUNT']) ?> (ძირი <?= $money($r['PAID_PRINCIPAL']) ?>, პროცენტი <?= $money($r['PAID_INTEREST']) ?>)</div>
				<?php endif; ?>
				<?php if (trim((string)$r['STAGE1_APPROVER']) !== ''): ?>
					<div class="k">I ეტაპი</div><div class="v"><?= $h(PropertyExchange::userName($r['STAGE1_APPROVER'])) ?> - <b>ჩაითვლება <?= $money($r['CREDIT_AMOUNT']) ?></b> (<?= $h($r['CREDIT_TYPE']) ?>)<?= $r['STAGE1_COMMENT'] !== '' ? "\n" . $h($r['STAGE1_COMMENT']) : '' ?></div>
				<?php endif; ?>
				<?php if (trim((string)$r['APPROVER']) !== ''): ?>
					<div class="k"><?= $r['STATUS'] === PropertyExchange::STATUS_REJECTED ? 'უარყო' : 'II ეტაპი' ?></div>
					<div class="v"><?= $h(PropertyExchange::userName($r['APPROVER'])) ?> - <?= $h($dt($r['DECISION_DATE'])) ?><?= $r['DECISION_COMMENT'] !== '' ? "\n" . $h($r['DECISION_COMMENT']) : '' ?></div>
				<?php endif; ?>
				<?php if ($r['APPLIED']): ?>
					<div class="k">გადაცვლა</div><div class="v"><?= $h($dt($r['EXCHANGE_DATE'])) ?>: <?= $h(PropertyExchange::appliedText($r['APPLIED'])) ?></div>
				<?php endif; ?>
				<?php if (($r['PRICE_CHECK'] ?? '') !== ''): ?>
					<div class="k">ფასის გადამოწმება</div><div class="v"><?= $h($r['PRICE_CHECK']) ?><?= trim((string)$r['PRICE_CHECK_USER']) !== '' ? ' - ' . $h(PropertyExchange::userName($r['PRICE_CHECK_USER'])) . ($r['PRICE_CHECK_COMMENT'] !== '' ? "\n" . $h($r['PRICE_CHECK_COMMENT']) : '') : '' ?></div>
				<?php endif; ?>
			</div>
		</div>
	<?php endforeach; ?>
</div>
<script>
window.PropertyExchangeTab = window.PropertyExchangeTab || {
	open: function (url) {
		if (window.BX && BX.SidePanel) {
			BX.SidePanel.Instance.open(url, { width: 1000, cacheable: false, allowChangeHistory: false });
		} else {
			window.open(url, '_blank');
		}
	}
};
</script>