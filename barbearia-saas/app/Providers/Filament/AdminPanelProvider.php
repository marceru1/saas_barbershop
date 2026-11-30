<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use App\Models\Agendamento;
use Hammadzafar05\FilamentMobilePreset\FilamentMobilePresetPlugin;
use Hammadzafar05\MobileBottomNav\MobileBottomNav;
use Hammadzafar05\MobileBottomNav\MobileBottomNavItem;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        // Dashboard entra no grupo "Operação" (a página Agenda de Hoje
        // declara o mesmo grupo e com navigationSort logo após o Dashboard).
        Dashboard::navigationGroup('Operação');

        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName('BarbFlow')
            ->colors([
                'primary' => Color::Amber,
            ])
            // v5: dark mode + theme switcher (vendor/filament/filament/src/
            // Panel/Concerns/HasDarkMode.php). A v5 não tem
            // `defaultColorScheme()` — essa API não existe; omitido.
            ->darkMode(true)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
                \App\Filament\Pages\AgendaHoje::class,
            ])
            // Grupos da sidebar (ordem estável; Resources definem o próprio
            // navigationGroup por agentes separados). SEM ícones: na v5 um
            // grupo com ícone conflita com item do grupo que também tenha
            // ícone (o Dashboard tem ícone fallback no vendor) e quebra o
            // sidebar com 500 em todas as páginas.
            ->navigationGroups([
                NavigationGroup::make('Operação'),
                NavigationGroup::make('Catálogo'),
                NavigationGroup::make('Agenda'),
                NavigationGroup::make('Pessoas'),
                NavigationGroup::make('WhatsApp'),
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                // AccountWidget ($sort -3) fica no topo do dashboard;
                // FilamentInfoWidget (widget "Powered by Filament") foi removido.
                AccountWidget::class,
                \App\Filament\Widgets\AgendaHojeStats::class,   // sort 1
                \App\Filament\Widgets\ReceitaStats::class,      // sort 2
                \App\Filament\Widgets\AgendamentosChart::class, // sort 3
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            // UX mobile-first para o dono que opera pelo celular: bottom nav
            // (<1024px), tabelas empilhadas em cards (<640px), modais como
            // slide-overs, alvos de toque 44px e safe-area iOS. Todos os
            // defaults podem ser desligados com chamadas fluentes.
            ->plugin(
                FilamentMobilePresetPlugin::make()
                    ->bottomNav(
                        // Curadoria manual: o que o dono usa no dia a dia
                        // no topo do polegar; o "Mais" abre o resto.
                        MobileBottomNav::make()->items([
                            MobileBottomNavItem::make('Painel')
                                ->icon('heroicon-o-home')
                                ->url('/admin')
                                ->isActive(fn () => request()->routeIs('filament.admin.pages.dashboard')),
                            MobileBottomNavItem::make('Agenda de Hoje')
                                ->icon('heroicon-o-calendar-days')
                                ->url('/admin/agenda-hoje')
                                ->isActive(fn () => request()->routeIs('filament.admin.pages.agenda-hoje'))
                                ->badge(
                                    fn () => Agendamento::hoje()->count(),
                                    fn () => Agendamento::hoje()->count() > 0 ? 'primary' : 'gray',
                                ),
                            MobileBottomNavItem::make('Agendamentos')
                                ->icon('heroicon-o-calendar')
                                ->url('/admin/agendamentos')
                                ->isActive(fn () => request()->routeIs('filament.admin.resources.agendamentos.*')),
                            MobileBottomNavItem::make('Lembretes')
                                ->icon('heroicon-o-bell')
                                ->url('/admin/lembretes')
                                ->isActive(fn () => request()->routeIs('filament.admin.resources.lembretes.*')),
                        ])
                    ),
            );
    }
}
