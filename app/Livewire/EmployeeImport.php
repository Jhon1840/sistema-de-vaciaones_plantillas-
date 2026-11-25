<?php

namespace App\Livewire;

use App\Models\User;
use App\Services\EmployeeImportService;
use App\Services\OperatingCompany;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * @property-read Schema $form
 */
final class EmployeeImport extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    /** @var array<string, mixed> */
    public array $data = [];

    public function boot(): void
    {
        Gate::authorize('employees.import');
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            FileUpload::make('file')->label('Archivo Excel')->required()->maxSize(10240)
                ->storeFiles(false)->rules(['mimes:xlsx']),
        ])->statePath('data');
    }

    public function save(EmployeeImportService $importer, OperatingCompany $company): void
    {
        Gate::authorize('employees.import');
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);
        $data = $this->form->getState();

        try {
            $count = $importer->import($data['file'], $company->id(), $actor);
        } catch (ValidationException $exception) {
            foreach (array_merge(...array_values($exception->errors())) as $message) {
                $this->addError('data.file', $message);
            }

            return;
        }

        $this->form->fill();
        Notification::make()->success()->title("Cantidad de empleados importados: {$count}.")->send();
    }

    public function render(): View
    {
        return view('livewire.employee-import');
    }
}
