<?php

namespace Koramit\SiMEDPortalAPI\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;
use Throwable;

/**
 * Retry policy for one Portal request. Create one per request: it remembers whether
 * a TLS handshake timeout was already retried.
 *
 * - A response that arrives, whatever its status, is never retried.
 * - A request that never reached the Portal (DNS, refused, connect timeout) is retried up to
 *   `retry_times` attempts in all, waiting 2×, 6×, 18×… `retry_delay_ms`.
 * - A TLS handshake timeout is retried once, after a random 1–2× `retry_delay_ms`. If anything
 *   fails after that, the call gives up.
 * - A connection that broke after the request may have reached the Portal is retried like the
 *   first case, unless the request is not repeatable (authenticate: a repeat could count a wrong
 *   password again towards the AD lockout).
 * - A transfer timeout and a misconfiguration (certificate, proxy) are never retried.
 */
final class PortalRetry
{
    public readonly string $requestId;

    private bool $retriedTlsTimeout = false;

    private int $startedAt;

    /**
     * @param  bool  $repeatable  false for requests the Portal must not receive twice
     */
    public function __construct(private bool $repeatable = true)
    {
        $this->requestId = (string) Str::uuid();
        $this->startedAt = hrtime(true);
    }

    public function shouldRetry(Throwable $exception): bool
    {
        if (! $exception instanceof ConnectionException || $this->retriedTlsTimeout) {
            return false;
        }

        return match (PortalConnectionFailure::fromException($exception)) {
            PortalConnectionFailure::NeverSent, PortalConnectionFailure::TlsHandshakeTimeout => true,
            PortalConnectionFailure::MaybeReceived => $this->repeatable,
            PortalConnectionFailure::TransferTimeout, PortalConnectionFailure::Misconfigured => false,
        };
    }

    /** Milliseconds to wait before the next attempt. Laravel calls this only after shouldRetry() said yes. */
    public function delayMilliseconds(int $attempt, Throwable $exception): int
    {
        $base = max(0, (int) config('simed-portal.retry_delay_ms', 250));

        if (PortalConnectionFailure::fromException($exception) === PortalConnectionFailure::TlsHandshakeTimeout) {
            $this->retriedTlsTimeout = true;

            return random_int($base, 2 * $base);
        }

        return 2 * $base * 3 ** ($attempt - 1);
    }

    public function retriedTlsTimeout(): bool
    {
        return $this->retriedTlsTimeout;
    }

    /**
     * Context for log entries about this request.
     *
     * @return array{request_id: string, elapsed_ms: int, retried_tls_timeout: bool}
     */
    public function context(): array
    {
        return [
            'request_id' => $this->requestId,
            'elapsed_ms' => (int) ((hrtime(true) - $this->startedAt) / 1_000_000),
            'retried_tls_timeout' => $this->retriedTlsTimeout,
        ];
    }
}
