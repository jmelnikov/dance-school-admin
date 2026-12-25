<?php

namespace App\Service;

use App\Entity\Booking;
use App\Enum\WebhookStatus;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class WebhookSender
{
    public const CREATED = 'booking.created';
    public const CANCELLED = 'booking.cancelled';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        #[Autowire(env: 'WEBHOOK_URL')]
        private readonly string $url,
    ) {
    }

    /**
     * @param self::* $event
     */
    public function send(string $event, Booking $booking): WebhookStatus
    {
        if ('' === $this->url) {
            return WebhookStatus::Disabled;
        }

        try {
            $statusCode = $this->httpClient->request('POST', $this->url, [
                'headers' => ['Content-Type' => 'application/json'],
                // Кириллица без \u-последовательностей, чтобы тело было удобно читать
                'body' => json_encode($this->payload($event, $booking), \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR),
                'timeout' => 3,
                'max_duration' => 3,
                'max_redirects' => 0,
            ])->getStatusCode();
        } catch (ExceptionInterface $e) {
            $this->logger->error('Вебхук не отправлен: {error}', ['error' => $e->getMessage(), 'booking' => $booking->getId()]);

            return WebhookStatus::Failed;
        }

        if ($statusCode < 200 || $statusCode >= 300) {
            $this->logger->error('Получатель вебхука ответил кодом {status}', ['status' => $statusCode, 'booking' => $booking->getId()]);

            return WebhookStatus::Failed;
        }

        return WebhookStatus::Sent;
    }

    private function payload(string $event, Booking $booking): array
    {
        $schedule = $booking->getSchedule();
        $owner = $schedule->getOwner();

        return [
            'event' => $event,
            'booking' => [
                'id' => $booking->getId(),
                'starts_at' => $booking->getStartsAt()->format(\DATE_ATOM),
                'ends_at' => $booking->getEndsAt()->format(\DATE_ATOM),
                'created_at' => $booking->getCreatedAt()->format(\DATE_ATOM),
                'cancelled_at' => $booking->getCancelledAt()?->format(\DATE_ATOM),
                'format' => $schedule->getFormat()->value,
            ],
            'client' => [
                'first_name' => $booking->getFirstName(),
                'last_name' => $booking->getLastName(),
                'phone' => $booking->getClient()->getPhone(),
            ],
            'admin' => [
                'first_name' => $owner->getFirstName(),
                'last_name' => $owner->getLastName(),
                'phone' => $owner->getPhone(),
                'business_name' => $schedule->getBusinessName(),
            ],
        ];
    }
}
