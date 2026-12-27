<?php
declare(strict_types=1);

use App\Controllers\Admin\AuditController;
use App\Controllers\Admin\MessageController;
use App\Controllers\ContactPageController;
use App\Controllers\SegmentController;
use App\Controllers\Admin\HomeController as AdminHomeController;
use App\Controllers\Admin\InstallationController;
use App\Controllers\Admin\RoleController;
use App\Controllers\Admin\StaffController;
use App\Controllers\Admin\StaffSecurityController;
use App\Controllers\StaffAuthController;
use App\Middleware\StaffMiddleware;
use App\Controllers\Admin\ReleaseController;
use App\Controllers\DownloadController;
use App\Controllers\Admin\PaymentController;
use App\Controllers\Admin\CouponController;
use App\Controllers\Admin\PlanController;
use App\Controllers\Admin\StatusController;
use App\Controllers\BuyController;
use App\Controllers\RenewController;
use App\Controllers\SecurityController;
use App\Controllers\PaystackWebhookController;
use App\Controllers\Admin\TokenController;
use App\Controllers\Admin\UserController;
use App\Controllers\ApiController;
use App\Controllers\ApiKeyController;
use App\Controllers\AuthController;
use App\Controllers\AutoresponderController;
use App\Controllers\BackupController;
use App\Controllers\CalendarController;
use App\Controllers\BuilderController;
use App\Controllers\HelpController;
use App\Controllers\ComposeController;
use App\Controllers\ScheduleController;
use App\Controllers\WebhookController;
use App\Controllers\CampaignController;
use App\Controllers\ContactController;
use App\Controllers\ContactImportController;
use App\Controllers\DashboardController;
use App\Controllers\DeliverabilityController;
use App\Controllers\HealthController;
use App\Controllers\GroupController;
use App\Controllers\InboxController;
use App\Controllers\PublicFormController;
use App\Controllers\ReportController;
use App\Controllers\SignupFormController;
use App\Controllers\SuppressionController;
use App\Controllers\InstallController;
use App\Controllers\LicenseController;
use App\Controllers\MailboxController;
use App\Controllers\SettingsController;
use App\Controllers\TeamController;
use App\Controllers\InviteController;
use App\Controllers\UpdateController;
use App\Controllers\SmtpController;
use App\Controllers\TemplateController;
use App\Controllers\TrackingController;
use App\Core\Config;
use App\Core\Edition;
use App\Controllers\LicenseServerController;
use App\Core\Router;
use App\Middleware\AuthMiddleware;
use App\Middleware\GuestMiddleware;
use App\Middleware\LicenseMiddleware;

return static function (Router $r): void {
    if (!Config::installed()) {
        $r->get('/install', [InstallController::class, 'show']);
        $r->post('/install', [InstallController::class, 'run']);
        return;
    }

    $selfHosted = Edition::selfHosted();
    $guest   = [GuestMiddleware::class];
    $auth    = [AuthMiddleware::class];
    $licensed = [AuthMiddleware::class, LicenseMiddleware::class];
    $admin   = [StaffMiddleware::class]; // vendor staff only; separate table and session from customers (hosted edition)

    $r->get('/', [AuthController::class, 'home']);
    $r->get('/lang/{code:s}', [\App\Controllers\LanguageController::class, 'switch']);

    // Public sign-up pages (visitors of the customer's website: no session, no login, no license check).
    // POSTs are CSRF-exempt because the form is embedded on other sites; honeypot, per-IP limits and double opt-in protect them.
    $r->get('/f/confirm/{token:s}', [PublicFormController::class, 'confirmPage']);
    $r->post('/f/confirm/{token:s}', [PublicFormController::class, 'confirm'], [], false);
    $r->get('/f/{key:s}', [PublicFormController::class, 'show']);
    $r->post('/f/{key:s}', [PublicFormController::class, 'submit'], [], false);

    // Public tracking endpoints (recipients' mail apps; no session, no login, no license check)
    $r->get('/t/o/{tid:s}', [TrackingController::class, 'open']);
    $r->get('/t/c/{tid:s}/{lid}', [TrackingController::class, 'click']);
    $r->get('/u/{tid:s}', [TrackingController::class, 'unsubscribePage']);
    // RFC 8058 one-click unsubscribe is a POST from a mail server with no session, so no CSRF token exists.
    // Safe: the 128-bit tracking id is the credential and the action only ever unsubscribes.
    $r->post('/u/{tid:s}', [TrackingController::class, 'unsubscribe'], [], false);

    // JSON API (key-authenticated; no session, no CSRF, license checked inside the controller)
    $r->get('/api/v1/ping', [ApiController::class, 'ping']);
    $r->get('/api/v1/groups', [ApiController::class, 'groups']);
    $r->post('/api/v1/contacts', [ApiController::class, 'addContact'], [], false);
    $r->get('/api/v1/contacts/{email:s}', [ApiController::class, 'getContact']);
    $r->post('/api/v1/contacts/{email:s}/unsubscribe', [ApiController::class, 'unsubscribeContact'], [], false);
    $r->get('/api/v1/campaigns', [ApiController::class, 'campaigns']);
    $r->get('/api/v1/campaigns/{id}', [ApiController::class, 'getCampaign']);

    // License server for self-hosted copies (hosted edition only; the customer package does not contain this code)
    if (!$selfHosted) {
        $r->post('/api/license/v1/{action:s}', [LicenseServerController::class, 'handle'], [], false);

        // Paystack checkout (public) and webhook (signature-checked, no session, no CSRF)
        // Anyone may write to the vendor, signed in or not (CSRF token, hidden field, timing and per-IP/per-email limits)
        $r->get('/contact', [ContactPageController::class, 'show']);
        $r->post('/contact', [ContactPageController::class, 'send']);
        $r->get('/contact/thanks', [ContactPageController::class, 'thanks']);
        $r->get('/buy', [BuyController::class, 'show']);
        $r->post('/buy', [BuyController::class, 'checkout']);
        $r->get('/pay/return/{key:s}', [BuyController::class, 'receipt']);
        $r->get('/pay/download/{key:s}', [DownloadController::class, 'receipt']);
        $r->get('/download/{token:s}', [DownloadController::class, 'link']);
        // Renew an existing license by paying (the same token is extended)
        $r->get('/renew', [RenewController::class, 'form']);
        // CSRF-exempt on purpose: a self-hosted customer's own copy posts the token here from another domain. It only shows license info.
        $r->post('/renew/find', [RenewController::class, 'find'], [], false);
        $r->post('/renew/checkout', [RenewController::class, 'payPublic']);
        $r->get('/license/renew', [RenewController::class, 'account'], $auth);
        $r->post('/license/renew', [RenewController::class, 'accountPay'], $auth);
        $r->get('/license/upgrade', [RenewController::class, 'upgrade'], $auth);
        $r->post('/license/upgrade', [RenewController::class, 'upgradePay'], $auth);
        $r->post('/api/paystack/webhook', [PaystackWebhookController::class, 'handle'], [], false);
    }

    // Authentication
    $r->get('/login', [AuthController::class, 'showLogin'], $guest);
    $r->post('/login', [AuthController::class, 'login'], $guest);
    $r->get('/forgot-password', [AuthController::class, 'showForgot'], $guest);
    $r->post('/forgot-password', [AuthController::class, 'forgot'], $guest);
    $r->get('/reset-password/{token:s}', [AuthController::class, 'showReset'], $guest);
    $r->post('/reset-password/{token:s}', [AuthController::class, 'reset'], $guest);
    $r->get('/login/2fa', [AuthController::class, 'showMfa'], $guest);
    $r->post('/login/2fa', [AuthController::class, 'mfa'], $guest);
    $r->get('/settings/security', [SecurityController::class, 'index'], $licensed);
    $r->post('/settings/security/start', [SecurityController::class, 'start'], $licensed);
    $r->post('/settings/security/enable', [SecurityController::class, 'enable'], $licensed);
    $r->post('/settings/security/disable', [SecurityController::class, 'disable'], $licensed);
    $r->post('/settings/security/signout-others', [SecurityController::class, 'signOutOthers'], $licensed);
    if (!$selfHosted) { // a customer's copy has one owner, created by the installer
        $r->get('/register', [AuthController::class, 'showRegister'], $guest);
        $r->post('/register', [AuthController::class, 'register'], $guest);
    }
    $r->post('/logout', [AuthController::class, 'logout'], $auth);

    // Team invitation link (both editions; the token in the link is the credential)
    $r->get('/invite/{token:s}', [InviteController::class, 'show']);
    $r->post('/invite/{token:s}', [InviteController::class, 'accept']);

    // License activation (no LicenseMiddleware: this is where blocked users land)
    $r->get('/license', [LicenseController::class, 'show'], $auth);
    $r->post('/license/activate', [LicenseController::class, 'activate'], $auth);
    if ($selfHosted) {
        $r->post('/license/check', [LicenseController::class, 'checkNow'], $auth);
        $r->post('/license/release', [LicenseController::class, 'release'], $auth);
    }

    // App (needs a valid license)
    $r->get('/dashboard', [DashboardController::class, 'index'], $licensed);

    // Settings
    $r->get('/settings', [SettingsController::class, 'index'], $licensed);
    $r->post('/settings/profile', [SettingsController::class, 'updateProfile'], $licensed);
    $r->post('/settings/password', [SettingsController::class, 'updatePassword'], $licensed);

    $r->get('/settings/team', [TeamController::class, 'index'], $licensed);
    $r->post('/settings/team/invite', [TeamController::class, 'invite'], $licensed);
    $r->post('/settings/team/invites/{id}/revoke', [TeamController::class, 'revoke'], $licensed);
    $r->get('/settings/team/{id}', [TeamController::class, 'edit'], $licensed);
    $r->post('/settings/team/{id}', [TeamController::class, 'update'], $licensed);
    $r->post('/settings/team/{id}/toggle', [TeamController::class, 'toggle'], $licensed);
    $r->post('/settings/team/{id}/delete', [TeamController::class, 'destroy'], $licensed);

    $r->get('/settings/updates', [UpdateController::class, 'index'], $licensed);
    $r->post('/settings/updates/run', [UpdateController::class, 'run'], $licensed);
    $r->get('/settings/backup', [BackupController::class, 'index'], $licensed);
    $r->get('/settings/backup/download/{what:s}', [BackupController::class, 'download'], $licensed);
    $r->post('/settings/backup/templates', [BackupController::class, 'restoreTemplates'], $licensed);
    $r->get('/settings/health', [HealthController::class, 'index'], $licensed);
    $r->get('/settings/deliverability', [DeliverabilityController::class, 'index'], $licensed);
    $r->post('/settings/deliverability', [DeliverabilityController::class, 'check'], $licensed);

    $r->get('/settings/api', [ApiKeyController::class, 'index'], $licensed);
    $r->post('/settings/api', [ApiKeyController::class, 'store'], $licensed);
    $r->post('/settings/api/{id}/toggle', [ApiKeyController::class, 'toggle'], $licensed);
    $r->post('/settings/api/{id}/delete', [ApiKeyController::class, 'destroy'], $licensed);

    $r->get('/settings/webhooks', [WebhookController::class, 'index'], $licensed);
    $r->post('/settings/webhooks', [WebhookController::class, 'store'], $licensed);
    $r->post('/settings/webhooks/{id}/toggle', [WebhookController::class, 'toggle'], $licensed);
    $r->post('/settings/webhooks/{id}/test', [WebhookController::class, 'test'], $licensed);
    $r->post('/settings/webhooks/{id}/delete', [WebhookController::class, 'destroy'], $licensed);

    $r->get('/settings/smtp', [SmtpController::class, 'index'], $licensed);
    $r->get('/settings/smtp/create', [SmtpController::class, 'create'], $licensed);
    $r->post('/settings/smtp', [SmtpController::class, 'store'], $licensed);
    $r->get('/settings/smtp/{id}/edit', [SmtpController::class, 'edit'], $licensed);
    $r->post('/settings/smtp/{id}', [SmtpController::class, 'update'], $licensed);
    $r->post('/settings/smtp/{id}/test', [SmtpController::class, 'test'], $licensed);
    $r->post('/settings/smtp/{id}/delete', [SmtpController::class, 'destroy'], $licensed);

    $r->get('/settings/mailboxes', [MailboxController::class, 'index'], $licensed);
    $r->get('/settings/mailboxes/create', [MailboxController::class, 'create'], $licensed);
    $r->post('/settings/mailboxes', [MailboxController::class, 'store'], $licensed);
    $r->get('/settings/mailboxes/{id}/edit', [MailboxController::class, 'edit'], $licensed);
    $r->post('/settings/mailboxes/{id}', [MailboxController::class, 'update'], $licensed);
    $r->post('/settings/mailboxes/{id}/test', [MailboxController::class, 'test'], $licensed);
    $r->post('/settings/mailboxes/{id}/toggle', [MailboxController::class, 'toggle'], $licensed);
    $r->post('/settings/mailboxes/{id}/delete', [MailboxController::class, 'destroy'], $licensed);

    // Contacts
    $r->get('/contacts', [ContactController::class, 'index'], $licensed);
    $r->get('/contacts/create', [ContactController::class, 'create'], $licensed);
    $r->post('/contacts', [ContactController::class, 'store'], $licensed);
    $r->get('/contacts/import', [ContactImportController::class, 'form'], $licensed);
    $r->post('/contacts/import', [ContactImportController::class, 'run'], $licensed);
    $r->get('/contacts/export', [ContactImportController::class, 'export'], $licensed);
    $r->post('/contacts/bulk', [ContactController::class, 'bulk'], $licensed);
    $r->get('/contacts/{id}/edit', [ContactController::class, 'edit'], $licensed);
    $r->post('/contacts/{id}', [ContactController::class, 'update'], $licensed);
    $r->post('/contacts/{id}/delete', [ContactController::class, 'destroy'], $licensed);

    // Groups
    $r->get('/segments', [SegmentController::class, 'index'], $licensed);
    $r->get('/segments/create', [SegmentController::class, 'create'], $licensed);
    $r->post('/segments', [SegmentController::class, 'store'], $licensed);
    $r->post('/segments/preview', [SegmentController::class, 'preview'], $licensed);
    $r->get('/segments/{id}/edit', [SegmentController::class, 'edit'], $licensed);
    $r->post('/segments/{id}', [SegmentController::class, 'update'], $licensed);
    $r->post('/segments/{id}/delete', [SegmentController::class, 'destroy'], $licensed);
    $r->get('/groups', [GroupController::class, 'index'], $licensed);
    $r->post('/groups', [GroupController::class, 'store'], $licensed);
    $r->post('/groups/{id}', [GroupController::class, 'update'], $licensed);
    $r->post('/groups/{id}/delete', [GroupController::class, 'destroy'], $licensed);

    // Inbox (receive and reply)
    $r->get('/inbox', [InboxController::class, 'index'], $licensed);
    $r->get('/inbox/compose', [InboxController::class, 'compose'], $licensed);
    $r->post('/inbox/send', [InboxController::class, 'send'], $licensed);
    $r->post('/inbox/sync', [InboxController::class, 'sync'], $licensed);
    $r->post('/inbox/bulk', [InboxController::class, 'bulk'], $licensed);
    $r->get('/inbox/attachment/{id}', [InboxController::class, 'attachment'], $licensed);
    $r->get('/inbox/{id}', [InboxController::class, 'show'], $licensed);
    $r->post('/inbox/{id}/star', [InboxController::class, 'star'], $licensed);
    $r->post('/inbox/{id}/move', [InboxController::class, 'move'], $licensed);
    $r->post('/inbox/{id}/unread', [InboxController::class, 'markUnread'], $licensed);

    // Autoresponders
    $r->get('/autoresponders', [AutoresponderController::class, 'index'], $licensed);
    $r->get('/autoresponders/create', [AutoresponderController::class, 'create'], $licensed);
    $r->post('/autoresponders', [AutoresponderController::class, 'store'], $licensed);
    $r->get('/autoresponders/{id}/edit', [AutoresponderController::class, 'edit'], $licensed);
    $r->post('/autoresponders/{id}', [AutoresponderController::class, 'update'], $licensed);
    $r->post('/autoresponders/{id}/delete', [AutoresponderController::class, 'destroy'], $licensed);

    // Sign-up forms
    $r->get('/forms', [SignupFormController::class, 'index'], $licensed);
    $r->get('/forms/create', [SignupFormController::class, 'create'], $licensed);
    $r->post('/forms', [SignupFormController::class, 'store'], $licensed);
    $r->get('/forms/{id}/edit', [SignupFormController::class, 'edit'], $licensed);
    $r->post('/forms/{id}', [SignupFormController::class, 'update'], $licensed);
    $r->post('/forms/{id}/delete', [SignupFormController::class, 'destroy'], $licensed);

    // Reports and the do-not-email list
    $r->get('/reports', [ReportController::class, 'index'], $licensed);
    $r->get('/reports/compare', [ReportController::class, 'compare'], $licensed);
    $r->get('/suppression', [SuppressionController::class, 'index'], $licensed);
    $r->post('/suppression', [SuppressionController::class, 'add'], $licensed);
    $r->post('/suppression/{id}/remove', [SuppressionController::class, 'remove'], $licensed);

    // Templates
    $r->get('/templates', [TemplateController::class, 'index'], $licensed);
    $r->get('/templates/create', [TemplateController::class, 'create'], $licensed);
    $r->post('/templates', [TemplateController::class, 'store'], $licensed);
    $r->get('/templates/{id}/edit', [TemplateController::class, 'edit'], $licensed);
    $r->post('/templates/{id}', [TemplateController::class, 'update'], $licensed);
    $r->post('/templates/{id}/duplicate', [TemplateController::class, 'duplicate'], $licensed);
    $r->post('/templates/{id}/delete', [TemplateController::class, 'destroy'], $licensed);

    // Campaigns
    $r->get('/compose', [ComposeController::class, 'index'], $licensed);
    $r->post('/compose', [ComposeController::class, 'store'], $licensed);
    $r->get('/schedule', [ScheduleController::class, 'index'], $licensed);
    $r->get('/help', [HelpController::class, 'index'], $licensed);
    $r->get('/calendar', [CalendarController::class, 'index'], $licensed);

    $r->get('/campaigns', [CampaignController::class, 'index'], $licensed);
    $r->get('/campaigns/create', [CampaignController::class, 'create'], $licensed);
    $r->post('/campaigns', [CampaignController::class, 'store'], $licensed);
    $r->get('/campaigns/{id}', [CampaignController::class, 'show'], $licensed);
    $r->get('/campaigns/{id}/edit', [CampaignController::class, 'edit'], $licensed);
    $r->get('/campaigns/{id}/export', [CampaignController::class, 'export'], $licensed);
    $r->post('/campaigns/{id}', [CampaignController::class, 'update'], $licensed);
    $r->post('/campaigns/{id}/send-now', [CampaignController::class, 'sendNow'], $licensed);
    $r->post('/campaigns/{id}/pause', [CampaignController::class, 'pause'], $licensed);
    $r->post('/campaigns/{id}/resume', [CampaignController::class, 'resume'], $licensed);
    $r->post('/campaigns/{id}/cancel', [CampaignController::class, 'cancel'], $licensed);
    $r->post('/builder/render', [BuilderController::class, 'render'], $licensed);
    $r->post('/builder/import', [BuilderController::class, 'import'], $licensed);
    $r->post('/content-check', [CampaignController::class, 'contentCheck'], $licensed);
    $r->post('/campaigns/{id}/test', [CampaignController::class, 'testSend'], $licensed);
    $r->post('/campaigns/{id}/delete', [CampaignController::class, 'destroy'], $licensed);

    // Vendor admin (hosted edition only; removed from the customer package)
    if (!$selfHosted) {
        $r->get('/admin/login', [StaffAuthController::class, 'showLogin']);
        $r->post('/admin/login', [StaffAuthController::class, 'login']);
        $r->get('/admin/login/2fa', [StaffAuthController::class, 'showMfa']);
        $r->post('/admin/login/2fa', [StaffAuthController::class, 'mfa']);
        $r->post('/admin/logout', [StaffAuthController::class, 'logout'], $admin);
        $r->get('/admin', [AdminHomeController::class, 'index'], $admin);
        $r->get('/admin/security', [StaffSecurityController::class, 'index'], $admin);
        $r->post('/admin/security/password', [StaffSecurityController::class, 'password'], $admin);
        $r->post('/admin/security/2fa/start', [StaffSecurityController::class, 'start'], $admin);
        $r->post('/admin/security/2fa/enable', [StaffSecurityController::class, 'enable'], $admin);
        $r->post('/admin/security/signout-others', [StaffSecurityController::class, 'signOutOthers'], $admin);
        $r->get('/admin/staff', [StaffController::class, 'index'], $admin);
        $r->post('/admin/staff', [StaffController::class, 'store'], $admin);
        $r->post('/admin/staff/{id}', [StaffController::class, 'update'], $admin);
        $r->post('/admin/staff/{id}/reset-password', [StaffController::class, 'resetPassword'], $admin);
        $r->post('/admin/staff/{id}/reset-2fa', [StaffController::class, 'resetTwoFactor'], $admin);
        $r->post('/admin/roles', [RoleController::class, 'store'], $admin);
        $r->post('/admin/roles/{id}', [RoleController::class, 'update'], $admin);
        $r->post('/admin/roles/{id}/delete', [RoleController::class, 'destroy'], $admin);
        $r->get('/admin/audit', [AuditController::class, 'index'], $admin);
        $r->get('/admin/messages', [MessageController::class, 'index'], $admin);
        $r->get('/admin/messages/{id}', [MessageController::class, 'show'], $admin);
        $r->post('/admin/messages/{id}/reply', [MessageController::class, 'reply'], $admin);
        $r->post('/admin/messages/{id}/status', [MessageController::class, 'status'], $admin);
        $r->get('/admin/tokens', [TokenController::class, 'index'], $admin);
        $r->get('/admin/tokens/create', [TokenController::class, 'create'], $admin);
        $r->post('/admin/tokens', [TokenController::class, 'store'], $admin);
        $r->post('/admin/tokens/{id}/suspend', [TokenController::class, 'suspend'], $admin);
        $r->post('/admin/tokens/{id}/reactivate', [TokenController::class, 'reactivate'], $admin);
        $r->post('/admin/tokens/{id}/revoke', [TokenController::class, 'revoke'], $admin);
        $r->post('/admin/tokens/{id}/reset-domain', [TokenController::class, 'resetDomain'], $admin);
        $r->post('/admin/tokens/{id}/extend', [TokenController::class, 'extend'], $admin);
        $r->post('/admin/tokens/{id}/delete', [TokenController::class, 'destroy'], $admin);

        $r->get('/admin/installations', [InstallationController::class, 'index'], $admin);
        $r->post('/admin/installations/strict', [InstallationController::class, 'strict'], $admin);
        $r->get('/admin/payments', [PaymentController::class, 'index'], $admin);
        $r->post('/admin/payments/{id}/refund', [PaymentController::class, 'refund'], $admin);

        $r->get('/admin/users', [UserController::class, 'index'], $admin);
        $r->post('/admin/users/{id}/suspend', [UserController::class, 'suspend'], $admin);
        $r->post('/admin/users/{id}/activate', [UserController::class, 'activate'], $admin);

        $r->get('/admin/status', [StatusController::class, 'index'], $admin);
        $r->get('/admin/coupons', [CouponController::class, 'index'], $admin);
        $r->post('/admin/coupons', [CouponController::class, 'store'], $admin);
        $r->post('/admin/coupons/{id}/toggle', [CouponController::class, 'toggle'], $admin);
        $r->post('/admin/coupons/{id}/delete', [CouponController::class, 'destroy'], $admin);
        $r->get('/admin/releases', [ReleaseController::class, 'index'], $admin);
        $r->post('/admin/releases', [ReleaseController::class, 'store'], $admin);
        $r->post('/admin/releases/link', [ReleaseController::class, 'link'], $admin);
        $r->post('/admin/releases/{id}/current', [ReleaseController::class, 'current'], $admin);
        $r->post('/admin/releases/{id}/delete', [ReleaseController::class, 'destroy'], $admin);
        $r->get('/admin/plans', [PlanController::class, 'index'], $admin);
        $r->post('/admin/plans', [PlanController::class, 'store'], $admin);
        $r->post('/admin/plans/{id}', [PlanController::class, 'update'], $admin);
        $r->post('/admin/plans/{id}/toggle', [PlanController::class, 'toggle'], $admin);
    }
};
