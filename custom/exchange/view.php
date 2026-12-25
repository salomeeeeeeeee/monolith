<?php
/**
 * გადაცვლის მოთხოვნის ნახვა: ?id=<სიის ელემენტი>.
 * არსებული და ახალი ქონება, პირობები, გადახდილი, მოგება/წაგება (ჩასათვლელი თანხით I ეტაპის შემდეგ),
 * ეტაპები, გადაცვლის შედეგი, დოკუმენტები და სრული ისტორია.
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
$ready = class_exists('PropertyExchange') && class_exists('ContractCancel');
$req = $ready ? PropertyExchange::getRequest($id) : null;
$error = '';
if (!$req)
{
	$error = 'მოთხოვნა ვერ მოიძებნა.';
}
elseif (!PropertyExchange::canView($userId, $req['DEAL_ID']))
{
	$error = 'ნახვის უფლება არ გაქვთ.';
}

$d = $req ? $req['DATA'] : [];
$old = $d['old'] ?? ($d['property'] ?? null);
$new = $d['new'] ?? null;
$pay = $d['payments'] ?? null;
$terms = $d['terms'] ?? null;
// I ეტაპის შემდეგ - გამოთვლა ჩასათვლელი თანხით
$calc = $req && !empty($req['CALC']['calc']) ? $req['CALC']['calc'] : ($d['calc'] ?? null);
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

	if ($v === '')
	{
		return '';
	}
	// საიტის ფორმატი (am/pm-ით) -> d/m/Y H:i
	$ts = MakeTimeStamp($v);

	return $ts ? date(strlen($v) > 10 ? 'd/m/Y H:i' : 'd/m/Y', $ts) : $v;
};
$cls = function ($v) {
	return (float)$v > 0.004 ? 'plus' : ((float)$v < -0.004 ? 'minus' : '');
};
$status = $req ? $req['STATUS'] : '';
$taskUrl = $req && $error === '' ? PropertyExchange::pendingTaskUrl($req) : '';

// ეტაპები
$st = ['s1' => 'idle', 's2' => 'idle', 'ex' => 'idle', 'pc' => 'idle'];
if ($req)
{
	$s1Done = trim((string)$req['STAGE1_APPROVER']) !== '';
	$st['s1'] = $status === PropertyExchange::STATUS_STAGE1 ? 'wait' : ($s1Done ? 'ok' : 'no');
	if ($s1Done)
	{
		$st['s2'] = $status === PropertyExchange::STATUS_STAGE2 ? 'wait' : ($status === PropertyExchange::STATUS_REJECTED ? 'no' : 'ok');
	}
	if (in_array($status, [PropertyExchange::STATUS_DONE, PropertyExchange::STATUS_FAILED], true))
	{
		$st['ex'] = $status === PropertyExchange::STATUS_DONE ? 'ok' : 'no';
	}
	if ($status === PropertyExchange::STATUS_DONE && $req['PRICE_CHECK'] !== '')
	{
		$st['pc'] = $req['PRICE_CHECK'] === PropertyExchange::PRICE_OK ? 'ok' : ($req['PRICE_CHECK'] === PropertyExchange::PRICE_NO ? 'no' : 'wait');
	}
}
$showPriceCheck = $req && !($status === PropertyExchange::STATUS_DONE && $req['PRICE_CHECK'] === '')
	&& !in_array($status, [PropertyExchange::STATUS_REJECTED, PropertyExchange::STATUS_FAILED], true);
$mark = ['ok' => '&#10003;', 'no' => '&#10005;', 'wait' => '&#8230;', 'idle' => '&middot;'];
$icon = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8h13l-3.5-3.5M20 16H7l3.5 3.5"/></svg>';
$fileList = function ($files) use ($h) {
	if (!$files)
	{
		return '<span class="hint">-</span>';
	}
	$out = '<ul class="files">';
	foreach ($files as $f)
	{
		$out .= '<li><a href="' . $h($f['url']) . '" target="_blank">&#128206; ' . $h($f['name']) . '</a> <span class="hint">' . $h(CFile::FormatSize($f['size'])) . '</span></li>';
	}

	return $out . '</ul>';
};
?><!DOCTYPE html>
<html lang="ka">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>გადაცვლა #<?= (int)$id ?></title>
<link rel="stylesheet" href="/custom/exchange/assets/style.css?v=3">
</head>
<body>
<div class="wrap">
	<?php if ($error !== ''): ?>
		<div class="alert err"><?= $h($error) ?></div>
	<?php else: ?>
	<div class="hero">
		<div class="hero-ic"><?= $icon ?></div>
		<div>
			<h1>გადაცვლა #<?= (int)$req['ID'] ?> <span class="status <?= PropertyExchange::statusClass($status) ?>" style="vertical-align:middle"><?= $h($status) ?></span></h1>
			<div class="sub">
				<b><?= $h(($d['client'] ?? '') !== '' ? $d['client'] : 'კლიენტი') ?></b> &middot;
				გაყიდული დილი <a href="/crm/deal/details/<?= (int)$req['DEAL_ID'] ?>/" target="_top">#<?= (int)$req['DEAL_ID'] ?></a>
				<?php if ($req['AS_DEAL_ID']): ?>&middot; After Sales <a href="/crm/deal/details/<?= (int)$req['AS_DEAL_ID'] ?>/" target="_top">#<?= (int)$req['AS_DEAL_ID'] ?></a><?php endif; ?>
			</div>
		</div>
	</div>

	<?php if ($taskUrl): ?>
		<div class="alert warn">ელოდება დასტურს: <a href="<?= $h($taskUrl) ?>" target="_top">დავალების გახსნა</a></div>
	<?php endif; ?>
	<?php if ($status === PropertyExchange::STATUS_DONE): ?>
		<div class="alert ok">გადაცვლა შესრულდა იმავე დილზე <a href="/crm/deal/details/<?= (int)$req['DEAL_ID'] ?>/" target="_top"><b>#<?= (int)$req['DEAL_ID'] ?></b></a>
			- შემდეგი ნაბიჯი: ახალი გრაფიკი (კალკულატორი) და ხელშეკრულების განახლება.</div>
	<?php endif; ?>

	<?php if ($calc && $new): ?>
		<div class="card">
			<h2>მოგება / წაგება <span class="note"><?= !empty($calc['creditKnown']) ? 'ჩასათვლელი თანხით (I ეტაპის გადაწყვეტილება)' : 'მოთხოვნისას (სრული ჩათვლით)' ?></span></h2>
			<div class="verdict <?= $h($calc['verdict']) ?>">
				<span class="badge"><?= $h($calc['verdictLabel']) ?></span>
				<span><?= $h($req['OLD_PROPERTY']) ?> &rarr; <?= $h($req['NEW_PROPERTY']) ?></span>
				<span class="amt"><?= $h(PropertyExchange::signedMoney($calc['result'])) ?></span>
			</div>
			<div class="tbl-wrap" style="max-height:none">
				<table class="tbl cmp">
					<thead><tr><th></th><th class="r">არსებული</th><th class="r">ახალი</th><th class="r">სხვაობა</th></tr></thead>
					<tbody>
						<tr><td>საერთო ფართი</td><td class="r"><?= $area($calc['oldArea']) ?></td><td class="r"><?= $area($calc['newArea']) ?></td><td class="r <?= $cls($calc['areaDiff']) ?>"><?= $h(PropertyExchange::signedNum($calc['areaDiff'])) ?> მ²</td></tr>
						<tr><td>ხელშეკრულების / ახალი ფასი</td><td class="r"><?= $money($calc['oldPrice']) ?></td><td class="r"><?= $money($calc['newPrice']) ?></td><td class="r <?= $cls($calc['priceDiff']) ?>"><?= $h(PropertyExchange::signedMoney($calc['priceDiff'])) ?></td></tr>
						<tr><td>კვ.მ ფასი</td><td class="r"><?= $money($calc['oldKvm']) ?></td><td class="r"><?= $money($calc['newKvm']) ?></td><td class="r <?= $cls($calc['kvmDiff']) ?>"><?= $h(PropertyExchange::signedMoney($calc['kvmDiff'])) ?></td></tr>
						<tr><td>მიმდინარე / საწყისი ფასი</td><td class="r"><?= $calc['oldCurrent'] > 0 ? $money($calc['oldCurrent']) : '-' ?></td><td class="r"><?= $calc['newList'] > 0 ? $money($calc['newList']) : '-' ?></td><td></td></tr>
					</tbody>
				</table>
			</div>
			<div class="stats" style="margin-top:12px">
				<div class="stat"><div class="l">ძველი პროდუქტის გადაფასება</div><div class="n <?= $cls($calc['appreciation']) ?>"><?= $h(PropertyExchange::signedMoney($calc['appreciation'])) ?></div></div>
				<div class="stat"><div class="l">ახალი პროდუქტი საწყის ფასთან</div><div class="n <?= $cls($calc['newDiscount']) ?>"><?= $h(PropertyExchange::signedMoney($calc['newDiscount'])) ?></div></div>
				<div class="stat"><div class="l">შეკავებული (ჯარიმა)</div><div class="n <?= $cls($calc['retained']) ?>"><?= $h(PropertyExchange::signedMoney($calc['retained'])) ?></div></div>
				<div class="stat hl"><div class="l">ახალ ქონებაზე დარჩენილი</div><div class="n"><?= $money($calc['clientPays']) ?></div><div class="d">ახალი ფასი - ჩათვლილი</div></div>
			</div>
			<ul class="calc-lines"><?php foreach ($calc['lines'] as $line): ?><li><?= $h($line) ?></li><?php endforeach; ?></ul>
		</div>
	<?php endif; ?>

	<div class="card">
		<h2>მოთხოვნა</h2>
		<div class="kv">
			<?php if ($req['REASON'] !== ''): ?><div class="k">გადაცვლის მიზეზი</div><div class="v pre"><b><?= $h($req['REASON']) ?></b></div><?php endif; ?>
			<?php if ($req['COMMENT'] !== ''): ?><div class="k">კომენტარი</div><div class="v pre"><?= $h($req['COMMENT']) ?></div><?php endif; ?>
			<div class="k">შესაბამისი დოკუმენტები</div><div class="v"><?= $fileList(PropertyExchange::files($req)) ?></div>
			<?php if ($req['REQUEST_DATE'] !== ''): ?>
				<div class="k">მოთხოვნის თარიღი</div><div class="v"><?= $h($dt($req['REQUEST_DATE'])) ?></div>
				<div class="k">ინიციატორი</div><div class="v"><?= $h(PropertyExchange::userName($req['INITIATOR'])) ?></div>
			<?php endif; ?>
		</div>
	</div>

	<?php if ($old): ?>
	<div class="card">
		<h2>არსებული ქონება <span class="note">მოთხოვნის მომენტში</span></h2>
		<div class="kv">
			<div class="k">ქონება</div><div class="v"><b><?= $h(ContractCancel::propertyText($old)) ?></b></div>
			<div class="k">ფართი</div><div class="v"><?= $h(ContractCancel::areaText($old)) ?></div>
			<div class="k">ხელშეკრულების ფასი</div><div class="v"><b><?= $money($old['contractPrice']) ?></b><?= $old['kvmPrice'] > 0 ? ' &middot; კვ.მ ' . $money($old['kvmPrice']) : '' ?></div>
			<div class="k">ხელშეკრულების თარიღი</div><div class="v"><?= $dash($old['contractDate'] ?? '') ?></div>
			<?php if ($req['CURRENT_TERMS'] !== ''): ?><div class="k">არსებული გაყიდვის პირობები</div><div class="v"><?= $h($req['CURRENT_TERMS']) ?></div><?php endif; ?>
		</div>
	</div>
	<?php endif; ?>

	<?php if ($new): ?>
	<div class="card">
		<h2>ახალი ქონება</h2>
		<div class="kv">
			<div class="k">ქონება</div><div class="v"><b><?= $h(ContractCancel::propertyText($new)) ?></b></div>
			<div class="k">ფართი</div><div class="v"><?= $h(ContractCancel::areaText($new)) ?></div>
			<div class="k">ახალი ფასი</div><div class="v"><b><?= $money($req['NEW_PRICE']) ?></b><?= (float)$req['NEW_LIST_PRICE'] > 0 ? ' &middot; საწყისი ფასი ' . $money($req['NEW_LIST_PRICE']) : '' ?></div>
			<div class="k">ახალი გაყიდვის პირობა</div><div class="v pre"><?= $dash($req['NEW_TERMS']) ?></div>
		</div>
	</div>
	<?php endif; ?>

	<?php if ($pay): ?>
	<div class="card">
		<h2>გადახდილი და ჩასათვლელი</h2>
		<div class="stats">
			<div class="stat"><div class="l">გადახდილი ჯამურად (მოთხოვნისას)</div><div class="n"><?= $money($pay['paid']) ?></div><div class="d"><?= (int)$pay['months'] ?> თვე</div></div>
			<div class="stat"><div class="l">ძირი</div><div class="n"><?= $money($pay['paidPrincipal']) ?></div></div>
			<div class="stat"><div class="l">პროცენტი</div><div class="n"><?= $money($pay['paidInterest']) ?></div></div>
			<div class="stat hl"><div class="l">ჩაითვლება</div>
				<div class="n"><?= trim((string)$req['CREDIT_TYPE']) !== '' ? $money($req['CREDIT_AMOUNT']) : '<span class="hint">I ეტაპზე</span>' ?></div>
				<div class="d"><?= $h($req['CREDIT_TYPE']) ?><?= (float)$req['RETAINED'] > 0.004 ? ', შეკავებული ' . $money($req['RETAINED']) : '' ?></div></div>
		</div>
	</div>
	<?php endif; ?>

	<div class="card">
		<h2>ეტაპები</h2>
		<div class="flow">
			<div class="st <?= $st['s1'] ?>"><span class="i"><?= $mark[$st['s1']] ?></span><div><div class="t">I ეტაპი: <?= $h(ContractCancel::usersText(PropertyExchange::APPROVERS_1)) ?></div>
				<div class="m"><?php if (trim((string)$req['STAGE1_APPROVER']) !== ''): ?>
					<?= $h(PropertyExchange::userName($req['STAGE1_APPROVER'])) ?>, <?= $h($dt($req['STAGE1_DATE'])) ?> - ჩაითვლება <b><?= $money($req['CREDIT_AMOUNT']) ?></b> (<?= $h($req['CREDIT_TYPE']) ?>)<?= $req['STAGE1_COMMENT'] !== '' ? '<br>' . $h($req['STAGE1_COMMENT']) : '' ?>
				<?php elseif ($st['s1'] === 'no' && trim((string)$req['APPROVER']) !== ''): ?>
					უარყო <?= $h(PropertyExchange::userName($req['APPROVER'])) ?>, <?= $h($dt($req['DECISION_DATE'])) ?><?= $req['DECISION_COMMENT'] !== '' ? '<br>' . $h($req['DECISION_COMMENT']) : '' ?>
				<?php else: ?>ჩასათვლელი თანხა (სრული / ძირი / პროცენტი / სხვა)<?php endif; ?></div></div></div>
			<div class="st <?= $st['s2'] ?>"><span class="i"><?= $mark[$st['s2']] ?></span><div><div class="t">II ეტაპი: <?= $h(ContractCancel::usersText(PropertyExchange::APPROVERS_2)) ?></div>
				<div class="m"><?php if ($st['s2'] !== 'idle' && $st['s2'] !== 'wait' && trim((string)$req['APPROVER']) !== ''): ?>
					<?= $st['s2'] === 'no' ? 'უარყო' : 'დაადასტურა' ?> <?= $h(PropertyExchange::userName($req['APPROVER'])) ?>, <?= $h($dt($req['DECISION_DATE'])) ?><?= $req['DECISION_COMMENT'] !== '' ? '<br>' . $h($req['DECISION_COMMENT']) : '' ?>
				<?php else: ?>საბოლოო დასტური<?php endif; ?></div></div></div>
			<div class="st <?= $st['ex'] ?>"><span class="i"><?= $mark[$st['ex']] ?></span><div><div class="t">გადაცვლა</div>
				<div class="m"><?= $applied ? $h($dt($req['EXCHANGE_DATE'])) . ': ' . $h(PropertyExchange::appliedText($applied)) : 'იმავე დილზე პროდუქტი იცვლება ახალით, ძველი პროდუქტი - NFS, ახალი - გაყიდული' ?></div></div></div>
			<?php if ($showPriceCheck): ?>
			<div class="st <?= $st['pc'] ?>"><span class="i"><?= $mark[$st['pc']] ?></span><div><div class="t">ახალი ფასის გადამოწმება (ძველი პროდუქტი)<?= $req['PRICE_CHECK'] !== '' ? ': ' . $h($req['PRICE_CHECK']) : '' ?></div>
				<div class="m"><?php if (trim((string)$req['PRICE_CHECK_USER']) !== ''): ?>
					<?= $h(PropertyExchange::userName($req['PRICE_CHECK_USER'])) ?>, <?= $h($dt($req['PRICE_CHECK_DATE'])) ?><?= $req['PRICE_CHECK_COMMENT'] !== '' ? '<br>' . $h($req['PRICE_CHECK_COMMENT']) : '' ?>
				<?php else: ?><?= $h(ContractCancel::usersText(PropertyExchange::PRICE_CHECKERS)) ?><?php endif; ?></div></div></div>
			<?php endif; ?>
		</div>
	</div>

	<?php if ($req['HISTORY']): ?>
	<div class="card">
		<h2>ისტორია</h2>
		<ul class="hist">
			<?php foreach ($req['HISTORY'] as $e): ?>
				<li><div class="t"><?= $h($e['t']) ?> - <?= $h($e['n']) ?></div><div><?= $h($e['a']) ?></div><?php if (($e['c'] ?? '') !== ''): ?><div class="c"><?= $h($e['c']) ?></div><?php endif; ?></li>
			<?php endforeach; ?>
		</ul>
	</div>
	<?php endif; ?>
	<?php endif; ?>
</div>
</body>
</html>