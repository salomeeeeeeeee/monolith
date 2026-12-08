<?php

/**
 * გადახდების სია (ლისტი 23): გადახდას დილს თუ შეუცვლიან, დილიდან აღებული ველები
 * (პროექტი, კორპუსი, ბინა, სართული, ხელშეკრულება, კლიენტი...) ახალი დილიდან განახლდება.
 * ლოგიკა: bankBogSyncPaymentDeal (crm/deal/bank_integration/helpers.php).
 *
 * დილი შეიძლება შეიცვალოს ფორმიდან (Update), BP-დან ან კოდიდან (SetPropertyValues / SetPropertyValuesEx),
 * ამიტომ სამივე მოვლენაზეა. სინქრონის შემდეგ DEAL = DEAL_ID, განმეორებით აღარაფერს აკეთებს.
 */

const MONOLITH_PAYMENT_SYNC_IBLOCK = 23;

function monolithPaymentDealSync($elementId, $iblockId)
{
    static $running = false;
    if ($running || (int)$iblockId !== MONOLITH_PAYMENT_SYNC_IBLOCK || (int)$elementId <= 0) {
        return;
    }
    $running = true;
    try {
        require_once \Bitrix\Main\Application::getDocumentRoot() . '/crm/deal/bank_integration/helpers.php';
        bankBogSyncPaymentDeal((int)$elementId);
    } catch (\Throwable $e) {
    }
    $running = false;
}

/** OnAfterIBlockElementUpdate */
function monolithPaymentDealSyncOnUpdate($fields)
{
    if (is_array($fields) && (!array_key_exists('RESULT', $fields) || $fields['RESULT'])) {
        monolithPaymentDealSync($fields['ID'] ?? 0, $fields['IBLOCK_ID'] ?? 0);
    }
}

/** OnAfterIBlockElementSetPropertyValues / OnAfterIBlockElementSetPropertyValuesEx */
function monolithPaymentDealSyncOnSetProps($elementId, $iblockId)
{
    monolithPaymentDealSync($elementId, $iblockId);
}

AddEventHandler('iblock', 'OnAfterIBlockElementUpdate', 'monolithPaymentDealSyncOnUpdate');
AddEventHandler('iblock', 'OnAfterIBlockElementSetPropertyValues', 'monolithPaymentDealSyncOnSetProps');
AddEventHandler('iblock', 'OnAfterIBlockElementSetPropertyValuesEx', 'monolithPaymentDealSyncOnSetProps');
