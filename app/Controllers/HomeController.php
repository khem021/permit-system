<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Models\PermitTypeRepo;
use App\Services\Stats;

/**
 * The public front door. Everything here is readable without an account;
 * only filing an application requires one.
 */
final class HomeController extends Controller
{
    public function index(Request $request): void
    {
        $this->publicView('home', [
            'title' => 'Permits and licensing',
            'types' => PermitTypeRepo::catalog(),
            'stats' => Stats::landing(),
        ]);
    }

    public function about(Request $request): void
    {
        $this->publicView('about', [
            'title'   => 'About this service',
            'types'   => PermitTypeRepo::catalog(),
            'offices' => Database::select(
                'SELECT code, name, is_external FROM offices ORDER BY office_id'
            ),
        ]);
    }
}
