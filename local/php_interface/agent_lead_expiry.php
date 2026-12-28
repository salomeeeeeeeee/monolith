<?php
/**
 * აგენტის ლიდის ვადა (მოთხოვნა 2026-12-28).
 *
 * დილი წყაროთი "სააგენტო/აგენტი", რომელიც შექმნიდან 3 თვის შემდეგ ისევ "Agent Leads" სტადიაზეა (მეორე სტადია,
 * აქ ხვდება აგენტის ფორმის ყველა ლიდი), აგენტის ლიდად აღარ ითვლება:
 *   1. წყარო იცვლება: "აგენტის ვადაგასული დილი" (UC_AGENT_EXPIRED; ქმნის custom/setup/agentLeadExpiry.php);
 *   2. დილის ისტორიაში იწერება სისტემური კომენტარი: როდის შეიქმნა დილი და რატომ შეიცვალა წყარო.
 * სხვა არაფერი იცვლება (სტადია, პასუხისმგებელი, კონტაქტი); BP-ები და რობოტები არ ეშვება.
 *
 * 3 თვე ითვლება დილის შექმნის დროიდან (DATE_CREATE), კალენდარული თვეებით. სტადიიდან გადატანილ დილს
 * (პირველადი კომუნიკაცია და შემდეგ, გაყიდული, წარუმატებელი) წესი არ ეხება.
 *
 * agent: CAgent "monolithAgentLeadExpiryAgent();" საათში ერთხელ. ერთ გაშვებაზე მაქსიმუმ AGENT_LEAD_EXPIRY_BATCH
 * დილი - ტექნიკური ზღვარი, რომ ერთმა გაშვებამ დანარჩენი agent-ები არ დააყოვნოს; დარჩენილი მომდევნო საათს მუშავდება.
 */

const AGENT_LEAD_EXPIRY_SOURCE     = 'UC_HN9W32';         // სააგენტო/აგენტი
const AGENT_LEAD_EXPIRY_NEW_SOURCE = 'UC_AGENT_EXPIRED';  // აგენტის ვადაგასული დილი
const AGENT_LEAD_EXPIRY_STAGE      = 'UC_0WHVSO';         // Agent Leads
const AGENT_LEAD_EXPIRY_MONTHS     = 3;
const AGENT_LEAD_EXPIRY_BATCH      = 200;

/**
 * დრო (timestamp), რომლამდეც შექმნილ დილს ვადა უკვე გაუვიდა: ახლანდელ დროს მინუს 3 კალენდარული თვე.
 * თუ იმ თვეში ასეთი რიცხვი არ არის (მაგ. 31 მაისი -> თებერვალი), აიღება იმ თვის ბოლო დღე.
 */
function agentLeadExpiryCutoff($now = null)
{
    $date = new DateTime();
    $date->setTimestamp($now ?: time());
    $day = (int)$date->format('j');
    $date->setDate((int)$date->format('Y'), (int)$date->format('n') - AGENT_LEAD_EXPIRY_MONTHS, 1);
    $date->setDate((int)$date->format('Y'), (int)$date->format('n'), min($day, (int)$date->format('t')));
    return $date->getTimestamp();
}

/** ვადაგასული დილები, ძველიდან ახლისკენ: [ID, DATE_CREATE, ASSIGNED_BY_ID] */
function agentLeadExpiryDeals($limit = AGENT_LEAD_EXPIRY_BATCH, $now = null)
{
    global $DB;

    $res = $DB->Query(
        "SELECT ID, DATE_CREATE, ASSIGNED_BY_ID FROM b_crm_deal"
        . " WHERE CATEGORY_ID = 0 AND STAGE_ID = '" . AGENT_LEAD_EXPIRY_STAGE . "'"
        . " AND SOURCE_ID = '" . AGENT_LEAD_EXPIRY_SOURCE . "'"
        . " AND DATE_CREATE <= '" . date('Y-m-d H:i:s', agentLeadExpiryCutoff($now)) . "'"
        . " ORDER BY DATE_CREATE, ID"
        . " LIMIT " . max(1, (int)$limit)
    );

    $deals = [];
    while ($row = $res->Fetch()) {
        $deals[] = $row;
    }
    return $deals;
}

/** სტადიის / წყაროს დასახელება კომენტარისთვის (პორტალზე რაც წერია) */
function agentLeadExpiryStatusName($entityId, $statusId)
{
    $list = CCrmStatus::GetStatusList($entityId);
    return isset($list[$statusId]) && $list[$statusId] !== '' ? (string)$list[$statusId] : (string)$statusId;
}

/** სისტემური კომენტარის ტექსტი: როდის შეიქმნა დილი და რატომ შეიცვალა წყარო */
function agentLeadExpiryCommentText($dateCreate, $now = null)
{
    $created = strtotime((string)$dateCreate);
    return "სისტემური კომენტარი:\n"
        . 'დილი შეიქმნა ' . ($created ? date('d.m.Y H:i', $created) : (string)$dateCreate) . '-ზე. '
        . 'შექმნიდან ' . AGENT_LEAD_EXPIRY_MONTHS . ' თვე გავიდა და დილი ისევ "'
        . agentLeadExpiryStatusName('DEAL_STAGE', AGENT_LEAD_EXPIRY_STAGE) . '" სტადიაზეა, ამიტომ '
        . date('d.m.Y H:i', $now ?: time()) . '-ზე წყარო "'
        . agentLeadExpiryStatusName('SOURCE', AGENT_LEAD_EXPIRY_SOURCE) . '" ავტომატურად შეიცვალა და გახდა "'
        . agentLeadExpiryStatusName('SOURCE', AGENT_LEAD_EXPIRY_NEW_SOURCE) . '".';
}

/** ერთი დილი: წყაროს შეცვლა და სისტემური კომენტარი. შეცდომაზე exception. */
function agentLeadExpiryApply(array $deal)
{
    $dealId = (int)$deal['ID'];

    // ველები ცვლადში უნდა იყოს: CCrmDeal::Update მათ reference-ით იღებს
    $fields = ['SOURCE_ID' => AGENT_LEAD_EXPIRY_NEW_SOURCE];
    $crmDeal = new CCrmDeal(false);

    // წყაროს დაცვა (deal_source_lock.php) ამ ცვლილებას არ უნდა აჩერებდეს, ვინც არ უნდა იყოს ავტორიზებული
    $lockExists = class_exists('MonolithDealSourceLock');
    if ($lockExists) {
        MonolithDealSourceLock::$systemChange = true;
    }
    try {
        $updated = $crmDeal->Update($dealId, $fields, true, true, [
            'DISABLE_USER_FIELD_CHECK' => true,
            'CURRENT_USER'             => 1,
        ]);
    } finally {
        if ($lockExists) {
            MonolithDealSourceLock::$systemChange = false;
        }
    }
    if (!$updated) {
        throw new \RuntimeException('source not changed: ' . trim(strip_tags((string)$crmDeal->LAST_ERROR)));
    }

    if (class_exists('\Bitrix\Crm\Timeline\CommentEntry')) {
        \Bitrix\Crm\Timeline\CommentEntry::create([
            'TEXT'      => agentLeadExpiryCommentText($deal['DATE_CREATE']),
            'AUTHOR_ID' => (int)$deal['ASSIGNED_BY_ID'] ?: 1,
            'BINDINGS'  => [['ENTITY_TYPE_ID' => CCrmOwnerType::Deal, 'ENTITY_ID' => $dealId]],
        ]);
    }
}

/**
 * ვადაგასული დილების დამუშავება. აბრუნებს [done => [ID..], failed => [ID => შეცდომა]].
 * თუ ახალი წყარო პორტალზე არ არსებობს, არაფერი იცვლება.
 */
function agentLeadExpiryRun($limit = AGENT_LEAD_EXPIRY_BATCH)
{
    $result = ['done' => [], 'failed' => []];
    if (!CModule::IncludeModule('crm')) {
        return $result;
    }
    $sources = CCrmStatus::GetStatusList('SOURCE');
    if (!isset($sources[AGENT_LEAD_EXPIRY_NEW_SOURCE])) {
        return $result;
    }

    foreach (agentLeadExpiryDeals($limit) as $deal) {
        try {
            agentLeadExpiryApply($deal);
            $result['done'][] = (int)$deal['ID'];
        } catch (\Throwable $e) {
            // ერთი დილის შეცდომამ დანარჩენი არ უნდა შეაჩეროს; მიზეზი იწერება exceptions.log-ში
            $result['failed'][(int)$deal['ID']] = $e->getMessage();
            \Bitrix\Main\Application::getInstance()->getExceptionHandler()->writeToLog(
                new \Bitrix\Main\SystemException('monolithAgentLeadExpiryAgent: deal ' . (int)$deal['ID'], 0, '', 0, $e)
            );
        }
    }
    return $result;
}

/** agent: CAgent "monolithAgentLeadExpiryAgent();" (საათში ერთხელ) */
function monolithAgentLeadExpiryAgent()
{
    try {
        agentLeadExpiryRun();
    } catch (\Throwable $e) {
        \Bitrix\Main\Application::getInstance()->getExceptionHandler()->writeToLog($e);
    }
    return 'monolithAgentLeadExpiryAgent();';
}
