<?php

namespace App\Enums;

enum RequestStatus: string
{
    case DRAFT = 'draft';
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case PROCESSED = 'processed';
    case FAILED = 'failed';

    public static function toArray(): array
    {
        return [
            self::DRAFT,
            self::PENDING,
            self::PROCESSING,
            self::PROCESSED,
            self::FAILED,
        ];
    }
}
