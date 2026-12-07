<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class PermitTypeRepo
{
    public static function all(bool $activeOnly = false): array
    {
        return Database::select(
            'SELECT pt.*,
                    (SELECT COUNT(*) FROM permit_type_documents d WHERE d.permit_type_id = pt.permit_type_id) AS doc_count,
                    (SELECT COUNT(*) FROM permit_type_routes r WHERE r.permit_type_id = pt.permit_type_id) AS route_count,
                    (SELECT COUNT(*) FROM fee_schedule f WHERE f.permit_type_id = pt.permit_type_id) AS fee_count,
                    (SELECT COUNT(*) FROM applications a WHERE a.permit_type_id = pt.permit_type_id) AS application_count
               FROM permit_types pt'
            . ($activeOnly ? ' WHERE pt.is_active = 1' : '')
            . ' ORDER BY pt.code'
        );
    }

    public static function find(int $id): ?array
    {
        return Database::first('SELECT * FROM permit_types WHERE permit_type_id = :id', ['id' => $id]);
    }

    /**
     * Catalogue listing for the public pages. Deliberately omits the
     * per-type application count that all() carries: the landing page is the
     * busiest page on the site and has no need to touch `applications`.
     */
    public static function catalog(): array
    {
        return Database::select(
            'SELECT pt.*,
                    (SELECT COUNT(*) FROM permit_type_documents d WHERE d.permit_type_id = pt.permit_type_id) AS doc_count,
                    (SELECT COUNT(*) FROM permit_type_routes r WHERE r.permit_type_id = pt.permit_type_id) AS route_count,
                    (SELECT COUNT(*) FROM fee_schedule f WHERE f.permit_type_id = pt.permit_type_id) AS fee_count
               FROM permit_types pt
              WHERE pt.is_active = 1
              ORDER BY pt.permit_type_id'
        );
    }

    /** Public URLs address a permit type by its code (BP, BLDG, SAN, ...). */
    public static function findByCode(string $code): ?array
    {
        return Database::first(
            'SELECT * FROM permit_types WHERE code = :code',
            ['code' => strtoupper($code)]
        );
    }

    public static function requirements(int $id, ?string $kind = null): array
    {
        $sql = 'SELECT * FROM permit_type_documents WHERE permit_type_id = :id';
        $params = ['id' => $id];
        if ($kind !== null) {
            $sql .= ' AND applies_to IN (\'both\', :kind)';
            $params['kind'] = $kind;
        }
        return Database::select($sql . ' ORDER BY sort_order, requirement_id', $params);
    }

    public static function routes(int $id): array
    {
        return Database::select(
            'SELECT r.*, o.code AS office_code, o.name AS office_name, o.is_external
               FROM permit_type_routes r JOIN offices o ON o.office_id = r.office_id
              WHERE r.permit_type_id = :id ORDER BY r.step_no',
            ['id' => $id]
        );
    }

    public static function fees(int $id): array
    {
        return Database::select(
            'SELECT f.*, o.code AS office_code
               FROM fee_schedule f LEFT JOIN offices o ON o.office_id = f.collecting_office_id
              WHERE f.permit_type_id = :id ORDER BY f.sort_order, f.fee_id',
            ['id' => $id]
        );
    }

    public static function update(int $id, array $data): void
    {
        Database::run(
            'UPDATE permit_types
                SET name = :name, legal_basis = :legal, validity_months = :validity,
                    renewable = :renewable, prescribed_days = :days,
                    requires_inspection = :inspection
              WHERE permit_type_id = :id',
            [
                'name'       => $data['name'],
                'legal'      => $data['legal_basis'] !== '' ? $data['legal_basis'] : null,
                'validity'   => $data['validity_months'],
                'renewable'  => $data['renewable'],
                'days'       => $data['prescribed_days'],
                'inspection' => $data['requires_inspection'],
                'id'         => $id,
            ]
        );
    }

    public static function setActive(int $id, bool $active): void
    {
        Database::run('UPDATE permit_types SET is_active = :a WHERE permit_type_id = :id',
            ['a' => $active ? 1 : 0, 'id' => $id]);
    }

    public static function addRequirement(int $id, array $data): void
    {
        $next = (int) Database::scalar(
            'SELECT COALESCE(MAX(sort_order), 0) + 1 FROM permit_type_documents WHERE permit_type_id = :id',
            ['id' => $id]
        );
        Database::run(
            'INSERT INTO permit_type_documents
               (permit_type_id, code, name, is_mandatory, applies_to, sort_order)
             VALUES (:pt, :code, :name, :mandatory, :applies, :sort)',
            ['pt' => $id, 'code' => $data['code'], 'name' => $data['name'],
             'mandatory' => $data['is_mandatory'], 'applies' => $data['applies_to'], 'sort' => $next]
        );
    }

    /** Refuses to drop a requirement that uploaded documents point at. */
    public static function deleteRequirement(int $permitTypeId, int $requirementId): bool
    {
        $inUse = (int) Database::scalar(
            'SELECT COUNT(*) FROM application_documents WHERE requirement_id = :id',
            ['id' => $requirementId]
        );
        if ($inUse > 0) {
            return false;
        }
        Database::run(
            'DELETE FROM permit_type_documents WHERE requirement_id = :id AND permit_type_id = :pt',
            ['id' => $requirementId, 'pt' => $permitTypeId]
        );
        return true;
    }

    public static function updateFee(int $permitTypeId, int $feeId, array $data): void
    {
        Database::run(
            'UPDATE fee_schedule
                SET name = :name, basis = :basis, amount = :amount, rate_percent = :rate
              WHERE fee_id = :id AND permit_type_id = :pt',
            ['name' => $data['name'], 'basis' => $data['basis'], 'amount' => $data['amount'],
             'rate' => $data['rate_percent'], 'id' => $feeId, 'pt' => $permitTypeId]
        );
    }

    public static function offices(): array
    {
        return Database::select('SELECT office_id, code, name, is_external FROM offices ORDER BY code');
    }
}
