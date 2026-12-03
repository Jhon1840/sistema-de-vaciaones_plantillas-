<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use stdClass;

final class VacationSlip
{
    private const ZONE = 'America/La_Paz';

    public function render(stdClass $record, string $printedBy): string
    {
        $submitted = $this->date($record->submitted_at);
        $decided = $this->date($record->decided_at);
        $seniority = $this->date($record->seniority_date ?? $record->hire_date);
        $service = $seniority && $submitted && $seniority <= $submitted ? $seniority->diff($submitted) : null;
        $days = DB::table('leave_request_days')->where('request_id', $record->id)
            ->where('charge_days', '>', 0)->orderBy('work_date')->get(['work_date', 'charge_days'])
            ->map(function (object $day): array {
                $date = CarbonImmutable::parse($day->work_date, self::ZONE);
                $date->locale('es');

                return ['date' => $date->format('d/m/Y'), 'weekday' => ucfirst($date->isoFormat('dddd')), 'charge' => $day->charge_days];
            });

        $formatDate = fn (?string $value): string => $this->date($value)?->format('d/m/Y') ?? '—';
        $pdf = new Dompdf;
        $pdf->setPaper('letter');
        $pdf->loadHtml(view('admin.leave.vacation-slip', [
            'record' => $record,
            'logo' => base64_encode(File::get(public_path('brand/latco-print.jpg'))),
            'printedAt' => now(self::ZONE),
            'printedBy' => $printedBy,
            'formatDate' => $formatDate,
            'seniority' => $service?->format('%y años, %m meses y %d días'),
            'balances' => $this->balances((int) $record->employee_id, (int) $record->id, $decided),
            'days' => $days,
        ])->render(), 'UTF-8');
        $pdf->render();
        $canvas = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Serif', 'normal');
        $canvas->page_text(278, 779, 'Página {PAGE_NUM}-{PAGE_COUNT}', $font, 6);

        return $pdf->output();
    }

    /** @return array{earned: float, used: float, balance: float}|null */
    private function balances(int $employeeId, int $requestId, ?CarbonImmutable $decided): ?array
    {
        if ($decided === null) {
            return null;
        }

        $ledger = DB::table('vacation_ledger')->where('employee_id', $employeeId);
        $approvalEntry = (clone $ledger)->where('source_key', 'leave-approval:'.$requestId)->value('id');
        $ledger->where('entry_date', '<=', $decided->toDateString());

        if ($approvalEntry !== null) {
            $ledger->where('id', '<=', $approvalEntry);
        } else {
            $ledger->where('recorded_at', '<=', $decided->utc()->toDateTimeString());
        }

        $totals = $ledger->selectRaw(
            "coalesce(sum(delta_days), 0) as balance, coalesce(-sum(delta_days) filter (where entry_type in ('leave_approved', 'leave_cancelled', 'leave_edited')), 0) as used"
        )->first();
        $balance = (float) $totals->balance;
        $used = (float) $totals->used;

        return ['earned' => $balance + $used, 'used' => $used, 'balance' => $balance];
    }

    private function date(?string $value): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse($value, self::ZONE);
    }
}
