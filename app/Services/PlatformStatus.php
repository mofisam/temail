<?php
declare(strict_types=1);

namespace App\Services;

/** HOSTED EDITION ONLY. Vendor-side status: turns facts about the platform into ok / warn / fail lines. Pure. */
final class PlatformStatus
{
    /**
     * @param array{
     *   cron:array<string,array{0:string,1:string}>, overdue_scheduled:int, paused_with_error:int, unfulfilled_paid:int,
     *   paystack_ready:bool, paystack_test:bool, mail_ready:bool, app_url:string, integrity_ok:?bool
     * } $f
     * @return array<int,array{group:string,label:string,status:string,detail:string}>
     */
    public static function evaluate(array $f): array
    {
        $rows = [];
        $add = static function (string $group, string $label, string $status, string $detail) use (&$rows): void {
            $rows[] = ['group' => $group, 'label' => $label, 'status' => $status, 'detail' => $detail];
        };
        $names = ['send_queue' => 'Sending (send_queue)', 'fetch_mail' => 'Inbox and bounces (fetch_mail)', 'autoresponders' => 'Autoresponders', 'renewal_reminders' => 'Renewal reminders (daily)'];
        foreach ($f['cron'] as $job => [$st, $detail]) {
            $add('Scheduled jobs', $names[$job] ?? $job, $st, $detail);
        }

        $n = $f['overdue_scheduled'];
        $add('Customer campaigns', 'Campaigns waiting to start', $n > 0 ? Health::WARN : Health::OK,
            $n > 0 ? "$n campaign" . ($n === 1 ? ' was' : 's were') . ' due more than 15 minutes ago and ha' . ($n === 1 ? 's' : 've') . ' not started. The sending job is probably not running.' : 'Nothing is overdue.');
        $n = $f['paused_with_error'];
        $add('Customer campaigns', 'Paused campaigns', $n > 0 ? Health::WARN : Health::OK,
            $n > 0 ? "$n campaign" . ($n === 1 ? ' is' : 's are') . ' paused with an error. Customers can see the reason on the campaign page.' : 'None paused with an error.');

        $n = $f['unfulfilled_paid'];
        $add('Money', 'Paid orders without a license', $n > 0 ? Health::FAIL : Health::OK,
            $n > 0 ? "$n paid order" . ($n === 1 ? '' : 's') . ' ha' . ($n === 1 ? 's' : 've') . ' no token or license change. Open Admin → Payments and contact the buyer or refund.' : 'Every paid order has been delivered.');
        $add('Money', 'Paystack', !$f['paystack_ready'] ? Health::FAIL : ($f['paystack_test'] ? Health::WARN : Health::OK),
            !$f['paystack_ready'] ? 'PAYSTACK_SECRET_KEY is missing in .env, so nobody can pay.' : ($f['paystack_test'] ? 'A test key is in use: real customers cannot pay.' : 'Live key configured.'));

        $add('Email to customers', 'Receipts and reminders', $f['mail_ready'] ? Health::OK : Health::WARN,
            $f['mail_ready'] ? 'MAIL_* is set in .env.' : 'MAIL_HOST and MAIL_FROM are not set in .env, so receipts and renewal reminders are not sent.');
        if ($f['mail_ready']) {
            $add('Email to customers', 'Site address in emails', $f['app_url'] !== '' ? Health::OK : Health::WARN,
                $f['app_url'] !== '' ? $f['app_url'] : 'APP_URL is not set in .env, so links in emails may be wrong.');
        }

        if ($f['integrity_ok'] !== null) {
            $add('This server', 'Code matches its signed manifest', $f['integrity_ok'] ? Health::OK : Health::WARN,
                $f['integrity_ok'] ? 'No file has changed since the build.' : 'Some files differ from the signed manifest. Expected after you edit code; rebuild to refresh it.');
        }
        return $rows;
    }
}
