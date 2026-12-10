<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Small QR Code encoder (ISO 18004), byte mode, versions 1-10, error correction L/M/Q/H.
 * Pure PHP so a secret (such as a two-step sign-in key) never leaves the server. Output is an inline SVG.
 */
final class QrCode
{
    private const MAX_VERSION = 10;

    // Index = version (0 unused). Rows: error-correction codewords per block, and number of blocks.
    private const ECC_PER_BLOCK = [
        'L' => [0, 7, 10, 15, 20, 26, 18, 20, 24, 30, 18],
        'M' => [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26],
        'Q' => [0, 13, 22, 18, 26, 18, 24, 18, 22, 20, 24],
        'H' => [0, 17, 28, 22, 16, 22, 28, 26, 26, 24, 28],
    ];
    private const BLOCKS = [
        'L' => [0, 1, 1, 1, 1, 1, 2, 2, 2, 2, 4],
        'M' => [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5],
        'Q' => [0, 1, 1, 2, 2, 4, 4, 6, 6, 8, 8],
        'H' => [0, 1, 1, 2, 4, 4, 4, 5, 6, 8, 8],
    ];
    private const FORMAT_BITS = ['L' => 1, 'M' => 0, 'Q' => 3, 'H' => 2];

    /** @var array<int,array<int,bool>> */
    private array $m = [];
    /** @var array<int,array<int,bool>> */
    private array $fn = [];
    private int $size;

    private function __construct(private int $version, private string $ecl)
    {
        $this->size = $version * 4 + 17;
        $this->m = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->fn = $this->m;
    }

    /** @return array<int,array<int,bool>> rows of modules, true = dark (no quiet zone) */
    public static function matrix(string $text, string $ecl = 'M'): array
    {
        if (!isset(self::FORMAT_BITS[$ecl])) {
            throw new \InvalidArgumentException('Unknown error correction level.');
        }
        $data = $text;
        for ($v = 1; $v <= self::MAX_VERSION; $v++) {
            $cap = self::dataCodewords($v, $ecl);
            $countBits = $v < 10 ? 8 : 16;
            if (4 + $countBits + 8 * strlen($data) <= $cap * 8) {
                $qr = new self($v, $ecl);
                return $qr->build($data);
            }
        }
        throw new \LengthException('That text is too long for a QR code here.');
    }

    /** Self-contained SVG, black on white with the 4-module quiet zone scanners expect. */
    public static function svg(string $text, int $pixels = 220, string $ecl = 'M', string $label = 'QR code'): string
    {
        $m = self::matrix($text, $ecl);
        $n = count($m);
        $q = 4;
        $d = '';
        foreach ($m as $y => $row) {
            $x = 0;
            while ($x < $n) {
                if ($row[$x]) {
                    $start = $x;
                    while ($x < $n && $row[$x]) {
                        $x++;
                    }
                    $d .= 'M' . ($start + $q) . ',' . ($y + $q) . 'h' . ($x - $start) . 'v1h-' . ($x - $start) . 'z';
                } else {
                    $x++;
                }
            }
        }
        $t = $n + 2 * $q;
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $t . ' ' . $t . '" width="' . $pixels . '" height="' . $pixels
            . '" role="img" aria-label="' . htmlspecialchars($label, ENT_QUOTES) . '" shape-rendering="crispEdges">'
            . '<rect width="' . $t . '" height="' . $t . '" fill="#fff"/><path d="' . $d . '" fill="#000"/></svg>';
    }

    // ------------------------------------------------------------------ capacity

    private static function rawCodewords(int $v): int
    {
        $r = (16 * $v + 128) * $v + 64;
        if ($v >= 2) {
            $a = intdiv($v, 7) + 2;
            $r -= (25 * $a - 10) * $a - 55;
            if ($v >= 7) {
                $r -= 36;
            }
        }
        return intdiv($r, 8);
    }

    private static function dataCodewords(int $v, string $ecl): int
    {
        return self::rawCodewords($v) - self::ECC_PER_BLOCK[$ecl][$v] * self::BLOCKS[$ecl][$v];
    }

    // ------------------------------------------------------------------ build

    /** @return array<int,array<int,bool>> */
    private function build(string $data): array
    {
        $words = $this->addEcc($this->dataWords($data));
        $this->drawFunctionPatterns();
        $this->drawData($words);
        $best = 0;
        $bestScore = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $this->applyMask($mask);
            $this->drawFormat($mask);
            $s = $this->penalty();
            if ($s < $bestScore) {
                $bestScore = $s;
                $best = $mask;
            }
            $this->applyMask($mask); // undo (xor)
        }
        $this->applyMask($best);
        $this->drawFormat($best);
        return $this->m;
    }

    /** @return int[] data codewords including padding */
    private function dataWords(string $data): array
    {
        $bits = [];
        $put = static function (int $val, int $len) use (&$bits): void {
            for ($i = $len - 1; $i >= 0; $i--) {
                $bits[] = ($val >> $i) & 1;
            }
        };
        $put(0b0100, 4);
        $put(strlen($data), $this->version < 10 ? 8 : 16);
        foreach (str_split($data) as $ch) {
            $put(ord($ch), 8);
        }
        $capBits = self::dataCodewords($this->version, $this->ecl) * 8;
        $put(0, min(4, $capBits - count($bits)));
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }
        $words = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $b = 0;
            for ($j = 0; $j < 8; $j++) {
                $b = ($b << 1) | $bits[$i + $j];
            }
            $words[] = $b;
        }
        for ($pad = 0xEC; count($words) < $capBits / 8; $pad ^= 0xEC ^ 0x11) {
            $words[] = $pad;
        }
        return $words;
    }

    /** Split into blocks, add Reed-Solomon codewords, interleave. @param int[] $data @return int[] */
    private function addEcc(array $data): array
    {
        $v = $this->version;
        $nb = self::BLOCKS[$this->ecl][$v];
        $eccLen = self::ECC_PER_BLOCK[$this->ecl][$v];
        $raw = self::rawCodewords($v);
        $numShort = $nb - $raw % $nb;
        $shortLen = intdiv($raw, $nb);
        $gen = self::generator($eccLen);
        $blocks = [];
        $k = 0;
        for ($i = 0; $i < $nb; $i++) {
            $len = $shortLen - $eccLen + ($i < $numShort ? 0 : 1);
            $dat = array_slice($data, $k, $len);
            $k += $len;
            $ecc = self::remainder($dat, $gen);
            if ($i < $numShort) {
                $dat[] = null; // keeps columns aligned so interleaving can skip the missing byte
            }
            $blocks[] = array_merge($dat, $ecc);
        }
        $out = [];
        for ($i = 0, $n = count($blocks[0]); $i < $n; $i++) {
            foreach ($blocks as $j => $blk) {
                if ($i !== $shortLen - $eccLen || $j >= $numShort) {
                    $out[] = $blk[$i];
                }
            }
        }
        return $out;
    }

    private static function mul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z & 0xFF;
    }

    /** @return int[] coefficients (highest power first, leading 1 omitted) */
    private static function generator(int $degree): array
    {
        $r = array_fill(0, $degree, 0);
        $r[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $r[$j] = self::mul($r[$j], $root);
                if ($j + 1 < $degree) {
                    $r[$j] ^= $r[$j + 1];
                }
            }
            $root = self::mul($root, 0x02);
        }
        return $r;
    }

    /** @param int[] $data @param int[] $gen @return int[] */
    private static function remainder(array $data, array $gen): array
    {
        $res = array_fill(0, count($gen), 0);
        foreach ($data as $b) {
            $f = $b ^ array_shift($res);
            $res[] = 0;
            foreach ($gen as $i => $g) {
                $res[$i] ^= self::mul($g, $f);
            }
        }
        return $res;
    }

    // ------------------------------------------------------------------ drawing

    private function set(int $x, int $y, bool $dark): void
    {
        $this->m[$y][$x] = $dark;
        $this->fn[$y][$x] = true;
    }

    private function drawFunctionPatterns(): void
    {
        $n = $this->size;
        for ($i = 0; $i < $n; $i++) {
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$n - 4, 3], [3, $n - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x >= 0 && $x < $n && $y >= 0 && $y < $n) {
                        $dist = max(abs($dx), abs($dy));
                        $this->set($x, $y, $dist !== 2 && $dist !== 4);
                    }
                }
            }
        }
        $pos = $this->alignmentPositions();
        $c = count($pos);
        for ($i = 0; $i < $c; $i++) {
            for ($j = 0; $j < $c; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $c - 1) || ($i === $c - 1 && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($pos[$i] + $dx, $pos[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->drawFormat(0); // reserves the format areas
        if ($this->version >= 7) {
            $rem = $this->version;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            }
            $bits = ($this->version << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $dark = (($bits >> $i) & 1) === 1;
                $a = $n - 11 + $i % 3;
                $b = intdiv($i, 3);
                $this->set($a, $b, $dark);
                $this->set($b, $a, $dark);
            }
        }
    }

    /** @return int[] */
    private function alignmentPositions(): array
    {
        if ($this->version === 1) {
            return [];
        }
        $num = intdiv($this->version, 7) + 2;
        $step = intdiv($this->version * 8 + $num * 3 + 5, $num * 4 - 4) * 2;
        $res = [6];
        for ($p = $this->size - 7; count($res) < $num; $p -= $step) {
            array_splice($res, 1, 0, [$p]);
        }
        return $res;
    }

    private function drawFormat(int $mask): void
    {
        $data = (self::FORMAT_BITS[$this->ecl] << 3) | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $n = $this->size;
        $bit = static fn(int $i): bool => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) {
            $this->set(8, $i, $bit($i));
        }
        $this->set(8, 7, $bit(6));
        $this->set(8, 8, $bit(7));
        $this->set(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->set(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->set($n - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->set(8, $n - 15 + $i, $bit($i));
        }
        $this->set(8, $n - 8, true); // the always-dark module
    }

    /** @param int[] $words */
    private function drawData(array $words): void
    {
        $n = $this->size;
        $i = 0;
        $total = count($words) * 8;
        for ($right = $n - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $n; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $n - 1 - $vert : $vert;
                    if (!$this->fn[$y][$x] && $i < $total) {
                        $this->m[$y][$x] = ((($words[$i >> 3]) >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                $inv = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => $x * $y % 2 + $x * $y % 3 === 0,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
                    default => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                };
                if ($inv && !$this->fn[$y][$x]) {
                    $this->m[$y][$x] = !$this->m[$y][$x];
                }
            }
        }
    }

    private function penalty(): int
    {
        $n = $this->size;
        $m = $this->m;
        $score = 0;
        $runScore = static function (array $line) use ($n): int {
            $s = 0;
            $run = 1;
            for ($i = 1; $i < $n; $i++) {
                if ($line[$i] === $line[$i - 1]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $s += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $s += 3 + ($run - 5);
            }
            // finder-like 1:1:3:1:1 pattern with 4 light modules on a side
            $str = '';
            foreach ($line as $b) {
                $str .= $b ? '1' : '0';
            }
            $s += 40 * (preg_match_all('/(?=(00001011101|10111010000))/', $str));
            return $s;
        };
        for ($y = 0; $y < $n; $y++) {
            $score += $runScore($m[$y]);
        }
        for ($x = 0; $x < $n; $x++) {
            $score += $runScore(array_column($m, $x));
        }
        for ($y = 0; $y < $n - 1; $y++) {
            for ($x = 0; $x < $n - 1; $x++) {
                if ($m[$y][$x] === $m[$y][$x + 1] && $m[$y][$x] === $m[$y + 1][$x] && $m[$y][$x] === $m[$y + 1][$x + 1]) {
                    $score += 3;
                }
            }
        }
        $dark = 0;
        foreach ($m as $row) {
            $dark += count(array_filter($row));
        }
        $total = $n * $n;
        $k = intdiv(abs($dark * 20 - $total * 10) + $total - 1, $total) - 1;
        return $score + max(0, $k) * 10;
    }
}
