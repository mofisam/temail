<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;

/** A short in-app guide: what to do first, in order, with a link to each place. Plain text, translated. */
final class HelpController extends Controller
{
    /** [title, text, path, link label]. Keep the texts short; they are translated into every language. */
    public const STEPS = [
        ['Connect your sending account', 'Add an SMTP account in Settings so the app can send. Press Test to check it. For a new account, turn on Warm up so the daily limit grows gradually.', 'settings/smtp', 'Settings'],
        ['Add your contacts', 'Import a CSV or add people by hand, put them in groups, or collect them with a signup form. People who unsubscribe or whose address bounces are never emailed again.', 'contacts', 'Contacts'],
        ['Write your email', 'Write it in a campaign or save it as a template. The Insert buttons add names and other details for each reader. Press Check before sending to get tips on the subject, links and images.', 'templates', 'Templates'],
        ['Choose who gets it', 'In step 2 of a campaign pick one or more groups. To narrow them down, for example to people who opened a recent email, pick a segment as well.', 'segments', 'Segments'],
        ['Send or schedule', 'Send a test to yourself first. Then send now, or pick a date and time. A campaign can also repeat every week or month.', 'campaigns', 'Campaigns'],
        ['Read the results', 'Reports show opens, clicks, bounces and unsubscribes, the best hour to send, and let you compare up to four campaigns.', 'reports', 'Reports'],
        ['Protect your sender reputation', 'Only email people who agreed to hear from you. A campaign pauses by itself when too many emails bounce or are marked as spam, so look at the reason before you resume it.', 'settings/deliverability', 'Deliverability'],
        ['Keep a backup', 'Settings → Backup downloads your contacts, groups and templates. A full backup of everything is made on the server, so ask whoever runs it.', 'settings/backup', 'Backup'],
    ];

    public function index(): void
    {
        $this->view('help/index', ['title' => 'Help', 'steps' => self::STEPS]);
    }
}
