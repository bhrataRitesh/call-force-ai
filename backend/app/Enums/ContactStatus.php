<?php

namespace App\Enums;

enum ContactStatus: string
{
    case PENDING = 'pending';
    case DIALING = 'dialing';
    case IN_PROGRESS = 'in_progress';
    case ENDED = 'ended';
    case DECLINED = 'declined';
    case UNANSWERED = 'unanswered';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';

    public static function activeValues(): array
    {
        return [self::PENDING->value, self::DIALING->value, self::IN_PROGRESS->value];
    }
}
