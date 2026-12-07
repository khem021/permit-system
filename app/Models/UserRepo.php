<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Paginator;

final class UserRepo
{
    public static function paginate(int $page, string $search = '', string $role = ''): Paginator
    {
        $where  = ' WHERE r.code <> \'APPLICANT\'';
        $params = [];
        if ($search !== '') {
            $where .= ' AND (u.full_name LIKE :q OR u.email LIKE :q)';
            $params['q'] = '%' . $search . '%';
        }
        if ($role !== '') {
            $where .= ' AND r.code = :role';
            $params['role'] = $role;
        }
        return Paginator::make(
            'SELECT COUNT(*) FROM users u JOIN roles r ON r.role_id = u.role_id' . $where,
            'SELECT u.user_id, u.email, u.full_name, u.is_active, u.last_login_at,
                    r.code AS role_code, r.name AS role_name, o.code AS office_code
               FROM users u
               JOIN roles r ON r.role_id = u.role_id
               LEFT JOIN offices o ON o.office_id = u.office_id' . $where
            . ' ORDER BY r.code, u.full_name',
            $params,
            $page
        );
    }

    public static function roles(): array
    {
        return Database::select('SELECT role_id, code, name FROM roles ORDER BY role_id');
    }

    public static function emailTaken(string $email): bool
    {
        return (int) Database::scalar('SELECT COUNT(*) FROM users WHERE email = :e', ['e' => $email]) > 0;
    }

    public static function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO users (email, password_hash, full_name, mobile_no, role_id, office_id,
                                is_active, created_at)
             VALUES (:email, :hash, :name, :mobile, :role, :office, 1, NOW())',
            $data
        );
    }

    public static function setActive(int $userId, bool $active): void
    {
        Database::run('UPDATE users SET is_active = :a WHERE user_id = :id',
            ['a' => $active ? 1 : 0, 'id' => $userId]);
    }

    public static function find(int $id): ?array
    {
        return Database::first(
            'SELECT u.*, r.code AS role_code FROM users u JOIN roles r ON r.role_id = u.role_id
              WHERE u.user_id = :id',
            ['id' => $id]
        );
    }
}
