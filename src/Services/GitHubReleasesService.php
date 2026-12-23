<?php

namespace Gesnovasalud\EnvironmentIndicator\Services;

use Carbon\CarbonImmutable;
use Gesnovasalud\EnvironmentIndicator\EnvironmentIndicator;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class GitHubReleasesService
{
    private const RELEASES_CACHE_KEY = 'environment-indicator.github.releases';

    private const ERROR_CACHE_KEY = 'environment-indicator.github.releases.error';

    private const TOKEN_CACHE_KEY = 'environment-indicator.github.app.token';

    /**
     * Releases formatted for the current locale. The cache only holds locale-independent data.
     *
     * @param  string|null  $currentVersion  Running version; defaults to the one the badge shows.
     * @return array<int, array{version: string, date: string, title: string, changes: array<int, string>, current: bool}>
     */
    public function versions(?string $currentVersion = null): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $currentVersion = $this->normalizeVersion(
            $currentVersion ?? app(EnvironmentIndicator::class)->resolveVersion(),
        );

        return array_map(
            fn (array $release): array => $this->present($release, $currentVersion),
            $this->cachedReleases(),
        );
    }

    public function isConfigured(): bool
    {
        return filled($this->config('repository'))
            && filled($this->config('app_id'))
            && filled($this->config('installation_id'))
            && filled($this->config('private_key_base64'));
    }

    // GitHub -----------------------------------------------------------------

    /**
     * Releases from the cache or GitHub. When GitHub fails, returns nothing and
     * waits a minute before trying again, so a broken setup doesn't slow every page.
     *
     * @return array<int, array{version: string, published_at: string, title: string, changes: array<int, string>}>
     */
    private function cachedReleases(): array
    {
        if (Cache::has(self::ERROR_CACHE_KEY)) {
            return [];
        }

        try {
            return Cache::remember(
                self::RELEASES_CACHE_KEY,
                now()->addMinutes(10),
                fn (): array => $this->downloadReleases(),
            );
        } catch (Throwable $exception) {
            Cache::put(self::ERROR_CACHE_KEY, true, now()->addMinute());
            Log::warning('Unable to retrieve GitHub releases for the environment indicator.', [
                'error' => $exception->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Published releases (no drafts or prereleases), with their changes already extracted.
     *
     * @return array<int, array{version: string, published_at: string, title: string, changes: array<int, string>}>
     */
    private function downloadReleases(): array
    {
        $releases = $this->client()
            ->withToken($this->installationToken())
            ->get('/repos/' . $this->config('repository') . '/releases', ['per_page' => 20])
            ->throw()
            ->json();

        return collect($releases)
            ->reject(fn (array $release): bool => $release['draft'] || $release['prerelease'])
            ->map(fn (array $release): array => [
                'version' => (string) $release['tag_name'],
                'published_at' => (string) $release['published_at'],
                'title' => trim((string) ($release['name'] ?? '')),
                'changes' => $this->extractChanges((string) ($release['body'] ?? '')),
            ])
            ->values()
            ->all();
    }

    private function installationToken(): string
    {
        // GitHub installation tokens last one hour: renew them a little earlier.
        return Cache::remember(self::TOKEN_CACHE_KEY, now()->addMinutes(55), function (): string {
            return $this->client()
                ->withToken($this->signJwt())
                ->post('/app/installations/' . $this->config('installation_id') . '/access_tokens')
                ->throw()
                ->json('token');
        });
    }

    /**
     * JWT that identifies the GitHub App, used only to request an installation token.
     */
    private function signJwt(): string
    {
        $now = time();

        $header = ['alg' => 'RS256', 'typ' => 'JWT'];

        $claims = [
            'iat' => $now - 60, // Allows for clock drift with GitHub.
            'exp' => $now + 540, // GitHub accepts at most 10 minutes.
            'iss' => (string) $this->config('app_id'),
        ];

        $unsigned = $this->base64Url(json_encode($header)) . '.' . $this->base64Url(json_encode($claims));

        $key = base64_decode((string) $this->config('private_key_base64'), true);

        if ($key === false || ! openssl_sign($unsigned, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The GitHub App private key is invalid.');
        }

        return $unsigned . '.' . $this->base64Url($signature);
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl('https://api.github.com')
            ->withHeaders([
                'Accept' => 'application/vnd.github+json',
                'X-GitHub-Api-Version' => '2022-11-28',
            ])
            ->connectTimeout(3)
            ->timeout(5);
    }

    private function config(string $key): mixed
    {
        return config("environment-indicator.github.{$key}");
    }

    // Formatting -------------------------------------------------------------

    /**
     * @param  array{version: string, published_at: string, title: string, changes: array<int, string>}  $release
     * @return array{version: string, date: string, title: string, changes: array<int, string>, current: bool}
     */
    private function present(array $release, ?string $currentVersion): array
    {
        $title = $release['title'];

        return [
            'version' => $release['version'],
            'date' => ucfirst(
                CarbonImmutable::parse($release['published_at'])
                    ->locale((string) app()->getLocale())
                    ->translatedFormat('F Y'),
            ),
            'title' => $title === '' || $title === $release['version']
                ? __('environment-indicator::environment-indicator.default_release_title')
                : $title,
            'changes' => $release['changes'],
            'current' => $currentVersion !== null && $this->normalizeVersion($release['version']) === $currentVersion,
        ];
    }

    /**
     * Bullet lines ("- " or "* ") of a release body, skipping the ones under a
     * heading listed in "github.hidden_sections" (for example the internal
     * tasks section that GitHub builds from the "task" label).
     *
     * @return array<int, string>
     */
    private function extractChanges(string $body): array
    {
        $hiddenSections = collect((array) $this->config('hidden_sections'))
            ->map(fn (mixed $heading): string => $this->normalizeHeading((string) $heading))
            ->filter()
            ->all();

        $changes = [];
        $hidden = false;

        foreach (preg_split('/\R/', $body) ?: [] as $line) {
            if (preg_match('/^\s*#{1,6}\s+(.+?)\s*#*\s*$/', $line, $heading)) {
                $hidden = in_array($this->normalizeHeading($heading[1]), $hiddenSections, true);

                continue;
            }

            if (! $hidden && preg_match('/^\s*[-*]\s+(.+)$/', $line, $bullet)) {
                $changes[] = $bullet[1];
            }
        }

        // GitHub's auto-generated notes end each line with "by @user in <PR url>"
        // and add a line per new contributor: neither means anything to users.
        return collect($changes)
            ->reject(fn (string $line): bool => str_contains($line, 'made their first contribution'))
            ->map(fn (string $line): string => trim((string) preg_replace('/\s+by @\S+ in \S+$/', '', trim($line))))
            ->filter()
            ->values()
            ->all();
    }

    private function normalizeHeading(string $heading): string
    {
        return mb_strtolower(trim($heading));
    }

    /**
     * Drops the "v" of a tag so v1.2.0 and 1.2.0 compare equal.
     */
    private function normalizeVersion(?string $version): ?string
    {
        return filled($version) ? (string) preg_replace('/^v(?=\d)/i', '', trim($version)) : null;
    }
}
