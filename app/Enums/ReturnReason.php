<?php

namespace App\Enums;

/**
 * Why a customer asks to return items.
 */
enum ReturnReason: string
{
    case Damaged = 'damaged';
    case Defective = 'defective';
    case WrongItem = 'wrong_item';
    case NotAsDescribed = 'not_as_described';
    case SizeOrFit = 'size_or_fit';
    case ArrivedLate = 'arrived_late';
    case ChangedMind = 'changed_mind';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Damaged => 'Arrived damaged',
            self::Defective => 'Faulty or not working',
            self::WrongItem => 'Wrong item sent',
            self::NotAsDescribed => 'Not as described',
            self::SizeOrFit => 'Wrong size or fit',
            self::ArrivedLate => 'Arrived too late',
            self::ChangedMind => 'Changed my mind',
            self::Other => 'Other',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
