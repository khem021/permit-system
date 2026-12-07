<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class InspectionRepo
{
    public static function find(int $inspectionId): ?array
    {
        return Database::first(
            'SELECT * FROM inspections WHERE inspection_id = :id',
            ['id' => $inspectionId]
        );
    }

    public static function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO inspections (application_id, office_id, inspector_id, scheduled_on, result)
             VALUES (:app, :office, :inspector, :scheduled, :result)',
            $data
        );
    }

    public static function record(int $inspectionId, string $result, ?string $findings): void
    {
        Database::run(
            'UPDATE inspections
                SET conducted_at = NOW(), result = :result, findings = :findings
              WHERE inspection_id = :id',
            ['result' => $result, 'findings' => $findings, 'id' => $inspectionId]
        );
    }

    /** Users who may be assigned an inspection, for the scheduling form. */
    public static function inspectors(?int $officeId): array
    {
        $sql = "SELECT u.user_id, u.full_name
                  FROM users u JOIN roles r ON r.role_id = u.role_id
                 WHERE r.code = 'INSPECTOR' AND u.is_active = 1";
        $params = [];
        if ($officeId !== null) {
            $sql .= ' AND u.office_id = :office';
            $params['office'] = $officeId;
        }
        return Database::select($sql . ' ORDER BY u.full_name', $params);
    }
}
