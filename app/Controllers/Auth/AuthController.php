<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\Auth\AuthService;

final class AuthController extends Controller
{
    public function showLogin(Request $request, array $params = []): Response
    {
        return $this->view('auth/login', ['title' => 'Masuk'], 'layouts/auth');
    }

    public function login(Request $request, array $params = []): Response
    {
        $data = $this->validate($request, [
            'login' => 'required|max:191',
            'password' => 'required|max:191',
        ]);
        try {
            (new AuthService())->attempt(
                (string) $data['login'],
                (string) $data['password'],
                $request->ip(),
                (string) $request->header('User-Agent', '')
            );
        } catch (\App\Core\Exceptions\HttpException $exception) {
            Session::flash('error', $exception->getMessage());

            return $this->redirect('/login');
        }

        return $this->redirect('/dashboard');
    }

    public function logout(Request $request, array $params = []): Response
    {
        (new AuthService())->logout();

        return $this->redirect('/login');
    }
}
