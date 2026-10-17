<?php

declare(strict_types=1);

use Capell\EmailStudio\Actions\BuildEmailTemplatePreviewAction;
use Capell\EmailStudio\Data\EmailTemplatePreviewData;
use Capell\EmailStudio\Data\RenderedEmailData;
use Capell\EmailStudio\Models\EmailTemplateRegistration;

it('keeps preview HTML rendered in a sandboxed iframe and escapes its attribute exactly once', function (): void {
    $email = '<main><h1>Your studio visit</h1><a href="https://studio.example/visit?date=1&amp;group=2">Plan your visit</a></main>';
    BuildEmailTemplatePreviewAction::mock()->shouldReceive('handle')->once()->andReturn(
        new EmailTemplatePreviewData(new RenderedEmailData('Your studio visit', null, $email, null)),
    );
    $html = (string) view('capell-email-studio::filament.email-templates.preview', ['record' => new EmailTemplateRegistration])->render();
    throw_if($html === '', RuntimeException::class, 'The preview must render HTML.');
    $document = new DOMDocument;
    $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $frames = $document->getElementsByTagName('iframe');
    expect($frames)->toHaveCount(1);
    $frame = $frames->item(0);
    throw_unless($frame instanceof DOMElement, RuntimeException::class, 'The preview must render one iframe element.');
    expect($frame->getAttribute('srcdoc'))->toBe($email)
        ->and($frame->hasAttribute('sandbox'))->toBeTrue()
        ->and($document->getElementsByTagName('textarea'))->toHaveCount(0);
});
