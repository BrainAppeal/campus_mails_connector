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
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\ResponseInterface;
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

    /**
     * @param list<string> $fileHosts
     */
    private function createOptions(array $fileHosts = []): ImportOptions
    {
        return new ImportOptions('https://mails.example.org', 'secret', 1, fileHosts: $fileHosts);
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

        $subject->downloadFile('https://mails.example.org/mail/d/a/logo.png', '/tmp/target', $this->createOptions());

        self::assertSame(['User-Agent' => ApiConnector::USER_AGENT], $this->requests[0]['options']['headers']);
        self::assertSame('/tmp/target', $this->requests[0]['options']['sink']);
    }

    #[Test]
    public function downloadFileThrowsAPermanentExceptionForMissingFiles(): void
    {
        $subject = $this->createSubject([new Response(404)]);

        $this->expectException(PermanentDownloadException::class);
        $this->expectExceptionCode(1762862504);

        $subject->downloadFile('https://mails.example.org/mail/d/a/logo.png', '/tmp/target', $this->createOptions());
    }

    #[Test]
    public function downloadFileThrowsATemporaryExceptionForServerErrors(): void
    {
        $subject = $this->createSubject([new Response(503)]);

        try {
            $subject->downloadFile('https://mails.example.org/mail/d/a/logo.png', '/tmp/target', $this->createOptions());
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
        $subject->downloadFile('https://mails.example.org/mail/d/a/logo.png', '/tmp/target', $this->createOptions());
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

        $subject->downloadFile('https://mails.example.org/mail/d/a/logo.png', '/tmp/target', $this->createOptions());
    }

    #[Test]
    public function downloadFileRejectsOtherSchemes(): void
    {
        $subject = $this->createSubject([]);

        $this->expectException(DownloadException::class);
        $this->expectExceptionCode(1762862501);

        $subject->downloadFile('file:///etc/passwd', '/tmp/target', $this->createOptions());
    }

    #[Test]
    public function downloadFileWaitsForTheDelaySinceThePreviousDownload(): void
    {
        $subject = $this->createSubject([new Response(200), new Response(200)]);
        $options = new ImportOptions('https://mails.example.org', 'secret', 1, downloadDelay: 1.0);

        $subject->downloadFile('https://mails.example.org/mail/d/a/one.png', '/tmp/target', $options);
        $subject->downloadFile('https://mails.example.org/mail/d/a/two.png', '/tmp/target', $options);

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

    #[Test]
    #[TestWith(['https://intern.example.org/mail/d/a/logo.png'])]
    #[TestWith(['http://127.0.0.1/latest/meta-data/'])]
    #[TestWith(['https://mails.example.org:8443/mail/d/a/logo.png'])]
    #[TestWith(['https://mails.example.org@intern.example.org/logo.png'])]
    public function downloadFileDoesNotRequestOtherHosts(string $url): void
    {
        $subject = $this->createSubject([new Response(200)]);

        try {
            $subject->downloadFile($url, '/tmp/target', $this->createOptions());
            self::fail('No exception thrown');
        } catch (DownloadException $e) {
            // Not permanent, so that the newsletter is imported once the host is allowed
            self::assertNotInstanceOf(PermanentDownloadException::class, $e);
            self::assertSame(1798370404, $e->getCode());
        }
        self::assertSame([], $this->requests);
    }

    /**
     * Uses the redirect handling of Guzzle
     *
     * @param list<Response> $responses
     */
    private function createSubjectWithClient(array $responses, MockHandler $handler): TestableApiConnector
    {
        $handler->append(...$responses);
        $client = new Client(['handler' => HandlerStack::create($handler)]);
        $requestFactory = self::createStub(RequestFactory::class);
        $requestFactory->method('request')->willReturnCallback(
            static fn(string $url, string $method, array $options): ResponseInterface => $client->request($method, $url, $options)
        );
        return new TestableApiConnector($requestFactory, new NullLogger());
    }

    #[Test]
    public function downloadFileDoesNotFollowRedirectsToOtherHosts(): void
    {
        $handler = new MockHandler();
        $subject = $this->createSubjectWithClient([new Response(302, ['Location' => 'http://127.0.0.1/secret']), new Response(200)], $handler);

        try {
            $subject->downloadFile('https://mails.example.org/mail/d/a/logo.png', 'php://temp', $this->createOptions());
            self::fail('No exception thrown');
        } catch (DownloadException $e) {
            self::assertSame(1798370404, $e->getCode());
        }
        self::assertSame(1, $handler->count(), 'The target of the redirect was requested');
    }

    #[Test]
    public function downloadFileFollowsRedirectsToAllowedHosts(): void
    {
        $handler = new MockHandler();
        $subject = $this->createSubjectWithClient([new Response(302, ['Location' => 'https://files.example.org/logo.png']), new Response(200)], $handler);

        $subject->downloadFile('https://mails.example.org/mail/d/a/logo.png', 'php://temp', $this->createOptions(['files.example.org']));

        self::assertSame('files.example.org', $handler->getLastRequest()?->getUri()->getHost());
    }

    #[Test]
    public function responsesAreNotDecompressedBecauseOnlyTheTransferredBytesAreCounted(): void
    {
        $subject = $this->createSubject([new Response(200), self::jsonResponse(['id' => 40])]);

        $subject->downloadFile('https://mails.example.org/mail/d/a/logo.png', '/tmp/target', $this->createOptions());
        $subject->fetchNewsletter($this->createOptions(), '/api/newsletters/40');

        self::assertFalse($this->requests[0]['options']['decode_content']);
        self::assertFalse($this->requests[1]['options']['decode_content']);
    }

    #[Test]
    public function theSizeOfApiResponsesIsLimited(): void
    {
        $subject = $this->createSubject([self::jsonResponse(['id' => 40])]);
        $subject->fetchNewsletter($this->createOptions(), '/api/newsletters/40');
        $progress = $this->requests[0]['options']['progress'];

        $this->expectException(ApiException::class);
        $this->expectExceptionCode(1762862510);

        $progress(0, 20 * 1024 * 1024 + 1);
    }

    #[Test]
    public function anEndlessNewsletterListIsCancelled(): void
    {
        $page = 1;
        $requestFactory = self::createStub(RequestFactory::class);
        $requestFactory->method('request')->willReturnCallback(static function () use (&$page): Response {
            return self::jsonResponse(['hydra:member' => [], 'hydra:view' => ['hydra:next' => '/api/newsletters?page=' . ++$page]]);
        });
        $subject = new TestableApiConnector($requestFactory, new NullLogger());

        $this->expectException(ApiException::class);
        $this->expectExceptionCode(1798370403);

        iterator_to_array($subject->fetchNewsletterList($this->createOptions(), null));
    }
}
