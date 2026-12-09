<?php declare(strict_types=1);

namespace Nfx\AdminTwoFactor\Auth;

/**
 * RFC 6238 (SHA1, 30 s, 6 Stellen), kompatibel mit Google Authenticator, Microsoft Authenticator, 1Password, Bitwarden.
 */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function newSecret(): string
    {
        $bytes = random_bytes(20);
        $bits = '';
        foreach (str_split($bytes) as $c) {
            $bits .= str_pad(decbin(\ord($c)), 8, '0', \STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    public static function code(string $secret, int $step): string
    {
        $key = self::base32Decode($secret);
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $o = \ord($hash[19]) & 0x0F;
        $n = ((\ord($hash[$o]) & 0x7F) << 24) | (\ord($hash[$o + 1]) << 16) | (\ord($hash[$o + 2]) << 8) | \ord($hash[$o + 3]);

        return str_pad((string) ($n % 1_000_000), 6, '0', \STR_PAD_LEFT);
    }

    /** Liefert den Zeitschritt des passenden Codes (±1 Schritt Uhrabweichung) oder null. */
    public static function match(string $secret, string $code, int $time): ?int
    {
        if (!preg_match('/^\d{6}$/', $code)) {
            return null;
        }
        $now = intdiv($time, 30);
        foreach ([$now, $now - 1, $now + 1] as $step) {
            if (hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    public static function uri(string $secret, string $user, string $issuer): string
    {
        return sprintf('otpauth://totp/%s:%s?secret=%s&issuer=%s', rawurlencode($issuer), rawurlencode($user), $secret, rawurlencode($issuer));
    }

    private static function base32Decode(string $s): string
    {
        $bits = '';
        foreach (str_split(strtoupper(rtrim($s, '='))) as $c) {
            $i = strpos(self::ALPHABET, $c);
            if ($i === false) {
                throw new \InvalidArgumentException('Ungültiges TOTP-Geheimnis');
            }
            $bits .= str_pad(decbin($i), 5, '0', \STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (\strlen($byte) === 8) {
                $out .= \chr(bindec($byte));
            }
        }

        return $out;
    }
}
