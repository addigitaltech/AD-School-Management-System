<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * QR Code encoder with no dependencies: byte mode, error correction level M, versions 1 to 10 (up to 213 bytes).
 *
 * This is a line-by-line port of a reference encoder whose output was decoded back by a QR reader for 500 random
 * texts across every version. The unit tests pin this port to that reference (codewords, mask and module matrix).
 */
final class QrCode
{
    /** version => [error-correction codewords per block, [[block count, data codewords per block], ...]] */
    private const TABLE = [
        1 => [10, [[1, 16]]], 2 => [16, [[1, 28]]], 3 => [26, [[1, 44]]], 4 => [18, [[2, 32]]], 5 => [24, [[2, 43]]],
        6 => [16, [[4, 27]]], 7 => [18, [[4, 31]]], 8 => [22, [[2, 38], [2, 39]]], 9 => [22, [[3, 36], [2, 37]]], 10 => [26, [[4, 43], [1, 44]]],
    ];

    private const ALIGN = [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30],
        6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50],
    ];

    public const MAX_BYTES = 213;

    /** @var array<int, int> */
    private static array $exp = [];

    /** @var array<int, int> */
    private static array $log = [];

    /**
     * @return array{version: int, mask: int, codewords: string, matrix: list<list<bool>>}
     */
    public static function encode(string $text): array
    {
        [$version, $codewords] = self::buildCodewords($text);
        $n = 17 + 4 * $version;
        [$base, $function] = self::makeMatrix($version, $codewords);

        $bestScore = null;
        $bestMask = 0;
        $bestMatrix = [];
        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = self::applyMask($base, $function, $n, $mask);
            self::writeFormat($candidate, $n, $mask);
            $score = self::penalty($candidate, $n);
            if ($bestScore === null || $score < $bestScore) {
                $bestScore = $score;
                $bestMask = $mask;
                $bestMatrix = $candidate;
            }
        }

        return ['version' => $version, 'mask' => $bestMask, 'codewords' => self::toHex($codewords), 'matrix' => $bestMatrix];
    }

    /** One line per row, "1" for a dark module. Used by tests and for debugging. */
    public static function matrixText(array $matrix): string
    {
        return implode("\n", array_map(fn (array $row) => implode('', array_map(fn ($dark) => $dark ? '1' : '0', $row)), $matrix));
    }

    private static function initField(): void
    {
        if (self::$exp !== []) {
            return;
        }
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            self::$exp[$i] = $x;
            self::$log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            self::$exp[$i] = self::$exp[$i - 255];
        }
    }

    private static function gfMul(int $a, int $b): int
    {
        return ($a === 0 || $b === 0) ? 0 : self::$exp[self::$log[$a] + self::$log[$b]];
    }

    /** @return list<int> highest degree first */
    private static function rsGenerator(int $degree): array
    {
        $poly = [1];
        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            foreach ($poly as $j => $coefficient) {
                $next[$j] ^= $coefficient;
                $next[$j + 1] ^= self::gfMul($coefficient, self::$exp[$i]);
            }
            $poly = $next;
        }

        return $poly;
    }

    /**
     * @param  list<int>  $data
     * @return list<int>
     */
    private static function rsRemainder(array $data, int $degree): array
    {
        $generator = self::rsGenerator($degree);
        $remainder = array_fill(0, $degree, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ $remainder[0];
            array_shift($remainder);
            $remainder[] = 0;
            for ($i = 0; $i < $degree; $i++) {
                $remainder[$i] ^= self::gfMul($generator[$i + 1], $factor);
            }
        }

        return $remainder;
    }

    private static function dataCapacity(int $version): int
    {
        $total = 0;
        foreach (self::TABLE[$version][1] as [$count, $size]) {
            $total += $count * $size;
        }

        return $total;
    }

    private static function pickVersion(int $length): int
    {
        for ($version = 1; $version <= 10; $version++) {
            $countBits = $version <= 9 ? 8 : 16;
            if (4 + $countBits + 8 * $length <= 8 * self::dataCapacity($version)) {
                return $version;
            }
        }
        throw new InvalidArgumentException('Text is too long for a QR code of this size ('.self::MAX_BYTES.' bytes at most).');
    }

    /** @param list<int> $bits */
    private static function appendBits(array &$bits, int $value, int $count): void
    {
        for ($i = $count - 1; $i >= 0; $i--) {
            $bits[] = ($value >> $i) & 1;
        }
    }

    /** @return array{0: int, 1: list<int>} */
    private static function buildCodewords(string $text): array
    {
        self::initField();
        $data = array_values(unpack('C*', $text) ?: []);
        $version = self::pickVersion(count($data));

        $bits = [];
        self::appendBits($bits, 0b0100, 4);
        self::appendBits($bits, count($data), $version <= 9 ? 8 : 16);
        foreach ($data as $byte) {
            self::appendBits($bits, $byte, 8);
        }
        $capacityBits = 8 * self::dataCapacity($version);
        self::appendBits($bits, 0, min(4, $capacityBits - count($bits)));
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $codewords = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $value = 0;
            for ($k = 0; $k < 8; $k++) {
                $value = ($value << 1) | $bits[$i + $k];
            }
            $codewords[] = $value;
        }
        $pad = [0xEC, 0x11];
        $padIndex = 0;
        while (count($codewords) < self::dataCapacity($version)) {
            $codewords[] = $pad[$padIndex % 2];
            $padIndex++;
        }

        [$eccLength, $groups] = self::TABLE[$version];
        $blocks = [];
        $position = 0;
        foreach ($groups as [$count, $size]) {
            for ($b = 0; $b < $count; $b++) {
                $block = array_slice($codewords, $position, $size);
                $position += $size;
                $blocks[] = [$block, self::rsRemainder($block, $eccLength)];
            }
        }

        $longest = 0;
        foreach ($blocks as [$block]) {
            $longest = max($longest, count($block));
        }
        $out = [];
        for ($i = 0; $i < $longest; $i++) {
            foreach ($blocks as [$block]) {
                if ($i < count($block)) {
                    $out[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $eccLength; $i++) {
            foreach ($blocks as [, $ecc]) {
                $out[] = $ecc[$i];
            }
        }

        return [$version, $out];
    }

    private static function bch(int $value, int $poly, int $totalBits, int $dataBits): int
    {
        $v = $value << ($totalBits - $dataBits);
        $polyLength = strlen(decbin($poly));
        for ($i = $totalBits - 1; $i >= $totalBits - $dataBits; $i--) {
            if (($v >> $i) & 1) {
                $v ^= $poly << ($i - ($polyLength - 1));
            }
        }

        return ($value << ($totalBits - $dataBits)) | $v;
    }

    private static function formatBits(int $mask): int
    {
        return self::bch($mask, 0x537, 15, 5) ^ 0x5412; // error correction level M is 00
    }

    private static function versionBits(int $version): int
    {
        return self::bch($version, 0x1F25, 18, 6);
    }

    /**
     * @param  list<int>  $codewords
     * @return array{0: list<list<bool>>, 1: list<list<bool>>}
     */
    private static function makeMatrix(int $version, array $codewords): array
    {
        $n = 17 + 4 * $version;
        $mod = array_fill(0, $n, array_fill(0, $n, false));
        $func = array_fill(0, $n, array_fill(0, $n, false));
        $set = function (int $r, int $c, bool $dark) use (&$mod, &$func): void {
            $mod[$r][$c] = $dark;
            $func[$r][$c] = true;
        };

        $finder = function (int $r0, int $c0) use ($n, $set): void {
            for ($dr = -1; $dr <= 7; $dr++) {
                for ($dc = -1; $dc <= 7; $dc++) {
                    $r = $r0 + $dr;
                    $c = $c0 + $dc;
                    if ($r >= 0 && $r < $n && $c >= 0 && $c < $n) {
                        $ring = max(abs($dr - 3), abs($dc - 3));
                        $set($r, $c, $ring !== 2 && $ring !== 4);
                    }
                }
            }
        };
        $finder(0, 0);
        $finder(0, $n - 7);
        $finder($n - 7, 0);

        for ($i = 8; $i < $n - 8; $i++) {
            $set(6, $i, $i % 2 === 0);
            $set($i, 6, $i % 2 === 0);
        }

        $centres = self::ALIGN[$version];
        $last = $centres === [] ? 0 : $centres[count($centres) - 1];
        foreach ($centres as $r) {
            foreach ($centres as $c) {
                if (($r === 6 && $c === 6) || ($r === 6 && $c === $last) || ($r === $last && $c === 6)) {
                    continue;
                }
                for ($dr = -2; $dr <= 2; $dr++) {
                    for ($dc = -2; $dc <= 2; $dc++) {
                        $set($r + $dr, $c + $dc, max(abs($dr), abs($dc)) !== 1);
                    }
                }
            }
        }

        for ($i = 0; $i < 9; $i++) {
            $func[8][$i] = true;
            $func[$i][8] = true;
        }
        for ($i = 0; $i < 8; $i++) {
            $func[8][$n - 1 - $i] = true;
            $func[$n - 1 - $i][8] = true;
        }
        $set($n - 8, 8, true);

        if ($version >= 7) {
            $versionBits = self::versionBits($version);
            for ($i = 0; $i < 18; $i++) {
                $bit = (($versionBits >> $i) & 1) === 1;
                $a = $n - 11 + $i % 3;
                $b = intdiv($i, 3);
                $set($a, $b, $bit);
                $set($b, $a, $bit);
            }
        }

        $bitstream = [];
        foreach ($codewords as $codeword) {
            for ($i = 7; $i >= 0; $i--) {
                $bitstream[] = ($codeword >> $i) & 1;
            }
        }
        $total = count($bitstream);
        $index = 0;
        $c = $n - 1;
        $upward = true;
        while ($c > 0) {
            if ($c === 6) {
                $c--;
            }
            $rows = $upward ? range($n - 1, 0, -1) : range(0, $n - 1);
            foreach ($rows as $r) {
                foreach ([$c, $c - 1] as $cc) {
                    if (! $func[$r][$cc]) {
                        $mod[$r][$cc] = $index < $total ? $bitstream[$index] === 1 : false;
                        $index++;
                    }
                }
            }
            $upward = ! $upward;
            $c -= 2;
        }

        return [$mod, $func];
    }

    private static function maskApplies(int $mask, int $r, int $c): bool
    {
        return match ($mask) {
            0 => ($r + $c) % 2 === 0,
            1 => $r % 2 === 0,
            2 => $c % 3 === 0,
            3 => ($r + $c) % 3 === 0,
            4 => (intdiv($r, 2) + intdiv($c, 3)) % 2 === 0,
            5 => (($r * $c) % 2) + (($r * $c) % 3) === 0,
            6 => ((($r * $c) % 2) + (($r * $c) % 3)) % 2 === 0,
            default => ((($r + $c) % 2) + (($r * $c) % 3)) % 2 === 0,
        };
    }

    /**
     * @param  list<list<bool>>  $mod
     * @param  list<list<bool>>  $func
     * @return list<list<bool>>
     */
    private static function applyMask(array $mod, array $func, int $n, int $mask): array
    {
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if (! $func[$r][$c] && self::maskApplies($mask, $r, $c)) {
                    $mod[$r][$c] = ! $mod[$r][$c];
                }
            }
        }

        return $mod;
    }

    /** @param list<list<bool>> $mat */
    private static function writeFormat(array &$mat, int $n, int $mask): void
    {
        $bits = self::formatBits($mask);
        $bit = fn (int $i): bool => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i < 6; $i++) {
            $mat[$i][8] = $bit($i);
        }
        $mat[7][8] = $bit(6);
        $mat[8][8] = $bit(7);
        $mat[8][7] = $bit(8);
        for ($i = 9; $i < 15; $i++) {
            $mat[8][14 - $i] = $bit($i);
        }
        for ($i = 0; $i < 8; $i++) {
            $mat[8][$n - 1 - $i] = $bit($i);
        }
        for ($i = 8; $i < 15; $i++) {
            $mat[$n - 15 + $i][8] = $bit($i);
        }
        $mat[$n - 8][8] = true;
    }

    /** @param list<list<bool>> $mat */
    private static function penalty(array $mat, int $n): int
    {
        $columns = [];
        for ($c = 0; $c < $n; $c++) {
            $column = [];
            for ($r = 0; $r < $n; $r++) {
                $column[] = $mat[$r][$c];
            }
            $columns[] = $column;
        }

        $score = 0;
        foreach ([$mat, $columns] as $lines) {
            foreach ($lines as $line) {
                $run = 1;
                for ($i = 1; $i < $n; $i++) {
                    if ($line[$i] === $line[$i - 1]) {
                        $run++;
                    } else {
                        if ($run >= 5) {
                            $score += $run - 2;
                        }
                        $run = 1;
                    }
                }
                if ($run >= 5) {
                    $score += $run - 2;
                }
            }
        }

        for ($r = 0; $r < $n - 1; $r++) {
            for ($c = 0; $c < $n - 1; $c++) {
                if ($mat[$r][$c] === $mat[$r][$c + 1] && $mat[$r][$c] === $mat[$r + 1][$c] && $mat[$r][$c] === $mat[$r + 1][$c + 1]) {
                    $score += 3;
                }
            }
        }

        $patternA = [true, false, true, true, true, false, true, false, false, false, false];
        $patternB = array_reverse($patternA);
        foreach ([$mat, $columns] as $lines) {
            foreach ($lines as $line) {
                for ($i = 0; $i < $n - 10; $i++) {
                    $window = array_slice($line, $i, 11);
                    if ($window === $patternA || $window === $patternB) {
                        $score += 40;
                    }
                }
            }
        }

        $dark = 0;
        foreach ($mat as $row) {
            foreach ($row as $module) {
                if ($module) {
                    $dark++;
                }
            }
        }
        $total = $n * $n;
        $score += 10 * intdiv(abs($dark * 100 - $total * 50), $total * 5);

        return $score;
    }

    /** @param list<int> $bytes */
    private static function toHex(array $bytes): string
    {
        return implode('', array_map(fn (int $byte) => sprintf('%02x', $byte), $bytes));
    }
}
