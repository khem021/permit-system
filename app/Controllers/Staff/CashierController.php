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
use App\Models\PaymentRepo;
use App\Services\Assessment;
use App\Services\Workflow;

/**
 * Assessment and payment, the Treasurer's Office half of the workflow.
 *
 * Both actions pair a financial write with a status change, and both run in
 * one transaction so the two cannot come apart: an application is never PAID
 * without a payments row, and never FOR_PAYMENT without its assessment.
 */
final class CashierController extends Controller
{
    private const METHODS = ['cash', 'check', 'online', 'land_bank', 'gcash'];

    /**
     * Compute and store the assessment from the declaration on file, then
     * move the application to FOR_PAYMENT. The arithmetic is
     * Assessment::store(), which is driven entirely by fee_schedule rows.
     */
    public function assess(Request $request, array $params): void
    {
        $id  = (int) $params['id'];
        $app = ApplicationRepo::detail($id);
        if ($app === null) {
            throw new HttpException(404, 'Application not found.');
        }

        $this->assertOfficeMayAct($app);

        // The cashier may correct the declared gross; anything else comes
        // from the business record as filed.
        $declared = $request->input('declared_gross_receipts', '');
        $gross    = $declared !== '' && is_numeric($declared)
            ? (float) $declared
            : ($app['declared_gross_receipts'] !== null ? (float) $app['declared_gross_receipts'] : null);

        if ($gross !== null && ($gross < 0 || $gross > 1000000000000.0)) {
            Session::flash('error', 'The declared gross receipts figure is out of range.');
            redirect('/queue/' . $id);
        }

        $inputs = [
            'gross'      => $gross,
            'capital'    => $app['capitalization'] !== null ? (float) $app['capitalization'] : null,
            'workers'    => max(1, (int) ($app['no_of_workers'] ?? 1)),
            'floor_area' => (float) ($app['floor_area_sqm'] ?? 0),
        ];

        $remarks = trim((string) $request->input('remarks', ''));
        if ($declared !== '' && is_numeric($declared)
            && (float) $declared !== (float) ($app['declared_gross_receipts'] ?? 0)) {
            $remarks = trim($remarks . ' Declared gross adjusted to ' . peso($gross) . ' on assessment.');
        }

        $total = Database::transaction(static function () use ($id, $app, $inputs, $remarks) {
            $total = Assessment::store($id, (int) $app['permit_type_id'], $inputs);
            Workflow::transition($id, 'ASSESS', [
                'remarks' => $remarks !== '' ? $remarks : 'Fees assessed: ' . peso($total) . '.',
            ]);
            return $total;
        });

        Session::flash('success', 'Assessed ' . peso($total) . '. The applicant can now pay.');
        redirect('/queue/' . $id);
    }

    /** Post a payment and issue the official receipt number. */
    public function postPayment(Request $request, array $params): void
    {
        $id  = (int) $params['id'];
        $app = ApplicationRepo::find($id);
        if ($app === null) {
            throw new HttpException(404, 'Application not found.');
        }

        $this->assertOfficeMayAct($app);

        $assessed = (float) $app['assessed_amount'];
        $amount   = (string) $request->input('amount_paid', '');
        $method   = (string) $request->input('method', '');
        $remarks  = trim((string) $request->input('remarks', ''));

        if (!is_numeric($amount) || (float) $amount <= 0) {
            Session::flash('error', 'Enter the amount paid.');
            redirect('/queue/' . $id);
        }
        $amount = round((float) $amount, 2);
        if (!in_array($method, self::METHODS, true)) {
            throw new HttpException(422, 'Choose a valid payment method.');
        }
        // A short payment is allowed only with an explanation on the record.
        if (abs($amount - $assessed) > 0.005 && $remarks === '') {
            Session::flash('error', sprintf(
                'The assessment is %s. To post a different amount, say why in the remarks.',
                peso($assessed)
            ));
            redirect('/queue/' . $id);
        }

        $userId = Auth::user()['user_id'] ?? null;
        $orNo = Database::transaction(static function () use ($id, $amount, $method, $remarks, $userId) {
            // or_number is UNIQUE; retry rather than 500 if two cashiers post
            // at the same instant.
            $orNo = null;
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $candidate = PaymentRepo::nextOrNumber((int) date('Y'));
                try {
                    PaymentRepo::create([
                        'app'    => $id,
                        'or'     => $candidate,
                        'amount' => $amount,
                        'method' => $method,
                        'paid'   => date('Y-m-d H:i:s'),
                        'by'     => $userId,
                    ]);
                    $orNo = $candidate;
                    break;
                } catch (\PDOException $e) {
                    if ($e->getCode() !== '23000' || $attempt === 4) {
                        throw $e;
                    }
                }
            }
            if ($orNo === null) {
                throw new \RuntimeException('Could not allocate an OR number.');
            }

            Workflow::transition($id, 'POST_PAYMENT', [
                'remarks' => trim('Payment posted, OR ' . $orNo . '. ' . $remarks),
            ]);
            return $orNo;
        });

        Session::flash('success', 'Payment posted under ' . $orNo . '.');
        redirect('/queue/' . $id);
    }
}
