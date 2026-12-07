<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Models\PermitTypeRepo;
use App\Services\Assessment;

/**
 * The public catalogue: what each permit requires, which offices review it,
 * what it costs, and an estimator. All of it readable without an account.
 *
 * Every query here reads configuration tables only. No page in this
 * controller touches applicants, businesses, users or applications.
 */
final class CatalogController extends Controller
{
    /** Upper bounds on calculator inputs, so a crafted query cannot run away. */
    private const MAX_MONEY  = 1000000000000.0; // 1e12
    private const MAX_WORKERS = 100000;
    private const MAX_AREA    = 1000000.0;

    public function index(Request $request): void
    {
        $this->publicView('permits/index', [
            'title' => 'Permits and requirements',
            'types' => PermitTypeRepo::catalog(),
        ]);
    }

    public function show(Request $request, array $params): void
    {
        $code = (string) ($params['code'] ?? '');
        if (!preg_match('/^[A-Za-z]{2,24}$/', $code)) {
            throw new HttpException(404, 'No such permit type.');
        }
        $type = PermitTypeRepo::findByCode($code);
        if ($type === null || (int) $type['is_active'] !== 1) {
            throw new HttpException(404, 'No such permit type.');
        }
        $id = (int) $type['permit_type_id'];

        $this->publicView('permits/show', [
            'title'        => $type['name'],
            'type'         => $type,
            'requirements' => PermitTypeRepo::requirements($id),
            'routes'       => PermitTypeRepo::routes($id),
            'fees'         => PermitTypeRepo::fees($id),
        ]);
    }

    public function fees(Request $request): void
    {
        $this->publicView('fees/index', [
            'title'    => 'Schedule of fees',
            'types'    => PermitTypeRepo::catalog(),
            'fees'     => Database::select(
                'SELECT f.*, pt.code AS permit_code, o.code AS office_code
                   FROM fee_schedule f
                   JOIN permit_types pt ON pt.permit_type_id = f.permit_type_id
              LEFT JOIN offices o ON o.office_id = f.collecting_office_id
                  ORDER BY f.permit_type_id, f.sort_order, f.fee_id'
            ),
            'brackets' => Database::select(
                'SELECT * FROM gross_receipts_brackets ORDER BY min_gross'
            ),
        ]);
    }

    /**
     * Fee estimator. Reuses App\Services\Assessment::compute() — the same
     * read-only function the applicant portal and the cashier use, so the
     * estimate cannot drift from the real assessment.
     */
    public function calculator(Request $request): void
    {
        $types  = PermitTypeRepo::catalog();
        $typeId = $request->int('permit_type_id', 0);
        $type   = null;
        foreach ($types as $t) {
            if ((int) $t['permit_type_id'] === $typeId) {
                $type = $t;
                break;
            }
        }

        $errors = [];
        $result = null;
        $inputs = [
            'basis'      => $request->input('basis', 'gross') === 'capital' ? 'capital' : 'gross',
            'amount'     => $request->input('amount', ''),
            'workers'    => $request->input('workers', ''),
            'floor_area' => $request->input('floor_area', ''),
        ];

        if ($type !== null && $request->has('permit_type_id')) {
            $amount = $this->number($inputs['amount'], self::MAX_MONEY, $errors, 'amount', 'Declared amount');
            $workers = (int) $this->number($inputs['workers'] === '' ? '1' : $inputs['workers'],
                (float) self::MAX_WORKERS, $errors, 'workers', 'Number of workers');
            $area = $this->number($inputs['floor_area'] === '' ? '0' : $inputs['floor_area'],
                self::MAX_AREA, $errors, 'floor_area', 'Floor area');

            if ($errors === []) {
                $result = Assessment::compute((int) $type['permit_type_id'], [
                    'gross'      => $inputs['basis'] === 'gross' ? $amount : null,
                    'capital'    => $inputs['basis'] === 'capital' ? $amount : null,
                    'workers'    => max(1, $workers),
                    'floor_area' => $area,
                ]);
            }
        }

        $this->publicView('fees/calculator', [
            'title'   => 'Fee calculator',
            'types'   => $types,
            'type'    => $type,
            'inputs'  => $inputs,
            'errors'  => $errors,
            'result'  => $result,
        ]);
    }

    /** Strict numeric parse with an upper bound; collects a message on failure. */
    private function number(?string $raw, float $max, array &$errors, string $key, string $label): float
    {
        $raw = str_replace([',', ' '], '', (string) $raw);
        if ($raw === '') {
            return 0.0;
        }
        if (!is_numeric($raw)) {
            $errors[$key] = $label . ' must be a number.';
            return 0.0;
        }
        $value = (float) $raw;
        if ($value < 0) {
            $errors[$key] = $label . ' cannot be negative.';
            return 0.0;
        }
        if ($value > $max) {
            $errors[$key] = $label . ' is larger than this calculator accepts.';
            return 0.0;
        }
        return $value;
    }
}
