<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\AdminController;
use App\Core\Database;
use App\Core\Request;
use App\Models\StaffLog;
use App\Models\Coupon;
use App\Models\Plan;
use App\Services\Auth;
use App\Services\CouponRules;
use App\Services\PaystackClient;
use App\Services\ReferralRules;

/** HOSTED EDITION ONLY. Discount codes buyers type at checkout. */
final class CouponController extends AdminController
{
    public function index(): void
    {
        $this->view('admin/coupons/index', ['title' => 'Coupons', 'coupons' => Coupon::withUses(), 'plans' => Plan::all('name ASC'), 'currency' => PaystackClient::currency()]);
    }

    public function store(): void
    {
        [$data, $err] = CouponRules::parse(
            Request::str('code', 40), Request::str('kind', 8), (string) Request::post('value', ''),
            (int) Request::post('plan_id', 0) ?: null, (string) Request::post('max_uses', ''), Request::str('expires', 10), Request::str('note', 190)
        );
        if ($data === null) {
            flash('danger', (string) $err);
            $this->back('admin/coupons', ['code' => Request::str('code', 40), 'value' => (string) Request::post('value', '')]);
        }
        [$ref, $refErr] = ReferralRules::parse(Request::str('referrer_name', 120), Request::str('referrer_email', 190), (string) Request::post('commission_percent', ''));
        if ($ref === null) {
            flash('danger', (string) $refErr);
            $this->back('admin/coupons', ['code' => $data['code'], 'value' => (string) Request::post('value', ''), 'referrer_name' => Request::str('referrer_name', 120), 'referrer_email' => Request::str('referrer_email', 190), 'commission_percent' => (string) Request::post('commission_percent', '')]);
        }
        $data += $ref;
        if (Coupon::byCode($data['code'])) {
            flash('danger', 'A coupon with that code already exists.');
            $this->back('admin/coupons', ['code' => $data['code']]);
        }
        $id = Coupon::insert($data);
        StaffLog::log($this->staff(), 'coupon.create', 'coupon', $id, $data['code']);
        flash('success', t('Coupon :code created.', ['code' => $data['code']]));
        redirect('admin/coupons');
    }

    public function toggle(int $id): void
    {
        $c = Coupon::find($id) ?? $this->abort(404, 'Coupon not found.');
        Coupon::update($id, ['is_active' => (int) $c['is_active'] === 1 ? 0 : 1]);
        redirect('admin/coupons');
    }

    public function destroy(int $id): void
    {
        $c = Coupon::find($id) ?? $this->abort(404, 'Coupon not found.');
        if (Coupon::paidUses($id) > 0 || (int) Database::conn()->value('SELECT COUNT(*) FROM payments WHERE coupon_id = ?', [$id]) > 0) {
            flash('danger', 'This coupon has been used, so it is kept for your records. Disable it instead.');
            redirect('admin/coupons');
        }
        Coupon::delete($id);
        StaffLog::log($this->staff(), 'coupon.delete', 'coupon', $id, $c['code']);
        flash('success', 'Coupon deleted.');
        redirect('admin/coupons');
    }
}
