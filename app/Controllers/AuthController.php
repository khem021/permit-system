<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Session;

final class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;
    private const LOCK_SECONDS = 120;

    public function showLogin(Request $request): void
    {
        if (Auth::check()) {
            redirect(Auth::home());
        }
        $this->publicView('auth/login', ['title' => 'Sign in']);
    }

    public function login(Request $request): void
    {
        [$attempts, $lockedUntil] = $this->throttleState();
        if ($lockedUntil > time()) {
            Session::flash('error', sprintf('Too many attempts. Try again in %d seconds.', $lockedUntil - time()));
            redirect('/login');
        }

        $email    = strtolower((string) $request->input('email', ''));
        $password = (string) ($request->post['password'] ?? '');

        if ($email === '' || $password === '') {
            Session::flash('error', 'Enter your email and password.');
            Session::flashInput($request->post, ['email' => 'Required']);
            redirect('/login');
        }

        if (!Auth::attempt($email, $password)) {
            $attempts++;
            Session::put('_login_attempts', $attempts);
            if ($attempts >= self::MAX_ATTEMPTS) {
                Session::put('_login_locked_until', time() + self::LOCK_SECONDS);
                Session::put('_login_attempts', 0);
            }
            // Deliberately vague: do not reveal whether the account exists.
            Session::flash('error', 'Those credentials do not match our records.');
            Session::flashInput($request->post, []);
            redirect('/login');
        }

        Session::forget('_login_attempts');
        Session::forget('_login_locked_until');
        $intended = Session::get('intended');
        Session::forget('intended');
        Session::flash('success', 'Welcome back, ' . (Auth::user()['full_name'] ?? '') . '.');

        // Only a site-relative path is honoured. A protocol-relative value
        // such as //evil.example/x would otherwise be followed off-site.
        if (is_string($intended) && $this->safePath($intended)) {
            header('Location: ' . $intended, true, 302);
            exit;
        }
        if (Auth::is('APPLICANT') && Auth::applicantId() === null) {
            redirect('/my/profile');
        }
        redirect(Auth::home());
    }

    public function logout(Request $request): void
    {
        Auth::logout();
        Session::start();
        Session::flash('success', 'You have been signed out.');
        redirect('/login');
    }

    /**
     * A redirect target must be a path on this site: it must start with a
     * single '/', and must not send a freshly signed-in user back to an auth
     * page.
     */
    private function safePath(string $path): bool
    {
        if ($path === '' || $path[0] !== '/' || strncmp($path, '//', 2) === 0) {
            return false;
        }
        foreach (['/login', '/logout', '/register'] as $auth) {
            if (strpos($path, $auth) !== false) {
                return false;
            }
        }
        return true;
    }

    /** @return array{0:int,1:int} */
    private function throttleState(): array
    {
        return [
            (int) Session::get('_login_attempts', 0),
            (int) Session::get('_login_locked_until', 0),
        ];
    }
}
