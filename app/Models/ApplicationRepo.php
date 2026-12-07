<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Paginator;

final class ApplicationRepo
{
    private const SELECT = 'SELECT a.application_id, a.reference_no, a.status, a.application_kind,
                   a.application_year, a.assessed_amount, a.submitted_at, a.completed_at,
                   a.processing_days, a.return_count, a.current_step_no, a.current_office_id,
                   t.code AS permit_code, t.name AS permit_name, t.prescribed_days,
                   b.trade_name, o.code AS office_code, o.name AS office_name
              FROM applications a
              JOIN permit_types t ON t.permit_type_id = a.permit_type_id
              LEFT JOIN businesses b ON b.business_id = a.business_id
              LEFT JOIN offices o ON o.office_id = a.current_office_id';

    public static function forApplicant(int $applicantId, int $page, ?string $status = null): Paginator
    {
        $where  = ' WHERE a.applicant_id = :applicant';
        $params = ['applicant' => $applicantId];
        if ($status !== null && $status !== '') {
            $where .= ' AND a.status = :status';
            $params['status'] = $status;
        }
        return Paginator::make(
            'SELECT COUNT(*) FROM applications a' . $where,
            self::SELECT . $where . ' ORDER BY a.created_at DESC',
            $params,
            $page
        );
    }

    public static function forOffice(int $officeId, int $page): Paginator
    {
        $where = " WHERE a.current_office_id = :office
                     AND a.status NOT IN ('DRAFT','RELEASED','DENIED','CANCELLED','EXPIRED')";
        return Paginator::make(
            'SELECT COUNT(*) FROM applications a' . $where,
            self::SELECT . $where . ' ORDER BY a.submitted_at',
            ['office' => $officeId],
            $page
        );
    }

    /**
     * The work actually waiting on the signed-in user, by role.
     *
     * An office filter alone is not enough. A PAID application sits at the
     * office that prepares the permit — BPLO, OBO, CHO or CPDO depending on
     * the permit type — while the approving officers all sit at one office,
     * so filtering the approver's queue by office would hide most of their
     * work. Approvers therefore see every application awaiting signature
     * city-wide; everyone else sees their own office.
     *
     * Every variant is served by an index: ix_app_queue (status,
     * current_office_id) or the foreign-key index on current_office_id.
     */
    public static function queueFor(string $role, ?int $officeId, int $page, array $filters = []): ?Paginator
    {
        $params = [];

        switch ($role) {
            case 'APPROVER':
                $where = " WHERE a.status IN ('PAID','APPROVED')";
                break;

            case 'CASHIER':
                if ($officeId === null) { return null; }
                $where = " WHERE a.current_office_id = :office
                             AND a.status IN ('UNDER_REVIEW','FOR_PAYMENT')";
                $params['office'] = $officeId;
                break;

            case 'INSPECTOR':
                if ($officeId === null) { return null; }
                $where = " WHERE a.current_office_id = :office
                             AND a.status IN ('FOR_INSPECTION','UNDER_REVIEW')";
                $params['office'] = $officeId;
                break;

            case 'ADMIN':
                $where = " WHERE a.status NOT IN ('DRAFT','RELEASED','DENIED','CANCELLED','EXPIRED')";
                if ($officeId !== null && !empty($filters['own_office'])) {
                    $where .= ' AND a.current_office_id = :office';
                    $params['office'] = $officeId;
                }
                break;

            default: // RECEIVING, EVALUATOR
                if ($officeId === null) { return null; }
                $where = " WHERE a.current_office_id = :office
                             AND a.status NOT IN ('DRAFT','RELEASED','DENIED','CANCELLED','EXPIRED')";
                $params['office'] = $officeId;
        }

        if (!empty($filters['permit_type_id'])) {
            $where .= ' AND a.permit_type_id = :pt';
            $params['pt'] = (int) $filters['permit_type_id'];
        }
        // Exact match only: uq_app_reference makes it a single-row lookup,
        // whereas LIKE '%...%' would scan all 99,000 applications.
        if (!empty($filters['reference'])) {
            $where .= ' AND a.reference_no = :ref';
            $params['ref'] = strtoupper((string) $filters['reference']);
        }

        return Paginator::make(
            'SELECT COUNT(*) FROM applications a' . $where,
            self::SELECT . $where . ' ORDER BY a.submitted_at IS NULL, a.submitted_at',
            $params,
            $page
        );
    }

    public static function find(int $id): ?array
    {
        return Database::first(self::SELECT . ' WHERE a.application_id = :id', ['id' => $id]);
    }

    public static function findByReference(string $reference): ?array
    {
        return Database::first(self::SELECT . ' WHERE a.reference_no = :ref', ['ref' => $reference]);
    }

    public static function detail(int $id): ?array
    {
        return Database::first(
            'SELECT a.*, t.code AS permit_code, t.name AS permit_name, t.prescribed_days,
                    t.validity_months, t.legal_basis,
                    b.trade_name, b.psic_code, b.no_of_workers, b.floor_area_sqm,
                    b.capitalization, b.registration_type, b.registration_no,
                    ap.last_name, ap.first_name, ap.middle_name, ap.suffix, ap.mobile_no,
                    ap.email, ap.street_address,
                    g.barangay, g.city_municipality, g.province,
                    o.code AS office_code, o.name AS office_name,
                    p.psic_code AS psic, p.description AS psic_description
               FROM applications a
               JOIN permit_types t ON t.permit_type_id = a.permit_type_id
               JOIN applicants ap ON ap.applicant_id = a.applicant_id
               LEFT JOIN businesses b ON b.business_id = a.business_id
               LEFT JOIN psgc_barangays g ON g.psgc_brgy_code = COALESCE(b.psgc_brgy_code, ap.psgc_brgy_code)
               LEFT JOIN offices o ON o.office_id = a.current_office_id
               LEFT JOIN psic_classes p ON p.psic_code = b.psic_code
              WHERE a.application_id = :id',
            ['id' => $id]
        );
    }

    /**
     * The audit trail for an application.
     *
     * $includeActor must be false on the public tracker. The acting user on
     * an applicant-initiated step is the applicant themselves, so joining
     * their name in would print it to anyone holding a reference number —
     * and the tracker is meant to disclose only status and office.
     */
    public static function timeline(int $id, bool $includeActor = true): array
    {
        $actor = $includeActor ? 'u.full_name' : 'NULL';
        return Database::select(
            'SELECT s.seq, s.action, s.from_status, s.to_status, s.remarks, s.acted_at,
                    s.actor_kind, o.code AS office_code, o.name AS office_name,
                    ' . $actor . ' AS acted_by_name
               FROM application_steps s
               LEFT JOIN offices o ON o.office_id = s.office_id
               LEFT JOIN users u ON u.user_id = s.acted_by
              WHERE s.application_id = :id ORDER BY s.seq',
            ['id' => $id]
        );
    }

    public static function documents(int $id): array
    {
        return Database::select(
            'SELECT d.*, r.code AS requirement_code, r.name AS requirement_name, r.is_mandatory
               FROM application_documents d
               JOIN permit_type_documents r ON r.requirement_id = d.requirement_id
              WHERE d.application_id = :id ORDER BY r.sort_order, d.document_id',
            ['id' => $id]
        );
    }

    public static function assessment(int $id): array
    {
        return Database::select(
            'SELECT i.description, i.amount, f.code
               FROM assessment_items i JOIN fee_schedule f ON f.fee_id = i.fee_id
              WHERE i.application_id = :id ORDER BY f.sort_order, i.item_id',
            ['id' => $id]
        );
    }

    public static function payment(int $id): ?array
    {
        return Database::first(
            'SELECT * FROM payments WHERE application_id = :id ORDER BY payment_id DESC LIMIT 1',
            ['id' => $id]
        );
    }

    public static function permit(int $id): ?array
    {
        return Database::first('SELECT * FROM permits_issued WHERE application_id = :id', ['id' => $id]);
    }

    public static function inspections(int $id): array
    {
        return Database::select(
            'SELECT i.*, o.code AS office_code, u.full_name AS inspector_name
               FROM inspections i
               LEFT JOIN offices o ON o.office_id = i.office_id
               LEFT JOIN users u ON u.user_id = i.inspector_id
              WHERE i.application_id = :id ORDER BY i.scheduled_on',
            ['id' => $id]
        );
    }

    /** Reference numbers are allocated per permit type and year. */
    public static function nextReference(string $permitCode, int $year): string
    {
        $seq = (int) Database::scalar(
            'SELECT COUNT(*) + 1 FROM applications a JOIN permit_types t USING (permit_type_id)
              WHERE t.code = :code AND a.application_year = :year',
            ['code' => $permitCode, 'year' => $year]
        );
        do {
            $reference = sprintf('%s-%d-%06d', $permitCode, $year, $seq);
            $taken = (int) Database::scalar(
                'SELECT COUNT(*) FROM applications WHERE reference_no = :ref', ['ref' => $reference]
            );
            $seq++;
        } while ($taken > 0);
        return $reference;
    }

    public static function createDraft(array $data): int
    {
        return Database::insert(
            'INSERT INTO applications
               (reference_no, permit_type_id, applicant_id, business_id, application_kind,
                renewal_of_id, application_year, status, declared_gross_receipts,
                assessed_amount, created_at, updated_at)
             VALUES (:ref, :pt, :applicant, :business, :kind, :renewal_of, :year, \'DRAFT\',
                     :gross, 0, NOW(), NOW())',
            $data
        );
    }

    public static function statusCounts(?int $officeId = null): array
    {
        $sql = 'SELECT status, COUNT(*) AS n FROM applications';
        $params = [];
        if ($officeId !== null) {
            $sql .= ' WHERE current_office_id = :office';
            $params['office'] = $officeId;
        }
        $rows = Database::select($sql . ' GROUP BY status', $params);
        $out = [];
        foreach ($rows as $row) {
            $out[$row['status']] = (int) $row['n'];
        }
        return $out;
    }
}
