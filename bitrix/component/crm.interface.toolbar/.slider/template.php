<?php

if(!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true)
{
	die();
}

use Bitrix\Main\UI\Extension;
use Bitrix\UI\Toolbar\ButtonLocation as ButtonLocation;
use Bitrix\UI\Buttons;

/** @var array $arParams */
/** @global \CMain $APPLICATION */
/** @var \CBitrixComponent $component */
/** @var \CBitrixComponentTemplate $this */

if (!\Bitrix\Main\Loader::includeModule('ui'))
{
	return;
}

CJSCore::RegisterExt('popup_menu', [
	'js' => [
		'/bitrix/js/main/popup_menu.js',
	],
]);
Extension::load('crm.client-selector');
Extension::load('ui.buttons');
Extension::load('ui.buttons.icons');
Extension::load('main.popup');

$toolbarID = $arParams['TOOLBAR_ID'];
$prefix =  $toolbarID.'_';

$items = [];
$moreItems = [];
$restAppButtons = [];
$communicationPanel = null;
$documentButton = null;
$enableMoreButton = false;

foreach($arParams['BUTTONS'] as $item)
{
	if(!$enableMoreButton && isset($item['NEWBAR']) && $item['NEWBAR'] === true)
	{
		$enableMoreButton = true;
		continue;
	}

	if(isset($item['TYPE']) && $item['TYPE'] === 'crm-communication-panel')
	{
		$communicationPanel = $item;
		continue;
	}

	if(isset($item['TYPE']) && $item['TYPE'] === 'crm-document-button')
	{
		$documentButton = $item;
		continue;
	}

	if(isset($item['TYPE']) && $item['TYPE'] === 'rest-app-toolbar')
	{
		$restAppButtons[] = $item;
		continue;
	}

	if($enableMoreButton)
	{
		$moreItems[] = $item;
	}
	else
	{
		$items[] = $item;
	}
}

$buttons = [];

$bindingMenuMask = '/(lead|deal|invoice|quote|company|contact).*?([\d]+)/i';
if (preg_match($bindingMenuMask, $arParams['TOOLBAR_ID'], $bindingMenuMatches) && Buttons\IntranetBindingMenu::isAvailable())
{
	Extension::load('bizproc.script');

	$buttons[ButtonLocation::RIGHT][] = Buttons\IntranetBindingMenu::createByComponentParameters([
		'SECTION_CODE' => \Bitrix\Crm\Integration\Intranet\BindingMenu\SectionCode::DETAIL,
		'MENU_CODE' => $bindingMenuMatches[1],
		'CONTEXT' => [
			'ID' => $bindingMenuMatches[2],
		],
	]);
}

$communications = [];

if ($communicationPanel)
{
	$data = isset($communicationPanel['DATA']) && is_array($communicationPanel['DATA']) ? $communicationPanel['DATA'] : [];
	$multifields = isset($data['MULTIFIELDS']) && is_array($data['MULTIFIELDS']) ? $data['MULTIFIELDS'] : [];

	$ownerInfo = isset($data['OWNER_INFO']) && is_array($data['OWNER_INFO']) ? $data['OWNER_INFO'] : [];

	$communications = [
		'ownerInfo' => $ownerInfo,
		'arrangedMultiFields' => $multifields,
	];
}

if($enableMoreButton)
{
	$buttons[ButtonLocation::RIGHT][] = new Buttons\SettingsButton();

	?><script>
		BX.ready(
			function()
			{
				BX.InterfaceToolBar.create(
					"<?=CUtil::JSEscape($toolbarID)?>",
					BX.CrmParamBag.create(
						{
							'containerId': 'uiToolbarContainer',
							'items': <?=CUtil::PhpToJSObject($moreItems)?>,
							"moreButtonClassName": "<?= Buttons\Icon::SETTING ?>"
						}
					)
				);
			}
		);
	</script><?php
}

if ($documentButton)
{
	$buttons[ButtonLocation::RIGHT][] = new Buttons\DocumentButton([
		'domId' => $toolbarID.'_document',
		'documentButtonConfig' => $documentButton['PARAMS'],
	]);
}

foreach($items as $item)
{
	$type = isset($item['TYPE']) ? $item['TYPE'] : '';
	$code = isset($item['CODE']) ? $item['CODE'] : '';
	$visible = isset($item['VISIBLE']) ? (bool)$item['VISIBLE'] : true;
	$text = isset($item['TEXT']) ? htmlspecialcharsbx(strip_tags($item['TEXT'])) : '';
	$title = isset($item['TITLE']) ? htmlspecialcharsbx(strip_tags($item['TITLE'])) : '';
	$link = isset($item['LINK']) ? htmlspecialcharsbx($item['LINK']) : '#';
	$icon = isset($item['ICON']) ? htmlspecialcharsbx($item['ICON']) : '';
	$onClick = isset($item['ONCLICK']) ? htmlspecialcharsbx($item['ONCLICK']) : '';

	// this button is very likely dead, but for consistecy with other templates leave it be
	if($type === 'crm-context-menu')
	{
		$menuItems = isset($item['ITEMS']) && is_array($item['ITEMS']) ? $item['ITEMS'] : [];

		$contextMenuButton = new Buttons\Split\Button([
			'text' => $text,
			'color' => Buttons\Color::PRIMARY,
			'className' => 'crm-btn-toolbar-menu', // for js
		]);
		if (!empty($onClick))
		{
			$contextMenuButton->bindEvent('click', new Buttons\JsCode($onClick));
		}
		if (!empty($menuItems))
		{
			?><script>
				BX.ready(
					function()
					{
						BX.InterfaceToolBar.create(
							"<?=CUtil::JSEscape($toolbarID)?>",
							BX.CrmParamBag.create(
								{
									'containerId': "uiToolbarContainer",
									'prefix': '',
									'menuButtonClassName': 'crm-btn-toolbar-menu',
									'items': <?=CUtil::PhpToJSObject($menuItems)?>
								}
							)
						);
					}
				);
			</script><?php
		}

		$buttons[ButtonLocation::RIGHT][] = $contextMenuButton;
	}
	elseif($type == 'toolbar-conv-scheme')
	{
		$params = isset($item['PARAMS']) ? $item['PARAMS'] : [];

		// $containerID = $params['CONTAINER_ID'] ?? null; //not used now, but can be useful later
		$labelID = $params['LABEL_ID'] ?? null;
		$buttonID = $params['BUTTON_ID'] ?? null;
		$schemeDescr = isset($params['SCHEME_DESCRIPTION']) ? $params['SCHEME_DESCRIPTION'] : null;

		$labelID = empty($labelID) ? "{$prefix}{$code}_label" : $labelID;
		$buttonID = empty($buttonID) ? "{$prefix}{$code}_button" : $buttonID;

		$convButton = new Buttons\Split\Button([
			'text' => $schemeDescr,
		]);
		if (isset($item['PRIMARY']) && $item['PRIMARY'] === true)
		{
			$convButton->setColor(Buttons\Color::PRIMARY);
		}
		else
		{
			$convButton->setColor(Buttons\Color::LIGHT_BORDER);
		}

		$convButton->setStyle(Buttons\AirButtonStyle::FILLED);
		$convButton->getMainButton()->addAttribute('id', $labelID);
		$convButton->getMenuButton()->addAttribute('id', $buttonID);

		$buttons[ButtonLocation::RIGHT][] = $convButton;
	}
	else
	{
		$fallbackButton = new Buttons\Button([
			'color' => Buttons\Color::PRIMARY,
			'link' => $link,
			'title' => $title,
			'text' => $text,
		]);

		if (!empty($icon))
		{
			$fallbackButton->addClass($icon);
		}

		if (!empty($onClick))
		{
			$fallbackButton->bindEvent('click', new Buttons\JsCode($onClick));
		}

		$buttons[ButtonLocation::RIGHT][] = $fallbackButton;
	}
}

/** @see \Bitrix\Crm\Component\Base::addToolbar - copy-paste */

$bodyClass = $APPLICATION->GetPageProperty('BodyClass');
$APPLICATION->SetPageProperty('BodyClass', ($bodyClass ? $bodyClass . ' ' : '') . 'crm-pagetitle-view');

$this->SetViewTarget('below_pagetitle', 100);
$APPLICATION->IncludeComponent(
	'bitrix:crm.toolbar',
	'',
	[
		'buttons' => $buttons, //ui.toolbar buttons
		'filter' => [], //filter options
		'views' => [],
		'communications' => $communications,
		'isWithFavoriteStar' => false,
		'spotlight' => null,
		'afterTitleHtml' => null,
	],
	$component,
);
$this->EndViewTarget();

// ── ჯავშნის ვადის ცვლილება ──────────────────────────────────────────
$url2        = explode('/', "//{$_SERVER['HTTP_HOST']}{$_SERVER['REQUEST_URI']}");
$dealId2     = $url2[6] ?? 0;

// განაცხადის რეგ.ნომერი (სრეს) — სავალდებულო ველი ხელშეკრულების ეტაპისთვის
$regNumberField2 = 'UF_CRM_1782206133733';

function getDealInfoByIDToolbar2($dealID, $regField) {
    $res = CCrmDeal::GetList(
        ["ID" => "ASC"],
        ["ID" => (int)$dealID, "CHECK_PERMISSIONS" => "N"],
        ["ID", "STAGE_ID", "CATEGORY_ID", "ASSIGNED_BY_ID", $regField]
    );
    if ($arDeal = $res->Fetch()) return $arDeal;
    return [];
}

$deal2       = getDealInfoByIDToolbar2($dealId2, $regNumberField2);
$newStageId2 = $deal2["STAGE_ID"] ?? "";
$regNumber2  = trim((string)($deal2[$regNumberField2] ?? ""));

// კლიენტის ცვლილება / ხელშეკრულების გაუქმება — მხოლოდ კატეგორია 2 და მომხმარებლები 3 და 9
$categoryId2    = (int)($deal2["CATEGORY_ID"] ?? 0);
// CCrmDeal::GetList ყოველთვის არ აბრუნებს CATEGORY_ID-ს — ვიღებთ STAGE_ID-დან (C2:NEW → 2)
if ($categoryId2 === 0 && preg_match('/^C(\d+):/', $newStageId2, $catMatch2)) {
    $categoryId2 = (int)$catMatch2[1];
}
$currentUserId2 = (int)\Bitrix\Main\Engine\CurrentUser::get()->getId();
$showClientContractBtns2 = ($categoryId2 === 2 && in_array($currentUserId2, [3, 9, 12], true));
// გრაფიკის რესტრუქტურიზაცია: ყველა After Sales დილზე (კატ. 2), ყველას, ვინც დილს ხედავს
$showRestructuringBtn2 = ($categoryId2 === 2 && (int)$dealId2 > 0);

// ლიდის გაცოცხლება: მხოლოდ LOSE ეტაპზე და მხოლოდ მომხმარებლებისთვის 3 და 9
// (იგივე სია მოწმდება reviveLeadWorkflow.php-ში)
$showReviveLeadBtn2 = ($newStageId2 === 'UC_QFL99J' && in_array($currentUserId2, [3, 9], true));
$responsible2 = null;
if ($showReviveLeadBtn2) {
    Extension::load('ui.entity-selector');

    $responsibleId2 = (int)($deal2["ASSIGNED_BY_ID"] ?? 0);
    if ($responsibleId2 > 0 && ($arResponsible2 = CUser::GetByID($responsibleId2)->Fetch())) {
        $responsible2 = [
            'id'    => $responsibleId2,
            'title' => CUser::FormatName(CSite::GetNameFormat(false), $arResponsible2, true, false),
        ];
    }
}

// ── AI Human: Dailo-მ საუბარი ოპერატორს გადასცა (rest/public/addLead.php, "type": "handoff") ──
// ღილაკი ხსნის მიმოწერის ბმულს, გვერდით ჩანს სტატუსი, დრო და გადაცემის მიზეზი. ყველა ეტაპზე, თუ დილზე გადაცემა არის.
$handoff2 = null;
// ეს toolbar კონტაქტის / კომპანიის ბარათზეც იხატება - გადაცემას მხოლოდ დილის გვერდზე ვკითხულობთ
if ((int)$dealId2 > 0 && ($url2[4] ?? '') === 'deal' && ($url2[5] ?? '') === 'details') {
    try {
        $handoffRow2 = CCrmDeal::GetListEx(
            [],
            ['ID' => (int)$dealId2, 'CHECK_PERMISSIONS' => 'N'],
            false,
            ['nTopCount' => 1],
            ['ID', 'UF_CRM_HANDOFF_URL', 'UF_CRM_HANDOFF_STATUS', 'UF_CRM_HANDOFF_REASON', 'UF_CRM_HANDOFF_AT']
        )->Fetch();
        $handoffStatusId2 = (int)($handoffRow2['UF_CRM_HANDOFF_STATUS'] ?? 0);
        if ($handoffStatusId2 > 0) {
            $handoffEnumEntity2 = new CUserFieldEnum();
            $handoffEnum2 = $handoffEnumEntity2->GetList([], ['ID' => $handoffStatusId2])->Fetch();
            $handoffUrl2 = trim((string)($handoffRow2['UF_CRM_HANDOFF_URL'] ?? ''));
            $handoffAt2 = (int)MakeTimeStamp(trim((string)($handoffRow2['UF_CRM_HANDOFF_AT'] ?? '')));
            $handoff2 = [
                'url'     => preg_match('#^https?://#i', $handoffUrl2) ? $handoffUrl2 : '',
                'waiting' => (string)($handoffEnum2['XML_ID'] ?? '') === 'waiting',
                'status'  => (string)($handoffEnum2['VALUE'] ?? ''),
                'reason'  => trim((string)($handoffRow2['UF_CRM_HANDOFF_REASON'] ?? '')),
                'at'      => $handoffAt2 > 0 ? date('d/m/Y H:i', $handoffAt2) : '',
            ];
        }
    } catch (\Throwable $e) {
        $handoff2 = null;
    }
}
?>

<script>
(function(){
    var dealId2    = <?php echo json_encode($dealId2); ?>;
    var handoff2   = <?php echo json_encode($handoff2, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var stage2     = <?php echo json_encode($newStageId2); ?>;
    var regNumber2 = <?php echo json_encode($regNumber2, JSON_UNESCAPED_UNICODE); ?>;
    var showClientContractBtns2 = <?php echo $showClientContractBtns2 ? 'true' : 'false'; ?>;
    var showRestructuringBtn2 = <?php echo $showRestructuringBtn2 ? 'true' : 'false'; ?>;

    var showReviveLeadBtn2 = <?php echo $showReviveLeadBtn2 ? 'true' : 'false'; ?>;
    var responsible2 = <?php echo json_encode($responsible2, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;

    // WON in default pipeline, or C1:WON / C2:WON ... in other pipelines
    var isWon = /(^|:)WON$/.test(stage2 || '');

    var financialBtnHtml =
        '<div onclick="openFinancialCardPopup();" style="display:inline-flex;align-items:center;gap:6px;padding:10px 14px;background:linear-gradient(135deg,#1c7ed6,#15aabf);color:#fff;font-size:12px;font-weight:600;border-radius:20px;cursor:pointer;box-shadow:0 2px 8px rgba(28,126,214,.35);letter-spacing:.3px;transition:all .2s;font-family:\'Noto Sans Georgian\',sans-serif;" onmouseover="this.style.transform=\'translateY(-2px)\';this.style.boxShadow=\'0 6px 18px rgba(28,126,214,.45)\';" onmouseout="this.style.transform=\'\';this.style.boxShadow=\'0 2px 8px rgba(28,126,214,.35)\';"><svg width="13" height="13" viewBox="0 0 16 16" fill="none"><rect x="1.5" y="3.5" width="13" height="9" rx="1.5" stroke="#fff" stroke-width="1.4"/><line x1="1.5" y1="6.5" x2="14.5" y2="6.5" stroke="#fff" stroke-width="1.4"/><line x1="4" y1="10" x2="7" y2="10" stroke="#fff" stroke-width="1.3" stroke-linecap="round"/></svg>Financial card</div>';

    function ensureDiv() {
        var existing = document.getElementById("myButtonsDiv2");
        if (existing) return existing;
        var toolbar = document.getElementById("uiToolbarContainer");
        if (!toolbar) return null;
        var wrapper = toolbar.parentElement.parentElement;
        var div = document.createElement("div");
        div.id = "myButtonsDiv2";
        div.style.paddingBottom = "10px";
        wrapper.appendChild(div);
        return div;
    }

    function renderButtons() {
        var div = ensureDiv();
        if (!div || div.dataset.rendered) return;

        if (stage2 === "FINAL_INVOICE") {
            div.dataset.rendered = "1";
            div.insertAdjacentHTML("beforeend",
                '<div onclick="openCalculatorPopup();" style="display:inline-flex;align-items:center;gap:6px;padding:10px 14px;margin-right:8px;background:linear-gradient(135deg,#4f46e5,#3730a3);color:#fff;font-size:12px;font-weight:600;border-radius:20px;cursor:pointer;box-shadow:0 2px 8px rgba(79,70,229,.35);letter-spacing:.3px;transition:all .2s;font-family:\'Noto Sans Georgian\',sans-serif;" onmouseover="this.style.transform=\'translateY(-2px)\';this.style.boxShadow=\'0 6px 18px rgba(79,70,229,.45)\';" onmouseout="this.style.transform=\'\';this.style.boxShadow=\'0 2px 8px rgba(79,70,229,.35)\';"><svg width="13" height="13" viewBox="0 0 16 16" fill="none"><rect x="2" y="2" width="12" height="12" rx="2" stroke="#fff" stroke-width="1.4"/><line x1="5" y1="11" x2="5" y2="8" stroke="#fff" stroke-width="1.4" stroke-linecap="round"/><line x1="8" y1="11" x2="8" y2="5" stroke="#fff" stroke-width="1.4" stroke-linecap="round"/><line x1="11" y1="11" x2="11" y2="7" stroke="#fff" stroke-width="1.4" stroke-linecap="round"/></svg>კალკულატორი</div>'
            );
            div.insertAdjacentHTML("beforeend",
                '<div onclick="openJavshnisVadaPopup();" style="display:inline-flex;align-items:center;gap:6px;padding:10px 14px;background:linear-gradient(135deg,#3b5bdb,#7048e8);color:#fff;font-size:12px;font-weight:600;border-radius:20px;cursor:pointer;box-shadow:0 2px 8px rgba(59,91,219,.35);letter-spacing:.3px;transition:all .2s;font-family:\'Noto Sans Georgian\',sans-serif;" onmouseover="this.style.transform=\'translateY(-2px)\';this.style.boxShadow=\'0 6px 18px rgba(59,91,219,.45)\';" onmouseout="this.style.transform=\'\';this.style.boxShadow=\'0 2px 8px rgba(59,91,219,.35)\';"><svg width="13" height="13" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="6.5" stroke="#fff" stroke-width="1.4"/><path d="M8 5v3.5M8 11v.5" stroke="#fff" stroke-width="1.5" stroke-linecap="round"/></svg>რეზერვაციის ცვლილება</div>'
            );
            // ხელშეკრულების ეტაპი — ბიზნეს-პროცესი #98
            div.insertAdjacentHTML("beforeend",
                '<div onclick="openContractStagePopup();" style="display:inline-flex;align-items:center;gap:6px;padding:10px 14px;margin-left:8px;background:linear-gradient(135deg,#0b7285,#1098ad);color:#fff;font-size:12px;font-weight:600;border-radius:20px;cursor:pointer;box-shadow:0 2px 8px rgba(11,114,133,.35);letter-spacing:.3px;transition:all .2s;font-family:\'Noto Sans Georgian\',sans-serif;" onmouseover="this.style.transform=\'translateY(-2px)\';this.style.boxShadow=\'0 6px 18px rgba(11,114,133,.45)\';" onmouseout="this.style.transform=\'\';this.style.boxShadow=\'0 2px 8px rgba(11,114,133,.35)\';"><svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M3 2.5h7l3 3v8a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1v-10a1 1 0 0 1 1-1z" stroke="#fff" stroke-width="1.4" stroke-linejoin="round"/><path d="M5 10.5c1-1.5 1.8-1.5 2.3-.4.4.9 1 .9 1.7-.1" stroke="#fff" stroke-width="1.2" stroke-linecap="round" fill="none"/><line x1="5" y1="6.5" x2="9" y2="6.5" stroke="#fff" stroke-width="1.1" stroke-linecap="round"/></svg>ხელშეკრულების ეტაპი</div>'
            );
        }

        if (stage2 === "EXECUTING") {
            div.dataset.rendered = "1";
            div.insertAdjacentHTML("beforeend",
                '<div onclick="openCalculatorPopup();" style="display:inline-flex;align-items:center;gap:6px;padding:10px 14px;background:linear-gradient(135deg,#4f46e5,#3730a3);color:#fff;font-size:12px;font-weight:600;border-radius:20px;cursor:pointer;box-shadow:0 2px 8px rgba(79,70,229,.35);letter-spacing:.3px;transition:all .2s;font-family:\'Noto Sans Georgian\',sans-serif;" onmouseover="this.style.transform=\'translateY(-2px)\';this.style.boxShadow=\'0 6px 18px rgba(79,70,229,.45)\';" onmouseout="this.style.transform=\'\';this.style.boxShadow=\'0 2px 8px rgba(79,70,229,.35)\';"><svg width="13" height="13" viewBox="0 0 16 16" fill="none"><rect x="2" y="2" width="12" height="12" rx="2" stroke="#fff" stroke-width="1.4"/><line x1="5" y1="11" x2="5" y2="8" stroke="#fff" stroke-width="1.4" stroke-linecap="round"/><line x1="8" y1="11" x2="8" y2="5" stroke="#fff" stroke-width="1.4" stroke-linecap="round"/><line x1="11" y1="11" x2="11" y2="7" stroke="#fff" stroke-width="1.4" stroke-linecap="round"/></svg>კალკულატორი</div>'
            );
            div.insertAdjacentHTML("beforeend",
                '<div onclick="(function(){if(typeof BX!==\'undefined\'&&BX.SidePanel){BX.SidePanel.Instance.open(location.origin+\'/crm/deal/saveSellFlat.php?deal_id=<?php echo (int)$dealId2; ?>\',{width:650,cacheable:false,allowChangeHistory:false,title:\'გაყიდვა\'});}})()" style="display:inline-flex;align-items:center;gap:6px;padding:10px 14px;margin-left:8px;background:linear-gradient(135deg,#0ca678,#28c7a9);color:#fff;font-size:12px;font-weight:600;border-radius:20px;cursor:pointer;box-shadow:0 2px 8px rgba(12,166,120,.35);letter-spacing:.3px;transition:all .2s;font-family:\'Noto Sans Georgian\',sans-serif;" onmouseover="this.style.transform=\'translateY(-2px)\';this.style.boxShadow=\'0 6px 18px rgba(12,166,120,.45)\';" onmouseout="this.style.transform=\'\';this.style.boxShadow=\'0 2px 8px rgba(12,166,120,.35)\';"><svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M2 8l4 4 8-9" stroke="#fff" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" fill="none"/></svg>გაყიდვა</div>'
            );
            div.insertAdjacentHTML("beforeend",
                '<div onclick="(function(){if(typeof BX!==\'undefined\'&&BX.SidePanel){BX.SidePanel.Instance.open(location.origin+\'/crm/deal/docs-generation.php?dealid=<?php echo (int)$dealId2; ?>\',{width:650,cacheable:false,allowChangeHistory:false,title:\'დოკუმენტები\'});}})();" style="display:inline-flex;align-items:center;gap:6px;padding:10px 14px;margin-left:8px;background:linear-gradient(135deg,#e67700,#f08c00);color:#fff;font-size:12px;font-weight:600;border-radius:20px;cursor:pointer;box-shadow:0 2px 8px rgba(230,119,0,.35);letter-spacing:.3px;transition:all .2s;font-family:\'Noto Sans Georgian\',sans-serif;" onmouseover="this.style.transform=\'translateY(-2px)\';this.style.boxShadow=\'0 6px 18px rgba(230,119,0,.45)\';" onmouseout="this.style.transform=\'\';this.style.boxShadow=\'0 2px 8px rgba(230,119,0,.35)\';"><svg width="13" height="13" viewBox="0 0 16 16" fill="none"><rect x="2" y="1.5" width="12" height="13" rx="1.5" stroke="#fff" stroke-width="1.4"/><line x1="4.5" y1="5" x2="11.5" y2="5" stroke="#fff" stroke-width="1.1" stroke-linecap="round"/><line x1="4.5" y1="7.5" x2="11.5" y2="7.5" stroke="#fff" stroke-width="1.1" stroke-linecap="round"/><line x1="4.5" y1="10" x2="8.5" y2="10" stroke="#fff" stroke-width="1.1" stroke-linecap="round"/></svg>დოკუმენტები</div>'
            );
            // ხელშეკრულების ვადის გაგრძელება (5 სამუშაო დღე; ნუკის დასტურით, კომენტარი სავალდებულო)
            div.insertAdjacentHTML("beforeend",
                '<div onclick="openExtendContractPopup();" style="display:inline-flex;align-items:center;gap:6px;padding:10px 14px;margin-left:8px;background:linear-gradient(135deg,#3b5bdb,#7048e8);color:#fff;font-size:12px;font-weight:600;border-radius:20px;cursor:pointer;box-shadow:0 2px 8px rgba(59,91,219,.35);letter-spacing:.3px;transition:all .2s;font-family:\'Noto Sans Georgian\',sans-serif;" onmouseover="this.style.transform=\'translateY(-2px)\';this.style.boxShadow=\'0 6px 18px rgba(59,91,219,.45)\';" onmouseout="this.style.transform=\'\';this.style.boxShadow=\'0 2px 8px rgba(59,91,219,.35)\';"><svg width="13" height="13" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="6.5" stroke="#fff" stroke-width="1.4"/><path d="M8 4.5V8l2.5 1.5" stroke="#fff" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>ვადის გაგრძელება</div>'
            );
        }

        if (isWon) {
            div.dataset.rendered = "1";
            div.insertAdjacentHTML("beforeend", financialBtnHtml);
            // დოკუმენტები — WON ეტაპზეც
            div.insertAdjacentHTML("beforeend",
                '<div onclick="openDocsGenerationPopup();" style="display:inline-flex;align-items:center;gap:6px;padding:10px 14px;margin-left:8px;background:linear-gradient(135deg,#e67700,#f08c00);color:#fff;font-size:12px;font-weight:600;border-radius:20px;cursor:pointer;box-shadow:0 2px 8px rgba(230,119,0,.35);letter-spacing:.3px;transition:all .2s;font-family:\'Noto Sans Georgian\',sans-serif;" onmouseover="this.style.transform=\'translateY(-2px)\';this.style.boxShadow=\'0 6px 18px rgba(230,119,0,.45)\';" onmouseout="this.style.transform=\'\';this.style.boxShadow=\'0 2px 8px rgba(230,119,0,.35)\';"><svg width="13" height="13" viewBox="0 0 16 16" fill="none"><rect x="2" y="1.5" width="12" height="13" rx="1.5" stroke="#fff" stroke-width="1.4"/><line x1="4.5" y1="5" x2="11.5" y2="5" stroke="#fff" stroke-width="1.1" stroke-linecap="round"/><line x1="4.5" y1="7.5" x2="11.5" y2="7.5" stroke="#fff" stroke-width="1.1" stroke-linecap="round"/><line x1="4.5" y1="10" x2="8.5" y2="10" stroke="#fff" stroke-width="1.1" stroke-linecap="round"/></svg>დოკუმენტები</div>'
            );
        }

        // ლიდის გაცოცხლება — LOSE ეტაპი, მომხმარებლები 3 და 9; ბიზნეს-პროცესი #112
        if (showReviveLeadBtn2) {
            div.dataset.rendered = "1";
            div.insertAdjacentHTML("beforeend",
                '<div onclick="openReviveLeadPopup();" style="display:inline-flex;align-items:center;gap:6px;padding:10px 14px;background:linear-gradient(135deg,#2b8a3e,#51cf66);color:#fff;font-size:12px;font-weight:600;border-radius:20px;cursor:pointer;box-shadow:0 2px 8px rgba(43,138,62,.35);letter-spacing:.3px;transition:all .2s;font-family:\'Noto Sans Georgian\',sans-serif;" onmouseover="this.style.transform=\'translateY(-2px)\';this.style.boxShadow=\'0 6px 18px rgba(43,138,62,.45)\';" onmouseout="this.style.transform=\'\';this.style.boxShadow=\'0 2px 8px rgba(43,138,62,.35)\';"><svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M13.5 8a5.5 5.5 0 1 1-1.7-4" stroke="#fff" stroke-width="1.5" stroke-linecap="round"/><path d="M12.3 1.5v2.8H9.5" stroke="#fff" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>ლიდის გაცოცხლება</div>'
            );
        }

        // კატეგორია 2 + მომხმარებლები 3 და 9: კლიენტის ცვლილება / ხელშეკრულების გაუქმება / ქონების გადაცვლა (ყველა ეტაპზე)
        if (showClientContractBtns2) {
            div.dataset.rendered = "1";
            var ml = div.children.length ? 'margin-left:8px;' : '';
            div.insertAdjacentHTML("beforeend",
                '<div onclick="openChangeClientPopup();" style="display:inline-flex;align-items:center;gap:6px;padding:10px 14px;' + ml + 'background:linear-gradient(135deg,#5f3dc4,#9c36b5);color:#fff;font-size:12px;font-weight:600;border-radius:20px;cursor:pointer;box-shadow:0 2px 8px rgba(95,61,196,.35);letter-spacing:.3px;transition:all .2s;font-family:\'Noto Sans Georgian\',sans-serif;" onmouseover="this.style.transform=\'translateY(-2px)\';this.style.boxShadow=\'0 6px 18px rgba(95,61,196,.45)\';" onmouseout="this.style.transform=\'\';this.style.boxShadow=\'0 2px 8px rgba(95,61,196,.35)\';"><svg width="13" height="13" viewBox="0 0 16 16" fill="none"><circle cx="6" cy="5" r="2.5" stroke="#fff" stroke-width="1.4"/><path d="M1.5 13.5c0-2.5 2-4 4.5-4s4.5 1.5 4.5 4" stroke="#fff" stroke-width="1.4" stroke-linecap="round"/><path d="M11 4h3.5M13 2.5L14.5 4 13 5.5M14.5 8H11M12.5 6.5L11 8l1.5 1.5" stroke="#fff" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/></svg>კლიენტის ცვლილება</div>'
            );
            div.insertAdjacentHTML("beforeend",
                '<div onclick="openCancelContractPopup();" style="display:inline-flex;align-items:center;gap:6px;padding:10px 14px;margin-left:8px;background:linear-gradient(135deg,#c92a2a,#f03e3e);color:#fff;font-size:12px;font-weight:600;border-radius:20px;cursor:pointer;box-shadow:0 2px 8px rgba(201,42,42,.35);letter-spacing:.3px;transition:all .2s;font-family:\'Noto Sans Georgian\',sans-serif;" onmouseover="this.style.transform=\'translateY(-2px)\';this.style.boxShadow=\'0 6px 18px rgba(201,42,42,.45)\';" onmouseout="this.style.transform=\'\';this.style.boxShadow=\'0 2px 8px rgba(201,42,42,.35)\';"><svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M3 1.5h7l3 3v9a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1v-11a1 1 0 0 1 1-1z" stroke="#fff" stroke-width="1.4" stroke-linejoin="round"/><path d="M5.5 7.5l4 4M9.5 7.5l-4 4" stroke="#fff" stroke-width="1.4" stroke-linecap="round"/></svg>ხელშეკრულების გაუქმება</div>'
            );
            div.insertAdjacentHTML("beforeend",
                '<div onclick="openPropertyExchangePopup();" style="display:inline-flex;align-items:center;gap:6px;padding:10px 14px;margin-left:8px;background:linear-gradient(135deg,#0f766e,#0284c7);color:#fff;font-size:12px;font-weight:600;border-radius:20px;cursor:pointer;box-shadow:0 2px 8px rgba(15,118,110,.35);letter-spacing:.3px;transition:all .2s;font-family:\'Noto Sans Georgian\',sans-serif;" onmouseover="this.style.transform=\'translateY(-2px)\';this.style.boxShadow=\'0 6px 18px rgba(15,118,110,.45)\';" onmouseout="this.style.transform=\'\';this.style.boxShadow=\'0 2px 8px rgba(15,118,110,.35)\';"><svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M2.5 5.5h10L10 3M13.5 10.5h-10L6 13" stroke="#fff" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>ქონების გადაცვლა</div>'
            );
            div.insertAdjacentHTML("beforeend",
                '<div onclick="openContractsPopup();" style="display:inline-flex;align-items:center;gap:6px;padding:10px 14px;margin-left:8px;background:linear-gradient(135deg,#1c7ed6,#4263eb);color:#fff;font-size:12px;font-weight:600;border-radius:20px;cursor:pointer;box-shadow:0 2px 8px rgba(28,126,214,.35);letter-spacing:.3px;transition:all .2s;font-family:\'Noto Sans Georgian\',sans-serif;" onmouseover="this.style.transform=\'translateY(-2px)\';this.style.boxShadow=\'0 6px 18px rgba(28,126,214,.45)\';" onmouseout="this.style.transform=\'\';this.style.boxShadow=\'0 2px 8px rgba(28,126,214,.35)\';"><svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M3 1.5h7l3 3v9a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1v-11a1 1 0 0 1 1-1z" stroke="#fff" stroke-width="1.4" stroke-linejoin="round"/><path d="M5 7h6M5 9.5h6M5 12h4" stroke="#fff" stroke-width="1.3" stroke-linecap="round"/></svg>ხელშეკრულებები</div>'
            );
        }

        // გრაფიკის რესტრუქტურიზაცია - კალკულატორით (კატ. 2, ყველა ეტაპზე)
        if (showRestructuringBtn2) {
            div.dataset.rendered = "1";
            var mlR = div.children.length ? 'margin-left:8px;' : '';
            div.insertAdjacentHTML("beforeend",
                '<div onclick="openRestructuringPopup();" style="display:inline-flex;align-items:center;gap:6px;padding:10px 14px;' + mlR + 'background:linear-gradient(135deg,#087f5b,#2b8a3e);color:#fff;font-size:12px;font-weight:600;border-radius:20px;cursor:pointer;box-shadow:0 2px 8px rgba(8,127,91,.35);letter-spacing:.3px;transition:all .2s;font-family:\'Noto Sans Georgian\',sans-serif;" onmouseover="this.style.transform=\'translateY(-2px)\';this.style.boxShadow=\'0 6px 18px rgba(8,127,91,.45)\';" onmouseout="this.style.transform=\'\';this.style.boxShadow=\'0 2px 8px rgba(8,127,91,.35)\';"><svg width="13" height="13" viewBox="0 0 16 16" fill="none"><rect x="2" y="3" width="12" height="11" rx="1.5" stroke="#fff" stroke-width="1.4"/><path d="M2 6.5h12M5.5 1.5v3M10.5 1.5v3" stroke="#fff" stroke-width="1.4" stroke-linecap="round"/><path d="M6 10.5h4M8.5 9l1.5 1.5L8.5 12" stroke="#fff" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/></svg>რესტრუქტურიზაცია</div>'
            );
        }

        // AI Human: მიმოწერის გაგრძელება + სტატუსი (Dailo-მ საუბარი ოპერატორს გადასცა)
        if (handoff2) {
            div.dataset.rendered = "1";
            if (handoff2.url) {
                var mlH = div.children.length ? 'margin-left:8px;' : '';
                // კლიენტი პასუხს ელოდება - წითელი, სხვა დროს ლურჯი
                var bgH = handoff2.waiting ? 'linear-gradient(135deg,#e8590c,#f03e3e)' : 'linear-gradient(135deg,#0084ff,#00b2ff)';
                var shH = handoff2.waiting ? '232,89,12' : '0,132,255';
                div.insertAdjacentHTML("beforeend",
                    '<div onclick="openHandoffChat();" style="display:inline-flex;align-items:center;gap:6px;padding:10px 14px;' + mlH + 'background:' + bgH + ';color:#fff;font-size:12px;font-weight:600;border-radius:20px;cursor:pointer;box-shadow:0 2px 8px rgba(' + shH + ',.35);letter-spacing:.3px;transition:all .2s;font-family:\'Noto Sans Georgian\',sans-serif;" onmouseover="this.style.transform=\'translateY(-2px)\';" onmouseout="this.style.transform=\'\';"><svg width="14" height="14" viewBox="0 0 16 16" fill="none"><path d="M8 1.5C4.3 1.5 1.5 4.2 1.5 7.7c0 1.9.8 3.5 2.2 4.6v2.2l2.1-1.2c.7.2 1.4.3 2.2.3 3.7 0 6.5-2.7 6.5-6.2S11.7 1.5 8 1.5z" stroke="#fff" stroke-width="1.3" stroke-linejoin="round"/><path d="M4.6 9.4l2.5-2.7 1.8 1.4 2.5-2.6-2.5 4-1.8-1.5z" fill="#fff"/></svg>მიმოწერის გაგრძელება</div>'
                );
            }
            // სტატუსი / დრო / მიზეზი - textContent-ით, რომ Dailo-დან მოსული ტექსტი HTML-ად არ ჩაისვას
            var infoH = document.createElement('span');
            infoH.style.cssText = 'display:inline-block;margin-left:10px;vertical-align:middle;font-size:12px;color:' + (handoff2.waiting ? '#c92a2a' : '#525c69') + ';font-family:\'Noto Sans Georgian\',sans-serif;';
            var partsH = ['AI Human: ' + handoff2.status];
            if (handoff2.at) partsH.push(handoff2.at);
            if (handoff2.reason) partsH.push('მიზეზი: ' + handoff2.reason);
            infoH.textContent = partsH.join(' · ');
            div.appendChild(infoH);
        }
    }

    window.openHandoffChat = function() {
        if (handoff2 && handoff2.url) {
            window.open(handoff2.url, '_blank', 'noopener');
        }
    };

    if (stage2 === "FINAL_INVOICE" || stage2 === "EXECUTING" || isWon || showClientContractBtns2 || showRestructuringBtn2 || showReviveLeadBtn2 || handoff2) {
        var tries = 0;
        var iv = setInterval(function() {
            tries++;
            if (ensureDiv()) {
                renderButtons();
                clearInterval(iv);
            }
            if (tries > 40) clearInterval(iv);
        }, 500);
    }

    window.openJavshnisVadaPopup = function() {
        if (typeof BX !== 'undefined' && BX.SidePanel) {
            BX.SidePanel.Instance.open(
                location.origin + '/rest/local/api/projects/updateReservation.php?deal_id=' + dealId2,
                {
                    width: 800,
                    cacheable: false,
                    allowChangeHistory: false,
                    title: 'რეზერვაციის ვადის ცვლილება'
                }
            );
        }
    };

    window.openExtendContractPopup = function() {
        if (typeof BX !== 'undefined' && BX.SidePanel) {
            BX.SidePanel.Instance.open(
                location.origin + '/rest/local/api/projects/extendContract.php?deal_id=' + dealId2,
                {
                    width: 800,
                    cacheable: false,
                    allowChangeHistory: false,
                    title: 'ხელშეკრულების ვადის გაგრძელება'
                }
            );
        }
    };

    // ── ხელშეკრულების ეტაპი: დადასტურების popup → ბიზნეს-პროცესი #98 ──
    // სავალდებულო ველი: განაცხადის რეგ.ნომერი (სრეს) — UF_CRM_1782206133733
    window.openContractStagePopup = function() {
        if (typeof BX === 'undefined' || !BX.PopupWindow) {
            alert('Popup library is not loaded');
            return;
        }

        var popupId = 'contractStagePopup_' + dealId2;
        if (BX.PopupWindowManager && BX.PopupWindowManager.getPopupById) {
            var old = BX.PopupWindowManager.getPopupById(popupId);
            if (old) old.destroy();
        }

        var inputId = 'contractStageRegNumber_' + dealId2;
        var errId   = 'contractStageError_' + dealId2;

        var content = document.createElement('div');
        content.style.cssText = 'padding:6px 4px 2px;max-width:360px;font-family:\'Noto Sans Georgian\',sans-serif;';
        content.innerHTML =
            '<div style="display:flex;gap:10px;align-items:flex-start;padding:12px 14px;background:#fff4e6;border:1px solid #ffd8a8;border-radius:10px;color:#a14a00;font-size:13px;line-height:1.55;">' +
                '<svg width="18" height="18" viewBox="0 0 16 16" fill="none" style="flex-shrink:0;margin-top:1px;"><path d="M8 1.8l6.5 11.4H1.5L8 1.8z" stroke="#e67700" stroke-width="1.4" stroke-linejoin="round"/><path d="M8 6.5v3M8 11.3v.4" stroke="#e67700" stroke-width="1.5" stroke-linecap="round"/></svg>' +
                '<span>პროცესის გაშვებით დილი გადავა ხელშეკრულების ეტაპზე</span>' +
            '</div>' +
            '<div style="margin-top:14px;">' +
                '<label for="' + inputId + '" style="display:block;margin-bottom:6px;font-size:12px;font-weight:600;color:#333;">' +
                    'განაცხადის რეგ.ნომერი (სრეს) <span style="color:#e03131;">*</span>' +
                '</label>' +
                '<input type="text" id="' + inputId + '" autocomplete="off" ' +
                    'style="width:100%;box-sizing:border-box;padding:9px 12px;border:1px solid #ced4da;border-radius:8px;font-size:13px;font-family:inherit;outline:none;transition:border-color .15s;" ' +
                    'placeholder="შეიყვანეთ რეგისტრაციის ნომერი">' +
            '</div>' +
            '<div id="' + errId + '" style="display:none;margin-top:10px;padding:8px 12px;background:#fff5f5;border:1px solid #ffc9c9;border-radius:8px;color:#c92a2a;font-size:12px;"></div>';

        // value set via DOM (not innerHTML) so it is never interpreted as HTML
        var regInput = content.querySelector('#' + inputId);
        regInput.value = regNumber2 || '';
        regInput.addEventListener('input', function() {
            regInput.style.borderColor = '#ced4da';
            var e = document.getElementById(errId);
            if (e) e.style.display = 'none';
        });
        regInput.addEventListener('focus', function() { regInput.style.borderColor = '#1098ad'; });
        regInput.addEventListener('blur',  function() { regInput.style.borderColor = '#ced4da'; });

        var popup = new BX.PopupWindow(popupId, null, {
            content: content,
            titleBar: 'ხელშეკრულების ეტაპი',
            closeIcon: true,
            closeByEsc: true,
            autoHide: false,
            draggable: true,
            overlay: { opacity: 30 },
            minWidth: 380,
            events: {
                onPopupShow: function() {
                    setTimeout(function() { if (!regInput.value) regInput.focus(); }, 50);
                },
                onPopupClose: function() { this.destroy(); }
            },
            buttons: [
                new BX.PopupWindowButton({
                    text: 'პროცესის გაშვება',
                    className: 'ui-btn ui-btn-success',
                    events: {
                        click: function() {
                            var btn = this;
                            var node = btn.buttonNode;
                            if (node.dataset.busy) return;

                            var errBox = document.getElementById(errId);
                            errBox.style.display = 'none';

                            // ── სავალდებულო ველის შემოწმება ──
                            var regValue = (regInput.value || '').trim();
                            if (regValue === '') {
                                regInput.style.borderColor = '#e03131';
                                regInput.focus();
                                errBox.textContent = 'გთხოვთ შეავსოთ ველი „განაცხადის რეგ.ნომერი (სრეს)"';
                                errBox.style.display = 'block';
                                return;
                            }

                            node.dataset.busy = '1';
                            BX.addClass(node, 'ui-btn-wait');

                            BX.ajax({
                                url: '/rest/local/api/projects/startContractStageWorkflow.php',
                                method: 'POST',
                                dataType: 'json',
                                data: {
                                    deal_id: dealId2,
                                    reg_number: regValue,
                                    sessid: BX.bitrix_sessid()
                                },
                                onsuccess: function(res) {
                                    if (res && res.status === 'success') {
                                        btn.popupWindow.close();
                                        if (BX.UI && BX.UI.Notification) {
                                            BX.UI.Notification.Center.notify({ content: 'პროცესი წარმატებით გაეშვა', autoHideDelay: 2500 });
                                        }
                                        setTimeout(function() { location.reload(); }, 1200);
                                    } else {
                                        delete node.dataset.busy;
                                        BX.removeClass(node, 'ui-btn-wait');
                                        errBox.textContent = (res && res.message) ? res.message : 'შეცდომა პროცესის გაშვებისას';
                                        errBox.style.display = 'block';
                                    }
                                },
                                onfailure: function() {
                                    delete node.dataset.busy;
                                    BX.removeClass(node, 'ui-btn-wait');
                                    errBox.textContent = 'სერვერთან კავშირის შეცდომა';
                                    errBox.style.display = 'block';
                                }
                            });
                        }
                    }
                }),
                new BX.PopupWindowButtonLink({
                    text: 'გაუქმება',
                    className: 'popup-window-button-link-cancel',
                    events: {
                        click: function() { this.popupWindow.close(); }
                    }
                })
            ]
        });

        popup.show();
    };

    // ── ლიდის გაცოცხლება: პასუხისმგებელი პირის არჩევა → ბიზნეს-პროცესი #112 ──
    window.openReviveLeadPopup = function() {
        if (typeof BX === 'undefined' || !BX.PopupWindow || !BX.UI || !BX.UI.EntitySelector) {
            alert('Popup library is not loaded');
            return;
        }

        var popupId = 'reviveLeadPopup_' + dealId2;
        if (BX.PopupWindowManager && BX.PopupWindowManager.getPopupById) {
            var old = BX.PopupWindowManager.getPopupById(popupId);
            if (old) old.destroy();
        }

        var content = document.createElement('div');
        content.style.cssText = 'padding:6px 4px 2px;width:380px;max-width:100%;box-sizing:border-box;font-family:\'Noto Sans Georgian\',sans-serif;';
        content.innerHTML =
            '<div style="margin-bottom:6px;font-size:12px;font-weight:600;color:#333;">' +
                'პასუხისმგებელი პირი <span style="color:#e03131;">*</span>' +
            '</div>' +
            '<div data-role="responsible"></div>' +
            '<div data-role="error" style="display:none;margin-top:10px;padding:8px 12px;background:#fff5f5;border:1px solid #ffc9c9;border-radius:8px;color:#c92a2a;font-size:12px;"></div>';

        var errBox = content.querySelector('[data-role="error"]');
        function showError(text) {
            errBox.textContent = text;
            errBox.style.display = 'block';
        }
        function hideError() {
            errBox.style.display = 'none';
        }

        // თავიდან არჩეულია დილის მიმდინარე პასუხისმგებელი
        var selector = new BX.UI.EntitySelector.TagSelector({
            multiple: false,
            items: responsible2
                ? [{ id: responsible2.id, entityId: 'user', title: responsible2.title }]
                : [],
            addButtonCaption: 'არჩევა',
            addButtonCaptionMore: 'შეცვლა',
            events: { onTagAdd: hideError },
            dialogOptions: {
                context: 'CRM_REVIVE_LEAD_RESPONSIBLE',
                entities: [
                    { id: 'user', options: { intranetUsersOnly: true, inviteEmployeeLink: false } },
                    { id: 'department', options: { selectMode: 'usersOnly', inviteEmployeeLink: false } }
                ]
            }
        });
        selector.renderTo(content.querySelector('[data-role="responsible"]'));

        var popup = new BX.PopupWindow(popupId, null, {
            content: content,
            titleBar: 'ლიდის გაცოცხლება',
            closeIcon: true,
            closeByEsc: false,
            autoHide: false,
            draggable: true,
            overlay: { opacity: 30 },
            minWidth: 420,
            events: {
                onPopupClose: function() {
                    var dialog = selector.getDialog();
                    if (dialog) dialog.hide();
                    this.destroy();
                }
            },
            buttons: [
                new BX.PopupWindowButton({
                    text: 'დასრულება',
                    className: 'ui-btn ui-btn-success',
                    events: {
                        click: function() {
                            var btn = this;
                            var node = btn.buttonNode;
                            if (node.dataset.busy) return;
                            hideError();

                            var tags = selector.getTags();
                            if (!tags.length) {
                                showError('გთხოვთ აირჩიოთ პასუხისმგებელი პირი');
                                return;
                            }

                            node.dataset.busy = '1';
                            BX.addClass(node, 'ui-btn-wait');

                            function fail(text) {
                                delete node.dataset.busy;
                                BX.removeClass(node, 'ui-btn-wait');
                                showError(text);
                            }

                            BX.ajax({
                                url: '/rest/local/api/projects/reviveLeadWorkflow.php',
                                method: 'POST',
                                dataType: 'json',
                                data: {
                                    deal_id: dealId2,
                                    responsible_id: tags[0].getId(),
                                    sessid: BX.bitrix_sessid()
                                },
                                onsuccess: function(res) {
                                    if (res && res.status === 'success') {
                                        btn.popupWindow.close();
                                        if (BX.UI.Notification) {
                                            BX.UI.Notification.Center.notify({ content: 'პროცესი წარმატებით გაეშვა', autoHideDelay: 2500 });
                                        }
                                        setTimeout(function() { location.reload(); }, 1200);
                                    } else {
                                        fail((res && res.message) ? res.message : 'შეცდომა პროცესის გაშვებისას');
                                    }
                                },
                                onfailure: function() {
                                    fail('სერვერთან კავშირის შეცდომა');
                                }
                            });
                        }
                    }
                }),
                new BX.PopupWindowButtonLink({
                    text: 'გაუქმება',
                    className: 'popup-window-button-link-cancel',
                    events: {
                        click: function() { this.popupWindow.close(); }
                    }
                })
            ]
        });

        popup.show();
    };

    // კლიენტის ცვლილება — იგივე გვერდი, რაც „მესაკუთრის ცვლილება" (კატ. 2-ზე client რეჟიმში მუშაობს)
    window.openChangeClientPopup = function() {
        var url = '/custom/ownerchange/index.php?dealid=' + dealId2;
        try { localStorage.removeItem('ownerChange:done'); } catch (e) {}
        if (typeof BX !== 'undefined' && BX.SidePanel) {
            BX.SidePanel.Instance.open(url, {
                width: 1080,
                cacheable: false,
                allowChangeHistory: false,
                events: {
                    // კლიენტი შეიცვალა -> დილის ბარათი განახლდეს
                    onCloseComplete: function () {
                        var changed = null;
                        try { changed = localStorage.getItem('ownerChange:done'); localStorage.removeItem('ownerChange:done'); } catch (e) {}
                        if (changed) {
                            window.location.reload();
                        }
                    }
                }
            });
        } else {
            window.open(url, '_blank');
        }
    };

    // გრაფიკის რესტრუქტურიზაცია: ჩვეულებრივი კალკულატორი გაყიდული დილის გრაფიკზე (გადახდილი ნაწილი რჩება);
    // კალკულატორი თვითონ პოულობს After Sales დილზე მიბმულ გაყიდულ დილს
    window.openRestructuringPopup = function() {
        var url = '/custom/calculator/?dealid=' + dealId2 + '&restruct=Y';
        if (typeof BX !== 'undefined' && BX.SidePanel) {
            BX.SidePanel.Instance.open(url, {
                width: 1100,
                cacheable: false,
                allowChangeHistory: false,
                title: 'რესტრუქტურიზაცია'
            });
        } else {
            window.open(url, '_blank');
        }
    };

    // ხელშეკრულების გაუქმება — /custom/contractcancel/ (ContractCancel, local/php_interface/contract_cancel.php)
    window.openCancelContractPopup = function() {
        var url = '/custom/contractcancel/index.php?dealid=' + dealId2;
        try { localStorage.removeItem('contractCancel:done'); } catch (e) {}
        if (typeof BX !== 'undefined' && BX.SidePanel) {
            BX.SidePanel.Instance.open(url, {
                width: 1080,
                cacheable: false,
                allowChangeHistory: false,
                events: {
                    // მოთხოვნა გაიგზავნა -> დილის ბარათი განახლდეს
                    onCloseComplete: function () {
                        var sent = null;
                        try { sent = localStorage.getItem('contractCancel:done'); localStorage.removeItem('contractCancel:done'); } catch (e) {}
                        if (sent) {
                            window.location.reload();
                        }
                    }
                }
            });
        } else {
            window.open(url, '_blank');
        }
    };

    // ქონების გადაცვლა — /custom/exchange/ (PropertyExchange, local/php_interface/property_exchange.php)
    window.openPropertyExchangePopup = function() {
        var url = '/custom/exchange/index.php?dealid=' + dealId2;
        try { localStorage.removeItem('propertyExchange:done'); } catch (e) {}
        if (typeof BX !== 'undefined' && BX.SidePanel) {
            BX.SidePanel.Instance.open(url, {
                width: 1080,
                cacheable: false,
                allowChangeHistory: false,
                events: {
                    // მოთხოვნა გაიგზავნა -> დილის ბარათი განახლდეს
                    onCloseComplete: function () {
                        var sent = null;
                        try { sent = localStorage.getItem('propertyExchange:done'); localStorage.removeItem('propertyExchange:done'); } catch (e) {}
                        if (sent) {
                            window.location.reload();
                        }
                    }
                }
            });
        } else {
            window.open(url, '_blank');
        }
    };

    // ხელშეკრულებები — /custom/contracts/ (Disk-ის საქაღალდე #38, მომხმარებლები 3 და 9)
    window.openContractsPopup = function() {
        var url = '/custom/contracts/index.php?dealid=' + dealId2;
        if (typeof BX !== 'undefined' && BX.SidePanel) {
            BX.SidePanel.Instance.open(url, { width: 1080, cacheable: false, allowChangeHistory: false });
        } else {
            window.open(url, '_blank');
        }
    };

    window.openCalculatorPopup = function() {
        if (typeof BX !== 'undefined' && BX.SidePanel) {
            BX.SidePanel.Instance.open(
                location.origin + '/custom/calculator/?dealid=' + dealId2,
                {
                    width: 1100,
                    cacheable: false,
                    allowChangeHistory: false,
                    title: 'განვადების კალკულატორი'
                }
            );
        }
    };

    window.openFinancialCardPopup = function() {
        window.open('/custom/reports/dealFinancialReport.php?dealid=' + dealId2);
    };

    window.openDocsGenerationPopup = function() {
        if (typeof BX !== 'undefined' && BX.SidePanel) {
            BX.SidePanel.Instance.open(
                location.origin + '/crm/deal/docs-generation.php?dealid=' + dealId2,
                {
                    width: 650,
                    cacheable: false,
                    allowChangeHistory: false,
                    title: 'დოკუმენტები'
                }
            );
        }
    };

})();
</script>