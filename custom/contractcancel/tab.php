<?php
/**
 * დილის ბარათის ტაბი „ხელშეკრულების გაუქმება" (crm.entity.details loader, HTML ფრაგმენტი).
 * ?dealid=<ID> (გაყიდული ან After Sale დილი). ტაბი ემატება ContractCancel::filterDetailTabs-ით.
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
if (!class_exists('ContractCancel') || !$userId || !ContractCancel::canView($userId, $dealId))
{
	echo '<div style="padding:20px;color:#c0392b">ნახვის უფლება არ გაქვთ.</div>';
	die();
}

$deal = ContractCancel::loadDeal($dealId);
$isAs = $deal && (int)$deal['CATEGORY_ID'] === ContractCancel::AS_CATEGORY;
$items = $deal ? ContractCancel::getDealRequests($isAs ? 0 : $dealId, $isAs ? $dealId : 0) : [];
$dt = function ($v) {
	$v = trim((string)$v);

	return $v !== '' ? ContractCancel::dateOut(substr($v, 0, 10)) . (strlen($v) > 10 ? ' ' . substr($v, 11, 5) : '') : '';
};
$cls = function ($status) {
	if (in_array($status, ContractCancel::PENDING_STATUSES, true))
	{
		return 'pending';
	}

	return $status === ContractCancel::STATUS_DONE ? 'done' : ($status === ContractCancel::STATUS_REJECTED ? 'rejected' : 'failed');
};
?>
<div id="ccTab" style="padding:16px 20px">
<style>
#ccTab { font: 14px/1.45 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Noto Sans Georgian", sans-serif; color: #1f2a37; }
#ccTab h3 { margin: 0 0 14px; font-size: 17px; }
#ccTab .cc-card { background: #fff; border: 1px solid #e3e8ee; border-radius: 12px; padding: 14px 16px; margin-bottom: 12px; }
#ccTab .cc-top { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 8px; color: #6b7785; font-size: 12px; }
#ccTab .cc-top b { color: #1f2a37; font-size: 14px; }
#ccTab .cc-link { margin-left: auto; color: #2f6fdb; cursor: pointer; font-size: 13px; }
#ccTab .cc-st { display: inline-block; padding: 2px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; background: #eef1f5; color: #6b7785; }
#ccTab .cc-st.pending { background: #fdf3e1; color: #b7700b; }
#ccTab .cc-st.done { background: #fdecea; color: #c0392b; }
#ccTab .cc-st.rejected { background: #e8f5ee; color: #2d6a4f; }
#ccTab .cc-st.failed { background: #fdecea; color: #c0392b; }
#ccTab .cc-grid { display: grid; grid-template-columns: 190px 1fr; gap: 4px 12px; font-size: 13px; }
#ccTab .cc-grid .k { color: #6b7785; }
#ccTab .cc-grid .v { white-space: pre-wrap; word-break: break-word; }
</style>
	<h3>ხელშეკრულების გაუქმება</h3>
	<?php if (!$items): ?><div style="color:#6b7785">გაუქმების მოთხოვნა არ ყოფილა.</div><?php endif; ?>
	<?php foreach ($items as $r):
		$pay = $r['DATA']['payments'] ?? null;
		?>
		<div class="cc-card">
			<div class="cc-top">
				<span class="cc-st <?= $cls($r['STATUS']) ?>"><?= $h($r['STATUS']) ?></span>
				<b>#<?= (int)$r['ID'] ?> &middot; <?= $h($r['PROPERTY']) ?></b>
				<span><?= $h($dt($r['REQUEST_DATE'])) ?> - <?= $h(ContractCancel::userName($r['INITIATOR'])) ?></span>
				<a class="cc-link" onclick="window.ContractCancelTab.open('/custom/contractcancel/view.php?id=<?= (int)$r['ID'] ?>')">დეტალურად</a>
			</div>
			<div class="cc-grid">
				<div class="k">გაუქმების მიზეზი</div><div class="v"><?= $h($r['REASON']) ?></div>
				<div class="k">ჯარიმა</div><div class="v"><b style="color:<?= ContractCancel::PENALTY_COLOR ?>"><?= $h(ContractCancel::penaltyText($r['PENALTY'], ContractCancel::penaltyPercent($r))) ?></b></div>
				<div class="k">ხელშეკრულების ფასი</div><div class="v"><?= $h(ContractCancel::money($r['CONTRACT_PRICE'])) ?></div>
				<?php if ($pay): ?><div class="k">გადახდილი</div><div class="v"><?= $h(ContractCancel::paidText($pay)) ?></div><?php endif; ?>
				<?php if (trim((string)$r['STAGE1_APPROVER']) !== ''): ?>
					<div class="k">I ეტაპი</div><div class="v"><?= $h(ContractCancel::userName($r['STAGE1_APPROVER'])) ?> <?= $r['STAGE1_COMMENT'] !== '' ? "\n" . $h($r['STAGE1_COMMENT']) : '' ?></div>
				<?php endif; ?>
				<?php
				$s3 = trim((string)($r['STAGE3_APPROVER'] ?? '')) !== '';
				$rejected = $r['STATUS'] === ContractCancel::STATUS_REJECTED;
				?>
				<?php if (trim((string)$r['APPROVER']) !== ''): ?>
					<div class="k"><?= $rejected && !$s3 ? 'უარყო' : (trim((string)$r['STAGE1_APPROVER']) === '' ? 'დაადასტურა' : 'II ეტაპი') ?></div><div class="v"><?= $h(ContractCancel::userName($r['APPROVER'])) ?> - <?= $h($dt($r['DECISION_DATE'])) ?><?= $r['DECISION_COMMENT'] !== '' ? "\n" . $h($r['DECISION_COMMENT']) : '' ?></div>
				<?php endif; ?>
				<?php if ($s3): ?>
					<div class="k"><?= $rejected ? 'უარყო (III ეტაპი)' : 'III ეტაპი (ინიციატორი)' ?></div><div class="v"><?= $h(ContractCancel::userName($r['STAGE3_APPROVER'])) ?> - <?= $h($dt($r['STAGE3_DATE'])) ?><?= ($r['STAGE3_COMMENT'] ?? '') !== '' ? "\n" . $h($r['STAGE3_COMMENT']) : '' ?></div>
				<?php endif; ?>
				<?php if ($r['APPLIED']): ?>
					<div class="k">გაუქმდა</div><div class="v"><?= $h($dt($r['CANCEL_DATE'])) ?>: <?= $h(ContractCancel::appliedText($r['APPLIED'])) ?></div>
				<?php endif; ?>
				<?php if ($r['PRICE_CHECK'] !== ''): ?>
					<div class="k">ფასის გადამოწმება</div><div class="v"><?= $h($r['PRICE_CHECK']) ?><?= trim((string)$r['PRICE_CHECK_USER']) !== '' ? ' - ' . $h(ContractCancel::userName($r['PRICE_CHECK_USER'])) . ($r['PRICE_CHECK_COMMENT'] !== '' ? "\n" . $h($r['PRICE_CHECK_COMMENT']) : '') : '' ?></div>
				<?php endif; ?>
			</div>
		</div>
	<?php endforeach; ?>
</div>
<script>
window.ContractCancelTab = window.ContractCancelTab || {
	open: function (url) {
		if (window.BX && BX.SidePanel) {
			BX.SidePanel.Instance.open(url, { width: 1000, cacheable: false, allowChangeHistory: false });
		} else {
			window.open(url, '_blank');
		}
	}
};
</script>