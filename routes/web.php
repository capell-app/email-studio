<?php

declare(strict_types=1);

use Capell\EmailStudio\Webhooks\EmailStudioWebhookProvider;
use Illuminate\Support\Facades\Route;

$prefix = config('capell-email-studio.public_route_prefix', 'mail');
$prefix = is_string($prefix) && $prefix !== '' ? trim($prefix, '/') : 'mail';
$perMinute = config('capell-email-studio.webhook_rate_limit', 120);

// Core's receiver verifies, stores and deduplicates each delivery; the token in the URL names the profile.
Route::capellWebhook($prefix . '/provider-events/{token}', EmailStudioWebhookProvider::class, is_numeric($perMinute) ? max(1, (int) $perMinute) : 120)
    ->name('capell-email-studio.provider-events');
