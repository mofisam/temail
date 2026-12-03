<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Click tracking rewrites each http(s) link to {base}/t/c/{tracking_id}/{link_id}.
 * The redirect endpoint only ever sends people to URLs saved for that campaign, so it can't be abused as an open redirect.
 */
final class LinkTracker
{
    private const HREF = '/(<a\b[^>]*?\shref\s*=\s*)(["\'])(.*?)\2/is';

    /** Distinct trackable URLs in a template (merge-tag URLs and non-http links are left alone). @return string[] */
    public static function extract(string $html): array
    {
        $urls = [];
        preg_replace_callback(self::HREF, static function (array $m) use (&$urls): string {
            $u = html_entity_decode(trim($m[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (self::trackable($u)) {
                $urls[$u] = true;
            }
            return $m[0];
        }, $html);
        return array_keys($urls);
    }

    public static function trackable(string $url): bool
    {
        return (bool) preg_match('#^https?://#i', $url) && !str_contains($url, '{{') && strlen($url) <= 2000;
    }

    /** @param array<string,int> $linkIds url => tracked_links.id */
    public static function rewrite(string $html, array $linkIds, string $trackingId, string $baseUrl): string
    {
        return (string) preg_replace_callback(self::HREF, static function (array $m) use ($linkIds, $trackingId, $baseUrl): string {
            $u = html_entity_decode(trim($m[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (!isset($linkIds[$u])) {
                return $m[0];
            }
            $new = $baseUrl . '/t/c/' . $trackingId . '/' . $linkIds[$u];
            return $m[1] . $m[2] . htmlspecialchars($new, ENT_QUOTES) . $m[2];
        }, $html);
    }

    public static function addPixel(string $html, string $trackingId, string $baseUrl): string
    {
        $img = '<img src="' . htmlspecialchars($baseUrl . '/t/o/' . $trackingId . '.gif', ENT_QUOTES)
            . '" width="1" height="1" alt="" style="display:block;border:0;width:1px;height:1px">';
        return preg_match('#</body>#i', $html)
            ? (string) preg_replace('#</body>#i', $img . '</body>', $html, 1)
            : $html . $img;
    }
}
