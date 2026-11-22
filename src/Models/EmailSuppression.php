<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Models;

use Capell\Core\Support\TableName;
use Capell\EmailStudio\Database\Factories\EmailSuppressionFactory;
use Capell\EmailStudio\Enums\SuppressionReason;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Override;

/**
 * @property int $id
 * @property int|null $site_id
 * @property string $site_scope_key
 * @property string|null $email
 * @property string|null $normalized_email
 * @property string $email_hash
 * @property SuppressionReason $reason
 * @property CarbonImmutable|null $suppressed_at
 * @property CarbonImmutable|null $released_at
 * @property string|null $revision
 */
class EmailSuppression extends Model
{
    /** @use HasFactory<EmailSuppressionFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'site_id',
        'site_scope_key',
        'email',
        'normalized_email',
        'email_hash',
        'reason',
        'source',
        'notes',
        'suppressed_at',
        'released_at',
    ];

    protected static string $factory = EmailSuppressionFactory::class;

    public function revisionToken(): string
    {
        // Include the row identity for suppressions created before revisions were introduced.
        return hash('sha256', $this->id . ':' . $this->revision);
    }

    #[Override]
    public function getTable(): string
    {
        $tableName = config('capell-email-studio.tables.suppressions');

        return TableName::resolve(is_string($tableName) ? $tableName : 'email_suppressions');
    }

    #[Override]
    protected static function booted(): void
    {
        static::saving(static function (self $suppression): void {
            $suppression->revision = (string) Str::uuid();
        });
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'reason' => SuppressionReason::class,
            'email' => 'encrypted',
            'normalized_email' => 'encrypted',
            'notes' => 'encrypted',
            'suppressed_at' => 'immutable_datetime',
            'released_at' => 'immutable_datetime',
        ];
    }
}
