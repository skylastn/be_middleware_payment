<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Laravel\Sanctum\PersonalAccessToken;

class DashboardController extends Controller
{
    public const COOKIE_NAME = 'log_viewer_token';

    /**
     * Serves the backoffice shell. Authentication happens through the OTP API,
     * there is deliberately no password login any more.
     */
    public function index(): View
    {
        return view('backoffice');
    }

    public function logout(Request $request): RedirectResponse
    {
        $token = $request->cookie(self::COOKIE_NAME);

        if ($token) {
            $accessToken = PersonalAccessToken::findToken($token);
            if ($accessToken) {
                $accessToken->delete();
            }
        }

        return redirect()->route('login')
            ->withoutCookie(self::COOKIE_NAME);
    }
}
