<?php
/**
 * ქონების გადაცვლა (სლაიდერი, ტულბარის ღილაკიდან). ?dealid=<ID> - After Sales ან გაყიდული (WON) დილი.
 * არსებული ქონება და გაყიდვის პირობები, გადახდილი (ჯამი/ძირი/პროცენტი) - ავტომატურად; ახალი ქონება (თავისუფალი პროდუქტები),
 * ახალი ფასი, ახალი გაყიდვის პირობა, „გამოთვლა" (მოგება / წაგება), მიზეზი, კომენტარი, დოკუმენტები -> დასტური (I / II ეტაპი).
 * 3 ეტაპი: 1) მოთხოვნა (api.php save_draft) 2) დოკუმენტის გენერაცია და ჩამოტვირთვა (docgen.php)
 *          3) ხელმოწერილი დოკუმენტის ატვირთვა -> BP (api.php submit_signed, პარამეტრი PropertyExchange::BP_DOC_PARAM).
 * მდგომარეობა ინახება „მომზადების" ჩანაწერში: ხელახლა გახსნისას იხსნება შესაბამისი ეტაპი; დოკუმენტის შემდეგ ეტაპი 1 დაბლოკილია.
 * გადაცვლა იმავე დილზე (პროდუქტი იცვლება). ლოგიკა: local/php_interface/property_exchange.php.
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
$ready = class_exists('PropertyExchange') && class_exists('ContractCancel');
$ctx = $ready ? PropertyExchange::context($dealId, true) : null;
$error = $ready ? PropertyExchange::openError($ctx, $userId) : 'გადაცვლის მოდული არ არის ჩართული.';
$mode = $ready && $ctx['error'] === '' ? PropertyExchange::mode($userId, $ctx) : '';
$canSee = $ready && $ctx['saleId'] && ($mode !== '' || PropertyExchange::canView($userId, $ctx['saleId']));
$history = $canSee ? PropertyExchange::getDealRequests($ctx['saleId']) : [];
$pendingId = $ready && $ctx['saleId'] ? PropertyExchange::pendingRequestId($ctx['saleId']) : 0;
$snap = $error === '' ? PropertyExchange::snapshot($ctx) : null;
$flow = $error === '' ? PropertyExchange::flowState($ctx['saleId']) : ['stage' => '', 'recordId' => 0, 'input' => [], 'docs' => []];
$draft = $flow['recordId'] ? PropertyExchange::getRequest($flow['recordId']) : null;
$templates = $error === '' ? PropertyExchange::docTemplates() : [];
$formLocked = $flow['stage'] === 'document';
$docsJs = array_map(function ($d) use ($dealId) {
	return ['fileId' => (int)$d['fileId'], 'name' => (string)$d['name'], 'at' => (string)($d['at'] ?? ''),
		'url' => PropertyExchange::PAGES . '/docgen.php?action=download&dealId=' . (int)$dealId . '&fileId=' . (int)$d['fileId'] . '&sessid=' . bitrix_sessid()];
}, $flow['docs']);

$p = $snap ? $snap['property'] : null;
$pay = $snap ? $snap['payments'] : null;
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
$mainProduct = $snap ? ContractCancel::mainProduct($snap['products']) : null;
$icon = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8h13l-3.5-3.5M20 16H7l3.5 3.5"/></svg>';
?><!DOCTYPE html>
<html lang="ka">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ქონების გადაცვლა</title>
<link rel="stylesheet" href="/custom/exchange/assets/style.css?v=4">
</head>
<body>
<div class="wrap">
	<div class="hero">
		<div class="hero-ic"><?= $icon ?></div>
		<div>
			<h1>ქონების გადაცვლა</h1>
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
				<div style="margin-top:8px"><a href="/custom/exchange/view.php?id=<?= $pendingId ?>" data-slider="1">მოთხოვნის ნახვა #<?= $pendingId ?></a></div>
			<?php endif; ?>
		</div>
		<div class="actions" style="margin-bottom:16px"><button type="button" class="btn ghost" id="cancelBtn">დახურვა</button></div>
	<?php else: ?>

	<div id="formArea">
		<div class="stepper" id="stepper">
			<div class="st" data-step="1"><span class="n">1</span><span class="t">მოთხოვნა<small>ახალი ქონება, ფასი, პირობები</small></span></div>
			<div class="st" data-step="2"><span class="n">2</span><span class="t">დოკუმენტი<small>გენერაცია და ჩამოტვირთვა</small></span></div>
			<div class="st" data-step="3"><span class="n">3</span><span class="t">ხელმოწერილი დოკუმენტი<small>ატვირთვა და გაგზავნა</small></span></div>
		</div>

		<div class="step" id="step1">
		<!-- 1. არსებული ქონება -->
		<div class="card">
			<h2><span class="num">1</span> არსებული ქონება <span class="note">ავტომატურად - რაც დილზეა გაყიდული</span></h2>
			<div class="kv">
				<div class="k">ქონება</div><div class="v"><b><?= $h(ContractCancel::propertyText($p)) ?></b><?= $p['project'] !== '' ? ' &middot; პროექტი ' . $h($p['project']) : '' ?></div>
				<div class="k">საერთო ფართი</div><div class="v"><b><?= $area($p['totalArea']) ?></b></div>
				<div class="k">ფართი ჩაშლილად</div><div class="v"><?= $h(ContractCancel::areaText($p)) ?></div>
				<div class="k">ხელშეკრულების ფასი</div><div class="v"><b><?= $money($p['contractPrice']) ?></b><?= $p['kvmPrice'] > 0 ? ' &middot; კვ.მ ' . $money($p['kvmPrice']) : '' ?></div>
				<div class="k">ხელშეკრულების თარიღი</div><div class="v"><?= $dash($p['contractDate']) ?></div>
				<div class="k">მიმდინარე ღირებულება</div><div class="v"><?php if ($p['currentEstimate'] > 0): ?><b><?= $money($p['currentEstimate']) ?></b><?= $p['totalArea'] > 0 ? ' &middot; კვ.მ ' . $money($p['currentEstimate'] / $p['totalArea']) : '' ?>
					<?php else: ?><span class="hint">ვერ შეფასდა - მიუთითეთ ხელით მე-4 ბლოკში</span><?php endif; ?></div>
				<?php if (count($snap['products']) > 1): ?>
					<div class="k">დილის პროდუქტები</div><div class="v"><?= $h(implode(', ', array_map(function ($x) {
						return trim($x['productType'] . ' #' . $x['number']) . ($x['block'] !== '' ? ' (' . $x['block'] . ')' : '');
					}, $snap['products']))) ?> <span class="hint">- გადაცვლისას ყველა გახდება NFS</span></div>
				<?php elseif (!$snap['products']): ?>
					<div class="k">პროდუქტი</div><div class="v" style="color:var(--red)">დილზე პროდუქტი არ არის მიბმული - ძველი პროდუქტის სტატუსი ავტომატურად ვერ შეიცვლება.</div>
				<?php endif; ?>
			</div>
		</div>

		<!-- 2. არსებული გაყიდვის პირობები და გადახდები -->
		<div class="card">
			<h2><span class="num">2</span> არსებული გაყიდვის პირობები და გადახდები
				<span class="note"><a href="<?= $h(ContractCancel::scheduleUrl($ctx['saleId'])) ?>" data-slider="1" data-width="1000">აქტიური გრაფიკის ნახვა &rarr;</a></span></h2>
			<div class="stats">
				<div class="stat hl"><div class="l">გადახდილი ჯამურად</div><div class="n"><?= $money($pay['paid']) ?></div><div class="d"><?= (int)$pay['paymentsCount'] ?> გადახდა</div></div>
				<div class="stat"><div class="l">გადახდილი ძირი</div><div class="n"><?= $money($pay['paidPrincipal']) ?></div></div>
				<div class="stat"><div class="l">გადახდილი პროცენტი</div><div class="n"><?= $money($pay['paidInterest']) ?></div></div>
				<div class="stat"><div class="l">გადახდილი თვეები</div><div class="n"><?= (int)$pay['months'] ?></div>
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

		<!-- 3. ახალი ქონება -->
		<div class="card">
			<h2><span class="num">3</span> ახალი ქონება <span class="note">მხოლოდ თავისუფალი; გაგზავნისას განხილვის დროს დაიჯავშნება</span></h2>
			<div class="filters">
				<div><label for="fType">ქონების ტიპი</label><select id="fType"></select></div>
				<div><label for="fBlock">ბლოკი</label><select id="fBlock"></select></div>
				<div><label for="fSector">სექტორი</label><select id="fSector"></select></div>
				<div><label for="fProject">პროექტი</label><select id="fProject"></select></div>
				<div><label for="fFloor">სართული</label><input type="text" id="fFloor" placeholder="მაგ. 10 ან 10-15"></div>
				<div><label for="fArea">ფართი მ²</label><input type="text" id="fArea" placeholder="მაგ. 80-120"></div>
				<div><label for="fSearch">№</label><input type="text" id="fSearch" placeholder="ნომერი"></div>
				<div><label for="fSort">დალაგება</label><select id="fSort">
					<option value="floor">სართული, №</option>
					<option value="price">ფასი &uarr;</option>
					<option value="priceDesc">ფასი &darr;</option>
					<option value="area">ფართი &uarr;</option>
					<option value="areaDesc">ფართი &darr;</option>
				</select></div>
			</div>
			<div class="picker" id="picker"><div class="empty">იტვირთება...</div></div>
			<div class="hint" id="pickerCount" style="margin-top:6px"></div>
			<div id="chosen" class="chosen hidden"></div>
		</div>

		<!-- 4. ფასები და გადახდის პირობა -->
		<div class="card">
			<h2><span class="num">4</span> ფასები და გადახდის პირობა</h2>
			<div class="subh">ფასები <span>- ამით ითვლება მოგება / წაგება</span></div>
			<div class="grid2">
				<div class="field">
					<label for="newPrice">ახალი პროდუქტის გასაყიდი ფასი ($) <span class="req">*</span></label>
					<input type="number" id="newPrice" min="0" step="0.01" placeholder="ჯერ აირჩიეთ ახალი პროდუქტი">
					<div class="hint" id="newPriceHint">რა ფასად მიჰყიდით კლიენტს ახალ პროდუქტს.</div>
				</div>
				<div class="field">
					<label for="oldCurrentPrice">ძველი პროდუქტის ღირებულება დღეს ($)</label>
					<?php $curDefault = $p['currentEstimate'] > 0 ? $p['currentEstimate'] : $p['catalogPrice']; ?>
					<input type="number" id="oldCurrentPrice" min="0" step="0.01" value="<?= $curDefault > 0 ? $h(number_format($curDefault, 2, '.', '')) : '' ?>">
					<div class="hint">რა ფასად გაიყიდება ძველი პროდუქტი დღეს<?= $p['currentBasis'] !== '' ? ' (შეფასება: ' . $h($p['currentBasis']) . ')' : '' ?>. კლიენტმა იყიდა <?= $money($p['contractPrice']) ?> - თუ ახლა უფრო ძვირია, სხვაობა მოგებად ითვლება.</div>
				</div>
			</div>
			<div class="subh" style="margin-top:6px">ახალი პროდუქტის გადახდის პირობა</div>
			<div class="grid3">
				<div class="field">
					<label for="termsType">გადახდის ტიპი <span class="req">*</span></label>
					<select id="termsType">
						<option value="">აირჩიეთ</option>
						<?php foreach (PropertyExchange::termsTypes() as $t): ?><option value="<?= $h($t) ?>"><?= $h($t) ?></option><?php endforeach; ?>
					</select>
				</div>
				<div class="field">
					<label for="termsMonths">განვადების ვადა (თვე)</label>
					<input type="number" id="termsMonths" min="0" max="600" step="1" placeholder="მაგ. 24">
				</div>
			</div>
			<div class="field">
				<label for="termsText">დამატებითი აღწერა</label>
				<textarea id="termsText" maxlength="3000" style="min-height:60px" placeholder="მაგ. ჩათვლილი თანხა - პირველადი შენატანი, დარჩენილი 24 თვეში თანაბრად"></textarea>
				<div class="hint">სავალდებულოა მხოლოდ მაშინ, როცა გადახდის ტიპად არჩეულია „სხვა".</div>
			</div>
		</div>

		<!-- 5. მოგება / წაგება -->
		<div class="card">
			<h2><span class="num">5</span> მოგება / წაგება
				<span class="note">ფართის და ფასის მიხედვით; იგივე მონაცემები მიდის მაავტორიზებელთან</span></h2>
			<div class="actions">
				<button type="button" class="btn primary" id="calcBtn">გამოთვლა</button>
				<span class="hint" id="calcHint">აირჩიეთ ახალი ქონება და დააჭირეთ „გამოთვლა".</span>
			</div>
			<div id="calcBox" class="calc-box hidden"></div>
		</div>

		<!-- 6. მოთხოვნა -->
		<div class="card">
			<h2><span class="num">6</span> მოთხოვნა</h2>
			<div class="field">
				<label for="reason">გადაცვლის მიზეზი <span class="req">*</span></label>
				<textarea id="reason" maxlength="2000" placeholder="რატომ ცვლის კლიენტი ქონებას"></textarea>
			</div>
			<div class="field">
				<label for="comment">კომენტარი</label>
				<textarea id="comment" maxlength="5000" style="min-height:60px" placeholder="დამატებითი ინფორმაცია მენეჯმენტისთვის"></textarea>
			</div>
			<div class="grid2">
				<div class="field"><label>მოთხოვნის თარიღი</label><input type="text" value="<?= $h(date('d/m/Y')) ?>" readonly></div>
				<div class="field"><label>ინიციატორი</label><input type="text" value="<?= $h(PropertyExchange::userName($userId)) ?>" readonly></div>
			</div>
		</div>

		</div><!-- /step1 -->

		<?php if ($draft): ?>
		<div class="card" id="savedBox">
			<h2>შენახული მოთხოვნა <span class="note"><?= $h(ContractCancel::dateOut(substr($draft['REQUEST_DATE'], 0, 10))) ?></span></h2>
			<div class="kv">
				<div class="k">გადაცვლა</div><div class="v"><b><?= $h($draft['OLD_PROPERTY']) ?></b> &rarr; <b><?= $h($draft['NEW_PROPERTY']) ?></b></div>
				<div class="k">ფასი</div><div class="v"><?= $money($draft['OLD_PRICE']) ?> &rarr; <b><?= $money($draft['NEW_PRICE']) ?></b> (<?= $h(PropertyExchange::signedMoney($draft['PRICE_DIFF'])) ?>)</div>
				<div class="k">მოგება / წაგება</div><div class="v"><?= $h($draft['RESULT']) ?> (<?= $h(PropertyExchange::signedMoney($draft['RESULT_AMOUNT'])) ?>)</div>
				<div class="k">ახალი გაყიდვის პირობა</div><div class="v"><?= $dash($draft['NEW_TERMS']) ?></div>
				<div class="k">მიზეზი</div><div class="v pre"><?= $h($draft['REASON']) ?></div>
			</div>
		</div>
		<?php endif; ?>

		<!-- ეტაპი 2: დოკუმენტი -->
		<div class="step hidden" id="step2">
			<div class="card">
				<h2><span class="num">2</span> დოკუმენტის გენერაცია</h2>
				<?php if (!$templates): ?>
					<div class="alert err">Disk-ის საქაღალდეში (#<?= (int)PropertyExchange::DOC_FOLDER ?>) .docx დოკუმენტი ვერ მოიძებნა.</div>
				<?php else: ?>
					<div class="tpl">
						<div class="tpl-ic">DOC</div>
						<div class="tpl-name">
							<select id="docSel">
								<option value="">აირჩიეთ დოკუმენტი (<?= count($templates) ?>)</option>
								<?php $group = null; foreach ($templates as $t): ?>
									<?php if ($t['group'] !== $group): ?>
										<?= $group !== null ? '</optgroup>' : '' ?><optgroup label="<?= $h($t['group']) ?>">
										<?php $group = $t['group']; ?>
									<?php endif; ?>
									<option value="<?= (int)$t['ID'] ?>"><?= $h($t['display_name'] . ($t['info'] !== '' ? ' — ' . $t['info'] : '')) ?></option>
								<?php endforeach; ?>
								<?= $group !== null ? '</optgroup>' : '' ?>
							</select>
							<div class="hint">დოკუმენტი შეივსება დილის, კლიენტის, ძველი და ახალი ქონების მონაცემებით. შეგიძლიათ რამდენიმე დოკუმენტის ჩამოტვირთვა.</div>
						</div>
						<div class="tpl-btns">
							<button type="button" class="btn primary small gen" data-type="pdf" disabled>PDF</button>
							<button type="button" class="btn ghost small gen" data-type="docx" disabled>Word</button>
						</div>
					</div>
				<?php endif; ?>
				<div class="doclist" id="docList"></div>
			</div>
		</div>

		<!-- ეტაპი 3: ხელმოწერილი დოკუმენტი -->
		<div class="step hidden" id="step3">
			<div class="card">
				<h2><span class="num">3</span> ხელმოწერილი დოკუმენტის ატვირთვა</h2>
				<div class="alert warn"><b>ატვირთეთ მხოლოდ ხელმოწერილი დოკუმენტი!</b> ფაილი გადაეცემა დასადასტურებელ ბიზნეს-პროცესს.</div>
				<label class="drop" id="signedDrop">
					<input type="file" id="signedFile" accept=".<?= $h(implode(',.', PropertyExchange::SIGNED_EXTENSIONS)) ?>" hidden>
					<div id="dropText">ჩააგდეთ ფაილი აქ ან <b>აირჩიეთ</b><div class="hint"><?= $h(implode(', ', PropertyExchange::SIGNED_EXTENSIONS)) ?> &middot; მაქს. 25 MB</div></div>
				</label>
				<label class="check"><input type="checkbox" id="confirmSigned"> ვადასტურებ, რომ ატვირთული დოკუმენტი ხელმოწერილია</label>
				<div class="hint" id="refDocs" style="margin-top:10px"></div>
			</div>
		</div>

		<div id="formError" class="alert err hidden"></div>
		<div class="actions">
			<button type="button" class="btn ghost" id="backBtn">&larr; უკან</button>
			<button type="button" class="btn primary" id="submitBtn" disabled>შენახვა და შემდეგი &rarr;</button>
			<button type="button" class="btn primary hidden" id="nextBtn">შემდეგი &rarr;</button>
			<button type="button" class="btn primary hidden" id="sendBtn">მოთხოვნის გაგზავნა</button>
			<span class="hint" id="submitHint">ჯერ დააჭირეთ „გამოთვლა".</span>
			<button type="button" class="btn ghost" id="cancelBtn" style="margin-left:auto">დახურვა</button>
		</div>
	</div>

	<div id="doneArea" class="card done hidden">
		<div class="ok-ic"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></div>
		<h2 id="doneTitle">მოთხოვნა გაიგზავნა</h2>
		<p class="sub" id="doneText"></p>
		<div class="actions">
			<a class="btn ghost" id="doneView" href="#" data-slider="1">მოთხოვნის ნახვა</a>
			<button type="button" class="btn primary" id="doneClose">დახურვა</button>
		</div>
	</div>

	<div id="confirmModal" class="modal hidden">
		<div class="modal-box">
			<div class="modal-head" id="confirmHead">გაიგზავნოს გადაცვლის მოთხოვნა?</div>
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
			<h2>ამ დილის გადაცვლის მოთხოვნები</h2>
			<div class="reqs">
				<?php foreach ($history as $r): ?>
					<div class="rq">
						<span class="status <?= PropertyExchange::statusClass($r['STATUS']) ?>"><?= $h($r['STATUS']) ?></span>
						<b>#<?= (int)$r['ID'] ?></b>
						<span class="m"><?= $h(ContractCancel::dateOut(substr($r['REQUEST_DATE'], 0, 10))) ?></span>
						<span><?= $h($r['OLD_PROPERTY'] . ' -> ' . $r['NEW_PROPERTY']) ?></span>
						<a href="/custom/exchange/view.php?id=<?= (int)$r['ID'] ?>" data-slider="1" style="margin-left:auto">დეტალურად</a>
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
	var MODE = <?= json_encode($mode) ?>;
	var MAX_FILES = <?= (int)PropertyExchange::MAX_FILES ?>;
	var OLD = <?= json_encode($p ? ['type' => $p['productType'], 'block' => $p['block'], 'project' => $p['project'], 'area' => $p['totalArea'], 'price' => $p['contractPrice'], 'text' => ContractCancel::propertyText($p)] : null, JSON_UNESCAPED_UNICODE) ?>;
	var APPROVERS1 = <?= json_encode(ContractCancel::usersText(PropertyExchange::APPROVERS_1), JSON_UNESCAPED_UNICODE) ?>;
	var STAGE = <?= json_encode($flow['stage']) ?>;
	var INPUT = <?= json_encode((object)$flow['input'], JSON_UNESCAPED_UNICODE) ?>;
	var DOCS = <?= json_encode($docsJs, JSON_UNESCAPED_UNICODE) ?>;
	var SAVED = <?= json_encode($draft ? ['old' => $draft['OLD_PROPERTY'], 'new' => $draft['NEW_PROPERTY'], 'newPrice' => (float)$draft['NEW_PRICE'], 'priceDiff' => (float)$draft['PRICE_DIFF'], 'result' => (float)$draft['RESULT_AMOUNT'], 'verdict' => $draft['RESULT'], 'reason' => $draft['REASON']] : null, JSON_UNESCAPED_UNICODE) ?>;

	var $ = function (id) { return document.getElementById(id); };
	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function money(v) {
		v = Number(v) || 0;
		return (v < 0 ? '-$' : '$') + Math.abs(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
	}
	function signed(v) { v = Number(v) || 0; return (v > 0 ? '+' : '') + money(v); }
	function num(v) { v = Number(v) || 0; return (Math.round(v * 100) / 100).toString(); }
	function signedNum(v) { v = Number(v) || 0; return (v > 0 ? '+' : (v < 0 ? '-' : '')) + num(Math.abs(v)); }
	function cls(v) { v = Number(v) || 0; return v > 0.004 ? 'plus' : (v < -0.004 ? 'minus' : ''); }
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

	var formError = $('formError');
	function showError(msg) {
		formError.textContent = msg;
		formError.classList.remove('hidden');
		formError.scrollIntoView({ behavior: 'smooth', block: 'center' });
	}
	function post(fd, url) {
		fd.append('sessid', SESSID);
		fd.append('dealId', String(DEAL_ID));
		return fetch(url || '/custom/exchange/api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); });
	}
	function filesOk(input) {
		if (input && input.files.length > MAX_FILES) {
			showError('მაქსიმუმ ' + MAX_FILES + ' ფაილი.');
			return false;
		}
		return true;
	}
	function done(title, text, viewUrl) {
		try { localStorage.setItem('propertyExchange:done', String(Date.now())); } catch (e) {}
		$('formArea').classList.add('hidden');
		$('doneTitle').textContent = title;
		$('doneText').textContent = text;
		if (viewUrl) {
			$('doneView').setAttribute('href', viewUrl);
		} else {
			$('doneView').classList.add('hidden');
		}
		$('doneArea').classList.remove('hidden');
	}
	$('doneClose').addEventListener('click', closeSlider);
	$('confirmNo').addEventListener('click', function () { $('confirmModal').classList.add('hidden'); });
	var confirmAction = null;
	$('confirmYes').addEventListener('click', function () {
		if (confirmAction) confirmAction(this);
	});
	function confirmBox(head, html, action) {
		$('confirmHead').textContent = head;
		$('confirmBody').innerHTML = html;
		confirmAction = action;
		$('confirmModal').classList.remove('hidden');
	}

	// ================================================== მოთხოვნა
	var items = [];
	var selected = null;
	var calcFresh = false;
	var lastCalc = null;
	var picker = $('picker');
	var newPrice = $('newPrice');
	var oldCurrentPrice = $('oldCurrentPrice');
	var calcBox = $('calcBox');
	var submitBtn = $('submitBtn');

	function setStale() {
		calcFresh = false;
		submitBtn.disabled = true;
		$('submitHint').textContent = 'მონაცემები შეიცვალა - დააჭირეთ „გამოთვლა".';
		if (!calcBox.classList.contains('hidden')) calcBox.classList.add('stale');
	}
	[newPrice, oldCurrentPrice].forEach(function (el) {
		el.addEventListener('input', function () { el.classList.remove('bad'); setStale(); });
	});

	function fillSelect(sel, values, current, allLabel) {
		sel.innerHTML = '<option value="">' + esc(allLabel) + '</option>' + values.map(function (v) {
			return '<option value="' + esc(v) + '"' + (v === current ? ' selected' : '') + '>' + esc(v) + '</option>';
		}).join('');
	}
	function uniq(key) {
		var seen = {};
		items.forEach(function (it) { if (it[key] !== '') seen[it[key]] = true; });
		return Object.keys(seen).sort(function (a, b) {
			var na = parseFloat(a), nb = parseFloat(b);
			return (!isNaN(na) && !isNaN(nb)) ? na - nb : a.localeCompare(b);
		});
	}
	function range(text) {
		text = String(text || '').replace(/\s/g, '');
		if (!text) return null;
		var m = text.match(/^(\d+(?:[.,]\d+)?)(?:-(\d+(?:[.,]\d+)?))?$/);
		if (!m) return null;
		var a = parseFloat(m[1].replace(',', '.'));
		var b = m[2] ? parseFloat(m[2].replace(',', '.')) : a;
		return [Math.min(a, b), Math.max(a, b)];
	}
	function render() {
		var t = $('fType').value, b = $('fBlock').value, sc = $('fSector').value, pr = $('fProject').value;
		var fl = range($('fFloor').value), ar = range($('fArea').value);
		var q = $('fSearch').value.trim().toLowerCase();
		var list = items.filter(function (it) {
			if (t && it.productType !== t) return false;
			if (b && it.block !== b) return false;
			if (sc && it.sector !== sc) return false;
			if (pr && it.project !== pr) return false;
			if (fl) { var f = parseFloat(it.floor); if (isNaN(f) || f < fl[0] || f > fl[1]) return false; }
			if (ar && (it.totalArea < ar[0] || it.totalArea > ar[1])) return false;
			if (q && String(it.number).toLowerCase().indexOf(q) === -1) return false;
			return true;
		});
		var s = $('fSort').value;
		list.sort(function (x, y) {
			if (s === 'price') return x.price - y.price;
			if (s === 'priceDesc') return y.price - x.price;
			if (s === 'area') return x.totalArea - y.totalArea;
			if (s === 'areaDesc') return y.totalArea - x.totalArea;
			return (parseFloat(x.floor) || 0) - (parseFloat(y.floor) || 0) || String(x.number).localeCompare(String(y.number), undefined, { numeric: true });
		});
		$('pickerCount').textContent = 'ნაჩვენებია ' + Math.min(list.length, 300) + ' / ' + list.length + ' (სულ თავისუფალი: ' + items.length + ')';
		if (!list.length) {
			picker.innerHTML = '<div class="empty">ფილტრით თავისუფალი ქონება ვერ მოიძებნა.</div>';
			return;
		}
		var html = '<table class="tbl"><thead><tr><th>№</th><th>ტიპი</th><th>პროექტი</th><th>ბლოკი</th><th>სექტორი</th><th class="r">სართ.</th>'
			+ '<th class="r">ფართი</th><th class="r">ფასი</th><th class="r">კვ.მ</th><th class="r">სხვაობა ფასში</th><th class="r">ფართში</th></tr></thead><tbody>';
		list.slice(0, 300).forEach(function (it) {
			var pd = it.price - (OLD ? OLD.price : 0);
			var ad = it.totalArea - (OLD ? OLD.area : 0);
			html += '<tr data-id="' + it.id + '"' + (selected && selected.id === it.id ? ' class="sel"' : '') + '>'
				+ '<td><b>' + esc(it.number) + '</b></td><td>' + esc(it.productType) + '</td><td>' + esc(it.project) + '</td>'
				+ '<td>' + esc(it.block) + '</td><td>' + esc(it.sector || '') + '</td><td class="r">' + esc(it.floor) + '</td>'
				+ '<td class="r">' + num(it.totalArea) + ' მ²</td><td class="r">' + money(it.price) + '</td><td class="r">' + money(it.kvmPrice) + '</td>'
				+ '<td class="r ' + cls(pd) + '">' + signed(pd) + '</td><td class="r ' + cls(ad) + '">' + signedNum(ad) + '</td></tr>';
		});
		picker.innerHTML = html + '</tbody></table>';
	}
	picker.addEventListener('click', function (e) {
		var tr = e.target.closest ? e.target.closest('tr[data-id]') : null;
		if (!tr) return;
		var id = parseInt(tr.getAttribute('data-id'), 10);
		selected = items.filter(function (it) { return it.id === id; })[0] || null;
		if (!selected) return;
		newPrice.value = selected.price > 0 ? selected.price.toFixed(2) : '';
		$('newPriceHint').textContent = 'პროდუქტის საწყისი ფასია ' + money(selected.price) + (selected.kvmPrice ? ' (კვ.მ ' + money(selected.kvmPrice) + ')' : '') + '. ფასდაკლების შემთხვევაში შეამცირეთ.';
		var areas = [];
		if (selected.livingArea) areas.push('საცხოვრებელი ' + num(selected.livingArea) + ' მ²');
		if (selected.balconyArea) areas.push('აივანი ' + num(selected.balconyArea) + ' მ²');
		$('chosen').innerHTML = '<div class="ttl">არჩეული: ' + esc(selected.productType) + ' #' + esc(selected.number) + ', ბლოკი ' + esc(selected.block) + (selected.sector ? ', სექტორი ' + esc(selected.sector) : '')
			+ ', სართული ' + esc(selected.floor) + (selected.project ? ' (' + esc(selected.project) + ')' : '') + '</div>'
			+ '<div>ფართი: <b>' + num(selected.totalArea) + ' მ²</b>' + (areas.length ? ' (' + areas.join(', ') + ')' : '')
			+ '</div>'
			+ '<div>საწყისი ფასი: <b>' + money(selected.price) + '</b>' + (selected.kvmPrice ? ' &middot; კვ.მ ' + money(selected.kvmPrice) : '') + '</div>';
		$('chosen').classList.remove('hidden');
		render();
		setStale();
		$('calcHint').textContent = 'დააჭირეთ „გამოთვლა".';
	});
	['fType', 'fBlock', 'fSector', 'fProject', 'fSort'].forEach(function (id) { $(id).addEventListener('change', render); });
	['fFloor', 'fArea', 'fSearch'].forEach(function (id) { $(id).addEventListener('input', render); });

	var fd0 = new FormData();
	fd0.append('action', 'products');
	post(fd0).then(function (res) {
		if (!res || !res.ok) { picker.innerHTML = '<div class="empty">' + esc((res && res.error) || 'შეცდომა.') + '</div>'; return; }
		items = res.items || [];
		var types = uniq('productType');
		fillSelect($('fType'), types, OLD && types.indexOf(OLD.type) !== -1 ? OLD.type : '', 'ყველა');
		fillSelect($('fBlock'), uniq('block'), '', 'ყველა');
		fillSelect($('fSector'), uniq('sector'), '', 'ყველა');
		var projects = uniq('project');
		fillSelect($('fProject'), projects, OLD && projects.indexOf(OLD.project) !== -1 ? OLD.project : '', 'ყველა');
		render();
		prefill();
	}).catch(function () { picker.innerHTML = '<div class="empty">სერვერთან კავშირი ვერ მოხერხდა.</div>'; });

	// ---- გამოთვლა
	function renderCalc(res) {
		var c = res.calc, o = res.old, n = res.new;
		var row = function (label, a, b, d, isMoney) {
			var f = isMoney ? money : function (v) { return num(v) + ' მ²'; };
			var df = isMoney ? signed : function (v) { return signedNum(v) + ' მ²'; };
			return '<tr><td>' + label + '</td><td class="r">' + (a ? f(a) : '-') + '</td><td class="r">' + (b ? f(b) : '-') + '</td>'
				+ '<td class="r ' + cls(d) + '">' + (d !== null ? df(d) : '') + '</td></tr>';
		};
		var html = '<div class="verdict ' + c.verdict + '"><span class="badge">' + esc(c.verdictLabel) + '</span>'
			+ '<span>გადაცვლა: ' + esc(o.text) + ' &rarr; ' + esc(n.text) + '</span><span class="amt">' + signed(c.result) + '</span></div>';
		html += '<div class="tbl-wrap" style="max-height:none"><table class="tbl cmp"><thead><tr><th></th><th class="r">არსებული</th><th class="r">ახალი</th><th class="r">სხვაობა</th></tr></thead><tbody>'
			+ row('საერთო ფართი', c.oldArea, c.newArea, c.areaDiff, false)
			+ row('ხელშეკრულების / ახალი ფასი', c.oldPrice, c.newPrice, c.priceDiff, true)
			+ row('კვ.მ ფასი', c.oldKvm, c.newKvm, c.kvmDiff, true)
			+ row('მიმდინარე / საწყისი ფასი', c.oldCurrent, c.newList, null, true)
			+ '</tbody></table></div>';
		html += '<div class="stats" style="margin-top:12px">'
			+ '<div class="stat"><div class="l">ძველი პროდუქტის გადაფასება</div><div class="n ' + cls(c.appreciation) + '">' + signed(c.appreciation) + '</div><div class="d">მიმდინარე - ხელშეკრულების ფასი</div></div>'
			+ '<div class="stat"><div class="l">ახალი პროდუქტი საწყის ფასთან</div><div class="n ' + cls(c.newDiscount) + '">' + signed(c.newDiscount) + '</div><div class="d">ახალი ფასი - საწყისი ფასი</div></div>'
			+ '<div class="stat"><div class="l">გადახდილი (ჩასათვლელი)</div><div class="n">' + money(c.paid) + '</div><div class="d">ძირი ' + money(c.paidPrincipal) + ', პროცენტი ' + money(c.paidInterest) + '</div></div>'
			+ '<div class="stat hl"><div class="l">ახალ ქონებაზე დარჩენილი</div><div class="n">' + money(c.clientPays) + '</div><div class="d">სრული ჩათვლისას; საბოლოოს ადგენს მენეჯმენტი</div></div>'
			+ '</div>';
		html += '<ul class="calc-lines">' + c.lines.map(function (l) { return '<li>' + esc(l) + '</li>'; }).join('') + '</ul>';
		calcBox.innerHTML = html;
		calcBox.classList.remove('hidden', 'stale');
	}
	$('calcBtn').addEventListener('click', function () {
		formError.classList.add('hidden');
		if (!selected) { showError('აირჩიეთ ახალი ქონება სიიდან.'); return; }
		if (!(parseFloat(newPrice.value) > 0)) { newPrice.classList.add('bad'); showError('მიუთითეთ ახალი ქონების ფასი.'); return; }
		var btn = this;
		btn.disabled = true;
		var fd = new FormData();
		fd.append('action', 'calc');
		fd.append('newProductId', String(selected.id));
		fd.append('newPrice', newPrice.value);
		fd.append('oldCurrentPrice', oldCurrentPrice.value);
		post(fd).then(function (res) {
			if (!res || !res.ok) { showError((res && res.error) || 'შეცდომა.'); return; }
			lastCalc = res;
			renderCalc(res);
			calcFresh = true;
			submitBtn.disabled = false;
			$('submitHint').textContent = '';
			$('calcHint').textContent = 'გამოთვლილია ' + new Date().toLocaleTimeString('ka-GE', { hour: '2-digit', minute: '2-digit' }) + '.';
		}).catch(function () { showError('სერვერთან კავშირი ვერ მოხერხდა.'); })
			.then(function () { btn.disabled = false; });
	});

	// ---- ეტაპები
	var reason = $('reason');
	var termsType = $('termsType');
	var termsText = $('termsText');
	var nextBtn = $('nextBtn');
	var sendBtn = $('sendBtn');
	var backBtn = $('backBtn');
	var signedFile = $('signedFile');
	var confirmSigned = $('confirmSigned');
	var step = 1;
	[reason, termsType, termsText].forEach(function (el) {
		el.addEventListener('input', function () { el.classList.remove('bad'); });
		el.addEventListener('change', function () { el.classList.remove('bad'); });
	});
	function formLocked() { return STAGE === 'document'; }

	// შენახული მოთხოვნით ფორმის შევსება (ეტაპზე „form" დაბრუნებისას)
	function prefill() {
		if (!INPUT || !INPUT.newProductId) return;
		var it = items.filter(function (x) { return x.id === INPUT.newProductId; })[0];
		if (it) {
			var tr = picker.querySelector('tr[data-id="' + it.id + '"]');
			selected = it;
			if (tr) tr.click();
		}
		if (+INPUT.newPrice > 0) newPrice.value = INPUT.newPrice;
		if (+INPUT.oldCurrentPrice > 0) oldCurrentPrice.value = INPUT.oldCurrentPrice;
		termsType.value = INPUT.termsType || '';
		$('termsMonths').value = +INPUT.termsMonths > 0 ? INPUT.termsMonths : '';
		termsText.value = INPUT.termsText || '';
		reason.value = INPUT.reason || '';
		$('comment').value = INPUT.comment || '';
		setStale();
	}

	function renderDocs() {
		$('docList').innerHTML = DOCS.map(function (d) {
			return '<div class="doc"><span class="doc-ic">&#128196;</span><div><a href="' + esc(d.url) + '">' + esc(d.name) + '</a>' +
				'<div class="hint">' + esc(d.at) + '</div></div><a class="btn ghost small" href="' + esc(d.url) + '">ჩამოტვირთვა</a></div>';
		}).join('');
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
		if ($('savedBox')) $('savedBox').classList.toggle('hidden', n === 1);
		Array.prototype.forEach.call(document.querySelectorAll('#stepper .st'), function (el) {
			var i = parseInt(el.getAttribute('data-step'), 10);
			var locked = i === 1 && formLocked();
			el.classList.toggle('on', i === n);
			el.classList.toggle('done', i < n && !locked);
			el.classList.toggle('locked', i < n && locked);
		});
		backBtn.classList.toggle('hidden', n === 1 || (n === 2 && formLocked()));
		submitBtn.classList.toggle('hidden', n !== 1);
		$('submitHint').classList.toggle('hidden', n !== 1);
		nextBtn.classList.toggle('hidden', n !== 2);
		nextBtn.disabled = !DOCS.length;
		sendBtn.classList.toggle('hidden', n !== 3);
		formError.classList.add('hidden');
		window.scrollTo(0, 0);
	}
	Array.prototype.forEach.call(document.querySelectorAll('#stepper .st'), function (el) {
		el.addEventListener('click', function () {
			if (el.classList.contains('done')) goStep(parseInt(el.getAttribute('data-step'), 10));
		});
	});
	backBtn.addEventListener('click', function () { goStep(step - 1); });
	nextBtn.addEventListener('click', function () { goStep(3); });

	// ეტაპი 1: შენახვა („მომზადება", BP ჯერ არ ეშვება)
	submitBtn.addEventListener('click', function () {
		formError.classList.add('hidden');
		if (!calcFresh || !lastCalc) { showError('ჯერ დააჭირეთ „გამოთვლა".'); return; }
		var bad = null;
		if (!reason.value.trim()) { reason.classList.add('bad'); bad = 'შეავსეთ გადაცვლის მიზეზი.'; }
		if (termsType.value === 'სხვა' && !termsText.value.trim()) { termsText.classList.add('bad'); bad = 'გადახდის ტიპად „სხვა" არის არჩეული - შეავსეთ დამატებითი აღწერა.'; }
		if (!termsType.value) { termsType.classList.add('bad'); bad = 'აირჩიეთ გადახდის ტიპი.'; }
		if (bad) { showError(bad); return; }
		submitBtn.disabled = true;
		var fd = new FormData();
		fd.append('action', 'save_draft');
		fd.append('newProductId', String(selected.id));
		fd.append('newPrice', newPrice.value);
		fd.append('oldCurrentPrice', oldCurrentPrice.value);
		fd.append('termsType', termsType.value);
		fd.append('termsMonths', $('termsMonths').value);
		fd.append('termsText', termsText.value);
		fd.append('reason', reason.value);
		fd.append('comment', $('comment').value);
		post(fd).then(function (res) {
			submitBtn.disabled = false;
			if (!res || !res.ok) { showError((res && res.error) || 'შეცდომა.'); return; }
			var c = lastCalc.calc;
			SAVED = { old: lastCalc.old.text, 'new': lastCalc.new.text, newPrice: c.newPrice, priceDiff: c.priceDiff, result: c.result, verdict: c.verdictLabel, reason: reason.value.trim() };
			STAGE = 'form';
			goStep(2);
		}).catch(function () {
			submitBtn.disabled = false;
			showError('სერვერთან კავშირი ვერ მოხერხდა.');
		});
	});

	// ეტაპი 2: გენერაცია (დოკუმენტი ჩამოსაშლელიდან)
	function syncGen() {
		var on = !!($('docSel') && $('docSel').value);
		Array.prototype.forEach.call(document.querySelectorAll('.gen'), function (b) { b.disabled = !on; });
	}
	if ($('docSel')) $('docSel').addEventListener('change', syncGen);
	Array.prototype.forEach.call(document.querySelectorAll('.gen'), function (btn) {
		btn.addEventListener('click', function () {
			formError.classList.add('hidden');
			if (!$('docSel') || !$('docSel').value) { showError('აირჩიეთ დოკუმენტი.'); return; }
			var all = document.querySelectorAll('.gen');
			Array.prototype.forEach.call(all, function (b) { b.disabled = true; });
			var label = btn.innerHTML;
			btn.innerHTML = 'მზადდება...';
			var fd = new FormData();
			fd.append('action', 'generate');
			fd.append('docId', $('docSel').value);
			fd.append('type', btn.getAttribute('data-type'));
			post(fd, '/custom/exchange/docgen.php').then(function (res) {
				Array.prototype.forEach.call(all, function (b) { b.disabled = false; });
				btn.innerHTML = label;
				if (!res || !res.ok) { showError((res && res.error) || 'შეცდომა.'); return; }
				DOCS.push({ fileId: res.fileId, name: res.name, at: new Date().toLocaleString('ka-GE'), url: res.downloadUrl });
				STAGE = 'document';
				renderDocs();
				goStep(2);
				window.location.href = res.downloadUrl;
			}).catch(function () {
				Array.prototype.forEach.call(all, function (b) { b.disabled = false; });
				btn.innerHTML = label;
				showError('სერვერთან კავშირი ვერ მოხერხდა.');
			});
		});
	});

	// ეტაპი 3: ხელმოწერილი დოკუმენტი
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
	sendBtn.addEventListener('click', function () {
		formError.classList.add('hidden');
		if (!signedFile.files || !signedFile.files[0]) { showError('ატვირთეთ ხელმოწერილი დოკუმენტი.'); return; }
		if (!confirmSigned.checked) { showError('დაადასტურეთ, რომ ატვირთული დოკუმენტი ხელმოწერილია.'); return; }
		var s = SAVED || {};
		confirmBox('გაიგზავნოს გადაცვლის მოთხოვნა?',
			'<p><b>' + esc(s.old) + '</b> &rarr; <b>' + esc(s['new']) + '</b></p>'
			+ '<p>ახალი ფასი: <b>' + money(s.newPrice) + '</b> (სხვაობა ' + signed(s.priceDiff) + ')<br>'
			+ 'მოგება / წაგება: <b>' + esc(s.verdict) + ' (' + signed(s.result) + ')</b></p>'
			+ '<p><b>მიზეზი:</b><br>' + esc(s.reason).replace(/\n/g, '<br>') + '</p>'
			+ '<p><b>ხელმოწერილი დოკუმენტი:</b> ' + esc(signedFile.files[0].name) + '</p>'
			+ '<p class="hint">მოთხოვნა წავა I ეტაპზე (' + esc(APPROVERS1) + '). ახალი ქონება განხილვის დროს დაიჯავშნება; II ეტაპის დასტურის შემდეგ პროდუქტი შეიცვლება იმავე დილზე.</p>',
			function (btn) {
				btn.disabled = true;
				sendBtn.disabled = true;
				var fd = new FormData();
				fd.append('action', 'submit_signed');
				fd.append('signed', signedFile.files[0]);
				fd.append('confirmSigned', 'Y');
				post(fd).then(function (res) {
					$('confirmModal').classList.add('hidden');
					if (!res || !res.ok) { showError((res && res.error) || 'შეცდომა.'); return; }
					done('მოთხოვნა გაიგზავნა', 'მოთხოვნა #' + res.id + ' გაიგზავნა I ეტაპზე. ახალი ქონება დაჯავშნილია განხილვის დროს; II ეტაპის დასტურის შემდეგ პროდუქტი შეიცვლება იმავე დილზე.', res.viewUrl);
				}).catch(function () {
					$('confirmModal').classList.add('hidden');
					showError('სერვერთან კავშირი ვერ მოხერხდა.');
				}).then(function () { btn.disabled = false; sendBtn.disabled = false; });
			});
	});

	renderDocs();
	goStep(STAGE === 'document' ? 3 : (STAGE === 'form' ? 2 : 1));
})();
</script>
</body>
</html>