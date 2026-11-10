<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Data\EmailContextData;
use Illuminate\Notifications\Messages\MailMessage;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Symfony\Component\Mime\Email;

/**
 * @method static MailMessage run(string $templateKey, array<string, mixed> $variables)
 */
class BuildAuthEmailMailMessageAction
{
    use AsFake;
    use AsObject;

    /** Mail Tracker skips pixels, link rewriting and stored copies for a message with this header. */
    public const string NO_TRACK_HEADER = 'X-No-Track';

    /**
     * @param  array<string, mixed>  $variables
     */
    public function handle(string $templateKey, array $variables): MailMessage
    {
        RegisterAuthEmailTemplatesAction::run();

        $rendered = RenderResolvedEmailTemplateAction::run(
            templateKey: $templateKey,
            context: new EmailContextData(variables: $variables),
        )->rendered;

        return (new MailMessage)
            // Auth mail carries reset and verification links: never rewrite, track or store it.
            ->withSymfonyMessage(static function (Email $message): void {
                $message->getHeaders()->addTextHeader(self::NO_TRACK_HEADER, '1');
            })
            ->subject($rendered->subject)
            ->view('capell-email-studio::emails.auth-rendered', [
                'html' => $rendered->html,
                'text' => $rendered->text,
            ]);
    }
}
