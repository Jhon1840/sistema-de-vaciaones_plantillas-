<?php

namespace App\Services;

use App\Enums\PayrollAdvanceFilter;
use Illuminate\Validation\Rule;

final readonly class PayrollRowFilter
{
    public string $branch;

    public function __construct(?string $branch = null, public ?PayrollAdvanceFilter $advance = null)
    {
        $this->branch = self::branchKey($branch);
    }

    public static function branchKey(?string $branch): string
    {
        return mb_strtolower(trim($branch ?? ''));
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'branch' => ['nullable', 'string', 'max:150'],
            'advance' => ['nullable', Rule::enum(PayrollAdvanceFilter::class)],
        ];
    }

    /** @param array<string, mixed> $validated */
    public static function fromInput(array $validated): self
    {
        return new self($validated['branch'] ?? null,
            isset($validated['advance']) ? PayrollAdvanceFilter::from($validated['advance']) : null);
    }

    /** @return array<string, string> */
    public function query(): array
    {
        return array_filter(['branch' => $this->branch, 'advance' => $this->advance?->value],
            fn (?string $value): bool => $value !== null && $value !== '');
    }

    /** @param array<string, mixed> $cells */
    public function matches(array $cells): bool
    {
        return ($this->branch === '' || $this->branch === self::branchKey($cells['branch'] ?? null))
            && ($this->advance === null || $this->advance->matches($cells['advance_flag'] ?? null, $cells['advance'] ?? null));
    }
}
