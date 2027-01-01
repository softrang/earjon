<?php

declare(strict_types=1);

namespace Earjon\Mail;

use InvalidArgumentException;
use RuntimeException;

final class SmtpTransport implements MailTransportInterface
{
    /** @var resource|null */
    private mixed $stream = null;

    public function __construct(
        private readonly string $host,
        private readonly int $port = 587,
        private readonly ?string $username = null,
        private readonly ?string $password = null,
        private readonly bool $tls = true,
        private readonly float $timeout = 10
    ) {
        if (filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false
            && filter_var($host, FILTER_VALIDATE_IP) === false
            || $port < 1 || $port > 65535 || $timeout <= 0) {
            throw new InvalidArgumentException('SMTP host, port, and timeout are invalid.');
        }
    }

    public function send(MailMessage $message): void
    {
        $this->connect();
        try {
            $recipients = is_array($message->to) ? $message->to : [$message->to];
            foreach ($recipients as $recipient) {
                if (!is_string($recipient) || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
                    throw new InvalidArgumentException('SMTP recipients must be valid email addresses.');
                }
            }

            $this->command('EHLO earjon.local');
            if ($this->tls) {
                $this->command('STARTTLS');
                if (!stream_socket_enable_crypto($this->stream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('SMTP TLS negotiation failed.');
                }
                $this->command('EHLO earjon.local');
            }
            if ($this->username !== null) {
                $this->command('AUTH LOGIN');
                $this->command(base64_encode($this->username));
                $this->command(base64_encode($this->password ?? ''));
            }
            $from = $message->from;
            if ($from === null) {
                $from = is_array($recipients) ? ($recipients[0] ?? '') : $recipients;
            }
            if (!is_string($from) || filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
                throw new InvalidArgumentException('SMTP from address must be valid.');
            }
            $this->command('MAIL FROM:<' . $from . '>');
            foreach ($recipients as $recipient) {
                $this->command('RCPT TO:<' . $recipient . '>');
            }
            $this->command('DATA');
            fwrite($this->stream, $this->mimeMessage($message, $recipients) . "\r\n.\r\n");
            $this->readResponse();
            $this->command('QUIT');
        } finally {
            if (is_resource($this->stream)) {
                fclose($this->stream);
            }
            $this->stream = null;
        }
    }

    private function connect(): void
    {
        $scheme = $this->tls ? 'tcp' : 'tcp';
        $this->stream = @stream_socket_client(
            $scheme . '://' . $this->host . ':' . $this->port,
            $errorCode,
            $errorMessage,
            $this->timeout
        );
        if (!is_resource($this->stream)) {
            throw new RuntimeException(sprintf('SMTP connection failed: %s', $errorMessage ?: (string) $errorCode));
        }
        stream_set_timeout($this->stream, (int) ceil($this->timeout));
        $this->readResponse();
    }

    private function command(string $command): void
    {
        if (!is_resource($this->stream) || fwrite($this->stream, $command . "\r\n") === false) {
            throw new RuntimeException('SMTP command could not be written.');
        }
        $this->readResponse();
    }

    private function readResponse(): void
    {
        $response = '';
        while (is_resource($this->stream)) {
            $line = fgets($this->stream, 515);
            if ($line === false) {
                throw new RuntimeException('SMTP response could not be read.');
            }
            $response .= $line;
            if (!isset($line[3]) || $line[3] !== '-') {
                break;
            }
        }
        if (!preg_match('/^[234]\d\d(?: |$)/', $response)) {
            throw new RuntimeException('SMTP server rejected the request: ' . trim($response));
        }
    }

    /** @param list<string> $recipients */
    private function mimeMessage(MailMessage $message, array $recipients): string
    {
        $boundary = '=_earjon_' . bin2hex(random_bytes(12));
        $lines = [
            'To: ' . implode(', ', $recipients),
            'Subject: ' . $this->headerValue($message->subject),
            'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="' . $boundary . '"',
        ];
        if ($message->from !== null) {
            array_unshift($lines, 'From: ' . $this->headerValue($message->from));
        }
        foreach ($message->headers as $name => $value) {
            if (is_string($name) && is_string($value)) {
                $lines[] = $name . ': ' . $this->headerValue($value);
            }
        }
        $body = "\r\n--" . $boundary . "\r\n";
        if ($message->text !== null) {
            $body .= "Content-Type: text/plain; charset=UTF-8\r\n\r\n" . $message->text . "\r\n";
        }
        if ($message->html !== null) {
            if ($message->text !== null) {
                $body .= '--' . $boundary . "\r\n";
            }
            $body .= "Content-Type: text/html; charset=UTF-8\r\n\r\n" . $message->html . "\r\n";
        }
        foreach ($message->attachments as $attachment) {
            $body .= '--' . $boundary . "\r\n";
            $body .= 'Content-Type: ' . $attachment->mediaType . ";\r\n";
            $body .= ' name="' . $this->headerValue($attachment->filename) . "\"\r\n";
            $body .= "Content-Disposition: attachment; filename=\"" . $this->headerValue($attachment->filename) . "\"\r\n";
            $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
            $body .= chunk_split(base64_encode($attachment->contents), 76, "\r\n");
        }
        $body .= '--' . $boundary . "--\r\n";

        return implode("\r\n", $lines) . "\r\n" . $body;
    }

    private function headerValue(string $value): string
    {
        return str_replace(["\r", "\n"], ' ', $value);
    }
}
