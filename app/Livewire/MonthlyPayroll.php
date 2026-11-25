<?php

namespace App\Livewire;

use App\Models\PayrollRun;
use App\Services\MonthlyPayrollPeriod;
use App\Services\MonthlyPayrollUpload;
use App\Services\OperatingCompany;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

final class MonthlyPayroll extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    public function boot(): void
    {
        Gate::authorize('payroll.view');
    }

    public function table(Table $table): Table
    {
        $companyId = app(OperatingCompany::class)->id();

        return $table
            ->query(PayrollRun::query()
                ->join('payroll_periods as periods', 'periods.id', '=', 'payroll_runs.period_id')
                ->leftJoin('import_batches as source', fn (JoinClause $join) => $join
                    ->on('source.id', '=', 'payroll_runs.source_import_batch_id')
                    ->on('source.company_id', '=', 'periods.company_id')
                    ->where('source.source_format', 'xlsx')->whereNotNull('source.storage_path'))
                ->where('periods.company_id', $companyId)
                ->select(['payroll_runs.*', 'periods.year', 'periods.month', 'periods.status as period_status', 'source.id as source_workbook_id'])
                ->selectRaw('payroll_runs.run_version = (select max(r.run_version) from payroll_runs as r where r.period_id = payroll_runs.period_id) as latest')
                ->orderByDesc('periods.year')->orderByDesc('periods.month')->orderByDesc('payroll_runs.run_version'))
            ->columns([
                TextColumn::make('month')->label('Período')->formatStateUsing(
                    fn (PayrollRun $record): string => ucfirst(CarbonImmutable::create($record->year, $record->month, 1)->settings(['locale' => 'es'])->isoFormat('MMMM YYYY')),
                ),
                TextColumn::make('run_version')->label('Versión'),
                TextColumn::make('status')->label('Estado de la versión')->badge()
                    ->formatStateUsing(fn (string $state): string => __('workforce.payroll.'.strtolower($state)))
                    ->color(fn (string $state): string => $state === 'CLOSED' ? 'success' : 'gray'),
                TextColumn::make('period_status')->label('Estado del período')
                    ->formatStateUsing(fn (string $state): string => __('workforce.payroll.'.strtolower($state))),
            ])
            ->headerActions([$this->importAction()])
            ->recordActions([
                Action::make('view')->label('Ver')->icon('heroicon-o-eye')
                    ->authorize('payroll.report')
                    ->visible(fn (PayrollRun $record): bool => $record->source_workbook_id !== null)
                    ->url(fn (PayrollRun $record): string => route('admin.payroll.show', $record->id)),
                Action::make('report')->label('Descargar Excel')->icon('heroicon-o-arrow-down-tray')
                    ->authorize('payroll.report')
                    ->visible(fn (PayrollRun $record): bool => $record->source_workbook_id !== null)
                    ->url(fn (PayrollRun $record): string => route('admin.payroll.report', ['run' => $record->id, 'vista' => 'inicio'])),
                Action::make('close')->label('Cerrar período')->color('warning')
                    ->authorize('payroll.close')
                    ->visible(fn (PayrollRun $record): bool => $record->latest && $record->status === 'DRAFT' && $record->period_status === 'OPEN')
                    ->requiresConfirmation()
                    ->action(function (PayrollRun $record): void {
                        Gate::authorize('payroll.close');
                        try {
                            app(MonthlyPayrollPeriod::class)->close($record->period_id, $record->id, (int) auth()->id());
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title($exception->getMessage())->send();

                            return;
                        }

                        Notification::make()->success()->title('El período se cerró correctamente.')->send();
                    }),
            ])
            ->emptyStateHeading('Todavía no hay planillas importadas.');
    }

    private function importAction(): Action
    {
        return Action::make('import')->label('Importar Excel')->icon('heroicon-o-arrow-up-tray')
            ->authorize('payroll.import')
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

                Notification::make()->success()->title('La planilla mensual se importó correctamente.')->send();
            });
    }

    public function render(): View
    {
        return view('livewire.monthly-payroll');
    }
}
