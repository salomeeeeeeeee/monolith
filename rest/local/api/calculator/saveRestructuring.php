<?php
/**
 * კალკულატორი, რესტრუქტურიზაციის რეჟიმი (/custom/calculator/?dealid=..&restruct=Y): „გაგზავნა".
 * ჩანაწერი სია 21-ში + დასტურის BP; ლოგიკა: local/php_interface/restructuring.php (Restructuring::saveFromCalculator).
 */
ob_start();
require_once($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');

global $USER;

$send = function (array $result) {
	while (ob_get_level() > 0)
	{
		ob_end_clean();
	}
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode($result, JSON_UNESCAPED_UNICODE);
	exit;
};

if (!is_object($USER) || !$USER->IsAuthorized())
{
	$send(['status' => 400, 'TEXT' => 'ავტორიზაცია საჭიროა.']);
}

$json = [];
try
{
	$json = \Bitrix\Main\Web\Json::decode(\Bitrix\Main\HttpRequest::getInput());
}
catch (\Throwable $e)
{
	$json = [];
}

if (!is_array($json) || ($json['sessid'] ?? '') !== bitrix_sessid())
{
	$send(['status' => 400, 'TEXT' => 'სესია ამოიწურა - განაახლეთ გვერდი.']);
}
if (!class_exists('Restructuring') || !CModule::IncludeModule('crm') || !CModule::IncludeModule('iblock'))
{
	$send(['status' => 400, 'TEXT' => 'რესტრუქტურიზაციის მოდული არ არის ჩართული.']);
}
session_write_close();

try
{
	$result = Restructuring::saveFromCalculator($json, (int)$USER->GetID());
}
catch (\Throwable $e)
{
	Restructuring::log('saveRestructuring error: ' . $e->getMessage());
	$result = ['status' => 400, 'TEXT' => 'შეცდომა: ' . $e->getMessage()];
}

$send($result);
