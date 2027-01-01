<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests\Feature;

use BezhanSalleh\FilamentShield\Support\Utils;
use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\Core\Data\Privacy\PrivacySubject;
use Capell\Core\Exceptions\ForeignTableException;
use Capell\Core\Models\Site;
use Capell\Core\Support\Activity\ActivityLogCompat;
use Capell\Core\Support\TableName;
use Capell\EmailStudio\Actions\AddEmailSuppressionAction;
use Capell\EmailStudio\Actions\CheckEmailSuppressionAction;
use Capell\EmailStudio\Actions\DeliverEmailMessageAction;
use Capell\EmailStudio\Actions\EraseEmailStudioPrivacyDataAction;
use Capell\EmailStudio\Actions\RecordProviderEventAction;
use Capell\EmailStudio\Actions\ReleaseEmailSuppressionAction;
use Capell\EmailStudio\Contracts\EmailProviderAdapter;
use Capell\EmailStudio\Data\ProviderWebhookEventData;
use Capell\EmailStudio\Enums\EmailMessageStatus;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Enums\EmailRecipientStatus;
use Capell\EmailStudio\Enums\SuppressionReason;
use Capell\EmailStudio\Filament\Resources\EmailSuppressions\EmailSuppressionResource;
use Capell\EmailStudio\Filament\Resources\EmailSuppressions\Pages\ListEmailSuppressions;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Models\EmailRecipient;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\EmailStudio\Support\EmailProviderRegistry;
use Capell\EmailStudio\Tests\EmailStudioTestCase;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Filament\Actions\Exceptions\ActionNotResolvableException;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Mailer\Exception\HttpTransportException;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class EmailSuppressionAdminTest extends EmailStudioTestCase
{
    use CreatesAdminUser;

    private const string RELEASE_MIGRATION = __DIR__ . '/../../database/migrations/2026_11_19_000002_create_email_suppression_releases_table.php';

    private const string RELEASE_MIGRATION_CONNECTION = 'release-migration-test';

    private Site $site;

    private Site $otherSite;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->site = Site::factory()->create();
        $this->otherSite = Site::factory()->create();
    }

    /** @return array<string, array{string, string}> */
    public static function providerSuppressions(): array
    {
        return [
            'complaint' => ['complained', 'complaint'],
            'permanent bounce' => ['hard-bounce', 'bounce'],
        ];
    }

    #[Test]
    public function the_list_only_renders_suppressions_for_the_current_site(): void
    {
        $this->siteAdmin(['ViewAny', 'Create', 'Update']);
        $own = $this->suppression($this->site);
        $other = $this->suppression($this->otherSite);
        $global = EmailSuppression::factory()->create();
        $released = $this->suppression($this->site, ['released_at' => now()]);

        Livewire::test(ListEmailSuppressions::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$own, $released])
            ->assertCanNotSeeTableRecords([$other, $global])
            ->assertDontSeeText($other->email)
            ->assertDontSeeText($global->email);
    }

    #[Test]
    public function a_global_admin_list_still_obeys_the_selected_site(): void
    {
        $this->actingAsAdmin();
        session()->put('capell.current_site_id', $this->site->id);
        $own = $this->suppression($this->site);
        $other = $this->suppression($this->otherSite);
        $global = EmailSuppression::factory()->create();

        Livewire::test(ListEmailSuppressions::class)
            ->assertCanSeeTableRecords([$own])
            ->assertCanNotSeeTableRecords([$other, $global]);
    }

    #[Test]
    public function adding_an_address_blocks_only_the_selected_site_and_ignores_forged_ownership(): void
    {
        $this->siteAdmin(['ViewAny', 'Create']);

        Livewire::test(ListEmailSuppressions::class)
            ->callAction('addSuppression', data: [
                'email' => 'Person@Example.test',
                'notes' => 'Requested by the recipient',
                'site_id' => $this->otherSite->id,
                'site_scope_key' => 'global',
            ])
            ->assertHasNoActionErrors();

        $record = EmailSuppression::query()->sole();
        $this->assertSame($this->site->id, $record->site_id);
        $this->assertSame('site:' . $this->site->id, $record->site_scope_key);
        $this->assertSame(hash('sha256', 'person@example.test'), $record->email_hash);
        $this->assertSame('Requested by the recipient', $record->getAttribute('notes'));
        $this->assertTrue(CheckEmailSuppressionAction::run('person@example.test', 'site:' . $this->site->id));
        $this->assertFalse(CheckEmailSuppressionAction::run('person@example.test', 'site:' . $this->otherSite->id));
    }

    #[Test]
    public function release_retains_the_record_and_allows_delivery_again(): void
    {
        $this->siteAdmin(['ViewAny', 'Update']);
        $record = $this->suppression($this->site);
        $this->assertTrue(CheckEmailSuppressionAction::run($record->email, $record->site_scope_key));

        Livewire::test(ListEmailSuppressions::class)
            ->callTableAction('release', $record)
            ->assertHasNoActionErrors();

        $record->refresh();
        $this->assertInstanceOf(CarbonImmutable::class, $record->released_at);
        $this->assertInstanceOf(CarbonImmutable::class, $record->suppressed_at);
        $this->assertFalse(CheckEmailSuppressionAction::run($record->email, $record->site_scope_key));
        $this->assertSame(1, EmailSuppression::query()->count());
    }

    #[Test]
    #[DataProvider('providerSuppressions')]
    public function release_audit_survives_a_later_provider_event(string $eventType, string $reason): void
    {
        $actor = $this->siteAdmin(['ViewAny', 'Update']);
        $this->freezeSecond();
        $profile = EmailProfile::factory()->create();
        $message = EmailMessage::factory()->create(['email_profile_id' => $profile->getKey()]);
        $recipient = EmailRecipient::factory()->create([
            'email_message_id' => $message->getKey(),
            'site_id' => $this->site->id,
            'site_scope_key' => 'site:' . $this->site->id,
        ]);
        $firstEvent = new ProviderWebhookEventData(provider: 'test', eventType: $eventType, recipientEmail: $recipient->email, idempotencyKey: 'first');
        RecordProviderEventAction::run($profile, $firstEvent);
        $record = EmailSuppression::query()->sole();
        $record->update(['notes' => 'Original provider note']);

        ReleaseEmailSuppressionAction::run($record);
        ReleaseEmailSuppressionAction::run($record);
        $releasedAt = $record->refresh()->released_at;
        $this->assertInstanceOf(CarbonImmutable::class, $releasedAt);

        $laterEvent = new ProviderWebhookEventData(provider: 'test', eventType: $eventType, recipientEmail: $recipient->email, idempotencyKey: 'later');
        RecordProviderEventAction::run($profile, $laterEvent);
        $this->assertNull($record->refresh()->released_at);
        $this->assertNotSame('Original provider note', $record->getAttribute('notes'));

        $activity = ActivityLogCompat::activityModelClass();
        $releases = $activity::query()->where('log_name', 'email-suppressions')->where('event', 'released');
        $first = $releases->sole();
        $this->assertSame($actor->getKey(), $first->getAttribute('causer_id'));
        $this->assertSame($actor->getMorphClass(), $first->getAttribute('causer_type'));
        $this->assertSame($record->getKey(), $first->getAttribute('subject_id'));
        $this->assertSame($record->getMorphClass(), $first->getAttribute('subject_type'));
        $properties = ActivityLogCompat::properties($first);
        $this->assertSame($this->site->id, $properties['site_id']);
        $this->assertSame($reason, $properties['reason']);
        $this->assertArrayNotHasKey('note', $properties);
        $createdAt = $first->getAttribute('created_at');
        $this->assertInstanceOf(DateTimeInterface::class, $createdAt);
        $this->assertSame($releasedAt->getTimestamp(), $createdAt->getTimestamp());

        $this->travel(1)->minute();
        ReleaseEmailSuppressionAction::run($record);
        $this->assertSame(2, $releases->count());
        $this->assertSame($first->getRawOriginal(), $first->fresh()?->getRawOriginal());
    }

    #[Test]
    public function an_audit_insert_failure_rolls_back_the_release(): void
    {
        $this->siteAdmin(['Update']);
        $record = $this->suppression($this->site, ['reason' => SuppressionReason::Complaint]);
        $activity = ActivityLogCompat::activityModelClass();
        $activity::creating(static fn (): bool => false);

        expect(fn (): mixed => ReleaseEmailSuppressionAction::run($record))
            ->toThrow(RuntimeException::class, 'Could not save the email suppression release audit.');

        $this->assertNull($record->refresh()->released_at);
        $this->assertTrue(CheckEmailSuppressionAction::run($record->email, $record->site_scope_key));
    }

    #[Test]
    public function privacy_erasure_removes_a_legacy_release_note_but_keeps_the_audit(): void
    {
        $actor = $this->siteAdmin(['Update']);
        $email = 'person@example.test';
        $note = 'Complaint received from ' . $email;
        $record = $this->suppression($this->site, [
            'email' => $email,
            'email_hash' => hash('sha256', $email),
            'reason' => SuppressionReason::Complaint,
            'notes' => $note,
        ]);
        $this->assertTrue(ReleaseEmailSuppressionAction::run($record));

        $activity = ActivityLogCompat::activityModelClass();
        $release = $activity::query()->where('log_name', 'email-suppressions')->where('event', 'released')->sole();
        $legacyNote = Crypt::encryptString($note);
        $release->forceFill(['properties' => [...ActivityLogCompat::properties($release), 'note' => $legacyNote]])->saveOrFail();

        EraseEmailStudioPrivacyDataAction::run(PrivacySubject::forEmail($email));

        $this->assertNull($record->refresh()->getAttribute('notes'));
        $release->refresh();
        $this->assertEquals(['site_id' => $this->site->id, 'reason' => 'complaint'], ActivityLogCompat::properties($release));
        $this->assertSame($record->getKey(), $release->getAttribute('subject_id'));
        $this->assertSame($actor->getKey(), $release->getAttribute('causer_id'));
    }

    #[Test]
    public function a_release_retains_a_local_audit_when_the_activity_log_uses_a_second_database(): void
    {
        $actor = $this->siteAdmin(['Update']);
        $record = $this->suppression($this->site, ['reason' => SuppressionReason::Complaint]);
        config()->set([
            'database.connections.release-audit-test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'activitylog.database_connection' => 'release-audit-test',
        ]);
        $this->artisan('migrate', [
            '--database' => 'release-audit-test',
            '--path' => dirname(__DIR__, 4) . '/tests/database/migrations/2025_08_02_100000_create_activity_log_table.php',
            '--realpath' => true,
        ])->assertSuccessful();

        $this->assertTrue(ReleaseEmailSuppressionAction::run($record));
        $this->assertTrue(ReleaseEmailSuppressionAction::run($record));

        $releasedAt = $record->refresh()->released_at;
        $this->assertInstanceOf(CarbonImmutable::class, $releasedAt);
        $audit = $record->getConnection()->table('email_suppression_releases')->sole();
        $this->assertSame($record->id, $audit->suppression_id);
        $this->assertSame($this->site->id, $audit->site_id);
        $actorId = $actor->getKey();
        $this->assertIsInt($actorId);
        $this->assertSame((string) $actorId, $audit->causer_id);
        $this->assertSame($actor->getMorphClass(), $audit->causer_type);
        $this->assertSame('complaint', $audit->reason);
        $this->assertSame($releasedAt->toDateTimeString(), $audit->released_at);
    }

    #[Test]
    public function the_release_audit_migration_refuses_a_foreign_table(): void
    {
        $connection = $this->releaseMigrationConnection();
        $table = $this->createForeignReleaseTable($connection);

        expect(fn (): int => Artisan::call('migrate', [
            '--database' => self::RELEASE_MIGRATION_CONNECTION,
            '--path' => [self::RELEASE_MIGRATION],
            '--realpath' => true,
        ]))->toThrow(ForeignTableException::class);

        $this->assertSame(0, $connection->table('migrations')->count());
        $this->assertSame('host data', $connection->table($table)->value('payload'));
    }

    #[Test]
    public function the_release_audit_migration_leaves_a_foreign_table_on_rollback(): void
    {
        $connection = $this->releaseMigrationConnection();
        $table = $this->createForeignReleaseTable($connection);
        $migration = require self::RELEASE_MIGRATION;
        $this->assertInstanceOf(Migration::class, $migration);

        resolve(DatabaseManager::class)->usingConnection(self::RELEASE_MIGRATION_CONNECTION, function () use ($migration): void {
            new ReflectionMethod($migration, 'down')->invoke($migration);
        });

        $this->assertTrue($connection->getSchemaBuilder()->hasTable($table));
        $this->assertSame('host data', $connection->table($table)->value('payload'));
    }

    #[Test]
    public function the_release_audit_migration_rolls_back_its_own_table(): void
    {
        $connection = $this->releaseMigrationConnection();
        $table = TableName::resolve('email_suppression_releases');
        $options = ['--database' => self::RELEASE_MIGRATION_CONNECTION, '--path' => [self::RELEASE_MIGRATION], '--realpath' => true];

        $this->artisan('migrate', $options)->assertSuccessful();
        $this->assertTrue($connection->getSchemaBuilder()->hasTable($table));

        $this->artisan('migrate:rollback', $options)->assertSuccessful();
        $this->assertFalse($connection->getSchemaBuilder()->hasTable($table));
    }

    #[Test]
    public function a_provider_complaint_reasserts_suppression_when_a_release_runs_before_its_write(): void
    {
        $this->siteAdmin(['Update']);
        $profile = EmailProfile::factory()->create();
        $message = EmailMessage::factory()->create(['email_profile_id' => $profile->getKey()]);
        $recipient = EmailRecipient::factory()->create([
            'email_message_id' => $message->getKey(),
            'site_id' => $this->site->id,
            'site_scope_key' => 'site:' . $this->site->id,
        ]);
        RecordProviderEventAction::run($profile, new ProviderWebhookEventData(
            provider: 'test',
            eventType: 'complained',
            recipientEmail: $recipient->email,
            idempotencyKey: 'first',
        ));
        $record = EmailSuppression::query()->sole();
        $connection = $record->getConnection();
        $table = $connection->getQueryGrammar()->wrapTable($record->getTable());
        $releasedRevision = null;
        // Simulate the release committing just before the provider statement reaches the database.
        $connection->beforeExecuting(function (string $sql) use ($record, $table, &$releasedRevision): void {
            if ($releasedRevision !== null || (! str_starts_with($sql, 'update ' . $table . ' ') && ! str_starts_with($sql, 'insert into ' . $table . ' '))) {
                return;
            }

            $releasedRevision = $record->revisionToken();
            $this->assertTrue(ReleaseEmailSuppressionAction::run($record, $releasedRevision));
            $this->assertInstanceOf(CarbonImmutable::class, $record->refresh()->released_at);
            $releasedRevision = $record->revisionToken();
        });

        RecordProviderEventAction::run($profile, new ProviderWebhookEventData(
            provider: 'test',
            eventType: 'complained',
            recipientEmail: $recipient->email,
            idempotencyKey: 'later',
        ));

        $this->assertNotNull($releasedRevision);
        $this->assertTrue(CheckEmailSuppressionAction::run($recipient->email, $recipient->site_scope_key));
        $this->assertNotSame($releasedRevision, $record->refresh()->revisionToken());
    }

    #[Test]
    public function releasing_an_inactive_recipient_suppression_is_audited(): void
    {
        $actor = $this->siteAdmin(['Update']);
        $profile = EmailProfile::factory()->create(['provider' => EmailProviderType::Postmark]);
        $message = EmailMessage::factory()->create([
            'email_profile_id' => $profile->getKey(),
            'status' => EmailMessageStatus::Queued,
            'site_id' => $this->site->id,
            'site_scope_key' => 'site:' . $this->site->id,
        ]);
        $recipient = EmailRecipient::factory()->create([
            'email_message_id' => $message->getKey(),
            'status' => EmailRecipientStatus::Queued,
            'site_id' => $this->site->id,
            'site_scope_key' => $message->site_scope_key,
        ]);
        $response = Mockery::mock(ResponseInterface::class);
        $response->shouldReceive('getContent')->with(false)->andReturn('{"ErrorCode":406}');
        $provider = Mockery::mock(EmailProviderAdapter::class);
        $provider->shouldReceive('send')->andThrow(new HttpTransportException('Inactive recipient', $response));
        resolve(EmailProviderRegistry::class)->register(EmailProviderType::Postmark, $provider);

        DeliverEmailMessageAction::run($message);
        $this->assertSame(EmailRecipientStatus::Suppressed, $recipient->refresh()->status);
        $record = EmailSuppression::query()->sole();
        $this->assertSame(SuppressionReason::Provider, $record->reason);
        $this->assertSame('postmark_inactive_recipient', $record->getAttribute('source'));

        ReleaseEmailSuppressionAction::run($record);

        $this->assertInstanceOf(CarbonImmutable::class, $record->refresh()->released_at);
        $activity = ActivityLogCompat::activityModelClass();
        $release = $activity::query()->where('log_name', 'email-suppressions')->where('event', 'released')->sole();
        $this->assertSame($record->getKey(), $release->getAttribute('subject_id'));
        $this->assertSame($actor->getKey(), $release->getAttribute('causer_id'));
        $this->assertSame($this->site->id, ActivityLogCompat::properties($release)['site_id']);
        $this->assertSame('provider', ActivityLogCompat::properties($release)['reason']);
    }

    #[Test]
    public function a_confirmation_cannot_release_a_suppression_reasserted_by_the_provider_in_the_same_second(): void
    {
        $this->siteAdmin(['ViewAny', 'Update']);
        $this->freezeSecond();
        $profile = EmailProfile::factory()->create();
        $message = EmailMessage::factory()->create(['email_profile_id' => $profile->getKey()]);
        $recipient = EmailRecipient::factory()->create([
            'email_message_id' => $message->getKey(),
            'site_id' => $this->site->id,
            'site_scope_key' => 'site:' . $this->site->id,
        ]);
        RecordProviderEventAction::run($profile, new ProviderWebhookEventData(
            provider: 'test',
            eventType: 'complained',
            recipientEmail: $recipient->email,
            idempotencyKey: 'first',
        ));
        $record = EmailSuppression::query()->sole();
        $page = Livewire::test(ListEmailSuppressions::class)->mountTableAction('release', $record);

        RecordProviderEventAction::run($profile, new ProviderWebhookEventData(
            provider: 'test',
            eventType: 'complained',
            recipientEmail: $recipient->email,
            idempotencyKey: 'second',
        ));
        $page->callMountedAction();

        $this->assertNull($record->refresh()->released_at);
        $activity = ActivityLogCompat::activityModelClass();
        $releases = $activity::query()->where('log_name', 'email-suppressions')->where('event', 'released');
        $this->assertSame(0, $releases->count());
        Notification::assertNotified('This suppression has changed. Review it and reopen the confirmation.');

        $otherTab = Livewire::test(ListEmailSuppressions::class)->mountTableAction('release', $record);
        $page->mountTableAction('release', $record)->callMountedAction();
        $this->assertInstanceOf(CarbonImmutable::class, $record->refresh()->released_at);
        $this->assertSame(1, $releases->count());

        $otherTab->callMountedAction()->assertSuccessful();
        Notification::assertNotified('This suppression has changed. Review it and reopen the confirmation.');
        $this->assertCount(1, $releases->get());
    }

    #[Test]
    public function switching_sites_before_opening_the_add_form_cannot_redirect_the_write(): void
    {
        $this->actingAsAdmin();
        session()->put('capell.current_site_id', $this->site->id);
        $original = $this->suppression($this->site);
        $other = $this->suppression($this->otherSite);
        $page = Livewire::test(ListEmailSuppressions::class)->assertCanSeeTableRecords([$original]);

        session()->put('capell.current_site_id', $this->otherSite->id);
        $page->mountAction('addSuppression');
        $component = $page->instance();
        $this->assertInstanceOf(ListEmailSuppressions::class, $component);
        $this->assertSame('Suppress address on ' . $this->site->name, $component->getMountedAction()?->getModalHeading());
        $page->fillForm(['email' => 'wrong-tab@example.test'])->callMountedAction();

        $this->assertFalse(EmailSuppression::query()->where('email_hash', hash('sha256', 'wrong-tab@example.test'))->exists());
        Notification::assertNotified('The selected site has changed. Reload this page before suppressing an address.');
        $page->assertCanSeeTableRecords([$original])->assertCanNotSeeTableRecords([$other]);
    }

    #[Test]
    public function submitting_an_add_form_after_switching_sites_requires_a_reload(): void
    {
        $actor = $this->siteAdmin(['ViewAny', 'Create']);
        $otherSiteRole = Role::query()->create(['name' => 'site_member', 'guard_name' => 'web', 'team_id' => $this->otherSite->id]);
        $actor->assignRoleForSite($this->otherSite, $otherSiteRole);

        $page = Livewire::test(ListEmailSuppressions::class)->mountAction('addSuppression');
        session()->put('capell.current_site_id', $this->otherSite->id);
        $registrar = resolve(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($this->otherSite->id);
        $actor->unsetRelation('roles')->unsetRelation('permissions');
        $this->assertFalse(EmailSuppressionResource::canAccess());

        $page->fillForm(['email' => 'stale@example.test', 'site_id' => $this->otherSite->id])
            ->assertSuccessful()
            ->callMountedAction()
            ->assertSuccessful();
        Notification::assertNotified('The selected site has changed. Reload this page before suppressing an address.');
        $this->assertSame(0, EmailSuppression::query()->count());

        $actor->givePermissionTo(Permission::findOrCreate('ViewAny:EmailSuppression', 'web'));
        $actor->givePermissionTo(Permission::findOrCreate('Create:EmailSuppression', 'web'));
        Livewire::test(ListEmailSuppressions::class)
            ->callAction('addSuppression', data: ['email' => 'stale@example.test'])
            ->assertHasNoActionErrors();
        $this->assertSame($this->otherSite->id, EmailSuppression::query()->sole()->site_id);
    }

    #[Test]
    public function a_site_admin_can_open_the_add_form_in_the_first_livewire_update_and_submit_it(): void
    {
        $actor = $this->siteAdmin(['ViewAny', 'Create']);
        $actor->assignGlobalRole(Utils::getPanelUserRoleName());

        $registrar = resolve(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId(null);
        $actor->unsetRelation('roles')->unsetRelation('permissions');
        $this->withoutVite();

        $response = $this->get(EmailSuppressionResource::getUrl(panel: 'admin'))->assertOk();
        $html = $response->getContent();
        $this->assertIsString($html);
        $snapshot = $this->suppressionListSnapshot($html);
        $this->assertNull($registrar->getPermissionsTeamId());

        app()->forgetScopedInstances();
        Livewire::flushState();
        $opened = $this->postJson(Livewire::getUpdateUri(), ['components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [['path' => '', 'method' => 'mountAction', 'params' => ['addSuppression']]],
        ]]], ['X-Livewire' => 'true'])->assertOk();
        $dispatches = $opened->json('components.0.effects.dispatches');
        $this->assertIsArray($dispatches);
        $this->assertContains('sync-action-modals', collect($dispatches)->pluck('name')->all());
        $this->assertNull($registrar->getPermissionsTeamId());

        app()->forgetScopedInstances();
        Livewire::flushState();
        $this->postJson(Livewire::getUpdateUri(), ['components' => [[
            'snapshot' => $opened->json('components.0.snapshot'),
            'updates' => ['mountedActions.0.data.email' => 'site-admin@example.test'],
            'calls' => [['path' => '', 'method' => 'callMountedAction', 'params' => []]],
        ]]], ['X-Livewire' => 'true'])->assertOk();

        $record = EmailSuppression::query()->sole();
        $this->assertSame($this->site->id, $record->site_id);
        $this->assertSame('site-admin@example.test', $record->email);
        $this->assertNull($registrar->getPermissionsTeamId());
    }

    #[Test]
    public function a_site_admin_cannot_paginate_suppressions_after_the_site_is_soft_deleted(): void
    {
        $actor = $this->siteAdmin(['ViewAny']);
        $actor->assignGlobalRole(Utils::getPanelUserRoleName());

        resolve(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $actor->unsetRelation('roles')->unsetRelation('permissions');
        $this->withoutVite();

        $email = 'second-page@example.test';
        $note = 'Second page note';
        $this->suppression($this->site, [
            'email' => $email,
            'normalized_email' => $email,
            'email_hash' => hash('sha256', $email),
            'suppressed_at' => now()->subDay(),
            'notes' => $note,
        ]);
        EmailSuppression::factory()->count(10)->create(['site_id' => $this->site->id, 'site_scope_key' => 'site:' . $this->site->id]);
        $response = $this->get(EmailSuppressionResource::getUrl(panel: 'admin'))->assertOk()->assertDontSee($email);
        $html = $response->getContent();
        $this->assertIsString($html);
        $update = ['components' => [[
            'snapshot' => $this->suppressionListSnapshot($html),
            'updates' => [],
            'calls' => [['path' => '', 'method' => 'setPage', 'params' => [2, 'page']]],
        ]]];

        app()->forgetScopedInstances();
        Livewire::flushState();
        $paginated = $this->postJson(Livewire::getUpdateUri(), $update, ['X-Livewire' => 'true'])->assertOk();
        $rendered = $paginated->json('components.0.effects.html');
        $this->assertIsString($rendered);
        $this->assertStringContainsString($email, $rendered);
        $this->assertStringContainsString($note, $rendered);

        $this->site->delete();
        $this->assertSoftDeleted($this->site);

        app()->forgetScopedInstances();
        Livewire::flushState();
        $this->postJson(Livewire::getUpdateUri(), $update, ['X-Livewire' => 'true'])
            ->assertForbidden()
            ->assertJsonMissingPath('components')
            ->assertDontSee($email)
            ->assertDontSee($note);
    }

    #[Test]
    public function a_read_only_user_cannot_add_or_release_suppressions(): void
    {
        $this->siteAdmin(['ViewAny']);
        $record = $this->suppression($this->site);

        Livewire::test(ListEmailSuppressions::class)
            ->assertActionHidden('addSuppression')
            ->assertTableActionHidden('release', $record);

        $this->assertDenied(fn (): mixed => AddEmailSuppressionAction::run('denied@example.test', $this->site->id));
        $this->assertDenied(fn (): mixed => ReleaseEmailSuppressionAction::run($record));
        $this->assertNull($record->refresh()->released_at);
        $this->assertSame(1, EmailSuppression::query()->count());
    }

    #[Test]
    public function a_user_without_view_permission_cannot_render_the_list(): void
    {
        $this->siteAdmin([]);

        Livewire::test(ListEmailSuppressions::class)->assertForbidden();
    }

    #[Test]
    public function release_refuses_foreign_global_and_forged_record_ownership(): void
    {
        $this->siteAdmin(['ViewAny', 'Update']);
        $foreign = $this->suppression($this->otherSite);
        $global = EmailSuppression::factory()->create();

        foreach ([$foreign, $global] as $record) {
            $record->site_id = $this->site->id;
            $record->site_scope_key = 'site:' . $this->site->id;
            $this->assertDenied(fn (): mixed => ReleaseEmailSuppressionAction::run($record));
            $this->assertNull($record->refresh()->released_at);
            try {
                Livewire::test(ListEmailSuppressions::class)->callTableAction('release', $record);
                $this->fail('A foreign record must not resolve for a table action.');
            } catch (ActionNotResolvableException) {
                $this->addToAssertionCount(1);
            }

            $this->assertNull($record->refresh()->released_at);
        }
    }

    #[Test]
    public function an_invalid_or_missing_selected_site_cannot_write_suppressions(): void
    {
        $this->siteAdmin(['ViewAny', 'Create']);
        session()->put('capell.current_site_id', $this->otherSite->id);
        $this->assertDenied(fn (): mixed => AddEmailSuppressionAction::run('denied@example.test', $this->site->id));
        $this->assertSame(0, EmailSuppression::query()->count());

        resolve(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->actingAsAdmin();
        $this->assertTrue($this->authenticatedUser()->isGlobalAdmin());
        session()->forget('capell.current_site_id');
        $this->assertDenied(fn (): mixed => AddEmailSuppressionAction::run('denied@example.test', $this->site->id));
        $this->assertSame(0, EmailSuppression::query()->count());
    }

    #[Test]
    public function invalid_email_is_rejected_and_readding_a_released_address_reactivates_it(): void
    {
        $this->siteAdmin(['ViewAny', 'Create']);
        Livewire::test(ListEmailSuppressions::class)
            ->callAction('addSuppression', data: ['email' => 'invalid'])
            ->assertHasActionErrors(['email']);
        $this->assertSame(0, EmailSuppression::query()->count());

        $record = $this->suppression($this->site, ['email' => 'person@example.test', 'email_hash' => hash('sha256', 'person@example.test'), 'released_at' => now()]);
        Livewire::test(ListEmailSuppressions::class)
            ->callAction('addSuppression', data: ['email' => 'PERSON@example.test'])
            ->assertHasNoActionErrors();
        $this->assertSame(1, EmailSuppression::query()->count());
        $this->assertNull($record->refresh()->released_at);
        $this->assertTrue(CheckEmailSuppressionAction::run('person@example.test', $record->site_scope_key));
    }

    #[Test]
    public function somebody_who_looks_after_every_site_lifts_the_blocks_that_count_for_all_of_them(): void
    {
        $this->actingAsAdmin();
        session()->forget('capell.current_site_id');
        $shared = EmailSuppression::factory()->create(['reason' => SuppressionReason::Bounce]);
        $ofOneSite = $this->suppression($this->site);

        Livewire::test(ListEmailSuppressions::class)
            ->assertCanSeeTableRecords([$shared])
            ->assertCanNotSeeTableRecords([$ofOneSite])
            ->callTableAction('release', $shared)
            ->assertHasNoTableActionErrors();

        $this->assertInstanceOf(CarbonImmutable::class, $shared->refresh()->released_at);
        $this->assertFalse(CheckEmailSuppressionAction::run((string) $shared->email, 'global'));
        $activity = ActivityLogCompat::activityModelClass();
        $release = $activity::query()->where('log_name', 'email-suppressions')->where('event', 'released')->sole();
        $this->assertNull(ActivityLogCompat::properties($release)['site_id']);
        $this->assertDenied(fn (): mixed => ReleaseEmailSuppressionAction::run($ofOneSite));
        $this->assertNull($ofOneSite->refresh()->released_at);
    }

    #[Test]
    public function somebody_who_looks_after_some_sites_neither_sees_nor_lifts_a_block_for_all_of_them(): void
    {
        $actor = $this->siteAdmin(['ViewAny', 'Update']);
        $actor->assignRoleForSite($this->otherSite, Role::query()->create(['name' => 'site_member', 'guard_name' => 'web', 'team_id' => $this->otherSite->id]));

        $shared = EmailSuppression::factory()->create();

        // No site is chosen, and there are two to choose from.
        session()->forget('capell.current_site_id');
        resolve(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->assertSame(0, EmailSuppressionResource::queryForSite(null)->count());
        $this->assertDenied(fn (): mixed => ReleaseEmailSuppressionAction::run($shared));
        $this->assertNull($shared->refresh()->released_at);
    }

    #[Test]
    public function the_note_about_a_block_for_every_site_needs_no_site(): void
    {
        $this->actingAsAdmin();
        session()->forget('capell.current_site_id');
        $shared = EmailSuppression::factory()->create();
        config()->set([
            'database.connections.release-audit-test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'activitylog.database_connection' => 'release-audit-test',
        ]);

        $this->assertTrue(ReleaseEmailSuppressionAction::run($shared));

        $this->assertNull($shared->getConnection()->table('email_suppression_releases')->sole()->site_id);
    }

    /** @param Application $app
     * @return class-string[]
     */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [...parent::getPackageProviders($app), AdminPanelProvider::class];
    }

    private function releaseMigrationConnection(): Connection
    {
        config()->set('database.connections.' . self::RELEASE_MIGRATION_CONNECTION, ['driver' => 'sqlite', 'database' => ':memory:']);
        $this->artisan('migrate:install', ['--database' => self::RELEASE_MIGRATION_CONNECTION])->assertSuccessful();

        return DB::connection(self::RELEASE_MIGRATION_CONNECTION);
    }

    private function createForeignReleaseTable(Connection $connection): string
    {
        config()->set('capell.database.table_aliases.email_suppression_releases', 'host_release_history');
        $table = TableName::resolve('email_suppression_releases');
        $connection->getSchemaBuilder()->create($table, static function (Blueprint $blueprint): void {
            $blueprint->string('payload');
        });
        $connection->table($table)->insert(['payload' => 'host data']);

        return $table;
    }

    private function suppressionListSnapshot(string $html): string
    {
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);
        $componentName = Livewire::new(ListEmailSuppressions::class)->getName();
        $snapshot = collect($matches[1])->map(fn (string $snapshot): string => html_entity_decode($snapshot, ENT_QUOTES))
            ->first(fn (string $snapshot): bool => data_get(json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR), 'memo.name') === $componentName);
        $this->assertIsString($snapshot);

        return $snapshot;
    }

    /** @param list<string> $abilities */
    private function siteAdmin(array $abilities): User
    {
        config()->set('permission.teams', true);
        $registrar = resolve(PermissionRegistrar::class);
        $registrar->teams = true;
        $registrar->setPermissionsTeamId($this->site->id);

        $user = $this->createUser();
        Role::findOrCreate('suppression_admin', 'web');
        $user->assignRoleForSite($this->site, 'suppression_admin');
        foreach ($abilities as $ability) {
            $user->givePermissionTo(Permission::findOrCreate($ability . ':EmailSuppression', 'web'));
        }

        $registrar->forgetCachedPermissions();
        $this->actingAs($user);
        session()->put('capell.current_site_id', $this->site->id);

        return $user;
    }

    /** @param array<string, mixed> $attributes */
    private function suppression(Site $site, array $attributes = []): EmailSuppression
    {
        return EmailSuppression::factory()->create([
            'site_id' => $site->id,
            'site_scope_key' => 'site:' . $site->id,
            ...$attributes,
        ]);
    }

    private function assertDenied(callable $operation): void
    {
        try {
            $operation();
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Expected authorisation to refuse this operation.');
    }
}
