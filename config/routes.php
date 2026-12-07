<?php
/**
 * Route table. The third argument lists the roles allowed through; the router
 * enforces it before the controller runs. Routes with no role list are public.
 *
 * Public pages are read-only by construction: they query the configuration
 * tables (permit types, requirements, routes, fees, brackets) and the nightly
 * report rollup, never applicant, business or user records. Filing, paying and
 * acting on an application all sit behind a role list.
 *
 * @var App\Core\Router $router
 */
declare(strict_types=1);

use App\Controllers\Admin\PermitTypeController;
use App\Controllers\Admin\UserController;
use App\Controllers\Applicant\ApplicationController;
use App\Controllers\AuthController;
use App\Controllers\CatalogController;
use App\Controllers\DashboardController;
use App\Controllers\DocumentController;
use App\Controllers\HomeController;
use App\Controllers\RegisterController;
use App\Controllers\Staff\CashierController;
use App\Controllers\Staff\InspectionController;
use App\Controllers\Staff\PermitController;
use App\Controllers\Staff\QueueController;
use App\Controllers\TrackController;

const STAFF     = ['RECEIVING', 'EVALUATOR', 'INSPECTOR', 'CASHIER', 'APPROVER', 'ADMIN'];
const ADMIN     = ['ADMIN'];
const APPLICANT = ['APPLICANT'];

// --- public: anyone may read all of this
$router->get('/', [HomeController::class, 'index']);
$router->get('/about', [HomeController::class, 'about']);

$router->get('/permits', [CatalogController::class, 'index']);
$router->get('/fees', [CatalogController::class, 'fees']);
$router->get('/fees/calculator', [CatalogController::class, 'calculator']);
// after /fees/... so the literal routes win over the {code} placeholder
$router->get('/permits/{code}', [CatalogController::class, 'show']);

$router->get('/track', [TrackController::class, 'index']);
$router->get('/verify', [TrackController::class, 'verify']);

$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/logout', [AuthController::class, 'logout']);
$router->get('/register', [RegisterController::class, 'show']);
$router->post('/register', [RegisterController::class, 'store']);

// --- applicant portal
$router->get('/my/profile', [RegisterController::class, 'showProfile'], APPLICANT);
$router->post('/my/profile', [RegisterController::class, 'storeProfile'], APPLICANT);
$router->get('/my/applications', [ApplicationController::class, 'index'], APPLICANT);
$router->get('/my/applications/new', [ApplicationController::class, 'create'], APPLICANT);
$router->post('/my/applications', [ApplicationController::class, 'store'], APPLICANT);
$router->get('/my/applications/{id}', [ApplicationController::class, 'show'], APPLICANT);
$router->get('/my/applications/{id}/permit', [ApplicationController::class, 'permit'], APPLICANT);
$router->post('/my/applications/{id}/documents', [ApplicationController::class, 'upload'], APPLICANT);
$router->post('/my/applications/{id}/documents/{document}/delete', [ApplicationController::class, 'deleteDocument'], APPLICANT);
$router->post('/my/applications/{id}/submit', [ApplicationController::class, 'submit'], APPLICANT);
$router->post('/my/applications/{id}/cancel', [ApplicationController::class, 'cancel'], APPLICANT);

// --- staff: the office queue. Every status change goes through Workflow,
//     which re-checks the acting role against its own transition table.
$router->get('/queue', [QueueController::class, 'index'], STAFF);
$router->get('/queue/{id}', [QueueController::class, 'show'], STAFF);
$router->post('/queue/{id}/act', [QueueController::class, 'act'], STAFF);
$router->post('/queue/{id}/documents/{document}/review', [QueueController::class, 'review'], STAFF);

$router->post('/queue/{id}/inspection/schedule', [InspectionController::class, 'schedule'], ['INSPECTOR', 'EVALUATOR', 'ADMIN']);
$router->post('/queue/{id}/inspection/{inspection}/record', [InspectionController::class, 'record'], ['INSPECTOR', 'ADMIN']);

$router->post('/queue/{id}/assess', [CashierController::class, 'assess'], ['CASHIER', 'EVALUATOR', 'ADMIN']);
$router->post('/queue/{id}/payment', [CashierController::class, 'postPayment'], ['CASHIER', 'ADMIN']);

$router->post('/queue/{id}/approve', [PermitController::class, 'approve'], ['APPROVER', 'ADMIN']);
$router->post('/queue/{id}/release', [PermitController::class, 'release'], ['RECEIVING', 'APPROVER', 'ADMIN']);

$router->get('/dashboard', [DashboardController::class, 'index'], STAFF);

// --- administration of the permit configuration
$router->get('/admin/permit-types', [PermitTypeController::class, 'index'], ADMIN);
$router->get('/admin/permit-types/{id}', [PermitTypeController::class, 'show'], ADMIN);
$router->post('/admin/permit-types/{id}', [PermitTypeController::class, 'update'], ADMIN);
$router->post('/admin/permit-types/{id}/toggle', [PermitTypeController::class, 'toggle'], ADMIN);
$router->post('/admin/permit-types/{id}/requirements', [PermitTypeController::class, 'addRequirement'], ADMIN);
$router->post('/admin/permit-types/{id}/requirements/{requirement}/delete', [PermitTypeController::class, 'deleteRequirement'], ADMIN);
$router->post('/admin/permit-types/{id}/fees/{fee}', [PermitTypeController::class, 'updateFee'], ADMIN);
$router->get('/admin/users', [UserController::class, 'index'], ADMIN);
$router->post('/admin/users', [UserController::class, 'store'], ADMIN);
$router->post('/admin/users/{id}/toggle', [UserController::class, 'toggle'], ADMIN);

// --- uploaded documents, gated
$router->get('/documents/{id}', [DocumentController::class, 'show'], array_merge(STAFF, APPLICANT));
