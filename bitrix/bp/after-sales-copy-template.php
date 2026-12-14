<?php
/**
 * BP 102 "copy deal" - After Sales დილის (კატ. 2) შექმნა გაყიდული დილიდან, შაბლონის სტრუქტურა, როგორც პორტალზეა (2026-12-14).
 * ტემპლეიტი DB-ში ცხოვრობს; ეს ფაილი დოკუმენტაციაა. ხელახლა ჩასაწერად php_command_line-ში:
 *   CBPWorkflowTemplateLoader::Update(102, ['TEMPLATE' => $fields['TEMPLATE'], 'VARIABLES' => $fields['VARIABLES']], true);
 * (systemImport = true, თორემ PHP კოდის ბლოკი არ ვალიდირდება).
 *
 * ნაკადი:
 *   BP 26 "sell flat": თანხის ჩარიცხვის დასტურის შემდეგ
 *     1) UF_CRM_1796377659 ("Sales deal") = დილის საკუთარი ID ($bp26LinkStep ქვემოთ, ჩაემატა 2026-12-14)
 *     2) STAGE_ID = WON
 *     3) იწყებს BP 102-ს
 *   BP 102:
 *     1) PHP კოდი: აქვს თუ არა დილს უკვე After Sales დილი (კატ. 2, UF_CRM_1796377659 = ამ დილის ID) -> ცვლადი hasAS (Y/N)
 *     2) hasAS = N -> დილის ასლი After Sales ვორონკაში (C2:NEW, სათაური იგივე, "(Copy)"-ის გარეშე, 2026-12-14-დან).
 *        ასლს UF_CRM_1796377659 გაყიდული დილიდან გადაყვება, ასე იბმება After Sales დილი გაყიდულზე.
 *        hasAS = Y -> არაფერი: ერთ გაყიდულ დილზე ერთი After Sales დილი (გაყიდვის ხელახლა დადასტურებისას
 *        ადრე მეორე ასლი იქმნებოდა).
 *   BP 109 "deal ID" (კატ. 0 დილის შექმნა / რედაქტირება) იგივე ველს წერს; BP 26-ის საკუთარი WON ცვლილება მას არ რთავს,
 *   ამიტომ ბმა BP 26-შიც იწერება.
 *
 * After Sales -> გაყიდული დილი ბმას იყენებს: local/php_interface/restructuring.php, local/php_interface/owner_change.php.
 */

$guardCode = <<<'PHPCODE'
$rootActivity = $this->GetRootActivity();
$documentId = $rootActivity->GetDocumentId();
$dealId = (int)str_replace('DEAL_', '', $documentId[2]);
$hasAfterSales = 'N';
if ($dealId > 0 && \Bitrix\Main\Loader::includeModule('crm')) {
    $row = \CCrmDeal::GetListEx([], ['CATEGORY_ID' => 2, 'UF_CRM_1796377659' => [(string)$dealId, 'D_' . $dealId], 'CHECK_PERMISSIONS' => 'N'], false, ['nTopCount' => 1], ['ID'])->Fetch();
    if ($row) {
        $hasAfterSales = 'Y';
    }
}
$rootActivity->SetVariable('hasAS', $hasAfterSales);
PHPCODE;

$template = [[
    'Type'       => 'SequentialWorkflowActivity',
    'Name'       => 'Template',
    'Properties' => ['Title' => 'Sequential BP Activity', 'Permission' => []],
    'Activated'  => 'Y',
    'Children'   => [
        [
            'Type'       => 'CodeActivity',
            'Name'       => 'A102_10',
            'Properties' => [
                'ExecuteCode'   => $guardCode,
                'Title'         => 'After Sales დილი უკვე აქვს?',
                'EditorComment' => 'ერთ გაყიდულ დილზე ერთი After Sales დილი: მეორედ დადასტურებისას ასლი აღარ იქმნება',
            ],
            'Activated'  => 'Y',
            'Children'   => [],
        ],
        [
            'Type'       => 'IfElseActivity',
            'Name'       => 'A102_20',
            'Properties' => ['Title' => 'Condition', 'EditorComment' => ''],
            'Activated'  => 'Y',
            'Children'   => [
                [
                    'Type'       => 'IfElseBranchActivity',
                    'Name'       => 'A102_21',
                    'Properties' => [
                        'Title'                     => 'After Sales დილი არ აქვს',
                        'EditorComment'             => '',
                        'propertyvariablecondition' => [['hasAS', '=', 'N', '0']],
                    ],
                    'Activated'  => 'Y',
                    'Children'   => [
                        [
                            'Type'       => 'CrmCopyDealActivity',
                            'Name'       => 'A73705_38490_24588_98931',
                            'Properties' => [
                                'DealTitle'     => '{=Document:TITLE}',
                                'CategoryId'    => 2,
                                'StageId'       => 'C2:NEW',
                                'Responsible'   => [],
                                'CopyTimeline'  => 'N',
                                'Title'         => 'Copy deal',
                                'EditorComment' => '',
                            ],
                            'Activated'  => 'Y',
                            'Children'   => [],
                        ],
                    ],
                ],
                [
                    'Type'       => 'IfElseBranchActivity',
                    'Name'       => 'A102_22',
                    'Properties' => ['Title' => 'უკვე აქვს', 'EditorComment' => '', 'truecondition' => '1'],
                    'Activated'  => 'Y',
                    'Children'   => [],
                ],
            ],
        ],
    ],
]];

$variables = [
    'hasAS' => ['Name' => 'hasAS', 'Description' => 'After Sales დილი უკვე აქვს (Y/N)', 'Type' => 'string', 'Required' => '0', 'Multiple' => '0', 'Options' => '', 'Default' => 'N'],
];

/**
 * BP 26 "sell flat": ნაბიჯი თანხის ჩარიცხვის დასტურის ტოტში, "STAGE_ID = WON"-ის წინ (ჩაემატა 2026-12-14).
 * იგივე ველი და მნიშვნელობა, რასაც BP 109 წერს.
 */
$bp26LinkStep = [
    'Type'       => 'SetFieldActivity',
    'Name'       => 'A26_LINK',
    'Properties' => [
        'FieldValue'          => ['UF_CRM_1796377659' => '{=Document:ID}'],
        'ModifiedBy'          => [],
        'MergeMultipleFields' => 'N',
        'Title'               => 'Sales deal ID (After Sales ბმისთვის)',
        'EditorComment'       => '',
    ],
    'Activated'  => 'Y',
    'Children'   => [],
];

$fields = [
    'DOCUMENT_TYPE' => ['crm', 'CCrmDocumentDeal', 'DEAL'],
    'AUTO_EXECUTE'  => 0,
    'NAME'          => 'copy deal',
    'DESCRIPTION'   => 'After Sales დილის შექმნა გაყიდული დილიდან; იწყებს BP 26 "sell flat" WON-ის შემდეგ. თუ After Sales დილი უკვე აქვს, ახალს არ ქმნის.',
    'TEMPLATE'      => $template,
    'PARAMETERS'    => [],
    'VARIABLES'     => $variables,
    'CONSTANTS'     => [],
    'USER_ID'       => 3,
];

return $fields;
