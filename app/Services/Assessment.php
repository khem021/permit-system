<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Fee assessment, driven entirely by fee_schedule rows. Adding or repricing a
 * fee is a database change, not a code change.
 *
 * percent_of_subtotal items are charged on everything assessed before them,
 * which is why sort_order matters: the Fire Safety Inspection Fee (10% of all
 * fees charged by the LGU, per the IRR of RA 9514 s.12.0.0.2(A)(6)) sorts last.
 */
final class Assessment
{
    /**
     * @param array{gross?:?float,capital?:?float,workers?:int,floor_area?:?float} $inputs
     * @return array{items:array<int,array{fee_id:int,description:string,amount:float}>,total:float}
     */
    public static function compute(int $permitTypeId, array $inputs): array
    {
        $workers   = max(1, (int) ($inputs['workers'] ?? 1));
        $floorArea = (float) ($inputs['floor_area'] ?? 0);
        $gross     = $inputs['gross'] ?? null;
        $capital   = $inputs['capital'] ?? null;
        $onCapital = $gross === null;
        $taxBase   = (float) ($onCapital ? ($capital ?? 0) : $gross);

        $fees = Database::select(
            'SELECT fee_id, code, name, basis, amount, rate_percent
               FROM fee_schedule WHERE permit_type_id = :pt ORDER BY sort_order, fee_id',
            ['pt' => $permitTypeId]
        );

        $items    = [];
        $subtotal = 0.0;
        foreach ($fees as $fee) {
            $description = $fee['name'];
            switch ($fee['basis']) {
                case 'fixed':
                    $amount = (float) $fee['amount'];
                    break;
                case 'per_worker':
                    $amount = (float) $fee['amount'] * $workers;
                    $description .= sprintf(' (%d worker/s)', $workers);
                    break;
                case 'per_sqm':
                    $amount = (float) $fee['amount'] * $floorArea;
                    $description .= sprintf(' (%.2f sqm)', $floorArea);
                    break;
                case 'gross_receipts_bracket':
                    $amount = self::businessTax($taxBase);
                    $description .= $onCapital ? ' (on capital investment)' : ' (on gross receipts)';
                    break;
                case 'percent_of_subtotal':
                    $amount = $subtotal * ((float) $fee['rate_percent'] / 100);
                    $description .= sprintf(' (%s%% of fees charged)', rtrim(rtrim(number_format((float) $fee['rate_percent'], 2, '.', ''), '0'), '.'));
                    break;
                default:
                    throw new \RuntimeException('Unknown fee basis: ' . $fee['basis']);
            }
            $amount = round($amount, 2);
            $items[] = ['fee_id' => (int) $fee['fee_id'], 'description' => $description, 'amount' => $amount];
            $subtotal += $amount;
        }

        return ['items' => $items, 'total' => round($subtotal, 2)];
    }

    /** Graduated local business tax (RA 7160 s.143 structure). */
    public static function businessTax(float $base): float
    {
        $bracket = Database::first(
            // Native prepares cannot reuse a named placeholder, so the
            // bracket bounds take one parameter each.
            'SELECT min_gross, fixed_tax, excess_rate
               FROM gross_receipts_brackets
              WHERE min_gross <= :low AND (max_gross IS NULL OR :high <= max_gross)
              ORDER BY min_gross DESC LIMIT 1',
            ['low' => $base, 'high' => $base]
        );
        if ($bracket === null) {
            return 0.0;
        }
        $tax = (float) $bracket['fixed_tax'];
        if ((float) $bracket['excess_rate'] > 0) {
            $tax += ($base - (float) $bracket['min_gross']) * ((float) $bracket['excess_rate'] / 100);
        }
        return round($tax, 2);
    }

    /** Writes the assessment, replacing any previous one for the application. */
    public static function store(int $applicationId, int $permitTypeId, array $inputs): float
    {
        $result = self::compute($permitTypeId, $inputs);
        Database::transaction(function () use ($applicationId, $result) {
            Database::run('DELETE FROM assessment_items WHERE application_id = :id', ['id' => $applicationId]);
            foreach ($result['items'] as $item) {
                Database::run(
                    'INSERT INTO assessment_items (application_id, fee_id, description, amount)
                     VALUES (:app, :fee, :desc, :amount)',
                    ['app' => $applicationId, 'fee' => $item['fee_id'],
                     'desc' => $item['description'], 'amount' => $item['amount']]
                );
            }
            Database::run('UPDATE applications SET assessed_amount = :total WHERE application_id = :id',
                ['total' => $result['total'], 'id' => $applicationId]);
        });
        return $result['total'];
    }
}
