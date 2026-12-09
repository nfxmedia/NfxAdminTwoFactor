<?php declare(strict_types=1);
// Prüft Totp gegen die Testwerte aus RFC 6238, Anhang B (SHA1, auf 6 Stellen gekürzt). Aufruf: php tests/totp-rfc6238.php

require __DIR__ . '/../src/Auth/Totp.php';

use Nfx\AdminTwoFactor\Auth\Totp;

$secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // "12345678901234567890"
foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 2000000000 => '279037'] as $time => $code) {
    assert(Totp::code($secret, intdiv($time, 30)) === $code, "Code für T=$time");
    assert(Totp::match($secret, $code, $time) === intdiv($time, 30));
    assert(Totp::match($secret, $code, $time + 30) === intdiv($time, 30), 'ein Schritt Uhrabweichung');
    assert(Totp::match($secret, $code, $time + 90) === null, 'alter Code gilt nicht mehr');
}
assert(Totp::match($secret, '28708', 59) === null && Totp::match($secret, '287082 ', 59) === null);
assert(strlen(Totp::newSecret()) === 32 && Totp::newSecret() !== Totp::newSecret());
echo "TOTP RFC 6238: ok\n";
