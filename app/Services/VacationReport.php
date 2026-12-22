<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class VacationReport
{
    public const HEADERS = ['Nro Doc', 'Motivo', 'Fecha', 'Vacación', 'Tomada', 'Saldo', 'Comentario'];

    /** @return list<array{string, string, string, float, float, float, string}> */
    public function rows(int $employee, string $from, string $to): array
    {
        // Replace approval-time charges and their reversals with the current approved work dates.
        $credits = DB::query()->fromSub(VacationMovements::query(), 'v')
            ->where('v.employee_id', $employee)->where('v.entry_date', '<=', $to)
            ->whereNotIn('v.entry_type', ['leave_approved', 'leave_cancelled', 'leave_edited'])
            ->select(['v.id', 'v.entry_date', 'v.entry_type', 'v.delta_days', 'v.note'])
            ->selectRaw('null as request_no, null as reason, 0 as priority');

        $days = DB::table('leave_requests as r')
            ->join('leave_request_types as t', 't.id', 'r.request_type_id')
            ->join('leave_request_days as d', 'd.request_id', 'r.id')
            ->leftJoin('leave_reasons as m', 'm.id', 'r.reason_id')
            ->where('r.employee_id', $employee)->where('t.code', 'vacation')->where('r.state', 'approved')
            ->where('d.charge_days', '>', 0)->where('d.work_date', '<=', $to)
            ->selectRaw("d.id, d.work_date, 'taken', -d.charge_days, r.applicant_comment, r.request_no, m.name, 1");

        $events = $credits->unionAll($days)->orderBy('entry_date')->orderBy('priority')->orderBy('id')->get();
        $earned = $used = 0;
        $openingCredit = $openingDebit = 0;
        $hasPrevious = false;
        $rows = [];
        foreach ($events as $event) {
            $delta = (int) round((float) $event->delta_days * 100);
            $taken = $event->entry_type === 'taken';
            $credit = $taken ? 0 : $delta;
            $debit = $taken ? -$delta : 0;
            $earned += $credit;
            $used += $debit;
            if ($event->entry_date < $from) {
                $hasPrevious = true;
                $openingCredit = $earned;
                $openingDebit = $used;

                continue;
            }

            [$reason, $comment] = match ($event->entry_type) {
                'OPENING_BALANCE' => ['SALDO INICIAL', 'Saldo inicial'],
                'Vacacion anual' => ['VACACIÓN GANADA', 'Vacacion anual'],
                'taken' => [$event->reason ?? 'Vacaciones', $event->note ?: 'Vacación tomada'],
                default => ['Ajuste', $event->note ?? ''],
            };
            $rows[] = [$event->request_no ?? '', $reason, CarbonImmutable::parse($event->entry_date)->format('d/m/Y'),
                $credit / 100.0, $debit / 100.0, ($earned - $used) / 100.0, $comment];
        }

        if ($hasPrevious || ($rows[0][1] ?? null) !== 'SALDO INICIAL') {
            array_unshift($rows, ['', 'SALDO INICIAL', CarbonImmutable::parse($from)->subDay()->format('d/m/Y'),
                $openingCredit / 100.0, $openingDebit / 100.0, ($openingCredit - $openingDebit) / 100.0, 'Saldo inicial']);
        }

        return $rows;
    }
}
