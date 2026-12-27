<?php
declare(strict_types=1);
define("ROOT_PATH", dirname(__DIR__));
require ROOT_PATH . "/app/bootstrap.php";
$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? "  ok   " : "  FAIL ") . $name . "\n";
    if (!$ok) { $fail++; }
}
use App\Services\ContentCheck as C;

function ids(array $r): array { return array_column($r['issues'], 'id'); }

$good = '<p>Hi {{first_name|there}},</p><p>Our spring catalogue is now ready and you can read it online. We have added forty new products since the autumn and removed the ones that no longer sell. Tell us what you think.</p><p><a href="https://shop.example.com/spring">Open the catalogue</a></p><img src="https://shop.example.com/logo.png" alt="Example shop"><p><a href="{{unsubscribe_url}}">Unsubscribe</a></p>';
$r = C::check('Our spring catalogue is ready', $good);
check('a clean email scores good with no real problems', $r['level'] === 'good' && $r['score'] === 0 && ids($r) === [], json_encode($r));

$r = C::check('', $good);
check('empty subject is flagged', in_array('subject_empty', ids($r), true) && $r['score'] >= 25);
$r = C::check('BUY NOW!!! FREE MONEY', $good);
check('shouting subject with spam words and punctuation', array_diff(['subject_caps', 'subject_punct', 'subject_spam_words'], ids($r)) === []);
$r = C::check('Re: your order', $good);
check('fake reply prefix', in_array('subject_fake_reply', ids($r), true));
$r = C::check(str_repeat('word ', 20), $good);
check('long subject is low priority', in_array('subject_long', ids($r), true) && $r['issues'][array_search('subject_long', ids($r), true)]['severity'] === 'low');
$r = C::check('Sale 🎉🎉🎉🔥', $good);
check('too many emoji', in_array('subject_emoji', ids($r), true));
$r = C::check('Not free of charge', $good);
check('spam words match whole words only ("freedom" is fine)', !in_array('subject_spam_words', ids(C::check('Freedom of choice', $good)), true) && in_array('subject_spam_words', ids($r), true));

$r = C::check('Hello', '');
check('empty body', in_array('body_empty', ids($r), true));
$r = C::check('Hello', '<img src="https://x.com/a.png" alt="a">');
check('image-only email', in_array('body_image_only', ids($r), true));
$r = C::check('Hello', '<p>Hi</p>');
check('very short body is low priority', in_array('body_short', ids($r), true));
$r = C::check('Hello', $good . str_repeat('<!-- x -->', 20000));
check('comments do not count as visible text but do count toward size', in_array('body_big', ids($r), true));
$r = C::check('Hello', $good . '<p>' . str_repeat('SHOUTING TEXT ', 20) . '</p>');
check('capital letters in the body', in_array('body_caps', ids($r), true));
$r = C::check('Hello', $good . '<p>Act now! Free cash! Winner! Click here! 100% guaranteed!</p>');
check('body spam words found and rated high when many', in_array('body_spam_words', ids($r), true) && $r['issues'][array_search('body_spam_words', ids($r), true)]['severity'] === 'high');

$r = C::check('Hello', $good . '<a href="https://bit.ly/abc">read</a>');
check('link shortener', in_array('links_shortener', ids($r), true));
$r = C::check('Hello', $good . '<a href="http://192.168.4.4/x">read</a>');
check('IP address link and http', in_array('links_ip', ids($r), true) && in_array('links_http', ids($r), true));
$r = C::check('Hello', $good . '<a href="https://evil.net/login">https://mybank.com/login</a>');
check('link text shows another site than it goes to', in_array('links_mismatch', ids($r), true));
$r = C::check('Hello', $good . '<a href="https://www.example.com/a">https://example.com/a</a>');
check('same site with and without www is not a mismatch', !in_array('links_mismatch', ids($r), true));
$r = C::check('Hello', $good . '<a href="https://shop.example.com/a">shop.example.com</a>');
check('a subdomain of the same site is not a mismatch', !in_array('links_mismatch', ids($r), true));
$many = $good;
for ($i = 0; $i < 12; $i++) { $many .= '<a href="https://shop.example.com/p' . $i . '">p' . $i . '</a>'; }
check('too many links', in_array('links_many', ids(C::check('Hello', $many)), true));
check('merge-tag links are ignored, mailto too', ids(C::check('Hello', $good . '<a href="{{unsubscribe_url}}">u</a><a href="mailto:a@b.co">m</a>')) === []);

check('script and form are flagged', in_array('body_active', ids(C::check('Hello', $good . '<script>alert(1)</script>')), true) && in_array('body_active', ids(C::check('Hello', $good . '<form action="x"></form>')), true));
check('hidden text', in_array('body_hidden', ids(C::check('Hello', $good . '<span style="display:none">buy</span>')), true));
$r = C::check('Hello', $good . '<img src="a.png"><img src="data:image/png;base64,AAAA" alt="x"><img src="https://x.com/b.png">');
check('images: missing alt, relative address and data URI', array_diff(['img_no_alt', 'img_relative', 'img_data'], ids($r)) === []);
check('an image whose address is a merge tag is not "relative"', !in_array('img_relative', ids(C::check('Hello', $good . '<img src="{{logo_url}}" alt="l">')), true));
check('unbalanced merge tag', in_array('tags_unbalanced', ids(C::check('Hello {{first_name', $good)), true));
$r = C::check('Hello', str_replace('<p><a href="{{unsubscribe_url}}">Unsubscribe</a></p>', '', $good));
check('missing unsubscribe link is info only and costs nothing', ids($r) === ['unsub_auto'] && $r['score'] === 0);

$bad = C::check('WIN FREE CASH!!!', '<img src="a.png"><a href="http://1.2.3.4">https://paypal.com</a><script></script>');
check('a thoroughly bad email is risky and capped at 100', $bad['level'] === 'risky' && $bad['score'] === 100);
check('issues are sorted worst first, info last', $bad['issues'][0]['severity'] === 'high' && end($bad['issues'])['severity'] !== 'high');

$all = true;
foreach (['subject_empty','subject_long','subject_caps','subject_punct','subject_fake_reply','subject_emoji','subject_spam_words','body_empty','body_image_only','body_short','body_big','body_big_soon','body_caps','body_exclaim','body_spam_words','links_many','links_shortener','links_ip','links_mismatch','links_http','body_active','body_hidden','img_no_alt','img_relative','img_data','tags_unbalanced','unsub_auto'] as $id) {
    $s = C::sentence(['id' => $id, 'vars' => ['n' => 3, 'kb' => 120, 'words' => 'free', 'hosts' => 'bit.ly', 'tag' => 'script']]);
    if ($s === $id || preg_match('/:(n|kb|words|hosts|tag)\\b/', $s)) { $all = false; echo "   no sentence for $id\n"; }
}
check('every issue has a sentence with its placeholders filled', $all);

echo $fail ? "\n$fail FAILED\n" : "\nAll content checks passed\n";
exit($fail ? 1 : 0);
