<?php

namespace App\Enums;

enum TaskStatus: string
{
    case Backlog = 'backlog';
    case Todo = 'todo';
    case InProgress = 'progress';
    case Waiting = 'waiting';
    case Done = 'done';
    case Canceled = 'canceled';

    /**
     * German UI label, matching the design system's StatusIcon labels.
     */
    public function label(): string
    {
        return match ($this) {
            self::Backlog => 'Backlog',
            self::Todo => 'Offen',
            self::InProgress => 'In Arbeit',
            self::Waiting => 'Wartet',
            self::Done => 'Erledigt',
            self::Canceled => 'Abgebrochen',
        };
    }

    /**
     * Whether the task no longer needs attention.
     */
    public function isClosed(): bool
    {
        return in_array($this, [self::Done, self::Canceled], true);
    }

    /**
     * @return array<int, string>
     */
    public static function openValues(): array
    {
        return [self::Backlog->value, self::Todo->value, self::InProgress->value, self::Waiting->value];
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
