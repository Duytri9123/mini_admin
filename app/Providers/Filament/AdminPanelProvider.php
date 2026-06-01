<?php

namespace App\Providers\Filament;

use App\Filament\Widgets\RecentReportsWidget;
use App\Filament\Widgets\StatsOverviewWidget;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName('Mini Local Admin')
            ->favicon(asset('favicon.ico'))
            ->font('Be Vietnam Pro')
            ->sidebarCollapsibleOnDesktop()
            ->colors([
                'primary' => Color::hex('#06b6d4'),
                'gray' => Color::Slate,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'danger' => Color::Rose,
            ])
            ->navigationGroups([
                NavigationGroup::make('Vận hành')->icon('heroicon-o-shield-check'),
                NavigationGroup::make('Không gian')->icon('heroicon-o-map'),
                NavigationGroup::make('Hệ thống')->icon('heroicon-o-cog-6-tooth'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                StatsOverviewWidget::class,
                RecentReportsWidget::class,
                AccountWidget::class,
            ])
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn (): HtmlString => new HtmlString(<<<'HTML'
                    <style>
                        :root {
                            --mini-admin-ink: #0f172a;
                            --mini-admin-muted: #64748b;
                            --mini-admin-cyan: #06b6d4;
                            --mini-admin-fuchsia: #d946ef;
                            --mini-admin-surface: rgba(255, 255, 255, 0.88);
                            --mini-admin-border: rgba(148, 163, 184, 0.24);
                        }

                        .fi-body {
                            background:
                                radial-gradient(circle at 18% 12%, rgba(34, 211, 238, 0.18), transparent 28rem),
                                radial-gradient(circle at 86% 8%, rgba(217, 70, 239, 0.12), transparent 24rem),
                                linear-gradient(180deg, #f8fafc 0%, #eef7fb 48%, #f8fafc 100%);
                            color: var(--mini-admin-ink);
                        }

                        .fi-sidebar {
                            background: linear-gradient(180deg, rgba(15, 23, 42, 0.98), rgba(2, 6, 23, 0.96)) !important;
                            border-inline-end: 1px solid rgba(34, 211, 238, 0.16);
                            box-shadow: 18px 0 55px rgba(15, 23, 42, 0.14);
                        }

                        .fi-sidebar-header {
                            min-height: 4.75rem;
                        }

                        .fi-logo,
                        .fi-sidebar-item-label,
                        .fi-sidebar-group-label {
                            letter-spacing: 0;
                        }

                        .fi-logo {
                            color: #ecfeff !important;
                            font-weight: 800;
                        }

                        .fi-sidebar-item-btn {
                            border-radius: 0.75rem;
                        }

                        .fi-sidebar-item-btn:hover {
                            background: rgba(34, 211, 238, 0.10) !important;
                        }

                        .fi-sidebar-item.fi-active > .fi-sidebar-item-btn {
                            background: linear-gradient(135deg, rgba(6, 182, 212, 0.20), rgba(217, 70, 239, 0.14)) !important;
                            box-shadow: inset 0 0 0 1px rgba(103, 232, 249, 0.20), 0 0 22px rgba(34, 211, 238, 0.12);
                        }

                        .fi-topbar,
                        .fi-main-ctn {
                            background: transparent !important;
                        }

                        .fi-main {
                            padding-top: 1.5rem;
                            max-width: none !important;
                        }

                        .fi-section,
                        .fi-ta,
                        .fi-fo-field-wrp,
                        .fi-modal-window {
                            border-color: var(--mini-admin-border) !important;
                        }

                        .fi-section,
                        .fi-ta-ctn,
                        .fi-modal-window {
                            background: var(--mini-admin-surface) !important;
                            backdrop-filter: blur(16px) saturate(160%);
                            box-shadow: 0 18px 40px rgba(15, 23, 42, 0.08);
                        }

                        .fi-btn-color-primary {
                            background: linear-gradient(135deg, var(--mini-admin-cyan), #0f766e) !important;
                            box-shadow: 0 10px 24px rgba(6, 182, 212, 0.22);
                        }

                        .fi-badge {
                            border-radius: 999px;
                        }

                        .fi-ta-header,
                        .fi-section-header {
                            border-color: rgba(148, 163, 184, 0.18) !important;
                        }

                        .fi-input,
                        .fi-select-input,
                        .fi-textarea {
                            border-radius: 0.75rem !important;
                        }
                    </style>
                HTML),
            )
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
