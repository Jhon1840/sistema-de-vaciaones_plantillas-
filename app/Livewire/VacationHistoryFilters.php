<?php

namespace App\Livewire;

use App\Services\EmployeeDirectory;
use App\Services\OperatingCompany;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * @property-read Schema $form
 */
final class VacationHistoryFilters extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    /** @var array<string, mixed> */
    public array $data = [];

    public function boot(): void
    {
        Gate::authorize('leave.view');
    }

    /** @param array<string, mixed> $filters */
    public function mount(array $filters): void
    {
        $this->form->fill($filters);
    }

    public function form(Schema $schema): Schema
    {
        $companyId = app(OperatingCompany::class)->id();
        $directory = app(EmployeeDirectory::class);

        return $schema->components([
            Select::make('employee')
                ->label('Empleado')
                ->placeholder('Todos los empleados')
                ->searchable()
                ->searchPrompt('Escribe un nombre o código')
                ->searchingMessage('Buscando empleados…')
                ->noSearchResultsMessage('No se encontraron empleados')
                ->searchDebounce(300)
                ->getSearchResultsUsing(fn (string $search): array => $directory->searchOptions($companyId, $search))
                ->getOptionLabelUsing(fn (string $value): ?string => ctype_digit($value) ? $directory->optionLabel($companyId, (int) $value) : null)
                ->columnSpan(['lg' => 2]),
            Select::make('branch')->label('Sucursal')->placeholder('Todas')
                ->options(fn (): array => DB::table('branches')->where('company_id', $companyId)->orderBy('name')->pluck('name', 'id')->all()),
            DatePicker::make('from')->label('Desde'),
            DatePicker::make('to')->label('Hasta')
                ->afterOrEqual(fn (Get $get): ?string => filled($get('from')) ? 'from' : null),
        ])->columns(['md' => 2, 'lg' => 5])->statePath('data');
    }

    public function apply(): void
    {
        $this->redirectRoute('admin.leave.vacation-history', array_filter($this->form->getState(), filled(...)));
    }

    public function render(): View
    {
        return view('livewire.vacation-history-filters');
    }
}
