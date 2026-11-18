# Templates And Providers

Email Studio separates template registration, message creation, provider delivery, and provider adapter normalisation. Package code should call Actions and registries rather than creating message rows by hand.

## Register a Template

Use `EmailTemplateRegistry::registerDefinition()` from a service provider when another package needs a static fallback template available to editors. Static definitions should point at package-owned Blade views or literal bodies; database template rows are customisations, not the source of truth.

```php
use Capell\EmailStudio\Data\EmailTemplateDefinitionData;
use Capell\EmailStudio\Data\EmailTemplateVariableData;
use Capell\EmailStudio\Support\EmailTemplateRegistry;

$this->app->afterResolving(EmailTemplateRegistry::class, static function (EmailTemplateRegistry $registry): void {
    $registry->registerDefinition(new EmailTemplateDefinitionData(
        key: 'access-approved',
        packageName: 'capell-app/access-gate',
        name: 'Access approved',
        description: 'Sent when an access request is approved.',
        variables: [
            new EmailTemplateVariableData(name: 'name', label: 'Recipient name', sampleValue: 'Sam Editor'),
            new EmailTemplateVariableData(name: 'claim_url', label: 'Claim URL', sampleValue: 'https://example.test/access/claim/token'),
            new EmailTemplateVariableData(name: 'config.app.name', label: 'App name', required: false),
        ],
        defaultLocale: 'en',
        subject: 'Your access request was approved',
        previewText: 'Claim access to {{ config.app.name }}.',
        htmlView: 'capell-access-gate::emails.access-approved',
        text: "Hi {{ name }},\n\nClaim access: {{ claim_url }}",
        defaultThemeKey: 'default',
    ));
});
```

The registry persists registration metadata through `RegisterEmailTemplateAction`. Keep the key stable; editors may already have variants attached to it. The legacy `register()` method is metadata-only compatibility. It makes templates discoverable but does not provide a static render fallback.

Resolution order is:

1. Active database variant for the requested site scope and locale.
2. Active global database variant for the locale.
3. Registered static definition for the locale, then its default locale.
4. Existing Email Studio rendering exception when no renderable template exists.

Variables are explicit. Declare flat names such as `name` or dot-path names such as `customer.name`; Email Studio renders only values supplied in the variables array or Data payload. Config variables must be declared as `config.*` and allow-listed in Email Studio settings, with secrets excluded by default.

## Send an Email

Use `SendEmailAction` with `SendEmailData`. It resolves the profile, approved template, matching variant, suppression status, recipients, queue, and rendered body.

```php
use Capell\EmailStudio\Actions\SendEmailAction;
use Capell\EmailStudio\Data\EmailAddressData;
use Capell\EmailStudio\Data\EmailHeaderData;
use Capell\EmailStudio\Data\SendEmailData;
use Spatie\LaravelData\DataCollection;

$message = SendEmailAction::run(new SendEmailData(
    templateKey: 'access-approved',
    to: EmailAddressData::collect([
        new EmailAddressData(email: 'sam@example.test', name: 'Sam Editor'),
    ], DataCollection::class),
    cc: EmailAddressData::collect([], DataCollection::class),
    bcc: EmailAddressData::collect([], DataCollection::class),
    siteId: 1,
    siteScopeKey: 'global',
    emailProfileId: null,
    variables: [
        'name' => 'Sam Editor',
        'claim_url' => 'https://example.test/access/claim/token',
    ],
    headers: EmailHeaderData::collect([], DataCollection::class),
    triggeredByType: null,
    triggeredById: null,
));
```

If the constructor shape changes, update this example with the data class.

## Preview and test saved drafts

The template library's **Preview live template** and **Send test** use normal active/static resolution. In **Template Variants**, save a draft and use **Preview draft** or **Send draft test** to inspect that specific version without activating it. These actions use its locale, sample variables, theme and selected delivery profile. Activation remains a separate, explicit operation.

`SendEmailTemplateTestAction` sends synchronously to the explicit test To address only; template CC/BCC are excluded. Its optional trailing `variantId` selects a saved draft and requires update permission for that variant. Supply the matching template key, site identity and locale: stale, retired, foreign or mismatched variants are rejected. Ordinary `SendEmailAction` calls retain active-only resolution and configured CC/BCC.

The optional `SendEmailData::testRecipientsOnly` flag confines both persisted recipients and the provider payload to explicit To recipients. `testVariantId` is valid only for synchronous, confined tests and undergoes the same draft authorisation checks. These fields are not stored or serialised into queued jobs; existing queued messages continue to deliver their already persisted content and recipients.

Test notifications report provider acceptance, partial acceptance, failure, suppression or pending/uncertain state using safe guidance rather than raw provider errors. An authorised operator can follow the delivery-record link. Provider acceptance does not establish inbox delivery. For a missing message, start with **Delivery messages** and its recipient/status filters; **Sent emails** supplies Mail Tracker engagement and optional stored content only where the host mail transport is tracked.

## Register a Provider Adapter

Email Studio ships adapters for SMTP, Postmark, Mailgun, Amazon SES and Resend. Each sends through the matching Laravel mailer (set `provider_settings.mailer` to use another name) and reads that provider's own webhook format. Set the credentials in the delivery profile form; the keys below are where they are stored:

| Provider        | Webhook verification (`provider_settings`)                                                                                                             | Notes                                                                                                                                                                                                                               |
| --------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Postmark        | `webhook_username` and `webhook_password` for HTTP basic auth                                                                                          | A bounce suppresses the address only when Postmark marks it inactive or reports a hard bounce; soft and transient bounces are recorded as delayed delivery. A subscription change that stops sending is recorded as an unsubscribe. |
| Mailgun         | `webhook_signing_key`; the signed timestamp must be recent                                                                                             | `failed` with temporary severity is a delay; permanent severity is a bounce.                                                                                                                                                        |
| Amazon SES      | `sns_topic_arn`; each SNS message is checked against Amazon's signing certificate                                                                      | Subscribe the endpoint to the topic: Email Studio confirms the subscription itself. Only a `Permanent` bounce suppresses; one bounce or complaint can name several recipients.                                                      |
| Resend          | `webhook_secret` (`whsec_…`); Svix signature and timestamp                                                                                             | A `Transient` bounce is a delay.                                                                                                                                                                                                    |
| SMTP and custom | `webhook_secret`; send `X-Capell-Email-Studio-Timestamp` (Unix seconds) and `X-Capell-Email-Studio-Signature`, the hex HMAC-SHA256 of `timestamp.body` |                                                                                                                                                                                                                                     |

Only a permanent bounce or a complaint creates a suppression, because a suppression also blocks password resets and receipts. An unsubscribe is recorded as an event only. Event types Email Studio does not recognise are acknowledged and ignored rather than recorded as sent.

Upgrading: the generic webhook signature is now the hex HMAC-SHA256 of `timestamp.body`, with the timestamp in `X-Capell-Email-Studio-Timestamp` (Unix seconds). An integration that signs only the body, or omits the header, receives a 401, and so does a request more than `webhook_tolerance_seconds` from the current time. Replay protection for SES and Mailgun is kept in the application cache, so production needs a cache driver shared by every server (Redis, database or Memcached); a per-server cache only ignores replays that reach the server that processed the original.

Provider adapters implement `EmailProviderAdapter`. They handle outbound delivery and normalise provider webhook payloads. An adapter with its own signature scheme also implements `VerifiesProviderWebhooks`, and one whose webhook can report several recipients implements `NormalizesProviderWebhookBatches`. Email Studio exposes a throttled provider-event endpoint for each configured delivery profile; it resolves the profile token, validates the provider credential, records the normalised event idempotently, updates the matching recipient status, and suppresses bounced or complained addresses. Inbound-reply normalisers and storage are available for provider integrations, but this package does not expose an inbound-reply ingestion route.

```php
use Capell\EmailStudio\Contracts\EmailProviderAdapter;
use Capell\EmailStudio\Data\InboundEmailReplyData;
use Capell\EmailStudio\Data\ProviderSendResultData;
use Capell\EmailStudio\Data\ProviderWebhookEventData;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Support\EmailProviderRegistry;

final class DemoEmailProviderAdapter implements EmailProviderAdapter
{
    public function send(EmailMessage $message): ProviderSendResultData
    {
        return new ProviderSendResultData(successful: true);
    }

    public function normalizeWebhookPayload(array $payload, array $headers = []): ProviderWebhookEventData
    {
        return new ProviderWebhookEventData(
            provider: 'demo',
            eventType: (string) ($payload['event'] ?? 'delivered'),
            providerMessageId: isset($payload['message_id']) ? (string) $payload['message_id'] : null,
            recipientEmail: isset($payload['email']) ? (string) $payload['email'] : null,
            payload: $payload,
        );
    }

    public function normalizeInboundReply(array $payload, array $headers = []): InboundEmailReplyData
    {
        return new InboundEmailReplyData(
            provider: 'demo',
            providerMessageId: isset($payload['message_id']) ? (string) $payload['message_id'] : null,
            fromEmail: (string) ($payload['from_email'] ?? ''),
            fromName: isset($payload['from_name']) ? (string) $payload['from_name'] : null,
            subject: isset($payload['subject']) ? (string) $payload['subject'] : null,
            textBody: isset($payload['text']) ? (string) $payload['text'] : null,
            htmlBody: isset($payload['html']) ? (string) $payload['html'] : null,
            payload: $payload,
        );
    }
}

$this->app->afterResolving(EmailProviderRegistry::class, static function (EmailProviderRegistry $registry): void {
    $registry->register(EmailProviderType::Fake, new DemoEmailProviderAdapter);
});
```

Use a new `EmailProviderType` case before registering a real provider. The `Fake` case is for local/test behaviour.

## Config Keys

| Key                                                | Use                                                                                                                                                                                                                                                                                                                                                                           |
| -------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `capell-email-studio.default_provider`             | Provider used when an email profile does not override it.                                                                                                                                                                                                                                                                                                                     |
| `capell-email-studio.queue`                        | Queue used by `SendEmailJob`. Can be set with `CAPELL_EMAIL_STUDIO_QUEUE`.                                                                                                                                                                                                                                                                                                    |
| `capell-email-studio.track_opens`                  | Legacy top-level flag retained for compatibility; MailTracker open tracking is configured through `mail_tracker.inject_pixel`.                                                                                                                                                                                                                                                |
| `capell-email-studio.track_clicks`                 | Legacy top-level flag retained for compatibility; MailTracker click tracking is configured through `mail_tracker.track_links`.                                                                                                                                                                                                                                                |
| `capell-email-studio.body_retention_days`          | How long rendered message bodies should be retained.                                                                                                                                                                                                                                                                                                                          |
| `capell-email-studio.webhook_tolerance_seconds`    | How far a signed webhook's timestamp may be from now before it is rejected as a replay. Applies to the Capell HMAC, Mailgun and Resend signatures.                                                                                                                                                                                                                            |
| `capell-email-studio.sns_tolerance_seconds`        | How old an Amazon SNS notification may be (default 24 hours). SNS redelivers with the original publish time, so SES uses this longer window; a processed `MessageId` is ignored within it.                                                                                                                                                                                    |
| `capell-email-studio.public_route_prefix`          | Public prefix for the provider-event webhook route. Can be set with `CAPELL_EMAIL_STUDIO_PUBLIC_PREFIX`.                                                                                                                                                                                                                                                                      |
| `capell-email-studio.tracking_token_ttl_days`      | Lifetime of tracking tokens.                                                                                                                                                                                                                                                                                                                                                  |
| `capell-email-studio.webhook_rate_limit`           | Provider-event requests allowed per minute for each endpoint token and address. Can be set with `CAPELL_EMAIL_STUDIO_WEBHOOK_RATE_LIMIT`.                                                                                                                                                                                                                                     |
| `capell-email-studio.tracking_rate_limit`          | Open-pixel requests allowed per minute for each message from one address (one address may make 20 times that across all messages). Click redirects are limited only at a ceiling far above ordinary use (20 times that per link and address), so a replayed link is stopped without a recipient ever seeing a 429. Can be set with `CAPELL_EMAIL_STUDIO_TRACKING_RATE_LIMIT`. |
| `capell-email-studio.uncertain_resolution_minutes` | How long a message whose provider outcome is unknown waits for provider events before the scheduled `capell-email-studio:reconcile-uncertain` marks it failed.                                                                                                                                                                                                                |

Table-name keys are part of install and migration behaviour. Document them in migration notes rather than setup prose unless a host app needs custom table names.
