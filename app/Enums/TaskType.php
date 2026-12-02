<?php

namespace App\Enums;

enum TaskType: string
{
    case Task = 'task';
    case Bug = 'bug';
    case Improvement = 'improvement';
    case Design = 'design';
    case Content = 'content';

    public function label(): string
    {
        return match ($this) {
            self::Task => 'Tarea',
            self::Bug => 'Error',
            self::Improvement => 'Mejora',
            self::Design => 'Diseño',
            self::Content => 'Contenido',
        };
    }

    /**
     * Color del icono del tipo.
     */
    public function color(): string
    {
        return match ($this) {
            self::Task => 'text-sky-500',
            self::Bug => 'text-red-500',
            self::Improvement => 'text-emerald-500',
            self::Design => 'text-fuchsia-500',
            self::Content => 'text-amber-500',
        };
    }
}
