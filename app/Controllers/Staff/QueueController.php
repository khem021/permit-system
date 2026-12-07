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
use App\Models\DocumentRepo;
use App\Models\InspectionRepo;
use App\Models\PermitTypeRepo;
use App\Services\Workflow;

/**
 * The office queue and the case file, where staff actually act on an
 * application.
 *
 * Every status change goes through Workflow::transition(), which re-checks
 * the acting role against its own transition table and writes the audit
 * entry. This controller decides nothing about legality; it only collects
 * the remarks and reports the outcome.
 */
final class QueueController extends Controller
{
    public function index(Request $request): void
    {
        $role  = (string) Auth::role();
        $queue = ApplicationRepo::queueFor($role, Auth::officeId(), $request->page(), [
            'permit_type_id' => $request->int('permit_type_id', 0),
            'reference'      => $request->input('reference', ''),
            'own_office'     => $request->has('own_office'),
        ]);

        $this->view('staff/queue', [
            'title'   => 'Queue',
            'queue'   => $queue,
            'types'   => PermitTypeRepo::catalog(),
            'filters' => [
                'permit_type_id' => $request->int('permit_type_id', 0),
                'reference'      => (string) $request->input('reference', ''),
            ],
        ]);
    }

    public function show(Request $request, array $params): void
    {
        $id  = (int) $params['id'];
        $app = ApplicationRepo::detail($id);
        if ($app === null) {
            throw new HttpException(404, 'Application not found.');
        }
        $permitTypeId = (int) $app['permit_type_id'];

        $this->view('staff/application_show', [
            'title'        => $app['reference_no'],
            'app'          => $app,
            'requirements' => PermitTypeRepo::requirements($permitTypeId, $app['application_kind']),
            'routes'       => PermitTypeRepo::routes($permitTypeId),
            'documents'    => $this->documentsByRequirement($id),
            'timeline'     => ApplicationRepo::timeline($id),
            'assessment'   => ApplicationRepo::assessment($id),
            'payment'      => ApplicationRepo::payment($id),
            'permit'       => ApplicationRepo::permit($id),
            'inspections'  => ApplicationRepo::inspections($id),
            'missing'      => DocumentRepo::missingMandatory($id, $permitTypeId, (string) $app['application_kind']),
            'inspectors'   => InspectionRepo::inspectors(Auth::officeId()),
            'actions'      => Workflow::allowedFor((string) $app['status'], Auth::role()),
        ]);
    }

    /**
     * Apply a transition. The action is checked against what Workflow already
     * permits for this status and role before being passed on, so an unknown
     * or out-of-turn value fails with a clear message rather than an
     * exception from deeper down.
     */
    public function act(Request $request, array $params): void
    {
        $id      = (int) $params['id'];
        $action  = strtoupper((string) $request->input('action', ''));
        $remarks = (string) $request->input('remarks', '');

        $app = ApplicationRepo::find($id);
        if ($app === null) {
            throw new HttpException(404, 'Application not found.');
        }

        $this->assertOfficeMayAct($app);

        $allowed = Workflow::allowedFor((string) $app['status'], Auth::role());
        if (!isset($allowed[$action])) {
            Session::flash('error', 'That action is not available on this application right now.');
            redirect('/queue/' . $id);
        }
        if ($allowed[$action]['remarks'] && trim($remarks) === '') {
            Session::flash('error', 'Remarks are required for this action. Say what must be corrected.');
            redirect('/queue/' . $id);
        }

        $to = Workflow::transition($id, $action, ['remarks' => $remarks]);
        Session::flash('success', sprintf(
            '%s — %s is now %s.',
            statusLabel($action),
            $app['reference_no'],
            statusLabel($to)
        ));
        redirect('/queue/' . $id);
    }

    /**
     * Accept or reject one uploaded document. This changes no status: it is
     * the evidence a later RETURN cites.
     */
    public function review(Request $request, array $params): void
    {
        $id         = (int) $params['id'];
        $documentId = (int) $params['document'];
        $decision   = (string) $request->input('review_status', '');
        $remarks    = trim((string) $request->input('remarks', ''));

        if (!in_array($decision, ['accepted', 'rejected'], true)) {
            throw new HttpException(422, 'Choose accept or reject.');
        }
        $this->assertOfficeMayAct(ApplicationRepo::find($id) ?? []);

        $doc = DocumentRepo::find($documentId);
        if ($doc === null || (int) $doc['application_id'] !== $id) {
            throw new HttpException(404, 'Document not found on this application.');
        }
        if ($decision === 'rejected' && $remarks === '') {
            Session::flash('error', 'Say why the document was rejected.');
            redirect('/queue/' . $id);
        }

        Database::run(
            'UPDATE application_documents
                SET review_status = :status, remarks = :remarks,
                    reviewed_by = :by, reviewed_at = NOW()
              WHERE document_id = :id',
            [
                'status'  => $decision,
                'remarks' => $remarks !== '' ? $remarks : null,
                'by'      => Auth::user()['user_id'] ?? null,
                'id'      => $documentId,
            ]
        );

        Session::flash('success', 'Document marked ' . $decision . '.');
        redirect('/queue/' . $id);
    }

    /** @return array<int,array> requirement_id => document row */
    private function documentsByRequirement(int $applicationId): array
    {
        $out = [];
        foreach (ApplicationRepo::documents($applicationId) as $doc) {
            $out[(int) $doc['requirement_id']] = $doc;
        }
        return $out;
    }
}
