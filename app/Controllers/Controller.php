<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;

abstract class Controller
{
    /** Renders inside the staff/app shell unless a layout is named. */
    protected function view(string $template, array $data = [], string $layout = 'layout/app'): void
    {
        View::render($template, $data, $layout);
    }

    /**
     * Renders inside the public shell, with the data the footer and nav need.
     * The footer lists are read from configuration tables only, so a guest page
     * never touches applicant, business or user data.
     */
    protected function publicView(string $template, array $data = []): void
    {
        $data['navPath']       = $data['navPath'] ?? ($this->currentPath());
        $data['footerTypes']   = Database::select(
            'SELECT code, name FROM permit_types WHERE is_active = 1 ORDER BY permit_type_id'
        );
        $data['footerOffices'] = Database::select(
            'SELECT code, name FROM offices ORDER BY office_id'
        );
        View::render($template, $data, 'layout/public');
    }

    /** Request path with the base path stripped, for nav highlighting. */
    protected function currentPath(): string
    {
        return Request::capture()->path;
    }

    /** @param array<string,string> $errors */
    protected function fail(array $errors, array $input, string $back): void
    {
        Session::flashInput($input, $errors);
        Session::flash('error', 'Please correct the highlighted fields.');
        redirect($back);
    }

    /**
     * An applicant may only touch their own records. Staff reach applications
     * through their office queue instead, never by guessing an id.
     */
    protected function assertOwnedByApplicant(array $application): void
    {
        if (Auth::is('APPLICANT')) {
            $mine = Auth::applicantId();
            // A signed-in applicant without a profile owns nothing yet; without
            // this guard (int) null would compare equal to applicant_id 0.
            if ($mine === null || (int) $application['applicant_id'] !== $mine) {
                throw new HttpException(404);
            }
            return;
        }
        if (!Auth::is('RECEIVING', 'EVALUATOR', 'INSPECTOR', 'CASHIER', 'APPROVER', 'ADMIN')) {
            throw new HttpException(403);
        }
    }

    /**
     * Staff may only act on an application their office is currently holding.
     *
     * Workflow::transition() checks the acting *role* against its transition
     * table, but it has no concept of which office is holding the file.
     * Without this, any cashier could assess an application still sitting
     * with the Fire Bureau, and any evaluator could endorse another office's
     * work — the queue would scope what they can *see*, but not what they can
     * *do* by typing an id into the URL.
     *
     * Two roles are deliberately exempt. Approving officers sign applications
     * city-wide: a PAID application waits at whichever office prepares that
     * permit type (BPLO, OBO, CHO or CPDO), never at the approver's own.
     * Administrators can act anywhere by definition.
     */
    protected function assertOfficeMayAct(array $application): void
    {
        if (Auth::is('ADMIN', 'APPROVER')) {
            return;
        }
        $mine    = Auth::officeId();
        $holding = $application['current_office_id'] ?? null;

        if ($mine === null) {
            throw new HttpException(403, 'Your account is not assigned to an office.');
        }
        if ($holding === null || (int) $holding !== $mine) {
            throw new HttpException(403, 'This application is not with your office.');
        }
    }

    /**
     * Filing requires a complete applicant profile, because `applicants` has
     * NOT NULL columns that registration alone cannot collect. Returns the
     * applicant id, or redirects to the profile form.
     */
    protected function requireApplicantProfile(): int
    {
        $id = Auth::applicantId();
        if ($id === null) {
            Session::put('intended', $_SERVER['REQUEST_URI'] ?? null);
            Session::flash('error', 'Please complete your applicant profile before filing an application.');
            redirect('/my/profile');
        }
        return $id;
    }
}
