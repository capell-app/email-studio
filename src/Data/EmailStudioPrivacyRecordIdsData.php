<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Data;

use Spatie\LaravelData\Data;

final class EmailStudioPrivacyRecordIdsData extends Data
{
    /**
     * @param  list<int>  $directMessageIds
     * @param  list<int>  $relatedMessageIds
     * @param  list<int>  $recipientIds
     * @param  list<int>  $eventIds
     * @param  list<int>  $replyIds
     * @param  list<int>  $suppressionIds
     * @param  list<int>  $sentEmailIds
     * @param  list<int>  $webhookEventIds  Core inbound webhook events received for Email Studio profiles
     */
    public function __construct(
        public array $directMessageIds,
        public array $relatedMessageIds,
        public array $recipientIds,
        public array $eventIds,
        public array $replyIds,
        public array $suppressionIds,
        public array $sentEmailIds,
        public array $webhookEventIds = [],
    ) {}
}
