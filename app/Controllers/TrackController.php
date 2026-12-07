<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Models\ApplicationRepo;
use App\Models\PermitRepo;

/**
 * The two public lookups.
 *
 * Both are deliberately thin. A reference number reveals only the status and
 * the office currently holding the application — never the applicant's name
 * or contact details — and a verification code reveals only that a permit is
 * genuine, for which business, and whether it is still in force.
 */
final class TrackController extends Controller
{
    public function index(Request $request): void
    {
        $reference = strtoupper(trim((string) $request->input('reference', '')));
        $found     = null;
        $timeline  = [];
        $notFound  = false;
        $malformed = false;

        if ($reference !== '') {
            // Shape-check before querying: reference_no is CODE-YYYY-NNNNNN.
            if (!preg_match('/^[A-Z]{2,8}-\d{4}-\d{1,8}$/', $reference)) {
                $malformed = true;
            } else {
                $found = ApplicationRepo::findByReference($reference);
                if ($found === null) {
                    $notFound = true;
                } else {
                    $timeline = ApplicationRepo::timeline((int) $found['application_id'], false);
                }
            }
        }

        $this->publicView('track', [
            'title'     => 'Track an application',
            'reference' => $reference,
            'found'     => $found,
            'timeline'  => $timeline,
            'notFound'  => $notFound,
            'malformed' => $malformed,
        ]);
    }

    public function verify(Request $request): void
    {
        $code      = strtoupper(trim((string) $request->input('code', '')));
        $permit    = null;
        $notFound  = false;
        $malformed = false;

        if ($code !== '') {
            // verification_code is exactly 12 hex characters. Checking the
            // shape first keeps malformed input away from the database.
            if (!preg_match('/^[0-9A-F]{12}$/', $code)) {
                $malformed = true;
            } else {
                $permit = PermitRepo::findByVerificationCode($code);
                $notFound = $permit === null;
            }
        }

        $this->publicView('verify', [
            'title'     => 'Verify a permit',
            'code'      => $code,
            'permit'    => $permit,
            'notFound'  => $notFound,
            'malformed' => $malformed,
        ]);
    }
}
