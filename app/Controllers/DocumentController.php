<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Config;
use App\Core\HttpException;
use App\Core\Request;
use App\Models\DocumentRepo;

/**
 * Uploads live in storage/ outside the web root, so the only way to read one
 * is through this gate: the applicant who owns it, or staff.
 */
final class DocumentController extends Controller
{
    public function show(Request $request, array $params): void
    {
        $document = DocumentRepo::find((int) $params['id']);
        if ($document === null) {
            throw new HttpException(404);
        }
        if (Auth::is('APPLICANT') && (int) $document['applicant_id'] !== (int) Auth::applicantId()) {
            throw new HttpException(404);
        }

        $base = realpath((string) Config::get('paths.uploads'));
        $path = realpath($base . '/' . $document['stored_name']);
        if ($base === false || $path === false || strpos($path, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
            throw new HttpException(404, 'The stored file is missing.');
        }

        // Generated demo rows point at files that were never written; say so
        // plainly rather than serving a zero-byte download.
        header('Content-Type: ' . $document['mime_type']);
        header('Content-Length: ' . (string) filesize($path));
        header('Content-Disposition: inline; filename="' . addslashes((string) $document['original_name']) . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: default-src \'none\'; sandbox');
        readfile($path);
        exit;
    }
}
