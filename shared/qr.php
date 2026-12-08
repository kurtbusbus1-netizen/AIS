<?php
// QR code generator (byte mode, error correction level M, versions 1 to 10), drawn as SVG.
// Self-contained so the attendance QR works offline with no outside library or web service.
// Follows ISO/IEC 18004: data encoding, Reed-Solomon error correction, block interleaving,
// function patterns, the 8 data masks with penalty scoring, and BCH-coded format/version bits.

final class QrCode
{
    /** @var array<int, array<int, bool>> */
    private array $mod = [];
    /** @var array<int, array<int, bool>> */
    private array $fn = [];
    private int $size;

    // Level M: error-correction codewords per block and number of blocks, for versions 1..10
    private const ECC_PER_BLOCK = [1 => 10, 16, 26, 18, 24, 16, 18, 22, 22, 26];
    private const NUM_BLOCKS    = [1 => 1, 1, 1, 2, 2, 4, 4, 4, 5, 5];

    private function __construct(private int $ver) { $this->size = $ver * 4 + 17; }

    /** Encodes text (UTF-8 bytes) using the smallest version that fits. Returns the module grid (true = dark). */
    public static function encode(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        for ($v = 1; $v <= 10; $v++) {
            $cap = self::dataCodewords($v) * 8;
            $need = 4 + ($v < 10 ? 8 : 16) + count($bytes) * 8;
            if ($need <= $cap) return (new self($v))->build($bytes);
        }
        throw new InvalidArgumentException('Text is too long for a QR code.');
    }

    /** SVG markup for the code, with the standard 4-module quiet zone. */
    public static function svg(string $text, string $label = 'QR code'): string
    {
        $m = self::encode($text);
        $n = count($m);
        $q = 4;
        $d = '';
        foreach ($m as $y => $row) {
            // One rectangle per run of dark modules keeps the SVG small
            for ($x = 0; $x < $n; $x++) {
                if (!$row[$x]) continue;
                $start = $x;
                while ($x + 1 < $n && $row[$x + 1]) $x++;
                $len = $x - $start + 1;
                $d .= 'M' . ($start + $q) . ' ' . ($y + $q) . "h{$len}v1h-{$len}z";
            }
        }
        $w = $n + 2 * $q;
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $w . ' ' . $w . '" shape-rendering="crispEdges" role="img" aria-label="' . htmlspecialchars($label, ENT_QUOTES) . '">'
            . '<rect width="' . $w . '" height="' . $w . '" fill="#fff"/><path d="' . $d . '" fill="#000"/></svg>';
    }

    // ---------- Capacity ----------
    private static function rawModules(int $v): int
    {
        $r = (16 * $v + 128) * $v + 64;
        if ($v >= 2) { $a = intdiv($v, 7) + 2; $r -= (25 * $a - 10) * $a - 55; if ($v >= 7) $r -= 36; }
        return $r;
    }
    private static function dataCodewords(int $v): int
    {
        return intdiv(self::rawModules($v), 8) - self::ECC_PER_BLOCK[$v] * self::NUM_BLOCKS[$v];
    }

    // ---------- Build ----------
    private function build(array $bytes): array
    {
        $v = $this->ver;
        // Bit stream: mode 0100 (byte), character count, data, terminator, pad to byte, pad codewords
        $bits = [];
        $put = function (int $val, int $len) use (&$bits) { for ($i = $len - 1; $i >= 0; $i--) $bits[] = ($val >> $i) & 1; };
        $put(4, 4);
        $put(count($bytes), $v < 10 ? 8 : 16);
        foreach ($bytes as $b) $put($b, 8);
        $cap = self::dataCodewords($v) * 8;
        $put(0, min(4, $cap - count($bits)));
        $put(0, (8 - count($bits) % 8) % 8);
        for ($pad = 0xEC; count($bits) < $cap; $pad ^= 0xEC ^ 0x11) $put($pad, 8);
        $data = [];
        foreach (array_chunk($bits, 8) as $c) { $x = 0; foreach ($c as $bit) $x = ($x << 1) | $bit; $data[] = $x; }

        $codewords = $this->addEccAndInterleave($data);

        for ($y = 0; $y < $this->size; $y++) { $this->mod[$y] = array_fill(0, $this->size, false); $this->fn[$y] = array_fill(0, $this->size, false); }
        $this->drawFunctionPatterns();
        $this->drawCodewords($codewords);

        // Pick the mask with the lowest penalty
        $best = 0; $bestScore = PHP_INT_MAX;
        for ($m = 0; $m < 8; $m++) {
            $this->applyMask($m);
            $this->drawFormatBits($m);
            $score = $this->penalty();
            if ($score < $bestScore) { $best = $m; $bestScore = $score; }
            $this->applyMask($m);   // masking is its own inverse
        }
        $this->applyMask($best);
        $this->drawFormatBits($best);
        return $this->mod;
    }

    private function addEccAndInterleave(array $data): array
    {
        $v = $this->ver;
        $numBlocks = self::NUM_BLOCKS[$v];
        $eccLen = self::ECC_PER_BLOCK[$v];
        $raw = intdiv(self::rawModules($v), 8);
        $numShort = $numBlocks - $raw % $numBlocks;
        $shortLen = intdiv($raw, $numBlocks);
        $div = self::rsDivisor($eccLen);
        $blocks = [];
        for ($i = 0, $k = 0; $i < $numBlocks; $i++) {
            $len = $shortLen - $eccLen + ($i < $numShort ? 0 : 1);
            $dat = array_slice($data, $k, $len);
            $k += $len;
            $ecc = self::rsRemainder($dat, $div);
            if ($i < $numShort) $dat[] = -1;   // placeholder so all blocks line up
            $blocks[] = array_merge($dat, $ecc);
        }
        $out = [];
        $blockLen = $shortLen + 1;
        for ($i = 0; $i < $blockLen; $i++) {
            foreach ($blocks as $j => $b) {
                if ($i !== $shortLen - $eccLen || $j >= $numShort) $out[] = $b[$i];
            }
        }
        return $out;
    }

    // ---------- Reed-Solomon over GF(256), polynomial 0x11D ----------
    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    }
    private static function rsDivisor(int $degree): array
    {
        $r = array_fill(0, $degree, 0);
        $r[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $r[$j] = self::gfMul($r[$j], $root);
                if ($j + 1 < $degree) $r[$j] ^= $r[$j + 1];
            }
            $root = self::gfMul($root, 0x02);
        }
        return $r;
    }
    private static function rsRemainder(array $data, array $div): array
    {
        $r = array_fill(0, count($div), 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($r);
            $r[] = 0;
            foreach ($div as $i => $coef) $r[$i] ^= self::gfMul($coef, $factor);
        }
        return $r;
    }

    // ---------- Function patterns ----------
    private function setFn(int $x, int $y, bool $dark): void { $this->mod[$y][$x] = $dark; $this->fn[$y][$x] = true; }

    private function drawFunctionPatterns(): void
    {
        $s = $this->size;
        for ($i = 0; $i < $s; $i++) { $this->setFn(6, $i, $i % 2 === 0); $this->setFn($i, 6, $i % 2 === 0); }
        foreach ([[3, 3], [$s - 4, 3], [3, $s - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
                $x = $cx + $dx; $y = $cy + $dy;
                if ($x < 0 || $x >= $s || $y < 0 || $y >= $s) continue;
                $dist = max(abs($dx), abs($dy));
                $this->setFn($x, $y, $dist !== 2 && $dist !== 4);
            }
        }
        $pos = $this->alignmentPositions();
        $n = count($pos);
        for ($i = 0; $i < $n; $i++) for ($j = 0; $j < $n; $j++) {
            if (($i === 0 && $j === 0) || ($i === 0 && $j === $n - 1) || ($i === $n - 1 && $j === 0)) continue;
            for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++)
                $this->setFn($pos[$i] + $dx, $pos[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
        }
        $this->drawFormatBits(0);   // reserves the area; redrawn once the mask is chosen
        if ($this->ver >= 7) {
            $rem = $this->ver;
            for ($i = 0; $i < 12; $i++) $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            $bits = ($this->ver << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $bit = (($bits >> $i) & 1) === 1;
                $a = $s - 11 + $i % 3; $b = intdiv($i, 3);
                $this->setFn($a, $b, $bit);
                $this->setFn($b, $a, $bit);
            }
        }
    }

    private function alignmentPositions(): array
    {
        if ($this->ver === 1) return [];
        $num = intdiv($this->ver, 7) + 2;
        $step = intdiv($this->ver * 8 + $num * 3 + 5, $num * 4 - 4) * 2;
        $r = [6];
        for ($p = $this->size - 7; count($r) < $num; $p -= $step) array_splice($r, 1, 0, [$p]);
        return $r;
    }

    private function drawFormatBits(int $mask): void
    {
        $data = (0 << 3) | $mask;   // level M = 00
        $rem = $data;
        for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $b = fn(int $i) => (($bits >> $i) & 1) === 1;
        $s = $this->size;
        for ($i = 0; $i <= 5; $i++) $this->setFn(8, $i, $b($i));
        $this->setFn(8, 7, $b(6));
        $this->setFn(8, 8, $b(7));
        $this->setFn(7, 8, $b(8));
        for ($i = 9; $i < 15; $i++) $this->setFn(14 - $i, 8, $b($i));
        for ($i = 0; $i < 8; $i++) $this->setFn($s - 1 - $i, 8, $b($i));
        for ($i = 8; $i < 15; $i++) $this->setFn(8, $s - 15 + $i, $b($i));
        $this->setFn(8, $s - 8, true);   // always-dark module
    }

    // ---------- Data placement and masking ----------
    private function drawCodewords(array $cw): void
    {
        $s = $this->size;
        $total = count($cw) * 8;
        $i = 0;
        for ($right = $s - 1; $right >= 1; $right -= 2) {
            if ($right === 6) $right = 5;
            for ($vert = 0; $vert < $s; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $up = (($right + 1) & 2) === 0;
                    $y = $up ? $s - 1 - $vert : $vert;
                    if (!$this->fn[$y][$x] && $i < $total) {
                        $this->mod[$y][$x] = (($cw[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $m): void
    {
        $s = $this->size;
        for ($y = 0; $y < $s; $y++) for ($x = 0; $x < $s; $x++) {
            if ($this->fn[$y][$x]) continue;
            $inv = match ($m) {
                0 => ($x + $y) % 2 === 0,
                1 => $y % 2 === 0,
                2 => $x % 3 === 0,
                3 => ($x + $y) % 3 === 0,
                4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                7 => (($x + $y) % 2 + ($x * $y) % 3) % 2 === 0,
            };
            if ($inv) $this->mod[$y][$x] = !$this->mod[$y][$x];
        }
    }

    private function penalty(): int
    {
        $s = $this->size;
        $p = 0;
        $lines = [];
        for ($y = 0; $y < $s; $y++) { $r = ''; foreach ($this->mod[$y] as $v) $r .= $v ? '1' : '0'; $lines[] = $r; }
        for ($x = 0; $x < $s; $x++) { $c = ''; for ($y = 0; $y < $s; $y++) $c .= $this->mod[$y][$x] ? '1' : '0'; $lines[] = $c; }
        foreach ($lines as $line) {
            // Runs of 5 or more same-colored modules
            if (preg_match_all('/0{5,}|1{5,}/', $line, $mm)) foreach ($mm[0] as $run) $p += 3 + strlen($run) - 5;
            // Finder-like patterns
            $p += 40 * (preg_match_all('/(?=10111010000)/', $line) + preg_match_all('/(?=00001011101)/', $line));
        }
        // 2x2 blocks of one color
        for ($y = 0; $y < $s - 1; $y++) for ($x = 0; $x < $s - 1; $x++) {
            $c = $this->mod[$y][$x];
            if ($c === $this->mod[$y][$x + 1] && $c === $this->mod[$y + 1][$x] && $c === $this->mod[$y + 1][$x + 1]) $p += 3;
        }
        // Balance of dark and light
        $dark = 0;
        foreach ($this->mod as $row) foreach ($row as $v) if ($v) $dark++;
        $total = $s * $s;
        $k = (int)ceil(abs($dark * 20 - $total * 10) / $total) - 1;
        return $p + max(0, $k) * 10;
    }
}
