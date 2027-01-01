<?php

declare(strict_types=1);

namespace Earjon\Mail;

use InvalidArgumentException;

final readonly class MailAttachment
{
    public function __construct(
        public string $filename,
        public string $contents,
        public string $mediaType = 'application/octet-stream'
    ) {
        if ($filename === '' || str_contains($filename, "\r") || str_contains($filename, "\n")
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9.+-]*\/[A-Za-z0-9][A-Za-z0-9.+-]*$/D', $mediaType) !== 1) {
            throw new InvalidArgumentException('Mail attachment metadata is invalid.');
        }
    }
}
