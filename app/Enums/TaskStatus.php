<?php

namespace App\Enums;

enum TaskStatus: string
{
    case Todo = 'todo';
    case InProgress = 'in_progress';
    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::Todo => __('To do'),
            self::InProgress => __('In progress'),
            self::Done => __('Done'),
        };
    }
}
