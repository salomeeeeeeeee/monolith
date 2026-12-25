<?php
/**
 * აქტიური გრაფიკი (სია 22) და გადახდები (სია 23) გაყიდული დილისთვის: ?dealid=<ID> (After Sales დილზე - მისი გაყიდული დილი).
 * დაფარვა: ContractCancel::scheduleState (გადახდების ჯამი ფარავს გრაფიკს თარიღის მიხედვით).
 */
define('NO_KEEP_STATISTIC', true);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');

global $USER;

if (!is_object($USER) || !$USER->IsAuthorized())
{
	LocalRedirect('/auth/?backurl=' . urlencode($_SERVER['REQUEST_URI']));
}

$h = function ($v) {
	return htmlspecialcharsbx((string)$v);
};

$userId = (int)$USER->GetID();
$dealId = (int)($_GET['dealid'] ?? 0);
$error = '';
if (!class_exists('ContractCancel'))
{
	$error = 'მოდული არ არის ჩართული.';
}
elseif (!ContractCancel::canView($userId, $dealId))
{
	$error = 'ნახვის უფლება არ გაქვთ.';
}
$deal = $error === '' ? ContractCancel::loadDeal($dealId) : null;
if ($error === '' && $deal && (int)$deal['CATEGORY_ID'] === ContractCancel::AS_CATEGORY && ContractCancel::saleIdOf($deal) > 0)
{
	// After Sales დილი -> გაყიდული დილის გრაფიკი
	$dealId = ContractCancel::saleIdOf($deal);
	$deal = ContractCancel::loadDeal($dealId);
}
if ($error === '' && !$deal)
{
	$error = 'დილი ვერ მოიძებნა.';
}
$state = $error === '' ? ContractCancel::scheduleState($dealId) : null;
$pay = $error === '' ? ContractCancel::paymentsInfo($dealId) : null;
$money = function ($v) {
	return ContractCancel::money($v);
};
$statusText = ['paid' => 'გადახდილი', 'partial' => 'ნაწილობრივ', 'unpaid' => 'გადაუხდელი'];
$today = (int)date('Ymd');
?><!DOCTYPE html>
<html lang="ka">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>აქტიური გრაფიკი - დილი #<?= (int)$dealId ?></title>
<link rel="stylesheet" href="<?= ContractCancel::PAGES ?>/assets/style.css?v=3">
</head>
<body>
<div class="wrap">
	<?php if ($error !== ''): ?>
		<div class="alert err"><?= $h($error) ?></div>
	<?php else: ?>
	<h1 style="margin-bottom:4px">აქტიური გრაფიკი</h1>
	<div class="sub" style="margin-bottom:16px">გაყიდული დილი <a href="/crm/deal/details/<?= (int)$dealId ?>/" target="_top">#<?= (int)$dealId ?></a>
		<?= $pay['scheduleType'] !== '' ? ' &middot; ' . $h($pay['scheduleType']) : '' ?></div>

	<div class="stats">
		<div class="stat"><div class="l">გრაფიკის ჯამი</div><div class="n"><?= $money($state['total']) ?></div><div class="d"><?= count($state['rows']) ?> გადახდა</div></div>
		<div class="stat hl"><div class="l">გადახდილი</div><div class="n"><?= $money($pay['paid']) ?></div><div class="d"><?= (int)$pay['paymentsCount'] ?> გადახდა</div></div>
		<div class="stat"><div class="l">დარჩენილი</div><div class="n"><?= $money($state['remaining']) ?></div><div class="d">ვადაგადაცილებული <?= $money($state['overdue']) ?></div></div>
		<div class="stat"><div class="l">გადახდილი თვეები</div><div class="n"><?= (int)$pay['months'] ?></div><div class="d">დაფარული <?= (int)$pay['paidRows'] ?>/<?= count($state['rows']) ?></div></div>
	</div>

	<div class="card">
		<h2>გრაფიკი (სია <?= (int)ContractCancel::SCHEDULE_IBLOCK ?>)</h2>
		<?php if (!$state['rows']): ?>
			<div class="hint">დილზე განვადების გრაფიკი არ არის.</div>
		<?php else: ?>
		<div class="tbl-wrap" style="max-height:none">
			<table class="tbl">
				<thead><tr><th>#</th><th>თარიღი</th><th>გადახდა</th><th class="r">თანხა</th><th class="r">დაფარული</th><th>სტატუსი</th></tr></thead>
				<tbody>
				<?php foreach ($state['rows'] as $i => $r):
					$overdue = $r['status'] !== 'paid' && $r['key'] && $r['key'] <= $today;
					?>
					<tr class="<?= $r['status'] === 'paid' ? 'paid' : '' ?>">
						<td><?= $i + 1 ?></td>
						<td><?= $h($r['date']) ?></td>
						<td><?= $h($r['stage']) ?></td>
						<td class="r"><?= $money($r['amount']) ?></td>
						<td class="r"><?= $r['covered'] > 0.004 ? $money($r['covered']) : '-' ?></td>
						<td><span class="status <?= $r['status'] === 'paid' ? 'rejected' : ($overdue ? 'failed' : ($r['status'] === 'partial' ? 'pending' : '')) ?>"><?= $h($statusText[$r['status']] ?? $r['status']) ?><?= $overdue ? ' (ვადაგადაც.)' : '' ?></span></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php endif; ?>
	</div>

	<div class="card">
		<h2>გადახდები (სია <?= (int)ContractCancel::PAYMENTS_IBLOCK ?>)</h2>
		<?php if (!$state['payments']): ?>
			<div class="hint">გადახდა არ არის.</div>
		<?php else: ?>
		<div class="tbl-wrap" style="max-height:none">
			<table class="tbl">
				<thead><tr><th>#</th><th>თარიღი</th><th class="r">თანხა (USD)</th><th class="r">თანხა (GEL)</th><th>ტიპი</th><th>კომენტარი</th></tr></thead>
				<tbody>
				<?php foreach ($state['payments'] as $i => $p): ?>
					<tr>
						<td><?= $i + 1 ?></td>
						<td><?= $h($p['date']) ?></td>
						<td class="r"><?= $p['refund'] ? '-' : '' ?><?= $money($p['amount']) ?></td>
						<td class="r"><?= $p['gel'] > 0 ? '&#8382;' . number_format($p['gel'], 2, '.', ',') : '-' ?></td>
						<td><?= $p['refund'] ? '<span class="status failed">უკუგატარება</span>' : $h($p['type'] !== '' ? $p['type'] : 'გადახდა') ?></td>
						<td><?= $h($p['comment']) ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php endif; ?>
	</div>
	<?php endif; ?>
</div>
</body>
</html>