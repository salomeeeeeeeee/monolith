<?php
/**
 * მესაკუთრის ცვლილების ჩანაწერის ნახვა (?id=<სიის ელემენტი>): ორივე მესაკუთრის მონაცემები ცვლილების მომენტისთვის,
 * პროდუქტი, დილები, თარიღი, კომენტარი, ფაილები, ინიციატორი. ლოგიკა: local/php_interface/include/ownerChange.php.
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
$item = class_exists('OwnerChange') ? OwnerChange::getItem((int)($_GET['id'] ?? 0)) : null;
$error = '';
if (!$item)
{
	$error = 'ჩანაწერი ვერ მოიძებნა.';
}
elseif (!OwnerChange::canView($userId, (int)$item['DEAL_ID'] ?: (int)$item['AS_DEAL_ID']))
{
	$error = 'ნახვის უფლება არ გაქვთ.';
	$item = null;
}

$d = $item ? $item['DATA'] : [];
$olds = $d['old'] ?? [];
$new = $d['new'] ?? null;
$rows = [
	'fullName' => 'სახელი და გვარი',
	'pid' => 'პირადი ნომერი',
	'passport' => 'პასპორტის ნომერი',
	'phones' => 'ტელეფონი',
	'emails' => 'ელფოსტა',
	'birthdate' => 'დაბადების თარიღი',
	'legalAddress' => 'იურიდიული მისამართი',
	'actualAddress' => 'ფაქტიური მისამართი',
];
$cell = function ($c, $k) {
	if (!$c)
	{
		return '';
	}
	$v = $c[$k] ?? '';

	return is_array($v) ? implode(', ', $v) : (string)$v;
};
$files = [];
if ($item)
{
	foreach ($item['FILES'] as $fid)
	{
		$f = \CFile::GetFileArray($fid);
		if ($f)
		{
			$files[] = ['name' => $f['ORIGINAL_NAME'] ?: $f['FILE_NAME'], 'url' => \CFile::GetPath($fid), 'size' => (int)$f['FILE_SIZE']];
		}
	}
}
$applied = $d['applied'] ?? [];
// ძველ ჩანაწერებს mode არ აქვს -> მესაკუთრის ცვლილება
$L = class_exists('OwnerChange') ? OwnerChange::labels(($d['mode'] ?? '') === 'client' ? 'client' : 'owner') : ['title' => 'მესაკუთრის ცვლილება'];
$isClient = ($L['mode'] ?? '') === 'client';
?><!DOCTYPE html>
<html lang="ka">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h($L['title']) ?><?= $item ? ' #' . (int)$item['ID'] : '' ?></title>
<style>
:root { --bg: #f3f5f8; --card: #fff; --text: #1f2a37; --muted: #6b7785; --line: #e3e8ee; --accent: #4f46e5; --accent-bg: #eef0ff; --green: #2d6a4f; --green-bg: #e8f5ee; --red: #c0392b; --red-bg: #fdecea; --blue: #2f6fdb; --orange: #b7700b; --orange-bg: #fdf3e1; }
* { box-sizing: border-box; }
body { margin: 0; background: var(--bg); color: var(--text); font: 14px/1.45 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Noto Sans Georgian", sans-serif; }
.wrap { max-width: 1000px; margin: 0 auto; padding: 20px 16px 60px; }
h1 { font-size: 20px; margin: 0 0 4px; }
.sub { color: var(--muted); margin-bottom: 16px; }
a { color: var(--blue); }
.card { background: var(--card); border: 1px solid var(--line); border-radius: 12px; padding: 18px; margin-bottom: 16px; }
.card h2 { font-size: 15px; margin: 0 0 12px; }
.meta { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 10px 18px; }
.meta .l { color: var(--muted); font-size: 12px; }
table { width: 100%; border-collapse: collapse; font-size: 13px; }
th, td { padding: 8px 10px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
th { background: #f7f9fb; font-weight: 600; font-size: 12px; color: var(--muted); }
td.k { color: var(--muted); width: 180px; white-space: nowrap; }
th.new, td.new { background: #f3faf6; }
td.new b { color: var(--green); }
.files a { display: flex; align-items: center; gap: 8px; padding: 8px 10px; border: 1px solid var(--line); border-radius: 8px; margin-bottom: 6px; text-decoration: none; color: var(--text); background: #fbfcfd; }
.files a:hover { border-color: var(--accent); }
.files .s { margin-left: auto; color: var(--muted); font-size: 12px; }
.alert { padding: 12px 14px; border-radius: 8px; background: var(--red-bg); color: var(--red); }
.tag { display: inline-block; padding: 1px 8px; border-radius: 10px; font-size: 11px; background: var(--green-bg); color: var(--green); margin-left: 6px; }
ul.chg { margin: 0; padding-left: 18px; }
.pre { white-space: pre-wrap; }
@media (max-width: 640px) { td.k { width: 110px; white-space: normal; } }
</style>
</head>
<body>
<div class="wrap">
<?php if ($error !== ''): ?>
	<div class="alert"><?= $h($error) ?></div>
<?php else: ?>
	<h1><?= $h($L['title']) ?> #<?= (int)$item['ID'] ?></h1>
	<div class="sub"><?= $h($item['PROPERTY']) ?></div>

	<div class="card">
		<div class="meta">
			<div><div class="l">ცვლილების თარიღი</div><b><?= $h($item['CHANGE_DATE']) ?></b></div>
			<div><div class="l">შეცვალა</div><?= $h(OwnerChange::userName($item['INITIATOR'])) ?></div>
			<div><div class="l">ჩაწერის დრო</div><?= $h($item['CREATED_AT']) ?></div>
			<div><div class="l">დილები</div>
				<?php if ((int)$item['DEAL_ID']): ?>გაყიდული <a href="/crm/deal/details/<?= (int)$item['DEAL_ID'] ?>/" target="_top">#<?= (int)$item['DEAL_ID'] ?></a><?php endif; ?>
				<?php if ((int)$item['AS_DEAL_ID']): ?><?= (int)$item['DEAL_ID'] ? ', ' : '' ?>After Sales <a href="/crm/deal/details/<?= (int)$item['AS_DEAL_ID'] ?>/" target="_top">#<?= (int)$item['AS_DEAL_ID'] ?></a><?php endif; ?>
			</div>
		</div>
		<?php if ($item['COMMENT'] !== ''): ?>
			<div style="margin-top:12px"><div class="l" style="color:var(--muted);font-size:12px">კომენტარი</div><div class="pre"><?= $h($item['COMMENT']) ?></div></div>
		<?php endif; ?>
	</div>

	<div class="card">
		<h2><?= $h($L['people']) ?> (მონაცემები ცვლილების მომენტისთვის)</h2>
		<div style="overflow-x:auto"><table>
			<thead><tr><th></th>
				<?php foreach ($olds as $i => $o): ?><th><?= $h($L['old']) ?><?= count($olds) > 1 ? ' ' . ($i + 1) : '' ?></th><?php endforeach; ?>
				<th class="new"><?= $h($L['new']) ?><?= !empty($d['created']) ? '<span class="tag">ახალი კონტაქტი</span>' : '' ?></th></tr></thead>
			<tbody>
			<?php foreach ($rows as $k => $label): ?>
				<tr><td class="k"><?= $h($label) ?></td>
					<?php foreach ($olds as $o): ?><td><?php
						$v = $cell($o, $k);
						if ($k === 'fullName') { echo '<a href="/crm/contact/details/' . (int)$o['id'] . '/" target="_top">' . $h($v) . '</a> <span style="color:var(--muted)">#' . (int)$o['id'] . '</span>'; }
						else { echo $v !== '' ? $h($v) : '-'; }
					?></td><?php endforeach; ?>
					<td class="new"><?php
						$v = $cell($new, $k);
						if ($k === 'fullName' && $new) { echo '<a href="/crm/contact/details/' . (int)$new['id'] . '/" target="_top"><b>' . $h($v) . '</b></a> <span style="color:var(--muted)">#' . (int)$new['id'] . '</span>'; }
						else { echo $v !== '' ? $h($v) : '-'; }
					?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table></div>
		<?php if (!empty($d['contactChanges'])): ?>
			<div style="margin-top:12px"><div style="color:var(--muted);font-size:12px"><?= $h($L['newGen']) ?> კონტაქტში შეივსო/განახლდა</div>
				<ul class="chg">
				<?php foreach ($d['contactChanges'] as $ch): ?>
					<li><?= $h(OwnerChange::FIELDS[$ch['f']] ?? $ch['f']) ?>: <?= $ch['o'] !== '' ? $h($ch['o']) . ' &rarr; ' : '' ?><b><?= $h($ch['n']) ?></b></li>
				<?php endforeach; ?>
				</ul></div>
		<?php endif; ?>
		<div style="margin-top:12px;color:var(--muted);font-size:12px">ძველი კონტაქტი სისტემაში რჩება.
			<?php if (!empty($applied['products'])): ?> პროდუქტზე (<?= $h(implode(', ', array_map(function ($id) { return '#' . (int)$id; }, array_keys($applied['products'])))) ?>) „Owner (ფიზიკური პირი)" შეიცვალა.<?php endif; ?></div>
	</div>

	<div class="card">
		<h2>ფაილები (<?= count($files) ?>)</h2>
		<?php if (!$files): ?><div style="color:var(--muted)">ფაილი არ ატვირთულა.</div><?php endif; ?>
		<div class="files">
		<?php foreach ($files as $f): ?>
			<a href="<?= $h($f['url']) ?>" target="_blank" download="<?= $h($f['name']) ?>">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg>
				<?= $h($f['name']) ?><span class="s"><?= max(1, round($f['size'] / 1024)) ?> KB</span></a>
		<?php endforeach; ?>
		</div>
	</div>
<?php endif; ?>
</div>
</body>
</html>