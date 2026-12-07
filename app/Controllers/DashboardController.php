<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Models\ApplicationRepo;

final class DashboardController extends Controller
{
    public function index(Request $request): void
    {
        $officeId = Auth::officeId();
        $queue    = $officeId !== null ? ApplicationRepo::forOffice($officeId, $request->page()) : null;

        $this->view('dashboard', [
            'title'    => 'Dashboard',
            'counts'   => ApplicationRepo::statusCounts($officeId),
            'queue'    => $queue,
            'overall'  => ApplicationRepo::statusCounts(),
            'workload' => Database::select(
                "SELECT o.code, o.name, COUNT(*) AS pending
                   FROM applications a JOIN offices o ON o.office_id = a.current_office_id
                  WHERE a.status NOT IN ('DRAFT','RELEASED','DENIED','CANCELLED','EXPIRED')
                  GROUP BY o.code, o.name ORDER BY pending DESC"
            ),
            'recent'   => Database::select(
                "SELECT period_ym, SUM(application_count) AS filings,
                        SUM(collected_total) AS collected
                   FROM report_monthly_summary
                  GROUP BY period_ym ORDER BY period_ym DESC LIMIT 6"
            ),
        ]);
    }
}
