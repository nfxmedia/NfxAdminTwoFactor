<?php declare(strict_types=1);
// Aufruf: php tests/qrcode.php
// Die Prüfsummen stammen aus QR-Codes, die ein unabhängiger Leser (OpenCV) richtig zurückgelesen hat:
// alle Größen 1 bis 10 und alle acht Masken. Ändert sich der Erzeuger, schlägt dieser Test an.
require __DIR__ . '/../src/Auth/QrCode.php';

use Nfx\AdminTwoFactor\Auth\QrCode;

$hash = static fn (string $text): string => sha1(implode("\n", array_map(
    static fn (array $row): string => implode('', array_map('intval', $row)),
    QrCode::matrix($text)
)));
$expected = [
    'HELLO' => '5fb0fa7a5101d9e966d80495e2189b2ffcdf3735',
    'otpauth://totp/shop.example.com:admin?secret=JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP&issuer=shop.example.com' => '765a30003aec44e218cd55c3da4d2faf37a557ec',
];
foreach ($expected as $text => $sha) {
    assert($hash($text) === $sha, "QR-Code weicht ab: $text => " . $hash($text));
}
assert(\count(QrCode::matrix('HELLO')) === 21);
assert(str_starts_with(QrCode::svg('HELLO'), '<svg '));
try {
    QrCode::matrix(str_repeat('x', 214));
    assert(false, 'zu langer Text muss abgelehnt werden');
} catch (InvalidArgumentException) {
}
echo "ok\n";
