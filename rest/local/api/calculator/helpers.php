<?php
if (!defined('B_PROLOG_INCLUDED')) {
    require_once($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');
}

CModule::IncludeModule('iblock');
CModule::IncludeModule('crm');

if (!function_exists('calcGetCIBlockElementsByFilter')) {
    function calcGetCIBlockElementsByFilter($arFilter, $arSelect = ['ID', 'IBLOCK_ID', 'NAME', 'DATE_ACTIVE_FROM', 'PROPERTY_*'], $arSort = ['ID' => 'ASC'], $count = 9999)
    {
        $arElements = [];
        $seen = [];
        $res = CIBlockElement::GetList($arSort, $arFilter, false, ['nPageSize' => $count], $arSelect);
        while ($ob = $res->GetNextElement()) {
            $arFields = $ob->GetFields();
            // Multiple ველებზე GetList ერთ ელემენტს რამდენჯერმე აბრუნებს — ID-ით ვფილტრავთ
            $id = $arFields['ID'] ?? null;
            if ($id !== null) {
                if (isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
            }
            $arProps = $ob->GetProperties();
            $row = [];
            foreach ($arFields as $key => $val) {
                $row[$key] = $val;
            }
            foreach ($arProps as $key => $prop) {
                $code = !empty($prop['CODE']) ? $prop['CODE'] : $key;
                $row[$code] = $prop['VALUE'];
            }
            $arElements[] = $row;
        }
        return $arElements;
    }
}

if (!function_exists('calcGetElementByID')) {
    function calcGetElementByID($ID)
    {
        if (!$ID || !is_numeric($ID)) {
            return null;
        }
        $res = CIBlockElement::GetList([], ['ID' => $ID], false, ['nPageSize' => 1], ['ID', 'IBLOCK_ID', 'NAME', 'PROPERTY_*']);
        if ($ob = $res->GetNextElement()) {
            $arFields = $ob->GetFields();
            $arProps = $ob->GetProperties();
            $row = [];
            foreach ($arFields as $key => $val) {
                $row[$key] = $val;
            }
            foreach ($arProps as $key => $prop) {
                $code = !empty($prop['CODE']) ? $prop['CODE'] : $key;
                $row[$code] = $prop['VALUE'];
            }
            return $row;
        }
        return null;
    }
}

if (!function_exists('calcAddCIBlockElement')) {
    function calcAddCIBlockElement($arForAdd, $arProps = [])
    {
        $el = new CIBlockElement();
        $arForAdd['PROPERTY_VALUES'] = $arProps;
        if ($id = $el->Add($arForAdd)) {
            return $id;
        }
        return 'Error: ' . $el->LAST_ERROR;
    }
}

if (!function_exists('calcGetDealInfoByID')) {
    function calcGetDealInfoByID($dealID)
    {
        $res = CCrmDeal::GetList(['ID' => 'ASC'], ['ID' => $dealID], []);
        if ($arDeal = $res->Fetch()) {
            return $arDeal;
        }
        return false;
    }
}

if (!function_exists('calcGetProductDataByID')) {
    function calcGetProductDataByID($ID)
    {
        if (!is_numeric($ID)) {
            return [];
        }
        $arElements = [];
        $res = CIBlockElement::GetList([], ['ID' => $ID], false, ['nPageSize' => 1], ['ID', 'IBLOCK_ID', 'NAME', 'PROPERTY_*']);
        while ($ob = $res->GetNextElement()) {
            $arFields = $ob->GetFields();
            $arProps = $ob->GetProperties();
            $row = [];
            foreach ($arFields as $key => $val) {
                $row[$key] = $val;
            }
            foreach ($arProps as $key => $prop) {
                $row[$key] = $prop['VALUE'];
            }
            $price = CPrice::GetBasePrice($row['ID']);
            $row['PRICE'] = isset($price['PRICE']) ? round($price['PRICE'], 2) : 0;
            $row['Number'] = $row['__6KWOWZ'] ?? '';
            $row['FLOOR'] = $row['_FTRIDL'] ?? '';
            $row['TOTAL_AREA'] = is_numeric($row['__173JA5'] ?? null) ? floatval($row['__173JA5']) : 1;
            $row['PROJECT'] = $row['__VO9RG4'] ?? '';
            $row['BUILDING'] = $row['_L24CUB'] ?? '';
            $row['PRODUCT_TYPE'] = $row['__X1GCRZ'] ?? '';
            $row['KVM_PRICE'] = $row['TOTAL_AREA'] > 0 ? round($row['PRICE'] / $row['TOTAL_AREA'], 2) : $row['PRICE'];
            $arElements[] = $row;
        }
        return $arElements;
    }
}

if (!function_exists('calcValidateDate')) {
    function calcValidateDate($date, $format = 'd/m/Y')
    {
        $d = DateTime::createFromFormat($format, $date);
        return $d && $d->format($format) === $date;
    }
}

if (!function_exists('calcDateCompare')) {
    function calcDateCompare($date1, $date2)
    {
        if (!$date1 || !$date2) {
            return false;
        }
        $start = DateTime::createFromFormat('d/m/Y', $date1);
        $end = DateTime::createFromFormat('d/m/Y', $date2);
        return $start < $end;
    }
}

if (!function_exists('calcMonthsBetweenDates')) {
    function calcMonthsBetweenDates($date1, $date2)
    {
        $dateTime1 = DateTime::createFromFormat('d/m/Y', $date1);
        $dateTime2 = DateTime::createFromFormat('d/m/Y', $date2);
        $interval = $dateTime1->diff($dateTime2);
        return $interval->format('%m') + 12 * $interval->format('%y');
    }
}

if (!function_exists('calcDateAddMonths')) {
    function calcDateAddMonths($date, $month)
    {
        $dateTime = DateTime::createFromFormat('d/m/Y', $date);
        $dateTime->modify('+' . intval($month) . ' months');
        return $dateTime->format('d/m/Y');
    }
}

if (!function_exists('calcStartDatesMonthsFirstDate')) {
    function calcStartDatesMonthsFirstDate($date)
    {
        $arrDate = explode('/', $date);
        return '01/' . $arrDate[1] . '/' . $arrDate[2];
    }
}

if (!function_exists('calcGetPaymentDay')) {
    function calcGetPaymentDay($date)
    {
        $arrDate = explode('/', $date);
        return $arrDate[0];
    }
}

if (!function_exists('calcGetPaymentDate')) {
    function calcGetPaymentDate($date, $day)
    {
        $dateObj = DateTime::createFromFormat('d/m/Y', $date);
        $lastDay = $dateObj->format('t');
        if (intval($lastDay) < intval($day)) {
            return $lastDay . '/' . $dateObj->format('m') . '/' . $dateObj->format('Y');
        }
        return $day . '/' . $dateObj->format('m') . '/' . $dateObj->format('Y');
    }
}

if (!function_exists('calcGetNbgRate')) {
    function calcGetNbgRate($date = null)
    {
        $date = $date ?: date('Y-m-d');
        $url = "https://nbg.gov.ge/gw/api/ct/monetarypolicy/currencies?Currencies=USD&date={$date}";
        $response = @file_get_contents($url);
        if (!$response) {
            return 0;
        }
        $data = json_decode($response);
        return $data[0]->currencies[0]->rate ?? 0;
    }
}

if (!function_exists('calcDateToNumber')) {
    function calcDateToNumber($date)
    {
        $dateARR = explode('/', $date);
        if (count($dateARR) !== 3) {
            return 0;
        }
        return intval($dateARR[2] . $dateARR[1] . $dateARR[0]);
    }
}

if (!function_exists('calcFormatBitrixDate')) {
    function calcFormatBitrixDate($value)
    {
        if (!$value) {
            return '';
        }
        if (is_array($value)) {
            $value = $value[0] ?? '';
        }
        if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})/', $value, $m)) {
            return $m[1] . '/' . $m[2] . '/' . $m[3];
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m)) {
            return $m[3] . '/' . $m[2] . '/' . $m[1];
        }
        return $value;
    }
}

if (!function_exists('calcParseMonthsFromName')) {
    function calcParseMonthsFromName($name)
    {
        if (preg_match('/(\d+)\s*თვე/u', $name, $m)) {
            return intval($m[1]);
        }
        return null;
    }
}

if (!function_exists('calcGetMonthAmount')) {
    // გადასანაწილებელი თვეების რაოდენობა (ლისტი 20 — MONTH_AMOUNT).
    // შევსებული ველი END_DATE-ზე უპირატესია. არაა შევსებული → null (ძველი ლოგიკა).
    function calcGetMonthAmount($element, $codes = ['MONTH_AMOUNT', 'MONTHS_AMOUNT', 'MONTH_COUNT', 'TVEEBIS_RAODENOBA'])
    {
        foreach ($codes as $code) {
            if (!isset($element[$code])) {
                continue;
            }
            $value = calcParseNumberLoose($element[$code]);
            if ($value !== null && $value > 0) {
                return intval(round($value));
            }
        }
        return null;
    }
}

if (!function_exists('calcNormalizeText')) {
    function calcNormalizeText($value)
    {
        $value = is_array($value) ? ($value[0] ?? '') : (string)$value;
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)));
    }
}

if (!function_exists('calcNormalizeProjectName')) {
    function calcNormalizeProjectName($name)
    {
        return calcNormalizeText($name);
    }
}

if (!function_exists('calcResolveEnumText')) {
    function calcResolveEnumText($enumId)
    {
        static $cache = [];
        $enumId = (int)$enumId;
        if (isset($cache[$enumId])) {
            return $cache[$enumId];
        }
        $enum = CIBlockPropertyEnum::GetByID($enumId);
        $cache[$enumId] = ($enum && isset($enum['VALUE'])) ? trim((string)$enum['VALUE']) : (string)$enumId;
        return $cache[$enumId];
    }
}

if (!function_exists('calcGetListValues')) {
    // List ტიპის ველი — ერთიც და მრავალარჩევანიც, ყოველთვის მასივად ბრუნდება
    function calcGetListValues($element, $codes)
    {
        if (!is_array($codes)) {
            $codes = [$codes];
        }
        foreach ($codes as $code) {
            if (!isset($element[$code])) {
                continue;
            }
            $raw = $element[$code];
            $items = [];
            if (is_array($raw) && !isset($raw['TEXT']) && !isset($raw['VALUE'])) {
                foreach ($raw as $one) {
                    $items[] = calcGetIblockPropText($one);
                }
            } else {
                $items[] = calcGetIblockPropText($raw);
            }
            $items = array_values(array_filter(array_map('trim', $items), function ($v) {
                return $v !== '';
            }));
            // ზოგ კონფიგურაციაში List ველი enum ID-ს აბრუნებს ტექსტის ნაცვლად
            foreach ($items as $i => $item) {
                if (ctype_digit($item)) {
                    $items[$i] = calcResolveEnumText($item);
                }
            }
            if ($items) {
                return $items;
            }
        }
        return [];
    }
}

if (!function_exists('calcListMatches')) {
    // ცარიელი სია = შეზღუდვა არ არის, ყველაფერზე ვრცელდება.
    // შედარება რეგისტრის გარეშე, ორივე მხრიდან ქვესტრიქონით
    // ("ავტოსადგომი" ⊃ "შიდა ავტოსადგომი", "ბინა" ⊃ "ბინა (2 საძ.)").
    function calcListMatches($listValues, $target)
    {
        if (empty($listValues)) {
            return true;
        }
        $b = calcNormalizeText($target);
        if ($b === '') {
            return true;
        }
        foreach ($listValues as $value) {
            $a = calcNormalizeText($value);
            if ($a === '') {
                continue;
            }
            if ($a === $b || mb_strpos($a, $b) !== false || mb_strpos($b, $a) !== false) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('calcProjectMatches')) {
    function calcProjectMatches($elementProject, $dealProject)
    {
        $a = calcNormalizeProjectName($elementProject);
        $b = calcNormalizeProjectName($dealProject);
        if ($b === '') {
            return true;
        }
        if ($a === '') {
            return false;
        }
        return $a === $b || mb_strpos($a, $b) !== false || mb_strpos($b, $a) !== false;
    }
}

if (!function_exists('calcIsActiveCondition')) {
    function calcIsActiveCondition($active)
    {
        if (is_array($active)) {
            $active = $active[0] ?? '';
        }
        $active = trim((string)$active);
        if ($active === '') {
            return true;
        }
        $inactive = ['არა', 'no', 'n', '0', 'false', 'inactive', 'არააქტიური'];
        return !in_array(mb_strtolower($active), $inactive, true);
    }
}

if (!function_exists('calcCanonicalProject')) {
    // ლისტ 20-ში ნიუ დეპო ძველი სახელითაა, დილებსა და პროდუქტებზე კი "New Depo"
    function calcCanonicalProject($name)
    {
        $aliases = ['მონოლით ნიუ დეპო' => 'New Depo'];
        $text = is_array($name) ? (string)($name[0] ?? '') : (string)$name;
        foreach ($aliases as $from => $to) {
            if (calcNormalizeText($text) === calcNormalizeText($from)) {
                return $to;
            }
        }
        return $text;
    }
}

if (!function_exists('calcGetInstallmentConditions')) {
    function calcGetInstallmentConditions($projectName, $iblockId = 20, $productType = '')
    {
        $projectName = calcCanonicalProject($projectName);
        $all = calcGetCIBlockElementsByFilter(['IBLOCK_ID' => $iblockId]);
        $matched = [];
        foreach ($all as $element) {
            if (!calcIsActiveCondition($element['ACTIVE'] ?? '')) {
                continue;
            }
            // PROJECT_LIST (List) უპირატესია; ძველი PROJECT (String) fallback-ად რჩება
            $projects = array_map('calcCanonicalProject', calcGetListValues($element, ['PROJECT_LIST']));
            if ($projects) {
                if (!calcListMatches($projects, $projectName)) {
                    continue;
                }
            } elseif (!calcProjectMatches(calcCanonicalProject($element['PROJECT'] ?? ''), $projectName)) {
                continue;
            }
            // FART_TYPE_LIST — ცარიელი ნიშნავს ყველა ფართის ტიპს
            if (!calcListMatches(calcGetListValues($element, ['FART_TYPE_LIST']), $productType)) {
                continue;
            }
            $matched[] = $element;
        }
        return $matched;
    }
}

if (!function_exists('calcProductPlanPriceMap')) {
    // პროექტები, სადაც გეგმის ფასი პროდუქტის ველშია; გეგმა ლისტი 20-ის პირობის სახელით ემთხვევა
    function calcProductPlanPriceMap()
    {
        return [
            'New Depo' => [
                ['names' => ['ერთიანი'],              'full' => '__3OT6VA',       'sqm' => '__TTJCKI'],
                ['names' => ['0/20/80'],              'full' => '_02080__AEC240', 'sqm' => '_02080__1D1HZL'],
                ['names' => ['10/20/70', '10/30/60'], 'full' => '_60__WZXWF3',    'sqm' => '_60__Q44IB7', 'allowed' => 'PROP_60__RHMZW7'],
            ],
            // დიღომი: პირობები "50%-ზე მეტი" / "50%-ზე ნაკლები" + ერთიანი გადახდა.
            // advanceRange: პირველადი/ბოლო % ხელით შეჰყავთ, პირველადი ამ ზღვარში უნდა იყოს
            'Dighomi' => [
                ['names' => ['ერთიანი'], 'full' => '__2CQSID',        'sqm' => '__8JJ6AD'],
                ['names' => ['ნაკლები'], 'full' => 'PROP_50__9DQ1FA', 'sqm' => 'PROP_50__L423NO',
                    'advanceRange' => ['min' => 10, 'max' => 50, 'maxExclusive' => true]],
                ['names' => ['მეტი'],    'full' => 'PROP_50__SKI4RB', 'sqm' => 'PROP_50__IZHFLR',
                    'advanceRange' => ['min' => 50, 'max' => 100, 'maxExclusive' => false]],
            ],
        ];
    }
}

if (!function_exists('calcMatchProductPlan')) {
    // პირველი გეგმა, რომლის სახელიც პირობის სახელში გვხვდება; არ არის → null
    function calcMatchProductPlan($planName, $project)
    {
        $map = calcProductPlanPriceMap();
        foreach ($map[$project] ?? [] as $plan) {
            foreach ($plan['names'] as $name) {
                if (mb_strpos((string)$planName, $name) !== false) {
                    return $plan;
                }
            }
        }
        return null;
    }
}

if (!function_exists('calcPlanPriceProject')) {
    // აბრუნებს პროექტის კანონიკურ სახელს, თუ მის პროდუქტებზე გეგმის ფასები ველებშია; სხვა შემთხვევაში null
    function calcPlanPriceProject($projectName)
    {
        $canonical = calcNormalizeText(calcCanonicalProject($projectName));
        foreach (array_keys(calcProductPlanPriceMap()) as $project) {
            if (calcNormalizeText($project) === $canonical) {
                return $project;
            }
        }
        return null;
    }
}

if (!function_exists('calcProductPlanPrice')) {
    /**
     * ნიუ დეპოს / დიღმის პროდუქტზე თითო გადახდის გეგმის ფასი ცალკე ველშია.
     * აბრუნებს ['price', 'kvmPrice']-ს; false-ს, თუ გეგმა ამ ფართზე დაშვებული არ არის;
     * null-ს, თუ გეგმას პროდუქტის ველი არ შეესაბამება (ფასი ლისტი 20-დან ითვლება).
     */
    function calcProductPlanPrice($prod, $planName, $project = 'New Depo')
    {
        $plan = calcMatchProductPlan($planName, $project);
        if (!$plan) {
            return null;
        }
        $toNumber = function ($value) {
            $value = is_array($value) ? ($value[0] ?? '') : $value;
            return (float)preg_replace('/[^0-9.]/', '', (string)$value);
        };
        // 60 თვიანი მხოლოდ იმ ფართზე, სადაც "60 თვიანი დაშვება" = კი
        if (!empty($plan['allowed']) && calcNormalizeText($prod[$plan['allowed']] ?? '') !== 'კი') {
            return false;
        }
        $price = $toNumber($prod[$plan['full']] ?? '');
        if ($price <= 0) {
            return !empty($plan['allowed']) ? false : null;
        }
        $kvmPrice = $toNumber($prod[$plan['sqm']] ?? '');
        if ($kvmPrice <= 0) {
            $kvmPrice = ($prod['TOTAL_AREA'] ?? 0) > 0 ? round($price / $prod['TOTAL_AREA'], 2) : 0;
        }
        return ['price' => round($price, 2), 'kvmPrice' => round($kvmPrice, 2)];
    }
}

if (!function_exists('calcApplyPlanPrice')) {
    // გეგმის ფასი პროდუქტიდან; ფასდაკლება = საწყისი ფასი - გეგმის ფასი (უარყოფითი = ფასნამატი)
    function calcApplyPlanPrice($row, $planPrice, $oldPrice, $totalKVM, $startSqmPrice)
    {
        $discountAmount = round($oldPrice - $planPrice['price'], 2);
        $discountPerSqm = $totalKVM > 0 ? round($discountAmount / $totalKVM, 2) : 0;
        $row['price'] = $planPrice['price'];
        $row['kvmPrice'] = $planPrice['kvmPrice'];
        $row['discountAmount'] = $discountAmount;
        $row['discountPerSqm'] = $discountPerSqm;
        $row['discountPct'] = $startSqmPrice > 0 ? round($discountPerSqm / $startSqmPrice * 100, 2) : 0;
        return $row;
    }
}

if (!function_exists('calcGetNumericProp')) {
    function calcGetNumericProp($element, $codes)
    {
        if (!is_array($codes)) {
            $codes = [$codes];
        }
        foreach ($codes as $code) {
            if (!isset($element[$code])) {
                continue;
            }
            $val = calcGetIblockPropText($element[$code]);
            if ($val !== '' && is_numeric($val)) {
                return floatval($val);
            }
        }
        return 0;
    }
}

if (!function_exists('calcParseNumberLoose')) {
    function calcParseNumberLoose($value)
    {
        $text = trim(calcGetIblockPropText($value));
        if ($text === '') {
            return null;
        }
        $text = str_replace([' ', '%', '$', ','], ['', '', '', '.'], $text);
        if (preg_match('/-?\d+(\.\d+)?/', $text, $m)) {
            return floatval($m[0]);
        }
        return null;
    }
}

if (!function_exists('calcGetDiscountPercent')) {
    // ფასდაკლება კვადრატულზე % (ლისტი 20 — DISCOUNT_PERCENT)
    function calcGetDiscountPercent($element, $codes = ['DISCOUNT_PERCENT', 'DISCOUNT_PCT', 'FASDAKLEBA_PERCENT'])
    {
        foreach ($codes as $code) {
            if (!isset($element[$code])) {
                continue;
            }
            $pct = calcParseNumberLoose($element[$code]);
            // უარყოფითი = დანამატი (ისევე, როგორც DISCOUNT ($)-ში)
            if ($pct !== null && $pct != 0) {
                return max(-100, min($pct, 100));
            }
        }
        return 0;
    }
}

if (!function_exists('calcResolveDiscountPerSqm')) {
    // % უპირატესია: თუ DISCOUNT_PERCENT შევსებულია, $ ველი იგნორირდება
    function calcResolveDiscountPerSqm($element, $startSqmPrice)
    {
        $pct = calcGetDiscountPercent($element);
        if ($pct != 0) {
            $perSqm = round(floatval($startSqmPrice) * $pct / 100, 2);
            return ['perSqm' => $perSqm, 'pct' => $pct];
        }
        $perSqm = calcGetNumericProp($element, ['DISCOUNT', 'DISCOUNT_PER_SQM', 'FASDAKLEBA']);
        $pct = $startSqmPrice > 0 ? round($perSqm / floatval($startSqmPrice) * 100, 2) : 0;
        return ['perSqm' => $perSqm, 'pct' => $pct];
    }
}

if (!function_exists('calcParseAdvancePctFromName')) {
    function calcParseAdvancePctFromName($name)
    {
        $name = (string)$name;
        if (preg_match('/(\d+)\s*%?\s*პირველად/ui', $name, $m)) {
            return floatval($m[1]);
        }
        return 0;
    }
}

if (!function_exists('calcParseLastPctFromName')) {
    function calcParseLastPctFromName($name)
    {
        $name = (string)$name;
        if (preg_match('/ბოლო[^\d]*(\d+)\s*%/ui', $name, $m)) {
            return floatval($m[1]);
        }
        return 0;
    }
}

if (!function_exists('calcGetConditionPercent')) {
    function calcGetConditionPercent($element, $codes, $nameParser = null)
    {
        $value = calcGetNumericProp($element, $codes);
        if ($value > 0) {
            return $value;
        }
        if ($nameParser && is_callable($nameParser)) {
            return floatval($nameParser($element['NAME'] ?? ''));
        }
        return 0;
    }
}

if (!function_exists('calcGetIblockPropText')) {
    function calcGetIblockPropText($value)
    {
        if (is_array($value)) {
            if (isset($value['TEXT'])) {
                return (string)$value['TEXT'];
            }
            if (isset($value['VALUE'])) {
                return calcGetIblockPropText($value['VALUE']);
            }
            $parts = [];
            foreach ($value as $item) {
                $text = calcGetIblockPropText($item);
                if ($text !== '') {
                    $parts[] = $text;
                }
            }
            return implode('', $parts);
        }
        return (string)$value;
    }
}

if (!function_exists('calcParseScheduleJson')) {
    function calcParseScheduleJson($jsonRaw)
    {
        if (is_array($jsonRaw)) {
            $jsonRaw = calcGetIblockPropText($jsonRaw);
        }
        $jsonRaw = str_replace('&quot;', '"', (string)$jsonRaw);
        $json = json_decode($jsonRaw, true);
        return is_array($json) ? $json : [];
    }
}

if (!function_exists('calcBuildScheduleHtml')) {
    function calcBuildScheduleHtml($rows, $totalPrice = null)
    {
        $hasLeftToPay = false;
        foreach ($rows as $row) {
            if (isset($row['leftToPay']) && $row['leftToPay'] !== '' && $row['leftToPay'] !== null) {
                $hasLeftToPay = true;
                break;
            }
        }

        if (!$hasLeftToPay) {
            if ($totalPrice === null) {
                $totalPrice = 0;
                foreach ($rows as $row) {
                    $totalPrice += floatval($row['amount']);
                }
            }
            $paid = 0;
            $enriched = [];
            foreach ($rows as $row) {
                $paid += floatval($row['amount']);
                $row['leftToPay'] = round(floatval($totalPrice) - $paid, 2);
                $enriched[] = $row;
            }
            $rows = $enriched;
        }

        $html = '<table border="1" cellpadding="6" cellspacing="0" style="border-collapse:collapse;width:100%;font-family:Arial,sans-serif;font-size:13px;">';
        $html .= '<thead><tr style="background:#1e3a5f;color:#fff;"><th>#</th><th>თარიღი</th><th>თანხა ($)</th><th>დარჩენილი ძირი</th></tr></thead><tbody>';
        // სია 22-ის PLAN_TYPE („შენატანი") რეპორტებისთვის უცვლელია, ეკრანზე ეწერება „გადახდა"
        $planText = ['პირველადი შენატანი' => 'პირველადი გადახდა', 'ბოლო შენატანი' => 'ბოლო გადახდა'];
        foreach ($rows as $row) {
            $payment = (string)$row['payment'];
            $html .= '<tr>';
            $html .= '<td style="text-align:center;">' . htmlspecialchars($planText[$payment] ?? $payment) . '</td>';
            $html .= '<td style="text-align:center;">' . htmlspecialchars((string)$row['date']) . '</td>';
            $html .= '<td style="text-align:right;">' . number_format(floatval($row['amount']), 2, '.', ',') . '</td>';
            $html .= '<td style="text-align:right;">' . number_format(floatval($row['leftToPay'] ?? 0), 2, '.', ',') . '</td>';
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';
        return $html;
    }
}

if (!function_exists('calcUpdateDealFinalPrice')) {
    function calcUpdateDealFinalPrice($dealId, $totalPrice, $kvmPrice)
    {
        $dealId = intval($dealId);
        $totalPrice = round(floatval($totalPrice), 2);
        $kvmPrice = round(floatval($kvmPrice), 2);

        if ($dealId <= 0 || $totalPrice <= 0) {
            return false;
        }

        $dealData = calcGetDealInfoByID($dealId);
        if (!$dealData) {
            return false;
        }

        $currencyId = $dealData['CURRENCY_ID'] ?: 'USD';
        $productRows = CCrmDeal::LoadProductRows($dealId);

        if (!empty($productRows)) {
            foreach ($productRows as &$row) {
                $row['PRICE'] = $totalPrice;
                if (empty($row['QUANTITY'])) {
                    $row['QUANTITY'] = 1;
                }
            }
            unset($row);
            CCrmDeal::SaveProductRows($dealId, $productRows);
        }

        $dealUpdate = new CCrmDeal(false);
        $arDealFields = [
            'IS_MANUAL_OPPORTUNITY' => 'Y',
            'OPPORTUNITY' => $totalPrice,
            'CURRENCY_ID' => $currencyId,
            'UF_CRM_1779277671391' => $kvmPrice,
        ];

        $updated = (bool)$dealUpdate->Update($dealId, $arDealFields);
        if ($updated) {
            calcRefreshDealAmountWords($dealId);
        }
        return $updated;
    }
}

if (!function_exists('calcRefreshDealAmountWords')) {
    /** ფასი სიტყვიერად (BP 25) - კოდიდან CCrmDeal::Update ცვლილებაზე BP-ს ავტომატურად არ უშვებს */
    function calcRefreshDealAmountWords($dealId)
    {
        $dealId = intval($dealId);
        if ($dealId <= 0 || !CModule::IncludeModule('bizproc')) {
            return false;
        }
        $errors = [];
        try {
            CBPDocument::StartWorkflow(25, ['crm', 'CCrmDocumentDeal', 'DEAL_' . $dealId], [], $errors);
        } catch (\Throwable $e) {
            $errors[] = $e->getMessage();
        }
        return empty($errors);
    }
}

if (!function_exists('calcGetDealMetaForPlan')) {
    function calcGetDealMetaForPlan($dealData)
    {
        return [
            'PROJECT' => $dealData['UF_CRM_1779277729207'] ?? '',
            'KORPUSI' => $dealData['UF_CRM_1779277644355'] ?? '',
            'BINIS_NOMERI' => $dealData['UF_CRM_1779277613798'] ?? '',
            'floor' => $dealData['UF_CRM_1779277828822'] ?? '',
            'ZETIPI' => $dealData['UF_CRM_1779277898205'] ?? '',
            'KONTRAKT_DATE' => calcFormatBitrixDate($dealData['UF_CRM_1779278774084'] ?? ''),
            'xelshNum' => trim((string)($dealData['UF_CRM_1791205458297'] ?? '')),
            'CONTACT' => $dealData['CONTACT_ID'] ?? '',
            'FULL_NAME' => $dealData['CONTACT_FULL_NAME'] ?? '',
        ];
    }
}
