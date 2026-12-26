<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Models\ActivityLog;
use App\Models\ContactGroup;
use App\Models\Segment;
use App\Services\Account;
use App\Services\Auth;
use App\Services\CampaignService;
use App\Services\SegmentRules;

/** Saved audiences: conditions that narrow the groups chosen for a campaign. */
final class SegmentController extends Controller
{
    public function index(): void
    {
        $aid = Account::id();
        $groups = ContactGroup::withCounts($aid);
        $names = array_column($groups, 'name', 'id');
        $this->view('segments/index', [
            'title'    => 'Segments',
            'segments' => Segment::forAccount($aid),
            'names'    => array_map('strval', $names),
            'used'     => $this->usage($aid),
        ]);
    }

    public function create(): void
    {
        $this->form(null);
    }

    public function edit(int $id): void
    {
        $this->form($this->owned($id));
    }

    public function store(): void
    {
        $aid = Account::id();
        [$data, $error] = $this->collect($aid);
        if ($error !== null) {
            $this->failTo($error, 'segments/create');
        }
        unset($data['conditions_array']);
        try {
            $id = Segment::insert($data + ['user_id' => $aid]);
        } catch (\mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) {
                $this->failTo('You already have a segment with that name.', 'segments/create');
            }
            throw $e;
        }
        ActivityLog::log((int) Auth::user()['id'], 'segment.create', 'segment', $id, $data['name']);
        flash('success', 'Segment saved.');
        redirect('segments');
    }

    public function update(int $id): void
    {
        $this->owned($id);
        $aid = Account::id();
        [$data, $error] = $this->collect($aid);
        if ($error !== null) {
            $this->failTo($error, 'segments/' . $id . '/edit');
        }
        unset($data['conditions_array']);
        try {
            Segment::update($id, $data);
        } catch (\mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) {
                $this->failTo('You already have a segment with that name.', 'segments/' . $id . '/edit');
            }
            throw $e;
        }
        flash('success', 'Segment saved.');
        redirect('segments');
    }

    public function destroy(int $id): void
    {
        $s = $this->owned($id);
        // Campaigns that already used it keep running with their frozen recipient list; drafts fall back to the whole groups.
        Segment::delete($id);
        ActivityLog::log((int) Auth::user()['id'], 'segment.delete', 'segment', $id, $s['name']);
        flash('success', 'Segment deleted.');
        redirect('segments');
    }

    /** POST /segments/preview: how many people the posted conditions would match inside the chosen groups (JSON). */
    public function preview(): void
    {
        $aid = Account::id();
        [$data, $error] = $this->collect($aid, false);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if ($error !== null) {
            echo json_encode(['ok' => false, 'message' => t($error)]);
            return;
        }
        $groupIds = array_map(static fn($g) => (int) $g['id'], ContactGroup::withCounts($aid));
        $n = CampaignService::audienceCount($aid, $groupIds, ['conditions' => $data['conditions_array'], 'match_type' => $data['match_type']]);
        echo json_encode(['ok' => true, 'count' => $n, 'message' => t(':n contact(s) match across all your groups.', ['n' => number_format($n)])]);
    }

    private function owned(int $id): array
    {
        $s = Segment::owned($id, Account::id());
        if ($s === null) {
            abort(404, 'Segment not found.');
        }
        return $s;
    }

    private function failTo(string $error, string $to): never
    {
        flash('danger', $error);
        Session::flashNext('old', $_POST);
        redirect($to);
    }

    private function form(?array $s): void
    {
        $aid = Account::id();
        $old = (array) Session::flashed('old', []);
        $this->view('segments/form', [
            'title'  => $s ? 'Edit segment' : 'New segment',
            's'      => $s,
            'groups' => ContactGroup::withCounts($aid),
            'old'    => $old,
        ]);
    }

    /** @return array<int,int> segment id => number of unsent campaigns using it */
    private function usage(int $aid): array
    {
        $out = [];
        foreach (\App\Core\Database::conn()->all("SELECT segment_id, COUNT(*) AS n FROM campaigns WHERE user_id = ? AND segment_id IS NOT NULL AND status IN ('draft','scheduled') GROUP BY segment_id", [$aid]) as $r) {
            $out[(int) $r['segment_id']] = (int) $r['n'];
        }
        return $out;
    }

    /** @return array{0:?array,1:?string} */
    private function collect(int $aid, bool $needName = true): array
    {
        $name = Request::str('name', 100);
        if ($needName && $name === '') {
            return [null, 'Give the segment a name.'];
        }
        $match = Request::str('match_type', 3) === 'any' ? 'any' : 'all';
        $owned = array_map(static fn($g) => (int) $g['id'], ContactGroup::withCounts($aid));
        [$conds, $error] = SegmentRules::clean($_POST['cond'] ?? [], $owned);
        if ($error !== null) {
            return [null, $error];
        }
        return [[
            'name' => $name, 'match_type' => $match,
            'conditions' => json_encode($conds, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'conditions_array' => $conds,
        ], null];
    }
}
