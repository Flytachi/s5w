<?php

namespace Dash\Services;

use Dash\Requests\LoginRequest;
use Flytachi\Winter\Base\HttpCode;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Flytachi\Winter\Kernel\Exception\ClientError;
use Flytachi\Winter\Kernel\Http\Cookie\Cookie;
use Flytachi\Winter\Kernel\Http\Cookie\SameSite;
use Flytachi\Winter\Kernel\Http\Cookie\SetCookie;
use Flytachi\Winter\Kernel\Http\Response\ResponseException;
use Psr\Log\LoggerInterface;

/**
 * Signing in to the panel: one account from `ADMIN_LOGIN` / `ADMIN_PASSWORD`, a session
 * in an httpOnly cookie.
 */
#[Singleton]
final class AuthService
{
    public const string COOKIE = 's5w_admin';

    private const int TTL = 86400;
    private const int MAX_ATTEMPTS = 5;
    private const int WINDOW = 900;
    private const int LOCK = 300;

    #[Autowired]
    private AdminSessions $sessions;

    #[Autowired]
    private LoginAttempts $attempts;

    #[Autowired]
    private LoggerInterface $log;

    public function login(LoginRequest $request, string $ip): void
    {
        $this->assertNotLocked($ip);

        if (!$this->isConfigured()) {
            $this->log->error('admin panel is locked: ADMIN_LOGIN and ADMIN_PASSWORD are not set');
            ClientError::throw('Admin access is not configured on this server', HttpCode::SERVICE_UNAVAILABLE);
        }

        $loginOk = hash_equals((string) env('ADMIN_LOGIN', ''), $request->login);
        $passwordOk = hash_equals((string) env('ADMIN_PASSWORD', ''), $request->password);
        if (!$loginOk || !$passwordOk) {
            $this->fail($ip);
            $this->log->warning("failed admin login from {$ip}");
            ClientError::throw('Invalid login or password', HttpCode::UNAUTHORIZED);
        }

        $this->attempts->forget($ip);

        $token = bin2hex(random_bytes(32));
        $this->sessions->open($this->hash($token), $this->fingerprint());
        Cookie::add(
            $this->cookie()->value($token)->expiresIn(self::TTL)
        );

        $this->log->info("admin logged in from {$ip}");
    }

    public function logout(): void
    {
        $token = Cookie::get(self::COOKIE);
        if ($token !== null && $token !== '') {
            $this->sessions->close($this->hash($token));
        }
        Cookie::forget(self::COOKIE);
    }

    /** Whether the request carries a live session, opened with the current credentials. */
    public function check(): bool
    {
        $token = Cookie::get(self::COOKIE);
        if (!$this->isConfigured() || $token === null || $token === '') {
            return false;
        }

        // A changed password signs every session out: they hold the old fingerprint.
        $fingerprint = $this->sessions->find($this->hash($token));

        return $fingerprint !== null && hash_equals($this->fingerprint(), $fingerprint);
    }

    private function isConfigured(): bool
    {
        return (string) env('ADMIN_LOGIN', '') !== '' && (string) env('ADMIN_PASSWORD', '') !== '';
    }

    private function cookie(): SetCookie
    {
        return Cookie::make(self::COOKIE)
            ->path('/')
            ->httpOnly()
            ->sameSite(SameSite::Strict);
    }

    // The cache keeps the token's hash, not the token: its key is written into the file.
    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private function fingerprint(): string
    {
        return hash('sha256', env('ADMIN_LOGIN', '') . "\0" . env('ADMIN_PASSWORD', ''));
    }

    private function assertNotLocked(string $ip): void
    {
        $until = $this->attempts->find($ip)['until'] ?? 0;
        if ($until > time()) {
            throw new ResponseException('Too many failed login attempts, try again later', HttpCode::TOO_MANY_REQUESTS)
                ->withHeader('Retry-After', (string) ($until - time()));
        }
    }

    private function fail(string $ip): void
    {
        $now = time();
        $state = $this->attempts->find($ip);
        if ($state === null || $now - $state['since'] > self::WINDOW) {
            $state = [
                'fails' => 0,
                'since' => $now,
                'until' => 0,
            ];
        }

        $state['fails']++;
        if ($state['fails'] >= self::MAX_ATTEMPTS) {
            $state = [
                'fails' => 0,
                'since' => $now,
                'until' => $now + self::LOCK,
            ];
        }

        $this->attempts->save($ip, $state);
    }
}
