<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Support\Privacy;

use Capell\Core\Contracts\Privacy\PrivacySubjectEraser;
use Capell\Core\Contracts\Privacy\PrivacySubjectExporter;
use Capell\Core\Data\Privacy\PrivacyErasureReceiptData;
use Capell\Core\Data\Privacy\PrivacyExportSectionData;
use Capell\Core\Data\Privacy\PrivacySubject;
use Capell\Core\Enums\PrivacyErasureMode;
use Capell\EmailStudio\Actions\BuildEmailStudioPrivacyExportAction;
use Capell\EmailStudio\Actions\EraseEmailStudioPrivacyDataAction;
use Capell\EmailStudio\Actions\ResolveEmailStudioPrivacyRecordIdsAction;
use Override;

/**
 * Exports and erases a person's email records through Core's privacy registry. Suppressions keep their address hash and reason.
 */
final class EmailStudioPrivacyContributor implements PrivacySubjectEraser, PrivacySubjectExporter
{
    public const string KEY = 'email-studio';

    #[Override]
    public function contributor(): string
    {
        return self::KEY;
    }

    #[Override]
    public function supports(PrivacySubject $subject): bool
    {
        // Every subject carries a record, an email address or both, and either can identify this package's rows.
        return true;
    }

    #[Override]
    public function export(PrivacySubject $subject): PrivacyExportSectionData
    {
        return new PrivacyExportSectionData(BuildEmailStudioPrivacyExportAction::run($subject));
    }

    #[Override]
    public function erase(PrivacySubject $subject, PrivacyErasureMode $mode): PrivacyErasureReceiptData
    {
        $recordIds = ResolveEmailStudioPrivacyRecordIdsAction::run($subject);
        $suppressionsRetained = $recordIds->suppressionIds !== [];
        $affectedRecords = EraseEmailStudioPrivacyDataAction::run($subject);

        return new PrivacyErasureReceiptData(self::KEY, PrivacyErasureMode::Anonymize, $affectedRecords, suppressionMarkerRetained: $suppressionsRetained);
    }

    #[Override]
    public function retainsSuppressionMarker(): bool
    {
        return true;
    }
}
