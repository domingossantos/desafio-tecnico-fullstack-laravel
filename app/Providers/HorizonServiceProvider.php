<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();

        // Por padrão o Horizon libera todo mundo no ambiente "local" (o do Docker).
        // Aqui o acesso é sempre decidido pelo Gate, também em local.
        Horizon::auth(fn ($request) => Gate::check('viewHorizon', [$request->user()]));

        // Horizon::routeSmsNotificationsTo('15556667777');
        // Horizon::routeMailNotificationsTo('example@example.com');
        // Horizon::routeSlackNotificationsTo('slack-webhook-url', '#channel');
    }

    /**
     * Register the Horizon gate.
     *
     * Só os e-mails de config('horizon.allowed_emails') (HORIZON_ALLOWED_EMAILS).
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', function ($user = null) {
            return $user !== null && in_array($user->email, config('horizon.allowed_emails'), true);
        });
    }
}
