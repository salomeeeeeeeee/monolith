<?php
/**
 * crm.monolith.ge - ძველი გრაფიკების არქივი (სია „ძველი გრაფიკები", CODE OLD_SCHEDULES; შექმნა:
 * /custom/setup/oldSchedules.php). როგორც სხვა პროექტებში (ანაგი, დირსი, დიღმის ჩალები, ოტიუმი, DMG):
 * სანამ დილის განვადების გრაფიკი (სია 22) წაიშლება ან გადაიწერება, მთელი გრაფიკი ერთ ჩანაწერად ინახება.
 *
 * - ჩვეულებრივი კალკულატორი (rest/local/api/calculator/addPlanFromApproval.php) - მიზეზი „კალკულატორი";
 * - რესტრუქტურიზაციის დადასტურება (local/php_interface/restructuring.php) - მიზეზი „რესტრუქტურიზაცია".
 *
 * ჩანაწერი: დილი, მიზეზი, ჯამი, ბმული „გრაფიკი" (/custom/calculator/oldGraphPage.php?docID=<id>) და ბმული ახალ
 * გრაფიკზე (სია 21-ის ჩანაწერი, რომელმაც ეს გრაფიკი შეცვალა), JSON - სტრიქონები.
 */

use Bitrix\Main\Application;
use Bitrix\Main\Loader;

if (!class_exists('Restructuring'))
{
	require_once __DIR__ . '/restructuring.php';
}

class PlanArchive
{
	const IBLOCK_CODE = 'OLD_SCHEDULES';
	const PLAN_IBLOCK = 22;
	const REASON_CALC = 'კალკულატორი';
	const REASON_RESTRUCT = 'რესტრუქტურიზაცია';
	const LOG_NAME = 'plan_archive.log';

	private static $iblockId = null;

	public static function iblockId()
	{
		if (self::$iblockId === null)
		{
			self::$iblockId = 0;
			if (Loader::includeModule('iblock'))
			{
				$row = \CIBlock::GetList([], ['CODE' => self::IBLOCK_CODE, 'CHECK_PERMISSIONS' => 'N'])->Fetch();
				self::$iblockId = $row ? (int)$row['ID'] : 0;
			}
		}

		return self::$iblockId;
	}

	/**
	 * დილის მოქმედი გრაფიკის (სია 22) ასლი არქივში.
	 * @param int $dealId დილი, რომლის გრაფიკიც იცვლება
	 * @param string $reason self::REASON_CALC / self::REASON_RESTRUCT
	 * @param int $calcId სია 21-ის ჩანაწერი (ახალი გრაფიკი)
	 * @param array $covered [სტრიქონის ID => გადახდით დაფარული თანხა] - რესტრუქტურიზაცია ითვლის, კალკულატორი არა
	 * @return int არქივის ჩანაწერის ID; 0 - დილს გრაფიკი არ ჰქონდა
	 * @throws \RuntimeException სია ვერ მოიძებნა ან ჩანაწერი ვერ შეიქმნა
	 */
	public static function save($dealId, $reason, $calcId = 0, array $covered = [])
	{
		$dealId = (int)$dealId;
		$rows = $dealId > 0 ? Restructuring::planRows($dealId) : [];
		if (!$rows)
		{
			return 0;
		}
		$iblockId = self::iblockId();
		if ($iblockId <= 0)
		{
			throw new \RuntimeException('სია „ძველი გრაფიკები" ვერ მოიძებნა');
		}

		$out = [];
		$total = 0.0;
		foreach ($rows as $r)
		{
			$p = $r['props'];
			$row = [
				'id' => $r['id'],
				'd' => $r['date'],
				'n' => $r['type'],
				'a' => $r['amount'],
				'g' => $r['gel'],
				'rate' => (string)($p['NBG'] ?? ''),
				'rem' => (string)($p['remainingrincipal'] ?? ''),
			];
			if (array_key_exists($r['id'], $covered))
			{
				$row['c'] = round((float)$covered[$r['id']], 2);
			}
			if ((string)($p[Restructuring::F22_PAID] ?? '') !== '')
			{
				$row['m'] = (string)$p[Restructuring::F22_PAID];
			}
			$out[] = $row;
			$total += $r['amount'];
		}
		$total = round($total, 2);
		Loader::includeModule('crm');
		$deal = \CCrmDeal::GetListEx([], ['ID' => $dealId, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'OPPORTUNITY'])->Fetch();
		$json = json_encode([
			'dealId' => $dealId,
			'reason' => (string)$reason,
			'calcId' => (int)$calcId,
			'archivedAt' => date('d/m/Y H:i'),
			'dealPrice' => $deal ? round((float)$deal['OPPORTUNITY'], 2) : null,
			'total' => $total,
			'covered' => (bool)$covered,
			'rows' => $out,
		], JSON_UNESCAPED_UNICODE);

		$el = new \CIBlockElement();
		$id = (int)$el->Add([
			'IBLOCK_ID' => $iblockId,
			'NAME' => 'ძველი გრაფიკი ' . $dealId . ' - ' . date('d/m/Y H:i'),
			'ACTIVE' => 'Y',
			'PROPERTY_VALUES' => [
				'DEAL' => $dealId,
				'REASON' => (string)$reason,
				'TOTAL' => number_format($total, 2, '.', ',') . ' $',
				'ROWS_COUNT' => count($out),
				'NEW_GRAPH' => $calcId > 0
					? ['VALUE' => ['TYPE' => 'HTML', 'TEXT' => '<a href="/custom/calculator/calculatorGraphPage.php?docID=' . (int)$calcId . '" target="_blank">ახალი გრაფიკი #' . (int)$calcId . '</a>']]
					: '',
				'JSON' => $json,
			],
		], false, false);
		if (!$id)
		{
			throw new \RuntimeException('ძველი გრაფიკი ვერ შეინახა: ' . $el->LAST_ERROR);
		}
		\CIBlockElement::SetPropertyValuesEx($id, $iblockId, [
			'document' => ['VALUE' => ['TYPE' => 'HTML', 'TEXT' => '<a href="/custom/calculator/oldGraphPage.php?docID=' . $id . '" target="_blank">გრაფიკი</a>']],
		]);

		return $id;
	}

	public static function log($message)
	{
		$file = dirname(rtrim(Application::getDocumentRoot(), '/')) . '/' . self::LOG_NAME;
		@file_put_contents($file, date('Y-m-d H:i:s') . ' ' . $message . "\n", FILE_APPEND);
	}
}
