<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Http\Controllers;

use App\Domain\Marketing\Support\CampaignTracking;
use App\Domain\Marketing\Support\MessageEvents;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantDatabase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Throwable;

final class PublicCampaignTrackingController
{
    public function __construct(private readonly TenantDatabase $database) {}

    public function open(Request $request, string $token): Response
    {
        $opened = CampaignTracking::opened($token);

        if ($opened !== null) {
            $this->record($opened[0], fn (MessageEvents $events) => $events->open('campaign', $opened[1], CampaignTracking::automated($request->userAgent()), Carbon::now()->utc()));
        }

        return $this->pixel();
    }

    public function click(Request $request, string $token): RedirectResponse
    {
        [$tenant, $recipient, $index] = CampaignTracking::clicked($token) ?? throw ApiException::notFound('El enlace no es válido.');

        return $this->redirect($tenant, 'campaign', $recipient, $index, $request);
    }

    public function messageOpen(Request $request, string $token): Response
    {
        $opened = CampaignTracking::messageOpened($token);

        if ($opened !== null) {
            [$source, $tenant, $message] = $opened;
            $this->record($tenant, fn (MessageEvents $events) => $events->open($source, $message, CampaignTracking::automated($request->userAgent()), Carbon::now()->utc()));
        }

        return $this->pixel();
    }

    public function messageClick(Request $request, string $token): RedirectResponse
    {
        [$source, $tenant, $message, $index] = CampaignTracking::messageClicked($token) ?? throw ApiException::notFound('El enlace no es válido.');

        return $this->redirect($tenant, $source, $message, $index, $request);
    }

    private function redirect(string $tenant, string $source, string $message, int $index, Request $request): RedirectResponse
    {
        $target = $this->database->run($tenant, fn (): ?string => app(MessageEvents::class)->click($source, $message, $index, CampaignTracking::automated($request->userAgent()), Carbon::now()->utc()));

        return redirect()->away($target ?? throw ApiException::notFound('El enlace no es válido.'), 302);
    }

    private function record(string $tenant, callable $callback): void
    {
        try {
            $this->database->run($tenant, fn () => $callback(app(MessageEvents::class)));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function pixel(): Response
    {
        return response((string) base64_decode(CampaignTracking::PIXEL), 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
        ]);
    }
}
