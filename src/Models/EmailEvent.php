<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Models;

use Capell\Core\Support\TableName;
use Capell\EmailStudio\Database\Factories\EmailEventFactory;
use Capell\EmailStudio\Enums\EmailEventType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * @property int $id
 * @property int|null $site_id
 * @property string|null $site_scope_key
 * @property int $email_profile_id
 * @property int|null $email_message_id
 * @property int|null $email_recipient_id
 * @property EmailEventType $type
 * @property string|null $provider_event_id
 * @property string $idempotency_key
 * @property array<string, mixed>|null $provider_payload
 * @property CarbonImmutable $occurred_at
 */
class EmailEvent extends Model
{
    /** @use HasFactory<EmailEventFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'site_id',
        'site_scope_key',
        'email_profile_id',
        'email_message_id',
        'email_recipient_id',
        'type',
        'provider_event_id',
        'idempotency_key',
        'provider_payload',
        'occurred_at',
    ];

    protected static string $factory = EmailEventFactory::class;

    #[Override]
    public function getTable(): string
    {
        $tableName = config('capell-email-studio.tables.events');

        return TableName::resolve(is_string($tableName) ? $tableName : 'email_events');
    }

    /**
     * @return BelongsTo<EmailProfile, $this>
     */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(EmailProfile::class, 'email_profile_id');
    }

    /**
     * @return BelongsTo<EmailMessage, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(EmailMessage::class, 'email_message_id');
    }

    /**
     * @return BelongsTo<EmailRecipient, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(EmailRecipient::class, 'email_recipient_id');
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'type' => EmailEventType::class,
            'provider_payload' => 'encrypted:array',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
