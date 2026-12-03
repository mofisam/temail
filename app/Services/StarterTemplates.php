<?php
declare(strict_types=1);

namespace App\Services;

/** Ready-made layouts offered when creating a template. Inline styles only: email clients ignore <style> in many cases. */
final class StarterTemplates
{
    /** @return array<string,array{name:string,subject:string,html:string}> */
    public static function all(): array
    {
        $wrap = static fn(string $inner, string $accent = '#0d6efd'): string =>
            '<!doctype html><html><body style="margin:0;padding:0;background:#f4f6f9;font-family:Arial,Helvetica,sans-serif;color:#222">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px">'
            . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:8px;overflow:hidden">'
            . '<tr><td style="background:' . $accent . ';padding:20px 28px;color:#ffffff;font-size:20px;font-weight:bold">Your Company</td></tr>'
            . '<tr><td style="padding:28px;font-size:16px;line-height:1.6">' . $inner . '</td></tr>'
            . '</table></td></tr></table></body></html>';

        return [
            'blank' => [
                'name' => 'Blank',
                'subject' => 'Hello {{first_name|there}}',
                'html' => '<p>Hi {{first_name|there}},</p><p>Write your message here.</p><p>Thanks,<br>Your Name</p>',
            ],
            'newsletter' => [
                'name' => 'Newsletter',
                'subject' => 'News for {{first_name|you}}: what is new this month',
                'html' => $wrap(
                    '<h1 style="margin:0 0 12px;font-size:24px">This month at a glance</h1>'
                    . '<p>Hi {{first_name|there}},</p><p>Here is a short summary of what happened and what is coming next.</p>'
                    . '<h2 style="font-size:18px;margin:24px 0 6px">Headline story</h2><p>Add your first story here.</p>'
                    . '<h2 style="font-size:18px;margin:24px 0 6px">Another update</h2><p>Add your second story here.</p>'
                    . '<p style="margin:28px 0"><a href="https://example.com" style="background:#0d6efd;color:#ffffff;padding:12px 22px;border-radius:6px;text-decoration:none;display:inline-block">Read more</a></p>'
                    . '<p style="font-size:13px;color:#777">You are receiving this because you subscribed. <a href="{{unsubscribe_url}}" style="color:#777">Unsubscribe</a></p>'
                ),
            ],
            'promo' => [
                'name' => 'Promotion / offer',
                'subject' => '{{first_name|Hi}}, a special offer just for you',
                'html' => $wrap(
                    '<h1 style="margin:0 0 8px;font-size:28px;color:#d6336c">20% off this week</h1>'
                    . '<p>Hi {{first_name|there}}, thank you for being with us. Use the code below at checkout.</p>'
                    . '<p style="text-align:center;margin:24px 0"><span style="display:inline-block;border:2px dashed #d6336c;padding:12px 28px;font-size:22px;letter-spacing:3px;font-weight:bold">SAVE20</span></p>'
                    . '<p style="text-align:center"><a href="https://example.com/shop" style="background:#d6336c;color:#ffffff;padding:14px 28px;border-radius:6px;text-decoration:none;display:inline-block">Shop now</a></p>'
                    . '<p style="font-size:13px;color:#777;margin-top:28px">Offer ends Sunday. <a href="{{unsubscribe_url}}" style="color:#777">Unsubscribe</a></p>',
                    '#d6336c'
                ),
            ],
            'announcement' => [
                'name' => 'Announcement',
                'subject' => 'Important update from Your Company',
                'html' => $wrap(
                    '<p>Dear {{full_name|customer}},</p><p>We have an important update to share with you.</p>'
                    . '<p>Describe the announcement here: what is changing, when it takes effect, and what you need from the reader.</p>'
                    . '<p>If you have questions, simply reply to this email.</p><p>Kind regards,<br>The Team</p>'
                    . '<p style="font-size:13px;color:#777;margin-top:28px"><a href="{{unsubscribe_url}}" style="color:#777">Unsubscribe</a></p>',
                    '#198754'
                ),
            ],
        ];
    }

    /** Remove active content. Email clients drop it anyway, and it must never run in our own preview. */
    public static function sanitize(string $html): string
    {
        $html = (string) preg_replace('#<\s*(script|iframe|object|embed|form)\b[^>]*>.*?<\s*/\s*\1\s*>#is', '', $html);
        $html = (string) preg_replace('#<\s*(script|iframe|object|embed|form)\b[^>]*/?\s*>#is', '', $html);
        $html = (string) preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
        $html = (string) preg_replace('/(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2/i', '$1=$2#$2', $html);
        return $html;
    }
}
