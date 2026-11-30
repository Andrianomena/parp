<?php

namespace App\Enum;

enum TimeOffCategoryEnum: string
{
    case LEAVE = 'leave';
    case PERMISSION = 'permission';
    case ABSENCE = 'absence';

    public function label(): string
    {
        return match ($this) {
            self::LEAVE => 'Congé',
            self::PERMISSION => 'Permission',
            self::ABSENCE => 'Absence',
        };
    }

    public function pluralLabel(): string
    {
        return match ($this) {
            self::LEAVE => 'Congés',
            self::PERMISSION => 'Permissions',
            self::ABSENCE => 'Absences',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::LEAVE => 'fa-regular fa-calendar-check',
            self::PERMISSION => 'fa-solid fa-user-clock',
            self::ABSENCE => 'fa-solid fa-user-xmark',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::LEAVE => 'Demandes et validation des congés du personnel.',
            self::PERMISSION => 'Autorisations d’absence de courte durée.',
            self::ABSENCE => 'Suivi des absences constatées.',
        };
    }

    /** Une absence est constatée par la GRH : elle n'a pas de circuit de validation. */
    public function needsApproval(): bool
    {
        return $this !== self::ABSENCE;
    }

    /** @return list<TimeOffTypeEnum> */
    public function types(): array
    {
        return array_values(array_filter(
            TimeOffTypeEnum::cases(),
            fn (TimeOffTypeEnum $type): bool => $type->category() === $this,
        ));
    }
}
