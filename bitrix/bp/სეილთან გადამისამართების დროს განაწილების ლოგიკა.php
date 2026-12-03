<?php

if (!\Bitrix\Main\Loader::includeModule('crm')) {
    $this->WriteToTrackingService('CRM module is not available');
    return;
}

$root = $this->GetRootActivity();

// BP ცვლადები ხშირადაა "user_12" / მასივი — ვიღებთ მხოლოდ რიცხვს
$parseId = static function ($value): int {
    if (is_array($value)) {
        $value = reset($value);
    }
    return (int)preg_replace('/\D+/', '', (string)$value);
};

$dealId  = $parseId($root->GetVariable('dealID'));
$groupId = $parseId($root->GetVariable('GroupID'));
// AdminID (BP ცვლადი boloosVisacUndaDaewerosImIUzerisID) აღარ გამოიყენება: დილი სეილებში ტრიალებს (2026-12-03)
$targetStage = trim((string)$root->GetVariable('TargetStageID'));
if ($targetStage === '') {
    $targetStage = 'NEW';
}
// pipeline prefix მოშორება თუ არის (C12:NEW)
if (strpos($targetStage, ':') !== false) {
    $targetStage = explode(':', $targetStage)[1];
}

if ($dealId <= 0) {
    $documentId = $this->GetDocumentId();
    if (is_array($documentId) && !empty($documentId[2])) {
        $dealId = $parseId($documentId[2]);
    }
}

if ($dealId <= 0 || $groupId <= 0) {
    $root->SetVariable('StopLoop', 'Y');
    $root->WriteToTrackingService(
        'dealID ან GroupID არასწორია. dealID=' . $dealId . ' GroupID=' . $groupId
    );
    return;
}

// დილის კონტაქტიც იმავე პასუხისმგებელზე გადადის, ვისზეც დილი გადავიდა,
// მაგრამ მხოლოდ მაშინ, თუ კონტაქტი ამ დილთან ერთად შეიქმნა (იგივე შემქმნელი, დილამდე მაქს. 2 წუთით ადრე).
// ადრე არსებული, ნომრით მიბმული კონტაქტი თავის პასუხისმგებელზე რჩება.
$syncContactResponsible = static function (array $deal, int $responsibleId) use ($root): void {
    $contactId = (int)($deal['CONTACT_ID'] ?? 0);
    if ($contactId <= 0 || $responsibleId <= 0) {
        return;
    }
    $contact = \CCrmContact::GetByID($contactId, false);
    if (!$contact) {
        return;
    }
    $contactCreatedAt = (int)MakeTimeStamp((string)($contact['DATE_CREATE'] ?? ''));
    $dealCreatedAt    = (int)MakeTimeStamp((string)($deal['DATE_CREATE'] ?? ''));
    $createdTogether  = $contactCreatedAt > 0 && $dealCreatedAt > 0
        && (int)($contact['CREATED_BY_ID'] ?? 0) === (int)($deal['CREATED_BY_ID'] ?? -1)
        && $dealCreatedAt >= $contactCreatedAt
        && ($dealCreatedAt - $contactCreatedAt) <= 120;
    if (!$createdTogether) {
        $root->WriteToTrackingService('Contact #' . $contactId . ' pre-existed, responsible kept');
        return;
    }
    if ((int)($contact['ASSIGNED_BY_ID'] ?? 0) === $responsibleId) {
        return;
    }
    $contactFields = ['ASSIGNED_BY_ID' => $responsibleId];
    $contactEntity = new \CCrmContact(false);
    $ok = $contactEntity->Update(
        $contactId,
        $contactFields,
        true,
        true,
        [
            'DISABLE_USER_FIELD_CHECK' => true,
            'REGISTER_SONET_EVENT' => false,
            'ENABLE_SYSTEM_EVENT_ADD' => false,
        ]
    );
    $root->WriteToTrackingService(
        'Contact #' . $contactId . ' responsible -> ' . $responsibleId
        . ($ok ? '' : ' FAILED: ' . $contactEntity->LAST_ERROR)
    );
};

try {
    $deal = \CCrmDeal::GetByID($dealId, false);
    if (!$deal) {
        $root->SetVariable('StopLoop', 'Y');
        $root->WriteToTrackingService('Deal not found: ' . $dealId);
        return;
    }

    $rawStage = (string)$deal['STAGE_ID'];
    $stageCode = (strpos($rawStage, ':') !== false)
        ? explode(':', $rawStage)[1]
        : $rawStage;

    if ($stageCode !== $targetStage) {
        $root->SetVariable('StopLoop', 'Y');
        $root->WriteToTrackingService(
            'Stage changed by manager. Loop stop. raw=' . $rawStage
            . ' code=' . $stageCode . ' target=' . $targetStage
        );
        return;
    }

    $historyRaw = (string)$root->GetVariable('ReassignHistory');
    $usedIds = array_values(array_unique(array_filter(array_map('intval', explode(',', $historyRaw)))));

    $currentResponsible = (int)$deal['ASSIGNED_BY_ID'];
    if ($currentResponsible > 0 && !in_array($currentResponsible, $usedIds, true)) {
        $usedIds[] = $currentResponsible;
    }

    // საიმედო გზა ჯგუფის წევრებისთვის (GetList + GROUPS_ID ხშირად ცარიელს აბრუნებს)
    $groupUserIds = [];
    $rawGroupUsers = \CGroup::GetGroupUser($groupId);
    if (is_array($rawGroupUsers)) {
        foreach ($rawGroupUsers as $uid) {
            $uid = (int)$uid;
            if ($uid <= 0) {
                continue;
            }
            $user = \CUser::GetByID($uid)->Fetch();
            if ($user && ($user['ACTIVE'] ?? 'N') === 'Y') {
                $groupUserIds[] = $uid;
            }
        }
    }
    $groupUserIds = array_values(array_unique($groupUserIds));

    $candidateIds = array_values(array_diff($groupUserIds, $usedIds));

    $root->WriteToTrackingService(
        'Debug: deal=' . $dealId
        . ' group=' . $groupId
        . ' stage=' . $rawStage
        . ' current=' . $currentResponsible
        . ' groupUsers=[' . implode(',', $groupUserIds) . ']'
        . ' used=[' . implode(',', $usedIds) . ']'
        . ' candidates=[' . implode(',', $candidateIds) . ']'
    );

    if (empty($groupUserIds)) {
        $root->SetVariable('StopLoop', 'Y');
        $root->WriteToTrackingService('Group #' . $groupId . ' ცარიელია ან იუზერები არ არის აქტიური.');
        return;
    }

    // ჯგუფის ყველა წევრმა ჩაიარა -> ახალი წრე: დილი სეილებში ტრიალებს, სანამ "ახალ" ეტაპზეა.
    // ბოლოს ადმინზე (AdminID) აღარ გადადის და შეტყობინებაც აღარ მიდის (2026-12-03).
    if (empty($candidateIds)) {
        $usedIds = $currentResponsible > 0 ? [$currentResponsible] : [];
        $candidateIds = array_values(array_diff($groupUserIds, $usedIds));
        $root->WriteToTrackingService(
            'ჯგუფის ყველა წევრმა ჩაიარა, ახალი წრე. candidates=[' . implode(',', $candidateIds) . ']'
        );
        if (empty($candidateIds)) {
            // ჯგუფში მხოლოდ მიმდინარე პასუხისმგებელია - რჩება მასთან, ლუპი გრძელდება
            $root->SetVariable('ReassignHistory', implode(',', $usedIds));
            $root->SetVariable('StopLoop', 'N');
            return;
        }
    }

    $nextResponsible = $candidateIds[array_rand($candidateIds)];

    $dealEntity = new \CCrmDeal(false);
    $fields = ['ASSIGNED_BY_ID' => $nextResponsible];
    $ok = $dealEntity->Update(
        $dealId,
        $fields,
        true,
        true,
        [
            'REGISTER_SONET_EVENT' => false,
            'ENABLE_SYSTEM_EVENT_ADD' => false,
        ]
    );

    if (!$ok) {
        $root->SetVariable('StopLoop', 'Y');
        $root->WriteToTrackingService('Deal update failed: ' . $dealEntity->LAST_ERROR);
        return;
    }

    $syncContactResponsible($deal, (int)$nextResponsible);

    $usedIds[] = $nextResponsible;
    $usedIds = array_values(array_unique($usedIds));

    $root->SetVariable('ReassignHistory', implode(',', $usedIds));
    $root->SetVariable('StopLoop', 'N');

    $root->WriteToTrackingService(
        'Deal reassigned: ' . $currentResponsible . ' -> ' . $nextResponsible
        . '. History: ' . implode(',', $usedIds)
    );
} catch (\Throwable $e) {
    $root->SetVariable('StopLoop', 'Y');
    $root->WriteToTrackingService('PHP error: ' . $e->getMessage());
}
