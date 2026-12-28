<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Services\EmailBlocks;

/** JSON helpers for the visual email builder in the editor. The HTML is always made here, never in the browser. */
final class BuilderController extends Controller
{
    /** blocks (JSON) + theme (JSON) in: the finished email HTML, the clickable preview for the builder, and the cleaned blocks. */
    public function render(): void
    {
        $blocks = json_decode((string) Request::post('blocks', ''), true);
        $theme = json_decode((string) Request::post('theme', ''), true);
        [$clean, $t, $err] = EmailBlocks::clean($blocks, $theme);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if ($err !== null) {
            echo json_encode(['ok' => false, 'message' => t($err)]);
            return;
        }
        echo json_encode(['ok' => true, 'html' => EmailBlocks::render($clean, $t), 'preview' => EmailBlocks::render($clean, $t, true), 'blocks' => $clean], JSON_UNESCAPED_UNICODE);
    }

    /** html in, blocks out. Empty HTML gives a starter design; HTML not made by the builder is reported as "foreign". */
    public function import(): void
    {
        $html = (string) Request::post('html', '');
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (trim($html) === '') {
            echo json_encode(['ok' => true, 'blocks' => EmailBlocks::starter(), 'theme' => EmailBlocks::DEFAULT_THEME]);
            return;
        }
        $found = EmailBlocks::extract($html);
        if ($found === null) {
            echo json_encode(['ok' => false, 'foreign' => true]);
            return;
        }
        echo json_encode(['ok' => true, 'blocks' => $found[0], 'theme' => $found[1]], JSON_UNESCAPED_UNICODE);
    }
}
