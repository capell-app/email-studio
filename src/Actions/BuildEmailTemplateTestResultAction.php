<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Data\EmailTemplateTestResultData;
use Capell\EmailStudio\Enums\EmailMessageStatus;
use Capell\EmailStudio\Enums\EmailRecipientStatus;
use Capell\EmailStudio\Models\EmailMessage;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

class BuildEmailTemplateTestResultAction
{
    use AsFake;
    use AsObject;

    public function handle(EmailMessage $message): EmailTemplateTestResultData
    {
        $message->loadMissing('recipients');
        $suppressed = $message->recipients->isNotEmpty()
            && $message->recipients->every('status', EmailRecipientStatus::Suppressed);
        [$outcome, $status] = match (true) {
            $suppressed => ['suppressed', 'warning'],
            $message->status === EmailMessageStatus::Sent => ['accepted', 'success'],
            $message->status === EmailMessageStatus::PartiallyFailed => ['partial', 'warning'],
            $message->status === EmailMessageStatus::Failed => ['failed', 'danger'],
            $message->status === EmailMessageStatus::Uncertain => ['uncertain', 'warning'],
            default => ['pending', 'warning'],
        };

        // Provider errors can contain credentials or personal data. Use safe guidance only.
        return new EmailTemplateTestResultData(
            title: (string) __('capell-email-studio::templates.messages.test_' . $outcome),
            body: (string) __('capell-email-studio::templates.messages.test_' . $outcome . '_help'),
            status: $status,
        );
    }
}
