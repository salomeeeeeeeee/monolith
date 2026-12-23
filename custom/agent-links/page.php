<?php
/**
 * აგენტის პირადი ლინკი: ამ ფაილს custom/agent-landing/index.php იძახებს, როცა მისამართში ?k=<გასაღები> წერია.
 * ამოწმებს ლინკს და შესვლას (lib.php, agentLinksPage) და ავსებს $agentLink-ს; თუ ბრაუზერი შესული არ არის,
 * პაროლის ფანჯარას აჩვენებს და ფორმა არ იხატება.
 */
if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}

define('STOP_STATISTICS', true);
define('NO_KEEP_STATISTIC', 'Y');
define('NO_AGENT_STATISTIC', 'Y');
define('NO_AGENT_CHECK', true);
define('DisableEventsCheck', true);
define('NOT_CHECK_PERMISSIONS', true);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');
require_once __DIR__ . '/lib.php';

$agentLink = agentLinksPage(is_string($_GET['k'] ?? null) ? $_GET['k'] : '');
