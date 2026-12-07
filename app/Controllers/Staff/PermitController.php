<?php
declare(strict_types=1);

namespace App\Controllers\Staff;

use App\Controllers\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Models\ApplicationRepo;
use App\Services\PermitIssuer;
use App\Services\Workflow;

/** Approval and release — the last two steps before a permit exists. */
final class PermitController extends Controller
{
    public function approve(Request $request, array $params): void
    {
        $id  = (int) $params['id'];
        $app = ApplicationRepo::find($id);
        if ($app === null) {
            throw new HttpException(404, 'Application not found.');
        }

        $this->assertOfficeMayAct($app);

        Workflow::transition($id, 'APPROVE', [
            'remarks' => trim((string) $request->input('remarks', '')),
        ]);

        Session::flash('success', $app['reference_no'] . ' approved. It can now be released.');
        redirect('/queue/' . $id);
    }

    /**
     * Issue the permit and release the application, in one transaction so an
     * application can never be RELEASED without its permits_issued row.
     */
    public function release(Request $request, array $params): void
    {
        $id  = (int) $params['id'];
        $app = ApplicationRepo::find($id);
        if ($app === null) {
            throw new HttpException(404, 'Application not found.');
        }

        $this->assertOfficeMayAct($app);

        $remarks = trim((string) $request->input('remarks', ''));
        $permit  = Database::transaction(static function () use ($id, $remarks) {
            $permit = PermitIssuer::issue($id);
            Workflow::transition($id, 'RELEASE', [
                'remarks' => trim('Permit ' . $permit['permit_no'] . ' released. ' . $remarks),
            ]);
            return $permit;
        });

        Session::flash('success', 'Released. Permit ' . $permit['permit_no']
            . ' issued, verification code ' . $permit['verification_code'] . '.');
        redirect('/queue/' . $id);
    }
}
