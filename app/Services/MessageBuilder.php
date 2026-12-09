<?php
declare(strict_types=1);

namespace App\Services;

/** Turns a campaign + one recipient into the final RFC 5322 message. Used by the cron sender and the "send test" button. */
final class MessageBuilder
{
    /**
     * @param array  $campaign   needs subject, html_body, text_body, track_opens, track_clicks
     * @param array  $acct       smtp_accounts row
     * @param array  $row        recipient merge source: email, first_name, last_name, company, phone, custom_fields
     * @param ?string $trackingId null for a test message (no tracking, dummy unsubscribe link)
     * @param array<string,int> $linkIds url => tracked_links.id
     * @param array<int,array{path:string,name:string,mime:string}> $attachments files added to every message
     * @return array{0:string,1:string} [message_id, raw message]
     */
    public static function build(array $campaign, array $acct, array $row, ?string $trackingId, array $linkIds, string $baseUrl, array $attachments = []): array
    {
        $baseUrl = rtrim($baseUrl, '/');
        $unsubUrl = $baseUrl . '/u/' . ($trackingId ?? 'preview');

        $direct = ($campaign['kind'] ?? 'bulk') === 'direct'; // a personal message from Compose: no footer, no bulk-mail headers
        [$htmlT, $textT] = $direct
            ? [(string) $campaign['html_body'], (string) ($campaign['text_body'] ?? '')]
            : MergeTags::ensureUnsubscribe((string) $campaign['html_body'], (string) ($campaign['text_body'] ?? ''));
        $data = MergeTags::dataFor($row, $unsubUrl);

        $html = MergeTags::render($htmlT, $data, true);
        // The plain-text part is built before links are rewritten, so it shows the real addresses.
        $text = $textT !== '' ? MergeTags::render($textT, $data, false) : MimeMessage::htmlToText($html);

        if ($trackingId !== null && (int) $campaign['track_clicks'] === 1 && $linkIds) {
            $html = LinkTracker::rewrite($html, $linkIds, $trackingId, $baseUrl);
        }
        if ($trackingId !== null && (int) $campaign['track_opens'] === 1) {
            $html = LinkTracker::addPixel($html, $trackingId, $baseUrl);
        }

        $subject = trim((string) preg_replace('/\s+/', ' ', MergeTags::render((string) $campaign['subject'], $data, false)));
        $domain = substr(strrchr((string) $acct['from_email'], '@') ?: '@localhost', 1);

        return MimeMessage::build([
            'from_email' => (string) $acct['from_email'], 'from_name' => (string) $acct['from_name'],
            'to' => (string) $row['email'], 'to_name' => $data['full_name'],
            'reply_to' => (string) ($acct['reply_to'] ?? ''),
            'subject' => $subject, 'html' => $html, 'text' => $text,
            'message_id_domain' => $domain,
            'attachments' => $attachments,
            'headers' => $direct ? [] : [
                'List-Unsubscribe'      => '<' . $unsubUrl . '>',
                'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
                'Precedence'            => 'bulk',
            ],
        ]);
    }
}
