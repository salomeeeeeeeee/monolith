<?php

// ლიდების გადანაწილება სამუშაო დროში (2026-12-03).
// BP 86 (დაილოს / საიტის ლიდები) დილს ყოველ 12 საათში სხვა მენეჯერს გადასცემს, სანამ დილი "ახალ" ეტაპზეა.
// მისი პაუზა ("12 სთ პაუზა", DelayActivity) უწყვეტ 12 საათს ითვლიდა, ღამესა და კვირასაც: 21:00-ზე მოსული ლიდი
// დილის 09:00-ზე უკვე სხვასთან იყო. ახლა 12 საათი მხოლოდ სამუშაო დროში ითვლება: ორშ-შაბ 10:00-20:00,
// ღამე და კვირა არ ითვლება.
//   მაგ.: ლიდი ორშ 21:00 -> ათვლა სამ 10:00-დან -> სხვაზე გადადის ოთხ 12:00-ზე; ლიდი სამ 15:00 -> ოთხ 17:00;
//         ლიდი შაბ 18:00 -> შაბ 2 სთ + ორშ 10 სთ -> ორშ 20:00.
// როგორ: BP-ის შაბლონი არ შეცვლილა. პაუზა CBPSchedulerService-ის agent-ია (ვადა = დაწყება + 12 სთ);
// agent "monolithLeadWorkTimeAgent();" (ყოველ 5 წუთში) ყოველ ახალ პაუზას ერთხელ გადაწევს: დაწყება + 12 სამუშაო საათი,
// და BP-ის ჟურნალში წერს, როდემდე გადაიწია. იგივე მექანიზმია, რაც release_time.php-ში (ჯავშნების ორშაბათის წესი).
// agent-ის შეცდომისას პაუზა თავის დროზე მთავრდება (ძველებურად).

const MONOLITH_LEAD_BP_IDS     = [86];                    // დაილოს გადანაწილების პროცესი
const MONOLITH_LEAD_WORK_FROM  = 10;                      // სამუშაო საათები (სერვერის დრო)
const MONOLITH_LEAD_WORK_TO    = 20;
const MONOLITH_LEAD_WORK_DAYS  = [1, 2, 3, 4, 5, 6];      // date('N'): 1 ორშაბათი ... 6 შაბათი; 7 კვირა - დასვენება
const MONOLITH_LEAD_OPTIONS    = 'monolith.leads';        // COption: worktime_agents - უკვე გადაწეული პაუზები

/** $timestamp-ს $seconds სამუშაო წამს უმატებს (ითვლება მხოლოდ MONOLITH_LEAD_WORK_DAYS-ის FROM-TO საათები) */
function monolithLeadWorkTimeAdd($timestamp, $seconds)
{
    $ts   = (int)$timestamp;
    $left = max(0, (int)$seconds);
    for ($i = 0; $i < 400; $i++) {   // დაცვა: მაქს. ~1 წელი
        $day  = date('Y-m-d', $ts);
        $from = strtotime($day . sprintf(' %02d:00:00', MONOLITH_LEAD_WORK_FROM));
        $to   = strtotime($day . sprintf(' %02d:00:00', MONOLITH_LEAD_WORK_TO));
        if (in_array((int)date('N', $ts), MONOLITH_LEAD_WORK_DAYS, true) && $ts < $to) {
            $start = max($ts, $from);
            if ($start + $left <= $to) {
                return $start + $left;
            }
            $left -= $to - $start;
        }
        $ts = strtotime($day . ' +1 day');   // შემდეგი დღის 00:00
    }
    return $ts;
}

/** BP 86-ის პაუზების ხანგრძლივობა წამებში: [templateId => [activityName => seconds]] */
function monolithLeadDelayDurations()
{
    static $durations = null;
    if ($durations !== null) {
        return $durations;
    }
    $durations = [];
    if (!CModule::IncludeModule('bizproc')) {
        return $durations;
    }
    $units = ['s' => 1, 'm' => 60, 'h' => 3600, 'd' => 86400];
    $walk = function ($activities, $templateId) use (&$walk, &$durations, $units) {
        foreach ((array)$activities as $activity) {
            $props = $activity['Properties'] ?? [];
            if (($activity['Type'] ?? '') === 'DelayActivity' && is_numeric($props['TimeoutDuration'] ?? null)) {
                $unit    = $units[strtolower((string)($props['TimeoutDurationType'] ?? 's'))] ?? 0;
                $seconds = (int)round((float)$props['TimeoutDuration'] * $unit);
                if ($seconds > 0) {
                    $durations[$templateId][$activity['Name']] = $seconds;
                }
            }
            if (!empty($activity['Children'])) {
                $walk($activity['Children'], $templateId);
            }
        }
    };
    foreach (MONOLITH_LEAD_BP_IDS as $templateId) {
        $template = CBPWorkflowTemplateLoader::GetList([], ['ID' => (int)$templateId], false, false, ['ID', 'TEMPLATE'])->Fetch();
        if ($template) {
            $walk($template['TEMPLATE'], (int)$templateId);
        }
    }
    return $durations;
}

/**
 * BP 86-ის პაუზების agent-ები:
 * [ID (agent), NEXT_EXEC (ts), RUNNING, WORKFLOW_ID, ACTIVITY, TEMPLATE_ID, DEAL_ID, SECONDS (პაუზის ხანგრძლივობა)]
 */
function monolithLeadDelayAgents()
{
    global $DB;
    $durations = monolithLeadDelayDurations();
    if (!$durations) {
        return [];
    }

    $agents = [];
    $res = $DB->Query("SELECT ID, NAME, NEXT_EXEC, RUNNING FROM b_agent WHERE NAME LIKE 'CBPSchedulerService::OnAgent(%'");
    while ($row = $res->Fetch()) {
        if (!preg_match("/^CBPSchedulerService::OnAgent\('([a-z0-9.]+)', '([a-z0-9._-]+)'/i", $row['NAME'], $m)) {
            continue;
        }
        $agents[] = [
            'ID'          => (int)$row['ID'],
            'NEXT_EXEC'   => strtotime($row['NEXT_EXEC']),
            'RUNNING'     => (string)$row['RUNNING'],
            'WORKFLOW_ID' => $m[1],
            'ACTIVITY'    => $m[2],
        ];
    }
    if (!$agents) {
        return [];
    }

    $workflows = [];
    $ids = array_map(function ($agent) use ($DB) {
        return "'" . $DB->ForSql($agent['WORKFLOW_ID']) . "'";
    }, $agents);
    $res = $DB->Query(
        "SELECT ID, WORKFLOW_TEMPLATE_ID, DOCUMENT_ID FROM b_bp_workflow_state"
        . " WHERE ID IN (" . implode(',', array_unique($ids)) . ")"
        . " AND WORKFLOW_TEMPLATE_ID IN (" . implode(',', array_map('intval', MONOLITH_LEAD_BP_IDS)) . ")"
    );
    while ($row = $res->Fetch()) {
        $workflows[$row['ID']] = $row;
    }

    $result = [];
    foreach ($agents as $agent) {
        $workflow = $workflows[$agent['WORKFLOW_ID']] ?? null;
        $seconds  = $workflow ? ($durations[(int)$workflow['WORKFLOW_TEMPLATE_ID']][$agent['ACTIVITY']] ?? 0) : 0;
        if ($seconds <= 0 || !$agent['NEXT_EXEC']) {
            continue;   // სხვა BP ან არა 12 სთ-ის პაუზა
        }
        $agent['TEMPLATE_ID'] = (int)$workflow['WORKFLOW_TEMPLATE_ID'];
        $agent['DEAL_ID']     = (int)preg_replace('/^DEAL_/', '', (string)$workflow['DOCUMENT_ID']);
        $agent['SECONDS']     = $seconds;
        $result[] = $agent;
    }
    return $result;
}

/**
 * ახალი პაუზების გადაწევა: [agentId => ['DEAL_ID', 'FROM' (ძველი ვადა), 'TO' (ახალი ვადა)]].
 * $apply = false - მხოლოდ ითვლის (შემოწმებისთვის), არაფერს ცვლის.
 */
function monolithLeadWorkTimeShift($apply = true)
{
    $done = json_decode(COption::GetOptionString(MONOLITH_LEAD_OPTIONS, 'worktime_agents', '{}'), true);
    $done = is_array($done) ? $done : [];
    $keep = [];
    $shifted = [];

    foreach (monolithLeadDelayAgents() as $agent) {
        $id = (string)$agent['ID'];
        if (isset($done[$id])) {
            $keep[$id] = $done[$id];   // უკვე გადაწეულია (ან სამუშაო დროში იყო)
            continue;
        }
        if ($agent['RUNNING'] === 'Y') {
            continue;
        }
        // პაუზა დაიწყო NEXT_EXEC - 12 სთ-ზე; ახალი ვადა = დაწყება + 12 სამუშაო საათი
        $target = monolithLeadWorkTimeAdd($agent['NEXT_EXEC'] - $agent['SECONDS'], $agent['SECONDS']);
        if ($target > $agent['NEXT_EXEC']) {
            $shifted[$id] = ['DEAL_ID' => $agent['DEAL_ID'], 'FROM' => $agent['NEXT_EXEC'], 'TO' => $target];
            if ($apply) {
                CAgent::Update($agent['ID'], ['NEXT_EXEC' => ConvertTimeStamp($target, 'FULL')]);
                monolithLeadWorkTimeLog($agent, $target);
            }
        }
        $keep[$id] = max($target, $agent['NEXT_EXEC']);
    }

    if ($apply) {
        COption::SetOptionString(MONOLITH_LEAD_OPTIONS, 'worktime_agents', json_encode($keep));
    }
    return $shifted;
}

/** BP-ის ჟურნალში ჩანაწერი: პაუზა სამუშაო დრომდე გადაიწია */
function monolithLeadWorkTimeLog(array $agent, $target)
{
    try {
        $tracking = CBPRuntime::GetRuntime()->GetService('TrackingService');
        $tracking->write(
            $agent['WORKFLOW_ID'],
            CBPTrackingType::Custom,
            $agent['ACTIVITY'],
            CBPActivityExecutionStatus::Executing,
            CBPActivityExecutionResult::None,
            '12 სთ პაუზა (სამუშაო დრო)',
            'ღამე და კვირა არ ითვლება, გადაიწია: [timestamp=' . (int)$target . ']' . ConvertTimeStamp($target, 'FULL') . '[/timestamp]'
        );
    } catch (\Throwable $e) {
        // ჟურნალი არ არის აუცილებელი
    }
}

/** agent: CAgent "monolithLeadWorkTimeAgent();" (ყოველ 5 წუთში) - BP 86-ის ახალი პაუზები -> 12 სამუშაო საათი */
function monolithLeadWorkTimeAgent()
{
    CTimeZone::Disable();
    try {
        monolithLeadWorkTimeShift(true);
    } catch (\Throwable $e) {
        // შეცდომისას პაუზა თავის დროზე მთავრდება (ძველებურად)
    }
    CTimeZone::Enable();
    return "monolithLeadWorkTimeAgent();";
}
