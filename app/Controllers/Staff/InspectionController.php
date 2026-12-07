<?php
declare(strict_types=1);

namespace App\Controllers\Staff;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Models\ApplicationRepo;
use App\Models\InspectionRepo;
use App\Services\Calendar;
use App\Services\Workflow;

/**
 * Scheduling and recording inspections. The inspections row and the audit
 * entry are written in one transaction, so the record of a visit and the
 * status it produced can never disagree.
 */
final class InspectionController extends Controller
{
    public function schedule(Request $request, array $params): void
    {
        $id  = (int) $params['id'];
        $app = ApplicationRepo::find($id);
        if ($app === null) {
            throw new HttpException(404, 'Application not found.');
        }

        $this->assertOfficeMayAct($app);

        $officeId = Auth::officeId();
        if ($officeId === null) {
            throw new HttpException(403, 'Your account is not assigned to an office.');
        }

        $date = (string) $request->input('scheduled_on', '');
        $when = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if ($when === false || $when->format('Y-m-d') !== $date) {
            Session::flash('error', 'Choose a valid inspection date.');
            redirect('/queue/' . $id);
        }
        $today = new \DateTimeImmutable('today');
        if ($when < $today || $when > $today->modify('+60 days')) {
            Session::flash('error', 'The inspection date must be within the next 60 days.');
            redirect('/queue/' . $id);
        }
        if (!Calendar::isWorkday($when)) {
            Session::flash('error', 'That date is a weekend or a holiday. Choose a working day.');
            redirect('/queue/' . $id);
        }

        $inspectorId = $request->int('inspector_id', 0) ?: null;
        if ($inspectorId !== null) {
            $valid = false;
            foreach (InspectionRepo::inspectors($officeId) as $i) {
                if ((int) $i['user_id'] === $inspectorId) { $valid = true; break; }
            }
            if (!$valid) {
                throw new HttpException(422, 'That inspector is not available to this office.');
            }
        }

        Database::transaction(static function () use ($id, $officeId, $inspectorId, $date) {
            InspectionRepo::create([
                'app'       => $id,
                'office'    => $officeId,
                'inspector' => $inspectorId,
                'scheduled' => $date,
                'result'    => 'pending',
            ]);
            Workflow::transition($id, 'SCHEDULE_INSPECTION', [
                'remarks' => 'Inspection scheduled for ' . $date . '.',
            ]);
        });

        Session::flash('success', 'Inspection scheduled for ' . shortDate($date) . '.');
        redirect('/queue/' . $id);
    }

    public function record(Request $request, array $params): void
    {
        $id           = (int) $params['id'];
        $inspectionId = (int) $params['inspection'];
        $result       = (string) $request->input('result', '');
        $findings     = trim((string) $request->input('findings', ''));

        if (!in_array($result, ['passed', 'failed', 'reschedule'], true)) {
            throw new HttpException(422, 'Choose an inspection result.');
        }
        $this->assertOfficeMayAct(ApplicationRepo::find($id) ?? []);

        $inspection = InspectionRepo::find($inspectionId);
        if ($inspection === null || (int) $inspection['application_id'] !== $id) {
            throw new HttpException(404, 'Inspection not found on this application.');
        }
        if ($inspection['result'] !== 'pending') {
            Session::flash('error', 'That inspection has already been recorded.');
            redirect('/queue/' . $id);
        }
        if ($result !== 'passed' && $findings === '') {
            Session::flash('error', 'State the findings when an inspection does not pass.');
            redirect('/queue/' . $id);
        }
        if (mb_strlen($findings) > 600) {
            $findings = mb_substr($findings, 0, 600);
        }

        Database::transaction(static function () use ($inspectionId, $id, $result, $findings) {
            InspectionRepo::record($inspectionId, $result, $findings !== '' ? $findings : null);

            // 'reschedule' deliberately moves nothing: the application stays
            // FOR_INSPECTION, which is exactly what that state means, and a
            // new visit is scheduled.
            if ($result === 'passed') {
                Workflow::transition($id, 'ENDORSE', [
                    'remarks' => $findings !== '' ? $findings : 'Inspection passed.',
                ]);
            } elseif ($result === 'failed') {
                Workflow::transition($id, 'RETURN', ['remarks' => $findings]);
            }
        });

        Session::flash('success', 'Inspection recorded as ' . $result . '.');
        redirect('/queue/' . $id);
    }
}
