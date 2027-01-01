<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Models;

use Capell\Core\Support\TableName;
use Capell\EmailStudio\Database\Factories\EmailTemplateRegistrationFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * @property int|null $site_id
 * @property string $site_scope_key
 * @property string $template_key
 * @property string $package_name
 * @property string $name
 * @property string|null $description
 * @property list<string> $variables
 * @property string $default_locale
 * @property bool $is_static_renderable
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class EmailTemplateRegistration extends Model
{
    /** @use HasFactory<EmailTemplateRegistrationFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'site_id',
        'site_scope_key',
        'template_key',
        'package_name',
        'name',
        'description',
        'variables',
        'default_locale',
        'is_static_renderable',
    ];

    protected static string $factory = EmailTemplateRegistrationFactory::class;

    /**
     * The template's own versions, for every site that has some; `override()` picks the one of this row.
     *
     * @return HasMany<EmailTemplate, $this>
     */
    public function overrides(): HasMany
    {
        return $this->hasMany(EmailTemplate::class, 'key', 'template_key');
    }

    public function override(): ?EmailTemplate
    {
        return $this->overrides->firstWhere('site_scope_key', $this->site_scope_key);
    }

    #[Override]
    public function getTable(): string
    {
        $tableName = config('capell-email-studio.tables.template_registrations');

        return TableName::resolve(is_string($tableName) ? $tableName : 'email_template_registrations');
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'variables' => 'array',
            'is_static_renderable' => 'boolean',
        ];
    }
}
