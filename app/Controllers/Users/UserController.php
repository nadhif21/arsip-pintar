<?php

declare(strict_types=1);

namespace App\Controllers\Users;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\Access\AccessService;
use App\Services\Auth\AuthService;
use App\Services\User\UserService;

final class UserController extends Controller
{
    public function index(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('users.manage');
        $service = new UserService();

        return $this->view('users/index', [
            'title' => 'Pengguna',
            'activeNav' => 'users',
            'breadcrumb' => 'Arsip Pintar > Pengguna',
            'users' => $service->list((string) $request->query('q', '')),
            'q' => (string) $request->query('q', ''),
            'roles' => $service->roles(),
            'departments' => $service->departments(),
            'history' => $service->loginHistory(),
        ]);
    }

    public function store(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('users.manage');
        $this->validate($request, [
            'username' => 'required|alpha_dash|max:64',
            'email' => 'required|email',
            'full_name' => 'required|max:191',
            'password' => 'required|min:8',
        ]);
        (new UserService())->create($request->all());
        Session::flash('success', 'Pengguna dibuat.');

        return $this->redirect('/users');
    }

    public function update(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('users.manage');
        (new UserService())->update((int) $params['id'], $request->all());
        Session::flash('success', 'Pengguna diperbarui.');

        return $this->redirect('/users');
    }

    public function status(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('users.manage');
        (new UserService())->setStatus((int) $params['id'], (string) $request->input('status', 'inactive'));
        Session::flash('success', 'Status pengguna diperbarui.');

        return $this->redirect('/users');
    }

    public function resetPassword(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('users.manage');
        (new UserService())->resetPassword((int) $params['id'], (string) $request->input('password', ''));
        Session::flash('success', 'Kata sandi pengguna direset.');

        return $this->redirect('/users');
    }

    public function profile(Request $request, array $params = []): Response
    {
        $service = new UserService();

        return $this->view('users/profile', [
            'title' => 'Profil',
            'activeNav' => '',
            'breadcrumb' => 'Arsip Pintar / Profil',
            'user' => $service->find((int) Auth::id()),
            'history' => $service->loginHistory((int) Auth::id()),
        ]);
    }

    public function updateProfile(Request $request, array $params = []): Response
    {
        (new UserService())->updateProfile((int) Auth::id(), $request->all());
        Session::flash('success', 'Profil disimpan.');

        return $this->redirect('/profile');
    }

    public function changePassword(Request $request, array $params = []): Response
    {
        $data = $this->validate($request, [
            'current_password' => 'required',
            'password' => 'required|min:8|confirmed',
        ]);
        (new AuthService())->changePassword((int) Auth::id(), (string) $data['current_password'], (string) $data['password']);
        Session::flash('success', 'Kata sandi diubah.');

        return $this->redirect('/profile');
    }
}
