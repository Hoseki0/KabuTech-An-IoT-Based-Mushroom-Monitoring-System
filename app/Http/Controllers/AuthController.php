<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email'    => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $remember = (bool) ($credentials['remember'] ?? false);
        $email    = $credentials['email'];
        $password = $credentials['password'];

        // 1. Try admin guard first
        if (Auth::guard('admin')->attempt(['email' => $email, 'password' => $password], $remember)) {
            $admin = Auth::guard('admin')->user();
            if ($admin && ! $admin->isActive()) {
                Auth::guard('admin')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'email' => 'This admin account is currently deactivated.',
                ])->onlyInput('email');
            }

            $request->session()->regenerate();
            return redirect()->intended(route('admin.index'));
        }

        // 2. Try web account guard
        if (Auth::guard('web')->attempt(['email' => $email, 'password' => $password], $remember)) {
            $request->session()->regenerate();

            $user = Auth::guard('web')->user();

            if ($user && ! $user->isActive()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'email' => 'Your account has been deactivated. Please contact an Administrator.',
                ])->onlyInput('email');
            }

            if ($user && ! $user->isVerified()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'email' => 'Your account is pending administrator activation.',
                ])->onlyInput('email');
            }

            return redirect()->intended($user->isAdmin() ? route('admin.index') : route('dashboard'));
        }

        return back()->withErrors([
            'email' => 'These credentials do not match our active records.',
        ])->onlyInput('email');
    }

    /** Public self-registration is disabled — only Administrators can create accounts. */
    public function showRegister()
    {
        return redirect()->route('login')
            ->with('status', 'Account creation is restricted to Administrators. Please ask an Admin to create your account.');
    }

    public function register(Request $request)
    {
        return redirect()->route('login')
            ->withErrors(['email' => 'Public registration is disabled. Only an Administrator can create accounts.']);
    }

    public function logout(Request $request)
    {
        Auth::guard('admin')->logout();
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
