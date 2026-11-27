<?php

namespace App\Enums;

enum PayrollAdvanceFilter: string
{
    case Fortnightly = 'quincenal';
    case Paid = 'importe';

    /** @return array<string, string> */
    public static function options(bool $withCategory = true, bool $withAmount = true): array
    {
        return [
            ...($withCategory ? [self::Fortnightly->value => 'Quincenal'] : []),
            ...($withAmount ? [self::Paid->value => 'Con importe registrado'] : []),
        ];
    }

    public function matches(?string $category, mixed $amount): bool
    {
        return match ($this) {
            self::Fortnightly => mb_strtoupper(trim($category ?? '')) === 'QUINCENAL',
            self::Paid => is_numeric($amount) && (float) $amount > 0,
        };
    }
}
