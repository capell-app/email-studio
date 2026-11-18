<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Enums;

use Filament\Support\Contracts\HasLabel;

enum EmailProviderType: string implements HasLabel
{
    case Fake = 'fake';
    case Smtp = 'smtp';
    case Postmark = 'postmark';
    case Mailgun = 'mailgun';
    case Ses = 'ses';
    case Resend = 'resend';

    public function getLabel(): string
    {
        return __('capell-email-studio::generic.providers.' . $this->value);
    }

    /**
     * Provider settings that authenticate provider webhooks. They are stored encrypted, never shown back, and
     * replaced only when a new value is entered.
     *
     * @return list<string>
     */
    public function webhookSecretKeys(): array
    {
        return match ($this) {
            self::Postmark => ['webhook_username', 'webhook_password'],
            self::Mailgun => ['webhook_signing_key'],
            self::Resend, self::Smtp => ['webhook_secret'],
            self::Ses, self::Fake => [],
        };
    }

    /**
     * Provider settings that are safe to show back to an administrator.
     *
     * @return list<string>
     */
    public function plainSettingKeys(): array
    {
        return match ($this) {
            self::Ses => ['mailer', 'sns_topic_arn'],
            self::Fake => [],
            default => ['mailer'],
        };
    }
}
