<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Models\PermitTypeRepo;
use App\Models\UserRepo;

final class UserController extends Controller
{
    public function index(Request $request): void
    {
        $search = (string) $request->input('q', '');
        $role   = (string) $request->input('role', '');
        $this->view('admin/users', [
            'title'   => 'Staff accounts',
            'users'   => UserRepo::paginate($request->page(), $search, $role),
            'roles'   => UserRepo::roles(),
            'offices' => PermitTypeRepo::offices(),
            'search'  => $search,
            'role'    => $role,
        ]);
    }

    public function store(Request $request): void
    {
        $email  = strtolower((string) $request->input('email', ''));
        $name   = (string) $request->input('full_name', '');
        $mobile = (string) $request->input('mobile_no', '');
        $roleId = $request->int('role_id');
        $office = $request->int('office_id');
        $password = (string) ($request->post['password'] ?? '');

        $roles = [];
        foreach (UserRepo::roles() as $row) {
            $roles[(int) $row['role_id']] = $row['code'];
        }

        $errors = [];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        } elseif (UserRepo::emailTaken($email)) {
            $errors['email'] = 'That email already has an account.';
        }
        if ($name === '') {
            $errors['full_name'] = 'Name is required.';
        }
        if (!isset($roles[$roleId])) {
            $errors['role_id'] = 'Choose a role.';
        } elseif ($roles[$roleId] === 'APPLICANT') {
            $errors['role_id'] = 'Applicants register themselves; this screen is for staff.';
        }
        if ($office < 1) {
            $errors['office_id'] = 'Staff accounts must belong to an office.';
        }
        if (strlen($password) < 10) {
            $errors['password'] = 'Use at least 10 characters.';
        }
        if ($errors !== []) {
            $this->fail($errors, $request->post, '/admin/users');
        }

        UserRepo::create([
            'email'  => $email,
            'hash'   => password_hash($password, PASSWORD_BCRYPT),
            'name'   => $name,
            'mobile' => $mobile !== '' ? $mobile : null,
            'role'   => $roleId,
            'office' => $office,
        ]);
        Session::flash('success', 'Account created for ' . $name . '.');
        redirect('/admin/users');
    }

    public function toggle(Request $request, array $params): void
    {
        $id   = (int) $params['id'];
        $user = UserRepo::find($id);
        if ($user === null) {
            throw new HttpException(404);
        }
        if ($id === (int) (Auth::user()['user_id'] ?? 0)) {
            Session::flash('error', 'You cannot deactivate your own account.');
            redirect('/admin/users');
        }
        $active = (int) $user['is_active'] === 1;
        UserRepo::setActive($id, !$active);
        Session::flash('success', $active ? 'Account deactivated.' : 'Account reactivated.');
        redirect('/admin/users');
    }
}
