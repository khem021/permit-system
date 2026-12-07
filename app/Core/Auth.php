<?php
declare(strict_types=1);

namespace App\Core;

final class Auth
{
    private static ?array $user = null;

    /** Loads the signed-in user once per request, with role and office joined. */
    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }
        $id = Session::get('user_id');
        if (!is_int($id) && !ctype_digit((string) $id)) {
            return null;
        }
        $row = Database::first(
            'SELECT u.user_id, u.email, u.full_name, u.role_id, u.office_id, u.is_active,
                    r.code AS role_code, r.name AS role_name,
                    o.code AS office_code, o.name AS office_name,
                    a.applicant_id
               FROM users u
               JOIN roles r ON r.role_id = u.role_id
               LEFT JOIN offices o ON o.office_id = u.office_id
               LEFT JOIN applicants a ON a.user_id = u.user_id
              WHERE u.user_id = :id AND u.is_active = 1',
            ['id' => (int) $id]
        );
        if ($row === null) {
            Session::forget('user_id');
            return null;
        }
        self::$user = $row;
        return $row;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function role(): ?string
    {
        $u = self::user();
        return $u['role_code'] ?? null;
    }

    public static function is(string ...$roles): bool
    {
        $role = self::role();
        return $role !== null && in_array($role, $roles, true);
    }

    public static function officeId(): ?int
    {
        $u = self::user();
        return isset($u['office_id']) ? (int) $u['office_id'] : null;
    }

    public static function applicantId(): ?int
    {
        $u = self::user();
        return isset($u['applicant_id']) ? (int) $u['applicant_id'] : null;
    }

    /** Route guard. Unauthenticated users are sent to the login page. */
    public static function require(array $roles): void
    {
        $user = self::user();
        if ($user === null) {
            Session::put('intended', $_SERVER['REQUEST_URI'] ?? null);
            Session::flash('error', 'Please sign in to continue.');
            redirect('/login');
        }
        if ($roles !== [] && !in_array($user['role_code'], $roles, true)) {
            throw new HttpException(403);
        }
    }

    public static function attempt(string $email, string $password): bool
    {
        $row = Database::first(
            'SELECT user_id, password_hash, is_active FROM users WHERE email = :email',
            ['email' => $email]
        );
        // Always run a hash comparison so a missing account and a wrong
        // password take the same time.
        $hash = $row['password_hash'] ?? '$2y$10$usesomesillystringfoorsalt0000000000000000000000000000000';
        if (!password_verify($password, $hash) || $row === null || (int) $row['is_active'] !== 1) {
            return false;
        }
        Session::regenerate();
        Session::put('user_id', (int) $row['user_id']);
        self::$user = null;
        Database::run('UPDATE users SET last_login_at = NOW() WHERE user_id = :id',
            ['id' => (int) $row['user_id']]);
        return true;
    }

    public static function logout(): void
    {
        self::$user = null;
        Session::destroy();
    }

    /** Where a role lands after signing in. */
    public static function home(): string
    {
        switch (self::role()) {
            case 'ADMIN':
                return '/admin/permit-types';
            case 'APPLICANT':
                return '/my/applications';
            default:
                return '/queue';
        }
    }
}
