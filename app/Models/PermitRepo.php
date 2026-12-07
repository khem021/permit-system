<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Issued permits. `permits_issued` carries uq_permit_app, so an application
 * can only ever have one permit — a double release fails loudly instead of
 * silently issuing twice.
 */
final class PermitRepo
{
    public static function findByApplication(int $applicationId): ?array
    {
        return Database::first(
            'SELECT * FROM permits_issued WHERE application_id = :id',
            ['id' => $applicationId]
        );
    }

    /** The public verifier's only query. Shows nothing personal. */
    public static function findByVerificationCode(string $code): ?array
    {
        return Database::first(
            'SELECT p.permit_no, p.issued_on, p.valid_from, p.valid_until, p.is_revoked,
                    t.name AS permit_name, t.code AS permit_code, b.trade_name,
                    g.city_municipality, g.province
               FROM permits_issued p
               JOIN applications a ON a.application_id = p.application_id
               JOIN permit_types t ON t.permit_type_id = a.permit_type_id
          LEFT JOIN businesses b ON b.business_id = a.business_id
          LEFT JOIN psgc_barangays g ON g.psgc_brgy_code = b.psgc_brgy_code
              WHERE p.verification_code = :code',
            ['code' => strtoupper($code)]
        );
    }

    /** The permit as printed: joins in who it was issued to. */
    public static function sheetFor(int $applicationId): ?array
    {
        return Database::first(
            'SELECT p.*, a.reference_no, a.application_kind,
                    t.name AS permit_name, t.code AS permit_code, t.legal_basis,
                    b.trade_name, b.street_address AS business_street,
                    bg.barangay AS business_barangay, bg.city_municipality AS business_city,
                    CONCAT_WS(" ", ap.first_name, ap.middle_name, ap.last_name, ap.suffix) AS holder_name,
                    ag.barangay AS holder_barangay, ag.city_municipality AS holder_city
               FROM permits_issued p
               JOIN applications a ON a.application_id = p.application_id
               JOIN permit_types t ON t.permit_type_id = a.permit_type_id
               JOIN applicants ap ON ap.applicant_id = a.applicant_id
          LEFT JOIN psgc_barangays ag ON ag.psgc_brgy_code = ap.psgc_brgy_code
          LEFT JOIN businesses b ON b.business_id = a.business_id
          LEFT JOIN psgc_barangays bg ON bg.psgc_brgy_code = b.psgc_brgy_code
              WHERE p.application_id = :id',
            ['id' => $applicationId]
        );
    }

    /** Next sequence for a permit code and year: BP-2026-0000123. */
    public static function nextPermitNo(string $permitCode, int $year): string
    {
        $prefix = $permitCode . '-' . $year . '-';
        $max = (int) Database::scalar(
            "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(permit_no, '-', -1) AS UNSIGNED)), 0)
               FROM permits_issued WHERE permit_no LIKE :prefix",
            ['prefix' => $prefix . '%']
        );
        return $prefix . str_pad((string) ($max + 1), 7, '0', STR_PAD_LEFT);
    }

    public static function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO permits_issued
                (application_id, permit_no, verification_code, issued_on,
                 valid_from, valid_until, released_at, released_by, is_revoked)
             VALUES (:app, :no, :code, :issued, :from, :until, NOW(), :by, 0)',
            $data
        );
    }
}
