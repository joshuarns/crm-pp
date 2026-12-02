<?php

namespace App\Enums;

/**
 * Columnas del tablero (flujo de una tarea).
 */
enum TaskStatus: string
{
    case Todo = 'todo';
    case InProgress = 'in_progress';
    case Review = 'review';
    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::Todo => 'Pendiente',
            self::InProgress => 'En progreso',
            self::Review => 'En revisión',
            self::Done => 'Hecho',
        };
    }

    /**
     * Clase de badge (definida en app.css).
     */
    public function badge(): string
    {
        return match ($this) {
            self::Todo => 'badge-neutral',
            self::InProgress => 'badge-brand',
            self::Review => 'badge-warning',
            self::Done => 'badge-success',
        };
    }

    /**
     * Color del punto/encabezado de la columna.
     */
    public function dot(): string
    {
        return match ($this) {
            self::Todo => 'bg-slate-400',
            self::InProgress => 'bg-brand-500',
            self::Review => 'bg-amber-500',
            self::Done => 'bg-emerald-500',
        };
    }

    /**
     * Estados que cuentan como "pendientes" (no terminados).
     *
     * @return array<int, string>
     */
    public static function openValues(): array
    {
        return [self::Todo->value, self::InProgress->value, self::Review->value];
    }
}
