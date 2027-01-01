<?php

declare(strict_types=1);

namespace Earjon\Mail;

final class ArrayMailTransport implements MailTransportInterface
{
    /** @var list<MailMessage> */
    private array $messages = [];

    public function send(MailMessage $message): void
    {
        $this->messages[] = $message;
    }

    /** @return list<MailMessage> */
    public function messages(): array
    {
        return $this->messages;
    }
}
