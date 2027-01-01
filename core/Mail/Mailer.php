<?php

declare(strict_types=1);

namespace Earjon\Mail;

use InvalidArgumentException;

final class Mailer
{
    public function __construct(private readonly MailTransportInterface $transport)
    {
    }

    public function send(MailMessage $message): void
    {
        $this->transport->send($message);
    }
}
