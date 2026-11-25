<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $period_id
 * @property int $year
 * @property int $month
 * @property int $run_version
 * @property string $status
 * @property string $period_status
 * @property bool $latest
 * @property int|null $source_workbook_id
 */
final class PayrollRun extends Model
{
    protected function casts(): array
    {
        return ['latest' => 'boolean'];
    }
}
