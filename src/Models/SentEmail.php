<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Models;

use Capell\EmailStudio\Support\EmailAddressNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use jdavidbakr\MailTracker\Model\SentEmail as VendorSentEmail;
use Override;

/**
 * @property int $id
 * @property string $hash
 * @property string|null $headers
 * @property string|null $sender_name
 * @property string|null $sender_email
 * @property string|null $recipient_name
 * @property string|null $recipient_email
 * @property string|null $recipient_email_hash
 * @property string|null $subject
 * @property string|null $content
 * @property int|null $opens
 * @property int|null $clicks
 * @property string|null $message_id
 * @property Collection<int|string, mixed>|null $meta
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $opened_at
 * @property CarbonImmutable|null $clicked_at
 */
class SentEmail extends VendorSentEmail
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    protected $table = 'sent_emails';

    /** @var list<string> */
    protected $fillable = [
        'hash',
        'headers',
        'sender_name',
        'sender_email',
        'recipient_name',
        'recipient_email',
        'subject',
        'content',
        'opens',
        'clicks',
        'message_id',
        'meta',
        'opened_at',
        'clicked_at',
        'created_at',
        'updated_at',
    ];

    /**
     * @return HasMany<SentEmailUrlClicked, $this>
     */
    public function clickRows(): HasMany
    {
        return $this->hasMany(SentEmailUrlClicked::class, 'sent_email_id');
    }

    /**
     * The vendor accessor returns the raw column, which would hand back the ciphertext now that the
     * copy is stored encrypted. A copy kept in a file instead of the column is read as before.
     */
    #[Override]
    public function getContentAttribute(): ?string
    {
        $stored = $this->attributes['content'] ?? null;

        if (is_string($stored) && $stored !== '') {
            $content = $this->fromEncryptedString($stored);

            return is_string($content) ? $content : null;
        }

        return parent::getContentAttribute();
    }

    #[Override]
    protected static function booted(): void
    {
        // Lets privacy requests find a person's tracked mail without decrypting every row.
        static::saving(static function (SentEmail $sentEmail): void {
            $recipient = $sentEmail->recipient_email;
            $sentEmail->recipient_email_hash = is_string($recipient) && $recipient !== ''
                ? (new EmailAddressNormalizer)->hash($recipient)
                : null;
        });
    }

    #[Override]
    protected function casts(): array
    {
        return [
            'headers' => 'encrypted',
            'subject' => 'encrypted',
            'content' => 'encrypted',
            'recipient_email' => 'encrypted',
            'recipient_name' => 'encrypted',
            'meta' => 'collection',
            'opened_at' => 'immutable_datetime',
            'clicked_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
