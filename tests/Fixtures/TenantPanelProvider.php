<?php

namespace Gesnovasalud\EnvironmentIndicator\Tests\Fixtures;

use Filament\Panel;
use Filament\PanelProvider;
use Gesnovasalud\EnvironmentIndicator\EnvironmentIndicatorPlugin;

class TenantPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('tenant')
            ->path('tenant')
            ->tenant(Team::class)
            ->plugin(
                EnvironmentIndicatorPlugin::make()
                    ->visible(fn (): bool => (bool) config('test.visible', true)),
            );
    }
}
