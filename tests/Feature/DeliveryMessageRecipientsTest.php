<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests\Feature;

use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\EmailStudio\Enums\EmailMessageStatus;
use Capell\EmailStudio\Enums\EmailRecipientStatus;
use Capell\EmailStudio\Filament\Resources\EmailMessages\Pages\ViewEmailMessage;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailRecipient;
use Capell\EmailStudio\Tests\EmailStudioTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Livewire\Livewire;
use Override;
use PHPUnit\Framework\Attributes\Test;

final class DeliveryMessageRecipientsTest extends EmailStudioTestCase
{
    use CreatesAdminUser;

    /** Red before: the screen showed the number of recipients and nothing about any of them. */
    #[Test]
    public function a_partially_failed_message_shows_who_did_not_receive_it_and_why(): void
    {
        $this->actingAsAdmin();
        $message = EmailMessage::factory()->create(['status' => EmailMessageStatus::PartiallyFailed]);
        EmailRecipient::factory()->for($message, 'message')->create([
            'email' => 'received@example.test',
            'status' => EmailRecipientStatus::Sent,
        ]);
        EmailRecipient::factory()->for($message, 'message')->create([
            'email' => 'missed@example.test',
            'status' => EmailRecipientStatus::Failed,
            'failure_reason' => 'Mailbox full',
        ]);

        Livewire::test(ViewEmailMessage::class, ['record' => $message->getRouteKey()])
            ->assertSuccessful()
            ->assertSee('received@example.test')
            ->assertSee('missed@example.test')
            ->assertSee('Mailbox full');
    }

    /** @return array<class-string> */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [...parent::getPackageProviders($app), AdminPanelProvider::class];
    }
}
