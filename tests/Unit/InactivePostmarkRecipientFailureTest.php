<?php

declare(strict_types=1);

use Capell\EmailStudio\Support\InactivePostmarkRecipientFailure;
use Symfony\Component\Mailer\Exception\HttpTransportException;
use Symfony\Contracts\HttpClient\ResponseInterface;

function emailStudioPostmarkFailure(int $errorCode): HttpTransportException
{
    $response = Mockery::mock(ResponseInterface::class);
    $response->shouldReceive('getContent')->with(false)->andReturn(json_encode(['ErrorCode' => $errorCode], JSON_THROW_ON_ERROR));

    return new HttpTransportException('redacted', $response);
}

it('classifies only Postmark inactive recipient failures as permanent', function (): void {
    $inactive = emailStudioPostmarkFailure(406);
    $transient = emailStudioPostmarkFailure(500);

    expect(InactivePostmarkRecipientFailure::matches($inactive))->toBeTrue()
        ->and(InactivePostmarkRecipientFailure::matches($transient))->toBeFalse()
        ->and(InactivePostmarkRecipientFailure::matches(new RuntimeException('other')))->toBeFalse();
});
