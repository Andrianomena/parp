<?php

namespace App\Service\Audience;

use App\Entity\AudienceNotification;
use App\Entity\Employee;
use App\Enum\AudienceRecipientTypeEnum;
use App\Enum\UserStatusEnum;

final class AudienceAuthorization
{
    public function canAccess(AudienceNotification $notification, ?Employee $employee): bool
    {
        if (!$employee || $employee->getStatus() !== UserStatusEnum::ACTIVE
            || $notification->getRecipient()->getId() !== $employee->getId()) {
            return false;
        }
        $audience = $notification->getAudienceRequest();
        $id = $employee->getId();
        return match ($audience->getRecipientType()) {
            AudienceRecipientTypeEnum::DEPARTMENT => $audience->getRecipientDepartment()?->getManager()?->getId() === $id
                || $audience->getRecipientDepartment()?->getSecretary()?->getId() === $id,
            AudienceRecipientTypeEnum::VIP => $audience->getRecipientVip()?->getAudienceDecisionMaker()?->getId() === $id,
            default => false,
        };
    }
}
