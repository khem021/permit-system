<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * The applicant profile that sits behind a user account.
 *
 * `applicants` has no UNIQUE on user_id (45% of the seeded rows are walk-in
 * filers with user_id NULL, encoded by frontline staff), so one-row-per-user
 * is enforced here rather than by the schema: always findByUser() first and
 * update, never blind-insert.
 */
final class ApplicantRepo
{
    public static function findByUser(int $userId): ?array
    {
        return Database::first(
            'SELECT * FROM applicants WHERE user_id = :u ORDER BY applicant_id LIMIT 1',
            ['u' => $userId]
        );
    }

    /** Guards the missing UNIQUE constraint; > 1 means something went wrong. */
    public static function countForUser(int $userId): int
    {
        return (int) Database::scalar(
            'SELECT COUNT(*) FROM applicants WHERE user_id = :u',
            ['u' => $userId]
        );
    }

    public static function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO applicants
                (user_id, last_name, first_name, middle_name, suffix, sex, birth_date,
                 civil_status, mobile_no, email, tin, psgc_brgy_code, street_address, created_at)
             VALUES
                (:user, :last, :first, :middle, :suffix, :sex, :birth,
                 :civil, :mobile, :email, :tin, :brgy, :street, NOW())',
            $data
        );
    }

    public static function update(int $applicantId, array $data): void
    {
        $data['id'] = $applicantId;
        Database::run(
            'UPDATE applicants
                SET last_name = :last, first_name = :first, middle_name = :middle,
                    suffix = :suffix, sex = :sex, birth_date = :birth,
                    civil_status = :civil, mobile_no = :mobile, email = :email,
                    tin = :tin, psgc_brgy_code = :brgy, street_address = :street
              WHERE applicant_id = :id',
            $data
        );
    }
}
