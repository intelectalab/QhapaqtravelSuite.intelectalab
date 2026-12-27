<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Admin\Listeners\PublishOperationalWebhooks;
use App\Domain\Admin\Listeners\QueueWebhookDeliveries;
use App\Domain\Admin\Support\ApiCallCounter;
use App\Domain\Admin\Support\CacheApiCallCounter;
use App\Domain\Admin\Support\RedisApiCallCounter;
use App\Domain\Booking\Events\ReservationCancelled;
use App\Domain\Booking\Events\ReservationConfirmed;
use App\Domain\Booking\Listeners\NotifyReservationConfirmed;
use App\Domain\Booking\Listeners\SettleInTripOffer;
use App\Domain\Catalog\Listeners\ConsumeAllotmentOnServiceChange;
use App\Domain\Crm\Events\SalesTargetClosed;
use App\Domain\Finance\Events\PaymentApplied;
use App\Domain\Finance\Listeners\CreateTargetBonus;
use App\Domain\Finance\Listeners\TreasurySyncListener;
use App\Domain\Growth\Listeners\FlagOtaCancellation;
use App\Domain\Growth\Listeners\QueueOtaAvailabilityPush;
use App\Domain\Iam\Models\AccessToken;
use App\Domain\Operations\Listeners\CreateTravelDocChecklist;
use App\Domain\Operations\Listeners\SyncSharedDepartures;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Data\SensitiveModels;
use App\Domain\Shared\Outbox\OutboxMessagePublished;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Tracking\Listeners\RecordOrderPurchase;
use App\Http\Middleware\ThrottleByRoute;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ThrottleRequests::class, ThrottleByRoute::class);
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(ProductName::class);
        $this->app->singleton(ApiCallCounter::class, fn (): ApiCallCounter => config('cache.default') === 'redis' ? new RedisApiCallCounter : new CacheApiCallCounter);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        $this->freezeBusinessDay();
        SensitiveModels::register();
        require base_path('routes/channels.php');
        Event::listen(ReservationConfirmed::class, NotifyReservationConfirmed::class);
        Event::listen(ReservationConfirmed::class, CreateTravelDocChecklist::class);
        Event::listen(SyncSharedDepartures::EVENTS, SyncSharedDepartures::class);
        Event::listen(ConsumeAllotmentOnServiceChange::EVENTS, ConsumeAllotmentOnServiceChange::class);
        Event::listen(TreasurySyncListener::EVENTS, TreasurySyncListener::class);
        Event::listen(OutboxMessagePublished::class, QueueWebhookDeliveries::class);
        Event::listen(PublishOperationalWebhooks::EVENTS, PublishOperationalWebhooks::class);
        Event::listen(SalesTargetClosed::class, CreateTargetBonus::class);
        Event::listen(PaymentApplied::class, SettleInTripOffer::class);
        Event::listen(PaymentApplied::class, RecordOrderPurchase::class);
        Event::listen(QueueOtaAvailabilityPush::EVENTS, QueueOtaAvailabilityPush::class);
        Event::listen(ReservationCancelled::class, FlagOtaCancellation::class);
        Sanctum::usePersonalAccessTokenModel(AccessToken::class);
        Sanctum::authenticateAccessTokensUsing(fn ($token, bool $isValid): bool => $isValid && (! method_exists($token->tokenable, 'isActive') || $token->tokenable->isActive()));

        $tenantKey = fn (Request $request): string => 't:'.app(TenantContext::class)->id().':u:'
            .($request->user()?->getAuthIdentifier() ?? $request->ip());

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($tenantKey($request)));

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));

        RateLimiter::for('mfa', fn (Request $request) => Limit::perMinute(5)
            ->by('mfa|'.($request->user()?->getMorphClass() ?? 'ip').':'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('exports', fn (Request $request) => Limit::perHour(10)->by($tenantKey($request)));

        RateLimiter::for('public-bookings', fn (Request $request) => Limit::perMinute(10)
            ->by('bookings|'.app(TenantContext::class)->id().'|'.$request->ip()));

        RateLimiter::for('public', fn (Request $request) => Limit::perMinute(600)
            ->by((string) $request->header('X-KipuControl-Key').'|'.$request->ip()));
    }

    private function freezeBusinessDay(): void
    {
        $day = config('demo.frozen_today');

        if ($this->app->isProduction() || ! is_string($day) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1) {
            return;
        }

        $now = CarbonImmutable::parse($day.' '.CarbonImmutable::now('America/Lima')->format('H:i:s'), 'America/Lima');
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);
    }
}
