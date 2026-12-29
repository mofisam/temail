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
check('paragraphs and line breaks', substr_count($html, 'text-align:right;">') === 2 && str_contains($html, 'Line one<br>') && str_contains($html, 'margin:0 0 12px;font-size:16px'));
check('image has https src, escaped alt, link and a width', str_contains($html, 'src="https://x.com/a.png"') && str_contains($html, 'alt="A &quot;logo&quot;"') && str_contains($html, '<a href="https://x.com"><img') && str_contains($html, 'width="536"'));
check('button colour is used, with readable text on yellow', str_contains($html, 'background:#ffff00;color:#111111') && str_contains($html, 'href="https://x.com/go?a=1&amp;b=2"'));
check('spacer height is capped at 120', str_contains($html, 'height:120px') && $b[5]['height'] === 120);
check('footer note and label', str_contains($html, 'Our address<br>') && str_contains($html, '>Stop emails</a>'));
check('contrast text', E::contrastText('#000000') === '#ffffff' && E::contrastText('#ffffff') === '#111111' && E::contrastText('#2f5bea') === '#ffffff');

// spacing, background and style options
[$b2, $t2, $e2] = E::clean([
    ['type' => 'heading', 'text' => 'Hi', 'pt' => 40, 'pr' => 12, 'pb' => 500, 'pl' => -5, 'bg' => '#FFEEDD', 'size' => 99, 'color' => '#ff0000'],
    ['type' => 'text', 'text' => 'Body', 'size' => 3, 'color' => 'red'],
    ['type' => 'image', 'src' => 'https://x.com/a.png', 'width' => 50, 'radius' => 12, 'align' => 'center'],
    ['type' => 'button', 'label' => 'Go', 'url' => 'https://x.com', 'full' => true, 'radius' => 99],
    ['type' => 'divider', 'color' => '#00ff00'],
]);
check('spacing is clamped to 0-96 px and bad values use the default', $e2 === null && $b2[0]['pt'] === 40 && $b2[0]['pr'] === 12 && $b2[0]['pb'] === 96 && $b2[0]['pl'] === 0);
check('sizes are clamped, bad colours dropped', $b2[0]['size'] === 56 && $b2[0]['color'] === '#ff0000' && $b2[1]['size'] === 11 && $b2[1]['color'] === '' && $b2[0]['bg'] === '#ffeedd' && $b2[3]['radius'] === 40);
$h2 = E::render($b2, $t2);
check('each block sits in its own table cell with its padding and background', str_contains($h2, 'background:#ffeedd;padding:40px 12px 96px 0px;') && substr_count($h2, '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td style="') === 5);
check('heading size and colour, image width and corners, full-width button, divider colour', str_contains($h2, 'font-size:56px') && str_contains($h2, 'color:#ff0000') && str_contains($h2, 'width:50%') && str_contains($h2, 'border-radius:12px') && str_contains($h2, 'display:block;text-align:center;background') && str_contains($h2, 'border-top:1px solid #00ff00'));
check('the saved HTML has no editor tags', !str_contains($h2, 'data-bid'));
$pv = E::render($b2, $t2, true);
check('the builder preview tags every block with its position', substr_count($pv, 'data-bid="') === 5 && str_contains($pv, 'data-bid="4"'));
$empty = E::clean([['type' => 'image', 'src' => ''], ['type' => 'button', 'label' => '', 'url' => '']])[0];
check('empty blocks vanish from the email but stay clickable in the preview', !str_contains(E::render($empty, E::DEFAULT_THEME), 'padding:0px 0px 16px 0px') && substr_count(E::render($empty, E::DEFAULT_THEME, true), 'data-bid') === 2);
check('old designs without spacing fields still open with the old look', E::clean([['type' => 'footer', 'text' => '', 'label' => 'U']])[0][0]['pt'] === 24 && E::clean([['type' => 'divider']])[0][0]['pt'] === 12);

// more blocks
[$nb, $nt, $ne] = E::clean([
    ['type' => 'quote', 'text' => "Great <b>service</b>", 'author' => 'Ada'],
    ['type' => 'list', 'text' => "One\n\nTwo <i>", 'numbered' => true],
    ['type' => 'columns', 'image1' => 'https://x.com/a.png', 'title1' => 'A', 'text1' => 'Left', 'title2' => 'B', 'text2' => 'Right', 'gap' => 999],
    ['type' => 'social', 'links' => ['facebook' => 'https://fb.com/x', 'x' => '', 'bogus' => 'https://evil.com']],
    ['type' => 'coupon', 'code' => 'SAVE20', 'note' => 'Use at checkout'],
    ['type' => 'video', 'src' => 'https://x.com/t.jpg', 'url' => 'https://youtu.be/abc', 'label' => 'Watch'],
    ['type' => 'menu', 'text' => "Shop|https://x.com/shop\nBlog|https://x.com/blog\nNo link"],
], ['font' => 'georgia', 'width' => 9999, 'radius' => -4, 'content' => '#FAFAFA', 'accent' => '#112233']);
check('new blocks pass cleaning', $ne === null && count($nb) === 7);
check('theme font, width, corners, content colour', $nt['font'] === 'georgia' && $nt['width'] === 700 && $nt['radius'] === 0 && $nt['content'] === '#fafafa');
$nh = E::render($nb, $nt);
check('quote and list escape text', str_contains($nh, 'Great &lt;b&gt;service&lt;/b&gt;') && str_contains($nh, '<ol ') && str_contains($nh, 'Two &lt;i&gt;') && substr_count($nh, '<li ') === 2);
check('columns put two cells side by side', substr_count($nh, 'width="50%"') === 2 && str_contains($nh, 'Left') && str_contains($nh, 'Right') && str_contains($nb[2]['gap'] === 48 ? 'ok' : '', 'ok'));
check('social shows only the networks that have a link', str_contains($nh, 'Facebook') && !str_contains($nh, '>X<') && !str_contains($nh, 'evil.com'));
check('coupon, video and menu', str_contains($nh, 'SAVE20') && str_contains($nh, 'https://youtu.be/abc') && str_contains($nh, '&#9654; Watch') && str_contains($nh, 'Shop</a>') && str_contains($nh, 'No link'));
check('frame uses the font, width and colour', str_contains($nh, "font-family:Georgia") && str_contains($nh, 'max-width:700px') && str_contains($nh, 'background:#fafafa'));
check('bad theme font falls back', E::clean([], ['font' => 'comic'])[1]['font'] === 'arial');
check('a bad link in a menu or social block is refused', E::clean([['type' => 'menu', 'text' => 'X|javascript:alert(1)']])[2] !== null && E::clean([['type' => 'social', 'links' => ['x' => 'javascript:alert(1)']]])[2] !== null && E::clean([['type' => 'columns', 'image1' => 'javascript:x']])[2] !== null);
check('empty new blocks stay out of the email and show in the preview', E::render(E::clean([['type' => 'coupon'], ['type' => 'list'], ['type' => 'quote']])[0], E::DEFAULT_THEME) !== '' && substr_count(E::render(E::clean([['type' => 'coupon'], ['type' => 'list'], ['type' => 'quote']])[0], E::DEFAULT_THEME, true), 'data-bid') === 3);
check('the new blocks and theme survive the round trip', (E::extract(E::render($nb, $nt)) ?? [null])[0] === $nb && E::extract(E::render($nb, $nt))[1] === $nt);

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
