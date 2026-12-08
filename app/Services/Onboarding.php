<?php
declare(strict_types=1);

namespace App\Services;

/** The "get started" checklist on a new owner's dashboard. Pure: facts in, steps out. */
final class Onboarding
{
    /**
     * @param array{smtp_verified:int,contacts:int,campaigns:int,sent:int,cron_seen:bool} $f
     * @return array<int,array{key:string,title:string,hint:string,path:string,done:bool}>
     */
    public static function steps(array $f): array
    {
        return [
            ['key' => 'smtp', 'title' => 'Connect a sending account', 'hint' => 'Add your SMTP details and run the test. Emails go out through this account.', 'path' => 'settings/smtp', 'done' => $f['smtp_verified'] > 0],
            ['key' => 'contacts', 'title' => 'Add your contacts', 'hint' => 'Import a CSV or add people one by one.', 'path' => 'contacts/import', 'done' => $f['contacts'] > 0],
            ['key' => 'campaign', 'title' => 'Write your first campaign', 'hint' => 'Pick a starter design, set the subject and choose who gets it.', 'path' => 'campaigns/create', 'done' => $f['campaigns'] > 0],
            ['key' => 'cron', 'title' => 'Switch on the sending job', 'hint' => 'Add the cron line from the Setup check so queued emails actually leave.', 'path' => 'settings/health', 'done' => $f['cron_seen']],
            ['key' => 'sent', 'title' => 'Send it', 'hint' => 'Open the campaign and press Send now, or schedule it.', 'path' => 'campaigns', 'done' => $f['sent'] > 0],
        ];
    }

    /** @return array{done:int,total:int,next:?array} */
    public static function progress(array $steps): array
    {
        $done = count(array_filter($steps, static fn($s) => $s['done']));
        $next = null;
        foreach ($steps as $s) {
            if (!$s['done']) { $next = $s; break; }
        }
        return ['done' => $done, 'total' => count($steps), 'next' => $next];
    }
}
