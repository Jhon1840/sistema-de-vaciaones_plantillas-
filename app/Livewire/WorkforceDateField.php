<?php

namespace App\Livewire;

use App\Support\WorkforceDatePicker;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** @property-read Schema $form */
final class WorkforceDateField extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    #[Locked]
    public string $name;

    #[Locked]
    public string $label;

    #[Locked]
    public bool $required;

    /** @var array<string, mixed> */
    public array $data = [];

    public function mount(string $name, string $label, ?string $value, bool $required): void
    {
        $this->name = $name;
        $this->label = $label;
        $this->required = $required;
        $this->form->fill([$name => $value ?: null]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            WorkforceDatePicker::make($this->name)->label($this->label)->required($this->required),
        ])->statePath('data');
    }

    public function render(): View
    {
        return view('livewire.workforce-date-field');
    }
}
