# Extension and action examples

<!-- Maintained by scripts/generate-package-readmes.php -->

Use the action functions with records and Data objects supplied by your application.
They pass each argument to the package operation and return its result.

These adapters show container registration. Use the owning package registry when
a contract requires contributor discovery.

Contract adapters wrap an existing implementation. Call their registration function
from your service provider with that implementation; tagged contracts keep their declared tag.
Resolve the backend by its concrete class before registration so the replacement contract
does not resolve itself. Static contract metadata uses one backend class per adapter.

## Contract `Capell\EmailStudio\Contracts\CapturesEmailTemplateThemeScreenshots`

<!-- example: contract Capell\EmailStudio\Contracts\CapturesEmailTemplateThemeScreenshots -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\EmailStudio;

final class CapturesEmailTemplateThemeScreenshotsAdapter implements \Capell\EmailStudio\Contracts\CapturesEmailTemplateThemeScreenshots
{
    public function __construct(private readonly \Capell\EmailStudio\Contracts\CapturesEmailTemplateThemeScreenshots $backend) {}

    #[\Override]
    public function capture(\Capell\EmailStudio\Models\EmailTemplateTheme $theme): ?string
    {
        return $this->backend->capture($theme);
    }
}

function registerCapturesEmailTemplateThemeScreenshotsAdapter(\Capell\EmailStudio\Contracts\CapturesEmailTemplateThemeScreenshots $backend): void
{
    app()->bind(CapturesEmailTemplateThemeScreenshotsAdapter::class, static fn (): CapturesEmailTemplateThemeScreenshotsAdapter => new CapturesEmailTemplateThemeScreenshotsAdapter($backend));
    app()->bind(\Capell\EmailStudio\Contracts\CapturesEmailTemplateThemeScreenshots::class, CapturesEmailTemplateThemeScreenshotsAdapter::class);
}
```

## Contract `Capell\EmailStudio\Contracts\EmailProviderAdapter`

<!-- example: contract Capell\EmailStudio\Contracts\EmailProviderAdapter -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\EmailStudio;

final class EmailProviderAdapterAdapter implements \Capell\EmailStudio\Contracts\EmailProviderAdapter, \Capell\EmailStudio\Contracts\NormalizesProviderWebhookBatches, \Capell\EmailStudio\Contracts\TracksProcessedProviderWebhooks, \Capell\EmailStudio\Contracts\VerifiesProviderWebhooks
{
    public function __construct(private readonly \Capell\EmailStudio\Contracts\EmailProviderAdapter&\Capell\EmailStudio\Contracts\NormalizesProviderWebhookBatches&\Capell\EmailStudio\Contracts\TracksProcessedProviderWebhooks&\Capell\EmailStudio\Contracts\VerifiesProviderWebhooks $backend) {}

    #[\Override]
    public function hasProcessedWebhook(array $payload): bool
    {
        return $this->backend->hasProcessedWebhook($payload);
    }

    #[\Override]
    public function markWebhookProcessed(array $payload): void
    {
        $this->backend->markWebhookProcessed($payload);
    }

    #[\Override]
    public function normalizeInboundReply(array $payload, array $headers = []): \Capell\EmailStudio\Data\InboundEmailReplyData
    {
        return $this->backend->normalizeInboundReply($payload, $headers);
    }

    #[\Override]
    public function normalizeWebhookEvents(array $payload, array $headers = []): array
    {
        return $this->backend->normalizeWebhookEvents($payload, $headers);
    }

    #[\Override]
    public function normalizeWebhookPayload(array $payload, array $headers = []): \Capell\EmailStudio\Data\ProviderWebhookEventData
    {
        return $this->backend->normalizeWebhookPayload($payload, $headers);
    }

    #[\Override]
    public function send(\Capell\EmailStudio\Models\EmailMessage $message): \Capell\EmailStudio\Data\ProviderSendResultData
    {
        return $this->backend->send($message);
    }

    #[\Override]
    public function verifyWebhook(\Capell\EmailStudio\Models\EmailProfile $profile, string $payload, array $headers): bool
    {
        return $this->backend->verifyWebhook($profile, $payload, $headers);
    }
}

function registerEmailProviderAdapterAdapter(\Capell\EmailStudio\Enums\EmailProviderType $provider, \Capell\EmailStudio\Contracts\EmailProviderAdapter&\Capell\EmailStudio\Contracts\NormalizesProviderWebhookBatches&\Capell\EmailStudio\Contracts\TracksProcessedProviderWebhooks&\Capell\EmailStudio\Contracts\VerifiesProviderWebhooks $backend): void
{
    app()->bind(EmailProviderAdapterAdapter::class, static fn (): EmailProviderAdapterAdapter => new EmailProviderAdapterAdapter($backend));
    // Register after EmailStudioServiceProvider; pass a backend supporting all webhook capabilities (for example SES).
    app(\Capell\EmailStudio\Support\EmailProviderRegistry::class)->register($provider, app(EmailProviderAdapterAdapter::class));
}
```

## Contract `Capell\EmailStudio\Contracts\NormalizesProviderWebhookBatches`

<!-- example: contract Capell\EmailStudio\Contracts\NormalizesProviderWebhookBatches -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\EmailStudio;

final class NormalizesProviderWebhookBatchesAdapter implements \Capell\EmailStudio\Contracts\EmailProviderAdapter, \Capell\EmailStudio\Contracts\NormalizesProviderWebhookBatches, \Capell\EmailStudio\Contracts\TracksProcessedProviderWebhooks, \Capell\EmailStudio\Contracts\VerifiesProviderWebhooks
{
    public function __construct(private readonly \Capell\EmailStudio\Contracts\EmailProviderAdapter&\Capell\EmailStudio\Contracts\NormalizesProviderWebhookBatches&\Capell\EmailStudio\Contracts\TracksProcessedProviderWebhooks&\Capell\EmailStudio\Contracts\VerifiesProviderWebhooks $backend) {}

    #[\Override]
    public function hasProcessedWebhook(array $payload): bool
    {
        return $this->backend->hasProcessedWebhook($payload);
    }

    #[\Override]
    public function markWebhookProcessed(array $payload): void
    {
        $this->backend->markWebhookProcessed($payload);
    }

    #[\Override]
    public function normalizeInboundReply(array $payload, array $headers = []): \Capell\EmailStudio\Data\InboundEmailReplyData
    {
        return $this->backend->normalizeInboundReply($payload, $headers);
    }

    #[\Override]
    public function normalizeWebhookEvents(array $payload, array $headers = []): array
    {
        return $this->backend->normalizeWebhookEvents($payload, $headers);
    }

    #[\Override]
    public function normalizeWebhookPayload(array $payload, array $headers = []): \Capell\EmailStudio\Data\ProviderWebhookEventData
    {
        return $this->backend->normalizeWebhookPayload($payload, $headers);
    }

    #[\Override]
    public function send(\Capell\EmailStudio\Models\EmailMessage $message): \Capell\EmailStudio\Data\ProviderSendResultData
    {
        return $this->backend->send($message);
    }

    #[\Override]
    public function verifyWebhook(\Capell\EmailStudio\Models\EmailProfile $profile, string $payload, array $headers): bool
    {
        return $this->backend->verifyWebhook($profile, $payload, $headers);
    }
}

function registerNormalizesProviderWebhookBatchesAdapter(\Capell\EmailStudio\Enums\EmailProviderType $provider, \Capell\EmailStudio\Contracts\EmailProviderAdapter&\Capell\EmailStudio\Contracts\NormalizesProviderWebhookBatches&\Capell\EmailStudio\Contracts\TracksProcessedProviderWebhooks&\Capell\EmailStudio\Contracts\VerifiesProviderWebhooks $backend): void
{
    app()->bind(NormalizesProviderWebhookBatchesAdapter::class, static fn (): NormalizesProviderWebhookBatchesAdapter => new NormalizesProviderWebhookBatchesAdapter($backend));
    // Register after EmailStudioServiceProvider; pass a backend supporting all webhook capabilities (for example SES).
    app(\Capell\EmailStudio\Support\EmailProviderRegistry::class)->register($provider, app(NormalizesProviderWebhookBatchesAdapter::class));
}
```

## Contract `Capell\EmailStudio\Contracts\TracksProcessedProviderWebhooks`

<!-- example: contract Capell\EmailStudio\Contracts\TracksProcessedProviderWebhooks -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\EmailStudio;

final class TracksProcessedProviderWebhooksAdapter implements \Capell\EmailStudio\Contracts\EmailProviderAdapter, \Capell\EmailStudio\Contracts\NormalizesProviderWebhookBatches, \Capell\EmailStudio\Contracts\TracksProcessedProviderWebhooks, \Capell\EmailStudio\Contracts\VerifiesProviderWebhooks
{
    public function __construct(private readonly \Capell\EmailStudio\Contracts\EmailProviderAdapter&\Capell\EmailStudio\Contracts\NormalizesProviderWebhookBatches&\Capell\EmailStudio\Contracts\TracksProcessedProviderWebhooks&\Capell\EmailStudio\Contracts\VerifiesProviderWebhooks $backend) {}

    #[\Override]
    public function hasProcessedWebhook(array $payload): bool
    {
        return $this->backend->hasProcessedWebhook($payload);
    }

    #[\Override]
    public function markWebhookProcessed(array $payload): void
    {
        $this->backend->markWebhookProcessed($payload);
    }

    #[\Override]
    public function normalizeInboundReply(array $payload, array $headers = []): \Capell\EmailStudio\Data\InboundEmailReplyData
    {
        return $this->backend->normalizeInboundReply($payload, $headers);
    }

    #[\Override]
    public function normalizeWebhookEvents(array $payload, array $headers = []): array
    {
        return $this->backend->normalizeWebhookEvents($payload, $headers);
    }

    #[\Override]
    public function normalizeWebhookPayload(array $payload, array $headers = []): \Capell\EmailStudio\Data\ProviderWebhookEventData
    {
        return $this->backend->normalizeWebhookPayload($payload, $headers);
    }

    #[\Override]
    public function send(\Capell\EmailStudio\Models\EmailMessage $message): \Capell\EmailStudio\Data\ProviderSendResultData
    {
        return $this->backend->send($message);
    }

    #[\Override]
    public function verifyWebhook(\Capell\EmailStudio\Models\EmailProfile $profile, string $payload, array $headers): bool
    {
        return $this->backend->verifyWebhook($profile, $payload, $headers);
    }
}

function registerTracksProcessedProviderWebhooksAdapter(\Capell\EmailStudio\Enums\EmailProviderType $provider, \Capell\EmailStudio\Contracts\EmailProviderAdapter&\Capell\EmailStudio\Contracts\NormalizesProviderWebhookBatches&\Capell\EmailStudio\Contracts\TracksProcessedProviderWebhooks&\Capell\EmailStudio\Contracts\VerifiesProviderWebhooks $backend): void
{
    app()->bind(TracksProcessedProviderWebhooksAdapter::class, static fn (): TracksProcessedProviderWebhooksAdapter => new TracksProcessedProviderWebhooksAdapter($backend));
    // Register after EmailStudioServiceProvider; pass a backend supporting all webhook capabilities (for example SES).
    app(\Capell\EmailStudio\Support\EmailProviderRegistry::class)->register($provider, app(TracksProcessedProviderWebhooksAdapter::class));
}
```

## Contract `Capell\EmailStudio\Contracts\VerifiesProviderWebhooks`

<!-- example: contract Capell\EmailStudio\Contracts\VerifiesProviderWebhooks -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\EmailStudio;

final class VerifiesProviderWebhooksAdapter implements \Capell\EmailStudio\Contracts\EmailProviderAdapter, \Capell\EmailStudio\Contracts\NormalizesProviderWebhookBatches, \Capell\EmailStudio\Contracts\TracksProcessedProviderWebhooks, \Capell\EmailStudio\Contracts\VerifiesProviderWebhooks
{
    public function __construct(private readonly \Capell\EmailStudio\Contracts\EmailProviderAdapter&\Capell\EmailStudio\Contracts\NormalizesProviderWebhookBatches&\Capell\EmailStudio\Contracts\TracksProcessedProviderWebhooks&\Capell\EmailStudio\Contracts\VerifiesProviderWebhooks $backend) {}

    #[\Override]
    public function hasProcessedWebhook(array $payload): bool
    {
        return $this->backend->hasProcessedWebhook($payload);
    }

    #[\Override]
    public function markWebhookProcessed(array $payload): void
    {
        $this->backend->markWebhookProcessed($payload);
    }

    #[\Override]
    public function normalizeInboundReply(array $payload, array $headers = []): \Capell\EmailStudio\Data\InboundEmailReplyData
    {
        return $this->backend->normalizeInboundReply($payload, $headers);
    }

    #[\Override]
    public function normalizeWebhookEvents(array $payload, array $headers = []): array
    {
        return $this->backend->normalizeWebhookEvents($payload, $headers);
    }

    #[\Override]
    public function normalizeWebhookPayload(array $payload, array $headers = []): \Capell\EmailStudio\Data\ProviderWebhookEventData
    {
        return $this->backend->normalizeWebhookPayload($payload, $headers);
    }

    #[\Override]
    public function send(\Capell\EmailStudio\Models\EmailMessage $message): \Capell\EmailStudio\Data\ProviderSendResultData
    {
        return $this->backend->send($message);
    }

    #[\Override]
    public function verifyWebhook(\Capell\EmailStudio\Models\EmailProfile $profile, string $payload, array $headers): bool
    {
        return $this->backend->verifyWebhook($profile, $payload, $headers);
    }
}

function registerVerifiesProviderWebhooksAdapter(\Capell\EmailStudio\Enums\EmailProviderType $provider, \Capell\EmailStudio\Contracts\EmailProviderAdapter&\Capell\EmailStudio\Contracts\NormalizesProviderWebhookBatches&\Capell\EmailStudio\Contracts\TracksProcessedProviderWebhooks&\Capell\EmailStudio\Contracts\VerifiesProviderWebhooks $backend): void
{
    app()->bind(VerifiesProviderWebhooksAdapter::class, static fn (): VerifiesProviderWebhooksAdapter => new VerifiesProviderWebhooksAdapter($backend));
    // Register after EmailStudioServiceProvider; pass a backend supporting all webhook capabilities (for example SES).
    app(\Capell\EmailStudio\Support\EmailProviderRegistry::class)->register($provider, app(VerifiesProviderWebhooksAdapter::class));
}
```

## Action `activateTemplateVariant`

<!-- example: action activateTemplateVariant -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\EmailStudio;

function runActivateTemplateVariant(\Capell\EmailStudio\Models\EmailTemplateVariant $variant, ?int $approvedBy = null): \Capell\EmailStudio\Models\EmailTemplateVariant
{
    return \Capell\EmailStudio\Actions\ActivateEmailTemplateVariantAction::run($variant, $approvedBy);
}
```

## Action `applyMailTrackerSettings`

<!-- example: action applyMailTrackerSettings -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\EmailStudio;

function runApplyMailTrackerSettings(bool $readStoredSettings = true): void
{
    \Capell\EmailStudio\Actions\ApplyMailTrackerSettingsAction::run($readStoredSettings);
}
```

## Action `captureTemplateThemeScreenshot`

<!-- example: action captureTemplateThemeScreenshot -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\EmailStudio;

function runCaptureTemplateThemeScreenshot(\Capell\EmailStudio\Models\EmailTemplateTheme $theme): \Capell\EmailStudio\Models\EmailTemplateTheme
{
    return \Capell\EmailStudio\Actions\CaptureEmailTemplateThemeScreenshotAction::run($theme);
}
```

## Action `createTemplateOverride`

<!-- example: action createTemplateOverride -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\EmailStudio;

function runCreateTemplateOverride(string $templateKey, ?int $siteId = null, string $siteScopeKey = 'global', ?string $locale = null, ?int $emailProfileId = null): \Capell\EmailStudio\Models\EmailTemplateVariant
{
    return \Capell\EmailStudio\Actions\CreateEmailTemplateOverrideAction::run($templateKey, $siteId, $siteScopeKey, $locale, $emailProfileId);
}
```

## Action `install`

<!-- example: action install -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\EmailStudio;

function runInstall(\Capell\Core\Data\PackageData $package, array $arguments = [], ?\Capell\Core\Contracts\ProgressReporter $reporter = null): void
{
    \Capell\EmailStudio\Actions\InstallEmailStudioPackageAction::run($package, $arguments, $reporter);
}
```

## Action `purgeTrackedEmails`

<!-- example: action purgeTrackedEmails -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\EmailStudio;

function runPurgeTrackedEmails(?int $retentionDays = null, bool $dryRun = false): \Capell\EmailStudio\Data\TrackedEmailPurgeResultData
{
    return \Capell\EmailStudio\Actions\PurgeTrackedEmailsAction::run($retentionDays, $dryRun);
}
```

## Action `recordProviderEvent`

<!-- example: action recordProviderEvent -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\EmailStudio;

function runRecordProviderEvent(\Capell\EmailStudio\Models\EmailProfile $profile, \Capell\EmailStudio\Data\ProviderWebhookEventData $eventData, ?\Carbon\CarbonImmutable $occurredAt = null): ?\Capell\EmailStudio\Models\EmailEvent
{
    return \Capell\EmailStudio\Actions\RecordProviderEventAction::run($profile, $eventData, $occurredAt);
}
```

## Action `renderStaticTemplateDefinition`

<!-- example: action renderStaticTemplateDefinition -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\EmailStudio;

function runRenderStaticTemplateDefinition(\Capell\EmailStudio\Data\EmailTemplateDefinitionData $definition, \Capell\EmailStudio\Data\EmailContextData $context): \Capell\EmailStudio\Data\RenderedEmailData
{
    return \Capell\EmailStudio\Actions\RenderEmailTemplateDefinitionAction::run($definition, $context);
}
```

## Action `sendTemplateTest`

<!-- example: action sendTemplateTest -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\EmailStudio;

function runSendTemplateTest(string $templateKey, string $recipientEmail, ?string $recipientName = null, ?array $variables = null, ?int $siteId = null, string $siteScopeKey = 'global', ?string $locale = null, ?int $emailProfileId = null, ?int $variantId = null): \Capell\EmailStudio\Models\EmailMessage
{
    return \Capell\EmailStudio\Actions\SendEmailTemplateTestAction::run($templateKey, $recipientEmail, $recipientName, $variables, $siteId, $siteScopeKey, $locale, $emailProfileId, $variantId);
}
```
