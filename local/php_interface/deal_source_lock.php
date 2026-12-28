<?php
/**
 * დილის წყარო (SOURCE_ID) - ორი შეზღუდვა, ორივე მხოლოდ არა-ადმინზე (ადმინი = ჯგუფი 1):
 *
 *  1. წყარო "სააგენტო/აგენტი" (UC_HN9W32) ხელით ვერ აირჩევა - არც ახალ დილზე, არც არსებულზე.
 *     ეს წყარო აგენტის ფორმიდან ჩაიწერება (rest/public/addAgentLead.php).
 *  2. ავტომატურად შექმნილი დილის წყარო არ იცვლება. ასეთ დილს შექმნისას ORIGINATOR_ID = 'monolith_auto'
 *     ეწერება: აგენტის ფორმა, საიტი (addSiteLead.php), Dailo (addLead.php). ნიშანი 2026-12-18-დან იწერება,
 *     ძველ დილებს არ აქვს და მათი წყარო ისევ იცვლება.
 *
 * არ ეხება: ადმინს; BP-ებს და რობოტებს (მაგ. After Sales-ის ასლი წყაროს თან გადაიტანს); ავტორიზაციის
 * გარეშე გაშვებულ კოდს (agent / cron); ავტომატური ლიდების სკრიპტებს (MONOLITH_AUTO_DEAL_SOURCE);
 * სისტემის საკუთარ ცვლილებას ($systemChange, მაგ. აგენტის ლიდის ვადის გასვლა - agent_lead_expiry.php).
 *
 * წყარო ბევრი ადგილიდან იცვლება (ბარათი, კანბანი, სია, REST) - ყველა გადის OnBeforeCrmDealAdd /
 * OnBeforeCrmDealUpdate-ზე, ამიტომ დაცვა აქაა. ბარათის ჩამოსაშლელ სიაში იგივე შეზღუდვა
 * crm.entity.editor-ის template-შია.
 */

use Bitrix\Crm\DealTable;
use Bitrix\Main\Loader;

class MonolithDealSourceLock
{
    const AGENT_SOURCE_ID    = 'UC_HN9W32';
    const AUTO_ORIGINATOR_ID = 'monolith_auto';

    const MESSAGE_AGENT = 'წყაროს "სააგენტო/აგენტი" ხელით ვერ აირჩევთ - ის აგენტის ფორმიდან ჩაიწერება. შეცვლა შეუძლია მხოლოდ ადმინისტრატორს.';
    const MESSAGE_AUTO  = 'ავტომატურად შექმნილი დილის წყაროს ვერ შეცვლით. შეცვლა შეუძლია მხოლოდ ადმინისტრატორს.';

    /** true, სანამ სისტემა თვითონ ცვლის წყაროს (კოდი რთავს ცვლილების წინ და თიშავს მის შემდეგ) */
    public static $systemChange = false;

    public static function onBeforeDealAdd(&$fields)
    {
        try {
            if (!array_key_exists('SOURCE_ID', $fields) || self::isExempt()) {
                return true;
            }
            return self::apply($fields, self::denyReason('', '', (string)$fields['SOURCE_ID']));
        } catch (\Throwable $e) {
            // შემოწმების შეცდომამ დილის შენახვა არ უნდა შეაჩეროს
            return true;
        }
    }

    public static function onBeforeDealUpdate(&$fields)
    {
        try {
            $dealId = (int)($fields['ID'] ?? 0);
            if ($dealId <= 0 || !array_key_exists('SOURCE_ID', $fields) || self::isExempt()
                || !Loader::includeModule('crm')) {
                return true;
            }

            $row = DealTable::getList([
                'select' => ['SOURCE_ID', 'ORIGINATOR_ID'],
                'filter' => ['=ID' => $dealId],
            ])->fetch();
            if (!$row) {
                return true;
            }

            return self::apply($fields, self::denyReason(
                (string)$row['SOURCE_ID'],
                (string)$row['ORIGINATOR_ID'],
                (string)$fields['SOURCE_ID']
            ));
        } catch (\Throwable $e) {
            return true;
        }
    }

    /** აკრძალვის ტექსტი; '' = ცვლილება დაშვებულია */
    public static function denyReason($currentSource, $originatorId, $newSource)
    {
        if ((string)$newSource === (string)$currentSource) {
            return '';
        }
        if ((string)$originatorId === self::AUTO_ORIGINATOR_ID) {
            return self::MESSAGE_AUTO;
        }
        if ((string)$newSource === self::AGENT_SOURCE_ID) {
            return self::MESSAGE_AGENT;
        }
        return '';
    }

    /** ავტომატურად შექმნილი დილი (ORIGINATOR_ID-ით) - ბარათის template-ისთვის */
    public static function isAutoDeal($dealId)
    {
        $dealId = (int)$dealId;
        if ($dealId <= 0 || !Loader::includeModule('crm')) {
            return false;
        }
        $row = DealTable::getList([
            'select' => ['ORIGINATOR_ID'],
            'filter' => ['=ID' => $dealId],
        ])->fetch();
        return (string)($row['ORIGINATOR_ID'] ?? '') === self::AUTO_ORIGINATOR_ID;
    }

    public static function isExempt()
    {
        global $USER;
        if (self::$systemChange || defined('MONOLITH_AUTO_DEAL_SOURCE')) {
            return true;
        }
        if (!is_object($USER) || !$USER->IsAuthorized() || $USER->IsAdmin()) {
            return true;
        }
        return self::isBizprocRun();
    }

    private static function apply(&$fields, $message)
    {
        if ($message === '') {
            return true;
        }
        $fields['RESULT_MESSAGE'] = $message;
        return false;
    }

    /** BP ან რობოტი: გამოძახებების სტეკში bizproc-ის კოდია (runtime, activity, PHP-კოდის ბლოკი) */
    private static function isBizprocRun()
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $file = str_replace('\\', '/', (string)($frame['file'] ?? ''));
            $class = (string)($frame['class'] ?? '');
            if (strpos($file, '/modules/bizproc/') !== false
                || strpos($file, '/activities/') !== false
                || strpos($class, 'CBP') === 0
                || stripos($class, 'Bizproc\\') !== false) {
                return true;
            }
        }
        return false;
    }
}

AddEventHandler('crm', 'OnBeforeCrmDealAdd', [MonolithDealSourceLock::class, 'onBeforeDealAdd']);
AddEventHandler('crm', 'OnBeforeCrmDealUpdate', [MonolithDealSourceLock::class, 'onBeforeDealUpdate']);
