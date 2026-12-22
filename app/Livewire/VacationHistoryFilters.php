<?php

namespace App\Livewire;

use App\Services\EmployeeDirectory;
use App\Services\OperatingCompany;
use App\Support\WorkforceDatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * @property-read Schema $form
 */
final class VacationHistoryFilters extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    /** @var array<string, mixed> */
    public array $data = [];

    #[Locked]
    public bool $report = false;

    public function boot(): void
    {
        Gate::authorize('leave.view');
    }

    /** @param array<string, mixed> $filters */
    public function mount(array $filters, bool $report = false): void
    {
        $this->report = $report;
        $this->form->fill($filters);
    }

    public function form(Schema $schema): Schema
    {
        $companyId = app(OperatingCompany::class)->id();
        $directory = app(EmployeeDirectory::class);

        return $schema->components([
            Select::make('employee')
                ->label('Empleado')
                ->placeholder($this->report ? 'Buscar por nombre o código' : 'Todos los empleados')
                ->required($this->report)
                ->searchable()
                ->searchPrompt('Escribe un nombre o código')
                ->searchingMessage('Buscando empleados…')
                ->noSearchResultsMessage('No se encontraron empleados')
                ->searchDebounce(300)
                ->getSearchResultsUsing(fn (string $search): array => $directory->searchOptions($companyId, $search))
                ->getOptionLabelUsing(fn (string $value): ?string => ctype_digit($value) ? $directory->optionLabel($companyId, (int) $value) : null)
                ->columnSpan(['lg' => 2]),
            Select::make('branch')->label('Sucursal')->placeholder('Todas')
                ->hidden($this->report)
                ->options(fn (): array => DB::table('branches')->where('company_id', $companyId)->orderBy('name')->pluck('name', 'id')->all()),
            WorkforceDatePicker::make('from')->label('Desde')->required($this->report),
            WorkforceDatePicker::make('to')->label('Hasta')->required($this->report)
                ->validationMessages(['after_or_equal' => 'La fecha final debe ser igual o posterior a la fecha inicial.'])
                ->afterOrEqual(fn (Get $get): ?string => filled($get('from')) ? 'from' : null),
        ])->columns(['md' => 2, 'lg' => $this->report ? 4 : 5])->statePath('data');
    }

    public function apply(): void
    {
        $this->redirectRoute($this->report ? 'admin.leave.vacation-report' : 'admin.leave.vacation-history',
            array_filter($this->form->getState(), filled(...)));
    }

    public function render(): View
    {
        return view('livewire.vacation-history-filters');
    }
}
