<?php

namespace App\Enums;

enum TaskStatus: string
{
    case Todo = 'todo';
    case InProgress = 'in_progress';
    case InReview = 'in_review';
    case Approved = 'approved';

    public function label(): string
    {
        return match ($this) {
            self::Todo => 'Por hacer',
            self::InProgress => 'En proceso',
            self::InReview => 'En revisión',
            self::Approved => 'Aprobada',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
