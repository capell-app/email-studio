<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Bridges\MailLog;

use Capell\EmailStudio\Enums\SuppressionReason;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\EmailStudio\Support\EmailAddressNormalizer;
use Capell\MailLog\Contracts\RecipientSuppressionList;
use Override;

/**
 * Feeds Email Studio's suppression list into Mail Log's send-time check. It is registered only
 * when Mail Log is installed, so Email Studio never needs it. Only installation-wide (global)
 * suppressions apply: a send-time check has no site to scope to.
 */
final class EmailStudioSuppressionList implements RecipientSuppressionList
{
    public function __construct(private readonly EmailAddressNormalizer $normalizer) {}

    #[Override]
    public function isSuppressed(string $address, bool $includeComplaints = true): bool
    {
        return EmailSuppression::query()
            ->where('email_hash', $this->normalizer->hash($address))
            ->where('site_scope_key', 'global')
            ->whereNull('released_at')
            ->when(! $includeComplaints, static fn ($query) => $query->where('reason', '!=', SuppressionReason::Complaint->value))
            ->exists();
    }
}
