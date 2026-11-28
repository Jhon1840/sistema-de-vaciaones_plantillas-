<?php

namespace App\Providers;

use App\Filament\Pages\Dashboard;
use App\Http\Middleware\EnsureActiveUser;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\MenuItem;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Assets\Css;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

final class WorkforcePanelProvider extends PanelProvider
{
    public function boot(): void
    {
        FilamentAsset::appVersion(hash_file('sha256', resource_path('css/workforce.css')) ?: null);
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('workforce')
            ->path('admin')
            ->brandName('LATCO Universal S.R.L.')
            ->brandLogo(fn (): string => asset('brand/latco-light.webp'))
            ->darkModeBrandLogo(fn (): string => asset('brand/latco-dark.webp'))
            ->brandLogoHeight('3.5rem')
            ->favicon(fn (): string => asset('brand/latco-icon.png'))
            ->colors([
                'primary' => Color::generateV3Palette('#3F5C79'),
                'gray' => array_map(Color::convertToOklch(...), [
                    50 => '#F3F6FA',
                    100 => '#E8EFF6',
                    200 => '#D5E1ED',
                    300 => '#B8CBDD',
                    400 => '#9AB1C9',
                    500 => '#627D97',
                    600 => '#3F5C79',
                    700 => '#304962',
                    800 => '#253D57',
                    900 => '#162C46',
                    950 => '#0A1A2F',
                ]),
            ])
            ->assets([Css::make('workforce', resource_path('css/workforce.css'))])
            ->sidebarCollapsibleOnDesktop()
            ->renderHook(PanelsRenderHook::TOPBAR_LOGO_AFTER, fn (): View => view('components.workforce.sidebar-toggle'))
            ->userMenuItems(['profile' => MenuItem::make()->label('Mi cuenta')->url(fn (): string => route('profile.edit'))])
            ->pages([Dashboard::class])
            ->middleware(['web', DispatchServingFilamentEvent::class])
            ->authMiddleware(['auth', EnsureActiveUser::class, 'verified'], isPersistent: true)
            ->navigationItems([
                $this->link('Empleados', 'admin.employees.index', 'employees.view', Heroicon::OutlinedUsers, 'admin.employees.*', 10),
                $this->link('Importar empleados', 'admin.employees.import', 'employees.import', Heroicon::OutlinedArrowUpTray, 'admin.employees.import', 20),
                $this->link('Licencias', 'admin.leave.index', 'leave.view', Heroicon::OutlinedCalendarDays, 'admin.leave.*', 30),
                $this->link('Asistencia', 'admin.attendance.index', 'attendance.view', Heroicon::OutlinedClock, 'admin.attendance.*', 35),
                $this->link('Planillas', 'admin.payroll.index', 'payroll.view', Heroicon::OutlinedDocumentText, 'admin.payroll.*', 40),
                $this->link('Cuentas', 'admin.accounts.index', 'access.manage', Heroicon::OutlinedUserGroup, 'admin.accounts.*', 45),
                $this->link('Accesos', 'admin.access.index', 'access.manage', Heroicon::OutlinedShieldCheck, 'admin.access.*', 50),
                NavigationItem::make('Mi cuenta')->icon(Heroicon::OutlinedUserCircle)->sort(60)
                    ->url(fn (): string => route('profile.edit'))
                    ->isActiveWhen(fn (): bool => request()->routeIs('profile.*', 'security.*', 'appearance.*')),
            ]);
    }

    private function link(string $label, string $route, string $permission, Heroicon $icon, string $pattern, int $sort): NavigationItem
    {
        return NavigationItem::make($label)->icon($icon)->sort($sort)
            ->url(fn (): string => route($route))
            ->visible(fn (): bool => Gate::allows($permission))
            ->isActiveWhen(fn (): bool => request()->routeIs($pattern)
                && ($route !== 'admin.employees.index' || ! request()->routeIs('admin.employees.import')));
    }
}
