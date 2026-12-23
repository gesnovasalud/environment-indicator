<?php

use Gesnovasalud\EnvironmentIndicator\Services\GitHubReleasesService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Cache::flush();
    Http::preventStrayRequests();

    config([
        'app.locale' => 'es',
        'app.version' => '1.1.0',
        'environment-indicator.github.repository' => 'gesnovasalud/cit',
        'environment-indicator.github.app_id' => '12345',
        'environment-indicator.github.installation_id' => '777',
        'environment-indicator.github.private_key_base64' => testPrivateKey(),
    ]);
});

it('returns published releases with their normalized changes', function () {
    Http::fake([
        'api.github.com/app/installations/777/access_tokens' => Http::response(['token' => 'github-token']),
        'api.github.com/repos/gesnovasalud/cit/releases*' => Http::response([
            release('1.2.0-rc.1', 'Candidate', '- Hidden', prerelease: true),
            release('1.1.0', 'Escenarios y capacidad', "- Nodos críticos\n* Programación vigente\n- Corrige filtro by @ana in https://github.com/gesnovasalud/cit/pull/9\n* @ana made their first contribution in https://github.com/gesnovasalud/cit/pull/9"),
            release('1.0.0', '', 'Without bullets'),
            release('0.9.0', 'Draft', '- Hidden', draft: true),
        ]),
    ]);

    expect(app(GitHubReleasesService::class)->versions())->toBe([
        [
            'version' => '1.1.0',
            'date' => 'Octubre 2026',
            'title' => 'Escenarios y capacidad',
            'changes' => ['Nodos críticos', 'Programación vigente', 'Corrige filtro'],
            'current' => true,
        ],
        [
            'version' => '1.0.0',
            'date' => 'Octubre 2026',
            'title' => 'Mejoras y correcciones',
            'changes' => [],
            'current' => false,
        ],
    ]);
});

it('skips the lines under hidden release note headings', function () {
    Http::fake([
        'api.github.com/app/installations/777/access_tokens' => Http::response(['token' => 'github-token']),
        'api.github.com/repos/gesnovasalud/cit/releases*' => Http::response([
            release('1.1.0', 'Release', implode("\n", [
                '## What\'s Changed',
                '### Novedades',
                '* Nuevo reporte by @ana in https://github.com/gesnovasalud/cit/pull/1',
                '### tareas internas',
                '* Docker: agrega Reverb by @ana in https://github.com/gesnovasalud/cit/pull/2',
                '* Proxy: cabecera HSTS by @ana in https://github.com/gesnovasalud/cit/pull/3',
                '### Otros cambios',
                '* Corrige filtro by @ana in https://github.com/gesnovasalud/cit/pull/4',
                '## New Contributors',
                '* @ana made their first contribution in https://github.com/gesnovasalud/cit/pull/1',
            ])),
        ]),
    ]);

    expect(app(GitHubReleasesService::class)->versions()[0]['changes'])
        ->toBe(['Nuevo reporte', 'Corrige filtro']);
});

it('shows every line when no section is hidden', function () {
    config(['environment-indicator.github.hidden_sections' => []]);

    Http::fake([
        'api.github.com/app/installations/777/access_tokens' => Http::response(['token' => 'github-token']),
        'api.github.com/repos/gesnovasalud/cit/releases*' => Http::response([
            release('1.1.0', 'Release', "### Tareas internas\n* Docker: agrega Reverb\n### Otros cambios\n* Corrige filtro"),
        ]),
    ]);

    expect(app(GitHubReleasesService::class)->versions()[0]['changes'])
        ->toBe(['Docker: agrega Reverb', 'Corrige filtro']);
});

it('does not request releases until every GitHub setting is configured', function () {
    config(['environment-indicator.github.private_key_base64' => null]);

    expect(app(GitHubReleasesService::class))
        ->isConfigured()->toBeFalse()
        ->versions()->toBe([]);

    Http::assertNothingSent();
});

it('caches releases and installation tokens', function () {
    Http::fake([
        'api.github.com/app/installations/777/access_tokens' => Http::response(['token' => 'github-token']),
        'api.github.com/repos/gesnovasalud/cit/releases*' => Http::response([
            release('1.1.0', 'Release', '- Change'),
        ]),
    ]);

    $service = app(GitHubReleasesService::class);

    $service->versions();
    $service->versions();

    Http::assertSentCount(2);
});

it('formats cached releases in the locale of each request', function () {
    Http::fake([
        'api.github.com/app/installations/777/access_tokens' => Http::response(['token' => 'github-token']),
        'api.github.com/repos/gesnovasalud/cit/releases*' => Http::response([
            release('1.1.0', '', '- Change'),
        ]),
    ]);

    $service = app(GitHubReleasesService::class);

    expect($service->versions()[0])
        ->date->toBe('Octubre 2026')
        ->title->toBe('Mejoras y correcciones');

    app()->setLocale('en');

    expect($service->versions()[0])
        ->date->toBe('October 2026')
        ->title->toBe('Improvements and fixes');

    Http::assertSentCount(2);
});

it('marks the current release ignoring the v prefix', function (string $tag, ?string $current, bool $expected) {
    Http::fake([
        'api.github.com/app/installations/777/access_tokens' => Http::response(['token' => 'github-token']),
        'api.github.com/repos/gesnovasalud/cit/releases*' => Http::response([
            release($tag, 'Release', '- Change'),
        ]),
    ]);

    expect(app(GitHubReleasesService::class)->versions($current)[0]['current'])->toBe($expected);
})->with([
    'tag with v, version without' => ['v1.1.0', '1.1.0', true],
    'tag without v, version with' => ['1.1.0', 'v1.1.0', true],
    'explicit version wins over app.version' => ['1.1.0', '2.0.0', false],
    'other version' => ['v1.0.0', '1.1.0', false],
]);

it('uses the package version before app.version to find the current release', function () {
    config(['app.version' => '1.0.0', 'environment-indicator.version' => 'v1.1.0']);

    Http::fake([
        'api.github.com/app/installations/777/access_tokens' => Http::response(['token' => 'github-token']),
        'api.github.com/repos/gesnovasalud/cit/releases*' => Http::response([
            release('1.1.0', 'Release', '- Change'),
            release('1.0.0', 'Release', '- Change'),
        ]),
    ]);

    expect(collect(app(GitHubReleasesService::class)->versions())->pluck('current', 'version')->all())
        ->toBe(['1.1.0' => true, '1.0.0' => false]);
});

it('returns an empty history and avoids retrying while a GitHub request is failing', function () {
    Http::fake([
        'api.github.com/app/installations/777/access_tokens' => Http::response(['message' => 'Bad credentials'], 401),
    ]);

    $service = app(GitHubReleasesService::class);

    expect($service->versions())->toBe([])
        ->and($service->versions())->toBe([]);

    Http::assertSentCount(1);
});

/**
 * @return array<string, mixed>
 */
function release(
    string $tag,
    string $name,
    string $body,
    bool $draft = false,
    bool $prerelease = false,
): array {
    return [
        'tag_name' => $tag,
        'name' => $name,
        'body' => $body,
        'draft' => $draft,
        'prerelease' => $prerelease,
        'published_at' => '2026-10-01T12:00:00Z',
    ];
}
