<?php

namespace App\Enum;

enum MedicalAccessAction: string
{
    case READ = 'read';
    case CREATE = 'create';
    case UPDATE = 'update';
    case DELETE = 'delete';

    public function label(): string
    {
        return match ($this) {
            self::READ => 'Lecture',
            self::CREATE => 'Création',
            self::UPDATE => 'Modification',
            self::DELETE => 'Suppression',
        };
    }
}
