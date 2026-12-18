<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Request;
use App\Models\ActivityLog;
use App\Models\Release;
use App\Services\Auth;
use App\Services\Crypto;
use App\Services\ReleaseRules;

/** HOSTED EDITION ONLY. Upload the self-hosted package that buyers download. */
final class ReleaseController extends Controller
{
    public function index(): void
    {
        $this->view('admin/releases/index', [
            'title' => 'Releases', 'releases' => Release::all_(),
            'maxUpload' => ini_get('upload_max_filesize') . ' (post_max_size ' . ini_get('post_max_size') . ')',
        ]);
    }

    public function store(): void
    {
        $version = Request::str('version', 30);
        $notes = Request::str('notes', 500);
        if (!ReleaseRules::validVersion($version)) {
            flash('danger', 'Version must look like 1.2.0.');
            $this->back('admin/releases', ['version' => $version, 'notes' => $notes]);
        }
        if (Release::firstWhere(['version' => $version])) {
            flash('danger', 'Version ' . $version . ' is already uploaded.');
            $this->back('admin/releases', ['version' => $version, 'notes' => $notes]);
        }
        $f = $_FILES['package'] ?? null;
        if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
            $big = is_array($f) && in_array($f['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
            flash('danger', $big ? 'The file is larger than this server accepts (' . ini_get('upload_max_filesize') . '). Raise upload_max_filesize and post_max_size in php.ini.' : 'Choose the zip file to upload.');
            $this->back('admin/releases', ['version' => $version, 'notes' => $notes]);
        }
        $size = (int) $f['size'];
        if ($size < 1000 || $size > ReleaseRules::MAX_BYTES) {
            flash('danger', 'The file size is not right for a Temail package.');
            $this->back('admin/releases', ['version' => $version, 'notes' => $notes]);
        }
        $zip = new \ZipArchive();
        if ($zip->open((string) $f['tmp_name']) !== true) {
            flash('danger', 'That file is not a readable zip.');
            $this->back('admin/releases', ['version' => $version, 'notes' => $notes]);
        }
        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entries[] = (string) $zip->getNameIndex($i);
        }
        $zip->close();
        $err = ReleaseRules::entriesError($entries);
        if ($err !== null) {
            flash('danger', $err);
            $this->back('admin/releases', ['version' => $version, 'notes' => $notes]);
        }
        $dir = Release::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            flash('danger', 'Cannot create storage/releases. Check folder permissions.');
            redirect('admin/releases');
        }
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
        $name = bin2hex(random_bytes(16)) . '.zip';
        if (!move_uploaded_file((string) $f['tmp_name'], $dir . '/' . $name)) {
            flash('danger', 'Could not save the file. Check permissions on storage/releases.');
            redirect('admin/releases');
        }
        $id = Release::insert([
            'version' => $version, 'notes' => $notes !== '' ? $notes : null, 'file_name' => $name, 'size_bytes' => $size,
            'sha256' => hash_file('sha256', $dir . '/' . $name), 'is_current' => 0, 'uploaded_by' => (int) Auth::user()['id'],
        ]);
        if (!Release::current() || Request::post('make_current')) {
            Release::makeCurrent($id);
        }
        ActivityLog::log((int) Auth::user()['id'], 'release.upload', 'release', $id, $version);
        flash('success', 'Version ' . $version . ' uploaded.' . (Release::current()['id'] == $id ? ' Buyers get this version now.' : ''));
        redirect('admin/releases');
    }

    public function current(int $id): void
    {
        $r = Release::find($id) ?? $this->abort(404, 'Release not found.');
        Release::makeCurrent($id);
        flash('success', 'Buyers now download version ' . $r['version'] . '.');
        redirect('admin/releases');
    }

    public function link(): void
    {
        $r = Release::current();
        if (!$r) {
            flash('danger', 'Upload a release first.');
            redirect('admin/releases');
        }
        $url = site_base() . '/download/' . ReleaseRules::makeLink((int) $r['id'], time(), Crypto::signingKey());
        $this->back('admin/releases', ['dl_link' => $url]);
    }

    public function destroy(int $id): void
    {
        $r = Release::find($id) ?? $this->abort(404, 'Release not found.');
        if ((int) $r['is_current'] === 1) {
            flash('danger', 'This is the version buyers download. Make another version current first.');
            redirect('admin/releases');
        }
        $p = Release::path($r);
        if ($p !== null && is_file($p)) {
            @unlink($p);
        }
        Release::delete($id);
        ActivityLog::log((int) Auth::user()['id'], 'release.delete', 'release', $id, $r['version']);
        flash('success', 'Version ' . $r['version'] . ' deleted.');
        redirect('admin/releases');
    }
}
