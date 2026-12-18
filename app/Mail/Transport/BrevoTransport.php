<?php

namespace App\Mail\Transport;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;

class BrevoTransport extends AbstractTransport
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $endpoint = 'https://api.brevo.com/v3/smtp/email',
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $apiKey = trim($this->apiKey);

        if ($apiKey === '') {
            throw new TransportException('BREVO_API_KEY belum dikonfigurasi.');
        }

        $email = MessageConverter::toEmail($message->getOriginalMessage());

        $fromAddress = $email->getFrom()[0] ?? new Address(
            (string) config('mail.from.address', 'hello@example.com'),
            (string) config('mail.from.name', config('app.name', 'Bugar.in')),
        );

        $payload = [
            'sender' => $this->formatAddress($fromAddress),
            'to' => $this->formatAddresses($email->getTo()),
            'subject' => (string) $email->getSubject(),
        ];

        if ($cc = $this->formatAddresses($email->getCc())) {
            $payload['cc'] = $cc;
        }

        if ($bcc = $this->formatAddresses($email->getBcc())) {
            $payload['bcc'] = $bcc;
        }

        if ($replyTo = $email->getReplyTo()[0] ?? null) {
            $payload['replyTo'] = $this->formatAddress($replyTo);
        }

        if ($html = $email->getHtmlBody()) {
            $payload['htmlContent'] = (string) $html;
        }

        if ($text = $email->getTextBody()) {
            $payload['textContent'] = (string) $text;
        }

        $response = Http::timeout(15)
            ->acceptJson()
            ->asJson()
            ->withHeaders([
                'api-key' => $apiKey,
            ])
            ->post($this->endpoint, $payload);

        if (! $response->successful()) {
            Log::error('Brevo API mail delivery failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new TransportException(
                sprintf('Request to Brevo API failed (%d): %s', $response->status(), $response->body())
            );
        }
    }

    /**
     * @param  array<int, Address>  $addresses
     * @return array<int, array{email: string, name?: string}>
     */
    private function formatAddresses(array $addresses): array
    {
        return array_values(array_map(
            fn (Address $address): array => $this->formatAddress($address),
            $addresses,
        ));
    }

    /**
     * @return array{email: string, name?: string}
     */
    private function formatAddress(Address $address): array
    {
        $formatted = ['email' => $address->getAddress()];

        if ($address->getName() !== '') {
            $formatted['name'] = $address->getName();
        }

        return $formatted;
    }

    public function __toString(): string
    {
        return 'brevo';
    }
}
