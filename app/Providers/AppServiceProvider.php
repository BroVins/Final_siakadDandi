<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Pagination\Paginator;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction(
                'IF',
                fn ($condition, $trueVal, $falseVal) => $condition ? $trueVal : $falseVal,
                3
            );
        }

        \Illuminate\Auth\Notifications\ResetPassword::createUrlUsing(
            fn($user, $token) => rtrim(config('app.url'), '/') . route('password.reset', ['token' => $token], false) . '?' . http_build_query(['email' => $user->getEmailForPasswordReset()], '', '&', PHP_QUERY_RFC3986)
        );

        Paginator::useTailwind();

        View::composer('layouts.app', function ($view) {
            $view->with('activeTerm', \App\Models\SemesterAkademik::where('aktif', true)->first());
        });
    }
}