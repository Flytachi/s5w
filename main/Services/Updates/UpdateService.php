<?php

namespace Main\Services\Updates;

use Composer\InstalledVersions;
use Flytachi\Winter\Cast\Client\CastClient;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Psr\Log\LoggerInterface;

/**
 * Which release this is and whether a newer one is out. Docker Hub is asked, not GitHub: a
 * tag there is an image that can already be pulled, while GitHub's appears before the build.
 */
#[Singleton]
final class UpdateService
{
    private const string DEV = 'dev';

    // Newest first, so the last hundred is more than enough.
    private const string TAGS = 'https://hub.docker.com/v2/repositories/flytachi/s5w/tags?page_size=100';

    private const int TIMEOUT = 10;

    #[Autowired]
    private LatestRelease $latest;

    #[Autowired]
    private LoggerInterface $log;

    /**
     * The release the image was built from: `2.1.0`. Anything else composer may name — a
     * branch, `1.0.0+no-version-set` where it knew nothing — is not a release: `dev`.
     */
    public function version(): string
    {
        $version = ltrim(InstalledVersions::getRootPackage()['pretty_version'], 'v');

        return preg_match('/^\d+\.\d+\.\d+(-[\w.-]+)?$/', $version) === 1 ? $version : self::DEV;
    }

    /** A release newer than this one; null when there is none, or nobody has looked. */
    public function available(): ?string
    {
        $latest = $this->isEnabled() ? $this->latest->find() : null;

        return $latest !== null && version_compare($latest, $this->version(), '>') ? $latest : null;
    }

    /** No answer is not an error: a server without the internet works as it did. */
    public function check(): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        try {
            $answer = CastClient::create()
                ->withTimeout(self::TIMEOUT)
                ->get(self::TAGS)
                ->send()
                ->throw()
                ->json();
        } catch (\Throwable $e) {
            $this->log->info("update check failed: {$e->getMessage()}");
            return;
        }

        $newest = $this->newest(is_array($answer) ? $answer : []);
        if ($newest !== null) {
            $this->latest->save($newest);
        }
    }

    /** A build that is not a release has nothing to compare: it asks nobody. */
    private function isEnabled(): bool
    {
        return env('UPDATE_CHECK', true) && $this->version() !== self::DEV;
    }

    /** Full releases only: `2.1`, `latest` and `2.1.0-rc.1` are tags too. */
    private function newest(array $answer): ?string
    {
        $newest = null;
        foreach (is_array($answer['results'] ?? null) ? $answer['results'] : [] as $tag) {
            $name = is_array($tag) ? (string) ($tag['name'] ?? '') : '';
            if (preg_match('/^\d+\.\d+\.\d+$/', $name) === 1 && version_compare($name, $newest ?? '0', '>')) {
                $newest = $name;
            }
        }

        return $newest;
    }
}
