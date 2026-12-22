<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true)
{
	die();
}

/**
 * Bitrix vars
 * @global CUser $USER
 * @global CMain $APPLICATION
 * @global CDatabase $DB
 * @var array $arParams
 * @var array $arResult
 * @var CBitrixComponent $component
 * @var string $templateName
 * @var string $templateFile
 * @var string $templateFolder
 * @var string $componentPath
 */

use Bitrix\Crm;
use Bitrix\Crm\Integration\AI\AIManager;
use Bitrix\Crm\Integration\AI\EventHandler;
use Bitrix\Main;
use Bitrix\Main\Web\Json;

Main\UI\Extension::load("ui.label");
Main\UI\Extension::load("crm.entity-editor");
Main\UI\Extension::load("crm.entity-editor.field.requisite");
Main\UI\Extension::load("ui.icons.b24");

Bitrix\Main\Page\Asset::getInstance()->addJs('/bitrix/js/crm/activity.js');

if(Main\Loader::includeModule('calendar'))
{
	\Bitrix\Crm\Integration\Calendar::loadResourcebookingUserfieldExtention();
}

$guid = $arResult['GUID'];
$prefix = mb_strtolower($guid);
$containerID = "{$prefix}_container";
$buttonContainerID = "{$prefix}_buttons";
$createSectionButtonID = "{$prefix}_create_section";
$configMenuButtonID = '';
$configIconID = '';

if($arResult['REST_USE'])
{
	$restSectionButtonID = "{$prefix}_rest_section";
	$arResult['REST_PLACEMENT_TAB_CONFIG']['bottom_button_id'] = $restSectionButtonID;
}

$htmlEditorConfigs = [];
$htmlFieldNames = isset($arResult['ENTITY_HTML_FIELD_NAMES']) && is_array($arResult['ENTITY_HTML_FIELD_NAMES'])
	? $arResult['ENTITY_HTML_FIELD_NAMES']
	: []
;
$bbFieldNames = isset($arResult['ENTITY_BB_FIELD_NAMES']) && is_array($arResult['ENTITY_BB_FIELD_NAMES'])
	? $arResult['ENTITY_BB_FIELD_NAMES']
	: []
;

$hasBBCodeFields = isset($arResult['HAS_BBCODE_FIELDS']) && $arResult['HAS_BBCODE_FIELDS'] === true;
if ($hasBBCodeFields)
{
	Main\UI\Extension::load(['ui.text-editor', 'ui.bbcode.formatter.html-formatter']);
}

foreach ($htmlFieldNames as $fieldName)
{
	$fieldPrefix = $prefix.'_'.strtolower($fieldName);
	$htmlEditorConfigs[$fieldName] = [
		'id' => "{$fieldPrefix}_html_editor",
		'containerId' => "{$fieldPrefix}_html_editor_container",
		'bb' => false,
		'controlsMap' => [
			['id' => 'Bold',  'compact' => true, 'sort' => 10],
			['id' => 'Italic',  'compact' => true, 'sort' => 20],
			['id' => 'Underline',  'compact' => true, 'sort' => 30],
			['id' => 'Strikeout',  'compact' => true, 'sort' => 40],
			['id' => 'RemoveFormat',  'compact' => false, 'sort' => 50],
			['id' => 'Color',  'compact' => false, 'sort' => 60],
			['id' => 'FontSelector',  'compact' => false, 'sort' => 70],
			['id' => 'FontSize',  'compact' => true, 'sort' => 80],
			['separator' => true, 'compact' => false, 'sort' => 90],
			['id' => 'OrderedList',  'compact' => true, 'sort' => 100],
			['id' => 'UnorderedList',  'compact' => true, 'sort' => 110],
			['id' => 'AlignList', 'compact' => false, 'sort' => 120],
			['separator' => true, 'compact' => false, 'sort' => 130],
			['id' => 'InsertLink',  'compact' => true, 'sort' => 140],
			['id' => 'Code',  'compact' => false, 'sort' => 180],
			['id' => 'Quote',  'compact' => false, 'sort' => 190],
			['separator' => true, 'compact' => false, 'sort' => 200],
			['id' => 'Fullscreen',  'compact' => true, 'sort' => 210],
			['id' => 'More',  'compact' => true, 'sort' => 400]
		],
	];
}
foreach ($bbFieldNames as $fieldName)
{
	$fieldPrefix = $prefix.'_'.strtolower($fieldName);
	$htmlEditorConfigs[$fieldName] = [
		'id' => "{$fieldPrefix}_html_editor",
		'containerId' => "{$fieldPrefix}_html_editor_container",
		'bb' => true,
		// only allow tags that are supported in mobile app
		'controlsMap' => [
			['id' => 'Bold',  'compact' => true, 'sort' => 10],
			['id' => 'Italic',  'compact' => true, 'sort' => 20],
			['id' => 'Underline',  'compact' => true, 'sort' => 30],
			['id' => 'Strikeout',  'compact' => true, 'sort' => 40],
			['id' => 'RemoveFormat',  'compact' => false, 'sort' => 50],
			['separator' => true, 'compact' => false, 'sort' => 90],
			['id' => 'OrderedList',  'compact' => true, 'sort' => 100],
			['id' => 'UnorderedList',  'compact' => true, 'sort' => 110],
			['separator' => true, 'compact' => false, 'sort' => 130],
			['id' => 'InsertLink',  'compact' => true, 'sort' => 140],
			['separator' => true, 'compact' => false, 'sort' => 200],
			['id' => 'Fullscreen',  'compact' => true, 'sort' => 210],
		],
	];
}

// @todo: remove?
if (Main\Loader::includeModule('socialnetwork'))
{
	\CJSCore::init(array('socnetlogdest'));

	?><script>
		BX.ready(
			function()
			{
				BX.Crm.EntityEditorCrmSelector.contacts = {};
				BX.Crm.EntityEditorCrmSelector.contactsLast = {};

				BX.Crm.EntityEditorCrmSelector.companies = {};
				BX.Crm.EntityEditorCrmSelector.companiesLast = {};

				BX.Crm.EntityEditorCrmSelector.leads = {};
				BX.Crm.EntityEditorCrmSelector.leadsLast = {};

				BX.Crm.EntityEditorCrmSelector.deals = {};
				BX.Crm.EntityEditorCrmSelector.dealsLast = {};
			}
		);
	</script><?
}

?><div class="crm-entity-card-container-content" id="<?=htmlspecialcharsbx($containerID)?>"></div>
<div class="crm-entity-card-widget-add-btn-container" id="<?=htmlspecialcharsbx($buttonContainerID)?>" style="display:none;">
	<span id="<?=htmlspecialcharsbx($createSectionButtonID)?>" class="crm-entity-add-widget-link">
		<?=GetMessage('CRM_ENTITY_ED_CREATE_SECTION')?>
	</span><?
if($arResult['REST_USE'])
{
	?><span id="<?=htmlspecialcharsbx($restSectionButtonID)?>" class="crm-entity-add-app-link">
		<?=Crm\Integration\Market\Label::isRenamedMarket() ? GetMessage('CRM_ENTITY_ED_REST_SECTION_MSGVER_1') : GetMessage('CRM_ENTITY_ED_REST_SECTION_2')?>
	</span><?
}

if ($arResult['ENABLE_CONFIG_CONTROL'])
{
	$configMenuButtonID = "{$prefix}_config_menu";
	$configIconID = "{$prefix}_config_icon";

	$configIconClassName = $arResult['ENTITY_CONFIG_SCOPE'] === Crm\Entity\EntityEditorConfigScope::COMMON
		? 'crm-entity-card-common'
		: 'crm-entity-card-private';

	$configCaption = Crm\Entity\EntityEditorConfigScope::getCaption(
		$arResult['ENTITY_CONFIG_SCOPE'],
		$arResult['CONFIG_ID'],
		$arResult['USER_SCOPE_ID'],
		($arParams['MODULE_ID'] ?? null)
	);
	?><span id="<?=htmlspecialcharsbx($configIconID)?>" class="<?=$configIconClassName?>" title="<?=$configCaption?>">
	</span><?
	?><span id="<?=htmlspecialcharsbx($configMenuButtonID)?>" class="crm-entity-settings-link">
		<?=$configCaption?>
	</span><?php
}
?>
</div>
<?php
if (!empty($htmlEditorConfigs))
{
	foreach ($htmlEditorConfigs as $fieldName => $htmlEditorConfig)
	{
		$fieldInfo = $arResult['ENTITY_AVAILABLE_FIELDS_INFO'][$fieldName] ?? [];
		?>
		<div id="<?=htmlspecialcharsbx($htmlEditorConfig['containerId'])?>" style="display:none;">
			<?php
			$editorControlsMap = $htmlEditorConfig['controlsMap'];
			$parserList = [];

			if (is_array($arResult['DISABLED_HTML_CONTROLS']))
			{
				$editorControls = [];
				foreach ($editorControlsMap as $item)
				{
					$itemId = $item['id'] ?? false;
					$isSeparator = $item['separator'] ?? false;

					if ($itemId)
					{
						$parserList[] = $itemId;

						if (in_array($itemId, $arResult['DISABLED_HTML_CONTROLS'], true))
						{
							continue;
						}
					}

					if (
						$isSeparator
						&& isset($editorControls[array_key_last($editorControls)]['separator'])
					)
					{
						continue;
					}
					$editorControls[] = $item;
				}
			}
			else
			{
				$editorControls = $editorControlsMap;
			}

			$chtmlEditorParams = [
				'name' => $htmlEditorConfig['id'],
				'id' => $htmlEditorConfig['id'],
				'siteId' => SITE_ID,
				'width' => '100%',
				'minBodyWidth' => 230,
				'normalBodyWidth' => 530,
				'height' => 200,
				'minBodyHeight' => 200,
				'showTaskbars' => false,
				'showNodeNavi' => false,
				'autoResize' => true,
				'autoResizeOffset' => 10,
				'bbCode' => $htmlEditorConfig['bb'],
				'saveOnBlur' => false,
				'bAllowPhp' => false,
				'lazyLoad' => false,
				'limitPhpAccess' => false,
				'setFocusAfterShow' => false,
				'askBeforeUnloadPage' => false,
				'useFileDialogs' => false,
				'controlsMap' => $htmlEditorConfig['controlsMap'],
				'isMentionUnavailable' => $fieldInfo['copilotIntegrationParams']['isMentionUnavailable'] ?? false,
				'isCopilotTextEnabledBySettings' => AIManager::isEnabledInGlobalSettings(EventHandler::SETTINGS_FILL_CRM_TEXT_ENABLED_CODE),
				'copilotParams' => [
					'moduleId' => 'crm',
					'contextId' => 'crm_details_comment_editor_' . $htmlEditorConfig['id'],
					'category' => 'crm_comment_field',
					'autoHide' => true,
				],
			];

			$APPLICATION->IncludeComponent(
				'bitrix:main.post.form',
				'',
				[
					'PARSER' => $parserList,
					'BUTTONS' => $fieldInfo['buttons'] ?? [],
					'UPLOAD_FILE' => false,
					'LHE' => $chtmlEditorParams,
					'isAiImageEnabled' => $fieldInfo['postFormSettings']['isAiImageEnabled'] ?? false,
					'isDnDEnabled' => $fieldInfo['postFormSettings']['isDnDEnabled'] ?? false,
				],
				false,
				[
					"HIDE_ICONS" => "Y",
				]
			);
			?>
		</div>
		<?php
	}
}
?>

<?php if (!empty($arResult['BIZPROC_MANAGER_CONFIG'])):
	$arResult['BIZPROC_MANAGER_CONFIG']['containerId'] = "{$prefix}_bizproc_manager_container";
?><div id="<?= htmlspecialcharsbx($arResult['BIZPROC_MANAGER_CONFIG']['containerId']) ?>" style="display:none;"><?php
	\Bitrix\Main\UI\Extension::load(['bp_starter']);
	if (!class_exists(\Bitrix\Bizproc\Controller\Workflow\Starter::class))
	{
		$APPLICATION->IncludeComponent(
			"bitrix:bizproc.workflow.start",
			'modern',
			[
				'MODULE_ID' => $arResult['BIZPROC_MANAGER_CONFIG']['moduleId'],
				'ENTITY' => $arResult['BIZPROC_MANAGER_CONFIG']['entity'],
				'DOCUMENT_TYPE' => $arResult['BIZPROC_MANAGER_CONFIG']['documentType'],
				'AUTO_EXECUTE_TYPE' => $arResult['BIZPROC_MANAGER_CONFIG']['autoExecuteType'],
			],
		);
	}
	?></div>
<?php endif ?>
<?php
// SOURCE_ID - options removed from the field's item list before the editor is built, so they never show in the dropdown:
//  - UC_61RG25 (ძველი ბაზა): selectable only by users 1 and 3 (any entity);
//  - UC_HN9W32 (სააგენტო/აგენტი): deals only, selectable only by admins - written by the agent form;
//  - deal created automatically (ORIGINATOR_ID = monolith_auto: agent form / site / Dailo): non-admins see only
//    the current source, so it cannot be changed.
// The current value is always kept so it still displays. Server-side guard: local/php_interface/deal_source_lock.php
$sourceAllowedUsers = [1, 3];
$sourceCurrentValue = (string)(
	$arResult['ENTITY_DATA']['SOURCE_ID']
	?? $arResult['PREPARED_ENTITY_DATA']['SOURCE_ID']
	?? ''
);
$sourceHiddenValues = [];
$sourceOnlyCurrent = false;
if (!in_array((int)$GLOBALS['USER']->GetID(), $sourceAllowedUsers, true))
{
	$sourceHiddenValues[] = 'UC_61RG25';
}
if (
	class_exists('MonolithDealSourceLock')
	&& (int)($arResult['ENTITY_TYPE_ID'] ?? 0) === \CCrmOwnerType::Deal
	&& !$GLOBALS['USER']->IsAdmin()
)
{
	$sourceHiddenValues[] = MonolithDealSourceLock::AGENT_SOURCE_ID;
	$sourceOnlyCurrent = $sourceCurrentValue !== ''
		&& MonolithDealSourceLock::isAutoDeal((int)($arResult['ENTITY_ID'] ?? 0));
}
$sourceHiddenValues = array_values(array_diff($sourceHiddenValues, [$sourceCurrentValue]));

if ($sourceHiddenValues || $sourceOnlyCurrent)
{
	$dmgKeepSourceItem = static function ($item) use ($sourceHiddenValues, $sourceOnlyCurrent, $sourceCurrentValue)
	{
		$value = (string)($item['VALUE'] ?? '');
		return $sourceOnlyCurrent
			? $value === $sourceCurrentValue
			: !in_array($value, $sourceHiddenValues, true);
	};

	$dmgFilterSourceItems = function (&$node) use (&$dmgFilterSourceItems, $dmgKeepSourceItem)
	{
		if (!is_array($node))
		{
			return;
		}

		if (
			($node['name'] ?? null) === 'SOURCE_ID'
			&& isset($node['data']['items'])
			&& is_array($node['data']['items'])
		)
		{
			$node['data']['items'] = array_values(array_filter($node['data']['items'], $dmgKeepSourceItem));
		}

		foreach ($node as &$child)
		{
			if (is_array($child))
			{
				$dmgFilterSourceItems($child);
			}
		}
		unset($child);
	};

	if (isset($arResult['ENTITY_SCHEME']))
	{
		$dmgFilterSourceItems($arResult['ENTITY_SCHEME']);
	}
	if (isset($arResult['ENTITY_AVAILABLE_FIELDS']))
	{
		$dmgFilterSourceItems($arResult['ENTITY_AVAILABLE_FIELDS']);
	}
}
?>
<script>
	BX.ready(
		function()
		{
			BX.message(<?=\Bitrix\Main\Web\Json::encode(Crm\Service\Container::getInstance()->getLocalization()->loadMessages())?>);

			BX.CrmEntityType.setCaptions(<?=CUtil::PhpToJSObject(CCrmOwnerType::GetJavascriptDescriptions())?>);
			BX.CrmEntityType.setNotFoundMessages(<?=CUtil::PhpToJSObject(CCrmOwnerType::GetNotFoundMessages())?>);
			<?php if (
				!empty($arResult['USERFIELD_TYPE_REST_CREATE_URL'])
				|| \Bitrix\Crm\Integration\Calendar::isResourceBookingAvailableForEntity($arResult['USER_FIELD_ENTITY_ID'])
			):?>
			BX.Event.EventEmitter.subscribe(
				'BX.UI.EntityUserFieldManager:getTypes',
				function(event)
				{
					var types = event.getData().types;
					if (!BX.Type.isArray(types))
					{
						return;
					}
					<?php if (\Bitrix\Crm\Integration\Calendar::isResourceBookingAvailableForEntity($arResult['USER_FIELD_ENTITY_ID'])):?>
						var index = 0;
						var length = types.length;
						for (; index < length; index++)
						{
							if (types[index].name === 'address')
							{
								break;
							}
						}
						types.splice(index, 0, {
							name: "resourcebooking",
							title: "<?=GetMessageJS('CRM_ENTITY_ED_UF_RESOURCEBOOKING_TITLE')?>",
							legend: "<?=GetMessageJS('CRM_ENTITY_ED_UF_RESOURCEBOOKING_LEGEND')?>"
						});
					<?php endif;?>
					<?php if (!empty($arResult['USERFIELD_TYPE_REST_CREATE_URL'])):?>
						types.push({
							name: "rest_field_type",
							title: "<?=GetMessageJS('CRM_ENTITY_ED_UF_REST_TITLE')?>",
							legend: "<?=GetMessageJS('CRM_ENTITY_ED_UF_REST_LEGEND')?>",
							callback: function()
							{
								BX.SidePanel.Instance.open(
									'<?=$arResult['USERFIELD_TYPE_REST_CREATE_URL']?>',
									{
										cacheable: false,
										allowChangeHistory: false
									}
								);
							}
						});
					<?php endif;?>
					event.setData({
						types: types
					});
				}
			);
			<?php endif;?>

			var contextParams = {
				CATEGORY_ID: <?=$arParams['EXTRAS']['CATEGORY_ID'] ?? 0?>
			};

			var userFieldManager = BX.UI.EntityUserFieldManager.create(
				"<?=CUtil::JSEscape($guid)?>",
				{
					entityId: <?=$arResult['ENTITY_ID']?>,
					enableCreation: <?=$arResult['ENABLE_USER_FIELD_CREATION'] ? 'true' : 'false'?>,
					fieldEntityId: "<?=CUtil::JSEscape($arResult['USER_FIELD_ENTITY_ID'])?>",
					creationSignature: "<?=CUtil::JSEscape($arResult['USER_FIELD_CREATE_SIGNATURE'])?>",
					creationPageUrl: "<?=CUtil::JSEscape($arResult['USER_FIELD_CREATE_PAGE_URL'])?>",
					languages: <?=CUtil::PhpToJSObject($arResult['LANGUAGES'])?>,
					fieldPrefix: "<?=CUtil::JSEscape($arResult['USER_FIELD_PREFIX'])?>",
					contextParams: contextParams,
				}
			);

			var config = BX.UI.EntityConfig.create(
				"<?=CUtil::JSEscape($arResult['CONFIG_ID'])?>",
				{
					data: <?=CUtil::PhpToJSObject($arResult['ENTITY_CONFIG'])?>,
					scope: "<?=CUtil::JSEscape($arResult['ENTITY_CONFIG_SCOPE'])?>",
					userScopes: <?=CUtil::PhpToJSObject($arResult['USER_SCOPES'])?>,
					userScopeId: "<?=CUtil::JSEscape($arResult['USER_SCOPE_ID'])?>",
					enableScopeToggle: <?=$arResult['ENABLE_CONFIG_SCOPE_TOGGLE'] ? 'true' : 'false'?>,
					canUpdatePersonalConfiguration: <?=$arResult['CAN_UPDATE_PERSONAL_CONFIGURATION'] ? 'true' : 'false'?>,
					canUpdateCommonConfiguration: <?=$arResult['CAN_UPDATE_COMMON_CONFIGURATION'] ? 'true' : 'false'?>,
					options: <?=CUtil::PhpToJSObject($arResult['ENTITY_CONFIG_OPTIONS'])?>,
					categoryName: "<?=CUtil::JSEscape($arResult['ENTITY_CONFIG_CATEGORY_NAME'])?>",
					signedParams: "<?=CUtil::JSEscape($arResult['ENTITY_CONFIG_SIGNED_PARAMS'])?>"
				}
			);

			var scheme = BX.UI.EntityScheme.create(
				"<?=CUtil::JSEscape($guid)?>",
				{
					current: <?=CUtil::PhpToJSObject($arResult['ENTITY_SCHEME'])?>,
					available: <?=CUtil::PhpToJSObject($arResult['ENTITY_AVAILABLE_FIELDS'])?>
				}
			);

			BX.UI.EntitySchemeElement.userFieldFileUrlTemplate = "<?=CUtil::JSEscape($arResult['USER_FIELD_FILE_URL_TEMPLATE'])?>";
			BX.UI.EntitySchemeElement.userFieldFileIsAllowSwitchView = "<?= CUtil::JSEscape(Crm\Service\Display\Field\UserField::FILE_IS_ALLOW_SWITCH_VIEW) ?>";

			var model = BX.Crm.EntityEditorModelFactory.create(
				<?=$arResult['ENTITY_TYPE_ID']?>,
				"",
				{ entityTypeId: <?=$arResult['ENTITY_TYPE_ID']?>, data: <?= Json::encode($arResult['PREPARED_ENTITY_DATA'])?> }
			);

			BX.CrmDuplicateSummaryPopup.messages =
			{
				title: "<?=GetMessageJS("CRM_ENTITY_ED_DUP_CTRL_SHORT_SUMMARY_TITLE")?>"
			};

			BX.CrmDuplicateWarningDialog.messages =
			{
				title: "<?=GetMessageJS("CRM_ENTITY_ED_DUP_CTRL_WARNING_DLG_TITLE")?>",
				acceptButtonTitle: "<?=GetMessageJS("CRM_ENTITY_ED_DUP_CTRL_WARNING_ACCEPT_BTN_TITLE")?>",
				cancelButtonTitle: "<?=GetMessageJS("CRM_ENTITY_ED_DUP_CTRL_WARNING_CANCEL_BTN_TITLE")?>"
			};

			BX.CrmEntityType.categoryCaptions = <?=CUtil::PhpToJSObject(\CCrmOwnerType::GetAllCategoryCaptions(true))?>;

			BX.Crm.EntityEditor.messages =
			{
				newSectionTitle: "<?=GetMessageJS('CRM_ENTITY_ED_NEW_SECTION_TITLE')?>",
				inlineEditHint: "<?=GetMessageJS('CRM_ENTITY_ED_INLINE_EDIT_HINT')?>",
				couldNotFindEntityIdError: "<?=GetMessageJS('CRM_ENTITY_ED_COULD_NOT_FIND_ENTITY_ID')?>",
				titleEdit: "<?=GetMessageJS('CRM_ENTITY_ED_TITLE_EDIT')?>",
				titleEditUnsavedChanges: "<?=GetMessageJS('CRM_ENTITY_ED_TITLE_EDIT_UNSAVED_CHANGES')?>",
				checkScope: "<?=GetMessageJS('CRM_ENTITY_ED_CHECK_SCOPE')?>",
				copyPageUrl: "<?= \CUtil::JSEscape($arResult['MESSAGES']['COPY_PAGE_URL'] ?? '') ?>",
				pageUrlCopied: "<?= \CUtil::JSEscape($arResult['MESSAGES']['PAGE_URL_COPIED'] ?? '') ?>",
			};

			BX.Crm.EntityEditorScopeConfig.messages =
			{
				scopeNamePlaceholder: "<?=GetMessageJS('CRM_ENTITY_ED_CONFIG_SCOPE_NAME_PLACEHOLDER')?>",
				scopeSave: "<?=GetMessageJS('CRM_ENTITY_ED_CONFIG_SCOPE_SAVE')?>",
				scopeCancel: "<?=GetMessageJS('CRM_ENTITY_ED_CONFIG_SCOPE_CANCEL')?>",
			};

			BX.UI.EntityUserFieldManager.messages =
			{
				stringLabel: "<?=GetMessageJS('CRM_ENTITY_ED_UF_STRING_LABEL')?>",
				doubleLabel: "<?=GetMessageJS('CRM_ENTITY_ED_UF_DOUBLE_LABEL')?>",
				moneyLabel: "<?=GetMessageJS('CRM_ENTITY_ED_UF_MONEY_LABEL')?>",
				datetimeLabel: "<?=GetMessageJS('CRM_ENTITY_ED_UF_DATETIME_LABEL')?>",
				enumerationLabel: "<?=GetMessageJS('CRM_ENTITY_ED_UF_ENUMERATION_LABEL')?>",
				fileLabel: "<?=GetMessageJS('CRM_ENTITY_ED_UF_FILE_LABEL')?>",
				label: "<?=GetMessageJS('CRM_ENTITY_ED_UF_LABEL')?>",
				stringTitle: "<?=GetMessageJS('CRM_ENTITY_ED_UF_STRING_TITLE')?>",
				stringLegend: "<?=GetMessageJS('CRM_ENTITY_ED_UF_STRING_LEGEND')?>",
				doubleTitle: "<?=GetMessageJS('CRM_ENTITY_ED_UF_DOUBLE_TITLE')?>",
				doubleLegend: "<?=GetMessageJS('CRM_ENTITY_ED_UF_DOUBLE_LEGEND')?>",
				moneyTitle: "<?=GetMessageJS('CRM_ENTITY_ED_UF_MONEY_TITLE')?>",
				moneyLegend: "<?=GetMessageJS('CRM_ENTITY_ED_UF_MONEY_LEGEND')?>",
				booleanTitle: "<?=GetMessageJS('CRM_ENTITY_ED_UF_BOOLEAN_TITLE')?>",
				booleanLegend: "<?=GetMessageJS('CRM_ENTITY_ED_UF_BOOLEAN_LEGEND')?>",
				datetimeTitle: "<?=GetMessageJS('CRM_ENTITY_ED_UF_DATETIME_TITLE')?>",
				datetimeLegend: "<?=GetMessageJS('CRM_ENTITY_ED_UF_DATETIME_LEGEND')?>",
				enumerationTitle: "<?=GetMessageJS('CRM_ENTITY_ED_UF_ENUM_TITLE')?>",
				enumerationLegend: "<?=GetMessageJS('CRM_ENTITY_ED_UF_ENUM_LEGEND')?>",
				urlTitle: "<?=GetMessageJS('CRM_ENTITY_ED_UF_URL_TITLE')?>",
				urlLegend: "<?=GetMessageJS('CRM_ENTITY_ED_UF_URL_LEGEND')?>",
				addressTitle: "<?=GetMessageJS('CRM_ENTITY_ED_UF_ADDRESS_TITLE_2')?>",
				addressLegend: "<?=GetMessageJS('CRM_ENTITY_ED_UF_ADDRESS_LEGEND_2')?>",
				resourcebookingTitle: "<?=GetMessageJS('CRM_ENTITY_ED_UF_RESOURCEBOOKING_TITLE')?>",
				resourcebookingLegend: "<?=GetMessageJS('CRM_ENTITY_ED_UF_RESOURCEBOOKING_LEGEND')?>",
				fileTitle: "<?=GetMessageJS('CRM_ENTITY_ED_UF_FILE_TITLE')?>",
				fileLegend: "<?=GetMessageJS('CRM_ENTITY_ED_UF_FILE_LEGEND')?>",
				customTitle: "<?=GetMessageJS('CRM_ENTITY_ED_UF_CUSTOM_TITLE')?>",
				customLegend: "<?=GetMessageJS('CRM_ENTITY_ED_UF_CUSTOM_LEGEND')?>"
			};

			BX.UI.EntityUserFieldManager.additionalTypeList = <?=\CUtil::PhpToJSObject($arResult['USERFIELD_TYPE_ADDITIONAL'])?>;

			BX.Crm.EntityEditorMoneyPay.messages =
			{
				popupItemTitle: "<?=GetMessageJS('CRM_ENTITY_EM_BUTTON_PAY_POPUP_ITEM_TITLE')?>",
				payButtonLabel: "<?=GetMessageJS('CRM_ENTITY_EM_BUTTON_PAY')?>",
				showPayButton: "<?=GetMessageJS('CRM_ENTITY_EM_SHOW_BUTTON_PAY_MSGVER_1')?>",
				hidePayButton: "<?=GetMessageJS('CRM_ENTITY_EM_HIDE_BUTTON_PAY_MSGVER_1')?>",
				showPaymentDocuments: "<?=GetMessageJS('CRM_ENTITY_EM_SHOW_PAYMENT_DOCUMENTS')?>",
				hidePaymentDocuments: "<?=GetMessageJS('CRM_ENTITY_EM_HIDE_PAYMENT_DOCUMENTS')?>",
			};

			BX.UI.EntityEditorFieldConfigurator.messages =
			{
				labelField: "<?=GetMessageJS('CRM_ENTITY_ED_FIELD_TITLE')?>",
				showAlways: "<?=GetMessageJS('CRM_ENTITY_ED_SHOW_ALWAYS')?>",
				useTimezone: "<?=GetMessageJS('CRM_ENTITY_ED_USE_TIMEZONE')?>",
			};

			BX.Crm.EntityFieldVisibilityConfigurator.messages =
			{
				titleField: "<?=GetMessageJS('CRM_VISIBILITY_ATTR_TITLE')?>",
				labelField: "<?=GetMessageJS('CRM_VISIBILITY_ATTR_LABEL')?>",
				addUserButton: "<?=GetMessageJS('CRM_VISIBILITY_ADD_USER_BUTTON')?>",
			};

			BX.Crm.EntityEditorUserFieldConfigurator.messages =
			{
				labelField: "<?=GetMessageJS('CRM_ENTITY_ED_FIELD_TITLE')?>",
				isRequiredField: "<?=GetMessageJS('CRM_ENTITY_ED_UF_REQUIRED_FIELD')?>",
				isMultipleField: "<?=GetMessageJS('CRM_ENTITY_ED_UF_MULTIPLE_FIELD')?>",
				showAlways: "<?=GetMessageJS('CRM_ENTITY_ED_SHOW_ALWAYS')?>",
				enableTime: "<?=GetMessageJS('CRM_ENTITY_ED_UF_ENABLE_TIME')?>",
				enumItems: "<?=GetMessageJS('CRM_ENTITY_ED_UF_ENUM_ITEMS')?>",
				add: "<?=GetMessageJS('CRM_ENTITY_ED_ADD')?>"
			};

			BX.UI.EntityEditorField.messages =
			{
				hideButtonHint: "<?=GetMessageJS('CRM_ENTITY_ED_HIDE_BUTTON_HINT')?>",
				hideButtonDisabledHint: "<?=GetMessageJS('CRM_ENTITY_ED_HIDE_BUTTON_DISABLED_HINT')?>",
				requiredFieldError: "<?=GetMessageJS('CRM_ENTITY_ED_REQUIRED_FIELD_ERROR')?>",
				add: "<?=GetMessageJS('CRM_ENTITY_ED_ADD')?>",
				hide: "<?=GetMessageJS('CRM_ENTITY_ED_HIDE')?>",
				showAlways: "<?=GetMessageJS('CRM_ENTITY_ED_SHOW_ALWAYS')?>",
				configure: "<?=GetMessageJS('CRM_ENTITY_ED_CONFIGURE')?>",
				isEmpty: "<?=GetMessageJS('CRM_ENTITY_ED_FIELD_EMPTY')?>",
				hideDeniedDlgTitle: "<?=GetMessageJS('CRM_ENTITY_ED_HIDE_TITLE')?>",
				hideDeniedDlgContent: "<?=GetMessageJS('CRM_ENTITY_ED_HIDE_DENIED')?>",
				hiddenInViewMode: "<?=GetMessageJS('CRM_ENTITY_ED_FIELD_HIDDEN_IN_VIEW_MODE')?>",
				isHiddenDueToShowAlwaysChanged: "<?=GetMessageJS('CRM_ENTITY_ED_FIELD_HIDDEN_DUE_TO_SHOW_ALWAYS_CHANGED')?>"
			};

			BX.Crm.EntityEditorUserField.messages =
			{
				moveAddrToRequisite: "<?=GetMessageJS('CRM_ENTITY_ED_MOVE_ADDR_TO_REQUISITE')?>",
				moveAddrToRequisiteHtml: "<?=GetMessageJS('CRM_ENTITY_ED_MOVE_ADDR_TO_REQUISITE_HTML')?>",
				moveAddrToRequisiteBtnStart: "<?=GetMessageJS('CRM_ENTITY_ED_MOVE_ADDR_TO_REQUISITE_BTN_START')?>",
				moveAddrToRequisiteBtnCancel: "<?=GetMessageJS('CRM_ENTITY_ED_MOVE_ADDR_TO_REQUISITE_BTN_CANCEL')?>",
				moveAddrToRequisiteStartSuccess: "<?=GetMessageJS('CRM_ENTITY_ED_MOVE_ADDR_TO_REQUISITE_START_SUCCESS')?>"
			};

			BX.Crm.EntityEditorSection.messages =
			{
				change: "<?=GetMessageJS('CRM_ENTITY_ED_CHANGE')?>",
				cancel: "<?=GetMessageJS('CRM_ENTITY_ED_CANCEL')?>",
				createField: "<?=GetMessageJS('CRM_ENTITY_ED_CREATE_FIELD')?>",
				selectField: "<?=GetMessageJS('CRM_ENTITY_ED_SELECT_FIELD')?>",
				deleteSection: "<?=GetMessageJS('CRM_ENTITY_ED_DELETE_SECTION')?>",
				deleteSectionConfirm: "<?=GetMessageJS('CRM_ENTITY_ED_DELETE_SECTION_CONFIRM')?>",
				selectFieldFromOtherSection: "<?=GetMessageJS('CRM_ENTITY_ED_SELECT_FIELD_FROM_OTHER_SECTION')?>",
				transferDialogTitle: "<?=GetMessageJS('CRM_ENTITY_ED_FIELD_TRANSFER_DIALOG_TITLE')?>",
				nothingSelected: "<?=GetMessageJS('CRM_ENTITY_ED_NOTHIG_SELECTED')?>",
				deleteSectionDenied: "<?=GetMessageJS('CRM_ENTITY_ED_DELETE_SECTION_DENIED')?>",
				openDetails: "<?=GetMessageJS('CRM_ENTITY_ED_SECTION_OPEN_DETAILS')?>"
			};

			BX.UI.EntityEditorBoolean.messages =
			{
				yes: "<?=GetMessageJS('MAIN_YES')?>",
				no: "<?=GetMessageJS('MAIN_NO')?>"
			};

			BX.Crm.EntityEditorUser.messages =
			{
				change: "<?=GetMessageJS('CRM_ENTITY_ED_CHANGE_USER')?>"
			};

			BX.Crm.EntityEditorMultipleUser.messages =
				{
					change: "<?=GetMessageJS('CRM_ENTITY_ED_CHANGE_USER')?>"
				};

			BX.Crm.EntityEditorFileStorage.messages =
			{
				diskAttachFiles: "<?=GetMessageJS('CRM_ENTITY_ED_DISK_ATTACH_FILE')?>",
				diskAttachedFiles: "<?=GetMessageJS('CRM_ENTITY_ED_DISK_ATTACHED_FILES')?>",
				diskSelectFile: "<?=GetMessageJS('CRM_ENTITY_ED_DISK_SELECT_FILE')?>",
				diskSelectFileLegend: "<?=GetMessageJS('CRM_ENTITY_ED_DISK_SELECT_FILE_LEGEND_MSGVER_1')?>",
				diskUploadFile: "<?=GetMessageJS('CRM_ENTITY_ED_DISK_UPLOAD_FILE')?>",
				diskUploadFileLegend: "<?=GetMessageJS('CRM_ENTITY_ED_DISK_UPLOAD_FILE_LEGEND')?>"
			};

			BX.UI.EntityEditorHtml.messages =
			{
				expand: "<?=GetMessageJS('CRM_ENTITY_ED_EXPAND_COMMENT')?>",
				collapse: "<?=GetMessageJS('CRM_ENTITY_ED_COLLAPSE_COMMENT')?>"
			};

			BX.Crm.PrimaryClientEditor.messages =
			{
				select: "<?=GetMessageJS('CRM_ENTITY_ED_SELECT')?>",
				bind: "<?=GetMessageJS('CRM_ENTITY_ED_BIND')?>",
				create: "<?=GetMessageJS('CRM_ENTITY_ED_CREATE')?>"
			};

			BX.Crm.SecondaryClientEditor.messages =
			{
				select: "<?=GetMessageJS('CRM_ENTITY_ED_SELECT')?>",
				create: "<?=GetMessageJS('CRM_ENTITY_ED_CREATE')?>",
				bind: "<?=GetMessageJS('CRM_ENTITY_ED_BIND')?>",
				addParticipant: "<?=GetMessageJS('CRM_ENTITY_ED_ADD_PARTICIPANT')?>"
			};

			BX.Crm.EntityEditorClientSearchBox.messages =
			{
				contactToCreateTag: "<?=GetMessageJS('CRM_ENTITY_ED_NEW_CONTACT')?>",
				companyToCreateTag: "<?=GetMessageJS('CRM_ENTITY_ED_NEW_COMPANY')?>",
				contactToCreateLegend: "<?=GetMessageJS('CRM_ENTITY_ED_NEW_CONTACT_LEGEND')?>",
				companyToCreateLegend: "<?=GetMessageJS('CRM_ENTITY_ED_NEW_COMPANY_LEGEND')?>",
				contactChangeButtonHint: "<?=GetMessageJS('CRM_ENTITY_ED_CONTACT_CHANGE_BUTTON_HINT')?>",
				companyChangeButtonHint: "<?=GetMessageJS('CRM_ENTITY_ED_COMPANY_CHANGE_BUTTON_HINT')?>",
				entityEditTag: "<?=GetMessageJS('CRM_ENTITY_ED_EDIT_TAG')?>",
				notFound: "<?=GetMessageJS('CRM_ENTITY_ED_NOT_FOUND')?>",
				unnamed: "<?=CUtil::JSEscape(\CCrmContact::GetDefaultName())?>",
				untitled: "<?=CUtil::JSEscape(\CCrmCompany::GetDefaultTitle())?>",
				companyChangeButtonHint: "<?=GetMessageJS('CRM_ENTITY_ED_COMPANY_CHANGE_BUTTON_HINT')?>",
				notifyContactToDeal: "<?=GetMessageJS('CRM_CLIENT_EDITOR_NOTIFY_CONTACT_TO_DEAL')?>",
				notifyCompanyToDeal: "<?=GetMessageJS('CRM_CLIENT_EDITOR_NOTIFY_COMPANY_TO_DEAL')?>",
				notifyContactToLead: "<?=GetMessageJS('CRM_CLIENT_EDITOR_NOTIFY_CONTACT_TO_LEAD')?>",
				notifyCompanyToLead: "<?=GetMessageJS('CRM_CLIENT_EDITOR_NOTIFY_COMPANY_TO_LEAD')?>",
				notifyContactToSmartInvoice: "<?=GetMessageJS('CRM_CLIENT_EDITOR_NOTIFY_CONTACT_TO_INVOICE')?>",
				notifyCompanyToSmartInvoice: "<?=GetMessageJS('CRM_CLIENT_EDITOR_NOTIFY_COMPANY_TO_INVOICE')?>",
				notifyContactToCompany: "<?=GetMessageJS('CRM_CLIENT_EDITOR_NOTIFY_CONTACT_TO_COMPANY')?>",
				notifyCompanyToContact: "<?=GetMessageJS('CRM_CLIENT_EDITOR_NOTIFY_COMPANY_TO_CONTACT')?>",
			};

			BX.Crm.ClientEditorCommunicationButton.messages =
			{
				telephonyNotSupported: "<?=GetMessageJS('CRM_ENTITY_ED_TELEPHONY_NOT_SUPPORTED')?>",
				messagingNotSupported: "<?=GetMessageJS('CRM_ENTITY_ED_MESSAGING_NOT_SUPPORTED')?>"
			};

			BX.Crm.EntityEditorEntity.messages =
			{
				select: "<?=GetMessageJS('CRM_ENTITY_ED_SELECT')?>"
			};

			BX.Crm.EntityEditorClientLight.messages =
			{
				addParticipant: "<?=GetMessageJS('CRM_ENTITY_ED_ADD_PARTICIPANT')?>",
				companySearchPlaceholder: "<?=GetMessageJS('CRM_ENTITY_ED_COMPANY_SEARCH_PLACEHOLDER_2')?>",
				contactSearchPlaceholder: "<?=GetMessageJS('CRM_ENTITY_ED_CONTACT_SEARCH_PLACEHOLDER_2')?>",
				enableCompany: "<?=GetMessageJS('CRM_ENTITY_ED_ENABLE_CLIENT_COMPANY')?>",
				disableCompany: "<?=GetMessageJS('CRM_ENTITY_ED_DISABLE_CLIENT_COMPANY')?>",
				enableContact: "<?=GetMessageJS('CRM_ENTITY_ED_ENABLE_CLIENT_CONTACT')?>",
				disableContact: "<?=GetMessageJS('CRM_ENTITY_ED_DISABLE_CLIENT_CONTACT')?>",
				enableAddress: "<?=GetMessageJS('CRM_ENTITY_ED_ENABLE_CLIENT_ADDRESS')?>",
				disableAddress: "<?=GetMessageJS('CRM_ENTITY_ED_DISABLE_CLIENT_ADDRESS')?>",
				enableRequisites: "<?=GetMessageJS('CRM_ENTITY_ED_ENABLE_CLIENT_REQUISITES')?>",
				disableRequisites: "<?=GetMessageJS('CRM_ENTITY_ED_DISABLE_CLIENT_REQUISITES')?>",
				displayContactAtFirst: "<?=GetMessageJS('CRM_ENTITY_ED_DISPLAY_CONTACT_AT_FIRST')?>",
				displayCompanyAtFirst: "<?=GetMessageJS('CRM_ENTITY_ED_DISPLAY_COMPANY_AT_FIRST')?>",
				enableQuickEdit: "<?=GetMessageJS('CRM_ENTITY_ED_ENABLE_QUICK_EDIT')?>",
				disableQuickEdit: "<?=GetMessageJS('CRM_ENTITY_ED_DISABLE_QUICK_EDIT')?>"
			};

			BX.Crm.EntityEditorMoney.messages =
			{
				manualOpportunitySetAutomatic: "<?=GetMessageJS('CRM_EDITOR_MANUAL_OPPORTUNITY_SET_TO_AUTOMATIC')?>"
			}

			BX.Crm.EntityEditorProductRowProxy.messages =
			{
				manualOpportunityConfirmationTitle: "<?=GetMessageJS('CRM_EDITOR_MANUAL_OPPORTUNITY_CONFIRMATION_TITLE')?>",
				manualOpportunityConfirmationText: "<?=GetMessageJS('CRM_EDITOR_MANUAL_OPPORTUNITY_CONFIRMATION_TEXT')?>",
				manualOpportunityConfirmationYes: "<?=GetMessageJS('MAIN_YES')?>",
				manualOpportunityConfirmationNo: "<?=GetMessageJS('MAIN_NO')?>",
				manualOpportunityChangeModeTitle: "<?=
					empty($arResult['MESSAGES']['MANUAL_OPPORTUNITY_CHANGE_MODE_TITLE'])
						? GetMessageJS('CRM_EDITOR_MANUAL_OPPORTUNITY_CHANGE_TITLE_' . $arResult['ENTITY_TYPE_ID'])
						: \CUtil::JSEscape($arResult['MESSAGES']['MANUAL_OPPORTUNITY_CHANGE_MODE_TITLE'])
					?>",
				manualOpportunityChangeModeText: "<?=
					empty($arResult['MESSAGES']['MANUAL_OPPORTUNITY_CHANGE_MODE_TEXT'])
						? GetMessageJS('CRM_EDITOR_MANUAL_OPPORTUNITY_CHANGE_TEXT_' . $arResult['ENTITY_TYPE_ID'])
						: \CUtil::JSEscape($arResult['MESSAGES']['MANUAL_OPPORTUNITY_CHANGE_MODE_TEXT'])
					?>",
				manualOpportunityChangeModeYes: "<?=GetMessageJS('CRM_EDITOR_MANUAL_OPPORTUNITY_CHANGE_VALUE_AUTO')?>",
				manualOpportunityChangeModeNo: "<?=GetMessageJS('CRM_EDITOR_MANUAL_OPPORTUNITY_CHANGE_VALUE_MANUAL')?>"
			};

			BX.Crm.EntityProductListController.messages = BX.Crm.EntityEditorProductRowProxy.messages;

			BX.Crm.ClientEditorEntityRequisitePanel.messages =
			{
				toggle: "<?=GetMessageJS('CRM_ENTITY_ED_TOGGLE_REQUISITES')?>"
			};

			BX.Crm.RequisiteNavigator.messages =
			{
				next: "<?=GetMessageJS('CRM_ENTITY_ED_NAVIGATION_NEXT')?>",
				toggle: "<?=GetMessageJS('CRM_ENTITY_ED_TOGGLE_REQUISITES')?>",
				legend: "<?=GetMessageJS('CRM_ENTITY_ED_NAVIGATION_LEGEND')?>",
				stub: "<?=GetMessageJS('CRM_ENTITY_ED_NO_REQUISITE_STUB')?>"
			};

			BX.Crm.EntityEditorRequisiteSelector.messages =
			{
				bankDetails: "<?=GetMessageJS('CRM_ENTITY_ED_BANK_DETAILS')?>"
			};

			BX.Crm.EntityEditorRequisiteListItem.messages =
			{
				deleteTitle: "<?=GetMessageJS("CRM_ENTITY_ED_REQUISITE_DELETE_DLG_TITLE")?>",
				deleteConfirm: "<?=GetMessageJS("CRM_ENTITY_ED_REQUISITE_DELETE_DLG_CONTENT")?>"
			};

			BX.Crm.EntityEditorRequisiteList.messages =
			{
				deleteTitle: "<?=GetMessageJS("CRM_ENTITY_ED_REQUISITE_DELETE_DLG_TITLE")?>",
				deleteConfirm: "<?=GetMessageJS("CRM_ENTITY_ED_REQUISITE_DELETE_DLG_CONTENT")?>"
			};

			BX.Crm.EntityEditorRecurringV2.messages =
			{
				notRepeat: "<?=GetMessageJS('CRM_ENTITY_ED_RECURRING_NOT_REPEAT')?>",
				modeTitle: "<?=GetMessageJS('CRM_ENTITY_ED_RECURRING_MODE_TITLE')?>",
				hide: "<?=GetMessageJS('CRM_ENTITY_ED_HIDE')?>"
			};

			BX.Crm.EntityEditorPayment.messages =
			{
				paymentWasPaid: "<?=GetMessageJS('CRM_ENTITY_ED_PAYMENT_WAS_PAID')?>",
				paymentWasNotPaid: "<?=GetMessageJS('CRM_ENTITY_ED_PAYMENT_WAS_NOT_PAID')?>",
				paymentCancel: "<?=GetMessageJS('CRM_ENTITY_ED_PAYMENT_CANCEL')?>",
				paymentReturn: "<?=GetMessageJS('CRM_ENTITY_ED_PAYMENT_RETURN')?>",
				documentTitle: "<?=GetMessageJS('CRM_ENTITY_ED_PAYMENT_DOCUMENT_TITLE')?>",
				addDocument: "<?=GetMessageJS('CRM_ENTITY_ED_PAYMENT_ADD_DOCUMENT')?>",
				sum: "<?=GetMessageJS('CRM_ENTITY_ED_PAYMENT_SUM')?>",
			};

			BX.Crm.EntityEditorOrderController.messages =
			{
				saveChanges: "<?=GetMessageJS('CRM_ENTITY_ED_PAYMENT_SAVE_CHANGES')?>",
				saveConfirm: "<?=GetMessageJS('CRM_ENTITY_ED_PAYMENT_SAVE_CONFIRM')?>",
				save: "<?=GetMessageJS('CRM_ENTITY_ED_PAYMENT_SAVE')?>",
				notSave: "<?=GetMessageJS('CRM_ENTITY_ED_PAYMENT_NOT_SAVE')?>"
			};

			BX.Crm.EntityEditorPaymentStatus.messages =
			{
				paymentWasPaid: "<?=GetMessageJS('CRM_ENTITY_ED_PAYMENT_WAS_PAID')?>",
				paymentWasNotPaid: "<?=GetMessageJS('CRM_ENTITY_ED_PAYMENT_WAS_NOT_PAID')?>",
				paymentCancel: "<?=GetMessageJS('CRM_ENTITY_ED_PAYMENT_CANCEL')?>",
				paymentReturn: "<?=GetMessageJS('CRM_ENTITY_ED_PAYMENT_RETURN')?>"
			};

			BX.Crm.EntityEditorShipment.messages =
			{
				deliveryAllowed: "<?=GetMessageJS('CRM_ENTITY_ED_SHIPMENT_DELIVERY_ALLOWED')?>",
				deducted: "<?=GetMessageJS('CRM_ENTITY_ED_SHIPMENT_DEDEUCTED')?>",
				trackingNumberTitle: "<?=GetMessageJS('CRM_ENTITY_ED_SHIPMENT_TRACKING_NUMBER_TITLE')?>",
				documentTitle: "<?=GetMessageJS('CRM_ENTITY_ED_SHIPMENT_DOCUMENT_TITLE')?>",
				addDocument: "<?=GetMessageJS('CRM_ENTITY_ED_SHIPMENT_ADD_DOCUMENT')?>",
				deliveryService: "<?=GetMessageJS('CRM_ENTITY_ED_SHIPMENT_DELIVERY_SERVICE')?>",
				deliveryProfile: "<?=GetMessageJS('CRM_ENTITY_ED_SHIPMENT_DELIVERY_PROFILE')?>",
				price: "<?=GetMessageJS('CRM_ENTITY_ED_SHIPMENT_DELIVERY_PRICE')?>",
				profile: "<?=GetMessageJS('CRM_ENTITY_ED_SHIPMENT_PROFILE')?>",
				deliveryPriceCalculated: "<?=GetMessageJS('CRM_ENTITY_ED_SHIPMENT_DELIVERY_PRICE_CALCULATED')?>",
				deliveryPriceCalculatedHint: "<?=GetMessageJS('CRM_ENTITY_ED_SHIPMENT_DELIVERY_PRICE_CALCULATED_HINT')?>",
				deliveryStore: "<?=GetMessageJS('CRM_ENTITY_ED_SHIPMENT_DELIVERY_STORE')?>",
				refresh: "<?=GetMessageJS('CRM_ENTITY_ED_SHIPMENT_REFRESH')?>",
			};

			BX.Crm.EntityEditorDeliverySelector.messages =
			{
				notSelected: "<?=GetMessageJS('CRM_ENTITY_ED_DELIVERY_SELECTOR_NOT_SELECTED')?>",
				deliveryStore: "<?=GetMessageJS('CRM_ENTITY_ED_SHIPMENT_DELIVERY_STORE')?>",
				deliveryProfile: "<?=GetMessageJS('CRM_ENTITY_ED_SHIPMENT_DELIVERY_PROFILE')?>",
			};

			BX.Crm.EntityEditorPaySystemSelector.messages =
			{
				notSelected: "<?=GetMessageJS('CRM_ENTITY_ED_PAY_SYSTEM_SELECTOR_NOT_SELECTED')?>",
			};

			BX.Crm.EntityEditorOrderPropertySubsection.messages =
			{
				linkToSettings: "<?=GetMessageJS('CRM_ENTITY_ED_CHILD_ENTITY_MENU_SETTINGS_LINK')?>"
			};
			BX.Crm.EntityEditorOrderPropertyWrapper.messages =
			{
				createField: "<?=GetMessageJS('CRM_ENTITY_ED_ORDER_PROPERTY_CREATE')?>",
				insertField: "<?=GetMessageJS('CRM_ENTITY_ED_ORDER_PROPERTY_INSERT')?>",
				selectField: "<?=GetMessageJS('CRM_ENTITY_ED_ORDER_PROPERTY_SELECT')?>",
				disabledBlockTitle: "<?=GetMessageJS('CRM_ENTITY_ED_ORDER_PROPERTY_UNKNOWN_GROUP')?>"
			};

			BX.Crm.EntityEditorPaymentCheck.messages =
			{
				titleFieldSum: "<?=GetMessageJS('CRM_ENTITY_ED_ORDER_PAYMENT_CHECK_SUM')?>",
				titleFieldDateCreate: "<?=GetMessageJS('CRM_ENTITY_ED_ORDER_PAYMENT_CHECK_DATE_CREATE')?>",
				titleFieldType: "<?=GetMessageJS('CRM_ENTITY_ED_ORDER_PAYMENT_CHECK_TYPE')?>",
				titleFieldCashBoxName: "<?=GetMessageJS('CRM_ENTITY_ED_ORDER_PAYMENT_CHECK_CASHBOX_NAME')?>",
				titleFieldStatus: "<?=GetMessageJS('CRM_ENTITY_ED_ORDER_PAYMENT_CHECK_STATUS')?>",
				titleFieldLink: "<?=GetMessageJS('CRM_ENTITY_ED_ORDER_PAYMENT_CHECK_LINK')?>",
				emptyCheckList: "<?=GetMessageJS('CRM_ENTITY_ED_ORDER_PAYMENT_CHECK_EMPTY')?>"
			};

			BX.Crm.EntityEditorOrderProductProperty.messages =
			{
				addProductProperty: "<?=GetMessageJS('CRM_ENTITY_ED_ORDER_ADD_PRODUCT_PROPERTY_LINK')?>",
				fieldBlockTitle: "<?=GetMessageJS('CRM_ENTITY_ED_ORDER_PRODUCT_FIELD_BLOCK_TITLE')?>",
				fieldTitleName: "<?=GetMessageJS('CRM_ENTITY_ED_ORDER_PRODUCT_FIELD_NAME')?>",
				fieldTitleValue: "<?=GetMessageJS('CRM_ENTITY_ED_ORDER_PRODUCT_FIELD_VALUE')?>",
				fieldTitleCode: "<?=GetMessageJS('CRM_ENTITY_ED_ORDER_PRODUCT_FIELD_CODE')?>",
				fieldTitleSort: "<?=GetMessageJS('CRM_ENTITY_ED_ORDER_PRODUCT_FIELD_SORT')?>"
			};
			BX.Crm.EntityEditorOrderUser.messages =
			{
				change: "<?=GetMessageJS('CRM_ENTITY_ED_CHANGE_USER')?>",
				searchPlaceholder: "<?=GetMessageJS('CRM_ENTITY_ED_ORDER_USER_SEARCH_PLACEHOLDER')?>",
			};

			BX.Crm.EntityEditorOrderClientSearchBox.messages =
			{
				notFound: "<?=GetMessageJS('CRM_ENTITY_ED_NOT_FOUND')?>"
			};

			BX.Crm.EntityEditorCalculatedDeliveryPrice.messages =
			{
				refresh: "<?=GetMessageJS('CRM_ENTITY_ED_SHIPMENT_REFRESH')?>",
			};

			BX.Crm.EntityEditorDocumentNumber.messages =
			{
				numeratorSettingsContextItem: "<?=GetMessageJS('CRM_ENTITY_ED_DOCUMENT_NUMBER_NUMERATOR_SETTINGS_CONTEXT_ITEM')?>",
			};

			BX.Crm.EntityEditorEntityTag.messages =
			{
				footerCreateLead: "<?=GetMessageJS('CRM_ENTITY_ED_ENTITY_TAG_FOOTER_CREATE_LEAD')?>",
				footerCreateDeal: "<?=GetMessageJS('CRM_ENTITY_ED_ENTITY_TAG_FOOTER_CREATE_DEAL')?>",
				footerCreateInvoice: "<?=GetMessageJS('CRM_ENTITY_ED_ENTITY_TAG_FOOTER_CREATE_INVOICE')?>",
				footerCreateQuote: "<?=GetMessageJS('CRM_ENTITY_ED_ENTITY_TAG_FOOTER_CREATE_QUOTE')?>",
				footerCreateDynamic: "<?=GetMessageJS('CRM_ENTITY_ED_ENTITY_TAG_FOOTER_CREATE_DYNAMIC')?>",
			};

			BX.message(
				{
					"CRM_EDITOR_SAVE": "<?=GetMessageJS('CRM_ENTITY_ED_SAVE')?>",
					"CRM_EDITOR_CONTINUE": "<?=GetMessageJS('CRM_ENTITY_ED_CONTINUE')?>",
					"CRM_EDITOR_CANCEL": "<?=GetMessageJS('CRM_ENTITY_ED_CANCEL')?>",
					"CRM_EDITOR_DELETE": "<?=GetMessageJS('CRM_ENTITY_ED_DELETE')?>",
					"CRM_EDITOR_ADD": "<?=GetMessageJS('CRM_ENTITY_ED_ADD')?>",
					"CRM_EDITOR_ADD_REQUISITE": "<?=GetMessageJS('CRM_EDITOR_ADD_REQUISITE')?>",
					"CRM_EDITOR_ADD_BANK_DETAILS": "<?=GetMessageJS('CRM_EDITOR_ADD_BANK_DETAILS')?>",
					"CRM_EDITOR_CONFIRMATION": "<?=GetMessageJS('CRM_EDITOR_CONFIRMATION')?>",
					"CRM_EDITOR_CLOSE_CONFIRMATION": "<?=GetMessageJS('CRM_EDITOR_CLOSE_CONFIRMATION')?>",
					"CRM_EDITOR_SAVE_ERROR_TITLE": "<?=GetMessageJS('CRM_EDITOR_SAVE_ERROR_TITLE')?>",
					"CRM_EDITOR_SAVE_ERROR_CONTENT": "<?=GetMessageJS('CRM_EDITOR_SAVE_ERROR_CONTENT')?>",
					"CRM_EDITOR_PAYMENT_PAID": "<?=GetMessageJS('CRM_EDITOR_PAYMENT_PAID')?>",
					"CRM_EDITOR_PAYMENT_NOT_PAID": "<?=GetMessageJS('CRM_EDITOR_PAYMENT_NOT_PAID')?>",
					"CRM_EDITOR_CANCEL_CONFIRMATION": "<?=GetMessageJS('CRM_EDITOR_CANCEL_CONFIRMATION')?>",
					"CRM_EDITOR_YES": "<?=GetMessageJS('MAIN_YES')?>",
					"CRM_EDITOR_NO": "<?=GetMessageJS('MAIN_NO')?>",
					"CRM_EDITOR_PHONE": "<?=GetMessageJS('CRM_EDITOR_PHONE')?>",
					"CRM_EDITOR_EMAIL": "<?=GetMessageJS('CRM_EDITOR_EMAIL')?>",
					"CRM_EDITOR_ADDRESS": "<?=GetMessageJS('CRM_EDITOR_ADDRESS')?>",
					"CRM_EDITOR_REQUISITES": "<?=GetMessageJS('CRM_EDITOR_REQUISITES')?>",
					"CRM_EDITOR_PLACEMENT_CAUTION": "<?=GetMessageJS('CRM_EDITOR_PLACEMENT_CAUTION')?>",
				}
			);

			BX.Crm.EntityPhaseLayout.colors =
				{
					process: "<?=Bitrix\Crm\Color\PhaseColorScheme::PROCESS_COLOR?>",
					success: "<?=Bitrix\Crm\Color\PhaseColorScheme::SUCCESS_COLOR?>",
					failure: "<?=Bitrix\Crm\Color\PhaseColorScheme::FAILURE_COLOR?>",
					apology: "<?=Bitrix\Crm\Color\PhaseColorScheme::FAILURE_COLOR?>"
				};

			var bizprocManager = null;
			var restPlacementTabManager = null;
			<?if(!$arResult['IS_EMBEDDED']){?>
			bizprocManager = BX.Crm.EntityBizprocManager.create(
				"<?=CUtil::JSEscape($guid)?>",
				<?=\Bitrix\Main\Web\Json::encode($arResult['BIZPROC_MANAGER_CONFIG'])?>
			);

			restPlacementTabManager = BX.Crm.EntityRestPlacementManager.create(
				"<?=CUtil::JSEscape($guid)?>",
				<?=\CUtil::PhpToJSObject($arResult['REST_PLACEMENT_TAB_CONFIG'])?>
			);
			<?}?>

			BX.Crm.EntityEditor.setDefault(
				BX.Crm.EntityEditor.create(
					"<?=CUtil::JSEscape($guid)?>",
					{
						model,
						config,
						scheme,
						bizprocManager,
						restPlacementTabManager,
						userFieldManager,
						entityTypeName: "<?=CUtil::JSEscape($arResult['ENTITY_TYPE_NAME'])?>",
						entityTypeId: <?=$arResult['ENTITY_TYPE_ID']?>,
						entityTypeTitle: "<?= CUtil::JSEscape($arResult['ENTITY_TYPE_TITLE']) ?>",
						useFieldsSearch: true,
						useForceFieldsAdd: true,
						entityId: <?=$arResult['ENTITY_ID']?>,
						moduleId: 'crm',
						validators: <?=CUtil::PhpToJSObject($arResult['ENTITY_VALIDATORS'])?>,
						controllers: <?=CUtil::PhpToJSObject($arResult['ENTITY_CONTROLLERS'])?>,
						detailManagerId: "<?=CUtil::JSEscape($arResult['DETAIL_MANAGER_ID'])?>",
						additionalFieldsData: <?= CUtil::PhpToJSObject($arResult['ADDITIONAL_FIELDS_DATA']) ?>,
						canCreateContact: <?=CUtil::PhpToJSObject($arResult['CAN_CREATE_CONTACT'])?>,
						canCreateCompany: <?=CUtil::PhpToJSObject($arResult['CAN_CREATE_COMPANY'])?>,
						duplicateControl: <?=CUtil::PhpToJSObject($arResult['DUPLICATE_CONTROL'])?>,
						initialMode: "<?=CUtil::JSEscape($arResult['INITIAL_MODE'])?>",
						enableModeToggle: <?=$arResult['ENABLE_MODE_TOGGLE'] ? 'true' : 'false'?>,
						enableVisibilityPolicy: <?=$arResult['ENABLE_VISIBILITY_POLICY'] ? 'true' : 'false'?>,
						isToolPanelAlwaysVisible: <?=$arResult['IS_TOOL_PANEL_ALWAYS_VISIBLE'] ? 'true' : 'false'?>,
						enableToolPanel: <?=$arResult['ENABLE_TOOL_PANEL'] ? 'true' : 'false'?>,
						enableBottomPanel: <?=$arResult['ENABLE_BOTTOM_PANEL'] ? 'true' : 'false'?>,
						enableFieldsContextMenu: <?=$arResult['ENABLE_FIELDS_CONTEXT_MENU'] ? 'true' : 'false'?>,
						enablePageTitleControls: <?=$arResult['ENABLE_PAGE_TITLE_CONTROLS'] ? 'true' : 'false'?>,
						enablePageTitleControlsViaToolbar: <?=$arResult['ENABLE_PAGE_TITLE_CONTROLS_VIA_TOOLBAR'] ? 'true' : 'false'?>,
						enablePageTitleEdit: <?=$arResult['ENABLE_PAGE_TITLE_EDIT'] ? 'true' : 'false'?>,
						enableCommunicationControls: <?=$arResult['ENABLE_COMMUNICATION_CONTROLS'] ? 'true' : 'false'?>,
						enableExternalLayoutResolvers: <?=$arResult['ENABLE_EXTERNAL_LAYOUT_RESOLVERS'] ? 'true' : 'false'?>,
						readOnly: <?=$arResult['READ_ONLY'] ? 'true' : 'false'?>,
						enableAjaxForm: <?=$arResult['ENABLE_AJAX_FORM'] ? 'true' : 'false'?>,
						enableRequiredUserFieldCheck: <?=$arResult['ENABLE_REQUIRED_USER_FIELD_CHECK'] ? 'true' : 'false'?>,
						enableSectionEdit: <?=$arResult['ENABLE_SECTION_EDIT'] ? 'true' : 'false'?>,
						enableSectionCreation: <?=$arResult['ENABLE_SECTION_CREATION'] ? 'true' : 'false'?>,
						enableSettingsForAll: <?=$arResult['ENABLE_SETTINGS_FOR_ALL'] ? 'true' : 'false'?>,
						inlineEditLightingHint: "<?=CUtil::JSEscape($arResult['INLINE_EDIT_LIGHTING_HINT'] ?? null)?>",
						inlineEditSpotlightId: "<?=CUtil::JSEscape($arResult['INLINE_EDIT_SPOTLIGHT_ID'] ?? '')?>",
						enableInlineEditSpotlight: <?=$arResult['ENABLE_INLINE_EDIT_SPOTLIGHT'] ? 'true' : 'false'?>,
						containerId: "<?=CUtil::JSEscape($containerID)?>",
						buttonContainerId: "<?=CUtil::JSEscape($buttonContainerID)?>",
						createSectionButtonId: "<?=CUtil::JSEscape($createSectionButtonID)?>",
						configMenuButtonId: "<?=CUtil::JSEscape($configMenuButtonID)?>",
						configIconId: "<?=CUtil::JSEscape($configIconID)?>",
						htmlEditorConfigs: <?=CUtil::PhpToJSObject($htmlEditorConfigs)?>,
						serviceUrl: "<?=CUtil::JSEscape($arResult['SERVICE_URL'])?>",
						externalContextId: "<?=CUtil::JSEscape($arResult['EXTERNAL_CONTEXT_ID'])?>",
						contextId: "<?=CUtil::JSEscape($arResult['CONTEXT_ID'])?>",
						context: <?=CUtil::PhpToJSObject($arResult['CONTEXT'])?>,
						entityDetailsUrl: "<?=CUtil::JSEscape($arResult['PATH_TO_ENTITY_DETAILS'])?>",
						contactCreateUrl: "<?=CUtil::JSEscape($arResult['PATH_TO_CONTACT_CREATE'])?>",
						contactEditUrl: "<?=CUtil::JSEscape($arResult['PATH_TO_CONTACT_EDIT'])?>",
						contactRequisiteSelectUrl: "<?=CUtil::JSEscape($arResult['PATH_TO_CONTACT_REQUISITE_SELECT'])?>",
						companyCreateUrl: "<?=CUtil::JSEscape($arResult['PATH_TO_COMPANY_CREATE'])?>",
						companyEditUrl: "<?=CUtil::JSEscape($arResult['PATH_TO_COMPANY_EDIT'])?>",
						companyRequisiteSelectUrl: "<?=CUtil::JSEscape($arResult['PATH_TO_COMPANY_REQUISITE_SELECT'])?>",
						requisiteEditUrl: "<?=CUtil::JSEscape($arResult['PATH_TO_REQUISITE_EDIT'])?>",
						options: <?=CUtil::PhpToJSObject($arResult['EDITOR_OPTIONS'])?>,
						attributeConfig: <?=CUtil::PhpToJSObject($arResult['ATTRIBUTE_CONFIG'])?>,
						showEmptyFields: <?=$arResult['SHOW_EMPTY_FIELDS'] ? 'true' : 'false'?>,
                        ajaxData: <?=CUtil::PhpToJSObject($arResult['COMPONENT_AJAX_DATA'])?>,
						isEmbedded: <?=$arResult['IS_EMBEDDED'] ? 'true' : 'false'?>,
						customToolPanelButtons: <?=CUtil::PhpToJSObject($arResult['CUSTOM_TOOL_PANEL_BUTTONS'])?>,
						toolPanelButtonsOrder: <?=CUtil::PhpToJSObject($arResult['TOOL_PANEL_BUTTONS_ORDER'])?>,
						restrictions: <?=CUtil::PhpToJSObject($arResult['RESTRICTIONS'])?>,
						canUsePull: <?= CUtil::PhpToJSObject(($arResult['CAN_USE_PULL'] ?? 'N') === 'Y') ?>,
						pullTag: "<?= CUtil::JSEscape($arResult['PULL_TAG'] ?? '') ?>",
						pullModuleId: "<?= CUtil::JSEscape($arResult['PULL_MODULE_ID'] ?? '') ?>",
						analyticsConfig: <?= CUtil::PhpToJSObject($arResult['ANALYTICS_CONFIG'] ?? []) ?>,
						personalViewAllowed: <?= $arResult['PERSONAL_VIEW_ALLOWED'] ? 'true' : 'false'?>,
						mainCanHandleUfTooltips: <?= JSON::encode($arResult['MAIN_CAN_HANDLE_UF_TOOLTIPS']) ?>,
						hostColumnForQuickEditorId: <?= JSON::encode($arResult['HOST_COLUMN_FOR_QUICK_EDITOR_ID']) ?>,
					}
				)
			);
		}
	);
</script>



<?php
//afterUpdateCode

GLOBAL $USER;
$userID = $USER->GetID();
$userGroups = $USER->GetUserGroupArray();

$urlParts = explode('/', "//{$_SERVER['HTTP_HOST']}{$_SERVER['REQUEST_URI']}");
$dealInfo = array();
$leadInfo = array();
$paymentsArr = array();
$subscriptionFeeInfo = null;

function getDealInfoForDublTemplate($dealID) {
    $res = CCrmDeal::GetListEx(array("ID" => "ASC"), array("ID" => $dealID), false, false, array("ID","CATEGORY_ID","STAGE_ID","ASSIGNED_BY_ID", "DATE_CREATE"));
    if ($arDeal = $res->Fetch()) return $arDeal;
    return array();
}

function getLeadInfoForDublTemplate($leadID) {
    $res = CCrmLead::GetListEx(array("ID" => "ASC"), array("ID" => $leadID), false, false, array("ID"));
    if ($arLead = $res->Fetch()) return $arLead;
    return array();
}

if (!function_exists('getDealInfoByIDEntity')) {
	function getDealInfoByIDEntity($dealID)
	{
		$res = CCrmDeal::GetList(array("ID" => "ASC"), array("ID" => $dealID), array());
		if ($arDeal = $res->Fetch()) {
			return $arDeal;
		}
		return array();
	}
}

if (!function_exists('getCIBlockElementsByFilterT')) {
	function getCIBlockElementsByFilterT($arFilter = array())
	{
		$arElements = array();
		$arSelect = array("ID", "IBLOCK_ID", "NAME", "DATE_ACTIVE_FROM", "DATE_CREATE", "PROPERTY_*");
		$res = CIBlockElement::GetList(array(), $arFilter, false, array("nPageSize" => 999), $arSelect);
		while ($ob = $res->GetNextElement()) {
			$arFilds = $ob->GetFields();
			$arProps = $ob->GetProperties();
			$arPushs = array();
			foreach ($arFilds as $key => $arFild)
				$arPushs[$key] = $arFild;
			foreach ($arProps as $key => $arProp)
				$arPushs[$key] = $arProp["VALUE"];
			array_push($arElements, $arPushs);
		}
		return $arElements;
	}
}

if (!function_exists('moneyFormatNum_CRM_ENTITY')) {
	function moneyFormatNum_CRM_ENTITY($num, $currency = "USD") {
		if ($currency == "GEL") {
			$num = floatval(preg_replace('/[^\d.]/', '', $num));
			$numMoney = number_format($num, 2) . "₾";
		} else {
			$num = floatval(preg_replace('/[^\d.]/', '', $num));
			$numMoney = "$" . number_format($num, 2);
		}
		return $numMoney;
	}
}

if (!function_exists('moneyToNum_CRM_ENTITY')) {
	function moneyToNum_CRM_ENTITY($num) {
		$num = floatval(preg_replace('/[^\d.]/', '', $num));
		return $num;
	}
}

if (!function_exists('moneyFormatNum_CRM_ENTITY_GEL')) {
	function moneyFormatNum_CRM_ENTITY_GEL($num) {
		$num = floatval(preg_replace('/[^\d.]/', '', $num));
		$numMoney = "₾" . number_format($num, 2);
		return $numMoney;
	}
}

$dealId = 0;
$isDealEntity = !empty($arResult['ENTITY_TYPE_ID'])
	&& (int)$arResult['ENTITY_TYPE_ID'] === \CCrmOwnerType::Deal;
if ($isDealEntity && !empty($arResult['ENTITY_ID'])) {
	$dealId = (int)$arResult['ENTITY_ID'];
}
if ($dealId <= 0 && isset($urlParts[4]) && $urlParts[4] == "deal" && isset($urlParts[6]) && is_numeric($urlParts[6]) && $urlParts[6] != 0) {
	$dealId = (int)$urlParts[6];
}

if (isset($urlParts[4]) && $urlParts[4] == "deal" && $dealId > 0) {
    $dealInfo = getDealInfoForDublTemplate($dealId);
}
if (isset($urlParts[4]) && $urlParts[4] == "lead" && isset($urlParts[6]) && is_numeric($urlParts[6]) && $urlParts[6] != 0) {
    $leadInfo = getLeadInfoForDublTemplate($urlParts[6]);
}

if ($dealId > 0 && ($isDealEntity || (isset($urlParts[4]) && $urlParts[4] == "deal")) && Main\Loader::includeModule('iblock') && Main\Loader::includeModule('crm')) {
	$deal = getDealInfoByIDEntity($dealId);
	$isGel = !empty($deal['CURRENCY_ID']) && $deal['CURRENCY_ID'] === 'GEL';

	$paymentsArr = array(
		"PAYMENTS_SUM" => 0,
		"PAYMENTS_SUM_GEL" => 0,
		"PAYMENTS_SUM_FORMATED" => 0,
		"PAYMENTS_SUM_FORMATED_GEL" => 0,
		"PAYMENT_PLAN_SUM" => 0,
		"PAYMENT_PLAN_SUM_FORMATED" => 0,
		"OPPORTUNITY" => 0,
		"diff" => 0,
	);

	// სია 23 — გადახდები
	$resPayments = getCIBlockElementsByFilterT(array(
		"IBLOCK_ID" => 23,
		"PROPERTY_DEAL" => $dealId,
	));
	foreach ($resPayments as $payment) {
		// უკუგატარება (refund = YES) ჯამს აკლდება
		$sign = (($payment["refund"] ?? "") === "YES") ? -1 : 1;
		$paymentsArr["PAYMENTS_SUM"] += $sign * moneyToNum_CRM_ENTITY($payment["TANXA"] ?? 0);
		$paymentsArr["PAYMENTS_SUM_GEL"] += $sign * moneyToNum_CRM_ENTITY($payment["tanxa_gel"] ?? 0);
	}
	$paymentsArr["PAYMENTS_SUM_FORMATED"] = moneyFormatNum_CRM_ENTITY($paymentsArr["PAYMENTS_SUM"]);
	$paymentsArr["PAYMENTS_SUM_FORMATED_GEL"] = moneyFormatNum_CRM_ENTITY_GEL($paymentsArr["PAYMENTS_SUM_GEL"]);

	// სია 22 — განვადება
	$resPaymentPlan = getCIBlockElementsByFilterT(array(
		"IBLOCK_ID" => 22,
		"PROPERTY_DEAL" => $dealId,
	));

	if ($isGel) {
		$paymentsArr["OPPORTUNITY"] = moneyFormatNum_CRM_ENTITY($deal["OPPORTUNITY"] ?? 0, "GEL");
		foreach ($resPaymentPlan as $paymentPlan) {
			$paymentsArr["PAYMENT_PLAN_SUM"] += moneyToNum_CRM_ENTITY($paymentPlan["amount_GEL"] ?? 0);
		}
		$paymentsArr["diff"] = moneyToNum_CRM_ENTITY($paymentsArr["OPPORTUNITY"]) - moneyToNum_CRM_ENTITY($paymentsArr["PAYMENT_PLAN_SUM"]);
		$paymentsArr["diff"] = moneyFormatNum_CRM_ENTITY($paymentsArr["diff"], "GEL");
		$paymentsArr["PAYMENT_PLAN_SUM_FORMATED"] = moneyFormatNum_CRM_ENTITY($paymentsArr["PAYMENT_PLAN_SUM"], "GEL");
	} else {
		$paymentsArr["OPPORTUNITY"] = moneyFormatNum_CRM_ENTITY($deal["OPPORTUNITY"] ?? 0, "USD");
		foreach ($resPaymentPlan as $paymentPlan) {
			$paymentsArr["PAYMENT_PLAN_SUM"] += moneyToNum_CRM_ENTITY($paymentPlan["TANXA"] ?? 0);
		}
		$paymentsArr["diff"] = moneyToNum_CRM_ENTITY($paymentsArr["OPPORTUNITY"]) - moneyToNum_CRM_ENTITY($paymentsArr["PAYMENT_PLAN_SUM"]);
		$paymentsArr["diff"] = moneyFormatNum_CRM_ENTITY($paymentsArr["diff"], "USD");
		$paymentsArr["PAYMENT_PLAN_SUM_FORMATED"] = moneyFormatNum_CRM_ENTITY($paymentsArr["PAYMENT_PLAN_SUM"], "USD");
	}

	// აბონირება (local/php_interface/subscription_fee.php)
	if (function_exists('subscriptionFeeStatusForDeal')) {
		$subscriptionFeeInfo = array(
			"IBLOCK_ID" => subscriptionFeePaymentIblockId(),
			"STATUS" => subscriptionFeeStatusForDeal($dealId),
		);
	}
}


?>
<style>
#crm-details-category-changer-container {
    display: none !important;
}

.ui-btn-split.intranet-binding-menu-btn,
button.ui-btn.ui-btn-icon-setting {
    display: none !important;
}

[id*="_convert_"] {
    display: none !important;
}

#crm_entity_bp_starter {
    display: none !important;
}

.leac-title-menu {
	padding: 10px;
	margin-bottom: 10px;
}

.leac-title-menu span {
	font-weight: bold;
	color: #39c3ef;
	font-size: 17px;
	margin-right: 15px;
}

</style>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">

<script>
BX.ready(function() {
    var lastStage = null;

    // Restricted stages for non-admins (group 17 included) - no exceptions
    var restrictedStagesForGroup17 = ['FINAL_INVOICE', 'UC_NSTB3H', 'UC_NJ7A78', 'PREPAYMENT_INVOICE', 'EXECUTING'];
    var isAdminForStages = (userID == 1 || userID == 3);

    function isStageCellBlocked(cellStageId) {
        return restrictedStagesForGroup17.indexOf(cellStageId) !== -1;
    }

    // Re-evaluated every tick, so the lock follows the deal's current stage
    function syncRestrictedStageCells() {
        document.querySelectorAll('[data-id]').forEach(function(cell) {
            var cellStageId = cell.getAttribute('data-id');
            if (restrictedStagesForGroup17.indexOf(cellStageId) === -1) {
                return;
            }

            if (isStageCellBlocked(cellStageId)) {
                cell.setAttribute('data-dmg-stage-locked', 'true');
                cell.style.pointerEvents = 'none';
                cell.style.cursor = 'not-allowed';
            } else if (cell.hasAttribute('data-dmg-stage-locked')) {
                cell.removeAttribute('data-dmg-stage-locked');
                cell.style.pointerEvents = '';
                cell.style.cursor = '';
            }
        });
    }

    if (!isAdminForStages) {
        // Capture-phase block in case the pointer-events lock is bypassed (bound once)
        if (!window.__dmgRestrictedStageClickBound) {
            window.__dmgRestrictedStageClickBound = true;
            document.addEventListener('click', function(e) {
                var cell = e.target && e.target.closest && e.target.closest('[data-id]');
                if (cell && isStageCellBlocked(cell.getAttribute('data-id'))) {
                    e.preventDefault();
                    e.stopPropagation();
                    e.stopImmediatePropagation();
                }
            }, true);
        }

        // Save button hide - started once (previously a new interval was created every 500ms)
        if (!window.__dmgSaveBtnHideBound) {
            window.__dmgSaveBtnHideBound = true;
            setInterval(function() {
                var saveGilaki = document.querySelector('.webform-small-button.webform-small-button-accept');
                if (saveGilaki) {
                    saveGilaki.style.display = 'none';
                }
            }, 100);
        }
    }

	setInterval(function() {

        if (!isAdminForStages) {
            syncRestrictedStageCells();
        }

    var editor = BX.Crm && BX.Crm.EntityEditor && BX.Crm.EntityEditor.getDefault && BX.Crm.EntityEditor.getDefault();
    var model = editor && editor.getModel && editor.getModel();
    var stage = model && model.getField('STAGE_ID');

    // Company field 
    var companyAllowedStages = ['EXECUTING', 'UC_NSTB3H', 'UC_NJ7A78', 'WON'];
    var clientBlock = document.querySelector("[data-cid='CLIENT']");
    if (clientBlock) {
        var titleEls = clientBlock.querySelectorAll('.crm-entity-widget-content-block-title');
        titleEls.forEach(function(titleEl) {
            var text = (titleEl.textContent || '').trim().toLowerCase();
            if (text === 'company' || text === 'კომპანია') {
                var row = titleEl.closest('.crm-entity-widget-content-inner-row');
                if (row) {
                    row.style.display = companyAllowedStages.indexOf(stage) !== -1 ? '' : 'none';
                }
            }
        });
    }

    // UF_CRM_1789115794556 — visible & required only when SOURCE_ID is EMAIL
    // Same SOURCE_ID show/hide + save-button-block pattern used for
    // UF_CRM_1760686426502 (source "CALL") on other projects.
    // Placed above the stage-guard below so it re-checks on every tick,
    // since changing SOURCE_ID does not change STAGE_ID.
	(function() {
    function toggleEmailField() {
        var emailFieldCid = 'UF_CRM_1789115794556';
        var saveBtn = document.querySelector('[title="[Ctrl+Enter]"]');
        var errId = 'emailFieldRequiredError';
        var errHtml = '<span id="' + errId + '" style="margin:5px; font-weight:bold; color:red;">შეავსეთ ველი: ინფორმაციის წყარო</span>';
        var existingErr = document.getElementById(errId);

        var sourceInput = document.querySelector('[name="SOURCE_ID"]');
        var sourceValue = null;

        if (sourceInput) {
            // edit mode — raw code lives on the input/select itself
            sourceValue = sourceInput.value;
        } else {
            // view mode — no [name] input, read the rendered label instead
            var sourceDisplay = document.querySelector("[data-cid='SOURCE_ID']");
            sourceValue = sourceDisplay?.children[3]?.children[0]?.innerText
                || sourceDisplay?.children[2]?.children[0]?.innerText;
        }

        var isEmailSource = sourceValue === 'EMAIL' || sourceValue === 'Email' || sourceValue === 'ზარი';

        var emailField = document.querySelector("[data-cid='" + emailFieldCid + "']");
        if (emailField) {
            emailField.style.display = isEmailSource ? '' : 'none';
        }

        if (isEmailSource) {
            var emailInput = document.querySelector("[name='" + emailFieldCid + "']");
            var emailValue = emailInput
                ? emailInput.value
                : (emailField?.children[3]?.children[0]?.innerText || emailField?.children[2]?.children[0]?.innerText);

            if (!emailValue) {
                if (!existingErr && saveBtn) {
                    saveBtn.insertAdjacentHTML('beforebegin', errHtml);
                }
                if (saveBtn) saveBtn.style.pointerEvents = 'none';
            } else {
                if (existingErr) existingErr.remove();
                if (saveBtn) saveBtn.style.pointerEvents = 'auto';
            }
        } else {
            if (existingErr) existingErr.remove();
            if (saveBtn) saveBtn.style.pointerEvents = 'auto';
        }
    }

    toggleEmailField(); // run once immediately on load
    setInterval(toggleEmailField, 500); // keep re-checking so view-mode renders catch up
})();

    if (stage === lastStage) return;
    lastStage = stage;

        // user_lld2uqra
        var el = document.querySelector("[data-cid='user_lld2uqra']");
        if (el) {
            var hideLld = ['NEW', 'UC_WX29F1', 'PREPARATION'].indexOf(stage) !== -1;
            el.style.display = hideLld ? 'none' : '';
            if (!hideLld) {
                el.style.pointerEvents = 'none';
                el.style.userSelect = 'none';
            }
        }

        // OPPORTUNITY_WITH_CURRENCY
        var opp = document.querySelector("[data-cid='OPPORTUNITY_WITH_CURRENCY']");
        if (opp) {
            opp.style.pointerEvents = 'none';
            opp.style.userSelect = 'none';
        }

        // user_mb1jno9p
        var hiddenStages = ['NEW', 'UC_WX29F1', 'PREPARATION', 'PREPAYMENT_INVOICE', 'FINAL_INVOICE'];
        var mb = document.querySelector("[data-cid='user_mb1jno9p']");
        if (mb) mb.style.display = hiddenStages.indexOf(stage) !== -1 ? 'none' : '';

        // user_qztp1b6v
        var qz = document.querySelector("[data-cid='user_qztp1b6v']");
        if (qz) qz.style.display = (stage && stage.indexOf('LOSE') !== -1) ? '' : 'none';

        // catalog tab
        var catalog = document.getElementById('crm_scope_detail_c_deal__catalog');
        if (catalog) catalog.style.display = stage === 'NEW' ? 'none' : '';

		// Company field — visible only on EXECUTING, UC_NSTB3H, UC_NJ7A78, WON
		var companyAllowedStages = ['EXECUTING', 'UC_NSTB3H', 'UC_NJ7A78', 'WON'];
		var clientBlock = document.querySelector("[data-cid='CLIENT']");
		if (clientBlock) {
			var titleEls = clientBlock.querySelectorAll('.crm-entity-widget-content-block-title');
			titleEls.forEach(function(titleEl) {
				var text = (titleEl.textContent || '').trim().toLowerCase();
				if (text === 'company' || text === 'კომპანია') {
					var row = titleEl.closest('.crm-entity-widget-content-inner-row');
					if (row) {
						row.style.display = companyAllowedStages.indexOf(stage) !== -1 ? '' : 'none';
					}
				}
			});
		}
		// tab_lists_21, 22, 23 — visible on EXECUTING, UC_NSTB3H, UC_NJ7A78, WON
		// tab_lists_23 (გადახდები) — also visible on UC_QFL99J for users 1, 3 and group 22
		var allowedTabStages = ['EXECUTING', 'UC_NSTB3H', 'UC_NJ7A78', 'WON'];
		var canSeePaymentsOnFailStage = <?= (
			in_array((int)$userID, [1, 3], true)
			|| in_array(22, array_map('intval', (array)$userGroups), true)
		) ? 'true' : 'false' ?>;

		['crm_scope_detail_c_deal__tab_lists_21', 'crm_scope_detail_c_deal__tab_lists_22', 'crm_scope_detail_c_deal__tab_lists_23'].forEach(function(tabId) {
			var tab = document.getElementById(tabId);
			if (!tab) return;

			var visible = allowedTabStages.indexOf(stage) !== -1
				|| (
					tabId === 'crm_scope_detail_c_deal__tab_lists_23'
					&& stage === 'UC_QFL99J'
					&& canSeePaymentsOnFailStage
				);

			tab.style.display = visible ? '' : 'none';
		});

// tab_event — always visible regardless of stage
var eventTab = document.getElementById('crm_scope_detail_c_deal__tab_event');
if (eventTab) eventTab.style.display = '';


     // more_button
var hideMoreStages = ['NEW', 'UC_WX29F1', 'PREPARATION', 'PREPAYMENT_INVOICE', 'FINAL_INVOICE', 'EXECUTING', 'UC_NSTB3H', 'UC_NJ7A78','WON'];
var moreBtn = document.getElementById('crm_scope_detail_c_deal__more_button');
if (moreBtn) {
    var isAdminForMoreBtn = (userID == 1 || userID == 3);
    if (isAdminForMoreBtn) {
        moreBtn.style.display = '';
    } else {
        moreBtn.style.display = hideMoreStages.indexOf(stage) !== -1 ? 'none' : '';
    }
}

		// Hide document button
        var dealId = <?= isset($dealInfo['ID']) ? intval($dealInfo['ID']) : 0 ?>;
        if (dealId) {
            var docBtn = document.getElementById('toolbar_deal_details_' + dealId + '_document');
            if (docBtn) docBtn.style.display = 'none';
        }


        // main-buttons (hide all children except deal scope when stage is NEW)
        var box = document.querySelector('.main-buttons');
        if (box) {
            Array.from(box.children).forEach(function(child) {
                if (child.id === 'crm_scope_detail_c_deal_' || child.querySelector('#crm_scope_detail_c_deal__main')) {
                    child.style.display = '';
                    return;
                }
                child.style.display = stage === 'NEW' ? 'none' : '';
            });
        }

        // user_irhcfh47 (permission-gated field) — locked for everyone except admin (1, 3), on every stage
        // Exception: UF_CRM_1782206163787 stays editable for everyone
        var ih = document.querySelector("[data-cid='user_irhcfh47']");
        if (ih) {
            ih.style.display = '';

            var isAdmin = (userID == 1 || userID == 3);
            var ihEditableFields = ['UF_CRM_1782206163787'];

            if (isAdmin) {
                // Admin: fully unlock everything
                ih.style.pointerEvents = '';
                ih.style.userSelect = '';
                ih.style.opacity = '';
                ih.querySelectorAll('[data-cid]').forEach(function(field) {
                    field.style.pointerEvents = '';
                    field.style.userSelect = '';
                    field.style.opacity = '';
                    field.querySelectorAll('.ui-entity-editor-field-edit, .ui-entity-editor-field-edit-button').forEach(function(btn) {
                        btn.style.display = '';
                    });
                });
            } else {
                // Everyone else: locked, no exceptions
                ih.style.pointerEvents = '';
                ih.style.userSelect = '';
                ih.style.opacity = '';

                ih.querySelectorAll('[data-cid]').forEach(function(field) {
                    if (ihEditableFields.indexOf(field.getAttribute('data-cid')) !== -1) {
                        field.style.pointerEvents = '';
                        field.style.userSelect = '';
                        field.style.opacity = '';
                        return;
                    }
                    field.style.pointerEvents = 'none';
                    field.style.userSelect = 'none';
                    field.style.opacity = '0.7';
                    field.querySelectorAll('.ui-entity-editor-field-edit, .ui-entity-editor-field-edit-button').forEach(function(btn) {
                        btn.style.display = 'none';
                    });
                });
            }
        }

    }, 500);

    // MutationObserver — scoped, not document.body
    function hideSystemCommentActions() {
        document.querySelectorAll('.crm-timeline__card').forEach(card => {
            var textBlock = card.querySelector('.crm-timeline__editable-text_text');
            if (textBlock && textBlock.innerText.includes("სისტემური კომენტარი:")) {
                var a1 = card.querySelector('.crm-timeline__card-action');
                var a2 = card.querySelector('.crm-timeline__editable-text_edit-icon');
                if (a1) a1.style.display = 'none';
                if (a2) a2.style.display = 'none';
            }
        });
    }

    hideSystemCommentActions();

    // Scope observer to timeline container only, not entire body
    var timelineContainer = document.querySelector('.crm-timeline') || document.body;
    var observer = new MutationObserver(hideSystemCommentActions);
    observer.observe(timelineContainer, { childList: true, subtree: true });
});
</script>

<script>
var userID = <?php echo json_encode($userID, JSON_UNESCAPED_UNICODE); ?>;
var paymentsArr = <?php echo json_encode($paymentsArr ?? [], JSON_UNESCAPED_UNICODE); ?>;

(function() {
    var pathname = window.location.pathname.split("/");

    var userGroups = <?php echo json_encode($userGroups); ?>;
    var dealInfo = <?php echo json_encode($dealInfo); ?>;
    var leadInfo = <?php echo json_encode($leadInfo); ?>;

    if ((pathname[2] == "deal" || pathname[2] == "lead") && pathname[3] == "details") {
        var lastPhoneNumber = "";

        setInterval(function() {

			
            if (!document.getElementById("checkSamePhoneInDeals")) {
                var newDiv = document.createElement("div");
                newDiv.id = "checkSamePhoneInDeals";

                var clientElement = document.querySelector("[data-cid='CLIENT']");
                if (clientElement) {
                    clientElement.appendChild(newDiv);
                }
            }

            var phoneField1 = document.querySelector(".crm-entity-widget-client-contact-phone");
            var phoneField2 = document.querySelector(".crm-entity-widget-content-input-phone");
            var phoneField3 = document.querySelector("[data-cid='PHONE']");

            var phoneValue = "";

            if (phoneField1 && phoneField1.textContent) {
                phoneValue = phoneField1.textContent;
            } else if (phoneField2 && phoneField2.value) {
                phoneValue = phoneField2.value;
            } else if (phoneField3 && phoneField3.innerText) {
                phoneValue = phoneField3.innerText;
            }

            if (phoneValue) {
                phoneValue = phoneValue.replace(/\D/g, "");
                phoneValue = phoneValue.slice(-9);

                if (phoneValue.length == 9 && lastPhoneNumber != phoneValue) {
                    lastPhoneNumber = phoneValue;
                    getDealsByPhone(phoneValue, pathname[4]);
                }
            }
        }, 2000);
    }
	

	function getDealsByPhone(phone, id) {
        var type = "deal";

        fetch(location.origin + "/rest/local/api/deal/getByPhone.php?id=" + id + "&phone=" + phone + "&type=" + type)
            .then(function(response) { return response.json(); })
            .then(function(data) {
                if (data.status == 200) {
                    var drawDivs = "";

                    if (document.getElementById("checkSamePhoneInDeals")) {
                        document.getElementById("checkSamePhoneInDeals").innerHTML = "";
                        drawDivs += drawFields(data.res.DEALS, "deal");
                    }

                    var total = data.res.DEALS.length;
                    document.getElementById("checkSamePhoneInDeals").innerHTML =
                        '<div style="margin-top:10px; font-family: sans-serif;">' +
                            '<div style="' +
                                'display:inline-flex; align-items:center; gap:8px;' +
                                'background:#fff0f0; border:1.5px solid #e53935;' +
                                'border-radius:8px; padding:6px 12px;' +
                                'cursor:pointer; user-select:none;' +
                            '" onclick="(document.getElementById(\'dealsInfosBlock\').style.display===\'none\') ? showDealsInfos() : hideDealsInfos();">' +
                                '<span style="' +
                                    'background:#e53935; color:#fff;' +
                                    'font-size:11px; font-weight:700;' +
                                    'border-radius:50px; padding:2px 8px; letter-spacing:0.5px;' +
                                '">' + total + '</span>' +
                                '<span style="color:#c62828; font-weight:600; font-size:13px;">დუბლირება</span>' +
                                '<i id="showArrow" class="fa fa-chevron-down" style="color:#e53935; font-size:11px;"></i>' +
                                '<i id="hideArrow" class="fa fa-chevron-up" style="color:#e53935; font-size:11px; display:none;"></i>' +
                            '</div>' +
                            '<div id="dealsInfosBlock" style="display:none; margin-top:6px;">' +
                                drawDivs +
                            '</div>' +
                        '</div>';
                } else {
                    if (document.getElementById("checkSamePhoneInDeals")) {
                        document.getElementById("checkSamePhoneInDeals").innerHTML = "";
                    }
                }
            })
            .catch(function(error) { console.error('Error:', error); });
    }

	function drawFields(infos, type) {
    var drawDivs = "";
    for (var i = 0; i < infos.length; i++) {
        var info = infos[i];
        var detailUrl = type == "lead"
            ? location.origin + "/crm/lead/details/" + info["ID"] + "/"
            : location.origin + "/crm/deal/details/" + info["ID"] + "/";

        var dateStr = info["DATE_CREATE"] ? '<span style="color:#888; background:#f5f5f5; border-radius:4px; padding:1px 6px;">📅 ' + info["DATE_CREATE"] + '</span>' : '';

        var stageValue = info["STAGE_NAME"] || info["STAGE_ID"] || "";
        var stageStr = stageValue ? '<span style="color:#5a3e00; background:#fff3cd; border-radius:4px; padding:1px 6px;">🏷️ ' + stageValue + '</span>' : '';

        drawDivs += '<div style="' +
            'display:flex; align-items:center; gap:8px;' +
            'background:#fff; border:1px solid #ffcdd2;' +
            'border-left:3px solid #e53935;' +
            'border-radius:6px; padding:6px 10px; margin-bottom:4px;' +
            'font-family:sans-serif; font-size:12px; color:#333;' +
        '">' +
            '<a href="' + detailUrl + '" style="' +
                'color:#e53935; font-weight:700; text-decoration:none;' +
                'background:#ffebee; border-radius:4px; padding:2px 6px; white-space:nowrap;' +
            '">#' + info["ID"] + '</a>' +
            '<span style="color:#666;">📞 ' + info["PHONE"] + '</span>' +
            stageStr +
            dateStr +
            '<span style="color:#555; margin-left:auto;">👤 ' + info["RESPONSIBLE_NAME"] + '</span>' +
        '</div>';
    }
    return drawDivs;
}
    window.showDealsInfos = function() {
        var block = document.getElementById("dealsInfosBlock");
        var hideArrow = document.getElementById("hideArrow");
        var showArrow = document.getElementById("showArrow");
        if (block) block.style.display = "block";
        if (hideArrow) hideArrow.style.display = "";
        if (showArrow) showArrow.style.display = "none";
    };

    window.hideDealsInfos = function() {
        var block = document.getElementById("dealsInfosBlock");
        var hideArrow = document.getElementById("hideArrow");
        var showArrow = document.getElementById("showArrow");
        if (block) block.style.display = "none";
        if (hideArrow) hideArrow.style.display = "none";
        if (showArrow) showArrow.style.display = "";
    };
})();
</script>

<script>
(function() {
    var pathname = window.location.pathname.split("/");

    if (pathname[2] == "deal" && pathname[3] == "details") {

        if (!document.getElementById('dmg-activity-type-styles')) {
            var activityTypeStyles = document.createElement('style');
            activityTypeStyles.id = 'dmg-activity-type-styles';
            activityTypeStyles.textContent = `
                .dmg-activity-type-select {
                    position: relative;
                    flex: 1;
                    min-width: 0;
                    max-width: 100%;
                    font-family: "Open Sans", "Helvetica Neue", Helvetica, Arial, sans-serif;
                    font-size: 13px;
                    user-select: none;
                }
                [class*="todo-editor-v2__header"] .dmg-activity-type-select {
                    margin-right: 8px;
                }
                input[data-dmg-title-hidden="true"] {
                    display: none !important;
                }
                .dmg-activity-type-trigger {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 8px;
                    width: 100%;
                    min-height: 36px;
                    padding: 7px 12px;
                    background: #fff;
                    border: 1px solid #c6cdd3;
                    border-radius: 4px;
                    color: #525c69;
                    cursor: pointer;
                    box-sizing: border-box;
                    transition: border-color .15s ease, box-shadow .15s ease;
                }
                .dmg-activity-type-trigger:hover {
                    border-color: #9fa4ab;
                }
                .dmg-activity-type-select.is-open .dmg-activity-type-trigger {
                    border-color: #2fc6f6;
                    box-shadow: 0 0 0 1px rgba(47, 198, 246, .25);
                }
                .dmg-activity-type-trigger.is-placeholder {
                    color: #a8adb4;
                }
                .dmg-activity-type-label {
                    display: flex;
                    align-items: center;
                    gap: 8px;
                    overflow: hidden;
                    white-space: nowrap;
                    text-overflow: ellipsis;
                }
                .dmg-activity-type-icon {
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    width: 18px;
                    height: 18px;
                    flex-shrink: 0;
                    font-size: 14px;
                    line-height: 1;
                }
                .dmg-activity-type-arrow {
                    flex-shrink: 0;
                    width: 8px;
                    height: 8px;
                    border-right: 2px solid #828b95;
                    border-bottom: 2px solid #828b95;
                    transform: rotate(45deg) translateY(-2px);
                    transition: transform .15s ease;
                }
                .dmg-activity-type-select.is-open .dmg-activity-type-arrow {
                    transform: rotate(-135deg) translateY(2px);
                }
                /* The menu lives in <body> while open (position: fixed), so the timeline card cannot clip it */
                .dmg-activity-type-menu {
                    position: fixed;
                    z-index: 3000;
                    margin: 0;
                    padding: 4px 0;
                    list-style: none;
                    background: #fff;
                    border: 1px solid #e0e4e8;
                    border-radius: 4px;
                    box-shadow: 0 8px 20px rgba(0, 0, 0, .12);
                    box-sizing: border-box;
                    overflow-y: auto;
                    font-family: "Open Sans", "Helvetica Neue", Helvetica, Arial, sans-serif;
                    font-size: 13px;
                    user-select: none;
                }
                .dmg-activity-type-option {
                    display: flex;
                    align-items: center;
                    gap: 8px;
                    padding: 9px 12px;
                    color: #333;
                    cursor: pointer;
                    transition: background-color .12s ease;
                }
                .dmg-activity-type-option:hover,
                .dmg-activity-type-option.is-selected {
                    background: #f0f7fb;
                    color: #2067b0;
                }
            `;
            document.head.appendChild(activityTypeStyles);
        }

        var activityTypeOptions = [
            { value: 'ზარი', icon: '📞' },
            { value: 'ოფისში ვიზიტი', icon: '🏢' },
            { value: 'ონლაინ შეხვედრა', icon: '💻' },
            { value: 'შეხსენება', icon: '🔔' },
            { value: 'პრიორიტეტული შეხსენება', icon: '❗' }
        ];

        var setActivityTitleValue = function(titleInput, value) {
            if (!titleInput || !value) {
                return;
            }

            titleInput.value = value;
            titleInput.dispatchEvent(new Event('input', { bubbles: true }));
            titleInput.dispatchEvent(new Event('change', { bubbles: true }));
        };

        var findActivityEditor = function(saveButton) {
            return saveButton.closest('[class*="todo-editor-v2"]') ||
                saveButton.closest('.ui-text-editor') ||
                (saveButton.parentElement && saveButton.parentElement.children[0]);
        };

        var findTitleInput = function(activityEditor) {
            if (!activityEditor) {
                return null;
            }

            return activityEditor.querySelector('input[class*="--title"]') ||
                activityEditor.querySelector('[class*="todo-editor-v2__header"] input[type="text"]');
        };

        var closeActivityTypeMenus = function() {
            document.querySelectorAll('.dmg-activity-type-select.is-open').forEach(function(el) {
                el.classList.remove('is-open');
            });
            document.querySelectorAll('.dmg-activity-type-menu').forEach(function(el) {
                el.remove();
            });
        };

        // Puts the open menu under its field; above it when there is not enough room below.
        // The menu never leaves the window: it gets a max height and scrolls inside.
        var placeActivityTypeMenu = function(wrapper) {
            var menu = wrapper.__dmgMenu;
            if (!menu || !menu.parentNode) {
                return;
            }
            if (!document.body.contains(wrapper)) {
                closeActivityTypeMenus();
                return;
            }

            var rect = wrapper.getBoundingClientRect();
            var gap = 4;
            var edge = 8;
            var below = window.innerHeight - rect.bottom - gap - edge;
            var above = rect.top - gap - edge;

            menu.style.maxHeight = '';
            var openUp = menu.offsetHeight > below && above > below;

            menu.style.left = rect.left + 'px';
            menu.style.width = rect.width + 'px';
            menu.style.maxHeight = Math.max(openUp ? above : below, 80) + 'px';
            if (openUp) {
                menu.style.top = '';
                menu.style.bottom = (window.innerHeight - rect.top + gap) + 'px';
            } else {
                menu.style.bottom = '';
                menu.style.top = (rect.bottom + gap) + 'px';
            }
        };

        if (!window.__dmgActivityTypeCloseHandler) {
            window.__dmgActivityTypeCloseHandler = true;
            document.addEventListener('click', closeActivityTypeMenus);

            var replaceOpenActivityTypeMenus = function(event) {
                var target = event && event.target;
                if (target && target.closest && target.closest('.dmg-activity-type-menu')) {
                    return;
                }
                document.querySelectorAll('.dmg-activity-type-select.is-open').forEach(placeActivityTypeMenu);
            };
            window.addEventListener('scroll', replaceOpenActivityTypeMenus, true);
            window.addEventListener('resize', replaceOpenActivityTypeMenus);
        }

        var createActivityTypeSelect = function(onChange) {
            var selectedValue = '';

            var wrapper = document.createElement('div');
            wrapper.className = 'dmg-activity-type-select';

            var trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.className = 'dmg-activity-type-trigger is-placeholder';

            var label = document.createElement('span');
            label.className = 'dmg-activity-type-label';
            label.innerHTML = '<span class="dmg-activity-type-icon">📋</span><span class="dmg-activity-type-text">აირჩიეთ ტიპი</span>';

            var arrow = document.createElement('span');
            arrow.className = 'dmg-activity-type-arrow';
            trigger.appendChild(label);
            trigger.appendChild(arrow);

            var menu = document.createElement('ul');
            menu.className = 'dmg-activity-type-menu';
            wrapper.__dmgMenu = menu;
            menu.addEventListener('click', function(event) {
                event.stopPropagation();
            });

            activityTypeOptions.forEach(function(option) {
                var item = document.createElement('li');
                item.className = 'dmg-activity-type-option';
                item.dataset.value = option.value;
                item.innerHTML = '<span class="dmg-activity-type-icon">' + option.icon + '</span><span>' + option.value + '</span>';

                item.addEventListener('click', function(event) {
                    event.stopPropagation();
                    selectedValue = option.value;
                    label.innerHTML = '<span class="dmg-activity-type-icon">' + option.icon + '</span><span class="dmg-activity-type-text">' + option.value + '</span>';
                    trigger.classList.remove('is-placeholder');
                    menu.querySelectorAll('.dmg-activity-type-option').forEach(function(el) {
                        el.classList.remove('is-selected');
                    });
                    item.classList.add('is-selected');
                    closeActivityTypeMenus();

                    if (typeof onChange === 'function') {
                        onChange(option.value);
                    }
                });

                menu.appendChild(item);
            });

            trigger.addEventListener('click', function(event) {
                event.stopPropagation();
                var wasOpen = wrapper.classList.contains('is-open');
                closeActivityTypeMenus();
                if (!wasOpen) {
                    wrapper.classList.add('is-open');
                    document.body.appendChild(menu);
                    placeActivityTypeMenu(wrapper);
                }
            });

            wrapper.appendChild(trigger);

            return {
                element: wrapper,
                getValue: function() { return selectedValue; }
            };
        };

        setInterval(function() {
            var saveButtons = document.querySelectorAll('.crm-entity-stream-content-new-comment-btn-container');
            var editorFooter = document.querySelector('.ui-text-editor-slot.ui-text-editor-footer');
            var isVisible = false;

            if (editorFooter) {
                var computedStyle = window.getComputedStyle(editorFooter);
                isVisible = computedStyle.display !== 'none' &&
                    computedStyle.visibility !== 'hidden' &&
                    computedStyle.opacity !== '0';
            }

            saveButtons.forEach(function(saveButton) {
                var buttonText = saveButton && saveButton.children[0] && saveButton.children[0].innerText;
                if (buttonText !== 'SAVE' || !isVisible || saveButton.hasAttribute('data-listener-added')) {
                    return;
                }

                var activityEditor = findActivityEditor(saveButton);
                var titleInput = findTitleInput(activityEditor);
                if (!titleInput) {
                    return;
                }

                var header = titleInput.closest('[class*="todo-editor-v2__header"]') || titleInput.parentElement;
                if (!header) {
                    return;
                }

                titleInput.setAttribute('data-dmg-title-hidden', 'true');

                var activityTypeSelect = titleInput.__dmgActivityTypeSelect;
                if (!activityTypeSelect && !header.querySelector('.dmg-activity-type-select')) {
                    activityTypeSelect = createActivityTypeSelect(function(value) {
                        setActivityTitleValue(titleInput, value);
                    });
                    header.insertBefore(activityTypeSelect.element, titleInput);
                    titleInput.__dmgActivityTypeSelect = activityTypeSelect;
                } else if (!activityTypeSelect) {
                    activityTypeSelect = titleInput.__dmgActivityTypeSelect = {
                        getValue: function() { return titleInput.value || ''; }
                    };
                }

                saveButton.addEventListener('click', function() {
                    var selectedOption = activityTypeSelect.getValue();
                    if (!selectedOption) {
                        return;
                    }

                    setActivityTitleValue(titleInput, selectedOption);
                });

                saveButton.setAttribute('data-listener-added', 'true');
            });

		// 	var reqPopup = document.getElementById('progressbar-entity-editor');
        // var reqPopupVisible = !!(
        //     reqPopup
        //     && reqPopup.getBoundingClientRect().width > 0
        //     && reqPopup.getBoundingClientRect().height > 0
        //     && window.getComputedStyle(reqPopup).display !== 'none'
        // );

        // if (reqPopupVisible) {
        //     var otherFieldContainer = reqPopup.querySelector("[data-cid='UF_CRM_1780473790937']");
        //     var commentField = reqPopup.querySelector("[data-cid='UF_CRM_1785490802086']");
        //     var commentInput = reqPopup.querySelector("input[name='UF_CRM_1785490802086']");

        //     if (otherFieldContainer && commentField) {
        //         var otherControl = otherFieldContainer.querySelector("[data-name='UF_CRM_1780473790937']");
        //         var isOther = false;

        //         if (otherControl) {
        //             try {
        //                 var raw = otherControl.getAttribute('data-value');
        //                 var parsed = raw ? JSON.parse(raw) : null;
        //                 if (parsed && String(parsed.VALUE) === '84') {
        //                     isOther = true;
        //                 }
        //             } catch (e) {}
        //         }

        //         commentField.style.display = isOther ? '' : 'none';

        //         if (commentInput) {
        //             if (!isOther) {
        //                 if (commentInput.value === '') {
        //                     commentInput.value = '-';
        //                     commentInput.dispatchEvent(new Event('input', { bubbles: true }));
        //                     commentInput.dispatchEvent(new Event('change', { bubbles: true }));
        //                 }
        //             } else {
        //                 if (commentInput.value === '-') {
        //                     commentInput.value = '';
        //                     commentInput.dispatchEvent(new Event('input', { bubbles: true }));
        //                     commentInput.dispatchEvent(new Event('change', { bubbles: true }));
        //                 }
        //             }
        //         }
        //     }
        // }
	
        }, 500);
    }
})();
</script>

<?php
// ASSIGNED_BY_ID (პასუხისმგებელი) - editable by users 1, 3, 9 and by the deal's current responsible
$assignedEditorUsers = [1, 3, 9];
$canEditAssignedAlways = in_array((int)$userID, $assignedEditorUsers, true);
$assignedLockInitialId = isset($deal['ASSIGNED_BY_ID']) ? (int)$deal['ASSIGNED_BY_ID'] : 0;
if ($isDealEntity && $dealId > 0 && !$canEditAssignedAlways):
?>
<style>
.dmg-assigned-locked [data-cid="ASSIGNED_BY_ID"] {
    pointer-events: none !important;
    user-select: none !important;
    cursor: not-allowed;
}

.dmg-assigned-locked [data-cid="ASSIGNED_BY_ID"] .crm-widget-employee-change,
.dmg-assigned-locked [data-cid="ASSIGNED_BY_ID"] .ui-entity-editor-field-edit,
.dmg-assigned-locked [data-cid="ASSIGNED_BY_ID"] .ui-entity-editor-field-edit-button,
.dmg-assigned-locked [data-cid="ASSIGNED_BY_ID"] .ui-entity-editor-block-context-menu {
    display: none !important;
}
</style>
<script>
(function() {
    if (window.__dmgAssignedLockBound) {
        return;
    }
    window.__dmgAssignedLockBound = true;

    var currentUserId = <?= (int)$userID ?>;
    var initialAssignedId = <?= $assignedLockInitialId ?>;

    function currentAssignedId() {
        var editor = BX.Crm && BX.Crm.EntityEditor && BX.Crm.EntityEditor.getDefault && BX.Crm.EntityEditor.getDefault();
        var model = editor && editor.getModel && editor.getModel();
        var value = model && model.getField('ASSIGNED_BY_ID');
        return parseInt(value, 10) || initialAssignedId;
    }

    function syncAssignedLock() {
        // locked only when someone else is responsible
        var locked = currentAssignedId() !== currentUserId;
        document.documentElement.classList.toggle('dmg-assigned-locked', locked);
    }

    // Capture-phase block in case the pointer-events lock is bypassed
    document.addEventListener('click', function(e) {
        if (!document.documentElement.classList.contains('dmg-assigned-locked')) {
            return;
        }
        if (e.target && e.target.closest && e.target.closest('[data-cid="ASSIGNED_BY_ID"]')) {
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
        }
    }, true);

    syncAssignedLock();
    setInterval(syncAssignedLock, 300);
})();
</script>
<?php endif; ?>

<script>
BX.ready(function() {
    setInterval(function() {
        document.querySelectorAll('[id^="menu-popup-entity_progress_FAILURE_MENU"]').forEach(function(popup) {
            popup.querySelectorAll('.menu-popup-item-text').forEach(function(textSpan) {
                var text = (textSpan.textContent || '').trim();
                if (text === 'გაყიდული') {
                    var item = textSpan.closest('.menu-popup-item');
                    if (item) {
                        item.style.display = 'none';
                    }
                }
            });
        });
    }, 300);
});
</script>

<script>
// Confirm once before moving back to a previous (colored) stage.
// Guard with a window flag: entity editor template can load multiple times in Bitrix
// sliders/iframes, which would otherwise stack click listeners and show confirm N times.
(function() {
    if (window.__dmgPrevStageConfirmBound) {
        return;
    }
    window.__dmgPrevStageConfirmBound = true;

    var pathname = window.location.pathname.split('/');
    if (!((pathname[2] === 'deal' || pathname[2] === 'lead') && pathname[3] === 'details')) {
        return;
    }

    var GREY_FILL = 'd3d7dc';
    var CONFIRM_MSG = 'ნამდვილად გსურთ სთეიჯის ცვლილება ?';

    document.addEventListener('click', function(e) {
        if (e.__dmgPrevStageConfirmHandled) {
            return;
        }

        var step = e.target && e.target.closest && e.target.closest('.crm-entity-section-status-step');
        if (!step) {
            return;
        }

        if (step.hasAttribute('data-dmg-stage-locked')) {
            return;
        }

        var textEl = step.querySelector('.crm-entity-section-status-step-item-text');
        if (!textEl) {
            return;
        }

        // Prefer data-style: live style is recolored on hover for future stages
        var styleAttr = textEl.getAttribute('data-style') || textEl.getAttribute('style') || '';
        var isFutureStage = styleAttr.toLowerCase().indexOf(GREY_FILL) !== -1;

        if (isFutureStage) {
            return;
        }

        e.__dmgPrevStageConfirmHandled = true;

        if (!window.confirm(CONFIRM_MSG)) {
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
        }
    }, true);
})();
</script>

<script>
// განვადება / გადახდები — შეჯამება (Anagi-ის ანალოგი; სიები 22 / 23)
(function() {
    if (window.__dmgPaymentInfoBound) {
        return;
    }
    window.__dmgPaymentInfoBound = true;

    var pathname = window.location.pathname.split('/');
    if (pathname[2] !== 'deal' || pathname[3] !== 'details' || !pathname[4] || pathname[4] <= 0) {
        return;
    }

    var PaymentInfoManager = {
        paymentsInfoAdded: false,
        paymentPlanInfoAdded: false,

        init: function() {
            var self = this;
            setTimeout(function() {
                self.setupPaymentsTab();
                self.setupPaymentPlanTab();
            }, 400);
        },

        setupPaymentsTab: function() {
            var self = this;
            var paymentsBtn = document.getElementById('crm_scope_detail_c_deal__tab_lists_23');
            if (!paymentsBtn) return;

            paymentsBtn.addEventListener('click', function() {
                if (self.paymentsInfoAdded) return;

                setTimeout(function() {
                    var container = document.querySelector('#container_lists_attached_crm_23');
                    if (!container) return;

                    var html =
                        '<div class="leac-title-menu">' +
                            '<span>გადახდილი: ' + (paymentsArr['PAYMENTS_SUM_FORMATED'] || '') +
                            ' - ' + (paymentsArr['PAYMENTS_SUM_FORMATED_GEL'] || '') + '</span>' +
                        '</div>';
                    container.insertAdjacentHTML('beforebegin', html);
                    self.paymentsInfoAdded = true;
                }, 1000);
            });
        },

        setupPaymentPlanTab: function() {
            var self = this;
            var planBtn = document.getElementById('crm_scope_detail_c_deal__tab_lists_22');
            if (!planBtn) return;

            planBtn.addEventListener('click', function() {
                if (self.paymentPlanInfoAdded) return;

                setTimeout(function() {
                    var container = document.querySelector('#container_lists_attached_crm_22');
                    if (!container) return;

                    var html =
                        '<div class="leac-title-menu">' +
                            '<span>პროდუქტის ღირებულება: ' + (paymentsArr['OPPORTUNITY'] || '') + ';</span>' +
                            '<span>განვადება: ' + (paymentsArr['PAYMENT_PLAN_SUM_FORMATED'] || '') + ';</span>' +
                            '<span>სხვაობა: ' + (paymentsArr['diff'] || '') + ';</span>' +
                        '</div>';
                    container.insertAdjacentHTML('beforebegin', html);
                    self.paymentPlanInfoAdded = true;
                }, 600);
            });
        }
    };

    PaymentInfoManager.init();
})();

// აბონირების გადახდები: ჯამი (დარიცხვის სიიდან) ტაბის თავში; დარიცხვის გარეშე დილზე (სხვა პროექტი, ძველი დილი) ტაბი არ ჩანს
(function() {
    var info = <?php echo json_encode($subscriptionFeeInfo, JSON_UNESCAPED_UNICODE); ?>;
    if (!info || !info.IBLOCK_ID || window.__dmgSubscriptionInfoBound) {
        return;
    }
    window.__dmgSubscriptionInfoBound = true;

    var status = info.STATUS && info.STATUS.CHARGE_ID ? info.STATUS : null;
    var tabId = 'crm_scope_detail_c_deal__tab_lists_' + info.IBLOCK_ID;
    var tries = 0;

    function gel(n) {
        return Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '₾';
    }

    // ტაბი ზოლშია - იმალება; "More" მენიუში მოხვედრილს id არ აქვს, ამიტომ შიგნით წარწერა ჩანს
    var timer = setInterval(function() {
        var tabBtn = document.getElementById(tabId);
        if (!tabBtn && ++tries < 20) return;
        clearInterval(timer);
        if (tabBtn && !status) {
            tabBtn.style.display = 'none';
        }
    }, 300);

    // ჯამი ტაბის შიგთავსის გამოჩენისას - ზოლიდან გაიხსნება თუ "More" მენიუდან
    setInterval(function() {
        var container = document.querySelector('#container_lists_attached_crm_' + info.IBLOCK_ID);
        if (!container || document.querySelector('.dmg-subscription-info')) return;
        var html = status
            ? '<span>აბონირება: ' + gel(status.AMOUNT) + ';</span>' +
              '<span>გადახდილი: ' + gel(status.PAID) + ';</span>' +
              '<span>დარჩენილი: ' + gel(status.LEFT) + ';</span>'
            : (info.STATUS
                ? '<span>გაყიდული დილი: დარიცხვა (' + gel(info.STATUS.AMOUNT) + ') შეიქმნება, როცა ბანკის გვერდზე პირველად გატარდება აბონირება</span>'
                : '<span>ამ დილს აბონირება არ აქვს (მხოლოდ Dighomi / Green City ბინები, კომერციული ფართები და ოფისები)</span>');
        container.insertAdjacentHTML('beforebegin', '<div class="leac-title-menu dmg-subscription-info">' + html + '</div>');
    }, 700);
})();


</script>

<?php
// LOSE stage — frozen for everyone except user 3
$canSetLoseStage = ((int)$userID === 3);
$loseStageName = '';
if (Main\Loader::includeModule('crm')) {
	$dealStageList = \CCrmStatus::GetStatusList('DEAL_STAGE');
	$loseStageName = isset($dealStageList['LOSE']) ? trim($dealStageList['LOSE']) : '';
}
?>
<script>
(function() {
    if (window.__dmgLoseStageLockBound) {
        return;
    }
    window.__dmgLoseStageLockBound = true;

    var canSetLose = <?= $canSetLoseStage ? 'true' : 'false' ?>;
    if (canSetLose) {
        return;
    }

    var loseStageName = <?= json_encode($loseStageName, JSON_UNESCAPED_UNICODE) ?>;

    function isLoseStageId(id) {
        return id === 'LOSE' || /:LOSE$/.test(id || '');
    }

    function isLoseMenuItem(item) {
        if (!item || !loseStageName) return false;
        if (!item.closest('[id^="menu-popup-entity_progress_FAILURE_MENU"]')) return false;
        var textSpan = item.querySelector('.menu-popup-item-text');
        return !!textSpan && (textSpan.textContent || '').trim() === loseStageName;
    }

    function lockLoseStage() {
        // Progress bar cell
        document.querySelectorAll('[data-id]').forEach(function(cell) {
            if (!isLoseStageId(cell.getAttribute('data-id'))) return;
            if (cell.hasAttribute('data-dmg-lose-locked')) return;

            cell.setAttribute('data-dmg-lose-locked', 'true');
            cell.setAttribute('data-dmg-stage-locked', 'true'); // skips the "previous stage" confirm
            cell.style.pointerEvents = 'none';
            cell.style.cursor = 'not-allowed';
            cell.style.opacity = '0.5';
        });

        // "Deal failed" popup menu item
        document.querySelectorAll('[id^="menu-popup-entity_progress_FAILURE_MENU"] .menu-popup-item').forEach(function(item) {
            if (isLoseMenuItem(item)) {
                item.style.display = 'none';
            }
        });
    }

    // Capture-phase block in case the pointer-events lock is bypassed
    document.addEventListener('click', function(e) {
        if (!e.target || !e.target.closest) return;

        var cell = e.target.closest('[data-id]');
        var menuItem = e.target.closest('.menu-popup-item');

        if ((cell && isLoseStageId(cell.getAttribute('data-id'))) || isLoseMenuItem(menuItem)) {
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
        }
    }, true);

    lockLoseStage();
    setInterval(lockLoseStage, 300);
})();
</script>

<?php
// "Close deal" popup - everyone except users 1 and 3 gets only "წარუმატებელი მოლაპარაკება":
// the "Close deal: Deal lost" selector and the LOSE radio are hidden
$canChooseDealCloseResult = in_array((int)$userID, [1, 3], true);
?>
<style>
.dmg-close-result-locked {
    display: none !important;
}

.popup-window-titlebar:has(.dmg-close-result-locked) {
    display: none !important;
}

/* Without the titlebar the stock gray box sticks to the popup edge - restyle it as a short confirmation */
.popup-window:has(.dmg-fail-simple) {
    padding: 24px 24px 18px;
    border-radius: 12px;
}

.popup-window:has(.dmg-fail-simple) .popup-window-content {
    background: transparent;
    padding: 0;
}

.popup-window:has(.dmg-fail-simple) .popup-window-buttons {
    justify-content: flex-start;
    padding: 20px 0 0;
}

.popup-window:has(.dmg-fail-simple) .popup-window-button {
    text-transform: none;
}

.crm-list-fail-deal-block.dmg-fail-simple {
    width: 360px;
}

.dmg-fail-head {
    padding: 0 28px 16px 0;
    font-family: var(--ui-font-family-primary, var(--ui-font-family-helvetica));
}

.dmg-fail-title {
    color: #333;
    font-size: 17px;
    font-weight: var(--ui-font-weight-semi-bold, 600);
    line-height: 24px;
}

.dmg-fail-subtitle {
    margin-top: 4px;
    color: #828b95;
    font-size: 13px;
    line-height: 18px;
}

.dmg-fail-simple .crm-list-end-deal-block-section {
    padding: 0;
}

.dmg-fail-simple .crm-list-end-deal-button-wrapper {
    position: relative;
    margin: 0 0 8px;
}

.dmg-fail-simple .crm-list-end-deal-button-wrapper:last-child {
    margin-bottom: 0;
}

.dmg-fail-simple .crm-list-fail-deal-button {
    position: absolute;
    opacity: 0;
    pointer-events: none;
}

.dmg-fail-simple .crm-list-end-deal-block-section label.crm-list-fail-deal-button-label {
    display: flex;
    align-items: center;
    gap: 12px;
    margin: 0;
    padding: 12px 14px;
    border: 1px solid #dfe3e6;
    border-radius: 8px;
    background: #fff;
    color: #333;
    font-family: var(--ui-font-family-primary, var(--ui-font-family-helvetica));
    font-size: 14px;
    font-weight: var(--ui-font-weight-semi-bold, 600);
    line-height: 20px;
    cursor: pointer;
    transition: border-color .15s, background-color .15s;
}

.dmg-fail-simple .crm-list-end-deal-block-section label.crm-list-fail-deal-button-label::before {
    content: '';
    flex: none;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    box-shadow: 0 0 0 1px #c6cdd3;
}

.dmg-fail-simple .crm-list-fail-deal-button:checked + label.crm-list-fail-deal-button-label {
    border-color: #ff5752;
    background: #fff4f3;
}

.dmg-fail-simple .crm-list-fail-deal-button:checked + label.crm-list-fail-deal-button-label::before {
    background: #ff5752;
    box-shadow: 0 0 0 4px rgba(255, 87, 82, .18);
}

.dmg-fail-simple .crm-list-fail-deal-button:focus-visible + label.crm-list-fail-deal-button-label {
    outline: 2px solid #2fc6f6;
    outline-offset: 2px;
}
</style>
<script>
(function() {
    if (window.__dmgCloseResultLockBound) {
        return;
    }
    window.__dmgCloseResultLockBound = true;

    var canChooseResult = <?= $canChooseDealCloseResult ? 'true' : 'false' ?>;
    if (canChooseResult) {
        return;
    }

    var HIDDEN_STAGE_ID = 'LOSE';       // გაუქმებული ხელშეკრულება
    var DEFAULT_STAGE_ID = 'UC_QFL99J'; // წარუმატებელი მოლაპარაკება

    // Fires while BX.CrmProcessFailureDialog builds its content, before the popup is shown
    BX.addCustomEvent('CrmProcessFailureDialogContentCreated', function(dialog, wrapper) {
        if (!dialog || !wrapper || dialog.getEntityType() !== 'DEAL') {
            return;
        }

        var defaultButton = wrapper.querySelector('.crm-list-fail-deal-button[value="' + DEFAULT_STAGE_ID + '"]');
        if (!defaultButton) {
            return;
        }

        var hiddenButton = wrapper.querySelector('.crm-list-fail-deal-button[value="' + HIDDEN_STAGE_ID + '"]');
        if (hiddenButton) {
            hiddenButton.disabled = true;
            hiddenButton.closest('.crm-list-end-deal-button-wrapper').classList.add('dmg-close-result-locked');
        }

        // Opened for the success stage - keep its selector as is
        if (dialog.getValue() === dialog.getSuccessValue()) {
            return;
        }

        // "Close deal: Deal lost" selector (switches to გაყიდული); the CSS above hides its titlebar
        if (dialog._selector && dialog._selector.parentNode) {
            dialog._selector.parentNode.classList.add('dmg-close-result-locked');
        }

        // setValue, not just checked: the dialog saves its own value, not the radio state
        dialog.setValue(DEFAULT_STAGE_ID, true);

        // Header in place of the hidden titlebar; the CSS above turns the options into cards
        var visibleCount = wrapper.querySelectorAll('.crm-list-end-deal-button-wrapper:not(.dmg-close-result-locked)').length;
        wrapper.classList.add('dmg-fail-simple');
        wrapper.insertBefore(BX.create('DIV', {
            attrs: { className: 'dmg-fail-head' },
            children: [
                BX.create('DIV', { attrs: { className: 'dmg-fail-title' }, text: 'დილის დახურვა' }),
                BX.create('DIV', {
                    attrs: { className: 'dmg-fail-subtitle' },
                    text: visibleCount > 1 ? 'აირჩიეთ დახურვის მიზეზი' : 'დილი გადავა სთეიჯზე:'
                })
            ]
        }), wrapper.firstChild);

        // The popup and its buttons are created right after this event, inside the same open() call;
        // a microtask runs once open() returns, before the popup is painted
        Promise.resolve().then(function() {
            var popup = dialog._popup;
            if (!popup || !popup.getButtons) {
                return;
            }
            popup.getButtons().forEach(function(button) {
                var node = button.getContainer();
                if (node.classList.contains('popup-window-button-accept')) {
                    button.setName('შენახვა');
                } else if (node.classList.contains('popup-window-button-link-cancel')) {
                    button.setName('გაუქმება');
                }
            });
        });
    });
})();
</script>

<?php
// WON stage - progress bar frozen for everyone except admins (server-side guard: local/php_interface/won_stage_lock.php)
$canMoveWonDeal = $dealId <= 0 || !class_exists('MonolithWonStageLock') || MonolithWonStageLock::canMoveWonDeal();
$wonLockInitialStage = isset($deal['STAGE_ID']) ? (string)$deal['STAGE_ID'] : '';
?>
<style>
.dmg-won-locked {
    cursor: not-allowed;
}

.dmg-won-locked .crm-entity-section-status-step {
    pointer-events: none !important;
}
</style>
<script>
(function() {
    if (window.__dmgWonStageLockBound) {
        return;
    }
    window.__dmgWonStageLockBound = true;

    var canMoveWon = <?= $canMoveWonDeal ? 'true' : 'false' ?>;
    if (canMoveWon) {
        return;
    }

    var initialStage = <?= json_encode($wonLockInitialStage) ?>;
    var LOCK_TITLE = 'გაყიდული დილის სთეიჯს ვერ შეცვლით';

    function isWonStage(id) {
        return /(^|:)WON$/.test(id || '');
    }

    function currentStage() {
        var editor = BX.Crm && BX.Crm.EntityEditor && BX.Crm.EntityEditor.getDefault && BX.Crm.EntityEditor.getDefault();
        var model = editor && editor.getModel && editor.getModel();
        return (model && model.getField('STAGE_ID')) || initialStage;
    }

    function syncWonLock() {
        var locked = isWonStage(currentStage());
        document.querySelectorAll('.crm-entity-section-status-wrap').forEach(function(wrap) {
            wrap.classList.toggle('dmg-won-locked', locked);
            if (locked) {
                wrap.setAttribute('title', LOCK_TITLE);
            } else if (wrap.getAttribute('title') === LOCK_TITLE) {
                wrap.removeAttribute('title');
            }
        });
    }

    // Capture-phase block in case the pointer-events lock is bypassed
    document.addEventListener('click', function(e) {
        if (e.target && e.target.closest && e.target.closest('.dmg-won-locked')) {
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
        }
    }, true);

    syncWonLock();
    setInterval(syncWonLock, 300);
})();
</script>

<script>
// UF_CRM_1785491867 (ბროკერი): ერთი სახელის დუბლიკატები ვიზუალურად დამალე
(function() {
	if (window.__dmgBrokerDupHideBound) {
		return;
	}
	window.__dmgBrokerDupHideBound = true;

	var FIELD = 'UF_CRM_1785491867';
	var brokerDropdownArmedUntil = 0;

	function normalizeName(text) {
		return String(text || '').replace(/\s+/g, ' ').trim().toLowerCase();
	}

	function getSelectedValue() {
		var inp = document.querySelector('input[name="' + FIELD + '"]');
		if (inp) return String(inp.value || '');

		var select = document.querySelector('select[name="' + FIELD + '"]');
		if (select) return String(select.value || '');

		var ctrl = document.querySelector('[data-name="' + FIELD + '"]');
		if (ctrl) {
			try {
				var obj = JSON.parse(ctrl.getAttribute('data-value') || '{}');
				return String(obj.VALUE || '');
			} catch (e) {}
		}

		return '';
	}

	function hideDuplicateBrokerOptions(select) {
		if (!select || !select.options) return;

		var selectedValue = String(select.value || '');
		var groups = {};

		Array.prototype.forEach.call(select.options, function(opt) {
			opt.hidden = false;
			opt.removeAttribute('hidden');

			var val = String(opt.value || '');
			if (!val) return;

			var key = normalizeName(opt.textContent);
			if (!key) return;

			if (!groups[key]) groups[key] = [];
			groups[key].push(opt);
		});

		Object.keys(groups).forEach(function(key) {
			var opts = groups[key];
			if (opts.length < 2) return;

			var keep = null;
			for (var i = 0; i < opts.length; i++) {
				if (String(opts[i].value) === selectedValue) {
					keep = opts[i];
					break;
				}
			}
			if (!keep) keep = opts[0];

			opts.forEach(function(opt) {
				if (opt === keep) return;
				opt.hidden = true;
				opt.setAttribute('hidden', 'hidden');
			});
		});
	}

	function isBrokerPopup(popup) {
		if (!popup) return false;

		var fieldRoot = document.querySelector('[data-cid="' + FIELD + '"]')
			|| document.querySelector('[data-name="' + FIELD + '"]');
		if (fieldRoot && fieldRoot.contains(popup)) return true;

		if (Date.now() < brokerDropdownArmedUntil) return true;

		var brokerCtrl = document.querySelector('[data-name="' + FIELD + '"].main-ui-control');
		if (!brokerCtrl) return false;

		return brokerCtrl.classList.contains('main-ui-popup-show')
			|| brokerCtrl.classList.contains('main-ui-select-shown')
			|| brokerCtrl.getAttribute('aria-expanded') === 'true';
	}

	function hideDuplicatePopupItems(popup) {
		if (!popup) return;

		var selectedValue = getSelectedValue();
		var groups = {};

		popup.querySelectorAll('.main-ui-select-inner-item').forEach(function(el) {
			el.style.display = '';
			el.hidden = false;
			el.removeAttribute('hidden');

			try {
				var obj = JSON.parse(el.getAttribute('data-item') || '{}');
				var val = String(obj.VALUE || '');
				if (!val) return;

				var key = normalizeName(obj.NAME || el.textContent);
				if (!key) return;

				if (!groups[key]) groups[key] = [];
				groups[key].push({ el: el, val: val });
			} catch (e) {}
		});

		Object.keys(groups).forEach(function(key) {
			var opts = groups[key];
			if (opts.length < 2) return;

			var keep = null;
			for (var i = 0; i < opts.length; i++) {
				if (opts[i].val === selectedValue) {
					keep = opts[i];
					break;
				}
			}
			if (!keep) keep = opts[0];

			opts.forEach(function(opt) {
				if (opt === keep) return;
				opt.el.style.display = 'none';
				opt.el.hidden = true;
				opt.el.setAttribute('hidden', 'hidden');
			});
		});
	}

	function run() {
		document.querySelectorAll('select[name="' + FIELD + '"]').forEach(hideDuplicateBrokerOptions);

		document.querySelectorAll('.popup-select-content, .main-ui-select-inner').forEach(function(popup) {
			if (isBrokerPopup(popup)) {
				hideDuplicatePopupItems(popup);
			}
		});
	}

	document.addEventListener('click', function(e) {
		if (!e.target || !e.target.closest) return;

		var field = e.target.closest(
			'[data-cid="' + FIELD + '"], [data-name="' + FIELD + '"], select[name="' + FIELD + '"]'
		);
		if (field) {
			brokerDropdownArmedUntil = Date.now() + 4000;
			setTimeout(run, 50);
			setTimeout(run, 200);
			setTimeout(run, 400);
			return;
		}

		if (e.target.closest('.popup-select-content, .main-ui-select-inner, .popup-window')) {
			return;
		}

		brokerDropdownArmedUntil = 0;
	}, true);

	run();
	setInterval(run, 500);
})();
</script>

<?php
// Stage change - only the deal's responsible person, plus users 1, 3 and 9
$stageEditorUsers = [1, 3, 9];
$dealAssignedId = isset($deal['ASSIGNED_BY_ID']) ? (int)$deal['ASSIGNED_BY_ID'] : 0;
$canChangeStageAlways = $dealId <= 0 || in_array((int)$userID, $stageEditorUsers, true);
?>
<style>
.dmg-stage-owner-locked {
    cursor: not-allowed;
}

.dmg-stage-owner-locked .crm-entity-section-status-step {
    pointer-events: none !important;
}
</style>
<script>
(function() {
    if (window.__dmgStageOwnerLockBound) {
        return;
    }
    window.__dmgStageOwnerLockBound = true;

    var canChangeAlways = <?= $canChangeStageAlways ? 'true' : 'false' ?>;
    if (canChangeAlways) {
        return;
    }

    var currentUserId = <?= (int)$userID ?>;
    var initialAssignedId = <?= $dealAssignedId ?>;
    var LOCK_TITLE = 'სთეიჯის შეცვლა შეუძლია მხოლოდ პასუხისმგებელს';

    function currentAssignedId() {
        var editor = BX.Crm && BX.Crm.EntityEditor && BX.Crm.EntityEditor.getDefault && BX.Crm.EntityEditor.getDefault();
        var model = editor && editor.getModel && editor.getModel();
        var value = model && model.getField('ASSIGNED_BY_ID');
        return parseInt(value, 10) || initialAssignedId;
    }

    function syncStageOwnerLock() {
        var locked = currentAssignedId() !== currentUserId;
        document.querySelectorAll('.crm-entity-section-status-wrap').forEach(function(wrap) {
            wrap.classList.toggle('dmg-stage-owner-locked', locked);
            if (locked) {
                // don't overwrite the WON lock's title if it's already set
                if (!wrap.hasAttribute('title')) {
                    wrap.setAttribute('title', LOCK_TITLE);
                }
            } else if (wrap.getAttribute('title') === LOCK_TITLE) {
                wrap.removeAttribute('title');
            }
        });
    }

    // Capture-phase block in case the pointer-events lock is bypassed
    document.addEventListener('click', function(e) {
        if (e.target && e.target.closest && e.target.closest('.dmg-stage-owner-locked')) {
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
        }
    }, true);

    syncStageOwnerLock();
    setInterval(syncStageOwnerLock, 300);
})();
</script>

<?php
// user_irhcfh47 — hide the section "Edit" link for everyone except users 1 and 3
// and keep its fields frozen (CSS survives editor re-renders), except UF_CRM_1782206163787
if (!in_array((int)$userID, [1, 3], true)):
?>
<style>
[data-cid="user_irhcfh47"] .ui-entity-editor-header-actions,
[data-cid="user_irhcfh47"] .ui-entity-editor-header-edit-lnk {
    display: none !important;
}

[data-cid="user_irhcfh47"] [data-cid]:not([data-cid="UF_CRM_1782206163787"]) {
    pointer-events: none !important;
    user-select: none !important;
    opacity: 0.7;
}

[data-cid="user_irhcfh47"] [data-cid]:not([data-cid="UF_CRM_1782206163787"]) .ui-entity-editor-field-edit,
[data-cid="user_irhcfh47"] [data-cid]:not([data-cid="UF_CRM_1782206163787"]) .ui-entity-editor-field-edit-button {
    display: none !important;
}

[data-cid="user_irhcfh47"] [data-cid="UF_CRM_1782206163787"] {
    pointer-events: auto !important;
    user-select: auto !important;
    opacity: 1 !important;
}
</style>
<?php endif; ?>

<?php
// tab_lists_37 — hidden for user 475 (tab button in the bar + its content, in case it is opened from the "More" menu)
if ((int)$userID === 475):
?>
<style>
#crm_scope_detail_c_deal__tab_lists_37,
#container_lists_attached_crm_37 {
    display: none !important;
}
</style>
<?php endif; ?>

<?php
// Deal list grid (Deals tab on contact/company card) - stage bar frozen for everyone except users 1 and 3
$canChangeStageFromGrid = in_array((int)$userID, [1, 3], true);
if (!$canChangeStageFromGrid):
?>
<style>
/* Wrapper keeps receiving the mouse, so it can show the "not allowed" cursor and the title */
.main-grid .crm-list-stage-bar {
    cursor: not-allowed !important;
}

/* The clickable segments get no mouse/touch events at all - Bitrix's handlers never fire */
.main-grid .crm-list-stage-bar-table,
.main-grid .crm-list-stage-bar-table * {
    pointer-events: none !important;
}
</style>
<script>
(function() {
    if (window.__dmgGridStageBarLockBound) {
        return;
    }
    window.__dmgGridStageBarLockBound = true;

    var LOCK_TITLE = 'სთეიჯის შეცვლა აქედან შეზღუდულია';

    // Backup block, in case some element is still reachable
    function blockGridStageBar(e) {
        if (e.target && e.target.closest && e.target.closest('.main-grid .crm-list-stage-bar')) {
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
        }
    }
    ['click', 'mousedown', 'mouseup', 'pointerdown', 'pointerup', 'touchstart', 'touchend', 'dblclick'].forEach(function(type) {
        window.addEventListener(type, blockGridStageBar, true);
    });

    // Tooltip on the wrapper (grid rows are re-rendered by AJAX, so re-apply)
    setInterval(function() {
        document.querySelectorAll('.main-grid .crm-list-stage-bar:not([data-dmg-grid-locked])').forEach(function(bar) {
            bar.setAttribute('data-dmg-grid-locked', 'true');
            bar.setAttribute('title', LOCK_TITLE);
        });
    }, 500);
})();
</script>
<?php endif; ?>

<script>
// Deal timeline - hide workflow (bizproc) cards: "Workflow Completed / started ..."
(function() {
    if (window.__dmgHideWorkflowCardsBound) {
        return;
    }
    window.__dmgHideWorkflowCardsBound = true;

    var pathname = window.location.pathname.split('/');
    if (pathname[2] !== 'deal' || pathname[3] !== 'details') {
        return;
    }

    // Card header title, in every UI language you use
    var WORKFLOW_TITLES = ['workflow', 'бизнес-процесс', 'ბიზნეს-პროცესი'];

    function isWorkflowCard(card) {
        var titleEl = card.querySelector('.crm-timeline__card-title, [class*="card-title"]');
        var title = titleEl ? (titleEl.textContent || '').trim().toLowerCase() : '';
        return WORKFLOW_TITLES.indexOf(title) !== -1;
    }

    function hideWorkflowCards() {
        document.querySelectorAll('.crm-timeline__card:not([data-dmg-wf-checked])').forEach(function(card) {
            card.setAttribute('data-dmg-wf-checked', 'true');
            if (!isWorkflowCard(card)) {
                return;
            }
            // Hide the whole timeline row (card + the round icon on the left)
            var row = card.closest('.crm-entity-stream-section') || card.parentElement || card;
            row.style.display = 'none';
        });
    }

    hideWorkflowCards();

    // New entries arrive live (pull) and on "load more" - re-check on every timeline change
    var observer = new MutationObserver(hideWorkflowCards);
    observer.observe(document.body, { childList: true, subtree: true });
})();
</script>

<?php
// "additional" section (უძრავი ქონების შესახებ ინფორმაცია) - whole block frozen for everyone except user 3.
// Only on existing deals of the pipelines listed below (2 = deal_details_c_2).
$additionalEditorUsers = [3];
$additionalFrozenCategories = [2];
$additionalDealCategory = ($isDealEntity && $dealId > 0) ? (int)\CCrmDeal::GetCategoryID($dealId) : -1;
if (
	in_array($additionalDealCategory, $additionalFrozenCategories, true)
	&& !in_array((int)$userID, $additionalEditorUsers, true)
):
?>
<style>
/* CSS survives editor re-renders; !important beats the inline styles set by the scripts above */
[data-cid="additional"],
[data-cid="additional"] * {
    pointer-events: none !important;
    user-select: none !important;
}

[data-cid="additional"] {
    opacity: 0.7;
}

[data-cid="additional"] .ui-entity-editor-header-actions,
[data-cid="additional"] .ui-entity-editor-header-edit-lnk,
[data-cid="additional"] .ui-entity-editor-field-edit,
[data-cid="additional"] .ui-entity-editor-field-edit-button,
[data-cid="additional"] .ui-entity-editor-block-context-menu {
    display: none !important;
}
</style>
<script>
(function() {
    if (window.__dmgAdditionalBlockLockBound) {
        return;
    }
    window.__dmgAdditionalBlockLockBound = true;

    // inert also blocks keyboard access (Tab / Enter); re-applied because the editor re-renders sections
    function freezeAdditionalBlock() {
        document.querySelectorAll('[data-cid="additional"]:not([inert])').forEach(function(section) {
            section.setAttribute('inert', '');
        });
    }

    freezeAdditionalBlock();
    setInterval(freezeAdditionalBlock, 300);
})();
</script>
<?php endif; ?>
<?php
// Pipeline 2 (deal_details_c_2) - only the "General" tab stays, for everyone:
// every other tab (Products, Estimates, Automation, Workflows, Invoices, Dependencies, History, lists...)
// and the "More" button are hidden
$onlyMainTabCategories = [2];
$onlyMainTabDealCategory = -1;
if ($isDealEntity) {
	$onlyMainTabDealCategory = $dealId > 0
		? (int)\CCrmDeal::GetCategoryID($dealId)
		: (int)($arParams['EXTRAS']['CATEGORY_ID'] ?? -1); // new deal: /crm/deal/details/0/?category_id=2
}
if (in_array($onlyMainTabDealCategory, $onlyMainTabCategories, true)):
	$onlyMainTabScope = 'crm_scope_detail_c_deal_' . (int)$onlyMainTabDealCategory . '_';
?>
<style>
/* Tab bar: every item except General (the "More" button is an item too); CSS survives re-renders */
#<?= $onlyMainTabScope ?> > .main-buttons-item:not(#<?= $onlyMainTabScope ?>_main),
#<?= $onlyMainTabScope ?>_more_button {
    display: none !important;
}

/* "Payment and delivery" box under the deal amount */
.crm-entity-widget-inner.crm-entity-widget-inner--payment {
    display: none !important;
}
</style>
<script>
(function() {
    if (window.__dmgOnlyMainTabBound) {
        return;
    }
    window.__dmgOnlyMainTabBound = true;

    var SCOPE_ID = <?= json_encode($onlyMainTabScope) ?>;
    var MAIN_ID = SCOPE_ID + '_main';

    function isBlockedTab(el) {
        var item = el && el.closest && el.closest('.main-buttons-item');
        return !!item && item.id !== MAIN_ID && !!item.closest('#' + SCOPE_ID);
    }

    // Capture-phase block in case a tab is still reachable (keyboard, re-render gap)
    document.addEventListener('click', function(e) {
        if (isBlockedTab(e.target)) {
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
        }
    }, true);

    // If the page was opened on another tab (e.g. a link with ?active_tab=...), switch back to General
    var tries = 0;
    var timer = setInterval(function() {
        var mainBtn = document.getElementById(MAIN_ID);
        if (!mainBtn && ++tries < 20) return;
        clearInterval(timer);
        if (mainBtn && !mainBtn.classList.contains('main-buttons-item-active')) {
            var link = mainBtn.querySelector('.main-buttons-item-link') || mainBtn;
            link.click();
        }
    }, 300);
})();
</script>
<?php endif; ?>