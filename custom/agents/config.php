<?php
/**
 * აგენტების მოდული (/custom/agents/) - marketplace აპლიკაცია #1 "Agents Module"
 * (/local/localApps/agents-module/) ჩვეულებრივ გვერდად, აპლიკაციის გარეშე.
 *
 * წვდომა: ადმინები + მომხმარებლების ჯგუფი "აგენტების მოდული" (STRING_ID AGENTS_MODULE, ID 28),
 * რომელიც ინტერფეისიდან იმართება - ახალი თანამშრომლის დასამატებლად კოდი არ იცვლება.
 * მენიუს ბმული არ არსებობს, გვერდი პირდაპირ /custom/agents/-ით იხსნება.
 * REST მოთხოვნები api.php-ით მიდის. webhook ბრაუზერში აღარ ჩანს და ინახება credentials.php-ში,
 * რომელიც git-ში არ არის (რეპო საჯაროა). ნიმუში: credentials.example.php
 */

const AGENTS_MODULE_GROUP_CODE = 'AGENTS_MODULE';

function agentsModuleCanAccess()
{
    global $USER;
    if (!is_object($USER) || !$USER->IsAuthorized()) {
        return false;
    }
    if ($USER->IsAdmin()) {
        return true;
    }
    // წევრობა ბაზიდან და არა სესიიდან: ჯგუფში დამატება/ამოღება მაშინვე მოქმედებს, ხელახლა შესვლის გარეშე.
    // ჯგუფი თუ არ არსებობს ან გამორთულია - მხოლოდ ადმინები.
    $now = new \Bitrix\Main\Type\DateTime();
    return (bool)\Bitrix\Main\UserGroupTable::getList([
        'select' => ['USER_ID'],
        'filter' => [
            '=USER_ID' => (int)$USER->GetID(),
            '=GROUP.STRING_ID' => AGENTS_MODULE_GROUP_CODE,
            '=GROUP.ACTIVE' => 'Y',
            ['LOGIC' => 'OR', '=DATE_ACTIVE_FROM' => null, '<=DATE_ACTIVE_FROM' => $now],
            ['LOGIC' => 'OR', '=DATE_ACTIVE_TO' => null, '>=DATE_ACTIVE_TO' => $now],
        ],
        'limit' => 1,
    ])->fetch();
}

/** incoming webhook-ის URL ბოლო "/"-ით; ცარიელი სტრიქონი, თუ credentials.php არ არის. */
function agentsModuleWebhookUrl()
{
    $file = __DIR__ . '/credentials.php';
    if (!is_file($file)) {
        return '';
    }
    $credentials = include $file;
    $url = is_array($credentials) ? trim((string)($credentials['webhookUrl'] ?? '')) : '';
    return $url === '' ? '' : rtrim($url, '/') . '/';
}
