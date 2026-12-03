<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Models\SmtpAccount;
use App\Services\Account;
use App\Services\DnsCheck;

/** Settings → Deliverability: SPF / DKIM / DMARC check for the domains you send from. */
final class DeliverabilityController extends Controller
{
    public function index(): void
    {
        $this->requireManager();
        $this->render(null);
    }

    public function check(): void
    {
        $this->requireManager();
        $domain = strtolower(Request::str('domain', 253));
        $selector = trim(Request::str('selector', 63));
        $domains = $this->domains();
        // Only the domains of your own sending accounts can be checked, so this cannot be used to probe other people's DNS.
        if (!isset($domains[$domain])) {
            flash('danger', 'Choose one of your sending domains.');
            redirect('settings/deliverability');
        }
        if ($selector !== '' && !DnsCheck::validSelector($selector)) {
            flash('danger', 'The DKIM selector can only contain letters, numbers, dots, dashes and underscores.');
            redirect('settings/deliverability');
        }
        @set_time_limit(30);
        $this->render(DnsCheck::checkAll($domain, $selector) + ['selector' => $selector]);
    }

    /** @return array<string,string[]> domain => from addresses */
    private function domains(): array
    {
        $out = [];
        foreach (SmtpAccount::forAccount(Account::id()) as $a) {
            $d = DnsCheck::domainOf((string) $a['from_email']);
            if (DnsCheck::validDomain($d)) {
                $out[$d][] = (string) $a['from_email'];
            }
        }
        return $out;
    }

    private function render(?array $result): void
    {
        $this->view('settings/deliverability', ['title' => 'Settings', 'tab' => 'deliverability', 'domains' => $this->domains(), 'result' => $result]);
    }
}
