<?php

namespace Koramit\SiMEDPortalAPI\Support;

use Throwable;

/**
 * What a failed Portal call without a response means, read from the cURL error number
 * in the exception message (`cURL error N: …`, the same in Guzzle 7 and 8).
 */
enum PortalConnectionFailure
{
    /** The request never reached the Portal: DNS, refused, connect timeout, TLS negotiation. */
    case NeverSent;

    /** The TLS handshake timed out (cURL 28 "SSL connection timeout"). The request was not sent. */
    case TlsHandshakeTimeout;

    /** The request was sent and the answer did not come in time (cURL 28 "Operation timed out"). */
    case TransferTimeout;

    /** A setup problem that a retry cannot fix: certificate verification, client certificate, proxy. */
    case Misconfigured;

    /** The connection broke after the request may have reached the Portal, or the cause is unknown. */
    case MaybeReceived;

    /** cURL errors raised before anything was sent. */
    private const NEVER_SENT_ERRORS = [
        5,  // COULDNT_RESOLVE_PROXY
        6,  // COULDNT_RESOLVE_HOST
        7,  // COULDNT_CONNECT
        35, // SSL_CONNECT_ERROR
        96, // QUIC_CONNECT_ERROR
    ];

    private const MISCONFIGURED_ERRORS = [
        51,  // PEER_FAILED_VERIFICATION (libcurl < 7.62)
        60,  // SSL_CACERT / PEER_FAILED_VERIFICATION
        83,  // SSL_ISSUER_ERROR
        90,  // SSL_PINNEDPUBKEYNOTMATCH
        91,  // SSL_INVALIDCERTSTATUS
        97,  // PROXY
        98,  // SSL_CLIENTCERT
        101, // ECH_REQUIRED
    ];

    /** cURL 28 messages for a timeout before the connection was made (as Guzzle classifies them). */
    private const CONNECT_PHASE_TIMEOUTS = [
        'connection timed out',
        'connection timeout',
        'connection time-out',
        'resolving timed out',
        'name lookup timed out',
        'failed to resolve',
    ];

    public static function fromException(Throwable $exception): self
    {
        $message = $exception->getMessage();

        if (! preg_match('/cURL error (\d+):/', $message, $matches)) {
            return self::MaybeReceived;
        }

        $errno = (int) $matches[1];

        if ($errno === 28) {
            return self::fromTimeout(strtolower($message));
        }

        return match (true) {
            in_array($errno, self::NEVER_SENT_ERRORS, true) => self::NeverSent,
            in_array($errno, self::MISCONFIGURED_ERRORS, true) => self::Misconfigured,
            default => self::MaybeReceived,
        };
    }

    private static function fromTimeout(string $message): self
    {
        if (str_contains($message, 'ssl connection timeout')) {
            return self::TlsHandshakeTimeout;
        }

        foreach (self::CONNECT_PHASE_TIMEOUTS as $connectPhaseTimeout) {
            if (str_contains($message, $connectPhaseTimeout)) {
                return self::NeverSent;
            }
        }

        return self::TransferTimeout;
    }
}
