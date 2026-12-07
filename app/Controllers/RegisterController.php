<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Models\ApplicantRepo;
use App\Models\ReferenceRepo;
use App\Models\UserRepo;

/**
 * Public self-registration, then applicant-profile completion.
 *
 * Two steps on purpose. `applicants` requires sex, birth date, civil status,
 * mobile, barangay and street address, none of which belong on a signup form.
 * Step one creates the login; step two creates the applicant record, and
 * filing is blocked until it exists (Controller::requireApplicantProfile).
 */
final class RegisterController extends Controller
{
    private const MIN_PASSWORD  = 10;
    private const MAX_PASSWORD  = 72;   // bcrypt truncates past this
    private const MAX_ATTEMPTS  = 5;
    private const LOCK_SECONDS  = 900;

    // ---------------------------------------------------------------- step 1

    public function show(Request $request): void
    {
        if (Auth::check()) {
            redirect(Auth::applicantId() === null ? '/my/profile' : Auth::home());
        }
        $this->publicView('auth/register', ['title' => 'Create an account']);
    }

    public function store(Request $request): void
    {
        if (Auth::check()) {
            redirect(Auth::home());
        }
        if ($this->locked()) {
            Session::flash('error', 'Too many sign-up attempts. Please try again later.');
            redirect('/register');
        }

        $name   = trim((string) $request->input('full_name', ''));
        $email  = strtolower(trim((string) $request->input('email', '')));
        $mobile = $this->normaliseMobile((string) $request->input('mobile_no', ''));
        $pass   = (string) ($request->post['password'] ?? '');
        $again  = (string) ($request->post['password_confirm'] ?? '');

        $errors = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 160) {
            $errors['full_name'] = 'Enter your full name.';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            $errors['email'] = 'Enter a valid email address.';
        } elseif (UserRepo::emailTaken($email)) {
            $errors['email'] = 'That email already has an account. Sign in instead.';
        }
        if ($mobile === null) {
            $errors['mobile_no'] = 'Enter a mobile number as 09XXXXXXXXX or +639XXXXXXXXX.';
        }
        if (strlen($pass) < self::MIN_PASSWORD) {
            $errors['password'] = 'Use at least ' . self::MIN_PASSWORD . ' characters.';
        } elseif (strlen($pass) > self::MAX_PASSWORD) {
            $errors['password'] = 'Use at most ' . self::MAX_PASSWORD . ' characters.';
        } elseif (!preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass)) {
            $errors['password'] = 'Include at least one letter and one number.';
        } elseif ($pass !== $again) {
            $errors['password_confirm'] = 'The two passwords do not match.';
        }
        if (!$request->has('agree')) {
            $errors['agree'] = 'Please confirm you have read the privacy notice.';
        }

        if ($errors !== []) {
            $this->countAttempt();
            $this->fail($errors, $request->post, '/register');
        }

        // The role is resolved here, never taken from the request, so a crafted
        // form cannot create a staff or administrator account.
        $roleId = (int) Database::scalar(
            "SELECT role_id FROM roles WHERE code = 'APPLICANT'"
        );
        if ($roleId <= 0) {
            throw new \RuntimeException('The APPLICANT role is missing from the roles table.');
        }

        UserRepo::create([
            'email'  => $email,
            'hash'   => password_hash($pass, PASSWORD_BCRYPT),
            'name'   => $name,
            'mobile' => $mobile,
            'role'   => $roleId,
            'office' => null,
        ]);

        Session::forget('_register_attempts');
        Session::forget('_register_locked_until');

        // Reuse the normal sign-in path: it regenerates the session id and
        // stamps last_login_at, so none of that is duplicated here.
        Auth::attempt($email, $pass);
        Session::flash('success', 'Account created. One more step: your applicant profile.');
        redirect('/my/profile');
    }

    // ---------------------------------------------------------------- step 2

    public function showProfile(Request $request): void
    {
        $user    = Auth::user();
        $profile = ApplicantRepo::findByUser((int) $user['user_id']);

        $this->publicView('auth/profile', [
            'title'          => $profile === null ? 'Complete your profile' : 'Your profile',
            'profile'        => $profile,
            'user'           => $user,
            'cities'         => ReferenceRepo::cities(),
            'barangaysByCity' => ReferenceRepo::barangaysByCity(),
            'navPath'        => '/my/profile',
        ]);
    }

    public function storeProfile(Request $request): void
    {
        $user   = Auth::user();
        $userId = (int) $user['user_id'];

        $data = [
            'last'   => trim((string) $request->input('last_name', '')),
            'first'  => trim((string) $request->input('first_name', '')),
            'middle' => trim((string) $request->input('middle_name', '')),
            'suffix' => trim((string) $request->input('suffix', '')),
            'sex'    => (string) $request->input('sex', ''),
            'birth'  => (string) $request->input('birth_date', ''),
            'civil'  => (string) $request->input('civil_status', ''),
            'mobile' => $this->normaliseMobile((string) $request->input('mobile_no', '')),
            'email'  => strtolower(trim((string) $request->input('email', ''))),
            'tin'    => preg_replace('/\D/', '', (string) $request->input('tin', '')),
            'brgy'   => (string) $request->input('psgc_brgy_code', ''),
            'street' => trim((string) $request->input('street_address', '')),
        ];

        $errors = [];
        if ($data['last'] === '' || mb_strlen($data['last']) > 80) {
            $errors['last_name'] = 'Enter your last name.';
        }
        if ($data['first'] === '' || mb_strlen($data['first']) > 80) {
            $errors['first_name'] = 'Enter your first name.';
        }
        if (!in_array($data['sex'], ['M', 'F'], true)) {
            $errors['sex'] = 'Choose one.';
        }
        if (!in_array($data['civil'], ['single', 'married', 'widowed', 'separated'], true)) {
            $errors['civil_status'] = 'Choose one.';
        }
        $birth = \DateTimeImmutable::createFromFormat('Y-m-d', $data['birth']);
        // The round-trip rejects impossible dates such as 2026-02-31, which
        // createFromFormat would otherwise roll forward.
        if ($birth === false || $birth->format('Y-m-d') !== $data['birth']) {
            $errors['birth_date'] = 'Enter a valid date of birth.';
        } else {
            $age = (int) $birth->diff(new \DateTimeImmutable('today'))->y;
            if ($age < 18) {
                $errors['birth_date'] = 'An applicant must be at least 18 years old.';
            } elseif ($age > 120) {
                $errors['birth_date'] = 'Please check the year of birth.';
            }
        }
        if ($data['mobile'] === null) {
            $errors['mobile_no'] = 'Enter a mobile number as 09XXXXXXXXX or +639XXXXXXXXX.';
        }
        if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address, or leave it blank.';
        }
        if ($data['tin'] !== '' && !preg_match('/^\d{9}(\d{3})?$/', $data['tin'])) {
            $errors['tin'] = 'A TIN is 9 or 12 digits, or leave it blank.';
        }
        // psgc_brgy_code is a foreign key, so it must exist before we insert.
        $barangay = $data['brgy'] !== '' ? ReferenceRepo::barangay($data['brgy']) : null;
        if ($barangay === null) {
            $errors['psgc_brgy_code'] = 'Choose your city or municipality, then your barangay.';
        } else {
            $city = (string) $request->input('psgc_muncity_code', '');
            if ($city !== '' && $city !== $barangay['psgc_muncity_code']) {
                $errors['psgc_brgy_code'] = 'That barangay is not in the city you selected.';
            }
        }
        if ($data['street'] === '' || mb_strlen($data['street']) > 200) {
            $errors['street_address'] = 'Enter your house number and street.';
        }

        if ($errors !== []) {
            $this->fail($errors, $request->post, '/my/profile');
        }

        $payload = [
            'last'   => $data['last'],
            'first'  => $data['first'],
            'middle' => $data['middle'] !== '' ? $data['middle'] : null,
            'suffix' => $data['suffix'] !== '' ? $data['suffix'] : null,
            'sex'    => $data['sex'],
            'birth'  => $data['birth'],
            'civil'  => $data['civil'],
            'mobile' => $data['mobile'],
            'email'  => $data['email'] !== '' ? $data['email'] : null,
            'tin'    => $data['tin'] !== '' ? $data['tin'] : null,
            'brgy'   => $data['brgy'],
            'street' => $data['street'],
        ];

        // find-then-write inside one transaction: the schema has no UNIQUE on
        // applicants.user_id, so a double submit would otherwise create a
        // second profile and the account would silently lose half its records.
        $created = Database::transaction(static function () use ($userId, $payload) {
            $existing = ApplicantRepo::findByUser($userId);
            if ($existing !== null) {
                ApplicantRepo::update((int) $existing['applicant_id'], $payload);
                return false;
            }
            $payload['user'] = $userId;
            ApplicantRepo::create($payload);
            return true;
        });

        if (ApplicantRepo::countForUser($userId) > 1) {
            error_log(sprintf('applicants: user %d has more than one profile row', $userId));
        }

        Session::flash('success', $created ? 'Profile saved. You can now file an application.' : 'Profile updated.');

        $intended = Session::get('intended');
        Session::forget('intended');
        if (is_string($intended) && $this->safePath($intended)) {
            header('Location: ' . $intended, true, 302);
            exit;
        }
        redirect($created ? '/my/applications/new' : '/my/applications');
    }

    // ----------------------------------------------------------------- utils

    /** Accepts 09XXXXXXXXX or +639XXXXXXXXX; returns the 09XXXXXXXXX form. */
    private function normaliseMobile(string $raw): ?string
    {
        $digits = preg_replace('/[\s\-()]/', '', $raw);
        if (preg_match('/^\+?63(9\d{9})$/', $digits, $m)) {
            return '0' . $m[1];
        }
        if (preg_match('/^(09\d{9})$/', $digits, $m)) {
            return $m[1];
        }
        return null;
    }

    /** A redirect target must be a site-relative path, not //evil.example. */
    private function safePath(string $path): bool
    {
        return $path !== '' && $path[0] === '/' && strncmp($path, '//', 2) !== 0;
    }

    private function locked(): bool
    {
        return (int) Session::get('_register_locked_until', 0) > time();
    }

    private function countAttempt(): void
    {
        $n = (int) Session::get('_register_attempts', 0) + 1;
        Session::put('_register_attempts', $n);
        if ($n >= self::MAX_ATTEMPTS) {
            Session::put('_register_locked_until', time() + self::LOCK_SECONDS);
            Session::put('_register_attempts', 0);
        }
    }
}
