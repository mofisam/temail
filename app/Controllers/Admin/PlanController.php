<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\AdminController;
use App\Core\Request;
use App\Models\StaffLog;
use App\Models\Plan;
use App\Models\PlanTerm;
use App\Services\PlanTerms;
use App\Services\Auth;

final class PlanController extends AdminController
{
    public function index(): void
    {
        $plans = Plan::all('price ASC, id ASC');
        $this->view('admin/plans/index', [
            'title' => 'Plans',
            'plans' => $plans,
            'terms' => PlanTerm::forPlans(array_map(static fn($p) => (int) $p['id'], $plans)),
        ]);
    }

    public function store(): void
    {
        [$data, $error, $terms] = $this->collect();
        if ($error !== null) {
            flash('danger', $error);
            $this->back('admin/plans', []);
        }
        $id = Plan::insert($data);
        PlanTerm::replace($id, $terms);
        StaffLog::log($this->staff(), 'plan.create', 'plan', $id, $data['name']);
        flash('success', 'Plan created.');
        redirect('admin/plans');
    }

    public function update(int $id): void
    {
        if (!Plan::find($id)) {
            $this->abort(404, 'Plan not found.');
        }
        [$data, $error, $terms] = $this->collect();
        if ($error !== null) {
            flash('danger', $error);
            redirect('admin/plans');
        }
        Plan::update($id, $data);
        PlanTerm::replace($id, $terms);
        StaffLog::log($this->staff(), 'plan.update', 'plan', $id, $data['name']);
        flash('success', 'Plan updated. Existing tokens keep working with the new limits. New prices apply to new purchases only.');
        redirect('admin/plans');
    }

    public function toggle(int $id): void
    {
        $p = Plan::find($id);
        if (!$p) {
            $this->abort(404, 'Plan not found.');
        }
        Plan::update($id, ['is_active' => (int) $p['is_active'] === 1 ? 0 : 1]);
        flash('success', (int) $p['is_active'] === 1 ? 'Plan disabled. Tokens already issued are not affected.' : 'Plan enabled. Tokens already issued are not affected.');
        redirect('admin/plans');
    }

    /** @return array{0:?array,1:?string,2:array} plan fields, error, extra lengths */
    private function collect(): array
    {
        $name = Request::str('name', 80);
        $ints = [];
        foreach (['max_contacts', 'max_emails_month', 'max_smtp_accounts', 'max_team_members'] as $f) {
            $v = filter_var(Request::post($f), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000000]]);
            if ($v === false) {
                return [null, 'Limits must be whole numbers (0 or more).', []];
            }
            $ints[$f] = $v;
        }
        $price = filter_var(Request::post('price'), FILTER_VALIDATE_FLOAT);
        if ($name === '') {
            return [null, 'Plan name is required.', []];
        }
        if ($price === false || $price < 0) {
            return [null, 'Price must be a number (0 or more).', []];
        }
        $durationRaw = Request::str('duration_days', 6);
        $duration = null; // blank = lifetime
        if ($durationRaw !== '') {
            $duration = filter_var($durationRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 36500]]);
            if ($duration === false) {
                return [null, 'Duration must be a number of days, or blank for lifetime.', []];
            }
        }
        [$terms, $termError] = PlanTerms::parseInput((array) ($_POST['term_days'] ?? []), (array) ($_POST['term_price'] ?? []), $duration);
        if ($termError !== null) {
            return [null, $termError, []];
        }
        return [$ints + ['allow_selfhost' => Request::post('allow_selfhost') ? 1 : 0, 'name' => $name, 'price' => number_format((float) $price, 2, '.', ''), 'duration_days' => $duration], null, $terms];
    }
}
