<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests\Feature;

use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\Core\Models\Site;
use Capell\EmailStudio\Actions\RotateEmailProfileWebhookEndpointAction;
use Capell\EmailStudio\Actions\SaveEmailProfileAction;
use Capell\EmailStudio\Data\EmailProfileData;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Filament\Resources\EmailProfiles\EmailProfileResource;
use Capell\EmailStudio\Filament\Resources\EmailProfiles\Pages\CreateEmailProfile;
use Capell\EmailStudio\Filament\Resources\EmailProfiles\Pages\EditEmailProfile;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Tests\EmailStudioTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Override;
use PHPUnit\Framework\Attributes\Test;

final class EmailProfileSecretsTest extends EmailStudioTestCase
{
    use CreatesAdminUser;

    private const string SECRET = 'whsec-super-secret-value';

    #[Test]
    public function it_creates_a_profile_whose_webhook_secret_verifies_provider_events(): void
    {
        $this->actingAsAdmin();

        Livewire::test(CreateEmailProfile::class)
            ->fillForm([
                'name' => 'Primary SMTP',
                'provider' => EmailProviderType::Smtp->value,
                'from_email' => 'hello@example.test',
                'secrets' => ['webhook_secret' => self::SECRET],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $profile = EmailProfile::query()->firstOrFail();

        $this->assertSame(self::SECRET, $this->storedSetting($profile, 'webhook_secret'));
        $this->assertTrue($profile->hasWebhookEndpoint());
        $this->assertTrue($profile->hasWebhookCredentials());
        $this->assertSame('ready', EmailProfileResource::webhookState($profile));

        $rawValue = DB::table($profile->getTable())->where('id', $profile->id)->value('provider_settings');
        $rawSettings = is_string($rawValue) ? $rawValue : '';
        $this->assertStringNotContainsString(self::SECRET, $rawSettings);
    }

    #[Test]
    public function it_authenticates_provider_events_with_the_saved_secret_and_the_issued_url(): void
    {
        $profile = $this->smtpProfile();
        $endpoint = RotateEmailProfileWebhookEndpointAction::run($profile);
        $payload = json_encode(['event' => 'delivered', 'message_id' => 'missing'], JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $payload, self::SECRET);
        $headers = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CAPELL_EMAIL_STUDIO_TIMESTAMP' => $timestamp,
            'HTTP_X_CAPELL_EMAIL_STUDIO_SIGNATURE' => $signature,
        ];

        $this->assertNotContains($this->call('POST', $endpoint->url, [], [], [], $headers, $payload)->getStatusCode(), [400, 404]);

        $headers['HTTP_X_CAPELL_EMAIL_STUDIO_SIGNATURE'] = hash_hmac('sha256', $timestamp . '.' . $payload, 'another-secret');
        $this->call('POST', $endpoint->url, [], [], [], $headers, $payload)->assertBadRequest();
    }

    #[Test]
    public function it_never_loads_a_stored_secret_into_the_edit_form(): void
    {
        $this->actingAsAdmin();
        $profile = $this->smtpProfile();

        $page = Livewire::test(EditEmailProfile::class, ['record' => $profile->getRouteKey()])
            ->assertSuccessful()
            ->assertDontSee(self::SECRET)
            ->assertSee('Leave blank to keep it');

        $this->assertStringNotContainsString(self::SECRET, json_encode($page->get('data'), JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString(self::SECRET, $page->html());
    }

    #[Test]
    public function it_keeps_the_stored_secret_when_the_field_is_left_blank_and_replaces_it_when_filled(): void
    {
        $this->actingAsAdmin();
        $profile = $this->smtpProfile();

        Livewire::test(EditEmailProfile::class, ['record' => $profile->getRouteKey()])
            ->fillForm(['name' => 'Renamed', 'secrets' => ['webhook_secret' => '']])
            ->call('save')
            ->assertHasNoFormErrors();

        $profile->refresh();
        $this->assertSame('Renamed', $profile->name);
        $this->assertSame(self::SECRET, $this->storedSetting($profile, 'webhook_secret'));

        Livewire::test(EditEmailProfile::class, ['record' => $profile->getRouteKey()])
            ->fillForm(['secrets' => ['webhook_secret' => 'rotated-secret']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('rotated-secret', $this->storedSetting($profile->refresh(), 'webhook_secret'));
    }

    #[Test]
    public function it_clears_entered_secrets_from_the_page_state_after_saving(): void
    {
        $this->actingAsAdmin();
        $profile = $this->smtpProfile();

        $page = Livewire::test(EditEmailProfile::class, ['record' => $profile->getRouteKey()])
            ->fillForm(['secrets' => ['webhook_secret' => 'typed-secret']])
            ->call('save');

        $this->assertStringNotContainsString('typed-secret', json_encode($page->get('data'), JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function it_drops_credentials_that_the_new_provider_does_not_use(): void
    {
        $profile = EmailProfile::factory()->create([
            'provider' => EmailProviderType::Postmark,
            'provider_settings' => [
                'webhook_username' => 'user',
                'webhook_password' => 'pass',
                'custom_integration_key' => 'kept',
            ],
        ]);

        SaveEmailProfileAction::run($profile, $this->profileData(EmailProviderType::Mailgun, ['webhook_signing_key' => 'signing']));

        $settings = $profile->refresh()->getAttribute('provider_settings');
        $this->assertSame(['custom_integration_key' => 'kept', 'webhook_signing_key' => 'signing'], $settings);
    }

    #[Test]
    public function it_does_not_carry_a_secret_across_a_provider_change(): void
    {
        $profile = $this->smtpProfile();

        SaveEmailProfileAction::run($profile, $this->profileData(EmailProviderType::Resend, []));

        $this->assertNull($this->storedSetting($profile->refresh(), 'webhook_secret'));
        $this->assertFalse($profile->hasWebhookCredentials());
        $this->assertSame('needs_secret', EmailProfileResource::webhookState($profile));
    }

    #[Test]
    public function it_clears_the_default_flag_on_other_profiles_in_the_same_scope(): void
    {
        $siteA = Site::factory()->create();
        $siteB = Site::factory()->create();
        $global = EmailProfile::factory()->create(['site_scope_key' => 'global', 'is_default' => true]);
        $a = EmailProfile::factory()->create(['site_id' => $siteA->getKey(), 'site_scope_key' => 'site:' . $siteA->getKey(), 'is_default' => true]);
        $b = EmailProfile::factory()->create(['site_id' => $siteB->getKey(), 'site_scope_key' => 'site:' . $siteB->getKey(), 'is_default' => true]);

        $second = SaveEmailProfileAction::run(null, $this->profileData(EmailProviderType::Smtp, [], isDefault: true, siteId: (int) $siteA->getKey()));

        $this->assertTrue($second->is_default);
        $this->assertSame('site:' . $siteA->getKey(), $second->site_scope_key);
        $this->assertFalse($a->refresh()->is_default);
        $this->assertTrue($global->refresh()->is_default);
        $this->assertTrue($b->refresh()->is_default);
    }

    #[Test]
    public function it_invalidates_the_previous_provider_event_url_when_a_new_one_is_issued(): void
    {
        $profile = $this->smtpProfile();
        $old = RotateEmailProfileWebhookEndpointAction::run($profile);
        $new = RotateEmailProfileWebhookEndpointAction::run($profile);

        $this->assertNotSame($old->token, $new->token);
        $this->assertSame(hash('sha256', $new->token), $profile->refresh()->webhook_endpoint_token_hash);
        $this->postJson($old->url, [])->assertNotFound();
    }

    #[Test]
    public function it_keeps_credentials_out_of_serialised_profiles(): void
    {
        $profile = $this->smtpProfile();
        RotateEmailProfileWebhookEndpointAction::run($profile);

        $serialised = json_encode($profile->refresh()->toArray(), JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString(self::SECRET, $serialised);
        $this->assertStringNotContainsString('webhook_endpoint_token_hash', $serialised);
    }

    /**
     * @param  Application  $app
     * @return class-string[]
     */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [...parent::getPackageProviders($app), AdminPanelProvider::class];
    }

    private function storedSetting(EmailProfile $profile, string $key): ?string
    {
        $settings = $profile->getAttribute('provider_settings');
        $value = is_array($settings) ? ($settings[$key] ?? null) : null;

        return is_string($value) ? $value : null;
    }

    private function smtpProfile(): EmailProfile
    {
        return EmailProfile::factory()->create([
            'provider' => EmailProviderType::Smtp,
            'provider_settings' => ['webhook_secret' => self::SECRET],
        ]);
    }

    /**
     * @param  array<string, string>  $secrets
     */
    private function profileData(EmailProviderType $provider, array $secrets, bool $isDefault = false, ?int $siteId = null): EmailProfileData
    {
        return new EmailProfileData(
            name: 'Profile',
            siteId: $siteId,
            provider: $provider,
            fromEmail: 'from@example.test',
            fromName: null,
            replyToEmail: null,
            replyToName: null,
            isDefault: $isDefault,
            trackOpens: true,
            trackClicks: true,
            secrets: $secrets,
        );
    }
}
