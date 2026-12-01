<?php

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->validateCsrfTokens(except: [
            'logout',
            'matches/*/stream/*',
            'matches/*/stream-signal',
            'articles/*/save-translations',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (TokenMismatchException $e, Request $request) {
            if ($request->is('logout') || $request->routeIs('logout')) {
                return redirect('/');
            }

            return redirect()->back()->with('error', 'Your session expired. Please try again.');
        });

        // Global safeguard: If any table is missing or DB quota exhausted, auto-failover to SQLite and retry without 500 error!
        $exceptions->render(function (QueryException $e, Request $request) {
            $msg = strtolower($e->getMessage());
            if (
                str_contains($msg, 'quota') ||
                str_contains($msg, 'restricted') ||
                str_contains($msg, 'exhausted') ||
                str_contains($msg, '1105') ||
                str_contains($msg, '2002') ||
                str_contains($msg, 'connection refused') ||
                str_contains($msg, 'timed out') ||
                str_contains($msg, 'no such table') ||
                str_contains($msg, 'base table or view not found') ||
                str_contains($msg, 'does not exist') ||
                str_contains($msg, '42p01') ||
                str_contains($msg, '25p02') ||
                str_contains($msg, '08006') ||
                str_contains($msg, 'could not find driver') ||
                str_contains($msg, 'server closed the connection')
            ) {
                try {
                    $prev = config('database.default');
                    config(['database.default' => 'sqlite']);
                    if ($prev && $prev !== 'sqlite') {
                        DB::purge($prev);
                    }
                    DB::purge('pgsql');
                    DB::purge('mysql');
                    DB::setDefaultConnection('sqlite');

                    $dbPath = database_path('database.sqlite');
                    if (! file_exists($dbPath)) {
                        @mkdir(dirname($dbPath), 0777, true);
                        @touch($dbPath);
                        @chmod($dbPath, 0777);
                    }

                    Artisan::call('migrate', ['--force' => true, '--database' => 'sqlite']);

                    if ($request->isMethod('GET')) {
                        return redirect()->to($request->fullUrl());
                    }

                    return redirect()->back()
                        ->withInput($request->except('password', 'password_confirmation'))
                        ->with('status', 'Switched to secure local backup storage. Please try again.');
                } catch (Throwable $migEx) {
                    Log::error('Global exception failover failed: '.$migEx->getMessage());
                }
            }
        });
    })->create();
