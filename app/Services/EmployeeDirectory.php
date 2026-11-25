<?php

namespace App\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final class EmployeeDirectory
{
    private const FULL_NAME = "coalesce(p.full_name, concat_ws(' ', e.first_surname, e.second_surname, e.first_name, e.middle_name))";

    public const SORT_COLUMNS = [
        'code' => 'e.employee_code',
        'name' => self::FULL_NAME,
        'branch' => 'b.name',
        'position' => 'j.name',
        'status' => "case when e.archived_at is not null then 'ARCHIVED' else e.status end",
    ];

    public const PAGE_SIZES = [10, 20, 50, 100];

    /** @return array<int, string> */
    public function searchOptions(int $companyId, string $search): array
    {
        $search = trim($search);
        if ($search === '') {
            return [];
        }

        $needle = '%'.addcslashes(mb_substr($search, 0, 100), '\\%_').'%';

        return $this->optionQuery($companyId)
            ->where(fn (Builder $query) => $query->where('e.employee_code', 'ilike', $needle)
                ->orWhereRaw(self::FULL_NAME.' ilike ?', [$needle]))
            ->orderBy('label')->orderBy('e.id')->limit(25)->pluck('label', 'e.id')->all();
    }

    public function optionLabel(int $companyId, int $employeeId): ?string
    {
        return $this->optionQuery($companyId)->where('e.id', $employeeId)->first()?->label;
    }

    private function optionQuery(int $companyId): Builder
    {
        return DB::table('employees as e')->leftJoin('employee_profiles as p', 'p.employee_id', '=', 'e.id')
            ->where('e.company_id', $companyId)->select('e.id')
            ->selectRaw(self::FULL_NAME." || ' · ' || e.employee_code as label");
    }

    /**
     * @param  array{branch?: int|string|null, q?: string|null}  $filter
     * @param  'asc'|'desc'  $direction
     * @return LengthAwarePaginator<int, stdClass>
     */
    public function paginate(int $companyId, array $filter, string $state, string $sort, string $direction, int $perPage, ?int $page = null): LengthAwarePaginator
    {
        $query = DB::table('employees as e')->leftJoin('employee_profiles as p', 'p.employee_id', '=', 'e.id')
            ->leftJoin('branches as b', 'b.id', '=', 'p.branch_id')
            ->leftJoin('positions as j', 'j.id', '=', 'p.position_id')
            ->where('e.company_id', $companyId);
        if ($state === 'archived') {
            $query->whereNotNull('e.archived_at');
        } elseif ($state !== 'all') {
            $query->whereNull('e.archived_at');
            if ($state !== 'current') {
                $query->where('e.status', $state);
            }
        }
        if (isset($filter['branch'])) {
            $query->where('p.branch_id', $filter['branch']);
        }
        if (isset($filter['q'])) {
            $needle = '%'.addcslashes(mb_strtolower($filter['q']), '\\%_').'%';
            $query->where(fn ($search) => $search->whereRaw('lower(e.employee_code) like ?', [$needle])
                ->orWhereRaw('lower('.self::FULL_NAME.') like ?', [$needle]));
        }

        return $query->orderBy(DB::raw(self::SORT_COLUMNS[$sort]), $direction)->orderBy('e.id')
            ->select(['e.id', 'e.employee_code', 'e.status', 'e.archived_at', 'b.name as branch', 'j.name as position'])
            ->selectRaw(self::FULL_NAME.' as full_name')->paginate($perPage, page: $page)->onEachSide(1)->withQueryString();
    }
}
