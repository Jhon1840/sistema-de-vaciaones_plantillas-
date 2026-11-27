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
 */
final class PayrollRun extends Model {}
