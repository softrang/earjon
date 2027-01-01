<?php

declare(strict_types=1);

namespace Earjon\Mail;

interface MailTransportInterface
{
    public function send(MailMessage $message): void;
}
