<?php

declare(strict_types=1);

use Capell\Admin\Enums\AdminSurfaceContributionType;
use Capell\Admin\Facades\CapellAdmin;
use Capell\Core\Facades\CapellCore;
use Capell\EmailStudio\Console\Commands\PruneEmailBodiesCommand;
use Capell\EmailStudio\Filament\Resources\EmailMessages\EmailMessageResource;
use Capell\EmailStudio\Filament\Resources\EmailProfiles\EmailProfileResource;
use Capell\EmailStudio\Filament\Resources\EmailSuppressions\EmailSuppressionResource;
use Capell\EmailStudio\Filament\Resources\EmailTemplates\EmailTemplateResource;
use Capell\EmailStudio\Filament\Resources\EmailTemplateThemes\EmailTemplateThemeResource;
use Capell\EmailStudio\Filament\Resources\EmailTemplateVariants\EmailTemplateVariantResource;
use Capell\EmailStudio\Filament\Resources\SentEmails\SentEmailResource;
use Capell\EmailStudio\Providers\EmailStudioServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Spatie\LaravelPackageTools\Package;

it('registers the email studio package metadata and config', function (): void {
    $package = CapellCore::getPackage(EmailStudioServiceProvider::$packageName);

    expect($package->name)->toBe(EmailStudioServiceProvider::$packageName)
        ->and(config('capell-email-studio.tables.templates'))->toBe('email_templates')
        ->and(config('capell-email-studio.queue'))->toBe('default');
});

it('registers each email studio resource under a distinct owned contribution', function (): void {
    $registry = CapellAdmin::getAdminSurfaceRegistry();
    $contributions = $registry->all()[AdminSurfaceContributionType::Resource->value];

    expect($registry->resourcesForGroup('EmailStudio'))->toBe([
        'template' => EmailTemplateResource::class,
        'variant' => EmailTemplateVariantResource::class,
        'theme' => EmailTemplateThemeResource::class,
        'message' => EmailMessageResource::class,
        'profile' => EmailProfileResource::class,
        'sent-email' => SentEmailResource::class,
        'suppression' => EmailSuppressionResource::class,
    ])
        ->and($contributions['resource:EmailStudio:template']->owner)->toBe(EmailStudioServiceProvider::$packageName)
        ->and($contributions['resource:EmailStudio:variant']->owner)->toBe(EmailStudioServiceProvider::$packageName)
        ->and($contributions['resource:EmailStudio:theme']->owner)->toBe(EmailStudioServiceProvider::$packageName)
        ->and($contributions['resource:EmailStudio:message']->owner)->toBe(EmailStudioServiceProvider::$packageName)
        ->and($contributions['resource:EmailStudio:profile']->owner)->toBe(EmailStudioServiceProvider::$packageName)
        ->and($contributions['resource:EmailStudio:sent-email']->owner)->toBe(EmailStudioServiceProvider::$packageName);
});

it('registers the email body prune command and daily schedule', function (): void {
    $schedule = resolve(Schedule::class);

    $event = collect($schedule->events())
        ->first(fn (mixed $scheduledEvent): bool => str_contains((string) $scheduledEvent->command, 'capell-email-studio:prune-bodies'));

    expect(class_exists(PruneEmailBodiesCommand::class))->toBeTrue()
        ->and($event)->not->toBeNull()
        ->and($event?->expression)->toBe('0 0 * * *')
        ->and($event?->withoutOverlapping)->toBeTrue()
        ->and($event?->onOneServer)->toBeTrue();
});

it('registers only migrations that exist as package files', function (): void {
    $package = new Package;
    (new EmailStudioServiceProvider(app()))->configurePackage($package);
    $files = collect(glob(dirname(__DIR__, 3) . '/database/migrations/*.php') ?: [])
        ->map(static fn (string $path): string => basename($path, '.php'))
        ->sort()
        ->values()
        ->all();

    expect(collect($package->migrationFileNames)->sort()->values()->all())->toBe($files);
});
