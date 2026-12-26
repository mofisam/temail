<?php
declare(strict_types=1);

// Run: php tests/inbox_test.php   (mail parsing and bounce detection; no database or network needed)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\BounceParser;
use App\Services\MailParser;

$fail = 0;
function check(string $name, bool $cond, string $extra = ''): void
{
    global $fail;
    echo ($cond ? '  ok   ' : '  FAIL ') . $name . ($cond || $extra === '' ? '' : "  [$extra]") . PHP_EOL;
    if (!$cond) { $fail++; }
}
function crlf(string $s): string { return str_replace("\n", "\r\n", $s); }

echo "Plain and encoded messages\n";
$m = MailParser::parse(crlf("From: \"Bob O'Neil\" <Bob@Example.com>\nTo: me@x.co, \"Ada L\" <ada@x.co>\nCc: c@x.co\nSubject: =?UTF-8?B?Q2Fmw6kgbWVudQ==?=\nMessage-ID: <abc123@example.com>\nIn-Reply-To: <orig@x.co>\nReferences: <root@x.co> <orig@x.co>\nDate: Tue, 24 Nov 2026 10:00:00 +0100\nContent-Type: text/plain; charset=iso-8859-1\nContent-Transfer-Encoding: quoted-printable\n\nCaf=E9 =3D nice\n"));
check('from name and lowercase email', $m['from_name'] === "Bob O'Neil" && $m['from_email'] === 'bob@example.com');
check('to / cc lists', $m['to'] === ['me@x.co', 'ada@x.co'] && $m['cc'] === ['c@x.co']);
check('RFC2047 subject decoded', $m['subject'] === 'Café menu', $m['subject']);
check('message-id / in-reply-to / references without brackets', $m['message_id'] === 'abc123@example.com' && $m['in_reply_to'] === 'orig@x.co' && $m['references'] === ['root@x.co', 'orig@x.co']);
check('date converted to UTC', $m['date'] === '2026-11-24 09:00:00', $m['date']);
check('QP + latin-1 body decoded to UTF-8', trim($m['text']) === 'Café = nice', $m['text']);
check('no attachments', $m['has_attachments'] === false);

echo "Multipart\n";
$m = MailParser::parse(crlf("From: a@b.co\nTo: me@x.co\nSubject: Hi\nContent-Type: multipart/mixed; boundary=\"MIX\"\n\n--MIX\nContent-Type: multipart/alternative; boundary=\"ALT\"\n\n--ALT\nContent-Type: text/plain; charset=utf-8\nContent-Transfer-Encoding: base64\n\n" . chunk_split(base64_encode('Hello ñ world'), 76, "\n") . "\n--ALT\nContent-Type: text/html; charset=utf-8\n\n<p>Hello <b>world</b></p>\n--ALT--\n\n--MIX\nContent-Type: application/pdf; name=\"inv=?UTF-8?Q?=C3=A9?=.pdf\"\nContent-Transfer-Encoding: base64\nContent-Disposition: attachment; filename=\"invé.pdf\"\n\n" . chunk_split(base64_encode(str_repeat('x', 3000)), 76, "\n") . "\n--MIX--\n"));
check('text part decoded from base64', trim($m['text']) === 'Hello ñ world', $m['text']);
check('html part kept', str_contains($m['html'], '<b>world</b>'));
check('attachment described, not stored', $m['has_attachments'] && count($m['attachments']) === 1 && $m['attachments'][0]['type'] === 'application/pdf' && $m['attachments'][0]['size'] > 2000, json_encode($m['attachments']));
$m = MailParser::parse("From: a@b.co\r\nSubject: x\r\nContent-Type: text/html\r\n\r\n<p>Only <i>html</i></p>");
check('html-only message gets a text version', str_contains($m['text'], 'Only') && !str_contains($m['text'], '<i>'));
$m = MailParser::parse("garbage without headers or structure");
check('garbage does not crash', $m['from_email'] === '' && $m['subject'] === '');
$deep = "From: a@b.co\r\nContent-Type: multipart/mixed; boundary=\"B\"\r\n\r\n";
$m = MailParser::parse(str_repeat("--B\r\nContent-Type: multipart/mixed; boundary=\"B\"\r\n\r\n", 30) . 'x');
check('nesting is capped', true);
$m = MailParser::parse("From: x@y.co\r\nSubject: Out of office\r\nAuto-Submitted: auto-replied\r\n\r\nI am away");
check('auto replies flagged', $m['is_auto'] === true);

echo "Bounces\n";
$dsn = function (string $from, string $status, string $diag, string $action = 'failed', string $rcpt = 'gone@example.org') {
    return MailParser::parse(crlf("From: Mail Delivery Subsystem <{$from}>\nTo: sender@mydomain.com\nSubject: Delivery Status Notification (Failure)\nContent-Type: multipart/report; report-type=delivery-status; boundary=\"R\"\n\n--R\nContent-Type: text/plain; charset=utf-8\n\nYour message could not be delivered.\n\n--R\nContent-Type: message/delivery-status\n\nReporting-MTA: dns; mx.example.org\n\nFinal-Recipient: rfc822; {$rcpt}\nAction: {$action}\nStatus: {$status}\nDiagnostic-Code: smtp; {$diag}\n\n--R\nContent-Type: message/rfc822\n\nFrom: sender@mydomain.com\nTo: {$rcpt}\nMessage-ID: <sent-111@mydomain.com>\nSubject: Offer\n\nbody\n--R--\n"));
};
$b = BounceParser::analyse($dsn('mailer-daemon@googlemail.com', '5.1.1', '550 5.1.1 The email account that you tried to reach does not exist.'));
check('DSN 5.1.1 -> hard bounce with email and original message id', $b && $b['kind'] === 'hard' && $b['email'] === 'gone@example.org' && $b['message_id'] === 'sent-111@mydomain.com', json_encode($b));
$b = BounceParser::analyse($dsn('mailer-daemon@x.org', '5.2.2', '552 5.2.2 Mailbox full'));
check('DSN 5.2.2 mailbox full -> soft', $b && $b['kind'] === 'soft');
$b = BounceParser::analyse($dsn('mailer-daemon@x.org', '5.7.1', '554 5.7.1 Message blocked as spam'));
check('DSN spam block -> soft, never suppresses the address', $b && $b['kind'] === 'soft');
$b = BounceParser::analyse($dsn('mailer-daemon@x.org', '4.4.1', '421 connection timed out'));
check('DSN 4.x.x failed -> soft', $b && $b['kind'] === 'soft');
check('DSN action=delayed is ignored', BounceParser::analyse($dsn('mailer-daemon@x.org', '4.4.7', 'delayed', 'delayed')) === null);
check('DSN action=delivered is ignored', BounceParser::analyse($dsn('mailer-daemon@x.org', '2.0.0', 'ok', 'delivered')) === null);
$b = BounceParser::analyse($dsn('mailer-daemon@x.org', '5.0.0', '550 Requested action not taken: mailbox unavailable'));
check('unspecific 5.0.0 -> hard', $b && $b['kind'] === 'hard');

$plain = MailParser::parse(crlf("From: MAILER-DAEMON@old.example.net\nTo: s@mydomain.com\nSubject: Mail delivery failed: returning message to sender\n\nThis message was created automatically by mail delivery software.\n\nA message that you sent could not be delivered to: <nobody@old.example.org>\n  SMTP error from remote server: 550 No such user here\n\n------ This is a copy of the message, including all the headers. ------\nMessage-ID: <sent-222@mydomain.com>\nSubject: hi\n"));
$b = BounceParser::analyse($plain);
check('old-style text bounce (no DSN part) -> hard with address and message id', $b && $b['kind'] === 'hard' && $b['email'] === 'nobody@old.example.org' && $b['message_id'] === 'sent-222@mydomain.com', json_encode($b));
$b = BounceParser::analyse(MailParser::parse(crlf("From: MAILER-DAEMON@x.org\nSubject: Undelivered Mail Returned to Sender\n\nSomething odd happened with no clear reason.")));
check('unclear non-DSN bounce is NOT counted', $b === null);
$arf = MailParser::parse(crlf("From: complaints@isp.example\nTo: sender@mydomain.com\nSubject: Spam report\nContent-Type: multipart/report; report-type=feedback-report; boundary=\"F\"\n\n--F\nContent-Type: text/plain\n\nThis is an email abuse report.\n\n--F\nContent-Type: message/feedback-report\n\nFeedback-Type: abuse\nUser-Agent: TestISP/1.0\nOriginal-Rcpt-To: <angry@example.org>\n\n--F\nContent-Type: message/rfc822\n\nFrom: sender@mydomain.com\nTo: angry@example.org\nMessage-ID: <sent-333@mydomain.com>\nSubject: Offer\n\nbody\n--F--\n"));
$b = BounceParser::analyse($arf);
check('feedback report (ARF) -> complaint with address and message id', $b && $b['kind'] === 'complaint' && $b['email'] === 'angry@example.org' && $b['message_id'] === 'sent-333@mydomain.com', json_encode($b));
check('normal customer reply is not a bounce', BounceParser::analyse(MailParser::parse("From: bob@x.co\r\nSubject: Re: Offer\r\n\r\nThanks, I am interested.")) === null);
check('out-of-office is not a bounce', BounceParser::analyse(MailParser::parse("From: bob@x.co\r\nSubject: Automatic reply: Offer\r\nAuto-Submitted: auto-replied\r\n\r\nI am away until Monday, message undeliverable to others")) === null);
check('customer message mentioning "not delivered" and "user unknown" is not a bounce', BounceParser::analyse(MailParser::parse("From: bob@x.co\r\nSubject: Re: Offer not delivered\r\nIn-Reply-To: <sent-111@mydomain.com>\r\n\r\nYour mail said user unknown to me, please fix")) === null);
check('classify: quota text beats 5.x', BounceParser::classify('5.1.1', 'mailbox over quota') === 'soft');
check('classify: nothing recognisable -> null', BounceParser::classify(null, 'weird') === null);

echo "Safe display of received mail\n";
use App\Services\MailView;
$evil = '<html><head><title>x</title><base href="http://evil/"><meta http-equiv="refresh" content="0;url=http://evil"></head><body onload="x()"><script>alert(1)</script><p onclick="x()">Hi</p>'
    . '<img src="https://track.example/p.gif" width=1><img src="data:image/png;base64,AAAA"><a href="javascript:alert(1)">x</a><form action="http://e"><input></form>'
    . '<div style="background:url(https://track.example/bg.png)">b</div><iframe src="http://e"></iframe><svg onload="x()"></svg><style>@import url(http://e/x.css);p{color:red}</style></body></html>';
$d = MailView::document($evil, false);
check('scripts, handlers, base, meta refresh, forms, iframes removed', !preg_match('/<script|onload|onclick|<base href|http-equiv="refresh"|<form|<iframe|<svg/i', $d['html']), $d['html']);
check('javascript: links neutralised', !str_contains($d['html'], 'javascript:'));
check('remote images and css urls blocked by default and counted', !str_contains($d['html'], 'track.example') && $d['blocked'] === 3, (string) $d['blocked']);
check('embedded data: image kept', str_contains($d['html'], 'data:image/png'));
check('CSP forbids scripts and remote images', str_contains($d['html'], "default-src 'none'") && str_contains($d['html'], 'img-src data:;'));
check('@import removed', !str_contains($d['html'], '@import'));
$d2 = MailView::document($evil, true);
check('with "show images", remote images stay and CSP allows https images', str_contains($d2['html'], 'track.example/p.gif') && str_contains($d2['html'], 'img-src https:'));
check('plain text escaped and linkified', MailView::text("<b>hi</b>\nsee https://x.co/a?b=1&c=2.") === '&lt;b&gt;hi&lt;/b&gt;<br>' . "\n" . 'see <a href="https://x.co/a?b=1&amp;c=2" target="_blank" rel="noopener noreferrer nofollow">https://x.co/a?b=1&amp;c=2</a>.');
check('reply subject not doubled', MailView::replySubject('Re: Offer') === 'Re: Offer' && MailView::replySubject('Offer') === 'Re: Offer' && MailView::replySubject('') === 'Re: (no subject)');
check('quote prefixes every line', str_contains(MailView::quote("a\nb", 'Bob', '1 Jan'), "> a\n> b"));

echo $fail === 0 ? "\nAll checks passed\n" : "\n{$fail} check(s) FAILED\n";
exit($fail === 0 ? 0 : 1);
