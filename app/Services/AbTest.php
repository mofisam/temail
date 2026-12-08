<?php
declare(strict_types=1);

namespace App\Services;

/** A/B test of two subject lines. Pure: no database. */
final class AbTest
{
    public const MIN_PER_VARIANT = 30;  // below this, a difference means nothing
    public const Z_95 = 1.96;

    /** Even split: the first hex digit of the random tracking id is even -> A, odd -> B. */
    public static function variantFor(string $trackingId): string
    {
        return hexdec(substr($trackingId, 0, 1)) % 2 === 0 ? 'a' : 'b';
    }

    public static function subjectFor(array $campaign, string $variant): string
    {
        $b = (string) ($campaign['subject_b'] ?? '');
        return $variant === 'b' && $b !== '' ? $b : (string) $campaign['subject'];
    }

    /**
     * @param array{a:array{sent:int,opened:int,clicked:int},b:array{sent:int,opened:int,clicked:int}} $s
     * @return array{a:array,b:array,leader:?string,message:string}
     */
    public static function compare(array $s): array
    {
        $out = ['a' => [], 'b' => []];
        foreach (['a', 'b'] as $v) {
            $n = max(0, (int) $s[$v]['sent']);
            $out[$v] = [
                'sent' => $n, 'opened' => (int) $s[$v]['opened'], 'clicked' => (int) $s[$v]['clicked'],
                'open_rate' => $n > 0 ? $s[$v]['opened'] / $n : 0.0, 'click_rate' => $n > 0 ? $s[$v]['clicked'] / $n : 0.0,
            ];
        }
        $a = $out['a'];
        $b = $out['b'];
        $out['leader'] = null;
        if ($a['sent'] < self::MIN_PER_VARIANT || $b['sent'] < self::MIN_PER_VARIANT) {
            $out['message'] = 'Not enough sent yet to compare. Each subject needs at least ' . self::MIN_PER_VARIANT . ' emails sent.';
            return $out;
        }
        $z = self::zTest($a['opened'], $a['sent'], $b['opened'], $b['sent']);
        if (abs($z) >= self::Z_95) {
            $out['leader'] = $z > 0 ? 'a' : 'b';
            $out['message'] = 'Subject ' . strtoupper($out['leader']) . ' is getting more opens, and the gap is unlikely to be luck (95% confidence).';
        } else {
            $out['message'] = 'No clear winner yet. The gap in opens could still be luck.';
        }
        return $out;
    }

    /** Two-proportion z statistic (positive when A's rate is higher). */
    public static function zTest(int $xa, int $na, int $xb, int $nb): float
    {
        if ($na <= 0 || $nb <= 0) {
            return 0.0;
        }
        $p = ($xa + $xb) / ($na + $nb);
        $se = sqrt($p * (1 - $p) * (1 / $na + 1 / $nb));
        return $se > 0 ? (($xa / $na) - ($xb / $nb)) / $se : 0.0;
    }
}
