<?php

namespace App\Livewire;

use App\Enums\PayrollAdvanceFilter;
use App\Models\PayrollRun;
use App\Services\GeneratedPayrollWorkbook;
use App\Services\MonthlyPayrollPeriod;
use App\Services\MonthlyPayrollUpload;
use App\Services\OperatingCompany;
use App\Services\PayrollCalculation;
use App\Services\PayrollRowFilter;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

final class MonthlyPayroll extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    #[Locked]
    public ?string $month = null;

    #[Url(except: '')]
    public string $branch = '';

    #[Url(except: '')]
    public string $advance = '';

    public function boot(): void
    {
        Gate::authorize('payroll.view');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->imports()
                ->orderByDesc('periods.year')->orderByDesc('periods.month')->orderByDesc('payroll_runs.run_version'))
            ->columns([
                TextColumn::make('month')->label('Período')->formatStateUsing(
                    fn (PayrollRun $record): string => ucfirst(CarbonImmutable::create($record->year, $record->month, 1)->settings(['locale' => 'es'])->isoFormat('MMMM YYYY')),
                ),
                TextColumn::make('run_version')->label('Versión'),
                TextColumn::make('original_filename')->label('Archivo original')->visible(fn (): bool => Gate::allows('payroll.report')),
            ])
            ->headerActions([$this->initialUploadAction()])
            ->recordActions([
                Action::make('view')->label('Ver')->icon('heroicon-o-eye')
                    ->authorize('payroll.report')
                    ->url(fn (PayrollRun $record): string => route('admin.payroll.show', $record->id)),
                Action::make('report')->label('Descargar Excel')->icon('heroicon-o-arrow-down-tray')
                    ->authorize('payroll.report')
                    ->url(fn (PayrollRun $record): string => route('admin.payroll.report', ['run' => $record->id, 'vista' => 'inicio'])),
            ])
            ->emptyStateHeading('Todavía no hay planillas importadas.');
    }

    /** @return Builder<PayrollRun> */
    private function imports(): Builder
    {
        return PayrollRun::query()
            ->join('payroll_periods as periods', 'periods.id', '=', 'payroll_runs.period_id')
            ->join('import_batches as source', fn (JoinClause $join) => $join
                ->on('source.id', '=', 'payroll_runs.source_import_batch_id')
                ->on('source.company_id', '=', 'periods.company_id')
                ->where('source.source_format', 'xlsx')->whereNotNull('source.storage_path'))
            ->where('periods.company_id', app(OperatingCompany::class)->id())
            ->select(['payroll_runs.*', 'periods.year', 'periods.month', 'source.original_filename']);
    }

    private function initialUploadAction(): Action
    {
        return Action::make('import')->label('Importar Excel inicial')->icon('heroicon-o-arrow-up-tray')
            ->authorize('payroll.import')
            ->visible(fn (): bool => app(MonthlyPayrollUpload::class)->openingBatch(app(OperatingCompany::class)->id()) === null)
            ->schema([
                TextInput::make('period')->label('Mes de la planilla')->type('month')->required()->rules(['date_format:Y-m']),
                FileUpload::make('file')->label('Archivo Excel')->helperText('Usa el formato PLANILLA DE SUELDOS DATA PLANA (.xlsx).')
                    ->required()->storeFiles(false)->maxSize(10240)->rules(['mimes:xlsx']),
            ])
            ->action(function (array $data): void {
                Gate::authorize('payroll.import');
                try {
                    app(MonthlyPayrollUpload::class)->import($data['file'], app(OperatingCompany::class)->id(), (int) auth()->id(), $data['period']);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title('La carga inicial se completó correctamente.')->send();
            });
    }

    public function closeMonthAction(): Action
    {
        return Action::make('closeMonth')->label('Cerrar mes')->color('warning')->icon('heroicon-o-lock-closed')
            ->authorize('payroll.close')
            ->requiresConfirmation()
            ->modalHeading(fn (): string => 'Cerrar '.$this->monthLabel())
            ->modalDescription(function (): string {
                $preview = $this->preview();
                $coverage = $preview['through'] === null ? 'No hay asistencia cargada.' : 'Asistencia hasta el '.$preview['through'].'.';

                return "Al confirmar, se fijarán los importes de este mes y ya no se podrán editar. {$coverage} "
                    ."Días por revisar: {$preview['review']}. Empleados sin registros de asistencia: {$preview['missing_attendance']}.";
            })
            ->modalSubmitActionLabel('Cerrar mes y fijar importes')
            ->action(function (array $arguments): void {
                Gate::authorize('payroll.close');
                $payroll = app(MonthlyPayrollPeriod::class);
                try {
                    $payroll->close(app(OperatingCompany::class)->id(), $payroll->start($this->selectedMonth()), (int) auth()->id(), (string) ($arguments['fingerprint'] ?? ''));
                } catch (ValidationException $exception) {
                    Notification::make()->warning()->title($exception->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title('El mes se cerró correctamente.')->send();
            });
    }

    public function reopenMonthAction(): Action
    {
        return Action::make('reopenMonth')->authorize('payroll.reopen')
            ->modalHeading(fn (): string => 'Reabrir '.$this->monthLabel())
            ->modalDescription('La planilla se recalculará con los datos disponibles del mes y admitirá cambios. Si ya hubo un cierre, se conservará esa versión.')
            ->modalSubmitActionLabel('Reabrir planilla')
            ->schema([Textarea::make('reason')->label('Motivo de reapertura')->required()->maxLength(2000)])
            ->action(function (array $data, Action $action): void {
                Gate::authorize('payroll.reopen');
                $payroll = app(MonthlyPayrollPeriod::class);
                try {
                    $payroll->reopen(app(OperatingCompany::class)->id(), $payroll->start($this->selectedMonth()),
                        (int) auth()->id(), $data['reason']);
                } catch (ValidationException $exception) {
                    Notification::make()->warning()->title($exception->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()->title('La planilla se reabrió.')->send();
            });
    }

    public function uploadCommissionsAction(): Action
    {
        return Action::make('uploadCommissions')
            ->authorize('access.manage')
            ->modalHeading(fn (): string => 'Cargar comisiones de '.$this->monthLabel())
            ->modalDescription('El archivo reemplazará la carga de comisiones vigente de este mes.')
            ->modalSubmitActionLabel('Subir documento')
            ->schema([
                FileUpload::make('file')->label('Archivo Excel')
                    ->helperText('Usa el formato de comisiones con las columnas «cod empleado» y «sueldo total».')
                    ->required()->storeFiles(false)->maxSize(10240)->rules(['mimes:xlsx']),
            ])
            ->action(function (array $data, Action $action): void {
                Gate::authorize('access.manage');
                $payroll = app(MonthlyPayrollPeriod::class);
                try {
                    $payroll->importCommissions($data['file'], app(OperatingCompany::class)->id(),
                        $payroll->start($this->selectedMonth()), (int) auth()->id());
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()->title('Comisiones cargadas.')->send();
            });
    }

    public function editInputsAction(): Action
    {
        $fields = [];
        foreach (PayrollCalculation::MONTHLY_FIELDS as $key => $label) {
            $maximum = match ($key) {
                'paid_days', 'sunday_days' => 30,
                'extra_hours' => 744,
                default => 999999999999.99,
            };
            $minimum = in_array($key, ['other_bonuses', 'other_deductions'], true) ? -$maximum : 0;
            $field = $this->decimalField($key, $label, $maximum)->minValue($minimum);
            if ($key === 'paid_days') {
                $field->helperText('Deja el campo vacío para usar los días calculados según las fechas de alta y baja.');
            }
            if ($key === 'other_bonuses') {
                $field->helperText('Si hay una comisión importada, ingresa el total de la comisión y los bonos extra.');
            }
            if ($key === 'advance') {
                $field->helperText('Al guardar un importe, también se actualiza el anticipo habitual en la ficha del empleado.');
            }
            $fields[] = $field;
        }
        $fields[] = Textarea::make('notes')->label('Observaciones')->maxLength(500)->columnSpanFull();

        return Action::make('editInputs')->label('Editar novedades')->authorize('payroll.edit')
            ->modalHeading(fn (array $arguments): string => 'Novedades · '.$this->row($arguments)['cells']['name'])
            ->modalDescription(fn (array $arguments): string => 'Días pagados según las fechas de alta y baja: '.$this->row($arguments)['default_days'].'.')
            ->schema([Grid::make(2)->schema($fields)])
            ->fillForm(fn (array $arguments): array => $this->row($arguments)['inputs'])
            ->modalSubmitActionLabel('Guardar novedades')
            ->action(function (array $arguments, array $data): void {
                $this->saveInputs($arguments, $data);
            });
    }

    public function excludeEmployeeAction(): Action
    {
        return Action::make('excludeEmployee')->label('Quitar empleado')->color('danger')
            ->authorize('payroll.edit')->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => 'Quitar a '.$this->row($arguments)['cells']['name'])
            ->modalDescription('El empleado saldrá de la planilla de este mes. Puedes volver a agregarlo con sus ajustes guardados.')
            ->modalSubmitActionLabel('Quitar de la planilla')
            ->action(function (array $arguments): void {
                $this->changeEmployeeInclusion((int) ($arguments['employee'] ?? 0), excluded: true);
            });
    }

    public function restoreEmployeeAction(): Action
    {
        return Action::make('restoreEmployee')->label('Volver a agregar empleado')
            ->authorize('payroll.edit')
            ->schema([
                Select::make('employee')->label('Empleado quitado de esta planilla')->searchable()->required()
                    ->options(function (): array {
                        $payroll = app(MonthlyPayrollPeriod::class);

                        return $payroll->excludedEmployees(app(OperatingCompany::class)->id(), $payroll->start($this->selectedMonth()));
                    }),
            ])
            ->modalSubmitActionLabel('Agregar a la planilla')
            ->action(function (array $data): void {
                $this->changeEmployeeInclusion((int) $data['employee'], excluded: false);
            });
    }

    private function changeEmployeeInclusion(int $employeeId, bool $excluded): void
    {
        Gate::authorize('payroll.edit');
        $payroll = app(MonthlyPayrollPeriod::class);
        try {
            $payroll->setEmployeeExcluded(app(OperatingCompany::class)->id(), $payroll->start($this->selectedMonth()),
                $employeeId, (int) auth()->id(), $excluded);
        } catch (ValidationException $exception) {
            Notification::make()->warning()->title($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()->title($excluded ? 'Empleado quitado de la planilla.' : 'Empleado agregado a la planilla.')->send();
    }

    public function editCellAction(): Action
    {
        return Action::make('editCell')->authorize('payroll.edit')
            ->modalHeading(fn (array $arguments): string => 'Editar '.GeneratedPayrollWorkbook::COLUMNS[$this->cellField($arguments)])
            ->modalDescription(function (array $arguments): string {
                $row = $this->row($arguments);
                $field = $this->cellField($arguments);
                $current = $row['cells'][$field] ?? '—';
                $description = $row['cells']['name'].' · Valor actual '.$current.'.';

                if ($field === 'absence_discount') {
                    return $description.' Deja el campo vacío para aplicar el cálculo automático. Una nueva carga de asistencia reemplazará este ajuste.';
                }

                if ($field === 'other_bonuses' && ($row['commission_amount'] ?? null) !== null) {
                    return $description.' Importe del Excel vigente: '.$row['commission_amount'].'. Si hay bonos extra, ingresa la suma de la comisión y los bonos. Deja el campo vacío para recuperar el importe del Excel.';
                }
                if ($field === 'advance') {
                    return $description.' Al guardar un importe, también se actualiza el anticipo habitual en la ficha del empleado. Deja el campo vacío para usar el importe de la ficha.';
                }

                return $field === 'advance_flag' ? $description : $description.' Deja el campo vacío para recuperar el valor automático o de la ficha.';
            })
            ->schema(function (array $arguments): array {
                $field = $this->cellField($arguments);
                if ($field === 'advance_flag') {
                    return [ToggleButtons::make('value')->label('Valor para este mes')
                        ->options(GeneratedPayrollWorkbook::ADVANCE_OPTIONS)->grouped()->required()];
                }

                $input = $field === 'notes'
                    ? Textarea::make('value')
                    : TextInput::make('value')->type(GeneratedPayrollWorkbook::cellInputType($field))->step('any');

                $payroll = app(MonthlyPayrollPeriod::class);
                $approvedPrecision = $payroll->approvedPrecision(app(OperatingCompany::class)->id(), $payroll->start($this->selectedMonth()));

                return [$input->label('Valor para este mes')->rules(GeneratedPayrollWorkbook::cellRules($field, $approvedPrecision))];
            })
            ->fillForm(function (array $arguments): array {
                $row = $this->row($arguments);
                $field = $this->cellField($arguments);
                if ($field === 'advance_flag') {
                    return ['value' => GeneratedPayrollWorkbook::advanceOption($row['cells'][$field] ?? null)];
                }

                return ['value' => $row['inputs'][$field] ?? null];
            })
            ->modalSubmitActionLabel('Guardar celda')
            ->extraModalFooterActions(fn (array $arguments): array => match ($this->cellField($arguments)) {
                'other' => [$this->editInputsAction()->color('gray')->arguments(['employee' => $arguments['employee']])],
                default => [],
            })
            ->action(function (array $arguments, array $data): void {
                Gate::authorize('payroll.edit');
                $payroll = app(MonthlyPayrollPeriod::class);
                try {
                    $payroll->saveCell(app(OperatingCompany::class)->id(), $payroll->start($this->selectedMonth()),
                        (int) ($arguments['employee'] ?? 0), (int) auth()->id(), $this->cellField($arguments), $data['value'] ?? null);
                } catch (ValidationException $exception) {
                    Notification::make()->warning()->title($exception->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title('Celda guardada.')->send();
            });
    }

    public function render(): View
    {
        if ($this->month === null) {
            return view('livewire.monthly-payroll-imports');
        }

        $payroll = app(MonthlyPayrollPeriod::class);
        $start = $payroll->start($this->month);
        $preview = $this->preview();
        $canSeeDetails = Gate::any(['payroll.report', 'payroll.edit', 'payroll.close']);
        $isEditable = in_array($preview['status'], ['open', 'reopened'], true);
        $canManageEmployees = $isEditable && Gate::allows('payroll.edit');
        $branches = [];
        $rows = [];
        $filter = new PayrollRowFilter($this->branch, PayrollAdvanceFilter::tryFrom($this->advance));
        if ($canSeeDetails) {
            foreach ($preview['rows'] as $row) {
                $cells = $row['cells'];
                $branch = trim($cells['branch'] ?? '');
                $key = PayrollRowFilter::branchKey($branch);
                if ($key !== '') {
                    $branches[$key] ??= $branch;
                }
                if ($filter->matches($cells)) {
                    $rows[] = $row;
                }
            }
            asort($branches, SORT_NATURAL | SORT_FLAG_CASE);
        }

        return view('livewire.monthly-payroll', [
            'preview' => $preview,
            'commissionHistory' => Gate::allows('access.manage') ? $payroll->commissionHistory(app(OperatingCompany::class)->id(), $start) : [],
            'monthLabel' => $this->monthLabel(),
            'canSeeDetails' => $canSeeDetails,
            'isEditable' => $isEditable,
            'canManageEmployees' => $canManageEmployees,
            'hasExcludedEmployees' => $canManageEmployees && $payroll->excludedEmployees(app(OperatingCompany::class)->id(), $start) !== [],
            'deadline' => $payroll->deadline($start)->format('d/m/Y'),
            'fingerprint' => $isEditable ? $payroll->fingerprint($preview) : '',
            'columns' => GeneratedPayrollWorkbook::COLUMNS,
            'branches' => $branches,
            'advanceOptions' => PayrollAdvanceFilter::options(),
            'filterQuery' => $filter->query(),
            'filtered' => $filter->query() !== [],
            'rows' => $rows,
            'totals' => app(GeneratedPayrollWorkbook::class)->totals($rows),
        ]);
    }

    /** @return array<string, mixed> */
    private function preview(): array
    {
        $payroll = app(MonthlyPayrollPeriod::class);

        return $payroll->preview(app(OperatingCompany::class)->id(), $payroll->start($this->selectedMonth()));
    }

    private function monthLabel(): string
    {
        return app(MonthlyPayrollPeriod::class)->start($this->selectedMonth())->settings(['locale' => 'es'])->isoFormat('MMMM [de] YYYY');
    }

    private function selectedMonth(): string
    {
        abort_if($this->month === null, 404);

        return $this->month;
    }

    /** @param array<string, mixed> $arguments */
    private function cellField(array $arguments): string
    {
        $field = $arguments['field'] ?? null;
        abort_unless(is_string($field) && GeneratedPayrollWorkbook::isEditable($field), 404);

        return $field;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function row(array $arguments): array
    {
        $preview = $this->preview();
        abort_unless(in_array($preview['status'], ['open', 'reopened'], true), 404);
        foreach ($preview['rows'] as $row) {
            if ($row['employee_id'] === (int) ($arguments['employee'] ?? 0)) {
                return $row;
            }
        }

        abort(404);
    }

    private function decimalField(string $key, string $label, float $max): TextInput
    {
        return TextInput::make($key)->label($label)->type('number')->inputMode('decimal')->rule('numeric')->minValue(0)->maxValue($max)
            ->rules(['decimal:0,2'])->step('0.01');
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $data
     */
    private function saveInputs(array $arguments, array $data): void
    {
        Gate::authorize('payroll.edit');
        $payroll = app(MonthlyPayrollPeriod::class);
        $company = app(OperatingCompany::class)->id();
        $start = $payroll->start($this->selectedMonth());
        $employee = (int) ($arguments['employee'] ?? 0);
        try {
            $payroll->saveInputs($company, $start, $employee, (int) auth()->id(), $data);
        } catch (ValidationException $exception) {
            Notification::make()->warning()->title($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()->title('Los cambios se guardaron.')->send();
    }
}
