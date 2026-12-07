<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Models\PermitRepo;

/**
 * Creates the permits_issued row when an application is released.
 *
 * Formats match the 85,904 permits already in the table, so new rows are
 * indistinguishable in shape from the historical ones:
 *   permit_no         BP-2026-0000123   (code, year, 7 digits)
 *   verification_code 5BF8C9DEEA30      (12 uppercase hex)
 *
 * Call inside the caller's transaction. Database::transaction() is
 * re-entrant, so this and the Workflow transition commit together.
 */
final class PermitIssuer
{
    /** Permit types whose validity runs with the calendar year. */
    private const CALENDAR_YEAR = ['BP', 'SAN', 'OCC'];

    public static function issue(int $applicationId): array
    {
        return Database::transaction(static function () use ($applicationId) {
            $existing = PermitRepo::findByApplication($applicationId);
            if ($existing !== null) {
                return $existing; // uq_permit_app: already released
            }

            $app = Database::first(
                'SELECT a.application_id, a.application_year, t.code, t.validity_months
                   FROM applications a
                   JOIN permit_types t ON t.permit_type_id = a.permit_type_id
                  WHERE a.application_id = :id',
                ['id' => $applicationId]
            );
            if ($app === null) {
                throw new \RuntimeException('Application not found: ' . $applicationId);
            }

            $code     = (string) $app['code'];
            $year     = (int) $app['application_year'];
            $months   = (int) $app['validity_months'];
            $today    = new \DateTimeImmutable('today');

            // Annual permits run with the calendar year of the application;
            // the rest run from the day they are issued.
            if (in_array($code, self::CALENDAR_YEAR, true)) {
                $janFirst  = new \DateTimeImmutable($year . '-01-01');
                $validFrom = $janFirst > $today ? $janFirst : $today;
            } else {
                $validFrom = $today;
            }
            $validUntil = $validFrom->modify('+' . $months . ' months')->modify('-1 day');

            // Both columns are UNIQUE; retry rather than 500 on a collision.
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $permitNo = PermitRepo::nextPermitNo($code, (int) $today->format('Y'));
                $verify   = strtoupper(bin2hex(random_bytes(6)));
                try {
                    PermitRepo::create([
                        'app'    => $applicationId,
                        'no'     => $permitNo,
                        'code'   => $verify,
                        'issued' => $today->format('Y-m-d'),
                        'from'   => $validFrom->format('Y-m-d'),
                        'until'  => $validUntil->format('Y-m-d'),
                        'by'     => Auth::user()['user_id'] ?? null,
                    ]);
                    return PermitRepo::findByApplication($applicationId);
                } catch (\PDOException $e) {
                    if ($e->getCode() !== '23000' || $attempt === 4) {
                        throw $e;
                    }
                }
            }
            throw new \RuntimeException('Could not allocate a permit number.');
        });
    }
}
