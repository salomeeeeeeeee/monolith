<?php
/**
 * ხელშეკრულების გაუქმების მოთხოვნის ნახვა: ?id=<სიის ელემენტი>.
 * მოთხოვნის მომენტის მონაცემები (პროდუქტი, გადახდები, მსგავსი ტიპი), ეტაპები (I/II, ჯარიმა, კომენტარები),
 * გაუქმების შედეგი, ფასის გადამოწმება და სრული ისტორია.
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
$id = (int)($_GET['id'] ?? 0);
$req = class_exists('ContractCancel') ? ContractCancel::getRequest($id) : null;
$error = '';
if (!$req)
{
	$error = 'მოთხოვნა ვერ მოიძებნა.';
}
elseif (!ContractCancel::canView($userId, $req['DEAL_ID']))
{
	$error = 'ნახვის უფლება არ გაქვთ.';
}

$d = $req ? $req['DATA'] : [];
$p = $d['property'] ?? null;
$pay = $d['payments'] ?? null;
$sim = $d['similar'] ?? null;
$applied = $req ? $req['APPLIED'] : [];
$money = function ($v) {
	return ContractCancel::money($v);
};
$area = function ($v) {
	return (float)$v > 0 ? ContractCancel::numStr($v) . ' მ²' : '-';
};
$dash = function ($v) use ($h) {
	$v = trim((string)$v);

	return $v !== '' ? $h($v) : '<span class="hint">-</span>';
};
$dt = function ($v) {
	$v = trim((string)$v);

	return $v !== '' ? ContractCancel::dateOut(substr($v, 0, 10)) . (strlen($v) > 10 ? ' ' . substr($v, 11, 5) : '') : '';
};
$status = $req ? $req['STATUS'] : '';
$statusClass = in_array($status, ContractCancel::PENDING_STATUSES, true) ? 'pending'
	: ($status === ContractCancel::STATUS_DONE ? 'done' : ($status === ContractCancel::STATUS_REJECTED ? 'rejected' : 'failed'));
$taskUrl = $req && $error === '' ? ContractCancel::pendingTaskUrl($req) : '';

// ეტაპების მდგომარეობა
$stage1 = 'idle';
$stage2 = 'idle';
$stageI = 'idle'; // III ეტაპი - ინიციატორის დასტური
$stage3 = 'idle'; // გაუქმება
$stage4 = 'idle'; // ფასის გადამოწმება
$legacy = false;
if ($req)
{
	$s1Done = trim((string)$req['STAGE1_APPROVER']) !== '';
	$s3Done = trim((string)($req['STAGE3_APPROVER'] ?? '')) !== '';
	$rejected = $status === ContractCancel::STATUS_REJECTED;
	$rejectedAt1 = $rejected && !$s1Done;
	$stage1 = $status === ContractCancel::STATUS_STAGE1 ? 'wait' : ($rejectedAt1 ? 'no' : 'ok');
	if ($s1Done)
	{
		$stage2 = $status === ContractCancel::STATUS_STAGE2 ? 'wait' : ($rejected && !$s3Done ? 'no' : 'ok');
	}
	if ($status === ContractCancel::STATUS_STAGE3)
	{
		$stageI = 'wait';
	}
	elseif ($s3Done)
	{
		$stageI = $rejected ? 'no' : 'ok';
	}
	// 2026-12-07-მდე შექმნილი მოთხოვნები III ეტაპის გარეშე დასრულდა
	$legacy = !$s3Done && in_array($status, [ContractCancel::STATUS_DONE, ContractCancel::STATUS_FAILED], true);
	if (in_array($status, [ContractCancel::STATUS_DONE, ContractCancel::STATUS_FAILED], true))
	{
		$stage3 = $status === ContractCancel::STATUS_DONE ? 'ok' : 'no';
	}
	if ($status === ContractCancel::STATUS_DONE)
	{
		$stage4 = $req['PRICE_CHECK'] === ContractCancel::PRICE_OK ? 'ok' : ($req['PRICE_CHECK'] === ContractCancel::PRICE_NO ? 'no' : 'wait');
	}
}
// ერთი დასტური (I/II/III ეტაპის ველები ცარიელია) - ძველი 3-ეტაპიანი მოთხოვნები ძველებურად
$single = $req && trim((string)$req['STAGE1_APPROVER']) === '' && trim((string)($req['STAGE3_APPROVER'] ?? '')) === '';
$stageD = 'idle';
if ($req && $single)
{
	$stageD = $status === ContractCancel::STATUS_STAGE1 ? 'wait'
		: ($status === ContractCancel::STATUS_REJECTED ? 'no' : (trim((string)$req['APPROVER']) !== '' ? 'ok' : 'idle'));
}
$mark = ['ok' => '&#10003;', 'no' => '&#10005;', 'wait' => '&#8230;', 'idle' => '&middot;'];
$icon = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9.5 12.5l5 5M14.5 12.5l-5 5"/></svg>';
?><!DOCTYPE html>
<html lang="ka">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ხელშეკრულების გაუქმება #<?= (int)$id ?></title>
<link rel="stylesheet" href="/custom/contractcancel/assets/style.css?v=2">
</head>
<body>
<div class="wrap">
	<?php if ($error !== ''): ?>
		<div class="alert err"><?= $h($error) ?></div>
	<?php else: ?>
	<div class="hero">
		<div class="hero-ic"><?= $icon ?></div>
		<div>
			<h1>ხელშეკრულების გაუქმება #<?= (int)$req['ID'] ?> <span class="status <?= $statusClass ?>" style="vertical-align:middle"><?= $h($status) ?></span></h1>
			<div class="sub">
				<b><?= $h(($d['client'] ?? '') !== '' ? $d['client'] : 'კლიენტი') ?></b> &middot; <?= $h($req['PROPERTY']) ?> &middot;
				გაყიდული დილი <a href="/crm/deal/details/<?= (int)$req['DEAL_ID'] ?>/" target="_top">#<?= (int)$req['DEAL_ID'] ?></a>
				<?php if ($req['AS_DEAL_ID']): ?>&middot; After Sales <a href="/crm/deal/details/<?= (int)$req['AS_DEAL_ID'] ?>/" target="_top">#<?= (int)$req['AS_DEAL_ID'] ?></a><?php endif; ?>
			</div>
		</div>
	</div>

	<?php if ($taskUrl): ?>
		<div class="alert warn">ელოდება დასტურს: <a href="<?= $h($taskUrl) ?>" target="_top">დავალების გახსნა</a></div>
	<?php endif; ?>

	<div class="card">
		<h2>მოთხოვნა</h2>
		<div class="kv">
			<div class="k">გაუქმების მიზეზი</div><div class="v pre"><b><?= $h($req['REASON']) ?></b></div>
			<div class="k">კლიენტის კომენტარი / მოთხოვნის აღწერა</div><div class="v pre"><?= $dash($req['CLIENT_COMMENT']) ?></div>
			<div class="k">ჯარიმა</div><div class="v" style="color:<?= ContractCancel::PENALTY_COLOR ?>;font-weight:700"><?= $h(ContractCancel::penaltyText($req['PENALTY'], ContractCancel::penaltyPercent($req))) ?></div>
			<div class="k">მოთხოვნის თარიღი</div><div class="v"><?= $h($dt($req['REQUEST_DATE'])) ?></div>
			<div class="k">ინიციატორი</div><div class="v"><?= $h(ContractCancel::userName($req['INITIATOR'])) ?></div>
		</div>
	</div>

	<div class="card">
		<h2>დადასტურება და გაუქმება</h2>
		<div class="flow">
			<?php if ($single): ?>
			<div class="st <?= $stageD ?>"><span class="i"><?= $mark[$stageD] ?></span><div>
				<div class="t">დადასტურება<?= in_array($stageD, ['ok', 'no'], true) ? ': ' . $h(ContractCancel::userName($req['APPROVER'])) . ' - ' . $h($dt($req['DECISION_DATE'])) . ($stageD === 'no' ? ' (უარყო)' : '') : '' ?></div>
				<?php if (in_array($stageD, ['ok', 'no'], true)): ?>
					<?php if ($req['DECISION_COMMENT'] !== ''): ?><div class="m pre">კომენტარი: <?= $h($req['DECISION_COMMENT']) ?></div><?php endif; ?>
				<?php else: ?>
					<div class="m"><?= $h(ContractCancel::usersText(ContractCancel::APPROVERS_1)) ?></div>
				<?php endif; ?>
			</div></div>
			<?php else: ?>
			<div class="st <?= $stage1 ?>"><span class="i"><?= $mark[$stage1] ?></span><div>
				<div class="t">I ეტაპი<?= trim((string)$req['STAGE1_APPROVER']) !== '' ? ': ' . $h(ContractCancel::userName($req['STAGE1_APPROVER'])) . ' - ' . $h($dt($req['STAGE1_DATE'])) : '' ?></div>
				<?php if ($req['STAGE1_COMMENT'] !== ''): ?><div class="m pre">კომენტარი: <?= $h($req['STAGE1_COMMENT']) ?></div><?php endif; ?>
			</div></div>
			<div class="st <?= $stage2 ?>"><span class="i"><?= $mark[$stage2] ?></span><div>
				<div class="t">II ეტაპი<?= in_array($stage2, ['ok', 'no'], true) ? ': ' . $h(ContractCancel::userName($req['APPROVER'])) . ' - ' . $h($dt($req['DECISION_DATE'])) : '' ?></div>
			</div></div>
			<div class="st <?= $stageI ?>"><span class="i"><?= $mark[$stageI] ?></span><div>
				<div class="t">III ეტაპი<?= in_array($stageI, ['ok', 'no'], true) ? ': ' . $h(ContractCancel::userName($req['STAGE3_APPROVER'])) . ' - ' . $h($dt($req['STAGE3_DATE'])) : '' ?></div>
			</div></div>
			<?php endif; ?>
			<div class="st <?= $stage3 ?>"><span class="i"><?= $mark[$stage3] ?></span><div>
				<div class="t">გაუქმება<?= $req['CANCEL_DATE'] !== '' ? ' - ' . $h($dt($req['CANCEL_DATE'])) : '' ?></div>
				<?php if ($applied): ?>
					<div class="m"><?= $h(ContractCancel::appliedText($applied)) ?></div>
				<?php elseif ($status === ContractCancel::STATUS_FAILED): ?>
					<div class="m" style="color:var(--red)">დადასტურდა, მაგრამ გაუქმება ვერ შესრულდა - იხ. ისტორია.</div>
				<?php endif; ?>
			</div></div>
		</div>
	</div>

	<?php if ($p): ?>
	<div class="card">
		<h2>პროდუქტის ინფორმაცია <span class="note">მოთხოვნის მომენტში (<?= $h($d['at'] ?? '') ?>)</span></h2>
		<div class="kv">
			<div class="k">პროდუქტის ტიპი</div><div class="v"><b><?= $dash($p['productType'] ?? '') ?></b></div>
			<div class="k">ბლოკი</div><div class="v"><b><?= $dash($p['block']) ?></b></div>
			<div class="k">სართული</div><div class="v"><b><?= $dash($p['floor']) ?></b></div>
			<div class="k">უძრავი ქონების ნომერი</div><div class="v"><b><?= $dash($p['number']) ?></b><?= ($p['type'] ?? '') !== '' ? ' &middot; ტიპი <b>' . $h($p['type']) . '</b>' : '' ?></div>
			<div class="k">ფართი</div><div class="v"><?= $h(ContractCancel::areaText($p)) ?></div>
			<div class="k">ხელშეკრულების ფასი</div><div class="v"><b><?= $money($p['contractPrice']) ?></b><?= $p['kvmPrice'] > 0 ? ' &middot; კვ.მ ' . $money($p['kvmPrice']) : '' ?></div>
			<div class="k">ხელშეკრულების თარიღი</div><div class="v"><?= $dash($p['contractDate']) ?></div>
		</div>
	</div>
	<?php endif; ?>

	<?php if ($pay): ?>
	<div class="card">
		<h2>გადახდები <span class="note"><a href="<?= $h(ContractCancel::scheduleUrl($req['DEAL_ID'])) ?>" data-slider="1">გრაფიკის ნახვა &rarr;</a></span></h2>
		<div class="stats">
			<div class="stat hl"><div class="l">გადახდილი ჯამურად</div><div class="n"><?= $money($pay['paid']) ?></div></div>
			<div class="stat"><div class="l">გადახდილი ძირი</div><div class="n"><?= $money($pay['paidPrincipal']) ?></div></div>
			<div class="stat"><div class="l">გადახდილი პროცენტი</div><div class="n"><?= $money($pay['paidInterest']) ?></div></div>
			<div class="stat"><div class="l">გადახდილი თვეები</div><div class="n"><?= (int)$pay['months'] ?></div></div>
		</div>
		<div class="kv">
			<?php if ($pay['hasSchedule']): ?>
				<div class="k">გრაფიკის ჯამი / დარჩენილი</div><div class="v"><?= $money($pay['total']) ?> / <?= $money($pay['remaining']) ?></div>
				<div class="k">დაფარული გადახდები</div><div class="v"><?= (int)$pay['paidRows'] ?> / <?= (int)$pay['rowsCount'] ?></div>
			<?php endif; ?>
			<div class="k">რესტრუქტურიზაცია</div><div class="v"><?= $pay['restructurings'] > 0 ? (int)$pay['restructurings'] . '-ჯერ' : 'არა' ?></div>
		</div>
	</div>
	<?php endif; ?>

	<?php if ($sim): ?>
	<div class="card">
		<h2>მსგავსი ტიპის პროდუქტი <span class="note"><?= $h($sim['label']) ?></span></h2>
		<?php $contractKvm = $p ? $p['kvmPrice'] : 0; include __DIR__ . '/_similar.php'; ?>
	</div>
	<?php endif; ?>

	<div class="card">
		<h2>ისტორია</h2>
		<ul class="hist">
			<?php foreach ($req['HISTORY'] as $e): ?>
				<li><div class="t"><?= $h($e['t'] ?? '') ?> - <?= $h($e['n'] ?? '') ?></div>
					<div><?= $h($e['a'] ?? '') ?></div>
					<?php if (($e['c'] ?? '') !== ''): ?><div class="c"><?= $h($e['c']) ?></div><?php endif; ?></li>
			<?php endforeach; ?>
		</ul>
	</div>
	<?php endif; ?>
</div>
<script>
document.addEventListener('click', function (e) {
	var a = e.target.closest ? e.target.closest('a[data-slider]') : null;
	if (!a) return;
	e.preventDefault();
	var sp = null;
	try { sp = window.top && window.top.BX && window.top.BX.SidePanel ? window.top.BX.SidePanel.Instance : null; } catch (err) {}
	if (sp) {
		sp.open(a.getAttribute('href'), { width: 1000, cacheable: false, allowChangeHistory: false });
	} else {
		window.open(a.getAttribute('href'), '_blank');
	}
});
</script>
</body>
</html>