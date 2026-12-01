<?php

namespace App\Enums;

enum CampaignStatus: string
{
    case DRAFT = 'draft';
    case RUNNING = 'running';
    case PAUSED = 'paused';
    case COMPLETED = 'completed';
    case STOPPED = 'stopped';

    public static function activeValues(): array
    {
        return [self::RUNNING->value, self::PAUSED->value];
    }

    public function canTransitionTo(self $target): bool
    {
        return match ($this) {
            self::DRAFT => in_array($target, [self::RUNNING, self::STOPPED], true),
            self::RUNNING => in_array($target, [self::PAUSED, self::STOPPED, self::COMPLETED], true),
            self::PAUSED => in_array($target, [self::RUNNING, self::STOPPED], true),
            self::COMPLETED, self::STOPPED => false,
        };
    }
}
