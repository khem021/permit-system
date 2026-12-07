<?php
declare(strict_types=1);

namespace App\Services;

/**
 * A minimal QR encoder that emits inline SVG.
 *
 * This PHP build has no GD and no Imagick, and a government terminal should
 * not fetch a QR image from a third-party service — that would both break
 * offline and hand the verification code to someone else. So the code is
 * generated here, in pure PHP, as vector output that prints at any size.
 *
 * Scope is deliberately narrow: byte mode, error-correction level M,
 * versions 1-10 (up to 213 bytes). That covers a verification URL several
 * times over and keeps the tables small. Anything longer throws, and the
 * caller falls back to printing the verification code as text.
 */
final class QrSvg
{
    /** Data codewords per block, level M: version => [ecPerBlock, [[blocks, dataCodewords], ...]] */
    private const EC_M = [
        1  => [10, [[1, 16]]],
        2  => [16, [[1, 28]]],
        3  => [26, [[1, 44]]],
        4  => [18, [[2, 32]]],
        5  => [24, [[2, 43]]],
        6  => [16, [[4, 27]]],
        7  => [18, [[4, 31]]],
        8  => [22, [[2, 38], [2, 39]]],
        9  => [22, [[3, 36], [2, 37]]],
        10 => [26, [[4, 43], [1, 44]]],
    ];

    /** Centre coordinates of the alignment patterns, by version. */
    private const ALIGN = [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30],
        6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46],
        10 => [6, 28, 50],
    ];

    /** @var int[] */
    private static array $expTable = [];
    /** @var int[] */
    private static array $logTable = [];

    /**
     * Render $text as an SVG QR code.
     *
     * @param int $size  rendered width/height in pixels
     * @throws \RuntimeException when the text does not fit version 10
     */
    public static function render(string $text, int $size = 120, int $quiet = 4): string
    {
        $matrix  = self::matrix($text);
        $modules = count($matrix);
        $total   = $modules + 2 * $quiet;

        // One path for every dark module keeps the SVG small and crisp.
        $path = '';
        for ($y = 0; $y < $modules; $y++) {
            for ($x = 0; $x < $modules; $x++) {
                if ($matrix[$y][$x] === 1) {
                    $path .= 'M' . ($x + $quiet) . ' ' . ($y + $quiet) . 'h1v1h-1z';
                }
            }
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d" '
            . 'shape-rendering="crispEdges" role="img" aria-label="QR code">'
            . '<rect width="%d" height="%d" fill="#fff"/><path d="%s" fill="#000"/></svg>',
            $size, $size, $total, $total, $total, $total, $path
        );
    }

    // ------------------------------------------------------------- encoding

    /** @return array<int,array<int,int>> */
    public static function matrix(string $text): array
    {
        $length = strlen($text);

        // Smallest version that holds the payload, with its 4-bit mode
        // indicator and character count.
        $version = 0;
        foreach (self::EC_M as $v => [$ecPerBlock, $groups]) {
            $dataCodewords = 0;
            foreach ($groups as [$blocks, $count]) {
                $dataCodewords += $blocks * $count;
            }
            $countBits = $v < 10 ? 8 : 16;
            if ($length * 8 + 4 + $countBits <= $dataCodewords * 8) {
                $version = $v;
                break;
            }
        }
        if ($version === 0) {
            throw new \RuntimeException('Payload too long for a version 10 QR code.');
        }

        [$ecPerBlock, $groups] = self::EC_M[$version];
        $dataCodewords = 0;
        foreach ($groups as [$blocks, $count]) {
            $dataCodewords += $blocks * $count;
        }

        // --- bit stream: mode 0100 (byte), length, data, terminator
        $bits = '0100';
        $bits .= str_pad(decbin($length), $version < 10 ? 8 : 16, '0', STR_PAD_LEFT);
        for ($i = 0; $i < $length; $i++) {
            $bits .= str_pad(decbin(ord($text[$i])), 8, '0', STR_PAD_LEFT);
        }
        $capacity = $dataCodewords * 8;
        $bits .= str_repeat('0', min(4, $capacity - strlen($bits)));
        if (strlen($bits) % 8 !== 0) {
            $bits .= str_repeat('0', 8 - strlen($bits) % 8);
        }

        $data = [];
        foreach (str_split($bits, 8) as $byte) {
            $data[] = bindec($byte);
        }
        // Pad alternately with 0xEC and 0x11, as the specification requires.
        $pad = [0xEC, 0x11];
        $p = 0;
        while (count($data) < $dataCodewords) {
            $data[] = $pad[$p++ % 2];
        }

        // --- split into blocks, compute Reed-Solomon parity for each
        self::initGf();
        $dataBlocks = [];
        $ecBlocks   = [];
        $offset     = 0;
        foreach ($groups as [$blocks, $count]) {
            for ($b = 0; $b < $blocks; $b++) {
                $block = array_slice($data, $offset, $count);
                $offset += $count;
                $dataBlocks[] = $block;
                $ecBlocks[]   = self::reedSolomon($block, $ecPerBlock);
            }
        }

        // --- interleave
        $final = [];
        $maxData = max(array_map('count', $dataBlocks));
        for ($i = 0; $i < $maxData; $i++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$i])) {
                    $final[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($ecBlocks as $block) {
                if (isset($block[$i])) {
                    $final[] = $block[$i];
                }
            }
        }

        $stream = '';
        foreach ($final as $byte) {
            $stream .= str_pad(decbin($byte), 8, '0', STR_PAD_LEFT);
        }

        return self::buildMatrix($version, $stream);
    }

    // -------------------------------------------------------------- GF(256)

    private static function initGf(): void
    {
        if (self::$expTable !== []) {
            return;
        }
        $x = 1;
        for ($i = 0; $i < 256; $i++) {
            self::$expTable[$i] = $x;
            self::$logTable[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11D; // the QR generator polynomial
            }
        }
        for ($i = 256; $i < 512; $i++) {
            self::$expTable[$i] = self::$expTable[$i - 255];
        }
    }

    private static function mul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }
        return self::$expTable[(self::$logTable[$a] + self::$logTable[$b]) % 255];
    }

    /** @param int[] $data @return int[] */
    private static function reedSolomon(array $data, int $ecLength): array
    {
        // Generator polynomial: product of (x - a^i) for i in 0..ecLength-1
        $generator = [1];
        for ($i = 0; $i < $ecLength; $i++) {
            $next = array_fill(0, count($generator) + 1, 0);
            foreach ($generator as $j => $coeff) {
                $next[$j]     ^= self::mul($coeff, self::$expTable[$i]);
                $next[$j + 1] ^= $coeff;
            }
            $generator = $next;
        }
        // Reverse so index 0 is the highest power, matching the division below.
        $generator = array_reverse($generator);

        $remainder = array_merge($data, array_fill(0, $ecLength, 0));
        $dataCount = count($data);
        for ($i = 0; $i < $dataCount; $i++) {
            $factor = $remainder[$i];
            if ($factor === 0) {
                continue;
            }
            foreach ($generator as $j => $coeff) {
                $remainder[$i + $j] ^= self::mul($coeff, $factor);
            }
        }
        return array_slice($remainder, $dataCount);
    }

    // --------------------------------------------------------- matrix build

    /** @return array<int,array<int,int>> */
    private static function buildMatrix(int $version, string $stream): array
    {
        $size = $version * 4 + 17;

        // null = free, 0/1 = set module. A parallel map records which cells
        // are function patterns and so must not take data.
        $m = array_fill(0, $size, array_fill(0, $size, null));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        $place = static function (int $x, int $y, int $v) use (&$m, &$reserved, $size): void {
            if ($x >= 0 && $y >= 0 && $x < $size && $y < $size) {
                $m[$y][$x] = $v;
                $reserved[$y][$x] = true;
            }
        };

        // finder patterns with separators
        foreach ([[0, 0], [$size - 7, 0], [0, $size - 7]] as [$fx, $fy]) {
            for ($y = -1; $y <= 7; $y++) {
                for ($x = -1; $x <= 7; $x++) {
                    $inside = $x >= 0 && $x <= 6 && $y >= 0 && $y <= 6;
                    $dark = $inside && (
                        $x === 0 || $x === 6 || $y === 0 || $y === 6
                        || ($x >= 2 && $x <= 4 && $y >= 2 && $y <= 4)
                    );
                    $place($fx + $x, $fy + $y, $dark ? 1 : 0);
                }
            }
        }

        // timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            $place($i, 6, $i % 2 === 0 ? 1 : 0);
            $place(6, $i, $i % 2 === 0 ? 1 : 0);
        }

        // alignment patterns, skipping those that collide with a finder
        $centres = self::ALIGN[$version];
        foreach ($centres as $cy) {
            foreach ($centres as $cx) {
                $nearFinder = ($cx <= 8 && $cy <= 8)
                    || ($cx <= 8 && $cy >= $size - 9)
                    || ($cx >= $size - 9 && $cy <= 8);
                if ($nearFinder) {
                    continue;
                }
                for ($y = -2; $y <= 2; $y++) {
                    for ($x = -2; $x <= 2; $x++) {
                        $dark = abs($x) === 2 || abs($y) === 2 || ($x === 0 && $y === 0);
                        $place($cx + $x, $cy + $y, $dark ? 1 : 0);
                    }
                }
            }
        }

        // dark module
        $place(8, $size - 8, 1);

        // reserve the format areas
        for ($i = 0; $i < 9; $i++) {
            if ($m[$i][8] === null) { $place(8, $i, 0); }
            if ($m[8][$i] === null) { $place($i, 8, 0); }
        }
        for ($i = 0; $i < 8; $i++) {
            if ($m[$size - 1 - $i][8] === null) { $place(8, $size - 1 - $i, 0); }
            if ($m[8][$size - 1 - $i] === null) { $place($size - 1 - $i, 8, 0); }
        }

        // version information, versions 7 and above
        if ($version >= 7) {
            $versionBits = self::versionBits($version);
            for ($i = 0; $i < 18; $i++) {
                $bit = ($versionBits >> $i) & 1;
                $x = (int) ($i / 3);
                $y = $size - 11 + ($i % 3);
                $place($x, $y, $bit);
                $place($y, $x, $bit);
            }
        }

        // --- lay the data in, two columns at a time, bottom-right upwards
        $pos = 0;
        $len = strlen($stream);
        $upward = true;
        for ($right = $size - 1; $right > 0; $right -= 2) {
            if ($right === 6) {
                $right = 5; // the vertical timing column is skipped entirely
            }
            for ($v = 0; $v < $size; $v++) {
                $y = $upward ? $size - 1 - $v : $v;
                for ($c = 0; $c < 2; $c++) {
                    $x = $right - $c;
                    if ($reserved[$y][$x]) {
                        continue;
                    }
                    $m[$y][$x] = $pos < $len ? (int) $stream[$pos] : 0;
                    $pos++;
                }
            }
            $upward = !$upward;
        }

        // --- choose the mask with the lowest penalty
        $best = null;
        $bestScore = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = self::applyMask($m, $reserved, $mask, $size);
            self::writeFormat($candidate, $mask, $size);
            $score = self::penalty($candidate, $size);
            if ($score < $bestScore) {
                $bestScore = $score;
                $best = $candidate;
            }
        }
        return $best;
    }

    private static function applyMask(array $m, array $reserved, int $mask, int $size): array
    {
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($reserved[$y][$x]) {
                    continue;
                }
                switch ($mask) {
                    case 0: $flip = ($y + $x) % 2 === 0; break;
                    case 1: $flip = $y % 2 === 0; break;
                    case 2: $flip = $x % 3 === 0; break;
                    case 3: $flip = ($y + $x) % 3 === 0; break;
                    case 4: $flip = ((int) ($y / 2) + (int) ($x / 3)) % 2 === 0; break;
                    case 5: $flip = (($y * $x) % 2) + (($y * $x) % 3) === 0; break;
                    case 6: $flip = ((($y * $x) % 2) + (($y * $x) % 3)) % 2 === 0; break;
                    default: $flip = ((($y + $x) % 2) + (($y * $x) % 3)) % 2 === 0; break;
                }
                if ($flip) {
                    $m[$y][$x] ^= 1;
                }
            }
        }
        return $m;
    }

    /** 15-bit BCH format information for level M and the given mask. */
    private static function writeFormat(array &$m, int $mask, int $size): void
    {
        $format = (0x00 << 3) | $mask;       // level M is 0b00
        $value  = $format << 10;
        for ($i = 14; $i >= 10; $i--) {
            if (($value >> $i) & 1) {
                $value ^= 0x537 << ($i - 10); // generator 10100110111
            }
        }
        $bits = (($format << 10) | $value) ^ 0x5412; // the fixed mask pattern

        // First copy, around the top-left finder. The bits run most
        // significant first along row 8, then up column 8.
        for ($i = 0; $i <= 5; $i++) {
            $m[8][$i] = ($bits >> (14 - $i)) & 1;
        }
        $m[8][7] = ($bits >> 8) & 1;
        $m[8][8] = ($bits >> 7) & 1;
        $m[7][8] = ($bits >> 6) & 1;
        for ($r = 0; $r <= 5; $r++) {
            $m[$r][8] = ($bits >> $r) & 1;
        }
        // Second copy: bits 0-6 run up column 8 from the bottom, then the
        // dark module, then bits 7-14 run along row 8 to the right edge.
        for ($i = 0; $i <= 6; $i++) {
            $m[$size - 1 - $i][8] = ($bits >> $i) & 1;
        }
        for ($i = 7; $i <= 14; $i++) {
            $m[8][$size - 15 + $i] = ($bits >> $i) & 1;
        }
        $m[$size - 8][8] = 1; // the dark module is never overwritten
    }

    /** 18-bit BCH version information, versions 7 and above. */
    private static function versionBits(int $version): int
    {
        $value = $version << 12;
        for ($i = 17; $i >= 12; $i--) {
            if (($value >> $i) & 1) {
                $value ^= 0x1F25 << ($i - 12);
            }
        }
        return ($version << 12) | $value;
    }

    /** The four penalty rules from the specification. */
    private static function penalty(array $m, int $size): int
    {
        $score = 0;

        // Rule 1: runs of five or more of the same colour
        for ($i = 0; $i < $size; $i++) {
            foreach ([true, false] as $isRow) {
                $run = 1;
                for ($j = 1; $j < $size; $j++) {
                    $a = $isRow ? $m[$i][$j] : $m[$j][$i];
                    $b = $isRow ? $m[$i][$j - 1] : $m[$j - 1][$i];
                    if ($a === $b) {
                        $run++;
                    } else {
                        if ($run >= 5) { $score += $run - 2; }
                        $run = 1;
                    }
                }
                if ($run >= 5) { $score += $run - 2; }
            }
        }

        // Rule 2: 2x2 blocks of one colour
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                $v = $m[$y][$x];
                if ($v === $m[$y][$x + 1] && $v === $m[$y + 1][$x] && $v === $m[$y + 1][$x + 1]) {
                    $score += 3;
                }
            }
        }

        // Rule 3: the finder-like pattern 1011101 with four light modules
        $patterns = [
            [1, 0, 1, 1, 1, 0, 1, 0, 0, 0, 0],
            [0, 0, 0, 0, 1, 0, 1, 1, 1, 0, 1],
        ];
        for ($i = 0; $i < $size; $i++) {
            for ($j = 0; $j <= $size - 11; $j++) {
                foreach ($patterns as $pattern) {
                    $row = true;
                    $col = true;
                    for ($k = 0; $k < 11; $k++) {
                        if ($m[$i][$j + $k] !== $pattern[$k]) { $row = false; }
                        if ($m[$j + $k][$i] !== $pattern[$k]) { $col = false; }
                    }
                    if ($row) { $score += 40; }
                    if ($col) { $score += 40; }
                }
            }
        }

        // Rule 4: deviation from an even balance of dark and light
        $dark = 0;
        for ($y = 0; $y < $size; $y++) {
            $dark += array_sum($m[$y]);
        }
        $percent = ($dark * 100) / ($size * $size);
        $score += ((int) (abs($percent - 50) / 5)) * 10;

        return $score;
    }
}
