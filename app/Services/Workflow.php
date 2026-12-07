<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;

/**
 * The single place an application changes status.
 *
 * Every transition is declared below with the roles allowed to perform it and
 * whether remarks are mandatory. Nothing else in the codebase writes
 * applications.status or application_steps, so the audit trail cannot be
 * bypassed and an unlisted transition cannot happen.
 */
final class Workflow
{
    public const TERMINAL = ['RELEASED', 'DENIED', 'CANCELLED', 'EXPIRED'];

    /** status => action => [to, roles, remarks_required] */
    private const TRANSITIONS = [
        'DRAFT' => [
            'SUBMIT' => ['to' => 'SUBMITTED', 'roles' => ['APPLICANT', 'RECEIVING'], 'remarks' => false],
            'CANCEL' => ['to' => 'CANCELLED', 'roles' => ['APPLICANT'], 'remarks' => true],
        ],
        'SUBMITTED' => [
            'ENDORSE' => ['to' => 'UNDER_REVIEW', 'roles' => ['RECEIVING', 'EVALUATOR'], 'remarks' => false],
            'RETURN'  => ['to' => 'RETURNED_FOR_COMPLIANCE', 'roles' => ['RECEIVING', 'EVALUATOR'], 'remarks' => true],
            'DENY'    => ['to' => 'DENIED', 'roles' => ['EVALUATOR', 'APPROVER'], 'remarks' => true],
            'CANCEL'  => ['to' => 'CANCELLED', 'roles' => ['APPLICANT'], 'remarks' => true],
        ],
        'UNDER_REVIEW' => [
            'ENDORSE'             => ['to' => 'UNDER_REVIEW', 'roles' => ['EVALUATOR', 'RECEIVING'], 'remarks' => false],
            'SCHEDULE_INSPECTION' => ['to' => 'FOR_INSPECTION', 'roles' => ['EVALUATOR', 'INSPECTOR'], 'remarks' => false],
            'ASSESS'              => ['to' => 'FOR_PAYMENT', 'roles' => ['EVALUATOR', 'CASHIER'], 'remarks' => false],
            'RETURN'              => ['to' => 'RETURNED_FOR_COMPLIANCE', 'roles' => ['EVALUATOR', 'RECEIVING'], 'remarks' => true],
            'DENY'                => ['to' => 'DENIED', 'roles' => ['EVALUATOR', 'APPROVER'], 'remarks' => true],
            'CANCEL'              => ['to' => 'CANCELLED', 'roles' => ['APPLICANT'], 'remarks' => true],
        ],
        'FOR_INSPECTION' => [
            'ENDORSE' => ['to' => 'UNDER_REVIEW', 'roles' => ['INSPECTOR', 'EVALUATOR'], 'remarks' => false],
            'RETURN'  => ['to' => 'RETURNED_FOR_COMPLIANCE', 'roles' => ['INSPECTOR', 'EVALUATOR'], 'remarks' => true],
            'DENY'    => ['to' => 'DENIED', 'roles' => ['EVALUATOR', 'APPROVER'], 'remarks' => true],
        ],
        'RETURNED_FOR_COMPLIANCE' => [
            'RESUBMIT' => ['to' => 'UNDER_REVIEW', 'roles' => ['APPLICANT', 'RECEIVING'], 'remarks' => false],
            'ABANDON'  => ['to' => 'CANCELLED', 'roles' => ['ADMIN'], 'remarks' => true],
            'CANCEL'   => ['to' => 'CANCELLED', 'roles' => ['APPLICANT'], 'remarks' => true],
        ],
        'FOR_PAYMENT' => [
            'POST_PAYMENT' => ['to' => 'PAID', 'roles' => ['CASHIER'], 'remarks' => false],
            'ABANDON'      => ['to' => 'CANCELLED', 'roles' => ['ADMIN'], 'remarks' => true],
            'CANCEL'       => ['to' => 'CANCELLED', 'roles' => ['APPLICANT'], 'remarks' => true],
        ],
        'PAID' => [
            'APPROVE' => ['to' => 'APPROVED', 'roles' => ['APPROVER'], 'remarks' => false],
            'RETURN'  => ['to' => 'RETURNED_FOR_COMPLIANCE', 'roles' => ['APPROVER', 'EVALUATOR'], 'remarks' => true],
            'DENY'    => ['to' => 'DENIED', 'roles' => ['APPROVER'], 'remarks' => true],
        ],
        'APPROVED' => [
            'RELEASE' => ['to' => 'RELEASED', 'roles' => ['RECEIVING', 'APPROVER'], 'remarks' => false],
            'ABANDON' => ['to' => 'CANCELLED', 'roles' => ['ADMIN'], 'remarks' => true],
        ],
        'RELEASED'  => ['EXPIRE' => ['to' => 'EXPIRED', 'roles' => ['ADMIN'], 'remarks' => false]],
        'DENIED'    => [],
        'CANCELLED' => [],
        'EXPIRED'   => [],
    ];

    public static function allowed(string $status): array
    {
        return self::TRANSITIONS[$status] ?? [];
    }

    /** Actions the signed-in user may perform on an application right now. */
    public static function allowedFor(string $status, ?string $role): array
    {
        $out = [];
        foreach (self::allowed($status) as $action => $rule) {
            if ($role !== null && in_array($role, $rule['roles'], true)) {
                $out[$action] = $rule;
            }
        }
        return $out;
    }

    /**
     * Apply a transition. Locks the application row, validates the action
     * against the table above, appends the audit entry and updates the
     * application. Returns the new status.
     *
     * @param array{remarks?:?string,office_id?:?int,actor_kind?:string} $options
     */
    public static function transition(int $applicationId, string $action, array $options = []): string
    {
        $role      = Auth::role();
        $actorKind = $options['actor_kind'] ?? (in_array($role, ['APPLICANT'], true) ? 'applicant' : 'staff');
        $remarks   = isset($options['remarks']) ? trim((string) $options['remarks']) : '';

        return Database::transaction(function () use ($applicationId, $action, $role, $actorKind, $remarks, $options) {
            $app = Database::first(
                'SELECT application_id, permit_type_id, applicant_id, status, current_step_no,
                        current_office_id, submitted_at, return_count
                   FROM applications WHERE application_id = :id' . Database::rowLock(),
                ['id' => $applicationId]
            );
            if ($app === null) {
                throw new HttpException(404, 'Application not found.');
            }

            $rules = self::TRANSITIONS[$app['status']] ?? [];
            if (!isset($rules[$action])) {
                throw new HttpException(422, sprintf(
                    'Cannot %s an application that is %s.',
                    strtolower(str_replace('_', ' ', $action)),
                    statusLabel($app['status'])
                ));
            }
            $rule = $rules[$action];
            if ($role === null || !in_array($role, $rule['roles'], true)) {
                throw new HttpException(403, 'Your role cannot perform that action.');
            }
            if ($rule['remarks'] && $remarks === '') {
                throw new HttpException(422, 'Remarks are required for this action.');
            }

            $from = (string) $app['status'];
            $to   = $rule['to'];
            $now  = date('Y-m-d H:i:s');

            // where the application sits next
            $stepNo   = $app['current_step_no'] !== null ? (int) $app['current_step_no'] : null;
            $officeId = $options['office_id'] ?? ($app['current_office_id'] !== null ? (int) $app['current_office_id'] : null);
            if ($action === 'SUBMIT') {
                $first = self::routeStep((int) $app['permit_type_id'], 1);
                $stepNo   = $first ? (int) $first['step_no'] : null;
                $officeId = $first ? (int) $first['office_id'] : null;
            } elseif (in_array($action, ['ENDORSE', 'POST_PAYMENT', 'APPROVE'], true)) {
                // Posting a payment and approving both hand the application on
                // to the next office, exactly as an endorsement does. Without
                // this an application parks at the Treasurer's Office after
                // payment and the approving office's queue stays empty, so it
                // can never reach RELEASED. ASSESS is deliberately not here:
                // it happens at the CTO step, which is why FOR_PAYMENT sits
                // there. nextRouteStep() returning null at the last step
                // leaves the application where it is, which is correct.
                $next = self::nextRouteStep((int) $app['permit_type_id'], $stepNo ?? 0);
                if ($next !== null) {
                    $stepNo   = (int) $next['step_no'];
                    $officeId = (int) $next['office_id'];
                }
            }

            $seq = (int) Database::scalar(
                'SELECT COALESCE(MAX(seq), 0) + 1 FROM application_steps WHERE application_id = :id',
                ['id' => $applicationId]
            );
            Database::run(
                'INSERT INTO application_steps
                   (application_id, seq, office_id, acted_by, actor_kind, action,
                    from_status, to_status, remarks, acted_at)
                 VALUES (:app, :seq, :office, :by, :kind, :action, :from, :to, :remarks, :at)',
                [
                    'app'     => $applicationId,
                    'seq'     => $seq,
                    'office'  => $actorKind === 'applicant' ? null : $officeId,
                    'by'      => $actorKind === 'system' ? null : (Auth::user()['user_id'] ?? null),
                    'kind'    => $actorKind,
                    'action'  => $action,
                    'from'    => $from,
                    'to'      => $to,
                    'remarks' => $remarks !== '' ? $remarks : null,
                    'at'      => $now,
                ]
            );

            $terminal     = in_array($to, self::TERMINAL, true);
            $submittedAt  = $app['submitted_at'];
            $fields       = ['status = :status', 'updated_at = :now'];
            $params       = ['status' => $to, 'now' => $now, 'id' => $applicationId];

            if ($action === 'SUBMIT') {
                $fields[] = 'submitted_at = :submitted';
                $params['submitted'] = $now;
                $submittedAt = $now;
            }
            if ($action === 'RETURN') {
                $fields[] = 'return_count = return_count + 1';
            }
            if ($terminal) {
                $fields[] = 'current_step_no = NULL';
                $fields[] = 'current_office_id = NULL';
                $fields[] = 'completed_at = :completed';
                $params['completed'] = $now;
                $fields[] = 'processing_days = :days';
                $params['days'] = $submittedAt
                    ? Calendar::workdaysBetween(new \DateTimeImmutable($submittedAt), new \DateTimeImmutable($now))
                    : 0;
            } else {
                $fields[] = 'current_step_no = :step';
                $fields[] = 'current_office_id = :office';
                $params['step']   = $stepNo;
                $params['office'] = $officeId;
            }
            Database::run('UPDATE applications SET ' . implode(', ', $fields) . ' WHERE application_id = :id', $params);

            Notifier::queueStatusChange($applicationId, $to, $remarks !== '' ? $remarks : null);
            return $to;
        });
    }

    public static function routeStep(int $permitTypeId, int $stepNo): ?array
    {
        return Database::first(
            'SELECT r.step_no, r.office_id, r.action_label, r.sla_days, o.code AS office_code, o.name AS office_name
               FROM permit_type_routes r JOIN offices o ON o.office_id = r.office_id
              WHERE r.permit_type_id = :pt AND r.step_no = :step',
            ['pt' => $permitTypeId, 'step' => $stepNo]
        );
    }

    public static function nextRouteStep(int $permitTypeId, int $afterStepNo): ?array
    {
        return Database::first(
            'SELECT r.step_no, r.office_id, r.action_label, r.sla_days, o.code AS office_code, o.name AS office_name
               FROM permit_type_routes r JOIN offices o ON o.office_id = r.office_id
              WHERE r.permit_type_id = :pt AND r.step_no > :step
              ORDER BY r.step_no LIMIT 1',
            ['pt' => $permitTypeId, 'step' => $afterStepNo]
        );
    }
}
