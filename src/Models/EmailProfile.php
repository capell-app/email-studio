<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Models;

use Capell\Core\Models\Site;
use Capell\Core\Support\TableName;
use Capell\EmailStudio\Database\Factories\EmailProfileFactory;
use Capell\EmailStudio\Enums\EmailProviderType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * @property int $id
 * @property int|null $site_id
 * @property string|null $site_scope_key
 * @property string $name
 * @property bool $is_default
 * @property EmailProviderType $provider
 * @property string|null $webhook_endpoint_token_hash
 * @property string $from_email
 * @property string|null $from_name
 * @property string|null $reply_to_email
 * @property string|null $reply_to_name
 * @property array<string, mixed>|null $provider_settings
 * @property bool $track_opens
 * @property bool $track_clicks
 */
class EmailProfile extends Model
{
    /** @use HasFactory<EmailProfileFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'site_id',
        'site_scope_key',
        'name',
        'provider',
        'webhook_endpoint_token_hash',
        'from_email',
        'from_name',
        'reply_to_email',
        'reply_to_name',
        'is_default',
        'track_opens',
        'track_clicks',
        'provider_settings',
    ];

    /**
     * Credentials and the endpoint token hash must never reach serialised output.
     *
     * @var list<string>
     */
    protected $hidden = [
        'webhook_endpoint_token_hash',
        'provider_settings',
    ];

    protected static string $factory = EmailProfileFactory::class;

    #[Override]
    public function getTable(): string
    {
        $tableName = config('capell-email-studio.tables.profiles');

        return TableName::resolve(is_string($tableName) ? $tableName : 'email_profiles');
    }

    /**
     * @return BelongsTo<Site, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function hasWebhookCredentials(): bool
    {
        $provider = $this->provider;
        $settings = is_array($this->provider_settings) ? $this->provider_settings : [];

        foreach ($provider->webhookSecretKeys() as $key) {
            if (! is_string($settings[$key] ?? null) || $settings[$key] === '') {
                return false;
            }
        }

        if ($provider === EmailProviderType::Ses) {
            return is_string($settings['sns_topic_arn'] ?? null) && $settings['sns_topic_arn'] !== '';
        }

        return $provider !== EmailProviderType::Fake;
    }

    public function hasWebhookEndpoint(): bool
    {
        return is_string($this->webhook_endpoint_token_hash) && $this->webhook_endpoint_token_hash !== '';
    }

    /**
     * @return HasMany<EmailTemplateVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(EmailTemplateVariant::class);
    }

    /**
     * @return HasMany<EmailMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(EmailMessage::class);
    }

    /**
     * @return HasMany<EmailEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(EmailEvent::class);
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'provider' => EmailProviderType::class,
            'is_default' => 'boolean',
            'track_opens' => 'boolean',
            'track_clicks' => 'boolean',
            'provider_settings' => 'encrypted:array',
            'from_email' => 'encrypted',
            'from_name' => 'encrypted',
            'reply_to_email' => 'encrypted',
            'reply_to_name' => 'encrypted',
        ];
    }
}
