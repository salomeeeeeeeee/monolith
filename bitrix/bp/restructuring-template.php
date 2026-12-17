<?php
/**
 * BP "რესტრუქტურიზაციის დადასტურება" - შაბლონის სტრუქტურა, როგორც პორტალზე შეიქმნა (2026-12-14).
 * დოკუმენტი: სია 21 (კალკულატორის გრაფიკები). შაბლონის ID ინახება option-ში crm/restructuring_bp_template.
 * ტემპლეიტი DB-ში ცხოვრობს; ეს ფაილი დოკუმენტაციაა და ხელახლა შესაქმნელად php_command_line-ში:
 *   $fields = include '.../restructuring-template.php';
 *   $id = CBPWorkflowTemplateLoader::Add($fields, true);  // systemImport, თორემ "PHP კოდი" ბლოკი არ ვალიდირდება
 *   COption::SetOptionString('crm', 'restructuring_bp_template', $id);
 *
 * ნაკადი (ორი ეტაპი): კალკულატორი (/custom/calculator/?dealid=..&restruct=Y) -> rest/local/api/calculator/saveRestructuring.php
 *   I. „კალკულაციის შენახვა" -> Restructuring::saveCalculation (სია 21, DASTURI „შენახული კალკულაცია", BP არ ეშვება);
 *   II. ხელმოწერილი დოკუმენტები + „დასადასტურებლად გაგზავნა" -> Restructuring::saveFromCalculator (ჩანაწერი სია 21-ში
 *       დოკუმენტებით, DASTURI „დასადასტურებელი") -> BP (პარამეტრები ქვემოთ; requestInfo-ში დოკუმენტების ბმულებიც არის)
 *   1) დასტური: ნუკი (user 9) ან ადმინი (user 1, user 3) - რომელიმე ერთის დასტური საკმარისია (ApproveType any)
 *   2) ორივე შტოში ჯერ ცვლადები decisionUser / decisionComment (LastApprover / LastApproverComment),
 *      მერე "PHP კოდი": Restructuring::bpDecision($this, true|false)
 *      დასტური -> ახალი გრაფიკი სია 22-ში (+ დილის ფასი, თუ იცვლება), DASTURI „დადასტურებული";
 *      უარყოფა -> DASTURI „უარყოფილი"
 *   3) შედეგი (ცვლადი decisionResult) შეტყობინებით მიდის გამგზავნთან
 * timeline კომენტარებს დილებზე კოდი წერს (local/php_interface/restructuring.php).
 */

$code = static function ($approved) {
    return "if (!class_exists('Restructuring'))\n{\n\trequire_once \$_SERVER['DOCUMENT_ROOT'] . '/local/php_interface/restructuring.php';\n}\n"
        . 'Restructuring::bpDecision($this, ' . ($approved ? 'true' : 'false') . ');';
};

$branch = static function ($prefix, $approved) use ($code) {
    return [
        'Type'       => 'SequenceActivity',
        'Name'       => $prefix . '0',
        'Properties' => ['Title' => 'Sequence of actions'],
        'Activated'  => 'Y',
        'Children'   => [
            [
                'Type'       => 'SetVariableActivity',
                'Name'       => $prefix . '1',
                'Properties' => [
                    'VariableValue' => [
                        'decisionUser'    => '{=RestructApprove:LastApprover}',
                        'decisionComment' => '{=RestructApprove:LastApproverComment}',
                    ],
                    'Title' => 'ცვლადები: დამდასტურებელი და კომენტარი',
                ],
                'Activated'  => 'Y',
            ],
            [
                'Type'       => 'CodeActivity',
                'Name'       => $prefix . '2',
                'Properties' => [
                    'ExecuteCode' => $code($approved),
                    'Title'       => $approved ? 'ახალი გრაფიკის ჩაწერა' : 'უარყოფის ჩაწერა',
                ],
                'Activated'  => 'Y',
            ],
            [
                'Type'       => 'IMNotifyActivity',
                'Name'       => $prefix . '3',
                'Properties' => [
                    'MessageSite'     => '{=Variable:decisionResult}',
                    'MessageOut'      => '',
                    'MessageType'     => 4,
                    'MessageUserFrom' => ['user_1'],
                    'MessageUserTo'   => ['{=Template:TargetUser}'],
                    'Title'           => 'შეტყობინება ავტორს',
                ],
                'Activated'  => 'Y',
            ],
        ],
    ];
};

$template = [[
    'Type'       => 'SequentialWorkflowActivity',
    'Name'       => 'Template',
    'Properties' => ['Title' => 'რესტრუქტურიზაციის დადასტურება', 'Permission' => []],
    'Activated'  => 'Y',
    'Children'   => [
        [
            'Type'       => 'ApproveActivity',
            'Name'       => 'RestructApprove',
            'Properties' => [
                'ApproveType'         => 'any',
                'OverdueDate'         => '',
                'ApproveMinPercent'   => 50,
                'ApproveWaitForAll'   => 'N',
                'Name'                => 'გთხოვთ დაადასტუროთ რესტრუქტურიზაცია - დილი #{=Template:dealId}',
                'Description'         => "{=Template:requestInfo}\n\nგრაფიკი: {=Template:graphLink}\nდილი: {=Template:dealLink}",
                'Parameters'          => '',
                'StatusMessage'       => 'Participated #PERCENT#% (#VOTED# of #TOTAL#)',
                'SetStatusMessage'    => 'Y',
                'TimeoutDuration'     => '',
                'TimeoutDurationType' => 's',
                'TaskButton1Message'  => 'დასტური',
                'TaskButton2Message'  => 'უარყოფა',
                'CommentLabelMessage' => 'კომენტარი',
                'ShowComment'         => 'Y',
                'CommentRequired'     => 'N',
                'AccessControl'       => 'N',
                'DelegationType'      => 0,
                'Users'               => ['user_9', 'user_1', 'user_3'],
                'Title'               => 'რესტრუქტურიზაციის დასტური',
            ],
            'Activated'  => 'Y',
            'Children'   => [
                $branch('RestructYes', true),
                $branch('RestructNo', false),
            ],
        ],
    ],
]];

$str = static function ($name) {
    return ['Name' => $name, 'Description' => '', 'Type' => 'string', 'Required' => '0', 'Multiple' => '0', 'Options' => '', 'Default' => ''];
};
$text = static function ($name) {
    return ['Name' => $name, 'Description' => '', 'Type' => 'text', 'Required' => '0', 'Multiple' => '0', 'Options' => '', 'Default' => ''];
};

$parameters = [
    'TargetUser'  => ['Name' => 'გამგზავნი', 'Description' => '', 'Type' => 'user', 'Required' => '0', 'Multiple' => '0', 'Options' => '', 'Default' => ''],
    'dealId'      => $str('გაყიდული დილის ID'),
    'graphLink'   => $str('გრაფიკის ბმული'),
    'dealLink'    => $str('დილის ბმული'),
    'requestInfo' => $text('აღწერა'),
];

$variables = [
    'decisionUser'    => $str('დამდასტურებელი'),
    'decisionComment' => $text('დასტურის კომენტარი'),
    'decisionResult'  => $text('შედეგი'),
];

return [
    'DOCUMENT_TYPE' => ['lists', 'Bitrix\Lists\BizprocDocumentLists', 'iblock_21'],
    'AUTO_EXECUTE'  => 0,
    'NAME'          => 'რესტრუქტურიზაციის დადასტურება',
    'DESCRIPTION'   => 'გრაფიკის რესტრუქტურიზაცია კალკულატორით (After Sales დილიდან); ადასტურებს ნუკი (user 9) ან ადმინი (user 1, user 3), ერთის დასტური საკმარისია. იწყებს rest/local/api/calculator/saveRestructuring.php',
    'TEMPLATE'      => $template,
    'PARAMETERS'    => $parameters,
    'VARIABLES'     => $variables,
    'CONSTANTS'     => [],
    'USER_ID'       => 1,
];
