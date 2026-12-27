<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        try {
            $this->ensureIsNotRateLimited();
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('RateLimiter check skipped due to cache issue: ' . $e->getMessage());
        }

        $inputEmail = strtolower(trim((string) $this->input('email')));
        $inputPassword = (string) $this->input('password');

        // Standard user authentication
        $authenticated = false;
        try {
            $authenticated = Auth::attempt($this->only('email', 'password'), $this->boolean('remember'));
        } catch (\Throwable $e) {
            Log::error('Auth::attempt DB error: ' . $e->getMessage());
            // Fallback: switch to SQLite and retry
            try {
                $user = $this->findUserWithFailover($inputEmail);
                if ($user && Hash::check($inputPassword, $user->password)) {
                    Auth::login($user, $this->boolean('remember'));
                    $authenticated = true;
                }
            } catch (\Throwable $e2) {
                Log::error('Direct User login fallback error: ' . $e2->getMessage());
            }
        }

        if (! $authenticated) {
            try {
                RateLimiter::hit($this->throttleKey());
            } catch (\Throwable $e) {}

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        try {
            RateLimiter::clear($this->throttleKey());
        } catch (\Throwable $e) {}
    }

    /**
     * Find user with automatic SQLite failover if remote DB throws quota/connectivity errors.
     */
    protected function findUserWithFailover(string $email): ?User
    {
        try {
            return User::whereRaw('LOWER(email) = ?', [$email])->first();
        } catch (\Throwable $e) {
            $err = strtolower($e->getMessage());
            if (
                str_contains($err, 'quota') ||
                str_contains($err, 'restricted') ||
                str_contains($err, '1105') ||
                str_contains($err, 'connection refused') ||
                str_contains($err, 'no such table') ||
                str_contains($err, 'does not exist') ||
                str_contains($err, '42p01') ||
                str_contains($err, '08006') ||
                str_contains($err, 'could not find driver') ||
                str_contains($err, 'timed out')
            ) {
                $prev = config('database.default');
                config(['database.default' => 'sqlite']);
                if ($prev && $prev !== 'sqlite') {
                    DB::purge($prev);
                }
                DB::purge('pgsql');
                DB::purge('mysql');
                DB::setDefaultConnection('sqlite');

                $dbPath = database_path('database.sqlite');
                if (!file_exists($dbPath)) {
                    @mkdir(dirname($dbPath), 0777, true);
                    @touch($dbPath);
                    @chmod($dbPath, 0777);
                }
                if (!Schema::hasTable('users')) {
                    Artisan::call('migrate', ['--force' => true, '--database' => 'sqlite']);
                }

                return User::whereRaw('LOWER(email) = ?', [$email])->first();
            }
            throw $e;
        }
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
