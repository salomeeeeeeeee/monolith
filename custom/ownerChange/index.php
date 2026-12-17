<?php
/**
 * კლიენტის ცვლილება — 3 ეტაპი (სლაიდერი After Sales დილის ტულბარიდან):
 *  1. ახალი კლიენტი (ძებნა ან ახალი კონტაქტი) -> მონაცემები After Sales დილის ველებში (კონტაქტები არ იცვლება).
 *  2. დოკუმენტის გენერაცია (Disk ფაილი OwnerChange::DOC_ID) -> ჩამოტვირთვა.
 *  3. ბიზნეს-პროცესი 113, დოკუმენტი პარამეტრად (ClientChangeDoc).
 * AJAX: api.php (search / save_client / start_bp), docgen.php (generate / download).
 * ლოგიკა: local/php_interface/owner_change.php.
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
$moduleReady = class_exists('OwnerChange');
$ctx = $moduleReady ? OwnerChange::clientContext($dealId) : null;
$L = $moduleReady ? OwnerChange::labels('client') : ['title' => 'კლიენტის ცვლილება'];

if (!$moduleReady)
{
	$error = 'კლიენტის ცვლილების მოდული არ არის ჩართული (init.php -> owner_change.php).';
}
elseif ($ctx['error'] !== '')
{
	$error = $ctx['error'];
}
elseif (!OwnerChange::canUse($userId, $ctx))
{
	$error = 'კლიენტის ცვლილების უფლება არ გაქვთ.';
}
else
{
	$error = '';
}

$owners = $ctx ? $ctx['owners'] : [];
$propertyText = $ctx ? OwnerChange::propertyText($ctx['property']) : '';
$templates = $error === '' ? OwnerChange::docTemplates($ctx) : [];
// პროცესის მდგომარეობა ინახება სიის ჩანაწერში (არა სესიაში) - პოპაპის ხელახლა გახსნისას ვაგრძელებთ იქიდან, სადაც გავჩერდით
$state = $error === '' ? OwnerChange::clientState($dealId) : ['stage' => '', 'data' => [], 'docs' => [], 'signed' => null, 'sentAt' => ''];
$stage = $state['stage'];
$savedName = $ctx ? $ctx['savedName'] : '';
// '' -> ეტაპი 1, client -> ეტაპი 2, document / sent -> ეტაპი 3
$startStep = $stage === '' ? 1 : ($stage === 'client' ? 2 : 3);
$dlUrl = function ($fid) use ($dealId) {
	return '/custom/ownerchange/docgen.php?action=download&dealId=' . $dealId . '&fileId=' . (int)$fid . '&sessid=' . bitrix_sessid();
};
$docsJs = [];
foreach ((array)$state['docs'] as $doc)
{
	$docsJs[] = ['fileId' => (int)$doc['fileId'], 'name' => (string)$doc['name'], 'downloadUrl' => $dlUrl($doc['fileId'])];
}
$signedJs = $state['signed'] ? ['name' => (string)$state['signed']['name'], 'downloadUrl' => $dlUrl($state['signed']['fileId']), 'at' => (string)($state['signed']['at'] ?? '')] : null;
$maxMb = $moduleReady ? (int)round(OwnerChange::MAX_FILE_SIZE / 1048576) : 25;
$signedExt = $moduleReady ? OwnerChange::SIGNED_EXTENSIONS : ['pdf'];
$tplJs = array_map(function ($t) {
	return ['id' => $t['ID'], 'name' => $t['display_name'], 'langs' => array_values($t['filter_langs'])];
}, $templates);

$calendarIcon = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>';
?><!DOCTYPE html>
<html lang="ka">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h($L['title']) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Georgian:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
:root {
	--bg: #eef2f5;
	--card: #ffffff;
	--text: #102030;
	--muted: #5e6e7e;
	--faint: #9aa8b5;
	--line: #e1e7ed;
	--line-strong: #cfd8e1;
	--navy: #0f2a44;
	--navy2: #17466b;
	--accent: #0d9488;
	--accent2: #0f766e;
	--accent-bg: #ecfaf7;
	--accent-soft: #c8efe8;
	--accent-ring: rgba(13, 148, 136, .2);
	--blue: #0d9488;
	--red: #c92a2a;
	--red-bg: #fdeeee;
	--green: #12805c;
	--green-bg: #e7f6ef;
	--orange: #a35a00;
	--orange-bg: #fff4e0;
	--radius: 12px;
	--shadow: 0 1px 2px rgba(16, 32, 48, .04), 0 6px 24px rgba(16, 32, 48, .06);
	--shadow-lg: 0 24px 60px rgba(16, 32, 48, .22);
}
* { box-sizing: border-box; }
html { scroll-behavior: smooth; }
body { margin: 0; background: var(--bg); color: var(--text); font: 14px/1.5 "Noto Sans Georgian", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; -webkit-font-smoothing: antialiased; }
.wrap { max-width: 1040px; margin: 0 auto; padding: 24px 20px 0; }
a { color: var(--accent); text-decoration: none; }
a:hover { text-decoration: underline; }
.hint { color: var(--muted); font-size: 12px; }

/* ── სათაური ── */
.hero { position: relative; overflow: hidden; display: flex; gap: 16px; align-items: center; padding: 20px 24px 20px 28px; margin-bottom: 18px; border-radius: 12px; color: #fff;
	background: linear-gradient(120deg, var(--navy) 0%, var(--navy2) 100%); box-shadow: 0 10px 28px rgba(15, 42, 68, .25); }
.hero::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 5px; background: linear-gradient(180deg, #2dd4bf 0%, var(--accent) 100%); }
.hero::after { content: ""; position: absolute; right: 0; top: 0; bottom: 0; width: 38%; pointer-events: none;
	background: repeating-linear-gradient(135deg, rgba(255, 255, 255, .035) 0 2px, transparent 2px 14px); }
.hero-ic { flex: none; width: 50px; height: 50px; border-radius: 10px; display: flex; align-items: center; justify-content: center; color: #fff; background: rgba(255, 255, 255, .16); border: 1px solid rgba(255, 255, 255, .25); backdrop-filter: blur(4px); }
h1 { font-size: 22px; font-weight: 700; letter-spacing: -.01em; margin: 0 0 8px; }
.sub { display: flex; flex-wrap: wrap; gap: 6px; }
.chip { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 6px; font-size: 12px; font-weight: 500; background: rgba(255, 255, 255, .16); border: 1px solid rgba(255, 255, 255, .22); color: #fff; }
.chip a { color: #fff; font-weight: 600; text-decoration: none; }
.chip a:hover { text-decoration: underline; }
.chip.strong { background: #2dd4bf; color: var(--navy); border-color: #2dd4bf; font-weight: 700; }

/* ── ბარათები ── */
.card { background: var(--card); border: 1px solid var(--line); border-top: 3px solid var(--navy); border-radius: var(--radius); padding: 18px 22px 20px; margin-bottom: 16px; box-shadow: var(--shadow); }
.card h2 { font-size: 16px; font-weight: 700; color: var(--navy); margin: 0 0 18px; padding-bottom: 12px; border-bottom: 1px solid var(--line); display: flex; align-items: center; gap: 10px; }
.card h2 .num { flex: none; display: inline-flex; width: 28px; height: 28px; border-radius: 50%; color: var(--accent); font-size: 13px; font-weight: 700; align-items: center; justify-content: center;
	background: var(--accent-bg); border: 2px solid var(--accent); }
.card h2 .note { margin-left: auto; font-size: 12px; font-weight: 400; color: var(--muted); }

/* ── მიმდინარე კლიენტები ── */
.owners { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 12px; }
.owner { position: relative; display: block; border: 1px solid var(--line); border-radius: 14px; padding: 16px; background: #f7fafc; cursor: default; transition: border-color .15s, box-shadow .15s, background .15s; }
.owners.multi .owner { cursor: pointer; }
.owners.multi .owner:hover { border-color: var(--accent-soft); box-shadow: 0 4px 14px rgba(13, 148, 136, .08); }
.owner.on { border-color: var(--accent); background: var(--accent-bg); box-shadow: 0 0 0 3px var(--accent-ring); }
.owner input[type=checkbox] { position: absolute; top: 16px; right: 16px; width: 18px; height: 18px; accent-color: var(--accent); }
.owner-head { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; padding-right: 26px; }
.avatar { flex: none; width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 14px; color: #fff; background: linear-gradient(135deg, var(--navy2) 0%, var(--navy) 100%); }
.avatar.new { color: var(--green); background: #d3f0e2; }
.owner-name { font-weight: 600; font-size: 15px; }
.owner-name a { color: inherit; }
.owner-name a:hover { color: var(--accent); text-decoration: none; }
.tag { display: inline-block; margin-left: 6px; padding: 2px 9px; border-radius: 999px; font-size: 11px; font-weight: 600; background: #e8eef3; color: var(--muted); vertical-align: middle; }
.tag.primary { background: var(--accent-soft); color: var(--accent); }
.tag.chg { background: var(--orange-bg); color: var(--orange); }
.tag.add { background: var(--green-bg); color: var(--green); }
.kv { display: grid; grid-template-columns: 170px 1fr; gap: 6px 12px; font-size: 13px; padding-top: 12px; border-top: 1px dashed var(--line-strong); }
.kv .k { color: var(--muted); }
.kv .v { word-break: break-word; font-weight: 500; }
.kv .v.empty { color: var(--faint); font-weight: 400; }

/* ── ახალი კლიენტი ── */
.seg { display: inline-flex; padding: 4px; border-radius: 10px; background: #e8eef3; margin-bottom: 16px; }
.seg button { border: 0; background: none; font: inherit; font-weight: 500; color: var(--muted); padding: 8px 16px; border-radius: 9px; cursor: pointer; display: inline-flex; align-items: center; gap: 7px; transition: background .15s, color .15s; }
.seg button:hover { color: var(--text); }
.seg button.on { background: var(--navy); color: #fff; box-shadow: 0 1px 3px rgba(16, 32, 48, .12); }
.search { position: relative; }
.search svg.ic { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--faint); }
.search input { padding-left: 42px !important; height: 48px; font-size: 15px !important; border-radius: 12px !important; }
.search .spin { position: absolute; right: 14px; top: 50%; width: 18px; height: 18px; margin-top: -9px; border: 2px solid var(--accent-soft); border-top-color: var(--accent); border-radius: 50%; animation: spin .7s linear infinite; display: none; }
.search.busy .spin { display: block; }
@keyframes spin { to { transform: rotate(360deg); } }
.results { margin-top: 10px; border: 1px solid var(--line); border-radius: 12px; overflow: hidden; max-height: 360px; overflow-y: auto; box-shadow: var(--shadow); }
.results:empty { display: none; }
.res { display: flex; align-items: center; gap: 12px; padding: 11px 14px; border-bottom: 1px solid var(--line); cursor: pointer; background: #fff; transition: background .12s; }
.res:last-child { border-bottom: 0; }
.res:hover { background: var(--accent-bg); }
.res:hover .pick { transform: translateX(2px); }
.res.dis { cursor: not-allowed; opacity: .5; background: #f7f9fb; }
.res .main { flex: 1; min-width: 0; }
.res .nm { font-weight: 600; }
.res .nm .id { color: var(--faint); font-weight: 500; font-size: 12px; margin-left: 4px; }
.res .meta { color: var(--muted); font-size: 12px; display: flex; flex-wrap: wrap; gap: 2px 10px; margin-top: 2px; }
.res .pick { flex: none; color: var(--accent); font-weight: 600; font-size: 13px; transition: transform .15s; }
.res-empty { padding: 18px; color: var(--muted); text-align: center; background: #fff; }
.picked { display: flex; align-items: center; gap: 12px; padding: 14px 16px; border: 1px solid var(--accent-soft); background: var(--accent-bg); border-radius: 14px; margin-bottom: 16px; }
.picked .main { flex: 1; }
.picked .nm { font-weight: 600; font-size: 15px; }
.dup { margin-top: 12px; padding: 12px 14px; border-radius: 12px; background: var(--orange-bg); border: 1px solid #ffe1ad; color: var(--orange); font-size: 13px; }
.dup .row { display: flex; align-items: center; gap: 10px; margin-top: 8px; color: var(--text); }

/* შედარების ცხრილი */
.cmp { width: 100%; border-collapse: separate; border-spacing: 0; margin-top: 4px; border: 1px solid var(--line); border-radius: 12px; overflow: hidden; }
.cmp th { text-align: left; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); padding: 10px 12px; border-bottom: 1px solid var(--line); background: #f4f7fa; }
.cmp td { padding: 7px 12px; border-bottom: 1px solid var(--line); vertical-align: middle; }
.cmp tr:last-child td { border-bottom: 0; }
.cmp td.lbl { width: 170px; font-weight: 500; white-space: nowrap; }
.cmp td.old { width: 32%; color: var(--muted); font-size: 13px; word-break: break-word; background: #f8fafc; }
.cmp td.lbl .req { color: var(--red); }
.cmp tr.changed td.new input { border-color: #f0b75a; background: #fffaf0; }
.cmp .fnote { font-size: 11px; color: var(--muted); margin-top: 3px; }
.cmp .fnote:empty { display: none; }
.cmp .fnote.chg { color: var(--orange); }
.cmp .fnote.add { color: var(--green); }
.cmp th.arrow, .cmp td.arrow { width: 24px; padding: 0; text-align: center; color: var(--faint); background: #f8fafc; }

/* ველები */
label { display: block; font-weight: 500; margin-bottom: 6px; }
label .req { color: var(--red); }
input[type=text], input[type=email], input[type=search], textarea, select {
	width: 100%; padding: 9px 12px; border: 1px solid var(--line-strong); border-radius: 10px; font: inherit; color: inherit; background: #fff; transition: border-color .15s, box-shadow .15s;
}
input[type=text]:hover, input[type=email]:hover, input[type=search]:hover, textarea:hover { border-color: #b7c4d0; }
textarea { min-height: 88px; resize: vertical; }
input:focus, textarea:focus, select:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px var(--accent-ring); }
input.bad { border-color: var(--red) !important; background: #fff6f6 !important; box-shadow: 0 0 0 3px rgba(201, 42, 42, .12) !important; }
.field { margin-bottom: 16px; }
.grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0 14px; }
.dfield { position: relative; }
.dfield .dtext { padding-right: 38px; }
.dfield .dtext.bad { border-color: var(--red); }
.dfield input.dnat { position: absolute; right: 0; bottom: 0; width: 1px; height: 1px; padding: 0; border: 0; opacity: 0; pointer-events: none; }
.dfield .dbtn { position: absolute; right: 6px; top: 50%; transform: translateY(-50%); display: flex; padding: 5px; border: 0; border-radius: 6px; background: none; color: var(--muted); cursor: pointer; }
.dfield .dbtn:hover { color: var(--accent); background: var(--accent-bg); }

/* ფაილები */
.drop { border: 2px dashed var(--line-strong); border-radius: 14px; padding: 22px; text-align: center; color: var(--muted); cursor: pointer; background: #f8fafc; transition: border-color .15s, background .15s, color .15s; }
.drop:hover, .drop.over { border-color: var(--accent); background: var(--accent-bg); color: var(--accent); }
.drop b { color: var(--accent); }
.flist { margin-top: 10px; display: flex; flex-direction: column; gap: 6px; }
.flist:empty { display: none; }
.fitem { display: flex; align-items: center; gap: 10px; padding: 9px 12px; border: 1px solid var(--line); border-radius: 10px; font-size: 13px; background: #fff; }
.fitem::before { content: ""; flex: none; width: 8px; height: 8px; border-radius: 50%; background: var(--accent); opacity: .6; }
.fitem .fn { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 500; }
.fitem .fs { color: var(--muted); font-size: 12px; }
.fitem button { border: 0; background: none; color: var(--faint); cursor: pointer; font-size: 18px; line-height: 1; padding: 0 2px; border-radius: 6px; }
.fitem button:hover { color: var(--red); background: var(--red-bg); }

.others { display: flex; flex-direction: column; gap: 6px; }
.others label { display: flex; align-items: center; gap: 10px; font-weight: 400; padding: 10px 14px; border: 1px solid var(--line); border-radius: 10px; cursor: pointer; margin: 0; transition: border-color .15s, background .15s; }
.others label:hover { border-color: var(--accent-soft); background: var(--accent-bg); }
.others input { width: 16px; height: 16px; accent-color: var(--accent); }
.notify { display: flex; gap: 12px; align-items: flex-start; padding: 12px 14px; border-radius: 12px; background: var(--accent-bg); border: 1px solid var(--accent-soft); font-size: 13px; }
.notify svg { flex: none; color: var(--accent); margin-top: 1px; }

/* ღილაკები */
.btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; height: 42px; padding: 0 22px; border-radius: 8px; border: none; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none !important; transition: transform .12s, box-shadow .15s, background .15s, opacity .15s; }
.btn.primary { background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 100%); color: #fff; box-shadow: 0 6px 18px rgba(13, 148, 136, .32); }
.btn.primary:hover { transform: translateY(-1px); box-shadow: 0 10px 24px rgba(13, 148, 136, .38); }
.btn.primary:active { transform: translateY(0); }
.btn.ghost { background: #e8eef3; color: var(--text); }
.btn.ghost:hover { background: #dde5ec; }
.btn.link { background: none; color: var(--accent); padding: 0 6px; height: auto; }
.btn.small { height: 32px; padding: 0 12px; font-size: 13px; border-radius: 9px; }
.btn:disabled { opacity: .55; cursor: default; transform: none !important; }
.actions { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
/* ქვედა ფიქსირებული ზოლი */
.actions.sticky-bar { position: sticky; bottom: 0; z-index: 20; margin: 4px -20px 0; padding: 14px 20px 18px; background: rgba(238, 242, 245, .9); backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); border-top: 1px solid var(--line); }
.alert { padding: 13px 16px; border-radius: 12px; margin-bottom: 16px; font-weight: 500; }
.alert.err { background: var(--red-bg); color: var(--red); border: 1px solid #f7cfcf; }
.alert.ok { background: var(--green-bg); color: var(--green); border: 1px solid #bfe6d3; }
.alert.warn { background: var(--orange-bg); color: var(--orange); border: 1px solid #ffe1ad; }
.hidden { display: none !important; }

/* დადასტურების ფანჯარა */
.modal { position: fixed; inset: 0; background: rgba(10, 25, 40, .55); backdrop-filter: blur(3px); display: flex; align-items: center; justify-content: center; padding: 16px; z-index: 100; animation: fade .15s ease-out; }
.modal-box { width: 100%; max-width: 580px; background: #fff; border-radius: 14px; box-shadow: var(--shadow-lg); overflow: hidden; animation: pop .18s ease-out; }
@keyframes fade { from { opacity: 0; } }
@keyframes pop { from { opacity: 0; transform: translateY(8px) scale(.98); } }
.modal-head { padding: 18px 22px; font-size: 17px; font-weight: 700; color: #fff; background: linear-gradient(120deg, var(--navy) 0%, var(--navy2) 100%); }
.modal-body { padding: 18px 22px; max-height: 60vh; overflow-y: auto; }
.modal-foot { padding: 14px 22px; display: flex; justify-content: flex-end; gap: 10px; background: #f7f9fb; border-top: 1px solid var(--line); }
.swap { display: flex; align-items: stretch; gap: 12px; margin: 2px 0 16px; }
.swap .p { flex: 1; padding: 12px 14px; border-radius: 12px; border: 1px solid var(--line); min-width: 0; }
.swap .p .l { font-size: 11px; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: .04em; }
.swap .p .n { font-weight: 700; margin-top: 3px; }
.swap .p.old { background: #f7f9fb; }
.swap .p.new { border-color: #b8e3cd; background: var(--green-bg); }
.swap .ar { flex: none; align-self: center; width: 34px; height: 34px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #fff; background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 100%); }
.swap .ar svg { width: 18px; height: 18px; }
.mlist { margin: 0; padding-left: 18px; }
.mlist li { margin-bottom: 5px; }
.mlist li::marker { color: var(--accent); }

/* შედეგი */
.done { text-align: center; padding: 36px 22px; }
.done .ok-ic { width: 72px; height: 72px; border-radius: 50%; margin: 0 auto 16px; display: flex; align-items: center; justify-content: center; background: var(--green-bg); color: var(--green); box-shadow: 0 0 0 10px rgba(18, 128, 92, .07); animation: pop .25s ease-out; }
.done h2 { justify-content: center; font-size: 20px; }
.done .lines { text-align: left; max-width: 560px; margin: 0 auto 18px; padding: 14px 18px; border-radius: 12px; background: #f7f9fb; border: 1px solid var(--line); }
.done .actions { justify-content: center; }

.hist { margin-top: 2px; }
.hist summary { cursor: pointer; color: var(--accent); font-weight: 600; }
.hist ul { list-style: none; padding: 0 0 0 16px; margin: 12px 0 0; border-left: 2px solid var(--accent-soft); }
.hist li { position: relative; margin-bottom: 10px; font-size: 13px; }
.hist li::before { content: ""; position: absolute; left: -22px; top: 6px; width: 10px; height: 10px; border-radius: 50%; background: #fff; border: 2px solid var(--accent); }
.hist li .t { color: var(--muted); font-size: 12px; }
.history-wrap { margin-bottom: 28px; }

@media (max-width: 640px) {
	.wrap { padding: 14px 12px 0; }
	.hero { padding: 18px; border-radius: 16px; }
	.card { padding: 16px; }
	.cmp td.old, .cmp th.old, .cmp .arrow { display: none; }
	.cmp td.lbl { width: 120px; white-space: normal; }
	.kv { grid-template-columns: 120px 1fr; }
	.actions.sticky-bar { margin: 4px -12px 0; padding: 12px; }
	.swap { flex-direction: column; }
	.swap .ar { transform: rotate(90deg); }
}

/* ── ეტაპები ── */
.stepper { display: flex; gap: 0; margin: 0 0 18px; padding: 6px; background: var(--card); border: 1px solid var(--line); border-radius: 12px; box-shadow: var(--shadow); counter-reset: st; }
.stepper .st { flex: 1; display: flex; align-items: center; gap: 10px; padding: 10px 14px; border-radius: 8px; color: var(--faint); font-weight: 600; font-size: 13px; position: relative; }
.stepper .st + .st::before { content: ""; position: absolute; left: -6px; top: 50%; width: 12px; height: 2px; background: var(--line-strong); }
.stepper .st .n { flex: none; width: 26px; height: 26px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 12px; border: 2px solid var(--line-strong); color: var(--faint); background: #fff; }
.stepper .st .t { line-height: 1.25; }
.stepper .st .t small { display: block; font-weight: 400; font-size: 11px; color: var(--faint); }
.stepper .st.on { background: var(--accent-bg); color: var(--navy); }
.stepper .st.on .n { border-color: var(--accent); color: #fff; background: var(--accent); }
.stepper .st.done { color: var(--navy); cursor: pointer; }
.stepper .st.done .n { border-color: var(--accent); color: var(--accent); background: var(--accent-bg); font-size: 0; }
.stepper .st.done .n::after { content: "✓"; font-size: 13px; }
.stepper .st.done:hover { background: #f4f7fa; }
.step { animation: fade .18s ease-out; }

.saved-banner { display: flex; align-items: center; gap: 12px; padding: 12px 16px; margin-bottom: 16px; border-radius: 12px; background: var(--accent-bg); border: 1px solid var(--accent-soft); }
.saved-banner .main { flex: 1; }
.summary { display: flex; align-items: center; gap: 12px; }
.summary .main { flex: 1; min-width: 0; }
.summary .nm { font-weight: 700; font-size: 15px; color: var(--navy); }

.fmt { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; max-width: 360px; }
.fmt input { position: absolute; opacity: 0; width: 0; height: 0; }
.fmt label { display: flex; align-items: center; justify-content: center; gap: 7px; margin: 0; padding: 10px 14px; border: 1px solid var(--line-strong); border-radius: 8px; background: #fff; font-weight: 600; color: var(--muted); cursor: pointer; transition: all .15s; }
.fmt input:checked + label { border-color: var(--accent); background: var(--accent-bg); color: var(--accent2); box-shadow: 0 0 0 3px var(--accent-ring); }
.docs { display: flex; flex-direction: column; gap: 8px; margin-top: 16px; }
.docs:empty { display: none; }
.doc { display: flex; align-items: center; gap: 12px; padding: 11px 14px; border: 1px solid var(--line); border-radius: 10px; background: #fff; cursor: pointer; margin: 0; font-weight: 400; transition: border-color .15s, background .15s; }
.doc:hover { border-color: var(--accent-soft); }
.doc.on { border-color: var(--accent); background: var(--accent-bg); box-shadow: 0 0 0 3px var(--accent-ring); }
.doc input { width: 16px; height: 16px; accent-color: var(--accent); }
.doc .fn { flex: 1; min-width: 0; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.doc a { flex: none; font-size: 13px; font-weight: 600; }
.bp-box { display: flex; gap: 14px; align-items: flex-start; padding: 16px; border-radius: 12px; background: #f7f9fb; border: 1px solid var(--line); }
.bp-box .ic { flex: none; width: 42px; height: 42px; border-radius: 10px; display: flex; align-items: center; justify-content: center; color: #fff; background: linear-gradient(120deg, var(--navy) 0%, var(--navy2) 100%); }
.bp-box ul { margin: 6px 0 0; padding-left: 18px; }
.bp-box li { margin-bottom: 4px; }
.bp-box code { font-family: ui-monospace, Menlo, monospace; font-size: 12px; padding: 1px 6px; border-radius: 5px; background: #e8eef3; color: var(--navy); }
.actions.sticky-bar .spacer { flex: 1; }
/* ეტაპი 3: ხელმოწერილი დოკუმენტი */
.alert.signed-warn { display: flex; gap: 12px; align-items: flex-start; background: #fff1f0; color: #a61b1b; border: 2px solid #f3a3a3; font-weight: 500; }
.alert.signed-warn svg { flex: none; margin-top: 1px; }
.alert.signed-warn b { font-weight: 800; text-transform: uppercase; letter-spacing: .02em; }
.stepper .st.locked { cursor: not-allowed; }
.stepper .st.locked .n { border-color: var(--line-strong); color: var(--faint); background: #f4f7fa; font-size: 0; }
.stepper .st.locked .n::after { content: "🔒"; font-size: 11px; }
.confirm-row { display: flex; align-items: center; gap: 10px; margin: 14px 0 0; padding: 12px 14px; border: 1px solid var(--line-strong); border-radius: 10px; background: #fff; font-weight: 600; cursor: pointer; }
.confirm-row input { width: 18px; height: 18px; accent-color: var(--accent); flex: none; }
.confirm-row.on { border-color: var(--accent); background: var(--accent-bg); }
.ref-docs { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 14px; }
.ref-docs a { display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border-radius: 8px; border: 1px solid var(--line); background: #f7f9fb; font-size: 13px; font-weight: 500; }
.wait-card { text-align: center; padding: 30px 22px; }
.wait-card .w-ic { width: 66px; height: 66px; border-radius: 50%; margin: 0 auto 14px; display: flex; align-items: center; justify-content: center; background: #fff4e0; color: var(--orange); box-shadow: 0 0 0 10px rgba(163, 90, 0, .07); }
.wait-card .sub { display: block; text-align: center; }
.wait-card h2 { justify-content: center; font-size: 19px; border: 0; padding: 0; margin-bottom: 8px; }
.wait-card .lines { text-align: left; max-width: 560px; margin: 14px auto 10px; padding: 14px 18px; border-radius: 12px; background: #f7f9fb; border: 1px solid var(--line); }
.lock-note { display: flex; gap: 8px; align-items: center; margin-top: 12px; color: var(--muted); font-size: 12px; }

@media (max-width: 640px) {
	.stepper .st .t small { display: none; }
	.stepper .st { padding: 8px; gap: 6px; }
}
</style>
</head>
<body>
<div class="wrap">
	<div class="hero">
		<div class="hero-ic">
			<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="7" r="3.2"/><path d="M2.5 19a5.5 5.5 0 0 1 11 0"/><path d="M15 8h6m0 0-2.5-2.5M21 8l-2.5 2.5"/><path d="M21 15h-6m0 0 2.5-2.5M15 15l2.5 2.5"/></svg>
		</div>
		<div>
			<h1><?= $h($L['title']) ?></h1>
			<div class="sub">
				<?php if ($propertyText !== ''): ?><span class="chip strong"><?= $h($propertyText) ?></span><?php endif; ?>
				<?php if ($ctx && $ctx['asId']): ?><span class="chip">After Sales დილი <a href="/crm/deal/details/<?= (int)$ctx['asId'] ?>/" target="_top">#<?= (int)$ctx['asId'] ?></a></span><?php endif; ?>
				<?php if ($ctx && $ctx['saleId']): ?><span class="chip">გაყიდული დილი <a href="/crm/deal/details/<?= (int)$ctx['saleId'] ?>/" target="_top">#<?= (int)$ctx['saleId'] ?></a></span><?php endif; ?>
			</div>
		</div>
	</div>

<?php if ($error !== ''): ?>
	<div class="alert err"><?= $h($error) ?></div>
<?php else: ?>
	<div id="wizard">
		<div class="stepper" id="stepper">
			<div class="st" data-step="1"><span class="n">1</span><span class="t">ახალი კლიენტი<small>არჩევა და შენახვა</small></span></div>
			<div class="st" data-step="2"><span class="n">2</span><span class="t">დოკუმენტი<small>გენერაცია და ჩამოტვირთვა</small></span></div>
			<div class="st" data-step="3"><span class="n">3</span><span class="t">ხელმოწერილი დოკუმენტი<small>ატვირთვა და გაგზავნა</small></span></div>
		</div>

		<!-- ============ ეტაპი 1 ============ -->
		<div class="step" id="step1">

			<div class="card">
				<h2><?= $h(count($owners) > 1 ? $L['currentPlural'] : $L['current']) ?><span class="note">კონტაქტები დილზე არ იცვლება</span></h2>
				<?php if ($owners): ?>
					<div class="owners" id="owners"></div>
				<?php else: ?>
					<div class="hint">დილზე კონტაქტი არ არის მიბმული.</div><div id="owners" class="hidden"></div>
				<?php endif; ?>
			</div>

			<div class="card">
				<h2><?= $h($L['new']) ?></h2>
				<div class="seg" role="tablist">
					<button type="button" class="on" data-mode="search">
						<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
						არსებული კონტაქტი
					</button>
					<button type="button" data-mode="new">
						<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
						ახალი კონტაქტი
					</button>
				</div>

				<div id="searchPane">
					<div class="search" id="searchBox">
						<svg class="ic" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
						<input type="search" id="q" placeholder="სახელი, გვარი, ID, პირადი ნომერი, პასპორტი, ტელეფონი ან ელფოსტა" autocomplete="off">
						<span class="spin"></span>
					</div>
					<div class="hint" style="margin-top:6px">მინიმუმ 2 სიმბოლო. თუ კონტაქტი არ არის, გადადით „ახალი კონტაქტი"-ზე.</div>
					<div class="results" id="results"></div>
				</div>

				<div class="picked hidden" id="picked">
					<div class="avatar" id="pickedAv"></div>
					<div class="main">
						<div class="nm" id="pickedName"></div>
						<div class="hint" id="pickedMeta"></div>
					</div>
					<button type="button" class="btn ghost small" id="pickedChange">სხვა კონტაქტი</button>
				</div>

				<div id="cmpWrap" class="hidden">
					<table class="cmp">
						<thead><tr><th>ველი</th><th class="old" id="oldHead"><?= $h($L['current']) ?></th><th class="arrow"></th><th><?= $h($L['new']) ?></th></tr></thead>
						<tbody id="cmpBody"></tbody>
					</table>
					<div class="hint" style="margin-top:8px"><span style="color:var(--red)">*</span> სავალდებულოა: სახელი, გვარი, ტელეფონი და პირადი ნომერი ან პასპორტი.
						<span id="existingNote">აქ შეცვლილი მნიშვნელობები ინახება მხოლოდ დილის ველებში — თავად კონტაქტი არ იცვლება.</span></div>
					<div class="dup hidden" id="dupBox"></div>
				</div>
			</div>
		</div>

		<!-- ============ ეტაპი 2 ============ -->
		<div class="step hidden" id="step2">
			<div class="card">
				<div class="summary">
					<div class="avatar new" id="sumAv"></div>
					<div class="main"><div class="hint"><?= $h($L['new']) ?></div><div class="nm" id="sumName"></div><div class="hint" id="sumMeta"></div></div>
					<button type="button" class="btn ghost small" id="changeClientBtn" data-go="1">შეცვლა</button>
				</div>
			</div>
			<div class="card">
				<h2>დოკუმენტის გენერაცია</h2>
				<?php if (!$templates): ?>
					<div class="alert warn" style="margin:0">შაბლონი ვერ მოიძებნა: Disk-ის ფაილი #<?= (int)OwnerChange::DOC_ID ?> არ არსებობს ან წაშლილია.</div>
				<?php else: ?>
					<div class="field">
						<label>შაბლონი</label>
						<div class="doc on" style="cursor:default">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex:none;color:var(--accent)"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg>
							<span class="fn"><?= $h($templates[0]['display_name']) ?></span>
						</div>
						<input type="hidden" id="tpl" value="<?= (int)$templates[0]['ID'] ?>">
					</div>
					<div class="field">
						<label>ფორმატი</label>
						<div class="fmt">
							<div><input type="radio" name="fmt" id="fmtPdf" value="pdf" checked><label for="fmtPdf">PDF</label></div>
							<div><input type="radio" name="fmt" id="fmtDocx" value="docx"><label for="fmtDocx">Word</label></div>
						</div>
					</div>
					<button type="button" class="btn primary" id="genBtn">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/></svg>
						გენერაცია და ჩამოტვირთვა
					</button>
					<div class="docs" id="docs"></div>
					<div class="hint" id="docsHint" style="margin-top:10px">ჩამოტვირთეთ დოკუმენტი, მოაწერინეთ ხელი და მე-3 ეტაპზე ატვირთეთ <b>ხელმოწერილი</b> ვერსია.
						დოკუმენტის გენერაციის შემდეგ ახალი კლიენტის შეცვლა აღარ შეიძლება, სანამ პროცესი არ დასრულდება. პოპაპი შეგიძლიათ დახუროთ - ხელახლა გახსნისას გაგრძელდება მე-3 ეტაპიდან.</div>
				<?php endif; ?>
			</div>
		</div>

		<!-- ============ ეტაპი 3 ============ -->
		<div class="step hidden" id="step3">
			<div id="uploadPane">
				<div class="card">
					<h2>ხელმოწერილი დოკუმენტის ატვირთვა</h2>
					<div class="alert signed-warn">
						<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 2 20h20z"/><path d="M12 10v4M12 17v.5"/></svg>
						<div><b>ატვირთეთ მხოლოდ ხელმოწერილი დოკუმენტი!</b><br>
							<!-- ატვირთული ფაილი გადაეცემა ბიზნეს-პროცესს #<?= (int)OwnerChange::BP_TEMPLATE_ID ?> და დასადასტურებლად სწორედ ის გამოიყენება. ხელმოუწერელი ან სხვა დოკუმენტი არ ატვირთოთ.</div> -->
					</div>
					<div class="hint" style="margin-bottom:6px">დაგენერირებული დოკუმენტი (ხელმოსაწერად):</div>
					<div class="ref-docs" id="refDocs"></div>
					<div class="drop" id="signedDrop">
						<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle"><path d="M12 16V4m0 0-4 4m4-4 4 4"/><path d="M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>
						<span>ჩააგდეთ <b>ხელმოწერილი</b> დოკუმენტი აქ ან <b>აირჩიეთ</b></span>
						<div class="hint" style="margin-top:4px"><?= $h(mb_strtoupper(implode(', ', $signedExt))) ?>, მაქს. <?= (int)$maxMb ?> MB</div>
					</div>
					<input type="file" id="signedFile" class="hidden" accept="<?= $h(implode(',', array_map(function ($e) { return '.' . $e; }, $signedExt))) ?>">
					<div class="flist" id="signedChosen"></div>
					<label class="confirm-row" id="confirmRow"><input type="checkbox" id="confirmSigned"> ვადასტურებ, რომ ატვირთული დოკუმენტი ხელმოწერილია</label>
				</div>
				<div class="card">
					<div class="bp-box">
						<div class="ic"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="6" cy="6" r="2.5"/><circle cx="18" cy="18" r="2.5"/><path d="M8.5 6H14a4 4 0 0 1 4 4v5.5"/><path d="m15.5 13 2.5 2.5 2.5-2.5"/></svg></div>
						<div>
							<b>ბიზნეს-პროცესი #<?= (int)OwnerChange::BP_TEMPLATE_ID ?></b> გაეშვება After Sales დილზე #<?= (int)$dealId ?>.
							<ul>
								<li>ახალი კლიენტი: <b id="bpName"></b></li>
								<li>ხელმოწერილი დოკუმენტი: <b id="bpDoc"></li>
							</ul>
						</div>
					</div>
					<div class="lock-note"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
						ახალი კლიენტის (ეტაპი 1) შეცვლა შეუძლებელია, სანამ პროცესი არ დასრულდება (დადასტურება ან უარყოფა).</div>
				</div>
			</div>
			<div id="waitPane" class="hidden">
				<div class="card wait-card">
					<div class="w-ic"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></div>
					<h2>მოთხოვნა გაგზავნილია</h2>
					<div class="sub">ელოდება დადასტურებას</div>
					<div class="lines"><ul class="mlist">
						<li>ახალი კლიენტი: <b id="waitName"></b></li>
						<li>ხელმოწერილი დოკუმენტი: <span id="waitDoc"></span></li>
						<li>გაგზავნილია: <span id="waitAt"></span></li>
					</ul></div>
					<div class="hint">ახალი კლიენტის ცვლილება შესაძლებელი იქნება მხოლოდ პროცესის დასრულების (დადასტურება / უარყოფა) შემდეგ.</div>
				</div>
			</div>
		</div>

		<div id="formMsg"></div>
		<div class="actions sticky-bar">
			<button type="button" class="btn ghost hidden" id="backBtn">&larr; უკან</button>
			<button type="button" class="btn primary" id="nextBtn"></button>
			<span class="spacer"></span>
			<button type="button" class="btn ghost" id="cancelBtn">დახურვა</button>
		</div>
	</div>
	<div id="doneArea" class="hidden"></div>
<?php endif; ?>
<div style="height:24px"></div>
</div>
<script>
(function () {
	'use strict';
	var DEAL_ID = <?= (int)$dealId ?>;
	var SESSID = <?= json_encode(bitrix_sessid()) ?>;
	var OWNERS = <?= json_encode(array_map(function ($c) { return $c + ['primary' => false]; }, $owners), JSON_UNESCAPED_UNICODE) ?>;
	var FIELDS = <?= json_encode($moduleReady ? OwnerChange::FIELDS : [], JSON_UNESCAPED_UNICODE) ?>;
	var TODAY = <?= json_encode(date('Y-m-d')) ?>;
	var L = <?= json_encode($L, JSON_UNESCAPED_UNICODE) ?>;
	var TEMPLATES = <?= json_encode($tplJs, JSON_UNESCAPED_UNICODE) ?>;
	var DOCS = <?= json_encode($docsJs, JSON_UNESCAPED_UNICODE) ?>;
	var START_STEP = <?= (int)$startStep ?>;
	var SAVED_NAME = <?= json_encode($savedName, JSON_UNESCAPED_UNICODE) ?>;
	var SAVED_DATA = <?= json_encode((object)($state['data'] ?? []), JSON_UNESCAPED_UNICODE) ?>;
	var STAGE = <?= json_encode($stage) ?>;
	var SIGNED = <?= json_encode($signedJs, JSON_UNESCAPED_UNICODE) ?>;
	var SENT_AT = <?= json_encode((string)($state['sentAt'] ?? '')) ?>;
	var MAX_SIZE = <?= $moduleReady ? (int)OwnerChange::MAX_FILE_SIZE : 26214400 ?>;
	var SIGNED_EXT = <?= json_encode(array_values($signedExt)) ?>;

	var $ = function (id) { return document.getElementById(id); };
	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function initials(name) {
		var p = String(name || '').trim().split(/\s+/);
		// toUpperCase მხოლოდ ლათინურზე (ქართული ასო მთავრულად გადაიქცეოდა)
		return ((p[0] || '').charAt(0) + (p[1] || '').charAt(0)).replace(/[a-z]/g, function (ch) { return ch.toUpperCase(); }) || '?';
	}
	function docText(c) {
		var parts = [];
		if (c.pid) parts.push(c.pid);
		if (c.passport) parts.push('პასპ. ' + c.passport);
		return parts.join(', ');
	}
	function closeSlider() {
		try {
			if (window.top && window.top.BX && window.top.BX.SidePanel && window.top.BX.SidePanel.Instance.getTopSlider()) {
				window.top.BX.SidePanel.Instance.close();
				return;
			}
		} catch (e) {}
		window.close();
	}
	var cancelBtn = $('cancelBtn');
	if (cancelBtn) cancelBtn.addEventListener('click', closeSlider);
	if (!$('wizard')) return;

	// ---------------------------------------------------------------- თარიღები დდ/თთ/წწწწ
	function isoToDmy(iso) { var p = (iso || '').split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : ''; }
	function maskDmy(v) {
		var d = String(v).replace(/\D/g, '').slice(0, 8);
		if (d.length > 4) return d.slice(0, 2) + '/' + d.slice(2, 4) + '/' + d.slice(4);
		if (d.length > 2) return d.slice(0, 2) + '/' + d.slice(2);
		return d;
	}
	function dmyToIsoStrict(s) {
		var m = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(s || '');
		if (!m) return '';
		var d = +m[1], mo = +m[2], y = +m[3];
		var dt = new Date(y, mo - 1, d);
		if (dt.getFullYear() !== y || dt.getMonth() !== mo - 1 || dt.getDate() !== d) return '';
		return m[3] + '-' + m[2] + '-' + m[1];
	}
	var dateSyncing = false;
	document.addEventListener('input', function (e) {
		var t = e.target;
		if (!t.classList) return;
		if (t.classList.contains('dnat')) {
			if (dateSyncing) return;
			var txt = t.parentNode.querySelector('.dtext');
			if (txt) { txt.value = isoToDmy(t.value); txt.classList.remove('bad'); txt.dispatchEvent(new Event('change', { bubbles: true })); }
			return;
		}
		if (!t.classList.contains('dtext')) return;
		var masked = maskDmy(t.value);
		if (masked !== t.value) t.value = masked;
		var iso = dmyToIsoStrict(t.value);
		t.classList.toggle('bad', t.value.length === 10 && !iso);
		var nat = t.parentNode.querySelector('.dnat');
		if (nat && nat.value !== iso) {
			dateSyncing = true;
			nat.value = iso;
			dateSyncing = false;
		}
	});
	document.addEventListener('change', function (e) {
		if (e.target.classList && e.target.classList.contains('dnat')) {
			var txt = e.target.parentNode.querySelector('.dtext');
			if (txt) { txt.value = isoToDmy(e.target.value); txt.classList.remove('bad'); refreshCompare(); }
		}
	});
	document.addEventListener('click', function (e) {
		var b = e.target.closest ? e.target.closest('.dbtn') : null;
		if (!b) return;
		var nat = b.parentNode.querySelector('.dnat');
		try { nat.showPicker(); } catch (err) { nat.focus(); }
	});

	// ---------------------------------------------------------------- 1. მიმდინარე მესაკუთრეები
	// ძველი კლიენტი = დილის ყველა კონტაქტი (არჩევა აღარ საჭიროა - კონტაქტები არ იცვლება)
	var selectedOld = OWNERS.map(function (o) { return o.id; });
	var KV_ORDER = [['პირადი ნომერი / პასპ.', function (c) { return docText(c); }], ['ტელეფონი', function (c) { return (c.phones || []).join(', '); }],
		['ელფოსტა', function (c) { return (c.emails || []).join(', '); }], ['დაბადების თარიღი', function (c) { return c.birthdate; }],
		['იურიდიული მისამართი', function (c) { return c.legalAddress; }], ['ფაქტიური მისამართი', function (c) { return c.actualAddress; }]];
	function renderOwners() {
		var multi = false;
		$('owners').innerHTML = OWNERS.map(function (o) {
			var on = selectedOld.indexOf(o.id) !== -1;
			var kv = KV_ORDER.map(function (r) {
				var v = r[1](o);
				return '<div class="k">' + esc(r[0]) + '</div><div class="v' + (v ? '' : ' empty') + '">' + esc(v || 'არ არის') + '</div>';
			}).join('');
			return '<label class="owner' + (on ? ' on' : '') + '" data-id="' + o.id + '">'
				+ (multi ? '<input type="checkbox" value="' + o.id + '"' + (on ? ' checked' : '') + '>' : '')
				+ '<div class="owner-head"><div class="avatar">' + esc(initials(o.fullName)) + '</div><div>'
				+ '<div class="owner-name"><a href="/crm/contact/details/' + o.id + '/" target="_blank">' + esc(o.fullName) + '</a>'
				+ (multi && o.primary ? '<span class="tag primary">ძირითადი</span>' : '') + '</div>'
				+ '<div class="hint">კონტაქტი #' + o.id + '</div></div></div>'
				+ '<div class="kv">' + kv + '</div></label>';
		}).join('');
	}
	function selectedOwners() { return OWNERS.filter(function (o) { return selectedOld.indexOf(o.id) !== -1; }); }

	// ---------------------------------------------------------------- 2. ახალი მესაკუთრე
	var mode = 'search';
	var picked = null;
	var lastResults = null;
	var segButtons = document.querySelectorAll('.seg button');
	Array.prototype.forEach.call(segButtons, function (b) {
		b.addEventListener('click', function () { setMode(b.getAttribute('data-mode')); });
	});
	function setMode(m) {
		mode = m;
		Array.prototype.forEach.call(segButtons, function (b) { b.classList.toggle('on', b.getAttribute('data-mode') === m); });
		if (m === 'new') {
			picked = null;
			$('searchPane').classList.add('hidden');
			$('picked').classList.add('hidden');
			buildCompare(null);
			$('cmpWrap').classList.remove('hidden');
			$('existingNote').classList.add('hidden');
			var first = $('cmpBody').querySelector('input');
			if (first) first.focus();
		} else {
			$('existingNote').classList.remove('hidden');
			if (picked) showPicked(); else unpick();
		}
		hideDup();
	}

	var searchTimer = null, searchSeq = 0;
	$('q').addEventListener('input', function () {
		clearTimeout(searchTimer);
		var q = this.value.trim();
		if (q.length < 2) { lastResults = null; renderResults(null); return; }
		searchTimer = setTimeout(function () { doSearch(q, function (items) { lastResults = items; renderResults(items); }); }, 300);
	});
	$('q').addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
	function doSearch(q, cb) {
		var seq = ++searchSeq;
		var box = $('searchBox');
		box.classList.add('busy');
		var fd = new FormData();
		fd.append('action', 'search');
		fd.append('sessid', SESSID);
		fd.append('dealId', DEAL_ID);
		fd.append('q', q);
		fetch('/custom/ownerchange/api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (seq === searchSeq) box.classList.remove('busy');
				cb(res && res.ok ? res.items : [], res && !res.ok ? res.error : '');
			})
			.catch(function () { box.classList.remove('busy'); cb([], 'კავშირის შეცდომა'); });
	}
	function renderResults(items) {
		var el = $('results');
		if (items === null) { el.innerHTML = ''; return; }
		if (!items.length) { el.innerHTML = '<div class="res-empty">ვერ მოიძებნა. სცადეთ სხვა მონაცემით ან დაამატეთ „ახალი კონტაქტი".</div>'; return; }
		el.innerHTML = items.map(function (c, i) {
			var isOld = selectedOld.indexOf(c.id) !== -1;
			var isOwner = OWNERS.some(function (o) { return o.id === c.id; });
			var meta = [];
			if (docText(c)) meta.push('პ/ნ: ' + docText(c));
			if (c.phone) meta.push('ტელ: ' + c.phone);
			if (c.email) meta.push(c.email);
			if (c.birthdate) meta.push('დაბ.: ' + c.birthdate);
			return '<div class="res' + (isOld ? ' dis' : '') + '" data-i="' + i + '">'
				+ '<div class="avatar">' + esc(initials(c.fullName)) + '</div>'
				+ '<div class="main"><div class="nm">' + esc(c.fullName) + '<span class="id">#' + c.id + '</span>'
				+ (isOld ? '<span class="tag">' + esc(L.toReplace) + '</span>' : (isOwner ? '<span class="tag primary">' + esc(L.coOwner) + '</span>' : '')) + '</div>'
				+ '<div class="meta">' + (meta.length ? meta.map(esc).join('<span>&middot;</span>') : 'მონაცემები არ არის') + '</div></div>'
				+ (isOld ? '' : '<span class="pick">არჩევა &rarr;</span>') + '</div>';
		}).join('');
	}
	$('results').addEventListener('click', function (e) {
		var row = e.target.closest('.res');
		if (!row || row.classList.contains('dis') || !lastResults) return;
		pick(lastResults[parseInt(row.getAttribute('data-i'), 10)]);
	});
	function pick(c) {
		picked = c;
		mode = 'search';
		Array.prototype.forEach.call(segButtons, function (b) { b.classList.toggle('on', b.getAttribute('data-mode') === 'search'); });
		$('existingNote').classList.remove('hidden');
		showPicked();
		hideDup();
	}
	function showPicked() {
		$('searchPane').classList.add('hidden');
		$('picked').classList.remove('hidden');
		$('pickedAv').textContent = initials(picked.fullName);
		$('pickedName').innerHTML = esc(picked.fullName) + ' <a href="/crm/contact/details/' + picked.id + '/" target="_blank" class="hint">#' + picked.id + '</a>';
		$('pickedMeta').textContent = [docText(picked), picked.phone, picked.email].filter(Boolean).join(' · ') || 'არსებული კონტაქტი';
		buildCompare(picked);
		$('cmpWrap').classList.remove('hidden');
	}
	function unpick() {
		picked = null;
		$('picked').classList.add('hidden');
		$('cmpWrap').classList.add('hidden');
		$('searchPane').classList.remove('hidden');
		setTimeout(function () { $('q').focus(); }, 0);
	}
	$('pickedChange').addEventListener('click', unpick);

	// შედარების ცხრილი: ველი | მიმდინარე მესაკუთრე | ახალი მესაკუთრე (შესავსები)
	var REQ = { name: 1, lastName: 1, phone: 1 };
	function oldValue(field) {
		var vals = selectedOwners().map(function (o) {
			if (field === 'phone') return (o.phones || []).join(', ');
			if (field === 'email') return (o.emails || []).join(', ');
			return o[field] || '';
		});
		return vals.filter(Boolean).join(' / ');
	}
	function buildCompare(c) {
		var rows = Object.keys(FIELDS).map(function (k) {
			var val = c ? (c[k] || '') : '';
			var input;
			if (k === 'birthdate') {
				var iso = dmyToIsoStrict(val);
				input = '<div class="dfield"><input type="text" class="dtext" data-f="birthdate" inputmode="numeric" maxlength="10" placeholder="დდ/თთ/წწწწ" autocomplete="off" value="' + esc(val) + '">'
					+ '<input type="date" class="dnat" value="' + esc(iso) + '" max="' + TODAY + '" tabindex="-1" aria-hidden="true">'
					+ '<button type="button" class="dbtn" tabindex="-1" title="კალენდარი">' + <?= json_encode($calendarIcon) ?> + '</button></div>';
			} else {
				input = '<input type="' + (k === 'email' ? 'email' : 'text') + '" data-f="' + k + '" value="' + esc(val) + '" autocomplete="off"'
					+ (k === 'pid' ? ' placeholder="ან პასპორტი"' : (k === 'passport' ? ' placeholder="ან პირადი ნომერი"' : '')) + '>';
			}
			var req = REQ[k] || k === 'pid' || k === 'passport';
			return '<tr data-f="' + k + '"><td class="lbl">' + esc(FIELDS[k]) + (req ? ' <span class="req">*</span>' : '') + '</td>'
				+ '<td class="old" data-old="' + k + '"></td><td class="arrow">&rarr;</td>'
				+ '<td class="new">' + input + '<div class="fnote"></div></td></tr>';
		}).join('');
		$('cmpBody').innerHTML = rows;
		refreshCompare();
	}
	function changedFields() {
		return Array.prototype.map.call($('cmpBody').querySelectorAll('tr.changed'), function (tr) { return FIELDS[tr.getAttribute('data-f')].toLowerCase(); });
	}
	function fieldValue(k) {
		var el = $('cmpBody').querySelector('[data-f="' + k + '"] input[data-f]');
		return el ? el.value.trim() : '';
	}
	function phoneIn(v, list) {
		var d = v.replace(/\D/g, ''), tail = d.slice(-9);
		return (list || []).some(function (p) { var pd = String(p).replace(/\D/g, ''); return pd === d || (tail.length >= 9 && pd.slice(-9) === tail); });
	}
	function refreshCompare() {
		var body = $('cmpBody');
		if (!body.children.length) return;
		var olds = selectedOwners();
		$('oldHead').textContent = olds.length > 1 ? L.currentPlural : L.current;
		Object.keys(FIELDS).forEach(function (k) {
			var tr = body.querySelector('tr[data-f="' + k + '"]');
			var ov = oldValue(k);
			var td = tr.querySelector('td.old');
			td.textContent = ov || '-';
			var v = fieldValue(k);
			var note = tr.querySelector('.fnote');
			var changed = false, text = '', cls = '';
			if (picked && v !== '') {
				if (k === 'phone') {
					if (!phoneIn(v, picked.phones)) { changed = true; text = (picked.phones || []).length ? 'დაემატება (კონტაქტს აქვს: ' + picked.phones.join(', ') + ')' : 'დაემატება'; cls = 'add'; }
				} else if (k === 'email') {
					var em = (picked.emails || []).map(function (x) { return x.toLowerCase(); });
					if (em.indexOf(v.toLowerCase()) === -1) { changed = true; text = em.length ? 'დაემატება (კონტაქტს აქვს: ' + picked.emails.join(', ') + ')' : 'დაემატება'; cls = 'add'; }
				} else if (v !== (picked[k] || '')) {
					changed = true; cls = picked[k] ? 'chg' : 'add';
					text = picked[k] ? 'შეიცვლება (იყო: ' + picked[k] + ')' : 'შეივსება';
				}
			}
			tr.classList.toggle('changed', changed);
			note.className = 'fnote' + (cls ? ' ' + cls : '');
			note.textContent = text;
		});
	}
	$('cmpBody').addEventListener('input', function (e) {
		if (e.target.matches('input[data-f]')) { e.target.classList.remove('bad'); refreshCompare(); }
	});
	$('cmpBody').addEventListener('change', function (e) {
		if (e.target.matches('input[data-f]')) refreshCompare();
	});
	// ახალი კონტაქტი: დუბლიკატის შემოწმება პირად ნომერზე / პასპორტზე / ტელეფონზე
	$('cmpBody').addEventListener('focusout', function (e) {
		var f = e.target.getAttribute && e.target.getAttribute('data-f');
		if (mode !== 'new' || ['pid', 'passport', 'phone'].indexOf(f) === -1) return;
		var v = e.target.value.trim();
		if ((f === 'phone' && v.replace(/\D/g, '').length < 6) || v.length < 4) return;
		doSearch(v, function (items) {
			if (mode !== 'new') return;
			items = (items || []).filter(function (c) { return selectedOld.indexOf(c.id) === -1; });
			if (!items.length) return;
			showDup(items.slice(0, 3), FIELDS[f]);
		});
	});
	var dupItems = [];
	function showDup(items, by) {
		dupItems = items;
		var box = $('dupBox');
		box.innerHTML = '<b>ასეთი კონტაქტი უკვე არსებობს (' + esc(by) + ')</b> - ჯობს არსებული აირჩიოთ, რომ დუბლიკატი არ შეიქმნას:'
			+ items.map(function (c, i) {
				return '<div class="row"><div class="avatar" style="width:30px;height:30px;font-size:12px">' + esc(initials(c.fullName)) + '</div><div style="flex:1">'
					+ esc(c.fullName) + ' <span class="hint">#' + c.id + ' ' + esc([docText(c), c.phone].filter(Boolean).join(' · ')) + '</span></div>'
					+ '<button type="button" class="btn ghost small" data-dup="' + i + '">არჩევა</button></div>';
			}).join('');
		box.classList.remove('hidden');
	}
	function hideDup() { $('dupBox').classList.add('hidden'); $('dupBox').innerHTML = ''; }
	$('dupBox').addEventListener('click', function (e) {
		var b = e.target.closest('[data-dup]');
		if (!b) return;
		var c = dupItems[parseInt(b.getAttribute('data-dup'), 10)];
		$('searchPane').classList.add('hidden');
		pick(c);
	});


	// ================================================================ ეტაპები
	var step = 1;
	var client = SAVED_DATA && SAVED_DATA.fullName ? SAVED_DATA : null;
	var docs = DOCS.slice();
	var signedFile = null;
	var busy = false;
	// დოკუმენტის გენერაციის შემდეგ ეტაპი 1 იბლოკება; გაგზავნის შემდეგ - ყველაფერი (სანამ BP არ დასრულდება)
	function lockedClient() { return STAGE === 'document' || STAGE === 'sent'; }
	function lockedAll() { return STAGE === 'sent'; }

	function showMsg(type, html) {
		$('formMsg').innerHTML = html ? '<div class="alert ' + type + '">' + html + '</div>' : '';
		if (html) $('formMsg').scrollIntoView({ behavior: 'smooth', block: 'center' });
	}
	var NEXT_TEXT = {
		1: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg> შენახვა და გაგრძელება',
		2: 'გაგრძელება &rarr;',
		3: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 3l14 9-14 9z"/></svg> მოთხოვნის გაგზავნა'
	};
	function updateNext() {
		var btn = $('nextBtn');
		btn.classList.toggle('hidden', lockedAll());
		btn.innerHTML = NEXT_TEXT[step];
		btn.disabled = busy
			|| (step === 2 && !docs.length)
			|| (step === 3 && (!signedFile || !$('confirmSigned').checked));
	}
	function goStep(n) {
		if (lockedAll()) n = 3;
		if (n === 1 && lockedClient()) n = 2;
		if (n >= 2 && !client) n = 1;
		if (n === 3 && !docs.length && !lockedAll()) n = 2;
		step = n;
		[1, 2, 3].forEach(function (i) { $('step' + i).classList.toggle('hidden', i !== n); });
		Array.prototype.forEach.call(document.querySelectorAll('#stepper .st'), function (el) {
			var i = parseInt(el.getAttribute('data-step'), 10);
			var locked = (i === 1 && lockedClient()) || (lockedAll() && i < 3);
			el.classList.toggle('on', i === n);
			el.classList.toggle('done', i < n && !locked);
			el.classList.toggle('locked', i < n && locked);
		});
		$('backBtn').classList.toggle('hidden', n === 1 || lockedAll() || (n === 2 && lockedClient()));
		var ch = $('changeClientBtn');
		if (ch) ch.classList.toggle('hidden', lockedClient());
		if (n === 2) renderSummary();
		if (n === 3) {
			$('uploadPane').classList.toggle('hidden', lockedAll());
			$('waitPane').classList.toggle('hidden', !lockedAll());
			$('bpName').textContent = client ? client.fullName : '';
			$('bpDoc').textContent = signedFile ? signedFile.name : '-';
			renderRefDocs();
			if (lockedAll()) renderWait();
		}
		updateNext();
		showMsg('', '');
		window.scrollTo(0, 0);
	}
	$('stepper').addEventListener('click', function (e) {
		var st = e.target.closest('.st.done');
		if (st) goStep(parseInt(st.getAttribute('data-step'), 10));
	});
	document.addEventListener('click', function (e) {
		var g = e.target.closest ? e.target.closest('[data-go]') : null;
		if (g) goStep(parseInt(g.getAttribute('data-go'), 10));
	});
	$('backBtn').addEventListener('click', function () { goStep(step - 1); });
	$('nextBtn').addEventListener('click', function () {
		if (busy) return;
		if (step === 1) saveClient();
		else if (step === 2) goStep(3);
		else startBp();
	});
	function setBusy(on, text) {
		busy = on;
		var btn = $('nextBtn');
		if (on) { btn.disabled = true; btn.textContent = text || 'მიმდინარეობს...'; }
		else updateNext();
	}
	function post(url, fd) {
		fd.append('sessid', SESSID);
		fd.append('dealId', DEAL_ID);
		return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
	}

	// ---------------------------------------------------------------- ეტაპი 1: შენახვა
	function contactValues() {
		var out = {};
		Object.keys(FIELDS).forEach(function (k) { out[k] = fieldValue(k); });
		return out;
	}
	function effective(v) {
		var out = {};
		Object.keys(FIELDS).forEach(function (k) { out[k] = v[k] !== '' ? v[k] : (picked ? (picked[k] || '') : ''); });
		return out;
	}
	function markBad(k) {
		var el = $('cmpBody').querySelector('input[data-f="' + k + '"]');
		if (el) el.classList.add('bad');
	}
	function validate() {
		if (mode === 'search' && !picked) return 'აირჩიეთ ' + L.new + ' (ძებნით) ან დაამატეთ ახალი კონტაქტი.';
		var e = effective(contactValues());
		var errs = [];
		if (!e.name) { errs.push('სახელი'); markBad('name'); }
		if (!e.lastName) { errs.push('გვარი'); markBad('lastName'); }
		if (!e.pid && !e.passport) { errs.push('პირადი ნომერი ან პასპორტი'); markBad('pid'); markBad('passport'); }
		if (e.phone.replace(/\D/g, '').length < 6) { errs.push('ტელეფონი'); markBad('phone'); }
		if (errs.length) return 'შეავსეთ ' + L.newGen + ': ' + errs.join(', ') + '.';
		if (e.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(e.email)) { markBad('email'); return 'ელფოსტა არასწორია.'; }
		var bd = fieldValue('birthdate');
		if (bd) {
			var iso = dmyToIsoStrict(bd);
			if (!iso || iso > TODAY || iso < '1900-01-01') { markBad('birthdate'); return 'დაბადების თარიღი არასწორია (დდ/თთ/წწწწ).'; }
		}
		return '';
	}
	function saveClient() {
		showMsg('', '');
		var err = validate();
		if (err) { showMsg('err', esc(err)); return; }
		var v = contactValues();
		var fd = new FormData();
		fd.append('action', 'save_client');
		fd.append('newContactId', picked ? picked.id : 0);
		Object.keys(v).forEach(function (k) { fd.append('c_' + k, v[k]); });
		setBusy(true, 'ინახება...');
		post('/custom/ownerchange/api.php', fd)
			.then(function (res) {
				setBusy(false);
				if (!res || !res.ok) {
					var html = esc(res && res.error ? res.error : 'შეცდომა');
					if (res && res.duplicate) {
						dupItems = [res.duplicate];
						html += ' <button type="button" class="btn ghost small" id="useDup">ამ კონტაქტის არჩევა</button>';
					}
					showMsg('err', html);
					var ud = $('useDup');
					if (ud) ud.addEventListener('click', function () { $('searchPane').classList.add('hidden'); pick(dupItems[0]); showMsg('', ''); });
					return;
				}
				var e = effective(v);
				client = Object.assign({}, e, { fullName: res.fullName, id: res.contactId, created: res.created });
				docs = []; signedFile = null; STAGE = 'client'; renderDocs();
				try { localStorage.setItem('ownerChange:done', String(Date.now())); } catch (x) {}
				goStep(2);
				showMsg('ok', 'ახალი კლიენტი შენახულია დილის ველებში' + (res.created ? ' (შეიქმნა ახალი კონტაქტი #' + res.contactId + ')' : '') + '.');
			})
			.catch(function () { setBusy(false); showMsg('err', 'კავშირის შეცდომა - სცადეთ თავიდან.'); });
	}

	// ---------------------------------------------------------------- ეტაპი 2: დოკუმენტი
	function renderSummary() {
		if (!client) return;
		$('sumAv').textContent = initials(client.fullName);
		$('sumName').textContent = client.fullName;
		$('sumMeta').textContent = [docText(client), client.phone].filter(Boolean).join(' · ');
	}
	var tplSel = $('tpl');
	function renderDocs() {
		var box = $('docs');
		if (!box) return;
		box.innerHTML = docs.map(function (d) {
			return '<div class="doc"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex:none;color:var(--accent)"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg>'
				+ '<span class="fn">' + esc(d.name) + '</span><a href="' + esc(d.downloadUrl) + '">ჩამოტვირთვა</a></div>';
		}).join('');
	}
	function download(url) {
		var a = document.createElement('a');
		a.href = url;
		a.style.display = 'none';
		document.body.appendChild(a);
		a.click();
		setTimeout(function () { a.remove(); }, 1000);
	}
	var genBtn = $('genBtn');
	if (genBtn) genBtn.addEventListener('click', function () {
		if (!tplSel.value) { showMsg('err', 'აირჩიეთ შაბლონი.'); return; }
		showMsg('', '');
		var fd = new FormData();
		fd.append('action', 'generate');
		fd.append('docId', tplSel.value);
		fd.append('type', document.querySelector('input[name="fmt"]:checked').value);
		var label = genBtn.innerHTML;
		genBtn.disabled = true;
		genBtn.textContent = 'გენერირდება...';
		post('/custom/ownerchange/docgen.php', fd)
			.then(function (res) {
				genBtn.disabled = false;
				genBtn.innerHTML = label;
				if (!res || !res.ok) { showMsg('err', esc(res && res.error ? res.error : 'შეცდომა')); return; }
				docs.push({ fileId: res.fileId, name: res.name, downloadUrl: res.downloadUrl });
				STAGE = 'document';
				renderDocs();
				goStep(2);
				download(res.downloadUrl);
				showMsg('ok', 'დოკუმენტი ჩამოიტვირთა. მოაწერინეთ ხელი და გადადით მე-3 ეტაპზე ხელმოწერილის ასატვირთად (შეგიძლიათ პოპაპი დახუროთ და მოგვიანებით დაბრუნდეთ).');
			})
			.catch(function () { genBtn.disabled = false; genBtn.innerHTML = label; showMsg('err', 'კავშირის შეცდომა - სცადეთ თავიდან.'); });
	});

	// ---------------------------------------------------------------- ეტაპი 3: ხელმოწერილი დოკუმენტი + ბიზნეს-პროცესი
	function renderRefDocs() {
		$('refDocs').innerHTML = docs.length ? docs.map(function (d) {
			return '<a href="' + esc(d.downloadUrl) + '"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/></svg>' + esc(d.name) + '</a>';
		}).join('') : '<span class="hint">-</span>';
	}
	function renderWait() {
		$('waitName').textContent = client ? client.fullName : SAVED_NAME;
		$('waitDoc').innerHTML = SIGNED ? '<a href="' + esc(SIGNED.downloadUrl) + '">' + esc(SIGNED.name) + '</a>' : '-';
		$('waitAt').textContent = SENT_AT || (SIGNED ? SIGNED.at : '');
	}
	function renderSigned() {
		var box = $('signedChosen');
		box.innerHTML = signedFile ? '<div class="fitem"><span class="fn">' + esc(signedFile.name) + '</span><span class="fs">'
			+ Math.max(1, Math.round(signedFile.size / 1024)) + ' KB</span><button type="button" id="signedRemove" title="წაშლა">&times;</button></div>' : '';
		$('bpDoc').textContent = signedFile ? signedFile.name : '-';
		var rm = $('signedRemove');
		if (rm) rm.addEventListener('click', function () { signedFile = null; renderSigned(); });
		updateNext();
	}
	function setSigned(f) {
		if (!f) return;
		var ext = (f.name.split('.').pop() || '').toLowerCase();
		if (SIGNED_EXT.indexOf(ext) === -1) { showMsg('err', 'დაშვებულია მხოლოდ: ' + esc(SIGNED_EXT.join(', ')) + '.'); return; }
		if (f.size > MAX_SIZE) { showMsg('err', 'ფაილი „' + esc(f.name) + '" ძალიან დიდია.'); return; }
		showMsg('', '');
		signedFile = f;
		renderSigned();
	}
	var sDrop = $('signedDrop'), sInput = $('signedFile');
	sDrop.addEventListener('click', function () { sInput.click(); });
	sInput.addEventListener('change', function () { setSigned(sInput.files[0]); sInput.value = ''; });
	['dragenter', 'dragover'].forEach(function (ev) { sDrop.addEventListener(ev, function (e) { e.preventDefault(); sDrop.classList.add('over'); }); });
	['dragleave', 'drop'].forEach(function (ev) { sDrop.addEventListener(ev, function (e) { e.preventDefault(); sDrop.classList.remove('over'); }); });
	sDrop.addEventListener('drop', function (e) { if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) setSigned(e.dataTransfer.files[0]); });
	$('confirmSigned').addEventListener('change', function () { $('confirmRow').classList.toggle('on', this.checked); updateNext(); });

	function startBp() {
		showMsg('', '');
		if (!signedFile) { showMsg('err', 'ატვირთეთ ხელმოწერილი დოკუმენტი.'); return; }
		if (!$('confirmSigned').checked) { showMsg('err', 'დაადასტურეთ, რომ დოკუმენტი ხელმოწერილია.'); return; }
		var fd = new FormData();
		fd.append('action', 'start_bp');
		fd.append('confirmSigned', 'Y');
		fd.append('signed', signedFile, signedFile.name);
		setBusy(true, 'იგზავნება...');
		post('/custom/ownerchange/api.php', fd)
			.then(function (res) {
				setBusy(false);
				if (!res || !res.ok) { showMsg('err', esc(res && res.error ? res.error : 'შეცდომა')); return; }
				try { localStorage.setItem('ownerChange:done', String(Date.now())); } catch (x) {}
				STAGE = 'sent';
				done(res);
			})
			.catch(function () { setBusy(false); showMsg('err', 'კავშირის შეცდომა - სცადეთ თავიდან.'); });
	}
	function done(res) {
		$('wizard').classList.add('hidden');
		var area = $('doneArea');
		area.innerHTML = '<div class="card done">'
			+ '<div class="ok-ic"><svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></div>'
			+ '<h2>მოთხოვნა გაიგზავნა</h2>'
			+ '<div class="lines"><ul class="mlist">'
			+ '<li>ახალი კლიენტი: <b>' + esc(client ? client.fullName : '') + '</b></li>'
			+ '<li>ხელმოწერილი დოკუმენტი: <b>' + esc(res.fileName || (signedFile ? signedFile.name : '')) + '</b></li>'
			+ '<li>ბიზნეს-პროცესი #' + <?= $moduleReady ? (int)OwnerChange::BP_TEMPLATE_ID : 0 ?> + (res.workflowId ? ' <span class="hint">(' + esc(res.workflowId) + ')</span>' : '') + '</li>'
			+ '</ul></div>'
			+ '<div class="hint" style="margin-bottom:14px">ახალი კლიენტის ცვლილება ხელახლა შესაძლებელი იქნება ბიზნეს-პროცესის დასრულების შემდეგ.</div>'
			+ '<div class="actions"><button type="button" class="btn primary" id="doneClose">დახურვა</button></div></div>';
		area.classList.remove('hidden');
		$('doneClose').addEventListener('click', closeSlider);
		window.scrollTo(0, 0);
	}

	renderOwners();
	renderDocs();
	goStep(START_STEP);
	if (START_STEP === 1) setTimeout(function () { $('q').focus(); }, 50);
})();
</script>
</body>
</html>