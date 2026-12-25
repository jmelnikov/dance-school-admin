<?php

namespace App\Enum;

enum WebhookStatus: string
{
    case Disabled = 'disabled';
    case Sent = 'sent';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Disabled => 'выключен',
            self::Sent => 'отправлен',
            self::Failed => 'ошибка',
        };
    }
}
