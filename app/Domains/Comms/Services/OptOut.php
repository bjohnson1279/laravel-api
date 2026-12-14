<?php

namespace App\Domains\Comms\Services;

/**
 * Feature #19: SMS keyword handling and one-click email unsubscribe.
 *
 * Keywords follow the CTIA / Twilio defaults plus the words the FCC lists as a
 * "reasonable means" of revoking consent (47 CFR 64.1200(a)(10)): stop, quit,
 * end, revoke, opt out, cancel, unsubscribe. A message counts as a keyword only
 * when the whole message is the keyword, the same rule Twilio applies.
 *
 * Unsubscribe tokens use the same format in all four backends, so a link sent
 * by one backend is honored by any of them.
 */
class OptOut
{
    public const OPT_OUT = 'OPT_OUT';
    public const OPT_IN = 'OPT_IN';

    private const OPT_OUT_KEYWORDS = ['STOP', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT', 'REVOKE', 'OPTOUT', 'OPT OUT'];
    private const OPT_IN_KEYWORDS = ['START', 'UNSTOP', 'YES'];

    public static function classifySmsKeyword($body): ?string
    {
        if (!is_string($body)) return null;
        $normalized = preg_replace('/[.!?]+$/', '', trim($body));
        $normalized = strtoupper(preg_replace('/[\s-]+/', ' ', $normalized));
        if (in_array($normalized, self::OPT_OUT_KEYWORDS, true)) return self::OPT_OUT;
        if (in_array($normalized, self::OPT_IN_KEYWORDS, true)) return self::OPT_IN;
        return null;
    }

    private static function secret(): ?string
    {
        $secret = getenv('UNSUBSCRIBE_SECRET') ?: ($_ENV['UNSUBSCRIBE_SECRET'] ?? null);
        return $secret ?: null;
    }

    private static function b64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function sign(string $payload, string $secret): string
    {
        return self::b64url(hash_hmac('sha256', "unsubscribe:{$payload}", $secret, true));
    }

    /** Stateless token: base64url(customerId).hmac. Null when no secret is configured. */
    public static function signUnsubscribeToken(string $customerId): ?string
    {
        $secret = self::secret();
        if (!$secret) return null;
        $payload = self::b64url($customerId);
        return $payload.'.'.self::sign($payload, $secret);
    }

    /** Returns the customer id the token was issued for, or null if it is invalid. */
    public static function verifyUnsubscribeToken($token): ?string
    {
        $secret = self::secret();
        if (!$secret || !is_string($token)) return null;
        $parts = explode('.', $token);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') return null;
        [$payload, $signature] = $parts;
        if (!hash_equals(self::sign($payload, $secret), $signature)) return null;
        $decoded = base64_decode(strtr($payload, '-_', '+/'), true);
        return ($decoded === false || $decoded === '') ? null : $decoded;
    }

    /** Public one-click unsubscribe URL, or null when PUBLIC_API_URL / UNSUBSCRIBE_SECRET are unset. */
    public static function buildUnsubscribeUrl(string $customerId): ?string
    {
        $base = getenv('PUBLIC_API_URL') ?: ($_ENV['PUBLIC_API_URL'] ?? null);
        $token = self::signUnsubscribeToken($customerId);
        if (!$base || !$token) return null;
        return rtrim($base, '/').'/api/v1/public/unsubscribe?token='.rawurlencode($token);
    }

    /** RFC 2369 / RFC 8058 headers that let mail clients show a one-click unsubscribe button. */
    public static function listUnsubscribeHeaders(string $customerId): ?array
    {
        $url = self::buildUnsubscribeUrl($customerId);
        if (!$url) return null;
        return [
            'List-Unsubscribe' => "<{$url}>",
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ];
    }
}
