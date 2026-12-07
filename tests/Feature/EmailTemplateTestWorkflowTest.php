<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests\Feature;

use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use BezhanSalleh\FilamentShield\Support\Utils;
use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\Core\Models\Site;
use Capell\EmailStudio\Actions\BuildEmailTemplatePreviewAction;
use Capell\EmailStudio\Actions\CreateDefaultEmailTemplateThemeAction;
use Capell\EmailStudio\Actions\CreateEmailTemplateOverrideAction;
use Capell\EmailStudio\Actions\DeliverEmailMessageAction;
use Capell\EmailStudio\Actions\SendEmailAction;
use Capell\EmailStudio\Actions\SendEmailTemplateTestAction;
use Capell\EmailStudio\Actions\SuppressEmailAddressAction;
use Capell\EmailStudio\Contracts\EmailProviderAdapter;
use Capell\EmailStudio\Data\EmailAddressData;
use Capell\EmailStudio\Data\EmailHeaderData;
use Capell\EmailStudio\Data\EmailTemplateDefinitionData;
use Capell\EmailStudio\Data\EmailTemplateVariableData;
use Capell\EmailStudio\Data\ProviderSendResultData;
use Capell\EmailStudio\Data\SendEmailData;
use Capell\EmailStudio\Enums\EmailMessageStatus;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Enums\EmailRecipientStatus;
use Capell\EmailStudio\Enums\EmailVariantStatus;
use Capell\EmailStudio\Enums\SuppressionReason;
use Capell\EmailStudio\Filament\Resources\EmailMessages\EmailMessageResource;
use Capell\EmailStudio\Filament\Resources\EmailMessages\Pages\ListEmailMessages;
use Capell\EmailStudio\Filament\Resources\EmailMessages\Pages\ViewEmailMessage;
use Capell\EmailStudio\Filament\Resources\EmailTemplates\Pages\ListEmailTemplates;
use Capell\EmailStudio\Filament\Resources\EmailTemplateThemes\Pages\CreateEmailTemplateTheme;
use Capell\EmailStudio\Filament\Resources\EmailTemplateThemes\Pages\EditEmailTemplateTheme;
use Capell\EmailStudio\Filament\Resources\EmailTemplateThemes\Pages\ListEmailTemplateThemes;
use Capell\EmailStudio\Filament\Resources\EmailTemplateVariants\Pages\EditEmailTemplateVariant;
use Capell\EmailStudio\Filament\Resources\EmailTemplateVariants\Pages\ListEmailTemplateVariants;
use Capell\EmailStudio\Filament\Resources\SentEmails\Pages\ListSentEmails;
use Capell\EmailStudio\Filament\Resources\SentEmails\Pages\ViewSentEmail;
use Capell\EmailStudio\Jobs\SendEmailJob;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Models\EmailRecipient;
use Capell\EmailStudio\Models\EmailTemplateRegistration;
use Capell\EmailStudio\Models\EmailTemplateTheme;
use Capell\EmailStudio\Models\EmailTemplateVariant;
use Capell\EmailStudio\Models\SentEmail;
use Capell\EmailStudio\Support\EmailProviderRegistry;
use Capell\EmailStudio\Support\EmailTemplateRegistry;
use Capell\EmailStudio\Tests\EmailStudioTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Carbon\CarbonImmutable;
use Filament\Actions\Exceptions\ActionNotResolvableException;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Iterator;
use Livewire\Livewire;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Spatie\LaravelData\DataCollection;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class EmailTemplateTestWorkflowTest extends EmailStudioTestCase
{
    use CreatesAdminUser;

    /** @return Iterator<int, array{bool}> */
    public static function templateSources(): Iterator
    {
        yield [false];
        yield [true];
    }

    /** @return Iterator<string, array{bool, EmailProviderType}> */
    public static function smtpSources(): Iterator
    {
        foreach ([EmailProviderType::Smtp, EmailProviderType::Postmark] as $provider) {
            yield $provider->value . ' live' => [false, $provider];
            yield $provider->value . ' draft' => [true, $provider];
        }
    }

    /** @return Iterator<int, array{string, string, string}> */
    public static function outcomes(): Iterator
    {
        yield ['accepted', 'success', 'test_accepted'];
        yield ['rejected', 'danger', 'test_failed'];
        yield ['exception', 'warning', 'test_uncertain'];
        yield ['suppressed', 'warning', 'test_suppressed'];
    }

    /** @return Iterator<int, array{string}> */
    public static function invalidDrafts(): Iterator
    {
        yield ['template'];
        yield ['site'];
        yield ['locale'];
        yield ['retired'];
        yield ['deleted'];
    }

    #[Test]
    public function saved_draft_actions_render_and_send_selected_content_without_activation(): void
    {
        $this->prepareWorkflow();
        $draft = CreateEmailTemplateOverrideAction::run('workflow.sample');
        $draft->update(['subject' => 'Draft {{ name }}', 'html_body' => '<p>Draft {{ name }}</p>']);

        $active = EmailTemplateVariant::factory()->for($draft->template, 'template')->create([
            'status' => EmailVariantStatus::Active, 'locale' => 'en', 'subject' => 'Live {{ name }}',
            'html_body' => '<p>Live {{ name }}</p>',
        ]);
        $registration = EmailTemplateRegistration::query()->where('template_key', 'workflow.sample')->sole();
        $livePreview = BuildEmailTemplatePreviewAction::run($registration);
        $this->assertSame('Live Sample reader', $livePreview->rendered?->subject);
        $page = Livewire::test(EditEmailTemplateVariant::class, ['record' => $draft->getRouteKey()]);
        $page->mountAction('preview_draft');
        $page->assertActionMounted('preview_draft');

        $instance = $page->instance();
        $this->assertInstanceOf(EditEmailTemplateVariant::class, $instance);
        $content = $instance->getMountedAction()?->getModalContent();
        $this->assertInstanceOf(View::class, $content);
        $html = $content->render();
        $this->assertStringContainsString('Draft Sample reader', $html);
        $this->assertStringNotContainsString('Live Sample reader', $html);
        $page->unmountAction();
        $page->callAction('send_draft_test', ['email' => 'tester@example.test'])->assertHasNoActionErrors();
        $message = EmailMessage::query()->sole();
        $this->assertSame($draft->id, $message->email_template_variant_id);
        $this->assertSame('Draft Sample reader', $message->subject);
        $this->assertStringContainsString('Draft Sample reader', (string) $message->rendered_html);
        $this->assertSame(EmailVariantStatus::Draft, $draft->refresh()->status);
        $this->assertSame(EmailVariantStatus::Active, $active->refresh()->status);
        $ordinary = $this->ordinarySend();
        $this->assertSame($active->id, $ordinary->email_template_variant_id);
        $this->assertSame('Live Sample reader', $ordinary->subject);
    }

    #[Test]
    #[DataProvider('templateSources')]
    public function actual_test_action_confines_both_storage_and_provider_payload_to_test_to_addresses(bool $active): void
    {
        $this->prepareWorkflow();
        if ($active) {
            $variant = CreateEmailTemplateOverrideAction::run('workflow.sample');
            $variant->update(['status' => EmailVariantStatus::Active]);
        }

        $payloads = [];
        $adapter = Mockery::mock(EmailProviderAdapter::class);
        $adapter->shouldReceive('send')->twice()->andReturnUsing(function (EmailMessage $message) use (&$payloads): ProviderSendResultData {
            $payloads[] = $message->recipients->mapWithKeys(fn (EmailRecipient $recipient): array => [$recipient->email => $recipient->type])->all();

            return new ProviderSendResultData(successful: true);
        });
        resolve(EmailProviderRegistry::class)->register(EmailProviderType::Fake, $adapter);
        $registration = EmailTemplateRegistration::query()->where('template_key', 'workflow.sample')->sole();
        Livewire::test(ListEmailTemplates::class)
            ->callAction(TestAction::make('send_test')->table($registration), ['email' => 'tester@example.test'])
            ->assertHasNoActionErrors();
        $test = EmailMessage::query()->sole();
        $this->assertSame(['tester@example.test' => 'to'], $test->recipients->mapWithKeys(fn (EmailRecipient $recipient): array => [$recipient->email => $recipient->type])->all());
        $this->ordinarySend();
        $this->assertSame([
            ['tester@example.test' => 'to'],
            ['customer@example.test' => 'to', 'cc-sentinel@example.test' => 'cc', 'bcc-sentinel@example.test' => 'bcc'],
        ], $payloads);
    }

    #[Test]
    #[DataProvider('smtpSources')]
    public function cancelled_smtp_test_is_reported_as_failed_without_a_transport_handoff(bool $draft, EmailProviderType $provider): void
    {
        $this->prepareWorkflow();
        $transport = $this->prepareSmtpTransport($provider);
        Event::listen(MessageSending::class, static fn (): bool => false);

        $this->sendSmtpTestFromFilament($draft);

        $this->assertCount(0, $transport->messages());
        $message = EmailMessage::query()->with('recipients')->sole();
        $this->assertSame(EmailMessageStatus::Failed, $message->status);
        $this->assertInstanceOf(CarbonImmutable::class, $message->failed_at);
        $this->assertNull($message->sent_at);
        $this->assertSame(EmailRecipientStatus::Failed, $message->recipients->sole()->status);
        $this->assertNull($message->recipients->sole()->sent_at);
        $this->assertNull($message->recipients->sole()->provider_message_id);
        $this->assertDeliveryNotice('danger', 'failed');
    }

    #[Test]
    #[DataProvider('smtpSources')]
    public function post_handoff_smtp_exception_requires_reconciliation_and_does_not_resend(bool $draft, EmailProviderType $provider): void
    {
        $this->prepareWorkflow();
        $transport = $this->prepareSmtpTransport($provider);
        Event::listen(MessageSent::class, static function (): never {
            throw new RuntimeException('credential=post-handoff-secret-sentinel');
        });

        $this->sendSmtpTestFromFilament($draft);

        $this->assertCount(1, $transport->messages());
        $message = EmailMessage::query()->with('recipients')->sole();
        $this->assertSame(EmailMessageStatus::Uncertain, $message->status);
        $this->assertNull($message->failed_at);
        $this->assertNull($message->sent_at);
        $this->assertSame(EmailRecipientStatus::Queued, $message->recipients->sole()->status);
        $this->assertNull($message->recipients->sole()->failure_reason);
        $this->assertDeliveryNotice('warning', 'uncertain');

        $this->assertSame(EmailMessageStatus::Uncertain, DeliverEmailMessageAction::run($message)->status);
        $this->assertCount(1, $transport->messages());
    }

    #[Test]
    public function a_queued_post_handoff_exception_remains_uncertain_and_is_not_retried(): void
    {
        $this->prepareWorkflow();
        Queue::fake();
        $transport = $this->prepareSmtpTransport();
        Event::listen(MessageSent::class, static function (): never {
            throw new RuntimeException('Post-handoff listener failed.');
        });
        $message = $this->ordinarySend(queue: true);
        $job = new SendEmailJob($message->id);
        // The provider may have sent it, so the job ends without a retry that could send it twice.
        $job->handle();

        $this->assertCount(1, $transport->messages());
        $this->assertSame(EmailMessageStatus::Uncertain, $message->refresh()->status);
        $this->assertNull($message->failed_at);
        $this->assertSame([EmailRecipientStatus::Queued], $message->recipients->pluck('status')->unique()->values()->all());
        $job->handle();
        $this->assertCount(1, $transport->messages());
    }

    #[Test]
    #[DataProvider('outcomes')]
    public function actual_test_action_reports_persisted_delivery_outcomes_without_exposing_provider_secrets(string $outcome, string $status, string $titleKey): void
    {
        $this->prepareWorkflow();
        if ($outcome === 'suppressed') {
            SuppressEmailAddressAction::run('tester@example.test', SuppressionReason::Manual);
        } else {
            $adapter = Mockery::mock(EmailProviderAdapter::class);
            if ($outcome === 'exception') {
                $adapter->shouldReceive('send')->once()->andThrow(new RuntimeException('credential=secret-sentinel'));
            } else {
                $adapter->shouldReceive('send')->once()->andReturn(new ProviderSendResultData(
                    successful: $outcome === 'accepted',
                    failureReason: $outcome === 'accepted' ? null : 'credential=secret-sentinel',
                ));
            }

            resolve(EmailProviderRegistry::class)->register(EmailProviderType::Fake, $adapter);
        }

        $registration = EmailTemplateRegistration::query()->where('template_key', 'workflow.sample')->sole();
        Livewire::test(ListEmailTemplates::class)
            ->callAction(TestAction::make('send_test')->table($registration), ['email' => 'tester@example.test'])
            ->assertHasNoActionErrors();
        $mailbox = resolve(NotificationMailbox::class);
        $mailbox->flush();

        $notice = $mailbox->pull()[0];
        $this->assertSame($status, $notice['status']);
        $this->assertSame(__("capell-email-studio::templates.messages.{$titleKey}"), $notice['title']);
        $message = EmailMessage::query()->sole();
        $this->assertSame(match ($outcome) {
            'accepted' => EmailMessageStatus::Sent,
            'exception' => EmailMessageStatus::Uncertain,
            default => EmailMessageStatus::Failed,
        }, $message->status);
        $notifications = json_encode($notice, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $this->assertStringNotContainsString('secret-sentinel', $notifications);
        $this->assertStringContainsString(EmailMessageResource::getUrl('view', ['record' => $message]), $notifications);
    }

    #[Test]
    public function delivery_investigation_finds_queued_failed_uncertain_and_sent_records_even_without_engagement(): void
    {
        $this->prepareWorkflow();
        foreach ([EmailMessageStatus::Queued, EmailMessageStatus::Failed, EmailMessageStatus::Uncertain, EmailMessageStatus::Sent] as $status) {
            $reason = match ($status) {
                EmailMessageStatus::Failed => 'Provider rejected the fixture recipient.',
                EmailMessageStatus::Uncertain => 'Provider outcome requires reconciliation.',
                default => null,
            };
            $message = EmailMessage::factory()->create([
                'status' => $status, 'subject' => 'Investigation ' . $status->value,
                'queued_at' => now()->subMinute(),
                'sent_at' => $status === EmailMessageStatus::Sent ? now() : null,
                'failed_at' => $status === EmailMessageStatus::Failed ? now() : null,
                'failure_reason' => $reason,
            ]);
            EmailRecipient::factory()->for($message, 'message')->create(['email' => 'support-search@example.test', 'email_hash' => hash('sha256', 'support-search@example.test')]);
            Livewire::test(ListEmailMessages::class)->filterTable('recipient_email', ['email' => 'support-search@example.test'])->assertCanSeeTableRecords([$message]);
            $view = Livewire::test(ViewEmailMessage::class, ['record' => $message->getRouteKey()])->assertSuccessful()->assertSee($status->getLabel());
            if ($reason !== null) {
                $view->assertSee($reason);
            }

            if ($status === EmailMessageStatus::Sent) {
                $tracked = SentEmail::query()->create([
                    'hash' => 'investigation-sent-without-opens', 'subject' => $message->subject,
                    'recipient_email' => 'support-search@example.test', 'opens' => 0, 'clicks' => 0,
                ]);
                Livewire::test(ListSentEmails::class)->assertCanSeeTableRecords([$tracked]);
                $this->assertSame(0, $tracked->opens);
                $this->assertSame(EmailMessageStatus::Sent, $message->refresh()->status);
            }
        }
    }

    #[Test]
    public function draft_preview_and_test_use_selected_locale_theme_and_delivery_profile(): void
    {
        $this->prepareWorkflow();
        resolve(EmailTemplateRegistry::class)->registerDefinition(new EmailTemplateDefinitionData(
            key: 'workflow.sample',
            packageName: 'capell-app/email-studio',
            name: 'French sample',
            variables: [new EmailTemplateVariableData('name', sampleValue: 'Lecteur')],
            defaultLocale: 'fr',
            subject: 'Bonjour {{ name }}',
            html: '<p>Bonjour {{ name }}</p>',
        ));
        $profile = EmailProfile::factory()->create(['provider' => EmailProviderType::Fake, 'is_default' => false]);
        $theme = CreateDefaultEmailTemplateThemeAction::run(null, 'global', 'sample-theme', 'Theme sentinel');
        $draft = CreateEmailTemplateOverrideAction::run('workflow.sample', locale: 'fr', emailProfileId: $profile->id);
        $draft->update(['email_template_theme_id' => $theme->id]);

        $preview = BuildEmailTemplatePreviewAction::run($draft);
        $this->assertNotNull($preview->rendered);
        $this->assertSame('Bonjour Lecteur', $preview->rendered->subject);
        $this->assertStringContainsString('Theme sentinel', (string) $preview->rendered->html);
        Livewire::test(EditEmailTemplateVariant::class, ['record' => $draft->getRouteKey()])
            ->callAction('send_draft_test', ['email' => 'tester@example.test'])->assertHasNoActionErrors();
        $message = EmailMessage::query()->sole();
        $this->assertSame($profile->id, $message->email_profile_id);
        $this->assertSame('Bonjour Lecteur', $message->subject);
        $this->assertStringContainsString('Theme sentinel', (string) $message->rendered_html);
    }

    #[Test]
    #[DataProvider('invalidDrafts')]
    public function selected_draft_rejects_mismatched_and_stale_identity(string $mismatch): void
    {
        $this->prepareWorkflow();
        $draft = CreateEmailTemplateOverrideAction::run('workflow.sample');
        $key = 'workflow.sample';
        $siteId = null;
        $scope = 'global';
        $locale = 'en';
        if ($mismatch === 'template') {
            $key = 'other.template';
        } elseif ($mismatch === 'site') {
            $siteId = 42;
            $scope = 'site:42';
        } elseif ($mismatch === 'locale') {
            $locale = 'fr';
        } elseif ($mismatch === 'retired') {
            $draft->update(['status' => EmailVariantStatus::Retired]);
        } else {
            $draft->delete();
        }

        try {
            SendEmailTemplateTestAction::run($key, 'tester@example.test', siteId: $siteId, siteScopeKey: $scope, locale: $locale, variantId: $draft->id);
            self::fail('Invalid draft identity must not create or send a message.');
        } catch (ModelNotFoundException|HttpException) {
            $this->assertSame(0, EmailMessage::query()->count());
        }
    }

    #[Test]
    public function denied_variant_actor_cannot_mount_or_send_a_draft(): void
    {
        $this->prepareWorkflow();
        $draft = CreateEmailTemplateOverrideAction::run('workflow.sample');
        $this->actingAsRole('panel_user');
        Livewire::test(EditEmailTemplateVariant::class, ['record' => $draft->getRouteKey()])->assertNotFound();
        $this->assertFalse(Gate::allows('update', $draft));
        $this->expectException(AuthorizationException::class);
        BuildEmailTemplatePreviewAction::run($draft);
    }

    #[Test]
    public function a_foreign_site_registration_is_hidden_from_the_list_and_cannot_be_sent(): void
    {
        $this->prepareWorkflow();
        $site = Site::factory()->create();
        $registration = EmailTemplateRegistration::query()->where('template_key', 'workflow.sample')->sole();
        $registration->update(['site_id' => $site->id, 'site_scope_key' => 'site:' . $site->id]);
        $this->actingAsRole('panel_user');
        $permission = FilamentShield::defaultPermissionKeyBuilder(affix: 'view_any', separator: Utils::getConfig()->permissions->separator, subject: 'EmailTemplateRegistration', case: Utils::getConfig()->permissions->case);
        Permission::findOrCreate($permission, 'web');
        $this->authenticatedUser()->givePermissionTo($permission);
        Livewire::test(ListEmailTemplates::class)
            ->assertCanNotSeeTableRecords([$registration]);

        try {
            Livewire::test(ListEmailTemplates::class)
                ->call('mountAction', 'send_test', [], ['table' => true, 'recordKey' => $registration->getRouteKey()])
                ->call('callMountedAction', ['email' => 'forged@example.test']);
        } catch (ActionNotResolvableException) {
            // The foreign row is outside the actor's list query, so the action cannot resolve it.
        }

        $this->assertSame(0, EmailMessage::query()->count());
    }

    #[Test]
    public function a_partial_result_reports_partial_acceptance_and_hides_log_links_from_unauthorised_actors(): void
    {
        $this->prepareWorkflow();
        $message = EmailMessage::factory()->create(['status' => EmailMessageStatus::PartiallyFailed]);
        EmailRecipient::factory()->for($message, 'message')->create(['status' => EmailRecipientStatus::Sent]);
        EmailRecipient::factory()->for($message, 'message')->create(['status' => EmailRecipientStatus::Failed, 'failure_reason' => 'credential=secret-sentinel']);
        SendEmailTemplateTestAction::mock()->shouldReceive('handle')->once()->andReturn($message);
        $site = Site::factory()->create();
        $registration = EmailTemplateRegistration::query()->where('template_key', 'workflow.sample')->sole();
        $registration->update(['site_id' => $site->id, 'site_scope_key' => 'site:' . $site->id]);

        $permission = FilamentShield::defaultPermissionKeyBuilder(affix: 'view_any', separator: Utils::getConfig()->permissions->separator, subject: 'EmailTemplateRegistration', case: Utils::getConfig()->permissions->case);
        $this->actingAsSiteEditor($site, [$permission]);
        Livewire::test(ListEmailTemplates::class)
            ->callAction(TestAction::make('send_test')->table($registration), ['email' => 'tester@example.test'])->assertHasNoActionErrors();
        $mailbox = resolve(NotificationMailbox::class);
        $mailbox->flush();

        $notice = $mailbox->pull()[0];
        $this->assertSame('warning', $notice['status']);
        $this->assertSame(__('capell-email-studio::templates.messages.test_partial'), $notice['title']);
        $this->assertSame([], $notice['actions']);
        $this->assertStringNotContainsString('secret-sentinel', json_encode($notice, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function an_administrator_can_save_a_theme_and_explicitly_make_it_the_default(): void
    {
        $this->prepareWorkflow();
        $original = CreateDefaultEmailTemplateThemeAction::run(null, 'global', 'original', 'Original');
        Livewire::test(CreateEmailTemplateTheme::class)
            ->fillForm(['site_scope_key' => 'global', 'key' => 'alternative', 'name' => 'Alternative theme'])
            ->call('create')->assertHasNoFormErrors();
        $theme = EmailTemplateTheme::query()->where('key', 'alternative')->sole();
        $this->assertFalse($theme->is_default);

        Livewire::test(EditEmailTemplateTheme::class, ['record' => $theme->getRouteKey()])
            ->fillForm(['name' => 'Reviewed theme', 'colors.body_color' => '#123456'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('Reviewed theme', $theme->refresh()->name);
        $this->assertSame('#123456', $theme->colors['body_color'] ?? null);
        $this->assertTrue($original->refresh()->is_default);

        Livewire::test(ListEmailTemplateThemes::class)->assertCanSeeTableRecords([$original, $theme])
            ->callAction(TestAction::make('make_default')->table($theme))->assertHasNoActionErrors();
        $this->assertTrue($theme->refresh()->is_default);
        $this->assertFalse($original->refresh()->is_default);
    }

    #[Test]
    public function the_variant_list_filters_drafts_and_activation_retires_only_the_previous_live_variant(): void
    {
        $this->prepareWorkflow();
        $draft = CreateEmailTemplateOverrideAction::run('workflow.sample');
        $active = EmailTemplateVariant::factory()->for($draft->template, 'template')->create([
            'status' => EmailVariantStatus::Active, 'locale' => $draft->locale,
        ]);
        Livewire::test(ListEmailTemplateVariants::class)
            ->filterTable('status', EmailVariantStatus::Draft->value)
            ->assertCanSeeTableRecords([$draft])->assertCanNotSeeTableRecords([$active])
            ->callAction(TestAction::make('activate')->table($draft))->assertHasNoActionErrors();
        $this->assertSame(EmailVariantStatus::Active, $draft->refresh()->status);
        $this->assertSame($this->authenticatedUser()->id, $draft->approved_by);
        $this->assertSame(EmailVariantStatus::Retired, $active->refresh()->status);
        $this->assertSame(0, EmailMessage::query()->count());
    }

    #[Test]
    #[DataProvider('templateSources')]
    public function tracked_email_search_filters_and_detail_show_history_with_or_without_stored_content(bool $stored): void
    {
        $this->prepareWorkflow();
        $record = SentEmail::query()->create([
            'hash' => 'history-search', 'subject' => 'Historical workflow email',
            'sender_email' => 'sender@example.test', 'recipient_email' => 'reader@example.test',
            'content' => $stored ? '<p>Historical content sentinel</p>' : null,
            'headers' => $stored ? 'X-Workflow: recorded' : null,
            'opens' => 0, 'clicks' => 0,
        ]);
        $old = SentEmail::query()->create([
            'hash' => 'history-old', 'subject' => 'Older unrelated email',
            'created_at' => now()->subDays(5), 'opens' => 2, 'opened_at' => now()->subDays(4),
            'clicks' => 1, 'clicked_at' => now()->subDays(4), 'content' => '<p>Older content</p>',
        ]);
        Livewire::test(ListSentEmails::class)
            ->filterTable('created_at', ['from' => now()->toDateString(), 'until' => now()->toDateString()])
            ->filterTable('opened', false)->filterTable('clicked', false)
            ->filterTable('content', $stored)
            ->assertCanSeeTableRecords([$record])->assertCanNotSeeTableRecords([$old]);
        $detail = Livewire::test(ViewSentEmail::class, ['record' => $record->getRouteKey()])
            ->assertSuccessful()->assertSee('Historical workflow email')->assertSee('reader@example.test');
        if ($stored) {
            $detail->assertSee('Historical content sentinel')->assertSee('X-Workflow: recorded');
        } else {
            $detail->assertDontSee('Historical content sentinel')->assertDontSee('X-Workflow: recorded');
        }
    }

    #[Test]
    public function a_site_scoped_editor_cannot_see_or_activate_another_sites_or_a_global_variant(): void
    {
        $this->prepareWorkflow();
        $own = Site::factory()->create();
        $foreign = Site::factory()->create();
        $global = CreateEmailTemplateOverrideAction::run('workflow.sample');
        $foreignVariant = CreateEmailTemplateOverrideAction::run('workflow.sample', $foreign->id, 'site:' . $foreign->id);
        $ownVariant = CreateEmailTemplateOverrideAction::run('workflow.sample', $own->id, 'site:' . $own->id);
        $this->actingAsSiteEditor($own, ['ViewAny:EmailTemplateVariant', 'View:EmailTemplateVariant', 'Update:EmailTemplateVariant']);

        $list = Livewire::test(ListEmailTemplateVariants::class)
            ->assertCanSeeTableRecords([$ownVariant])
            ->assertCanNotSeeTableRecords([$global, $foreignVariant]);
        foreach ([$global, $foreignVariant] as $variant) {
            $list->call('mountAction', 'activate', [], ['table' => true, 'recordKey' => $variant->getRouteKey()])
                ->assertActionNotMounted('activate');
            $this->assertFalse(Gate::allows('update', $variant));
            $this->assertSame(EmailVariantStatus::Draft, $variant->refresh()->status);
        }

        $list->callAction(TestAction::make('activate')->table($ownVariant))->assertHasNoActionErrors();
        $this->assertSame(EmailVariantStatus::Active, $ownVariant->refresh()->status);
    }

    #[Test]
    public function a_view_only_user_cannot_create_an_override_draft_from_the_template_list(): void
    {
        $this->prepareWorkflow();
        $site = Site::factory()->create();
        $registration = EmailTemplateRegistration::query()->where('template_key', 'workflow.sample')->sole();
        $registration->update(['site_id' => $site->id, 'site_scope_key' => 'site:' . $site->id]);
        $this->actingAsSiteEditor($site, ['ViewAny:EmailTemplateRegistration', 'View:EmailTemplateRegistration']);

        Livewire::test(ListEmailTemplates::class)
            ->assertActionHidden(TestAction::make('customize')->table($registration))
            ->call('mountAction', 'customize', [], ['table' => true, 'recordKey' => $registration->getRouteKey()])
            ->call('callMountedAction')
            ->assertActionNotMounted('customize');

        $this->assertSame(0, EmailTemplateVariant::query()->count());
    }

    /** @return array<class-string> */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [...parent::getPackageProviders($app), AdminPanelProvider::class];
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsSiteEditor(?Site $site, array $permissions): void
    {
        $registrar = resolve(PermissionRegistrar::class);
        $user = $this->createUser();

        if ($site instanceof Site) {
            config()->set('permission.teams', true);
            $registrar->teams = true;
            $registrar->setPermissionsTeamId($site->id);
            Role::findOrCreate('email_editor', 'web');
            $user->assignRoleForSite($site, 'email_editor');
        }

        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        $registrar->forgetCachedPermissions();
        $this->actingAs($user);
    }

    private function prepareWorkflow(): void
    {
        $this->actingAsAdmin();
        Role::findOrCreate('panel_user', 'web');
        EmailProfile::factory()->create(['provider' => EmailProviderType::Fake, 'is_default' => true]);
        resolve(EmailTemplateRegistry::class)->registerDefinition(new EmailTemplateDefinitionData(
            key: 'workflow.sample',
            packageName: 'capell-app/email-studio',
            name: 'Workflow sample',
            variables: [new EmailTemplateVariableData('name', sampleValue: 'Sample reader')],
            subject: 'Static {{ name }}',
            html: '<p>Static {{ name }}</p>',
            cc: [['email' => 'cc-sentinel@example.test']],
            bcc: [['email' => 'bcc-sentinel@example.test']],
        ));
        EmailTemplateRegistration::factory()->create(['template_key' => 'workflow.sample']);
    }

    private function prepareSmtpTransport(EmailProviderType $provider = EmailProviderType::Smtp): ArrayTransport
    {
        config(['mail.mailers.workflow' => ['transport' => 'array']]);
        EmailProfile::query()->sole()->update([
            'provider' => $provider,
            'provider_settings' => ['mailer' => 'workflow'],
        ]);
        $mailer = Mail::mailer('workflow');
        $this->assertInstanceOf(Mailer::class, $mailer);
        $transport = $mailer->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        return $transport;
    }

    private function sendSmtpTestFromFilament(bool $draft): void
    {
        if ($draft) {
            $variant = CreateEmailTemplateOverrideAction::run('workflow.sample');
            Livewire::test(EditEmailTemplateVariant::class, ['record' => $variant->getRouteKey()])
                ->callAction('send_draft_test', ['email' => 'tester@example.test'])
                ->assertHasNoActionErrors();

            return;
        }

        $registration = EmailTemplateRegistration::query()->where('template_key', 'workflow.sample')->sole();
        Livewire::test(ListEmailTemplates::class)
            ->callAction(TestAction::make('send_test')->table($registration), ['email' => 'tester@example.test'])
            ->assertHasNoActionErrors();
    }

    private function assertDeliveryNotice(string $status, string $outcome): void
    {
        $mailbox = resolve(NotificationMailbox::class);
        $mailbox->flush();

        $notice = $mailbox->pull()[0];
        $this->assertSame($status, $notice['status']);
        $this->assertSame(__("capell-email-studio::templates.messages.test_{$outcome}"), $notice['title']);
        $this->assertSame(__("capell-email-studio::templates.messages.test_{$outcome}_help"), $notice['body']);
        $this->assertStringNotContainsString('secret-sentinel', json_encode($notice, JSON_THROW_ON_ERROR));
    }

    private function ordinarySend(bool $queue = false): EmailMessage
    {
        return SendEmailAction::run(new SendEmailData(
            templateKey: 'workflow.sample',
            to: new DataCollection(EmailAddressData::class, [new EmailAddressData('customer@example.test')]),
            cc: new DataCollection(EmailAddressData::class, []),
            bcc: new DataCollection(EmailAddressData::class, []),
            siteId: null,
            siteScopeKey: 'global',
            emailProfileId: null,
            variables: ['name' => 'Sample reader'],
            headers: new DataCollection(EmailHeaderData::class, []),
            triggeredByType: null,
            triggeredById: null,
            queue: $queue,
        ));
    }
}
