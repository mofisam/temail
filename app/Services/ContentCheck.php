<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Looks at a subject and an HTML body before sending and lists what mail filters (and people) dislike.
 * Pure: no database, no network. It gives a risk score from 0 (clean) to 100 and one short tip per problem.
 * This is advice from simple rules, not what Gmail or Outlook really do, and the page says so.
 */
final class ContentCheck
{
    public const SPAM_WORDS = [
        'free', 'winner', 'you have won', 'act now', 'urgent', 'click here', 'buy now', 'limited time', 'guarantee', 'guaranteed',
        'cash', 'earn money', 'make money', 'risk-free', 'no obligation', 'congratulations', 'credit card', 'lowest price',
        'double your', 'once in a lifetime', 'no cost', 'order now', 'special promotion', 'this is not spam', 'dear friend', '100%',
    ];
    public const SHORTENERS = ['bit.ly', 'tinyurl.com', 'goo.gl', 't.co', 'ow.ly', 'is.gd', 'buff.ly', 'cutt.ly', 'rb.gy', 'shorturl.at'];

    /**
     * @return array{score:int,level:string,issues:array<int,array{id:string,severity:string,points:int,vars:array<string,string|int>}>}
     *         level is "good", "fair" or "risky"; every issue id maps to a translated sentence in the view/controller
     */
    public static function check(string $subject, string $html, string $text = ''): array
    {
        $issues = [];
        $add = static function (string $id, string $sev, int $points, array $vars = []) use (&$issues): void {
            $issues[] = ['id' => $id, 'severity' => $sev, 'points' => $points, 'vars' => $vars];
        };

        // ---- subject ----
        $subject = trim($subject);
        $subjectLen = mb_strlen($subject);
        if ($subject === '') {
            $add('subject_empty', 'high', 25);
        } else {
            if ($subjectLen > 70) {
                $add('subject_long', 'low', 5, ['n' => $subjectLen]);
            }
            if (self::capsRatio($subject) > 0.6 && self::letters($subject) >= 6) {
                $add('subject_caps', 'high', 15);
            }
            if (preg_match('/[!?]{2,}|\${2,}/', $subject) || substr_count($subject, '!') > 1) {
                $add('subject_punct', 'medium', 10);
            }
            if (preg_match('/^\s*(re|fwd?)\s*:/i', $subject)) {
                $add('subject_fake_reply', 'high', 15);
            }
            if (($n = self::emojiCount($subject)) > 2) {
                $add('subject_emoji', 'low', 5, ['n' => $n]);
            }
            if (($w = self::spamWords($subject)) !== []) {
                $add('subject_spam_words', 'medium', min(20, 8 * count($w)), ['words' => implode(', ', array_slice($w, 0, 4))]);
            }
        }

        // ---- body ----
        $htmlLen = strlen($html);
        $visible = self::visibleText($html);
        $words = $visible === '' ? 0 : count(preg_split('/\s+/u', $visible, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $images = preg_match_all('/<img\b[^>]*>/i', $html, $im);
        $links = self::links($html);

        if ($words === 0 && $images === 0) {
            $add('body_empty', 'high', 25);
        } elseif ($images > 0 && $words < 20) {
            $add('body_image_only', 'high', 20);
        } elseif ($words < 15) {
            $add('body_short', 'low', 5);
        }
        if ($htmlLen > 100_000) {
            $add('body_big', 'high', 15, ['kb' => (int) round($htmlLen / 1024)]);
        } elseif ($htmlLen > 80_000) {
            $add('body_big_soon', 'low', 5, ['kb' => (int) round($htmlLen / 1024)]);
        }
        if (self::capsRatio($visible) > 0.35 && self::letters($visible) >= 80) {
            $add('body_caps', 'medium', 10);
        }
        if (($n = substr_count($visible, '!')) > 5) {
            $add('body_exclaim', 'medium', 8, ['n' => $n]);
        }
        if (($w = self::spamWords($visible)) !== []) {
            $add('body_spam_words', count($w) >= 4 ? 'high' : 'medium', min(25, 5 * count($w)), ['words' => implode(', ', array_slice($w, 0, 5))]);
        }
        if (count($links) > 10) {
            $add('links_many', 'medium', 10, ['n' => count($links)]);
        }
        $short = [];
        $ip = false;
        $http = 0;
        $mismatch = [];
        foreach ($links as $l) {
            $host = self::host($l['href']);
            if ($host === '') {
                continue;
            }
            if (in_array($host, self::SHORTENERS, true)) {
                $short[$host] = $host;
            }
            if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
                $ip = true;
            }
            if (str_starts_with(strtolower($l['href']), 'http://')) {
                $http++;
            }
            if (preg_match('~^(?:https?://)?(?:www\.)?([a-z0-9.-]+\.[a-z]{2,})(?:[/?#\s]|$)~i', trim($l['text']), $m)) {
                $shown = strtolower($m[1]);
                if (self::baseDomain($shown) !== self::baseDomain($host)) {
                    $mismatch[self::baseDomain($shown)] = true;
                }
            }
        }
        if ($short) {
            $add('links_shortener', 'high', 15, ['hosts' => implode(', ', $short)]);
        }
        if ($ip) {
            $add('links_ip', 'high', 20);
        }
        if ($mismatch) {
            $add('links_mismatch', 'high', 20, ['hosts' => implode(', ', array_slice(array_keys($mismatch), 0, 3))]);
        }
        if ($http > 0) {
            $add('links_http', 'low', 5, ['n' => $http]);
        }
        if (preg_match('/<(script|iframe|object|embed|form)\b/i', $html, $m)) {
            $add('body_active', 'high', 20, ['tag' => strtolower($m[1])]);
        }
        if (preg_match('/display\s*:\s*none|font-size\s*:\s*0(?:px|pt|em)?\b|visibility\s*:\s*hidden/i', $html)) {
            $add('body_hidden', 'medium', 12);
        }
        $noAlt = 0;
        $relative = 0;
        $dataUri = 0;
        foreach ($im[0] ?? [] as $tag) {
            if (!preg_match('/\balt\s*=\s*["\'][^"\']+["\']/i', $tag)) {
                $noAlt++;
            }
            if (preg_match('/\bsrc\s*=\s*["\']([^"\']*)["\']/i', $tag, $s)) {
                if (str_starts_with(strtolower($s[1]), 'data:')) {
                    $dataUri++;
                } elseif (!preg_match('~^(https?:)?//~i', $s[1]) && !str_contains($s[1], '{{')) {
                    $relative++;
                }
            }
        }
        if ($noAlt > 0) {
            $add('img_no_alt', 'low', 3, ['n' => $noAlt]);
        }
        if ($relative > 0) {
            $add('img_relative', 'high', 12, ['n' => $relative]);
        }
        if ($dataUri > 0) {
            $add('img_data', 'medium', 10, ['n' => $dataUri]);
        }
        if (substr_count($html . $subject, '{{') !== substr_count($html . $subject, '}}')) {
            $add('tags_unbalanced', 'high', 15);
        }
        if (!preg_match('/\{\{\s*unsubscribe_url/i', $html)) {
            $add('unsub_auto', 'info', 0);
        }

        $score = min(100, array_sum(array_column($issues, 'points')));
        usort($issues, static fn($a, $b) => [self::rank($a['severity']), $b['points']] <=> [self::rank($b['severity']), $a['points']]);
        return ['score' => $score, 'level' => $score <= 15 ? 'good' : ($score <= 40 ? 'fair' : 'risky'), 'issues' => $issues];
    }

    /** One plain sentence (problem and what to do), translated. */
    public static function sentence(array $issue): string
    {
        $v = $issue['vars'];
        return match ($issue['id']) {
            'subject_empty'       => t('The subject line is empty. Write one that says what the email is about.'),
            'subject_long'        => t('The subject is :n characters long. Phones cut it off after about 40 to 70; put the key words first.', $v),
            'subject_caps'        => t('The subject is mostly CAPITAL LETTERS, which looks like shouting. Use normal sentence case.'),
            'subject_punct'       => t('The subject has repeated punctuation such as !! or ??. Use at most one.'),
            'subject_fake_reply'  => t('The subject starts with "Re:" or "Fwd:" but this is not a reply. Filters and readers treat that as a trick; remove it.'),
            'subject_emoji'       => t('The subject has :n emoji. One or two is fine; more looks like spam.', $v),
            'subject_spam_words'  => t('The subject contains words filters often punish: :words. Try plainer wording.', $v),
            'body_empty'          => t('The email has nothing in it. Write your message.'),
            'body_image_only'     => t('The email is mostly images with almost no text. Many apps block images, so readers would see a blank email. Add real text.'),
            'body_short'          => t('The email has very little text. Very short messages with links are often filtered; add a sentence or two.'),
            'body_big'            => t('The HTML is :kb KB. Gmail cuts off messages over about 100 KB and hides the unsubscribe link. Simplify the layout.', $v),
            'body_big_soon'       => t('The HTML is :kb KB. Gmail cuts off messages over about 100 KB, so keep some room.', $v),
            'body_caps'           => t('A lot of the text is in CAPITAL LETTERS. Use normal capitalisation.'),
            'body_exclaim'        => t('There are :n exclamation marks. Keep them for the rare moment that needs one.', $v),
            'body_spam_words'     => t('The text contains words filters often punish: :words. Try plainer wording.', $v),
            'links_many'          => t('There are :n links. Emails with many links look like ads; keep only the ones that matter.', $v),
            'links_shortener'     => t('A link uses a link shortener (:hosts). Filters distrust them; use the full address.', $v),
            'links_ip'            => t('A link points to a numeric address (IP) instead of a website name. This looks like phishing; use your domain.'),
            'links_mismatch'      => t('A link shows one website (:hosts) but goes to another. This looks like phishing; make the shown text match where it goes.', $v),
            'links_http'          => t(':n link(s) use http instead of https. Use https so browsers and filters trust them.', $v),
            'body_active'         => t('The HTML contains a <:tag> element. Email apps block it and filters treat it as dangerous; remove it.', $v),
            'body_hidden'         => t('Some text is hidden (display:none or tiny font). Filters treat hidden text as a spam trick; remove it.'),
            'img_no_alt'          => t(':n image(s) have no alt text. Add a short description so the message still makes sense when images are blocked.', $v),
            'img_relative'        => t(':n image(s) use a relative address and will not show in the inbox. Use the full https address of the image.', $v),
            'img_data'            => t(':n image(s) are embedded in the HTML. Gmail does not show those; host the images and link to them.', $v),
            'tags_unbalanced'     => t('A merge tag is missing its closing }} or opening {{. It would be sent as raw text.'),
            'unsub_auto'          => t('No unsubscribe link in your text, so one is added at the bottom automatically. That is fine; add {{unsubscribe_url}} to place it yourself.'),
            default               => $issue['id'],
        };
    }

    private static function rank(string $sev): int
    {
        return ['high' => 0, 'medium' => 1, 'low' => 2, 'info' => 3][$sev] ?? 4;
    }

    private static function letters(string $s): int
    {
        return (int) preg_match_all('/\p{L}/u', $s);
    }

    private static function capsRatio(string $s): float
    {
        $l = self::letters($s);
        return $l === 0 ? 0.0 : (int) preg_match_all('/\p{Lu}/u', $s) / $l;
    }

    private static function emojiCount(string $s): int
    {
        return (int) preg_match_all('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $s);
    }

    /** Spam-ish phrases found (whole words, case-insensitive). @return string[] */
    private static function spamWords(string $s): array
    {
        $found = [];
        foreach (self::SPAM_WORDS as $w) {
            $pat = $w === '100%' ? '/100\s?%/u' : '/(?<![\p{L}\p{N}])' . preg_quote($w, '/') . '(?![\p{L}\p{N}])/iu';
            if (preg_match($pat, $s)) {
                $found[] = $w;
            }
        }
        return $found;
    }

    /** Text a person would read: no tags, scripts, styles or comments. */
    public static function visibleText(string $html): string
    {
        $h = preg_replace('~<(script|style|head)\b[^>]*>.*?</\1>|<!--.*?-->~is', ' ', $html) ?? '';
        $h = html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/\s+/u', ' ', $h));
    }

    /** @return array<int,array{href:string,text:string}> */
    private static function links(string $html): array
    {
        $out = [];
        if (preg_match_all('~<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>~is', $html, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $href = html_entity_decode(trim($x[2]), ENT_QUOTES | ENT_HTML5);
                if ($href === '' || str_starts_with($href, '#') || preg_match('/^(mailto|tel):/i', $href) || str_contains($href, '{{')) {
                    continue;
                }
                $out[] = ['href' => $href, 'text' => trim(strip_tags($x[3]))];
            }
        }
        return $out;
    }

    private static function host(string $url): string
    {
        $h = parse_url($url, PHP_URL_HOST);
        return is_string($h) ? strtolower($h) : '';
    }

    /** Last two labels; good enough to tell example.com from evil.net without a public-suffix list. */
    private static function baseDomain(string $host): string
    {
        $parts = explode('.', $host);
        if (count($parts) >= 3 && strlen($parts[count($parts) - 1]) === 2 && strlen($parts[count($parts) - 2]) <= 3) {
            return implode('.', array_slice($parts, -3)); // co.uk, com.ng
        }
        return implode('.', array_slice($parts, -2));
    }
}
