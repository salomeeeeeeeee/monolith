<?php
/**
 * აქტივობის ტიპი დილზე, დილების სიისა და კანბანის ფილტრისთვის.
 *
 * დილის ბარათში აქტივობის ფორმაში ტიპს ირჩევენ (ზარი / ოფისში ვიზიტი / ონლაინ შეხვედრა / შეხსენება /
 * პრიორიტეტული შეხსენება,
 * bitrix/component/crm.entity.editor/template.php) და ტიპი ინახება აქტივობის სათაურად (CRM_TODO, SUBJECT).
 * დილის ველი UF_CRM_ACTIVITY_TYPE (სია, მრავალჯერადი) = დილის ღია (შეუსრულებელი) აქტივობების ტიპები.
 *
 * ახლდება აქტივობის დამატება / შეცვლა / შესრულება / წაშლისას (OnActivityAdd / OnActivityUpdate /
 * OnActivityDelete). ველი იწერება მხოლოდ UF ცხრილში, დილის "შეცვლის თარიღი" არ იცვლება და დილის
 * მოვლენები / BP-ები არ ეშვება. agent "MonolithActivityType::agent();" საათში ერთხელ ყველა დილს
 * გადაამოწმებს (მაგ. დილის ასლი, რომელსაც ველი ძველი დილიდან გადაყვა).
 *
 * ველის შექმნა და პირველი შევსება: MonolithActivityType::ensureField(); MonolithActivityType::resyncAll();
 */

use Bitrix\Main\Loader;

class MonolithActivityType
{
	const FIELD = 'UF_CRM_ACTIVITY_TYPE';
	const ENTITY = 'CRM_DEAL';
	const DEAL_TYPE_ID = 2;
	const PROVIDER = 'CRM_TODO';

	/** აქტივობის სათაური => ველის მნიშვნელობის XML_ID (იგივე სია, რაც template.php-ის activityTypeOptions) */
	const TYPES = [
		'ზარი' => 'CALL',
		'ოფისში ვიზიტი' => 'OFFICE_VISIT',
		'ონლაინ შეხვედრა' => 'ONLINE_MEETING',
		'შეხსენება' => 'REMINDER',
		'პრიორიტეტული შეხსენება' => 'PRIORITY_REMINDER',
	];

	private static $enumMap = null;
	private static $pendingDelete = [];

	/** XML_ID => enum ID; ველი თუ არ არსებობს - [] */
	private static function enumMap()
	{
		if (self::$enumMap === null)
		{
			self::$enumMap = [];
			$field = \CUserTypeEntity::GetList([], ['ENTITY_ID' => self::ENTITY, 'FIELD_NAME' => self::FIELD])->Fetch();
			if ($field)
			{
				$res = \CUserFieldEnum::GetList([], ['USER_FIELD_ID' => $field['ID']]);
				while ($row = $res->Fetch())
				{
					self::$enumMap[$row['XML_ID']] = (int)$row['ID'];
				}
			}
		}

		return self::$enumMap;
	}

	private static function subjectsSql()
	{
		global $DB;
		$list = [];
		foreach (array_keys(self::TYPES) as $subject)
		{
			$list[] = "'" . $DB->ForSql($subject) . "'";
		}

		return implode(',', $list);
	}

	/** დილის ღია აქტივობების ტიპები, enum ID-ები (დალაგებული) */
	public static function wanted($dealId)
	{
		global $DB;
		$map = self::enumMap();
		$ids = [];
		$res = $DB->Query(
			"SELECT DISTINCT a.SUBJECT FROM b_crm_act a"
			. " INNER JOIN b_crm_act_bind b ON b.ACTIVITY_ID = a.ID"
			. " WHERE b.OWNER_TYPE_ID = " . self::DEAL_TYPE_ID . " AND b.OWNER_ID = " . (int)$dealId
			. " AND a.COMPLETED = 'N' AND a.PROVIDER_ID = '" . self::PROVIDER . "'"
			. " AND a.SUBJECT IN (" . self::subjectsSql() . ")"
		);
		while ($row = $res->Fetch())
		{
			$xml = self::TYPES[$row['SUBJECT']] ?? '';
			if ($xml !== '' && isset($map[$xml]))
			{
				$ids[] = $map[$xml];
			}
		}
		$ids = array_values(array_unique($ids));
		sort($ids);

		return $ids;
	}

	/** დილის ველის ახლანდელი მნიშვნელობა, enum ID-ები (დალაგებული) */
	private static function current($dealId)
	{
		global $USER_FIELD_MANAGER;
		$value = $USER_FIELD_MANAGER->GetUserFieldValue(self::ENTITY, self::FIELD, (int)$dealId);
		$ids = [];
		foreach ((array)$value as $v)
		{
			if ((int)$v > 0)
			{
				$ids[] = (int)$v;
			}
		}
		sort($ids);

		return $ids;
	}

	private static function write($dealId, array $ids)
	{
		global $USER_FIELD_MANAGER;
		$USER_FIELD_MANAGER->Update(self::ENTITY, (int)$dealId, [self::FIELD => $ids]);
	}

	/** ერთი დილის ველის განახლება; true - შეიცვალა */
	public static function syncDeal($dealId)
	{
		$dealId = (int)$dealId;
		if ($dealId <= 0 || !self::enumMap())
		{
			return false;
		}
		global $DB;
		if (!$DB->Query("SELECT ID FROM b_crm_deal WHERE ID = " . $dealId)->Fetch())
		{
			return false;
		}
		$wanted = self::wanted($dealId);
		if ($wanted === self::current($dealId))
		{
			return false;
		}
		self::write($dealId, $wanted);

		return true;
	}

	/** აქტივობის დილები (კავშირებიდან) */
	private static function dealIds($activityId, $fields = null)
	{
		$bindings = (is_array($fields) && !empty($fields['BINDINGS']) && is_array($fields['BINDINGS']))
			? $fields['BINDINGS']
			: \CCrmActivity::GetBindings((int)$activityId);
		$ids = [];
		foreach ((array)$bindings as $b)
		{
			if ((int)($b['OWNER_TYPE_ID'] ?? 0) === self::DEAL_TYPE_ID && (int)($b['OWNER_ID'] ?? 0) > 0)
			{
				$ids[] = (int)$b['OWNER_ID'];
			}
		}

		return array_values(array_unique($ids));
	}

	private static function syncDeals(array $dealIds)
	{
		foreach ($dealIds as $dealId)
		{
			self::syncDeal($dealId);
		}
	}

	/** OnActivityAdd / OnActivityUpdate */
	public static function onActivitySave($id, &$fields = null)
	{
		try
		{
			self::syncDeals(self::dealIds($id, $fields));
		}
		catch (\Throwable $e)
		{
			self::log('save ' . $id . ': ' . $e->getMessage());
		}
	}

	/** OnBeforeActivityDelete: წაშლის შემდეგ კავშირები აღარ ჩანს, ამიტომ დილები აქ ინახება */
	public static function onBeforeActivityDelete($id)
	{
		try
		{
			self::$pendingDelete[(int)$id] = self::dealIds($id);
		}
		catch (\Throwable $e)
		{
			self::log('before delete ' . $id . ': ' . $e->getMessage());
		}
	}

	/** OnActivityDelete */
	public static function onActivityDelete($id)
	{
		$id = (int)$id;
		$dealIds = self::$pendingDelete[$id] ?? [];
		unset(self::$pendingDelete[$id]);
		try
		{
			self::syncDeals($dealIds);
		}
		catch (\Throwable $e)
		{
			self::log('delete ' . $id . ': ' . $e->getMessage());
		}
	}

	/** ყველა დილის გადამოწმება: ვისაც ველი ან ღია ტიპიანი აქტივობა აქვს; აბრუნებს შეცვლილი დილების რაოდენობას */
	public static function resyncAll()
	{
		global $DB;
		$map = self::enumMap();
		if (!$map)
		{
			return 0;
		}
		$field = \CUserTypeEntity::GetList([], ['ENTITY_ID' => self::ENTITY, 'FIELD_NAME' => self::FIELD])->Fetch();
		$dealIds = [];
		$res = $DB->Query(
			"SELECT DISTINCT b.OWNER_ID FROM b_crm_act a"
			. " INNER JOIN b_crm_act_bind b ON b.ACTIVITY_ID = a.ID"
			. " WHERE b.OWNER_TYPE_ID = " . self::DEAL_TYPE_ID
			. " AND a.COMPLETED = 'N' AND a.PROVIDER_ID = '" . self::PROVIDER . "'"
			. " AND a.SUBJECT IN (" . self::subjectsSql() . ")"
		);
		while ($row = $res->Fetch())
		{
			$dealIds[(int)$row['OWNER_ID']] = true;
		}
		$res = $DB->Query("SELECT DISTINCT VALUE_ID FROM b_utm_crm_deal WHERE FIELD_ID = " . (int)$field['ID']);
		while ($row = $res->Fetch())
		{
			$dealIds[(int)$row['VALUE_ID']] = true;
		}
		$changed = 0;
		foreach (array_keys($dealIds) as $dealId)
		{
			if (self::syncDeal($dealId))
			{
				$changed++;
			}
		}

		return $changed;
	}

	/** agent: CAgent "MonolithActivityType::agent();", საათში ერთხელ */
	public static function agent()
	{
		try
		{
			if (Loader::includeModule('crm'))
			{
				self::resyncAll();
			}
		}
		catch (\Throwable $e)
		{
			self::log('agent: ' . $e->getMessage());
		}

		return 'MonolithActivityType::agent();';
	}

	/** დილის ველის შექმნა (ერთხელ); აბრუნებს ველის ID-ს */
	public static function ensureField()
	{
		$field = \CUserTypeEntity::GetList([], ['ENTITY_ID' => self::ENTITY, 'FIELD_NAME' => self::FIELD])->Fetch();
		if ($field)
		{
			return (int)$field['ID'];
		}
		$label = ['en' => 'აქტივობის ტიპი'];
		$entity = new \CUserTypeEntity();
		$id = (int)$entity->Add([
			'ENTITY_ID' => self::ENTITY,
			'FIELD_NAME' => self::FIELD,
			'USER_TYPE_ID' => 'enumeration',
			'XML_ID' => self::FIELD,
			'SORT' => 500,
			'MULTIPLE' => 'Y',
			'MANDATORY' => 'N',
			'SHOW_FILTER' => 'E',
			'SHOW_IN_LIST' => 'Y',
			'EDIT_IN_LIST' => 'N',
			'IS_SEARCHABLE' => 'N',
			'SETTINGS' => ['DISPLAY' => 'LIST', 'LIST_HEIGHT' => 4],
			'EDIT_FORM_LABEL' => $label,
			'LIST_COLUMN_LABEL' => $label,
			'LIST_FILTER_LABEL' => $label,
		]);
		if ($id <= 0)
		{
			global $APPLICATION;
			$ex = $APPLICATION->GetException();
			throw new \RuntimeException('ველი ვერ შეიქმნა: ' . ($ex ? $ex->GetString() : ''));
		}
		$values = [];
		$n = 0;
		foreach (self::TYPES as $subject => $xml)
		{
			$values['n' . $n] = ['VALUE' => $subject, 'XML_ID' => $xml, 'SORT' => ($n + 1) * 10, 'DEF' => 'N'];
			$n++;
		}
		(new \CUserFieldEnum())->SetEnumValues($id, $values);
		self::$enumMap = null;

		return $id;
	}

	public static function log($message)
	{
		$file = dirname(rtrim(\Bitrix\Main\Application::getDocumentRoot(), '/')) . '/activity_type.log';
		@file_put_contents($file, date('Y-m-d H:i:s') . ' ' . $message . "\n", FILE_APPEND);
	}
}

AddEventHandler('crm', 'OnActivityAdd', [MonolithActivityType::class, 'onActivitySave']);
AddEventHandler('crm', 'OnActivityUpdate', [MonolithActivityType::class, 'onActivitySave']);
AddEventHandler('crm', 'OnBeforeActivityDelete', [MonolithActivityType::class, 'onBeforeActivityDelete']);
AddEventHandler('crm', 'OnActivityDelete', [MonolithActivityType::class, 'onActivityDelete']);
