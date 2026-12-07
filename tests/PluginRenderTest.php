<?php

use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Gesnovasalud\EnvironmentIndicator\Pages\VersionsPage;
use Gesnovasalud\EnvironmentIndicator\Tests\Fixtures\Team;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $panel = Filament::getPanel('admin');
    Filament::setCurrentPanel($panel);
    $panel->boot();
});

function renderBodyStart(): string
{
    return FilamentView::renderHook(PanelsRenderHook::BODY_START)->toHtml();
}

it('renders the bar and the version badge in production', function () {
    config(['app.env' => 'production']);

    expect(renderBodyStart())
        ->toContain('environment-indicator-bar')
        ->toContain('9.9.9');
});

it('renders nothing when the plugin is not visible', function () {
    config(['test.visible' => false]);

    expect(renderBodyStart())->not->toContain('environment-indicator-bar');
});

it('registers the plugin in the panel', function () {

    expect(Filament::getPanel('admin')->getPlugin('environment-indicator'))->not->toBeNull();
});

function historyUrl(): string
{
    return Filament::getCurrentPanel()->route('pages.' . VersionsPage::getSlug());
}

function configureGitHub(): void
{
    config([
        'app.key' => 'base64:' . base64_encode(str_repeat('x', 32)),
        'app.locale' => 'es',
        'environment-indicator.github.repository' => 'gesnovasalud/cit',
        'environment-indicator.github.app_id' => '12345',
        'environment-indicator.github.installation_id' => '777',
        'environment-indicator.github.private_key_base64' => testPrivateKey(),
    ]);
}

describe('change history', function () {
    beforeEach(function () {
        Cache::flush();
        Http::preventStrayRequests();
        Http::fake([
            'api.github.com/app/installations/777/access_tokens' => Http::response(['token' => 'github-token']),
            'api.github.com/repos/gesnovasalud/cit/releases*' => Http::response([[
                'tag_name' => 'v1.1.0',
                'name' => 'Escenarios y capacidad',
                'body' => '- Nodos críticos',
                'draft' => false,
                'prerelease' => false,
                'published_at' => '2026-10-15T12:00:00Z',
            ]]),
        ]);
    });

    it('links the indicator to the change history page', function () {
        configureGitHub();

        expect(renderBodyStart())
            ->toContain('href="' . historyUrl() . '"')
            ->toContain('Abrir historial de cambios');
    });

    it('marks as current the release matching the version the plugin shows', function () {
        configureGitHub();
        config(['app.version' => '0.0.1', 'test.version' => '1.1.0']);

        $this->get(historyUrl())
            ->assertOk()
            ->assertSee('Versión actual v1.1.0')
            ->assertSee('Escenarios y capacidad')
            ->assertSee('Nodos críticos')
            ->assertDontSee('fi-simple-layout', escape: false);
    });

    it('does not link the indicator nor serve the page when GitHub is not configured', function () {
        config(['app.key' => 'base64:' . base64_encode(str_repeat('x', 32))]);

        expect(renderBodyStart())
            ->toContain('environment-indicator-badge')
            ->not->toContain('href="' . historyUrl() . '"');

        $this->get(historyUrl())->assertForbidden();
        Http::assertNothingSent();
    });

    it('forbids the page when the indicator is not visible', function () {
        configureGitHub();
        config(['test.visible' => false]);

        $this->get(historyUrl())->assertForbidden();
        Http::assertNothingSent();
    });
});

describe('change history in a tenant panel', function () {
    beforeEach(function () {
        $panel = Filament::getPanel('tenant');
        Filament::setCurrentPanel($panel);
        $panel->boot();
        configureGitHub();
    });

    it('includes the current tenant in the history link', function () {
        Filament::setTenant(new Team(['id' => 42]), isQuiet: true);

        expect(renderBodyStart())
            ->toContain('href="' . url('tenant/42/versiones') . '"');
    });

    it('renders the badge without a link when there is no current tenant', function () {
        expect(renderBodyStart())
            ->toContain('environment-indicator-badge')
            ->not->toContain('versiones');
    });
});

it('registers the change history page as a panel page', function () {
    expect(Filament::getPanel('admin')->getPages())->toContain(VersionsPage::class);
});
