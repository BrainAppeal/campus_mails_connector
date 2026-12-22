<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Tests\Unit\Import;

use BrainAppeal\CampusMailsConnector\Import\ApiConnector;
use BrainAppeal\CampusMailsConnector\Import\Exception\ApiAuthenticationException;
use BrainAppeal\CampusMailsConnector\Import\Exception\ApiException;
use BrainAppeal\CampusMailsConnector\Import\Exception\DownloadException;
use BrainAppeal\CampusMailsConnector\Import\Exception\PermanentDownloadException;
use BrainAppeal\CampusMailsConnector\Import\ImportOptions;
use BrainAppeal\CampusMailsConnector\Tests\Unit\Import\Fixtures\TestableApiConnector;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ApiConnectorTest extends UnitTestCase
{
    /**
     * @var list<array{url: string, options: array<string, mixed>}>
     */
    private array $requests = [];

    /**
     * @param list<Response> $responses
     */
    private function createSubject(array $responses): TestableApiConnector
    {
        $requestFactory = self::createStub(RequestFactory::class);
        $requestFactory->method('request')->willReturnCallback(
            function (string $url, string $method, array $options) use (&$responses): Response {
                $this->requests[] = ['url' => $url, 'options' => $options];
                return array_shift($responses) ?? new Response(500);
            }
        );
        return new TestableApiConnector($requestFactory, new NullLogger());
    }

    private function createOptions(): ImportOptions
    {
        return new ImportOptions('https://mails.example.org', 'secret', 1);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function jsonResponse(array $data, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/ld+json'], (string)json_encode($data));
    }

    #[Test]
    public function fetchNewsletterListFollowsTheNextPagesAndSendsTheApiKey(): void
    {
        $subject = $this->createSubject([
            self::jsonResponse([
                'hydra:member' => [['id' => 1], ['id' => 2]],
                'hydra:view' => ['hydra:next' => '/api/newsletters?itemsPerPage=100&page=2'],
            ]),
            self::jsonResponse(['hydra:member' => [['id' => 3]], 'hydra:view' => []]),
        ]);

        $items = iterator_to_array($subject->fetchNewsletterList($this->createOptions(), '2026-11-01T00:00:00+01:00'), false);

        self::assertSame([1, 2, 3], array_column($items, 'id'));
        self::assertSame(
            'https://mails.example.org/api/newsletters?itemsPerPage=100&createdAt%5Bafter%5D=2026-11-01T00%3A00%3A00%2B01%3A00',
            $this->requests[0]['url']
        );
        self::assertSame('https://mails.example.org/api/newsletters?itemsPerPage=100&page=2', $this->requests[1]['url']);
        self::assertSame('secret', $this->requests[0]['options']['headers']['X-API-KEY']);
        self::assertSame('application/ld+json', $this->requests[0]['options']['headers']['Accept']);
    }

    #[Test]
    public function fetchNewsletterListStopsWhenANextPageRepeats(): void
    {
        $page = self::jsonResponse([
            'hydra:member' => [['id' => 1]],
            'hydra:view' => ['hydra:next' => '/api/newsletters?page=2'],
        ]);
        $subject = $this->createSubject([$page, $page, $page]);

        $items = iterator_to_array($subject->fetchNewsletterList($this->createOptions(), null), false);

        self::assertCount(2, $items);
        self::assertCount(2, $this->requests);
    }

    #[Test]
    public function tooManyRequestsAreRetriedWithIncreasingDelay(): void
    {
        $subject = $this->createSubject([
            new Response(429, ['Retry-After' => '5']),
            new Response(429, ['Retry-After' => '5']),
            self::jsonResponse(['id' => 40, 'key' => 'k']),
        ]);

        $newsletter = $subject->fetchNewsletter($this->createOptions(), '/api/newsletters/40');

        self::assertSame(40, $newsletter['id'] ?? null);
        self::assertSame([5.0, 10.0], $subject->waits);
        self::assertSame('https://mails.example.org/api/newsletters/40', $this->requests[0]['url']);
    }

    #[Test]
    public function fetchNewsletterReturnsNullForUnavailableNewsletters(): void
    {
        $subject = $this->createSubject([new Response(404)]);

        self::assertNull($subject->fetchNewsletter($this->createOptions(), '/api/newsletters/41'));
    }

    #[Test]
    public function rejectedApiKeyThrowsAnAuthenticationException(): void
    {
        $subject = $this->createSubject([new Response(401)]);

        $this->expectException(ApiAuthenticationException::class);

        iterator_to_array($subject->fetchNewsletterList($this->createOptions(), null));
    }

    #[Test]
    public function redirectsAreNotFollowedWithTheApiKey(): void
    {
        $subject = $this->createSubject([new Response(301, ['Location' => 'https://other.example.org/api/newsletters'])]);

        try {
            iterator_to_array($subject->fetchNewsletterList($this->createOptions(), null));
            self::fail('No exception thrown');
        } catch (ApiException $e) {
            self::assertSame(1766401201, $e->getCode());
        }
        self::assertCount(1, $this->requests);
        self::assertFalse($this->requests[0]['options']['allow_redirects']);
    }

    #[Test]
    public function theApiKeyIsNotSentToOtherHosts(): void
    {
        $subject = $this->createSubject([
            self::jsonResponse([
                'hydra:member' => [],
                'hydra:view' => ['hydra:next' => 'https://other.example.org/api/newsletters?page=2'],
            ]),
        ]);

        try {
            iterator_to_array($subject->fetchNewsletterList($this->createOptions(), null));
            self::fail('No exception thrown');
        } catch (ApiException $e) {
            self::assertSame(1766401202, $e->getCode());
        }
        self::assertCount(1, $this->requests);
    }

    #[Test]
    public function absoluteUrlsOfTheSameOriginAreAccepted(): void
    {
        $subject = $this->createSubject([self::jsonResponse(['id' => 40])]);

        self::assertNotNull($subject->fetchNewsletter($this->createOptions(), 'https://Mails.example.org:443/api/newsletters/40'));
    }

    #[Test]
    public function serverErrorOfTheListThrowsAnApiException(): void
    {
        $subject = $this->createSubject([new Response(500)]);

        $this->expectException(ApiException::class);

        iterator_to_array($subject->fetchNewsletterList($this->createOptions(), null));
    }

    #[Test]
    public function downloadFileDoesNotSendTheApiKey(): void
    {
        $subject = $this->createSubject([new Response(200)]);

        $subject->downloadFile('https://mails.example.org/mail/d/a/logo.png', '/tmp/target');

        self::assertSame(['User-Agent' => ApiConnector::USER_AGENT], $this->requests[0]['options']['headers']);
        self::assertSame('/tmp/target', $this->requests[0]['options']['sink']);
    }

    #[Test]
    public function downloadFileThrowsAPermanentExceptionForMissingFiles(): void
    {
        $subject = $this->createSubject([new Response(404)]);

        $this->expectException(PermanentDownloadException::class);
        $this->expectExceptionCode(1762862504);

        $subject->downloadFile('https://mails.example.org/mail/d/a/logo.png', '/tmp/target');
    }

    #[Test]
    public function downloadFileThrowsATemporaryExceptionForServerErrors(): void
    {
        $subject = $this->createSubject([new Response(503)]);

        try {
            $subject->downloadFile('https://mails.example.org/mail/d/a/logo.png', '/tmp/target');
            self::fail('No exception thrown');
        } catch (DownloadException $e) {
            self::assertNotInstanceOf(PermanentDownloadException::class, $e);
            self::assertSame(1762862511, $e->getCode());
        }
    }

    #[Test]
    public function downloadFileLimitsTheSizeWhileDownloading(): void
    {
        $subject = $this->createSubject([new Response(200)]);
        $subject->downloadFile('https://mails.example.org/mail/d/a/logo.png', '/tmp/target');
        $progress = $this->requests[0]['options']['progress'];

        $this->expectException(DownloadException::class);
        $this->expectExceptionCode(1762862510);

        $progress(0, 100 * 1024 * 1024 + 1);
    }

    #[Test]
    public function downloadFileThrowsAPermanentExceptionForExpiredFiles(): void
    {
        $subject = $this->createSubject([new Response(410)]);

        $this->expectException(PermanentDownloadException::class);
        $this->expectExceptionCode(1762862512);

        $subject->downloadFile('https://mails.example.org/mail/d/a/logo.png', '/tmp/target');
    }

    #[Test]
    public function downloadFileRejectsOtherSchemes(): void
    {
        $subject = $this->createSubject([]);

        $this->expectException(DownloadException::class);
        $this->expectExceptionCode(1762862501);

        $subject->downloadFile('file:///etc/passwd', '/tmp/target');
    }

    #[Test]
    public function downloadFileWaitsForTheDelaySinceThePreviousDownload(): void
    {
        $subject = $this->createSubject([new Response(200), new Response(200)]);

        $subject->downloadFile('https://mails.example.org/mail/d/a/one.png', '/tmp/target', 1.0);
        $subject->downloadFile('https://mails.example.org/mail/d/a/two.png', '/tmp/target', 1.0);

        // No delay before the first download
        self::assertCount(1, $subject->waits);
        self::assertGreaterThan(0.9, $subject->waits[0]);
        self::assertLessThanOrEqual(1.0, $subject->waits[0]);
    }

    #[Test]
    public function fetchNewsletterListAppliesTheEndDateAndTheMandators(): void
    {
        $subject = $this->createSubject([self::jsonResponse(['hydra:member' => []])]);
        $options = new ImportOptions('https://mails.example.org', 'secret', 1, ImportOptions::DEFAULT_FOLDER, 0, null, false, 0, new \DateTimeImmutable('2026-11-01T00:00:00+01:00'), [3, 1]);

        iterator_to_array($subject->fetchNewsletterList($options, '2026-10-01T00:00:00+02:00'));

        parse_str((string)parse_url($this->requests[0]['url'], PHP_URL_QUERY), $query);
        self::assertSame([
            'itemsPerPage' => '100',
            'createdAt' => ['after' => '2026-10-01T00:00:00+02:00', 'strictly_before' => '2026-11-01T00:00:00+01:00'],
            'mandator' => ['1', '3'],
        ], $query);
    }
}
