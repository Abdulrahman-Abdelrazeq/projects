<?php

namespace App\Http\Middleware;

use App\Models\AppAccount;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/** Requires the token of an app account: "Authorization: Bearer {token}". */
class AuthenticateAppAccount
{
    public function handle(Request $request, Closure $next)
    {
        $token   = $request->bearerToken() ? PersonalAccessToken::findToken($request->bearerToken()) : null;
        $account = $token ? $token->tokenable : null;

        if (!$account instanceof AppAccount) {
            return response()->json(['status' => false, 'logout' => true, 'msg' => 'برجاء تسجيل الدخول أولاً'], 401);
        }

        $token->forceFill(['last_used_at' => now()])->save();
        $request->setUserResolver(function () use ($account) {
            return $account;
        });

        return $next($request);
    }
}
