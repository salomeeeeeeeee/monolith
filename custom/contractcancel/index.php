<?php
/**
 * ხელშეკრულების გაუქმება (სლაიდერი, ტულბარის ღილაკიდან).
 * ?dealid=<ID> - After Sales დილი (კატ. 2), ან გაყიდული (WON).
 * ავტომატურად: პროდუქტის ინფორმაცია, აქტიური გრაფიკი და გადახდები.
 * ხელით: გაუქმების მიზეზი, კლიენტის კომენტარი / მოთხოვნის აღწერა. მოთხოვნის თარიღი - დღევანდელი.
 * 3 ეტაპი: 1) მოთხოვნა (api.php save_draft) 2) დოკუმენტის გენერაცია და ჩამოტვირთვა (docgen.php)
 *          3) ხელმოწერილი დოკუმენტის ატვირთვა -> BP (api.php submit_signed, პარამეტრი ContractCancel::BP_DOC_PARAM).
 * მდგომარეობა ინახება „მომზადების" ჩანაწერში: ხელახლა გახსნისას იხსნება შესაბამისი ეტაპი; დოკუმენტის შემდეგ ეტაპი 1 დაბლოკილია.
 * ლოგიკა: local/php_interface/contract_cancel.php.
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
$ready = class_exists('ContractCancel');
$ctx = $ready ? ContractCancel::context($dealId, true) : null;
$error = $ready ? ContractCancel::createError($ctx, $userId) : 'ხელშეკრულების გაუქმების მოდული არ არის ჩართული.';
$pendingId = $ready && $ctx['saleId'] ? ContractCancel::pendingRequestId($ctx['saleId']) : 0;
$canSee = $ready && $ctx['saleId'] && (ContractCancel::canCreate($userId, $ctx) || ContractCancel::canView($userId, $ctx['saleId']));
$history = $canSee ? ContractCancel::getDealRequests($ctx['saleId'], $ctx['asId']) : [];
$snap = $error === '' ? ContractCancel::snapshot($ctx) : null;
$flow = $error === '' ? ContractCancel::flowState($ctx['saleId']) : ['stage' => '', 'reason' => '', 'clientComment' => '', 'penaltyMode' => '', 'penalty' => 0, 'docs' => []];
$templates = $error === '' ? ContractCancel::docTemplates() : [];
$formLocked = $flow['stage'] === 'document';
$docsJs = array_map(function ($d) use ($dealId) {
	return ['fileId' => (int)$d['fileId'], 'name' => (string)$d['name'], 'at' => (string)($d['at'] ?? ''),
		'url' => ContractCancel::PAGES . '/docgen.php?action=download&dealId=' . (int)$dealId . '&fileId=' . (int)$d['fileId'] . '&sessid=' . bitrix_sessid()];
}, $flow['docs']);

$p = $snap ? $snap['property'] : null;
$pay = $snap ? $snap['payments'] : null;
$sim = $snap ? $snap['similar'] : null;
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

// შეტყობინების მიმღებები (ორივე დილის პასუხისმგებელი)
$recipients = [];
if ($ctx && $ctx['sale'] && (int)$ctx['sale']['ASSIGNED_BY_ID'] > 0)
{
	$recipients[(int)$ctx['sale']['ASSIGNED_BY_ID']] = ContractCancel::userName($ctx['sale']['ASSIGNED_BY_ID']) . ' (გაყიდვები)';
}
if ($ctx && $ctx['as'] && (int)$ctx['as']['ASSIGNED_BY_ID'] > 0 && !isset($recipients[(int)$ctx['as']['ASSIGNED_BY_ID']]))
{
	$recipients[(int)$ctx['as']['ASSIGNED_BY_ID']] = ContractCancel::userName($ctx['as']['ASSIGNED_BY_ID']) . ' (After Sales)';
}

$statusClass = function ($status) {
	if (in_array($status, ContractCancel::PENDING_STATUSES, true))
	{
		return 'pending';
	}
	if ($status === ContractCancel::STATUS_DONE)
	{
		return 'done';
	}
	if ($status === ContractCancel::STATUS_REJECTED)
	{
		return 'rejected';
	}

	return 'failed';
};
$icon = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9.5 12.5l5 5M14.5 12.5l-5 5"/></svg>';
?><!DOCTYPE html>
<html lang="ka">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ხელშეკრულების გაუქმება</title>
<link rel="stylesheet" href="/custom/contractcancel/assets/style.css?v=5">
</head>
<body>
<div class="wrap">
	<div class="hero">
		<div class="hero-ic"><?= $icon ?></div>
		<div>
			<h1>ხელშეკრულების გაუქმება</h1>
			<div class="sub">
				<?php if ($snap): ?>
					<b><?= $h($snap['client'] !== '' ? $snap['client'] : 'კლიენტი') ?></b> &middot; <?= $h(ContractCancel::propertyText($p)) ?> &middot;
				<?php endif; ?>
				<?php if ($ctx && $ctx['saleId']): ?>
					გაყიდული დილი <a href="/crm/deal/details/<?= (int)$ctx['saleId'] ?>/" target="_top">#<?= (int)$ctx['saleId'] ?></a>
				<?php endif; ?>
				<?php if ($ctx && $ctx['asId']): ?>
					&middot; After Sales <a href="/crm/deal/details/<?= (int)$ctx['asId'] ?>/" target="_top">#<?= (int)$ctx['asId'] ?></a>
				<?php endif; ?>
			</div>
		</div>
	</div>

	<?php if ($error !== ''): ?>
		<div class="alert err">
			<?= $h($error) ?>
			<?php if ($pendingId && $canSee): ?>
				<div style="margin-top:8px"><a href="/custom/contractcancel/view.php?id=<?= $pendingId ?>" data-slider="1">მოთხოვნის ნახვა #<?= $pendingId ?></a></div>
			<?php endif; ?>
		</div>
		<div class="actions" style="margin-bottom:16px"><button type="button" class="btn ghost" id="cancelBtn">დახურვა</button></div>
	<?php else: ?>

	<div id="formArea">
		<div class="stepper" id="stepper">
			<div class="st" data-step="1"><span class="n">1</span><span class="t">მოთხოვნა<small>მიზეზი და კომენტარი</small></span></div>
			<div class="st" data-step="2"><span class="n">2</span><span class="t">დოკუმენტი<small>გენერაცია და ჩამოტვირთვა</small></span></div>
			<div class="st" data-step="3"><span class="n">3</span><span class="t">ხელმოწერილი დოკუმენტი<small>ატვირთვა და გაგზავნა</small></span></div>
		</div>

		<div class="step" id="step1">
		<?php if ($formLocked): ?>
			<div class="alert info">დოკუმენტი უკვე დაგენერირდა - მოთხოვნის შეცვლა აღარ შეიძლება. ახალი მოთხოვნა შესაძლებელი იქნება ბიზნეს-პროცესის დასრულების შემდეგ.</div>
		<?php endif; ?>
		<!-- 1. პროდუქტის ინფორმაცია -->
		<div class="card">
			<h2><span class="num">1</span> პროდუქტის ინფორმაცია <span class="note">ავტომატურად</span></h2>
			<div class="kv">
				<div class="k">პროდუქტის ტიპი</div><div class="v"><b><?= $dash($p['productType']) ?></b></div>
				<div class="k">ბლოკი</div><div class="v"><b><?= $dash($p['block']) ?></b></div>
				<div class="k">სართული</div><div class="v"><b><?= $dash($p['floor']) ?></b></div>
				<div class="k">უძრავი ქონების ნომერი</div><div class="v"><b><?= $dash($p['number']) ?></b><?= $p['type'] !== '' ? ' &middot; ტიპი <b>' . $h($p['type']) . '</b>' : '' ?></div>
				<div class="k">საერთო ფართი</div><div class="v"><b><?= $area($p['totalArea']) ?></b></div>
				<div class="k">საცხოვრებელი ფართი</div><div class="v"><?= $area($p['livingArea']) ?></div>
				<div class="k">აივნის ფართი</div><div class="v"><?= $area($p['balconyArea']) ?></div>
				<?php if ($p['terraceArea'] > 0): ?><div class="k">ტერასის ფართი</div><div class="v"><?= $area($p['terraceArea']) ?></div><?php endif; ?>
				<div class="k">ხელშეკრულების ფასი</div><div class="v"><b><?= $money($p['contractPrice']) ?></b><?= $p['kvmPrice'] > 0 ? ' &middot; კვ.მ ' . $money($p['kvmPrice']) : '' ?></div>
				<div class="k">ხელშეკრულების თარიღი</div><div class="v"><?= $dash($p['contractDate']) ?></div>
				<?php if ($p['project'] !== ''): ?><div class="k">პროექტი / სექტორი</div><div class="v"><?= $h($p['project']) ?></div><?php endif; ?>
				<?php if (count($snap['products']) > 1): ?>
					<div class="k">დილის პროდუქტები</div><div class="v"><?= $h(implode(', ', array_map(function ($x) {
						return trim($x['productType'] . ' #' . $x['number']) . ($x['block'] !== '' ? ' (' . $x['block'] . ')' : '');
					}, $snap['products']))) ?> <span class="hint">- გაუქმებისას ყველა თავისუფლდება</span></div>
				<?php elseif (!$snap['products']): ?>
					<div class="k">პროდუქტი</div><div class="v" style="color:var(--red)">დილზე პროდუქტი არ არის მიბმული - პროდუქტის სტატუსი ავტომატურად ვერ შეიცვლება.</div>
				<?php endif; ?>
			</div>
		</div>

		<!-- 2. გრაფიკი და გადახდები -->
		<div class="card">
			<h2><span class="num">2</span> აქტიური გრაფიკი და გადახდები
				<span class="note"><a href="<?= $h(ContractCancel::scheduleUrl($ctx['saleId'])) ?>" data-slider="1" data-width="1000">აქტიური გრაფიკის ნახვა &rarr;</a></span></h2>
			<div class="stats">
				<div class="stat hl"><div class="l">გადახდილი ჯამურად</div><div class="n"><?= $money($pay['paid']) ?></div><div class="d"><?= (int)$pay['paymentsCount'] ?> გადახდა</div></div>
				<div class="stat"><div class="l">გადახდილი ძირი</div><div class="n"><?= $money($pay['paidPrincipal']) ?></div></div>
				<div class="stat"><div class="l">გადახდილი პროცენტი</div><div class="n"><?= $money($pay['paidInterest']) ?></div></div>
				<div class="stat"><div class="l">გადახდილი თვეების რაოდენობა</div><div class="n"><?= (int)$pay['months'] ?></div>
					<div class="d"><?= $pay['firstPayment'] !== '' ? 'პირველი: ' . $h($pay['firstPayment']) : '' ?></div></div>
			</div>
			<div class="kv">
				<?php if ($pay['hasSchedule']): ?>
					<?php if ($pay['scheduleType'] !== ''): ?><div class="k">გრაფიკის ტიპი</div><div class="v"><?= $h($pay['scheduleType']) ?></div><?php endif; ?>
					<div class="k">გრაფიკის ჯამი</div><div class="v"><?= $money($pay['total']) ?></div>
					<div class="k">დარჩენილი</div><div class="v"><?= $money($pay['remaining']) ?></div>
					<div class="k">დაფარული გადახდები</div><div class="v"><?= (int)$pay['paidRows'] ?> / <?= (int)$pay['rowsCount'] ?><?= $pay['partialRows'] ? ' (+' . (int)$pay['partialRows'] . ' ნაწილობრივ)' : '' ?></div>
					<div class="k">ვადაგადაცილებული</div><div class="v"><?= $pay['overdue'] > 0.004 ? '<span style="color:var(--red)">' . $money($pay['overdue']) . '</span>' : '$0.00' ?></div>
				<?php else: ?>
					<div class="k">გრაფიკი</div><div class="v hint">დილზე განვადების გრაფიკი (სია 22) არ არის.</div>
				<?php endif; ?>
				<div class="k">ბოლო გადახდა</div><div class="v"><?= $dash($pay['lastPayment']) ?></div>
				<div class="k">რესტრუქტურიზაცია</div><div class="v"><?= $pay['restructurings'] > 0 ? (int)$pay['restructurings'] . '-ჯერ' : 'არა' ?></div>
			</div>
		</div>

		<!-- 3. მოთხოვნა -->
		<div class="card">
			<h2><span class="num">3</span> მოთხოვნა</h2>
			<div class="field">
				<label for="reason">გაუქმების მიზეზი <span class="req">*</span></label>
				<textarea id="reason" maxlength="2000" placeholder="რატომ აუქმებს კლიენტი ხელშეკრულებას"<?= $formLocked ? ' readonly' : '' ?>><?= $h($flow['reason']) ?></textarea>
			</div>
			<div class="field">
				<label for="clientComment">კლიენტის კომენტარი / მოთხოვნის აღწერა <span class="req">*</span></label>
				<textarea id="clientComment" maxlength="5000" placeholder="რას ითხოვს კლიენტი (მაგ. უჯარიმოდ გაუქმება, თანხის დაბრუნების ვადა...)"<?= $formLocked ? ' readonly' : '' ?>><?= $h($flow['clientComment']) ?></textarea>
			</div>
			<div class="field">
				<label>ჯარიმა <span class="req">*</span></label>
				<div class="seg" id="penaltyMode">
					<label class="seg-opt"><input type="radio" name="penaltyMode" value="with"<?= $flow['penaltyMode'] === 'with' ? ' checked' : '' ?><?= $formLocked ? ' disabled' : '' ?>> ჯარიმით</label>
					<label class="seg-opt"><input type="radio" name="penaltyMode" value="without"<?= $flow['penaltyMode'] === 'without' ? ' checked' : '' ?><?= $formLocked ? ' disabled' : '' ?>> უჯარიმოდ</label>
				</div>
			</div>
			<div class="grid2 penalty-row<?= $flow['penaltyMode'] === 'with' ? '' : ' hidden' ?>" id="penaltyAmountWrap">
				<div class="field">
					<label for="penaltyAmount">ჯარიმის თანხა ($) <span class="req">*</span></label>
					<input type="number" id="penaltyAmount" min="0.01" step="0.01" placeholder="0.00"
						value="<?= (float)$flow['penalty'] > 0 ? $h(number_format((float)$flow['penalty'], 2, '.', '')) : '' ?>"<?= $formLocked ? ' readonly' : '' ?>>
				</div>
				<div class="field">
					<label for="penaltyPercent">ან პროცენტი (%)</label>
					<div class="pct"><input type="number" id="penaltyPercent" min="0.01" max="100" step="0.01" placeholder="0"
						value="<?= (float)$flow['penaltyPercent'] > 0 ? $h(rtrim(rtrim(number_format((float)$flow['penaltyPercent'], 2, '.', ''), '0'), '.')) : '' ?>"<?= $formLocked ? ' readonly' : '' ?>><span>%</span></div>
					<div class="hint">ხელშეკრულების ფასიდან (<?= $money($p['contractPrice']) ?>)</div>
				</div>
			</div>
			<div class="grid2">
				<div class="field">
					<label>მოთხოვნის თარიღი</label>
					<input type="text" value="<?= $h(date('d/m/Y')) ?>" readonly>
				</div>
				<div class="field">
					<label>ინიციატორი</label>
					<input type="text" value="<?= $h(ContractCancel::userName($userId)) ?>" readonly>
				</div>
			</div>
		</div>

		</div><!-- /step1 -->

		<!-- ეტაპი 2: დოკუმენტი -->
		<div class="step hidden" id="step2">
			<div class="card">
				<h2><span class="num">2</span> დოკუმენტის გენერაცია</h2>
				<?php if (!$templates): ?>
					<div class="alert err">დოკუმენტის შაბლონი (Disk #<?= (int)ContractCancel::DOC_ID ?>) ვერ მოიძებნა.</div>
				<?php else: ?>
					<?php foreach ($templates as $t): ?>
						<div class="tpl">
							<div class="tpl-ic">DOC</div>
							<div class="tpl-name"><b><?= $h($t['display_name']) ?></b><div class="hint">დოკუმენტი შეივსება დილის, კლიენტის, ბინის და მოთხოვნის მონაცემებით</div></div>
							<div class="tpl-btns">
								<button type="button" class="btn primary small gen" data-doc="<?= (int)$t['ID'] ?>" data-type="pdf">PDF</button>
								<button type="button" class="btn ghost small gen" data-doc="<?= (int)$t['ID'] ?>" data-type="docx">Word</button>
							</div>
						</div>
					<?php endforeach; ?>
				<?php endif; ?>
				<div class="doclist" id="docList"></div>
				<p class="hint" style="margin:10px 0 0">ჩამოტვირთეთ დოკუმენტი, მოაწერინეთ ხელი კლიენტს და გადადით შემდეგ ეტაპზე. პოპაპი შეგიძლიათ დახუროთ - ხელახლა გახსნისას გაიხსნება ეტაპი 3.</p>
			</div>
		</div>

		<!-- ეტაპი 3: ხელმოწერილი დოკუმენტი -->
		<div class="step hidden" id="step3">
			<div class="card">
				<h2><span class="num">3</span> ხელმოწერილი დოკუმენტის ატვირთვა</h2>
				<div class="alert warn"><b>ატვირთეთ მხოლოდ ხელმოწერილი დოკუმენტი!</b> ფაილი გადაეცემა დასადასტურებელ ბიზნეს-პროცესს.</div>
				<label class="drop" id="signedDrop">
					<input type="file" id="signedFile" accept=".<?= $h(implode(',.', ContractCancel::SIGNED_EXTENSIONS)) ?>" hidden>
					<div id="dropText">ჩააგდეთ ფაილი აქ ან <b>აირჩიეთ</b><div class="hint"><?= $h(implode(', ', ContractCancel::SIGNED_EXTENSIONS)) ?> &middot; მაქს. 25 MB</div></div>
				</label>
				<label class="check"><input type="checkbox" id="confirmSigned"> ვადასტურებ, რომ ატვირთული დოკუმენტი ხელმოწერილია</label>
				<div class="hint" id="refDocs" style="margin-top:10px"></div>
			</div>
		</div>

		<div id="formError" class="alert err hidden"></div>
		<div class="actions">
			<button type="button" class="btn ghost" id="backBtn">&larr; უკან</button>
			<button type="button" class="btn primary" id="nextBtn">შემდეგი &rarr;</button>
			<button type="button" class="btn primary hidden" id="submitBtn">მოთხოვნის გაგზავნა</button>
			<button type="button" class="btn ghost" id="cancelBtn" style="margin-left:auto">დახურვა</button>
		</div>
	</div>

	<div id="doneArea" class="card done hidden">
		<div class="ok-ic"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></div>
		<h2>მოთხოვნა გაიგზავნა</h2>
		<p class="sub" id="doneText"></p>
		<div class="actions">
			<a class="btn ghost" id="doneView" href="#" data-slider="1">მოთხოვნის ნახვა</a>
			<button type="button" class="btn primary" id="doneClose">დახურვა</button>
		</div>
	</div>

	<div id="confirmModal" class="modal hidden">
		<div class="modal-box">
			<div class="modal-head">გაიგზავნოს გაუქმების მოთხოვნა?</div>
			<div class="modal-body" id="confirmBody"></div>
			<div class="modal-foot">
				<button type="button" class="btn ghost" id="confirmNo">უკან</button>
				<button type="button" class="btn primary" id="confirmYes">გაგზავნა</button>
			</div>
		</div>
	</div>
	<?php endif; ?>

	<?php if ($history): ?>
		<div class="card">
			<h2>ამ დილის გაუქმების მოთხოვნები</h2>
			<div class="reqs">
				<?php foreach ($history as $r): ?>
					<div class="rq">
						<span class="status <?= $statusClass($r['STATUS']) ?>"><?= $h($r['STATUS']) ?></span>
						<b>#<?= (int)$r['ID'] ?></b>
						<span class="m"><?= $h(ContractCancel::dateOut($r['REQUEST_DATE'])) ?> - <?= $h(ContractCancel::userName($r['INITIATOR'])) ?></span>
						<span><?= $h(mb_substr($r['REASON'], 0, 120)) ?></span>
						<a href="/custom/contractcancel/view.php?id=<?= (int)$r['ID'] ?>" data-slider="1" style="margin-left:auto">დეტალურად</a>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	<?php endif; ?>
</div>

<script>
(function () {
	'use strict';
	var DEAL_ID = <?= (int)$dealId ?>;
	var SESSID = <?= json_encode(bitrix_sessid()) ?>;
	var PROPERTY = <?= json_encode($p ? ContractCancel::propertyText($p) : '', JSON_UNESCAPED_UNICODE) ?>;
	var CONTRACT_PRICE = <?= json_encode($p ? (float)$p['contractPrice'] : 0) ?>;
	var APPROVERS1 = <?= json_encode(ContractCancel::usersText(ContractCancel::APPROVERS_1), JSON_UNESCAPED_UNICODE) ?>;

	var $ = function (id) { return document.getElementById(id); };
	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function topSidePanel() {
		try {
			if (window.top && window.top.BX && window.top.BX.SidePanel) {
				return window.top.BX.SidePanel.Instance;
			}
		} catch (e) {}
		return null;
	}
	function openSlider(url, width) {
		var sp = topSidePanel();
		if (sp) {
			sp.open(url, { width: width || 1000, cacheable: false, allowChangeHistory: false });
		} else {
			window.open(url, '_blank');
		}
	}
	function closeSlider() {
		var sp = topSidePanel();
		if (sp && sp.getTopSlider()) {
			sp.close();
			return;
		}
		window.close();
	}
	document.addEventListener('click', function (e) {
		var a = e.target.closest ? e.target.closest('a[data-slider]') : null;
		if (!a) return;
		e.preventDefault();
		openSlider(a.getAttribute('href'), parseInt(a.getAttribute('data-width'), 10) || 1000);
	});
	var cancelBtn = $('cancelBtn');
	if (cancelBtn) cancelBtn.addEventListener('click', closeSlider);
	if (!$('formArea')) return;

	var STAGE = <?= json_encode($flow['stage']) ?>;
	var DOCS = <?= json_encode($docsJs, JSON_UNESCAPED_UNICODE) ?>;
	var step = 1;
	var reason = $('reason');
	var clientComment = $('clientComment');
	var nextBtn = $('nextBtn');
	var backBtn = $('backBtn');
	var submitBtn = $('submitBtn');
	var formError = $('formError');
	var signedFile = $('signedFile');
	var penaltyAmount = $('penaltyAmount');
	function penaltyMode() {
		var r = document.querySelector('input[name=penaltyMode]:checked');
		return r ? r.value : '';
	}
	var penaltyPercent = $('penaltyPercent');
	function penaltyText() {
		if (penaltyMode() !== 'with') return 'უჯარიმოდ';
		var pct = parseFloat(penaltyPercent.value) || 0;
		return 'ჯარიმით - $' + (parseFloat(penaltyAmount.value) || 0).toFixed(2) + (pct > 0 ? ' (' + pct + '%)' : '');
	}
	// თანხა <-> პროცენტი ხელშეკრულების ფასიდან
	penaltyPercent.addEventListener('input', function () {
		penaltyAmount.classList.remove('bad');
		var pct = parseFloat(penaltyPercent.value);
		if (CONTRACT_PRICE > 0 && pct > 0) penaltyAmount.value = (Math.round(CONTRACT_PRICE * pct) / 100).toFixed(2);
		else if (!penaltyPercent.value) penaltyAmount.value = '';
	});
	penaltyAmount.addEventListener('input', function () {
		var amount = parseFloat(penaltyAmount.value);
		if (CONTRACT_PRICE > 0 && amount > 0) penaltyPercent.value = String(Math.round(amount / CONTRACT_PRICE * 10000) / 100);
		else if (!penaltyAmount.value) penaltyPercent.value = '';
	});
	Array.prototype.forEach.call(document.querySelectorAll('input[name=penaltyMode]'), function (r) {
		r.addEventListener('change', function () {
			$('penaltyMode').classList.remove('bad');
			$('penaltyAmountWrap').classList.toggle('hidden', penaltyMode() !== 'with');
			if (penaltyMode() === 'with') penaltyAmount.focus();
		});
	});
	penaltyAmount.addEventListener('input', function () { penaltyAmount.classList.remove('bad'); });
	var confirmSigned = $('confirmSigned');

	function formLocked() { return STAGE === 'document'; }
	function showError(msg) {
		formError.textContent = msg;
		formError.classList.remove('hidden');
		formError.scrollIntoView({ behavior: 'smooth', block: 'center' });
	}
	function hideError() { formError.classList.add('hidden'); }
	function post(url, fd) {
		fd.append('sessid', SESSID);
		fd.append('dealId', String(DEAL_ID));
		return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.catch(function () { return { ok: false, error: 'სერვერთან კავშირი ვერ მოხერხდა.' }; });
	}
	function renderDocs() {
		var html = DOCS.map(function (d) {
			return '<div class="doc"><span class="doc-ic">&#128196;</span><div><a href="' + esc(d.url) + '">' + esc(d.name) + '</a>' +
				'<div class="hint">' + esc(d.at) + '</div></div><a class="btn ghost small" href="' + esc(d.url) + '">ჩამოტვირთვა</a></div>';
		}).join('');
		$('docList').innerHTML = html;
		$('refDocs').innerHTML = DOCS.length ? 'დაგენერირებული: ' + DOCS.map(function (d) {
			return '<a href="' + esc(d.url) + '">' + esc(d.name) + '</a>';
		}).join(', ') : '';
	}
	function goStep(n) {
		if (n === 1 && formLocked()) n = 2;
		if (n >= 2 && STAGE === '') n = 1;
		if (n === 3 && !DOCS.length) n = 2;
		step = n;
		[1, 2, 3].forEach(function (i) { $('step' + i).classList.toggle('hidden', i !== n); });
		Array.prototype.forEach.call(document.querySelectorAll('#stepper .st'), function (el) {
			var i = parseInt(el.getAttribute('data-step'), 10);
			var locked = i === 1 && formLocked();
			el.classList.toggle('on', i === n);
			el.classList.toggle('done', i < n && !locked);
			el.classList.toggle('locked', i < n && locked);
		});
		backBtn.classList.toggle('hidden', n === 1 || (n === 2 && formLocked()));
		nextBtn.classList.toggle('hidden', n === 3);
		submitBtn.classList.toggle('hidden', n !== 3);
		nextBtn.disabled = n === 2 && !DOCS.length;
		nextBtn.innerHTML = n === 1 ? (formLocked() ? 'შემდეგი &rarr;' : 'შენახვა და შემდეგი &rarr;') : 'შემდეგი &rarr;';
		hideError();
		window.scrollTo(0, 0);
	}
	Array.prototype.forEach.call(document.querySelectorAll('#stepper .st'), function (el) {
		el.addEventListener('click', function () {
			if (el.classList.contains('done')) goStep(parseInt(el.getAttribute('data-step'), 10));
		});
	});
	[reason, clientComment].forEach(function (el) {
		el.addEventListener('input', function () { el.classList.remove('bad'); });
	});

	backBtn.addEventListener('click', function () { goStep(step - 1); });
	nextBtn.addEventListener('click', function () {
		hideError();
		if (step === 2) { goStep(3); return; }
		if (formLocked()) { goStep(2); return; }
		var bad = null;
		[clientComment, reason].forEach(function (el) {
			if (!el.value.trim()) { el.classList.add('bad'); bad = el; }
		});
		if (bad) {
			bad.focus();
			showError('შეავსეთ გაუქმების მიზეზი და კლიენტის კომენტარი.');
			return;
		}
		if (!penaltyMode()) {
			$('penaltyMode').classList.add('bad');
			showError('აირჩიეთ: ჯარიმით თუ უჯარიმოდ.');
			return;
		}
		if (penaltyMode() === 'with' && !(parseFloat(penaltyAmount.value) > 0)) {
			penaltyAmount.classList.add('bad');
			penaltyAmount.focus();
			showError('მიუთითეთ ჯარიმის თანხა ან პროცენტი.');
			return;
		}
		if (penaltyMode() === 'with' && parseFloat(penaltyPercent.value) > 100) {
			penaltyPercent.classList.add('bad');
			showError('პროცენტი 100-ზე მეტი ვერ იქნება.');
			return;
		}
		nextBtn.disabled = true;
		var fd = new FormData();
		fd.append('action', 'save_draft');
		fd.append('reason', reason.value);
		fd.append('clientComment', clientComment.value);
		fd.append('penaltyMode', penaltyMode());
		fd.append('penaltyAmount', penaltyMode() === 'with' ? penaltyAmount.value : '0');
		fd.append('penaltyPercent', penaltyMode() === 'with' ? penaltyPercent.value : '0');
		post('/custom/contractcancel/api.php', fd).then(function (res) {
			nextBtn.disabled = false;
			if (!res || !res.ok) { showError((res && res.error) || 'შეცდომა.'); return; }
			STAGE = 'form';
			goStep(2);
		});
	});

	// ეტაპი 2: გენერაცია
	Array.prototype.forEach.call(document.querySelectorAll('.gen'), function (btn) {
		btn.addEventListener('click', function () {
			hideError();
			var all = document.querySelectorAll('.gen');
			Array.prototype.forEach.call(all, function (b) { b.disabled = true; });
			var label = btn.innerHTML;
			btn.innerHTML = 'მზადდება...';
			var fd = new FormData();
			fd.append('action', 'generate');
			fd.append('docId', btn.getAttribute('data-doc'));
			fd.append('type', btn.getAttribute('data-type'));
			post('/custom/contractcancel/docgen.php', fd).then(function (res) {
				Array.prototype.forEach.call(all, function (b) { b.disabled = false; });
				btn.innerHTML = label;
				if (!res || !res.ok) { showError((res && res.error) || 'შეცდომა.'); return; }
				DOCS.push({ fileId: res.fileId, name: res.name, at: new Date().toLocaleString('ka-GE'), url: res.downloadUrl });
				STAGE = 'document';
				reason.readOnly = true;
				clientComment.readOnly = true;
				penaltyAmount.readOnly = true;
				penaltyPercent.readOnly = true;
				Array.prototype.forEach.call(document.querySelectorAll('input[name=penaltyMode]'), function (r) { r.disabled = true; });
				renderDocs();
				goStep(2);
				window.location.href = res.downloadUrl;
			});
		});
	});

	// ეტაპი 3: ფაილი
	var drop = $('signedDrop');
	function setFile(f) {
		if (!f) return;
		try {
			var dt = new DataTransfer();
			dt.items.add(f);
			signedFile.files = dt.files;
		} catch (e) {}
		$('dropText').innerHTML = '<b>' + esc(f.name) + '</b><div class="hint">' + (f.size / 1048576).toFixed(2) + ' MB &middot; შესაცვლელად დააჭირეთ</div>';
	}
	signedFile.addEventListener('change', function () { setFile(signedFile.files[0]); });
	['dragenter', 'dragover'].forEach(function (ev) {
		drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); });
	});
	['dragleave', 'drop'].forEach(function (ev) {
		drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('over'); });
	});
	drop.addEventListener('drop', function (e) {
		if (e.dataTransfer && e.dataTransfer.files[0]) setFile(e.dataTransfer.files[0]);
	});

	submitBtn.addEventListener('click', function () {
		hideError();
		if (!signedFile.files || !signedFile.files[0]) { showError('ატვირთეთ ხელმოწერილი დოკუმენტი.'); return; }
		if (!confirmSigned.checked) { showError('დაადასტურეთ, რომ ატვირთული დოკუმენტი ხელმოწერილია.'); return; }
		$('confirmBody').innerHTML =
			'<p><b>' + esc(PROPERTY) + '</b></p>' +
			'<p><b>ჯარიმა:</b> ' + esc(penaltyText()) + '</p>' +
			'<p><b>გაუქმების მიზეზი:</b><br>' + esc(reason.value.trim()).replace(/\n/g, '<br>') + '</p>' +
			'<p><b>კლიენტის კომენტარი:</b><br>' + esc(clientComment.value.trim()).replace(/\n/g, '<br>') + '</p>' +
			'<p><b>ხელმოწერილი დოკუმენტი:</b> ' + esc(signedFile.files[0].name) + '</p>' +
			'<p class="hint">მოთხოვნა წავა დასადასტურებლად (' + esc(APPROVERS1) + '). ხელშეკრულება გაუქმდება დადასტურების შემდეგ.</p>';
		$('confirmModal').classList.remove('hidden');
	});
	$('confirmNo').addEventListener('click', function () { $('confirmModal').classList.add('hidden'); });

	$('confirmYes').addEventListener('click', function () {
		var btn = this;
		btn.disabled = true;
		submitBtn.disabled = true;
		var fd = new FormData();
		fd.append('action', 'submit_signed');
		fd.append('signed', signedFile.files[0]);
		fd.append('confirmSigned', 'Y');
		post('/custom/contractcancel/api.php', fd).then(function (res) {
			btn.disabled = false;
			submitBtn.disabled = false;
			$('confirmModal').classList.add('hidden');
			if (!res || !res.ok) { showError((res && res.error) || 'შეცდომა.'); return; }
			try { localStorage.setItem('contractCancel:done', String(Date.now())); } catch (e) {}
			$('formArea').classList.add('hidden');
			$('doneText').textContent = 'მოთხოვნა #' + res.id + ' გაიგზავნა დასადასტურებლად (' + APPROVERS1 + '). ხელშეკრულება გაუქმდება დადასტურების შემდეგ.';
			$('doneView').setAttribute('href', res.viewUrl);
			$('doneArea').classList.remove('hidden');
		});
	});

	renderDocs();
	goStep(STAGE === 'document' ? 3 : (STAGE === 'form' ? 2 : 1));
	$('doneClose').addEventListener('click', closeSlider);
})();
</script>
</body>
</html>