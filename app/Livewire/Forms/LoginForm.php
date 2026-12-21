<?php

namespace App\Livewire\Forms;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Form;

class LoginForm extends Form
{
    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    /**
     * The resolved rate limiting throttle key.
     */
    protected ?string $throttleKey = null;

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @return string|null mensagem de erro (credencial inválida ou bloqueio); null se autenticou
     */
    public function authenticate(): ?string
    {
        if ($message = $this->rateLimitMessage()) {
            return $message;
        }

        if (! Auth::attempt($this->only(['email', 'password']), $this->remember)) {
            RateLimiter::hit($this->throttleKey());

            return trans('auth.failed');
        }

        RateLimiter::clear($this->throttleKey());

        return null;
    }

    /**
     * Mensagem de bloqueio se houve tentativas demais; null caso contrário.
     */
    protected function rateLimitMessage(): ?string
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return null;
        }

        event(new Lockout(request()));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        return trans('auth.throttle', [
            'seconds' => $seconds,
            'minutes' => ceil($seconds / 60),
        ]);
    }

    /**
     * Get the authentication rate limiting throttle key.
     */
    protected function throttleKey(): string
    {
        if ($this->throttleKey !== null) {
            return $this->throttleKey;
        }

        $user = $this->email !== ''
            ? Auth::getProvider()->retrieveByCredentials(['email' => $this->email])
            : null;

        return $this->throttleKey = $user
            ? 'user:'.$user->getAuthIdentifier().'|'.request()->ip()
            : Str::transliterate(Str::lower($this->email).'|'.request()->ip());
    }
}
