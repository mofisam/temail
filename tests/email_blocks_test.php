<?php
declare(strict_types=1);
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';
use App\Services\ContentCheck;
use App\Services\EmailBlocks as E;

$fail = 0;
function check(string $n, bool $ok, string $why = ''): void { global $fail; echo ($ok ? '  ok   ' : '  FAIL ') . $n . ($ok ? '' : "  $why") . "\n"; if (!$ok) { $fail++; } }

[$b, $t, $err] = E::clean(E::starter());
check('the starter design is valid', $err === null && count($b) === 4);
$html = E::render($b, $t);
check('render makes a table layout with the accent colour and an unsubscribe link', str_contains($html, '<table role="presentation"') && str_contains($html, '#2f5bea') && str_contains($html, 'href="{{unsubscribe_url}}"'));
check('merge tags survive escaping', str_contains($html, 'Hello {{first_name|there}}'));
check('a button without a link is left out', !str_contains($html, 'Read more'));

[$b, $t, $err] = E::clean([
    ['type' => 'heading', 'text' => '<b>Hi</b> & "you"', 'align' => 'center'],
    ['type' => 'text', 'text' => "Line one\nline two\n\nSecond <script>alert(1)</script> paragraph", 'align' => 'right'],
    ['type' => 'image', 'src' => 'https://x.com/a.png', 'alt' => 'A "logo"', 'link' => 'https://x.com'],
    ['type' => 'button', 'label' => 'Go', 'url' => 'https://x.com/go?a=1&b=2', 'color' => '#ffff00', 'align' => 'center'],
    ['type' => 'divider'],
    ['type' => 'spacer', 'height' => 500],
    ['type' => 'footer', 'text' => "Our address\nLagos", 'label' => 'Stop emails'],
], ['accent' => '#112233', 'background' => 'red']);
check('valid design cleans without error', $err === null && $t['accent'] === '#112233' && $t['background'] === E::DEFAULT_THEME['background'], (string) $err);
$html = E::render($b, $t);
check('user text is escaped', str_contains($html, '&lt;b&gt;Hi&lt;/b&gt; &amp; &quot;you&quot;') && !str_contains($html, '<script>') && str_contains($html, '&lt;script&gt;'));
check('paragraphs and line breaks', substr_count($html, '<p style="margin:0 0 16px;text-align:right;">') === 2 && str_contains($html, 'Line one<br>'));
check('image has https src, escaped alt, link and a width', str_contains($html, 'src="https://x.com/a.png"') && str_contains($html, 'alt="A &quot;logo&quot;"') && str_contains($html, '<a href="https://x.com"><img') && str_contains($html, 'width="536"'));
check('button colour is used, with readable text on yellow', str_contains($html, 'background:#ffff00;color:#111111') && str_contains($html, 'href="https://x.com/go?a=1&amp;b=2"'));
check('spacer height is capped at 120', str_contains($html, 'height:120px') && $b[5]['height'] === 120);
check('footer note and label', str_contains($html, 'Our address<br>') && str_contains($html, '>Stop emails</a>'));
check('contrast text', E::contrastText('#000000') === '#ffffff' && E::contrastText('#ffffff') === '#111111' && E::contrastText('#2f5bea') === '#ffffff');

// round trip
$back = E::extract($html);
check('the design can be opened again from its HTML', $back !== null && $back[0] === $b && $back[1] === $t);
check('hand-written HTML is not a builder design', E::extract('<p>Hello</p>') === null && E::extract('') === null);
check('a damaged marker is refused, not trusted', E::extract('<!--tm-blocks:!!!-->x') === null && E::extract('<!--tm-blocks:' . base64_encode('{"b":[{"type":"evil"}]}') . '-->') === null && E::extract('<!--tm-blocks:abc') === null);
check('leading whitespace before the marker is fine', E::extract("\n  " . $html) !== null);

// attacks
foreach (['javascript:alert(1)', 'data:text/html,x', '//evil.com', 'ftp://x.com/a', 'https://x.com/"onmouseover="x', "https://x.com/a b"] as $u) {
    check('image address refused: ' . $u, E::clean([['type' => 'image', 'src' => $u]])[2] !== null);
    check('button link refused: ' . $u, E::clean([['type' => 'button', 'label' => 'x', 'url' => $u]])[2] !== null);
}
check('button link may be mailto or a merge tag, an image may not', E::clean([['type' => 'button', 'label' => 'x', 'url' => 'mailto:a@b.co']])[2] === null && E::clean([['type' => 'button', 'label' => 'x', 'url' => '{{unsubscribe_url}}']])[2] === null && E::clean([['type' => 'image', 'src' => 'mailto:a@b.co']])[2] !== null);
check('unknown block type refused', E::clean([['type' => 'script']])[2] !== null);
check('not a list refused', E::clean(['a' => 1])[2] !== null && E::clean('x')[2] !== null && E::clean([['x']])[2] !== null);
check('too many blocks refused', E::clean(array_fill(0, 61, ['type' => 'divider']))[2] !== null && E::clean(array_fill(0, 60, ['type' => 'divider']))[2] === null);
check('long text is cut', mb_strlen(E::clean([['type' => 'heading', 'text' => str_repeat('x', 999)]])[0][0]['text']) === 200 && mb_strlen(E::clean([['type' => 'text', 'text' => str_repeat('x', 9999)]])[0][0]['text']) === 5000);
check('bad align and colour fall back', E::clean([['type' => 'heading', 'text' => 'a', 'align' => 'justify;color:red']])[0][0]['align'] === 'left' && E::clean([['type' => 'button', 'label' => 'a', 'url' => 'https://x.co', 'color' => 'red;x']])[0][0]['color'] === '');
check('non-string field values are ignored', E::clean([['type' => 'heading', 'text' => ['x']]])[0][0]['text'] === '');

// a design made by the builder is clean by our own content check
$full = E::render(E::clean([
    ['type' => 'heading', 'text' => 'Spring catalogue', 'align' => 'left'],
    ['type' => 'text', 'text' => 'Hi {{first_name|there}}, our spring catalogue is now ready and you can read it online. We have added forty new products since the autumn and removed the ones that no longer sell. Tell us what you think.', 'align' => 'left'],
    ['type' => 'image', 'src' => 'https://shop.example.com/a.png', 'alt' => 'Catalogue cover', 'link' => ''],
    ['type' => 'button', 'label' => 'Open the catalogue', 'url' => 'https://shop.example.com/spring', 'color' => '', 'align' => 'left'],
    ['type' => 'footer', 'text' => '', 'label' => 'Unsubscribe'],
])[0]);
$r = ContentCheck::check('Our spring catalogue is ready', $full);
check('the content check finds nothing wrong with builder output', $r['issues'] === [] && $r['score'] === 0, json_encode($r['issues']));

echo $fail ? "\n$fail FAILED\n" : "\nAll email builder checks passed\n";
exit($fail ? 1 : 0);
