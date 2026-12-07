<?php

namespace App\Providers;

use App\Models\User;
use App\Notifications\Channels\SmsChannel;
use App\Support\Permissions;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Carbon::setLocale('fr');

        // Si l'adresse publique est en HTTPS, tous les liens générés le sont aussi
        // (y compris hors requête web : QR codes, e-mails, tâches planifiées).
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        foreach (array_merge(array_keys(Permissions::MATRIX), array_keys(Permissions::DERIVED)) as $ability) {
            Gate::define($ability, fn (User $user) => Permissions::allows($user, $ability));
        }

        Notification::resolved(function (ChannelManager $service) {
            $service->extend('sms', fn () => new SmsChannel);
        });

        // Signalement public par QR code : protège contre l'envoi massif.
        RateLimiter::for('public-report', fn (Request $request) => [
            Limit::perMinute(5)->by($request->ip()),
            Limit::perDay(50)->by($request->ip()),
        ]);

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(mb_strtolower((string) $request->input('username')).'|'.$request->ip()));
        // Assistant documentaire : limite le coût et les abus (par compte).
        RateLimiter::for('assistant', fn (Request $request) => [
            Limit::perMinute(10)->by('assistant:'.$request->user()?->id),
            Limit::perDay(200)->by('assistant-day:'.$request->user()?->id),
        ]);
    }
}
