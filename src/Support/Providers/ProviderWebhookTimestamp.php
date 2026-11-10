<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Support\Providers;

/** Rejects signed webhooks outside the configured window, so a captured request cannot be replayed later. */
final class ProviderWebhookTimestamp
{
    public static function isFresh(int $timestamp): bool
    {
        return abs(now()->getTimestamp() - $timestamp) <= self::toleranceSeconds();
    }

    /** SNS keeps retrying with the original publish time, so a short outage must not lose its events. */
    public static function isFreshForSns(int $timestamp): bool
    {
        return abs(now()->getTimestamp() - $timestamp) <= self::snsToleranceSeconds();
    }

    public static function toleranceSeconds(): int
    {
        $tolerance = config('capell-email-studio.webhook_tolerance_seconds', 300);

        return is_numeric($tolerance) ? max(1, (int) $tolerance) : 300;
    }

    public static function snsToleranceSeconds(): int
    {
        $tolerance = config('capell-email-studio.sns_tolerance_seconds', 86400);

        return is_numeric($tolerance) ? max(1, (int) $tolerance) : 86400;
    }
}
