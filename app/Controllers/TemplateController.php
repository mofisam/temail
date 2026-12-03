<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Models\ActivityLog;
use App\Models\Template;
use App\Services\Account;
use App\Services\Auth;
use App\Services\StarterTemplates;

final class TemplateController extends Controller
{
    public function index(): void
    {
        $q = mb_substr(trim((string) Request::query('q', '')), 0, 100);
        $this->view('templates/index', [
            'title'     => 'Templates',
            'templates' => Template::forAccount(Account::id(), $q),
            'q'         => $q,
        ]);
    }

    public function create(): void
    {
        $starters = StarterTemplates::all();
        $key = (string) Request::query('starter', '');
        $old = (array) Session::flashed('old', []);
        $t = null;
        if (isset($starters[$key]) && !$old) {
            $t = ['name' => $starters[$key]['name'], 'subject' => $starters[$key]['subject'], 'html_body' => $starters[$key]['html'], 'text_body' => '', 'category' => ''];
        }
        $this->view('templates/form', [
            'title'    => 'New template',
            't'        => $t,
            'starters' => $starters,
            'chosen'   => $key,
        ]);
    }

    public function edit(int $id): void
    {
        $this->view('templates/form', ['title' => 'Edit template', 't' => $this->owned($id), 'starters' => [], 'chosen' => '']);
    }

    public function store(): void
    {
        [$data, $error] = $this->collect();
        if ($error !== null) {
            flash('danger', $error);
            $this->back('templates/create', $this->keep());
        }
        $id = Template::insert($data + ['user_id' => Account::id()]);
        ActivityLog::log((int) Auth::user()['id'], 'template.create', 'template', $id, $data['name']);
        flash('success', 'Template saved.');
        redirect('templates/' . $id . '/edit');
    }

    public function update(int $id): void
    {
        $this->owned($id);
        [$data, $error] = $this->collect();
        if ($error !== null) {
            flash('danger', $error);
            $this->back('templates/' . $id . '/edit', $this->keep());
        }
        Template::update($id, $data);
        ActivityLog::log((int) Auth::user()['id'], 'template.update', 'template', $id, $data['name']);
        flash('success', 'Template saved.');
        redirect('templates/' . $id . '/edit');
    }

    public function duplicate(int $id): void
    {
        $t = $this->owned($id);
        $new = Template::insert([
            'user_id' => Account::id(), 'name' => mb_substr('Copy of ' . $t['name'], 0, 150), 'subject' => $t['subject'],
            'html_body' => $t['html_body'], 'text_body' => $t['text_body'], 'category' => $t['category'],
        ]);
        flash('success', 'Template duplicated.');
        redirect('templates/' . $new . '/edit');
    }

    /** Campaigns already created from it keep their own copy of the content, so nothing breaks. */
    public function destroy(int $id): void
    {
        $t = $this->owned($id);
        Template::delete($id);
        ActivityLog::log((int) Auth::user()['id'], 'template.delete', 'template', $id, $t['name']);
        flash('success', 'Template deleted. Campaigns created from it are not affected.');
        redirect('templates');
    }

    private function owned(int $id): array
    {
        $t = Template::owned($id, Account::id());
        if (!$t) {
            $this->abort(404, 'Template not found.');
        }
        return $t;
    }

    private function keep(): array
    {
        $k = [];
        foreach (['name', 'category', 'subject', 'html_body', 'text_body'] as $f) {
            $k[$f] = (string) Request::post($f, '');
        }
        return $k;
    }

    /** @return array{0:?array,1:?string} */
    private function collect(): array
    {
        $name = Request::str('name', 150);
        $subject = str_replace(["\r", "\n"], ' ', Request::str('subject', 255));
        $html = (string) Request::post('html_body', '');
        $text = (string) Request::post('text_body', '');
        if ($name === '' || $subject === '') {
            return [null, 'Template name and subject are required.'];
        }
        if (trim($html) === '') {
            return [null, 'The email body cannot be empty.'];
        }
        if (strlen($html) > 1_000_000 || strlen($text) > 500_000) {
            return [null, 'That template is too large (limit about 1 MB).'];
        }
        return [[
            'name'      => $name,
            'subject'   => $subject,
            'html_body' => StarterTemplates::sanitize($html),
            'text_body' => trim($text) !== '' ? $text : null,
            'category'  => Request::str('category', 60) ?: null,
        ], null];
    }
}
