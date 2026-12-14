<?php

namespace App\Enums;

/**
 * Whether a managed-stock product may still be ordered once its stock reaches zero.
 */
enum BackorderPolicy: string
{
    case No = 'no';
    case Notify = 'notify';
    case Yes = 'yes';

    public function allowsBackorders(): bool
    {
        return $this !== self::No;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
