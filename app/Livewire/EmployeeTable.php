<?php

namespace App\Livewire;

use App\Services\EmployeeDirectory;
use App\Services\OperatingCompany;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use stdClass;

final class EmployeeTable extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    private const SORT_KEYS = [
        'employee_code' => 'code',
        'full_name' => 'name',
        'branch' => 'branch',
        'position' => 'position',
        'status' => 'status',
    ];

    /** @var array{state?: string, sort?: string, direction?: string, branch?: int|string|null, q?: string|null, per_page?: int|string|null} */
    #[Locked]
    public array $filters = [];

    /** @var LengthAwarePaginator<int, stdClass>|null */
    protected ?LengthAwarePaginator $initialPage = null;

    public function boot(): void
    {
        Gate::authorize('employees.view');
    }

    /**
     * @param  array{state?: string, sort: string, direction: string, branch?: int|string|null, q?: string|null, per_page?: int|string|null}  $filters
     * @param  LengthAwarePaginator<int, stdClass>  $employees
     */
    public function mount(array $filters, LengthAwarePaginator $employees): void
    {
        $this->filters = $filters;
        $this->initialPage = $employees;
        $this->tableSort = array_flip(self::SORT_KEYS)[$filters['sort']].':'.$filters['direction'];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (?string $sortColumn, ?string $sortDirection, int $page, int $recordsPerPage): LengthAwarePaginator {
                $sort = self::SORT_KEYS[$sortColumn ?? 'employee_code'] ?? 'code';
                $direction = $sortDirection === 'desc' ? 'desc' : 'asc';
                $records = $this->initialPage ?? app(EmployeeDirectory::class)->paginate(
                    app(OperatingCompany::class)->id(), $this->filters, $this->filters['state'] ?? 'current',
                    $sort, $direction, $recordsPerPage, max(1, $page),
                );
                $records = clone $records;

                return $records->setCollection($records->getCollection()->mapWithKeys(fn (stdClass $employee): array => [
                    $employee->id => (array) $employee,
                ]));
            })
            ->recordUrl(fn (array $record): string => route('admin.employees.show', $record['id']))
            ->columns([
                TextColumn::make('employee_code')->label('Código')->sortable(),
                TextColumn::make('full_name')->label('Nombre')->sortable(),
                TextColumn::make('branch')->label('Sucursal')->placeholder('—')->sortable(),
                TextColumn::make('position')->label('Cargo')->placeholder('—')->sortable(),
                TextColumn::make('status')->label('Estado')->sortable()->badge()
                    ->formatStateUsing(fn (string $state, array $record): string => $record['archived_at'] ? 'Archivado' : (['ACTIVE' => 'Activo', 'INACTIVE' => 'Inactivo'][$state] ?? $state))
                    ->color(fn (string $state, array $record): string => $record['archived_at'] ? 'gray' : ($state === 'ACTIVE' ? 'success' : 'warning')),
            ])
            ->paginated(EmployeeDirectory::PAGE_SIZES)
            ->defaultPaginationPageOption((int) ($this->filters['per_page'] ?? 20))
            ->persistRecordsPerPageInSession(false)
            ->emptyStateHeading('No se encontraron empleados.');
    }

    public function render(): View
    {
        return view('livewire.employee-table');
    }
}
