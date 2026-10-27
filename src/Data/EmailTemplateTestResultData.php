<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Data;

use Spatie\LaravelData\Data;

class EmailTemplateTestResultData extends Data
{
    public function __construct(
        public string $title,
        public string $body,
        public string $status,
    ) {}
}
