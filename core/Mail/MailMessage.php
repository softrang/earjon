<?php

declare(strict_types=1);

namespace Earjon\Mail;

use InvalidArgumentException;

final readonly class MailMessage
{
    /** @param list<string>|string $to
     *  @param list<MailAttachment> $attachments
     */
    public function __construct(
        public string $subject,
        public string|array $to,
        public ?string $text = null,
        public ?string $html = null,
        public array $attachments = [],
        public array $headers = [],
        public ?string $from = null
    ) {
        if ($subject === '' || ($text === null && $html === null)) {
            throw new InvalidArgumentException('Mail messages require a subject and text or HTML body.');
        }
        if (preg_match('/[\r\n]/', $subject) === 1) {
            throw new InvalidArgumentException('Mail subject values must not contain line breaks.');
        }
        $recipients = is_array($to) ? $to : [$to];
        foreach ($recipients as $recipient) {
            if (!is_string($recipient) || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
                throw new InvalidArgumentException('Mail recipients must be valid email addresses.');
            }
        }
        if ($from !== null
            && (filter_var($from, FILTER_VALIDATE_EMAIL) === false
                || preg_match('/[\r\n]/', $from) === 1)) {
            throw new InvalidArgumentException('Mail from address is invalid.');
        }
        foreach ($headers as $name => $value) {
            if (!is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9-]*$/D', $name) !== 1
                || !is_string($value) || preg_match('/[\r\n]/', $value) === 1) {
                throw new InvalidArgumentException('Mail headers must use valid names and no line breaks.');
            }
        }
        foreach ($attachments as $attachment) {
            if (!$attachment instanceof MailAttachment) {
                throw new InvalidArgumentException('Mail attachments must be MailAttachment instances.');
            }
        }
    }
}
