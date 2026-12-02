<?php

namespace App\Enums;

enum ProjectStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Finished = 'finished';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Activo',
            self::Paused => 'En pausa',
            self::Finished => 'Terminado',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Active => 'badge-success',
            self::Paused => 'badge-warning',
            self::Finished => 'badge-neutral',
        };
    }
}
