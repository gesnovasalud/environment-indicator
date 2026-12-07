<?php

namespace Gesnovasalud\EnvironmentIndicator\Pages;

use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Icon;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\UnorderedList;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Gesnovasalud\EnvironmentIndicator\EnvironmentIndicatorPlugin;
use Gesnovasalud\EnvironmentIndicator\Services\GitHubReleasesService;

class VersionsPage extends Page
{
    protected static ?string $slug = 'versiones';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'environment-indicator::versions';

    /**
     * Only users who can see the badge, only when GitHub is configured, and only
     * inside a tenant when the panel has tenancy (the route needs one).
     */
    public static function canAccess(): bool
    {
        $userSeesBadge = EnvironmentIndicatorPlugin::get()->isVisible();
        $gitHubIsConfigured = app(GitHubReleasesService::class)->isConfigured();
        $hasTenantIfNeeded = ! Filament::hasTenancy() || Filament::getTenant() !== null;

        return $userSeesBadge && $gitHubIsConfigured && $hasTenantIfNeeded;
    }

    /**
     * URL for the badge, or null when the current user can't open the page.
     */
    public static function getBadgeUrl(): ?string
    {
        return static::canAccess() ? static::getUrl() : null;
    }

    public function getTitle(): string
    {
        return __('environment-indicator::environment-indicator.history');
    }

    public function content(Schema $schema): Schema
    {
        $releases = app(GitHubReleasesService::class)->versions(
            EnvironmentIndicatorPlugin::get()->getCurrentVersion(),
        );
        $currentRelease = collect($releases)->firstWhere('current', true);

        return $schema->components([
            Section::make(__('environment-indicator::environment-indicator.history_description'))
                ->afterHeader([
                    Text::make(__('environment-indicator::environment-indicator.current_version', [
                        'version' => $currentRelease['version'] ?? '',
                    ]))
                        ->badge()
                        ->color('info')
                        ->visible($currentRelease !== null),
                ])
                ->compact()
                ->schema($this->versionEntries($releases)),
        ]);
    }

    /**
     * @param  array<int, array{version: string, date: string, title: string, changes: array<int, string>, current: bool}>  $releases
     * @return array<int, Flex | Text>
     */
    protected function versionEntries(array $releases): array
    {
        if ($releases === []) {
            return [
                Text::make(__('environment-indicator::environment-indicator.empty_history'))
                    ->color('gray'),
            ];
        }

        return array_map(
            fn (array $release): Flex => Flex::make([
                Text::make($release['version'])
                    ->weight(FontWeight::Bold)
                    ->color('info')
                    ->grow(false),
                Icon::make(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->grow(false),
                Grid::make(1)->gap(false)->schema([
                    Flex::make([
                        Text::make($release['date'])
                            ->size(TextSize::Small)
                            ->color('gray')
                            ->grow(false),
                        Text::make(__('environment-indicator::environment-indicator.current'))
                            ->badge()
                            ->color('success')
                            ->visible($release['current'])
                            ->grow(false),
                    ])->dense(),
                    Text::make($release['title'])->weight(FontWeight::Bold),
                    UnorderedList::make(array_map(
                        fn (string $change): Text => Text::make($change)
                            ->size(TextSize::Small)
                            ->color('gray'),
                        $release['changes'],
                    ))
                        ->columns(1)
                        ->visible($release['changes'] !== []),
                ]),
            ])->dense(),
            $releases,
        );
    }
}
