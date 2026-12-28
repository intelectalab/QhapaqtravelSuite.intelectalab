<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Mail;

use App\Domain\Marketing\Support\CampaignTracking;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Support\ProductLogo;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Shared\Tenancy\TenantDatabase;
use App\Domain\Site\Support\SiteLogo;
use Symfony\Component\Mime\Email;
use Throwable;

final class MailFrame
{
    public const HEADER = 'X-Kipu-Agency-Id';

    private const CID = 'membrete';

    public static function platform(Email $email): Email
    {
        $bytes = ProductLogo::bytes();

        return self::apply($email, ProductName::current()->name(), $bytes === null ? null : [$bytes, ProductLogo::MIME]);
    }

    public static function agency(Email $email, string $name, ?string $agencyId = null): Email
    {
        return self::apply($email, $name, self::agencyLogo($agencyId));
    }

    public static function agencyIdOf(Email $email): ?string
    {
        $value = trim((string) $email->getHeaders()->get(self::HEADER)?->getBodyAsString());
        $email->getHeaders()->remove(self::HEADER);

        return $value === '' ? null : $value;
    }

    private static function apply(Email $email, string $name, ?array $logo): Email
    {
        $html = $email->getHtmlBody();

        if (! is_string($html) || ! str_starts_with($html, CampaignTracking::OPENING) || ($logo === null && trim($name) === '')) {
            return $email;
        }

        if ($logo !== null) {
            $email->embed($logo[0], self::CID, $logo[1]);
        }

        $mark = $logo === null
            ? '<strong style="font-size:16px;color:#16182a">'.e($name).'</strong>'
            : '<img src="cid:'.self::CID.'" alt="'.e($name).'" height="30" style="display:block;border:0;height:30px;width:auto;max-width:220px">';

        return $email->html(CampaignTracking::OPENING.'<div style="margin:0 0 18px;padding:0 0 14px;border-bottom:1px solid #eceef2">'.$mark.'</div>'.substr($html, strlen(CampaignTracking::OPENING)));
    }

    private static function agencyLogo(?string $agencyId): ?array
    {
        try {
            $uri = self::withAgency($agencyId, fn (): ?string => app(SiteLogo::class)->dataUri());
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        if ($uri === null || preg_match('/^data:([^;]+);base64,(.+)$/s', $uri, $parts) !== 1 || str_contains($parts[1], 'svg')) {
            return null;
        }

        return [(string) base64_decode($parts[2]), $parts[1]];
    }

    private static function withAgency(?string $agencyId, callable $read): ?string
    {
        $context = app(TenantContext::class);

        if ($agencyId === null || $context->id() === $agencyId) {
            return $read();
        }

        $previous = $context->id();

        try {
            return app(TenantDatabase::class)->run($agencyId, function () use ($context, $agencyId, $read): ?string {
                $tenant = Tenant::query()->find($agencyId);

                if ($tenant === null) {
                    return null;
                }

                $context->set($tenant);

                return $read();
            });
        } finally {
            $previous === null ? $context->clear() : $context->set($previous);
        }
    }
}
