<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class PaymentRepo
{
    /** Next official receipt number for the year: OR-2026-000123. */
    public static function nextOrNumber(int $year): string
    {
        $prefix = 'OR-' . $year . '-';
        $max = (int) Database::scalar(
            "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(or_number, '-', -1) AS UNSIGNED)), 0)
               FROM payments WHERE or_number LIKE :prefix",
            ['prefix' => $prefix . '%']
        );
        return $prefix . str_pad((string) ($max + 1), 6, '0', STR_PAD_LEFT);
    }

    public static function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO payments (application_id, or_number, amount_paid, method, paid_at, posted_by)
             VALUES (:app, :or, :amount, :method, :paid, :by)',
            $data
        );
    }

    public static function forApplication(int $applicationId): array
    {
        return Database::select(
            'SELECT p.*, u.full_name AS posted_by_name
               FROM payments p LEFT JOIN users u ON u.user_id = p.posted_by
              WHERE p.application_id = :id ORDER BY p.paid_at',
            ['id' => $applicationId]
        );
    }
}
