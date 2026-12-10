<?php declare(strict_types=1);

namespace Nfx\AdminTwoFactor\Auth;

/**
 * QR-Code (ISO 18004) als SVG, ohne fremde Bibliothek: Das App-Geheimnis soll den Shop nie verlassen,
 * ein QR-Dienst im Netz scheidet deshalb aus. Byte-Modus, Fehlerkorrektur M, Versionen 1 bis 10
 * (bis 213 Bytes). Das reicht für otpauth-Links.
 */
final class QrCode
{
    /** Fehlerkorrektur-Bytes je Block und Anzahl Blöcke, Stufe M, Index = Version. */
    private const ECC = [1 => 10, 16, 26, 18, 24, 16, 18, 22, 22, 26];
    private const BLOCKS = [1 => 1, 1, 1, 2, 2, 4, 4, 4, 5, 5];

    public static function svg(string $text): string
    {
        $m = self::matrix($text);
        $n = \count($m);
        $path = '';
        foreach ($m as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $path .= sprintf('M%d,%dh1v1h-1z', $x + 4, $y + 4);
                }
            }
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %1$d" shape-rendering="crispEdges"><rect width="100%%" height="100%%" fill="#fff"/><path d="%2$s" fill="#000"/></svg>',
            $n + 8, $path
        );
    }

    /**
     * @return list<list<bool>> Zeilen von oben nach unten, true = dunkel
     */
    public static function matrix(string $text, ?int $forceMask = null): array
    {
        $len = \strlen($text);
        for ($v = 1; ; ++$v) {
            if ($v > 10) {
                throw new \InvalidArgumentException('Text zu lang für den QR-Code');
            }
            $total = self::totalCodewords($v);
            $dataLen = $total - self::ECC[$v] * self::BLOCKS[$v];
            $countBits = $v < 10 ? 8 : 16;
            if (4 + $countBits + 8 * $len <= $dataLen * 8) {
                break;
            }
        }

        // Datenstrom: Modus Byte, Länge, Daten, Abschluss, Füllbytes
        $bits = '0100' . str_pad(decbin($len), $countBits, '0', \STR_PAD_LEFT);
        foreach (str_split($text) as $c) {
            $bits .= str_pad(decbin(\ord($c)), 8, '0', \STR_PAD_LEFT);
        }
        $bits .= str_repeat('0', min(4, $dataLen * 8 - \strlen($bits)));
        $bits .= str_repeat('0', (8 - \strlen($bits) % 8) % 8);
        $data = array_map('bindec', str_split($bits, 8));
        for ($pad = 0xEC; \count($data) < $dataLen; $pad ^= 0xEC ^ 0x11) {
            $data[] = $pad;
        }

        // In Blöcke teilen, Fehlerkorrektur anhängen, verschränken
        $blocks = self::BLOCKS[$v];
        $short = intdiv($total, $blocks) - self::ECC[$v];
        $divisor = self::rsDivisor(self::ECC[$v]);
        $dataBlocks = $eccBlocks = [];
        for ($b = 0, $pos = 0; $b < $blocks; ++$b) {
            $size = $short + ($b >= $blocks - $total % $blocks ? 1 : 0);
            $dataBlocks[] = \array_slice($data, $pos, $size);
            $eccBlocks[] = self::rsRemainder($dataBlocks[$b], $divisor);
            $pos += $size;
        }
        $stream = [];
        for ($i = 0; $i <= $short; ++$i) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$i])) {
                    $stream[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < self::ECC[$v]; ++$i) {
            foreach ($eccBlocks as $block) {
                $stream[] = $block[$i];
            }
        }

        // Feste Muster
        $n = 17 + 4 * $v;
        $m = $fn = array_fill(0, $n, array_fill(0, $n, false));
        $set = static function (int $x, int $y, bool $dark) use (&$m, &$fn, $n): void {
            if ($x >= 0 && $x < $n && $y >= 0 && $y < $n) {
                $m[$y][$x] = $dark;
                $fn[$y][$x] = true;
            }
        };
        for ($i = 0; $i < $n; ++$i) {
            $set(6, $i, $i % 2 === 0);
            $set($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$n - 4, 3], [3, $n - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; ++$dy) {
                for ($dx = -4; $dx <= 4; ++$dx) {
                    $d = max(abs($dx), abs($dy));
                    $set($cx + $dx, $cy + $dy, $d !== 2 && $d !== 4);
                }
            }
        }
        $align = $v === 1 ? [] : ($v < 7 ? [6, $n - 7] : [6, intdiv($n - 1, 2), $n - 7]);
        $last = \count($align) - 1;
        foreach ($align as $i => $cx) {
            foreach ($align as $j => $cy) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                    continue; // dort liegen die drei großen Ecken
                }
                for ($dy = -2; $dy <= 2; ++$dy) {
                    for ($dx = -2; $dx <= 2; ++$dx) {
                        $set($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        if ($v >= 7) {
            $rem = $v;
            for ($i = 0; $i < 12; ++$i) {
                $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            }
            $info = $v << 12 | $rem;
            for ($i = 0; $i < 18; ++$i) {
                $dark = (($info >> $i) & 1) === 1;
                $set($n - 11 + $i % 3, intdiv($i, 3), $dark);
                $set(intdiv($i, 3), $n - 11 + $i % 3, $dark);
            }
        }
        $drawFormat = static function (int $mask) use ($set, $n): void {
            $rem = $mask; // Stufe M hat die Kennung 0
            for ($i = 0; $i < 10; ++$i) {
                $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
            }
            $f = ($mask << 10 | $rem) ^ 0x5412;
            $bit = static fn (int $i): bool => (($f >> $i) & 1) === 1;
            for ($i = 0; $i <= 5; ++$i) {
                $set(8, $i, $bit($i));
            }
            $set(8, 7, $bit(6));
            $set(8, 8, $bit(7));
            $set(7, 8, $bit(8));
            for ($i = 9; $i < 15; ++$i) {
                $set(14 - $i, 8, $bit($i));
            }
            for ($i = 0; $i < 8; ++$i) {
                $set($n - 1 - $i, 8, $bit($i));
            }
            for ($i = 8; $i < 15; ++$i) {
                $set(8, $n - 15 + $i, $bit($i));
            }
            $set(8, $n - 8, true);
        };
        $drawFormat(0); // reserviert die Felder, der Inhalt folgt je Maske

        // Daten im Zickzack von unten rechts
        $i = 0;
        $bitCount = \count($stream) * 8;
        for ($right = $n - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $n; ++$vert) {
                for ($j = 0; $j < 2; ++$j) {
                    $x = $right - $j;
                    $y = (($right + 1) & 2) === 0 ? $n - 1 - $vert : $vert;
                    if (!$fn[$y][$x] && $i < $bitCount) {
                        $m[$y][$x] = (($stream[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        ++$i;
                    }
                }
            }
        }

        // Maske mit den wenigsten Strafpunkten wählen
        $base = $m;
        $best = null;
        $bestPenalty = \PHP_INT_MAX;
        foreach ($forceMask !== null ? [$forceMask] : range(0, 7) as $mask) {
            $m = $base;
            for ($y = 0; $y < $n; ++$y) {
                for ($x = 0; $x < $n; ++$x) {
                    if (!$fn[$y][$x] && self::masked($mask, $x, $y)) {
                        $m[$y][$x] = !$m[$y][$x];
                    }
                }
            }
            $drawFormat($mask);
            $penalty = self::penalty($m);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $best = $m;
            }
        }

        return $best;
    }

    private static function totalCodewords(int $v): int
    {
        $modules = (16 * $v + 128) * $v + 64;
        if ($v >= 2) {
            $a = intdiv($v, 7) + 2;
            $modules -= (25 * $a - 10) * $a - 55;
        }

        return intdiv($modules - ($v >= 7 ? 36 : 0), 8);
    }

    private static function masked(int $mask, int $x, int $y): bool
    {
        return match ($mask) {
            0 => ($x + $y) % 2 === 0,
            1 => $y % 2 === 0,
            2 => $x % 3 === 0,
            3 => ($x + $y) % 3 === 0,
            4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
            5 => $x * $y % 2 + $x * $y % 3 === 0,
            6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
            7 => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
        };
    }

    /** Strafpunkte nach Norm: lange Läufe, 2×2-Flächen, Muster wie die Ecken, Hell-Dunkel-Verhältnis. */
    private static function penalty(array $m): int
    {
        $n = \count($m);
        $lines = [];
        $dark = 0;
        for ($i = 0; $i < $n; ++$i) {
            $row = $col = '';
            for ($j = 0; $j < $n; ++$j) {
                $row .= $m[$i][$j] ? '1' : '0';
                $col .= $m[$j][$i] ? '1' : '0';
            }
            $lines[] = $row;
            $lines[] = $col;
            $dark += substr_count($row, '1');
        }
        $p = 0;
        foreach ($lines as $line) {
            preg_match_all('/0{5,}|1{5,}/', $line, $runs);
            foreach ($runs[0] as $run) {
                $p += \strlen($run) - 2;
            }
            // ponytail: ohne den weißen Rand der Norm gezählt; wirkt nur auf die Wahl der Maske, jede Maske ist lesbar
            $p += 40 * (preg_match_all('/(?=10111010000|00001011101)/', $line));
        }
        for ($y = 0; $y < $n - 1; ++$y) {
            for ($x = 0; $x < $n - 1; ++$x) {
                $c = $m[$y][$x];
                if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) {
                    $p += 3;
                }
            }
        }

        return $p + 10 * intdiv((int) abs($dark * 20 - $n * $n * 10), $n * $n);
    }

    /** Reed-Solomon über GF(256) mit Polynom 0x11D. */
    private static function rsDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; ++$i) {
            for ($j = 0; $j < $degree; ++$j) {
                $result[$j] = self::gfMul($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMul($root, 2);
        }

        return $result;
    }

    private static function rsRemainder(array $data, array $divisor): array
    {
        $result = array_fill(0, \count($divisor), 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coef) {
                $result[$i] ^= self::gfMul($coef, $factor);
            }
        }

        return $result;
    }

    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; --$i) {
            $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
            $z ^= (($y >> $i) & 1) * $x;
        }

        return $z;
    }
}
