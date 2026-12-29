<?php

namespace App\Providers;

use App\Http\Middleware\LogAccessAttempts;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Event;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
    ];

    /**
     * Register any events for your application.
     */
    public function boot(): void
    {
        Event::listen(Failed::class, fn (Failed $event) => LogAccessAttempts::record('LOGIN_GAGAL', [
            'login' => $event->credentials['username'] ?? $event->credentials['email'] ?? null,
        ]));
        // Akun nonaktif sempat "login" sebelum ditolak controller, jadi jangan dicatat berhasil
        Event::listen(Login::class, fn (Login $event) => LogAccessAttempts::record(
            $event->user->is_active ? 'LOGIN_BERHASIL' : 'AKUN_NONAKTIF',
            ['user' => $event->user->username]
        ));
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     */
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}
