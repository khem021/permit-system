<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class BusinessRepo
{
    public static function forApplicant(int $applicantId): array
    {
        return Database::select(
            'SELECT b.*, g.barangay, g.city_municipality, p.description AS psic_description
               FROM businesses b
               LEFT JOIN psgc_barangays g ON g.psgc_brgy_code = b.psgc_brgy_code
               LEFT JOIN psic_classes p ON p.psic_code = b.psic_code
              WHERE b.owner_applicant_id = :id ORDER BY b.trade_name',
            ['id' => $applicantId]
        );
    }

    public static function find(int $id): ?array
    {
        return Database::first('SELECT * FROM businesses WHERE business_id = :id', ['id' => $id]);
    }

    public static function ownedBy(int $businessId, int $applicantId): bool
    {
        return (int) Database::scalar(
            'SELECT COUNT(*) FROM businesses WHERE business_id = :b AND owner_applicant_id = :a',
            ['b' => $businessId, 'a' => $applicantId]
        ) > 0;
    }

    public static function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO businesses
               (owner_applicant_id, trade_name, registration_type, registration_no, psic_code,
                capitalization, no_of_workers, floor_area_sqm, psgc_brgy_code, street_address,
                established_on)
             VALUES (:owner, :trade, :reg_type, :reg_no, :psic, :capital, :workers,
                     :floor_area, :brgy, :street, :established)',
            $data
        );
    }

    /** The previous released application for this business and permit type. */
    public static function lastReleased(int $businessId, int $permitTypeId): ?array
    {
        return Database::first(
            'SELECT a.application_id, a.application_year, a.declared_gross_receipts
               FROM applications a
              WHERE a.business_id = :b AND a.permit_type_id = :pt
                AND a.status IN (\'RELEASED\', \'EXPIRED\')
              ORDER BY a.application_year DESC LIMIT 1',
            ['b' => $businessId, 'pt' => $permitTypeId]
        );
    }
}
