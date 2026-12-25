<?php

namespace App\Tests;

use App\Entity\Booking;
use App\Enum\WebhookStatus;
use App\Service\PhoneNumber;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class BookingFlowTest extends WebTestCase
{
    use ClockSensitiveTrait;

    /** Пятница; ближайший понедельник — 28 декабря. */
    private const NOW = '2026-12-25 12:30:00';
    private const MONDAY_10 = '2026-12-28T10:00';

    private KernelBrowser $browser;

    /** @var list<array{url: string, body: array}> */
    private array $webhooks = [];
    private int $webhookResponse = 200;

    protected function setUp(): void
    {
        self::mockTime(new \DateTimeImmutable(self::NOW, new \DateTimeZone('Europe/Moscow')));
        $this->browser = static::createClient();
        $this->browser->disableReboot();

        $connection = $this->em()->getConnection();
        $connection->close();
        $file = $connection->getParams()['path'];
        if (is_file($file)) {
            unlink($file);
        }
        $application = new Application(self::$kernel);
        $application->setAutoExit(false);
        $code = $application->run(new ArrayInput(['command' => 'doctrine:migrations:migrate', '-n' => true]), new NullOutput());
        self::assertSame(0, $code);

        static::getContainer()->set(HttpClientInterface::class, new MockHttpClient(function (string $method, string $url, array $options) {
            $this->webhooks[] = ['url' => $url, 'body' => json_decode($options['body'], true)];

            return new MockResponse('', ['http_code' => $this->webhookResponse]);
        }));
    }

    public function testAdminRegistersAndGetsLink(): void
    {
        $slug = $this->createCalendar('+79990000001');

        $this->browser->request('GET', '/admin');
        self::assertSelectorExists("#link[value=\"http://localhost/c/$slug\"]");
        self::assertSelectorTextContains('body', 'Студия +79990000001');
    }

    public function testWrongCodeDoesNotLogIn(): void
    {
        $this->browser->request('GET', '/register');
        $this->browser->submitForm('Продолжить', [
            'person[firstName]' => 'Анна', 'person[lastName]' => 'Иванова', 'person[phone]' => '89990000001',
        ]);
        $this->browser->followRedirect();
        $this->browser->submitForm('Подтвердить', ['code' => '1111']);
        $this->browser->followRedirect();
        self::assertSelectorTextContains('.flash.error', 'Неверный код');

        $this->browser->request('GET', '/admin');
        self::assertResponseRedirects('/login');
    }

    public function testBookingSendsWebhookAndTakesThePlace(): void
    {
        $slug = $this->createCalendar('+79990000001');
        $this->logout();
        $this->bookAsGuest($slug, '+79990000002');

        self::assertResponseRedirects('/my');
        $this->browser->followRedirect();
        self::assertSelectorTextContains('.flash.success', 'Вы записаны');

        self::assertCount(1, $this->webhooks);
        self::assertSame('https://webhook.test/bookings', $this->webhooks[0]['url']);
        self::assertSame('booking.created', $this->webhooks[0]['body']['event']);
        self::assertSame('2026-12-28T10:00:00+03:00', $this->webhooks[0]['body']['booking']['starts_at']);
        self::assertSame('2026-12-28T11:00:00+03:00', $this->webhooks[0]['body']['booking']['ends_at']);
        self::assertSame('+79990000002', $this->webhooks[0]['body']['client']['phone']);
        self::assertSame(WebhookStatus::Sent, $this->bookings()[0]->getWebhookStatus());

        $this->logout();
        $this->browser->request('GET', "/c/$slug/book/".self::MONDAY_10);
        self::assertResponseRedirects("/c/$slug");
    }

    public function testFailedWebhookKeepsTheBooking(): void
    {
        $this->webhookResponse = 500;
        $slug = $this->createCalendar('+79990000001');
        $this->logout();
        $this->bookAsGuest($slug, '+79990000002');

        self::assertResponseRedirects('/my');
        self::assertCount(1, $this->bookings());
        self::assertSame(WebhookStatus::Failed, $this->bookings()[0]->getWebhookStatus());
    }

    public function testGroupLimitAndPlaceReturnsAfterCancellation(): void
    {
        $slug = $this->createCalendar('+79990000001', capacity: 2);
        foreach (['+79990000002', '+79990000003'] as $phone) {
            $this->logout();
            $this->bookAsGuest($slug, $phone);
            self::assertResponseRedirects('/my');
        }

        $this->browser->followRedirect();
        $this->browser->submitForm('Отменить');
        $this->browser->followRedirect();
        self::assertSelectorTextContains('.flash.success', 'Запись отменена');

        // Тот же клиент может снова занять отменённое время
        $this->browser->request('GET', "/c/$slug/book/".self::MONDAY_10);
        $this->browser->submitForm('Записаться');
        self::assertResponseRedirects('/my');

        $this->logout();
        $this->browser->request('GET', "/c/$slug/book/".self::MONDAY_10);
        self::assertResponseRedirects("/c/$slug");
        self::assertCount(3, $this->bookings());
    }

    public function testPlaceTakenWhileClientEntersTheCode(): void
    {
        $slug = $this->createCalendar('+79990000001');
        $this->logout();
        $this->fillBookingForm($slug, '+79990000002');

        // Пока первый клиент вводит код, время занимает второй
        $em = $this->em();
        $schedule = $em->getRepository(\App\Entity\Schedule::class)->findOneBy([]);
        $other = new \App\Entity\User('+79990000003', 'Олег', 'Петров');
        $em->persist($other);
        $em->persist(new Booking($schedule, $other, 'Олег', 'Петров', new \DateTimeImmutable(self::MONDAY_10), new \DateTimeImmutable()));
        $em->flush();

        $this->browser->submitForm('Подтвердить', ['code' => '0000']);
        self::assertResponseRedirects("/c/$slug");
        $this->browser->followRedirect();
        self::assertSelectorTextContains('.flash.error', 'больше нет мест');
        self::assertCount(1, $this->bookings());
        self::assertCount(0, $this->webhooks);
    }

    public function testSameClientCannotTakeTwoPlacesAtOneTime(): void
    {
        $slug = $this->createCalendar('+79990000001', capacity: 5);
        $this->logout();
        $this->bookAsGuest($slug, '+79990000002');

        $this->browser->request('GET', "/c/$slug/book/".self::MONDAY_10);
        $this->browser->submitForm('Записаться');
        self::assertResponseRedirects("/c/$slug");
        self::assertCount(1, $this->bookings());

        $booking = $this->bookings()[0];
        $this->expectException(UniqueConstraintViolationException::class);
        $this->em()->persist(new Booking($booking->getSchedule(), $booking->getClient(), 'А', 'Б', $booking->getStartsAt(), new \DateTimeImmutable()));
        $this->em()->flush();
    }

    #[DataProvider('neighbourTimes')]
    public function testClientCannotOverlapBookingsOfDifferentAdmins(string $existing, bool $allowed): void
    {
        $first = $this->createCalendar('+79990000001', capacity: 5);
        $this->logout();
        $second = $this->createCalendar('+79990000002', capacity: 5);
        $this->logout();
        $this->bookAsGuest($first, '+79990000003');
        $this->em()->getConnection()->executeStatement('UPDATE booking SET starts_at = ?', [$existing]);
        $this->em()->clear();

        $this->browser->request('GET', "/c/$second/book/".self::MONDAY_10);
        $this->browser->submitForm('Записаться');

        if ($allowed) {
            self::assertResponseRedirects('/my');
            self::assertCount(2, $this->bookings());

            return;
        }

        self::assertResponseRedirects("/c/$second");
        $this->browser->followRedirect();
        self::assertSelectorTextContains('.flash.error', 'У вас уже есть запись на это время: Студия +79990000001');
        self::assertCount(1, $this->bookings());

        // После отмены время снова свободно
        $this->browser->request('GET', '/my');
        $this->browser->submitForm('Отменить');
        $this->browser->request('GET', "/c/$second/book/".self::MONDAY_10);
        $this->browser->submitForm('Записаться');
        self::assertResponseRedirects('/my');
    }

    public static function neighbourTimes(): iterable
    {
        yield 'то же время' => ['2026-12-28 10:00:00', false];
        yield 'началась на полчаса раньше' => ['2026-12-28 09:30:00', false];
        yield 'начнётся на полчаса позже' => ['2026-12-28 10:30:00', false];
        yield 'закончится к началу' => ['2026-12-28 09:00:00', true];
        yield 'начнётся сразу после' => ['2026-12-28 11:00:00', true];
    }

    public function testCancellationSendsWebhookOnce(): void
    {
        $slug = $this->createCalendar('+79990000001');
        $this->logout();
        $this->bookAsGuest($slug, '+79990000002');
        $token = $this->browser->followRedirect()->filter('.booking input[name=_token]')->attr('value');
        $id = $this->bookings()[0]->getId();

        foreach (range(1, 2) as $ignored) {
            $this->browser->request('POST', "/my/bookings/$id/cancel", ['_token' => $token]);
            self::assertResponseRedirects('/my');
        }

        self::assertSame(['booking.created', 'booking.cancelled'], array_column(array_column($this->webhooks, 'body'), 'event'));
        self::assertNull($this->webhooks[0]['body']['booking']['cancelled_at']);
        self::assertSame($id, $this->webhooks[1]['body']['booking']['id']);
        self::assertSame('2026-12-25T12:30:00+03:00', $this->webhooks[1]['body']['booking']['cancelled_at']);
    }

    public function testFailedWebhookKeepsTheCancellation(): void
    {
        $slug = $this->createCalendar('+79990000001');
        $this->logout();
        $this->bookAsGuest($slug, '+79990000002');
        $this->browser->followRedirect();
        $this->webhookResponse = 500;
        $this->browser->submitForm('Отменить');

        self::assertResponseRedirects('/my');
        self::assertTrue($this->bookings()[0]->isCancelled());
        self::assertSame(WebhookStatus::Failed, $this->bookings()[0]->getWebhookStatus());
    }

    public function testLimitCannotBeLowerThanBookedClients(): void
    {
        $slug = $this->createCalendar('+79990000001', capacity: 3);
        $admin = $this->browser->getCookieJar()->all();
        foreach (['+79990000002', '+79990000003'] as $phone) {
            $this->logout();
            $this->bookAsGuest($slug, $phone);
        }
        $this->logout();
        foreach ($admin as $cookie) {
            $this->browser->getCookieJar()->set($cookie);
        }

        foreach ([
            ['schedule[format]' => 'group', 'schedule[capacity]' => '1'],
            ['schedule[format]' => 'individual'],
        ] as $fields) {
            $this->browser->request('GET', '/admin/schedule');
            $this->browser->submitForm('Сохранить', $fields);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('.field-error', 'На 28.12.2026 10:00 уже записано клиентов: 2');
            $this->em()->clear();
            self::assertSame(3, $this->bookings()[0]->getSchedule()->getCapacity());
        }

        // Ровно столько мест, сколько занято, сохранить можно
        $this->browser->request('GET', '/admin/schedule');
        $this->browser->submitForm('Сохранить', ['schedule[format]' => 'group', 'schedule[capacity]' => '2']);
        self::assertResponseRedirects('/admin');

        // Отменённые записи не мешают снизить лимит
        $this->em()->getConnection()->executeStatement('UPDATE booking SET cancelled_at = created_at');
        $this->browser->request('GET', '/admin/schedule');
        $this->browser->submitForm('Сохранить', ['schedule[format]' => 'individual']);
        self::assertResponseRedirects('/admin');
    }

    #[DataProvider('closedTimes')]
    public function testClosedTimeIsRejected(string $time): void
    {
        $slug = $this->createCalendar('+79990000001');
        $this->browser->request('GET', "/c/$slug/book/$time");
        self::assertResponseRedirects("/c/$slug");
    }

    public static function closedTimes(): iterable
    {
        yield 'выходной' => ['2026-12-26T10:00'];
        yield 'до начала дня' => ['2026-12-28T09:00'];
        yield 'после конца дня' => ['2026-12-28T19:00'];
        yield 'не начало часа' => ['2026-12-28T10:30'];
        yield 'уже прошло' => ['2026-12-25T12:00'];
        yield 'слишком далеко' => ['2027-01-22T10:00'];
        yield 'несуществующая дата' => ['2026-13-45T10:00'];
    }

    public function testClientSeesBookingsOfAllAdminsAndOnlyOwn(): void
    {
        $first = $this->createCalendar('+79990000001');
        $this->logout();
        $second = $this->createCalendar('+79990000002');
        $this->logout();
        $this->bookAsGuest($first, '+79990000003');
        $this->browser->request('GET', "/c/$second/book/2026-12-28T11:00");
        $this->browser->submitForm('Записаться');
        $crawler = $this->browser->followRedirect();
        self::assertSelectorTextContains('main', 'Студия +79990000001');
        self::assertSelectorTextContains('main', 'Студия +79990000002');
        $token = $crawler->filter('.booking input[name=_token]')->attr('value');

        // Чужую запись отменить нельзя
        $this->em()->clear();
        $foreign = $this->bookings()[0];
        $em = $this->em();
        $stranger = new \App\Entity\User('+79990000004', 'Олег', 'Петров');
        $em->persist($stranger);
        $booking = new Booking($foreign->getSchedule(), $stranger, 'Олег', 'Петров', new \DateTimeImmutable('2026-12-28 12:00'), new \DateTimeImmutable());
        $em->persist($booking);
        $em->flush();
        $this->browser->request('POST', '/my/bookings/'.$booking->getId().'/cancel', ['_token' => $token]);
        self::assertResponseStatusCodeSame(404);
        self::assertFalse($booking->isCancelled());
    }

    public function testInvalidScheduleIsRejected(): void
    {
        $this->register('+79990000001');
        $this->browser->submitForm('Сохранить', ['schedule[from1]' => '19', 'schedule[to1]' => '10']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field-error', 'Понедельник');
    }

    public function testClientSeesRussianPageInAdminSection(): void
    {
        $slug = $this->createCalendar('+79990000001');
        $this->logout();
        $this->bookAsGuest($slug, '+79990000002');
        $this->showErrorPages();

        foreach (['/admin', '/admin/schedule'] as $url) {
            $this->browser->request('GET', $url);
            self::assertResponseStatusCodeSame(403);
            self::assertSelectorTextSame('h1', 'Раздел для администраторов');
            self::assertSelectorExists('main a[href="/my"]');
        }
    }

    #[DataProvider('missingPages')]
    public function testMissingPageIsInRussian(string $url, string $title): void
    {
        $this->showErrorPages();
        $this->browser->request('GET', $url);
        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextSame('h1', $title);
    }

    public static function missingPages(): iterable
    {
        yield 'календарь' => ['/c/000000000000', 'Календарь не найден'];
        yield 'запись по неверной ссылке' => ['/c/000000000000/book/'.self::MONDAY_10, 'Календарь не найден'];
        yield 'другая страница' => ['/unknown', 'Страница не найдена'];
    }

    #[DataProvider('phones')]
    public function testPhoneIsNormalized(string $input, ?string $expected): void
    {
        self::assertSame($expected, PhoneNumber::normalize($input));
    }

    public static function phones(): iterable
    {
        yield ['8 (999) 123-45-67', '+79991234567'];
        yield ['+7 999 123-45-67', '+79991234567'];
        yield ['9991234567', '+79991234567'];
        yield ['+375 29 123-45-67', '+375291234567'];
        yield ['12345', null];
        yield ['+7 999 123', null];
        yield ['телефон', null];
    }

    /**
     * В режиме отладки вместо страницы ошибки показывается трассировка.
     */
    private function showErrorPages(): void
    {
        static::getContainer()->get('event_dispatcher')->addListener(
            KernelEvents::REQUEST,
            static fn (RequestEvent $event) => $event->getRequest()->attributes->set('showException', false),
        );
    }

    private function register(string $phone): void
    {
        $this->browser->request('GET', '/register');
        $this->browser->submitForm('Продолжить', [
            'person[firstName]' => 'Анна',
            'person[lastName]' => 'Иванова',
            'person[phone]' => $phone,
            'person[businessName]' => 'Студия '.$phone,
        ]);
        $this->browser->followRedirect();
        $this->browser->submitForm('Подтвердить', ['code' => '0000']);
        self::assertResponseRedirects('/admin/schedule');
        $this->browser->followRedirect();
    }

    private function createCalendar(string $phone, ?int $capacity = null): string
    {
        $this->register($phone);
        $this->browser->submitForm('Сохранить', $capacity
            ? ['schedule[format]' => 'group', 'schedule[capacity]' => (string) $capacity]
            : ['schedule[format]' => 'individual']);
        self::assertResponseRedirects('/admin');

        return basename($this->browser->followRedirect()->filter('#link')->attr('value'));
    }

    private function fillBookingForm(string $slug, string $phone): void
    {
        $this->browser->request('GET', "/c/$slug/book/".self::MONDAY_10);
        $this->browser->submitForm('Записаться', [
            'person[firstName]' => 'Мария',
            'person[lastName]' => 'Сидорова',
            'person[phone]' => $phone,
        ]);
        self::assertResponseRedirects('/confirm');
        $this->browser->followRedirect();
    }

    private function bookAsGuest(string $slug, string $phone): void
    {
        $this->fillBookingForm($slug, $phone);
        $this->browser->submitForm('Подтвердить', ['code' => '0000']);
    }

    private function logout(): void
    {
        $this->browser->getCookieJar()->clear();
    }

    /**
     * @return list<Booking>
     */
    private function bookings(): array
    {
        return $this->em()->getRepository(Booking::class)->findBy([], ['id' => 'ASC']);
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
