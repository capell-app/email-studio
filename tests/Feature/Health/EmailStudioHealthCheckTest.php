<?php

declare(strict_types=1);

use Capell\Core\Data\Diagnostics\DoctorCheckResultData;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Health\EmailStudioHealthCheck;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\EmailStudio\Models\EmailTemplate;
use Capell\EmailStudio\Support\EmailProviderRegistry;
use Capell\EmailStudio\Tests\Fixtures\FaultyEmailProviderAdapter;
use Illuminate\Support\Facades\Schema;

it('reports compatible capell api version', function (): void {
    expect(EmailStudioHealthCheck::compatibleCapellApiVersion())->toBe('^1.0');
});

it('runs the declared email studio diagnostics and passes when the slice is installed', function (): void {
    EmailProfile::factory()->create(['is_default' => true]);

    $checks = EmailStudioHealthCheck::runDiagnostics();

    expect($checks)->toHaveCount(6)
        ->and($checks->every(fn (DoctorCheckResultData $check): bool => $check->passed))->toBeTrue()
        ->and($checks->pluck('label')->all())->toBe([
            __('capell-email-studio::package.health.template_rendering.label'),
            __('capell-email-studio::package.health.template_authoring.label'),
            __('capell-email-studio::package.health.provider_delivery.label'),
            __('capell-email-studio::package.health.suppressions.label'),
            __('capell-email-studio::package.health.provider_events.label'),
            __('capell-email-studio::package.health.delivery_profile.label'),
        ])
        ->and($checks->every(fn (DoctorCheckResultData $check): bool => $check->remediation === null))->toBeTrue()
        ->and(EmailStudioHealthCheck::passed())->toBeTrue();
});

it('fails the template rendering diagnostic when the templates table is missing', function (): void {
    $missingTable = (new EmailTemplate)->getTable();

    Schema::shouldReceive('hasTable')
        ->andReturnUsing(fn (string $tableName): bool => $tableName !== $missingTable);

    $checks = EmailStudioHealthCheck::runDiagnostics();

    $templateCheck = $checks->firstOrFail(
        fn (DoctorCheckResultData $check): bool => $check->label === 'Email templates render through database variants and static registered definitions',
    );

    expect($templateCheck->passed)->toBeFalse()
        ->and($templateCheck->message)->toContain('email_templates table')
        ->and($templateCheck->remediation)->not->toBeNull()
        ->and(EmailStudioHealthCheck::passed())->toBeFalse();
});

it('fails the provider delivery diagnostic when no provider adapters are registered', function (): void {
    app()->instance(EmailProviderRegistry::class, new EmailProviderRegistry);

    $checks = EmailStudioHealthCheck::runDiagnostics();

    $providerDeliveryCheck = $checks->firstOrFail(
        fn (DoctorCheckResultData $check): bool => $check->label === 'Queued email delivery records provider results per recipient',
    );

    expect($providerDeliveryCheck->passed)->toBeFalse()
        ->and($providerDeliveryCheck->message)->toContain('at least one registered provider adapter')
        ->and($providerDeliveryCheck->remediation)->not->toBeNull()
        ->and(EmailStudioHealthCheck::passed())->toBeFalse();
});

it('fails the suppressions diagnostic when the suppressions table is missing', function (): void {
    $missingTable = (new EmailSuppression)->getTable();

    Schema::shouldReceive('hasTable')
        ->andReturnUsing(fn (string $tableName): bool => $tableName !== $missingTable);

    $checks = EmailStudioHealthCheck::runDiagnostics();

    $suppressionsCheck = $checks->firstOrFail(
        fn (DoctorCheckResultData $check): bool => $check->label === 'Suppressions are enforced before provider handoff',
    );

    expect($suppressionsCheck->passed)->toBeFalse()
        ->and($suppressionsCheck->message)->toContain('email_suppressions table')
        ->and($suppressionsCheck->remediation)->not->toBeNull()
        ->and(EmailStudioHealthCheck::passed())->toBeFalse();
});

it('fails the provider events diagnostic when registered adapters cannot normalize events and replies', function (): void {
    resolve(EmailProviderRegistry::class)->register(EmailProviderType::Fake, new FaultyEmailProviderAdapter);

    $checks = EmailStudioHealthCheck::runDiagnostics();

    $providerEventsCheck = $checks->firstOrFail(
        fn (DoctorCheckResultData $check): bool => $check->label === __('capell-email-studio::package.health.provider_events.label'),
    );

    expect($providerEventsCheck->passed)->toBeFalse()
        ->and($providerEventsCheck->message)->toContain(__('capell-email-studio::package.health.components.provider_normalizer', ['provider' => 'fake']))
        ->and($providerEventsCheck->remediation)->not->toBeNull()
        ->and(EmailStudioHealthCheck::passed())->toBeFalse();
});

// Bug: with no default delivery profile, doctor reported the package healthy while every account email failed.
it('fails the delivery profile diagnostic until a default profile for all sites exists', function (): void {
    $label = __('capell-email-studio::package.health.delivery_profile.label');
    $find = fn (): DoctorCheckResultData => EmailStudioHealthCheck::runDiagnostics()->firstOrFail(fn (DoctorCheckResultData $check): bool => $check->label === $label);

    expect($find()->passed)->toBeFalse()
        ->and($find()->remediation)->toContain('capell-email-studio:install')
        ->and(EmailStudioHealthCheck::passed())->toBeFalse();

    EmailProfile::factory()->create(['is_default' => true]);

    expect($find()->passed)->toBeTrue()
        ->and($find()->remediation)->toBeNull();
});
