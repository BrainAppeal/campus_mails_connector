<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Import;

use BrainAppeal\CampusMailsConnector\Import\Exception\ApiAuthenticationException;
use BrainAppeal\CampusMailsConnector\Import\Exception\ApiException;
use BrainAppeal\CampusMailsConnector\Import\Exception\DownloadException;
use BrainAppeal\CampusMailsConnector\Import\Exception\PermanentDownloadException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriComparator;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Reads newsletters from the Campus Mails API (JSON-LD/Hydra) and downloads their files
 */
class ApiConnector
{
    public const LIST_PATH = '/api/newsletters';

    private const ITEMS_PER_PAGE = 100;

    private const TIMEOUT = 60;

    /**
     * Campus Mails answers with "429 Too Many Requests" after a few fast downloads.
     * The waiting time increases with each attempt, because "Retry-After" alone is not always enough.
     */
    private const MAX_ATTEMPTS = 8;

    private const DEFAULT_RETRY_DELAY = 5;

    private const MAX_RETRY_DELAY = 60;

    private const MAX_DOWNLOAD_SIZE = 100 * 1024 * 1024;

    private const MAX_API_RESPONSE_SIZE = 20 * 1024 * 1024;

    private const MAX_REDIRECTS = 5;

    /**
     * Protects against a list that never ends; with 100 newsletters per page, far more than an instance contains
     */
    private const MAX_LIST_PAGES = 1000;

    /**
     * Sent with every request, so that Campus Mails can exclude the TYPO3 server from its rate limit
     */
    public const USER_AGENT = 'TYPO3-CampusMailsConnector';

    /**
     * Time of the last file download (microtime)
     */
    private float $lastDownloadTime = 0.0;

    public function __construct(
        private readonly RequestFactory $requestFactory,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Returns the list entries of all pages, ordered by "createdAt" ascending.
     * The end date and the mandators of the options are applied as well.
     *
     * @param string|null $createdAfter ISO 8601 date; entries created at or after this date are returned
     * @return \Generator<int, array<string, mixed>>
     * @throws ApiException
     */
    public function fetchNewsletterList(ImportOptions $options, ?string $createdAfter): \Generator
    {
        $query = ['itemsPerPage' => self::ITEMS_PER_PAGE];
        if ($createdAfter !== null) {
            $query['createdAt']['after'] = $createdAfter;
        }
        if ($options->before !== null) {
            $query['createdAt']['strictly_before'] = $options->before->format(\DateTimeInterface::ATOM);
        }
        if ($options->mandators !== []) {
            $query['mandator'] = $options->mandators;
        }
        $url = $options->baseUrl . self::LIST_PATH . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $visitedUrls = [];
        while ($url !== null && !isset($visitedUrls[$url])) {
            if (count($visitedUrls) >= self::MAX_LIST_PAGES) {
                throw new ApiException(sprintf('The newsletter list has more than %d pages.', self::MAX_LIST_PAGES), 1798370403);
            }
            $visitedUrls[$url] = true;
            $data = $this->getJson($url, $options);
            foreach ($data['hydra:member'] ?? [] as $item) {
                if (is_array($item)) {
                    yield $item;
                }
            }
            $nextPage = $data['hydra:view']['hydra:next'] ?? null;
            $url = is_string($nextPage) && $nextPage !== '' ? $this->resolveUrl($nextPage, $options) : null;
        }
    }

    /**
     * @param string $iri "@id" of the list entry, e.g. "/api/newsletters/40"
     * @return array<string, mixed>|null null, if the newsletter is no longer available
     * @throws ApiException
     */
    public function fetchNewsletter(ImportOptions $options, string $iri): ?array
    {
        return $this->getJson($this->resolveUrl($iri, $options), $options, true);
    }

    /**
     * Downloads a public file URL to a local file. The API key is not sent.
     * Only the hosts of the options are requested, also after redirects.
     *
     * @throws DownloadException
     */
    public function downloadFile(string $url, string $targetPath, ImportOptions $options): void
    {
        if (!preg_match('#^https?://#i', $url)) {
            throw new DownloadException(sprintf('Invalid file URL "%s".', $url), 1762862501);
        }
        $this->assertAllowedFileUrl($url, $options);
        // Avoids the rate limit of Campus Mails
        $remainingDelay = $this->lastDownloadTime + $options->downloadDelay - microtime(true);
        if ($remainingDelay > 0) {
            $this->wait($remainingDelay);
        }
        try {
            $response = $this->send($url, [
                'sink' => $targetPath,
                'allow_redirects' => [
                    'max' => self::MAX_REDIRECTS,
                    'on_redirect' => function (RequestInterface $request, ResponseInterface $response, UriInterface $uri) use ($options): void {
                        $this->assertAllowedFileUrl((string)$uri, $options);
                    },
                ],
            ] + $this->createSizeLimit(
                self::MAX_DOWNLOAD_SIZE,
                static fn(int $code): DownloadException => new DownloadException('The file is larger than ' . self::MAX_DOWNLOAD_SIZE . ' bytes.', $code)
            ));
        } catch (ApiException $e) {
            throw new DownloadException(sprintf('Download of %s failed: %s', $url, $e->getMessage()), 1762862503, $e);
        } finally {
            $this->lastDownloadTime = microtime(true);
        }
        $statusCode = $response->getStatusCode();
        if ($statusCode === 410) {
            throw new PermanentDownloadException(sprintf('The file %s has expired in Campus Mails (HTTP 410).', $url), 1762862512);
        }
        if ($statusCode === 404) {
            throw new PermanentDownloadException(sprintf('The file %s is unknown to Campus Mails (HTTP 404).', $url), 1762862504);
        }
        if ($statusCode !== 200) {
            throw new DownloadException(sprintf('Download of %s failed with HTTP %d.', $url, $statusCode), 1762862511);
        }
    }

    /**
     * Not permanent, so that the newsletter is imported completely once the host is allowed
     *
     * @throws DownloadException
     */
    private function assertAllowedFileUrl(string $url, ImportOptions $options): void
    {
        if (!$options->isAllowedFileUrl($url)) {
            throw new DownloadException(sprintf('The file URL %s does not belong to %s. If Campus Mails uses this host for its files, allow it with --file-host.', $url, $options->importSource), 1798370404);
        }
    }

    /**
     * Request options that cancel larger responses, by their header "Content-Length" or while downloading.
     * Compressed responses are neither requested nor unpacked, because only the transferred bytes are counted.
     *
     * @param \Closure(int): \RuntimeException $createException
     * @return array<string, mixed>
     */
    private function createSizeLimit(int $maximumSize, \Closure $createException): array
    {
        return [
            'decode_content' => false,
            'on_headers' => static function (ResponseInterface $response) use ($maximumSize, $createException): void {
                if ((int)$response->getHeaderLine('Content-Length') > $maximumSize) {
                    throw $createException(1762862502);
                }
            },
            'progress' => static function (int $expectedBytes, int $downloadedBytes) use ($maximumSize, $createException): void {
                if ($downloadedBytes > $maximumSize) {
                    throw $createException(1762862510);
                }
            },
        ];
    }

    /**
     * @return array<string, mixed>|null
     * @throws ApiException
     */
    private function getJson(string $url, ImportOptions $options, bool $allowNotFound = false): ?array
    {
        $response = $this->send($url, [
            'headers' => [
                'X-API-KEY' => $options->apiKey,
                'Accept' => 'application/ld+json',
            ],
            // Guzzle would send the API key to the target of the redirect, even on another host
            'allow_redirects' => false,
        ] + $this->createSizeLimit(
            self::MAX_API_RESPONSE_SIZE,
            static fn(int $code): ApiException => new ApiException('The response of the Campus Mails API is larger than ' . self::MAX_API_RESPONSE_SIZE . ' bytes.', $code)
        ));
        $statusCode = $response->getStatusCode();
        if ($statusCode >= 300 && $statusCode < 400) {
            throw new ApiException(sprintf('The Campus Mails API redirected %s (HTTP %d). Check the base URL, redirects are not followed.', $url, $statusCode), 1766401201);
        }
        if ($statusCode === 404 && $allowNotFound) {
            return null;
        }
        if ($statusCode === 401 || $statusCode === 403) {
            throw new ApiAuthenticationException(sprintf('The Campus Mails API denied access to %s (HTTP %d). Check the API key and its permissions.', $url, $statusCode), 1762862505);
        }
        if ($statusCode !== 200) {
            throw new ApiException(sprintf('The Campus Mails API returned HTTP %d for %s.', $statusCode, $url), 1762862506);
        }
        try {
            $data = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ApiException(sprintf('The Campus Mails API returned invalid JSON for %s.', $url), 1762862507, $e);
        }
        if (!is_array($data)) {
            throw new ApiException(sprintf('The Campus Mails API returned an unexpected response for %s.', $url), 1762862508);
        }
        return $data;
    }

    /**
     * Sends a GET request and repeats it while the server answers with "429 Too Many Requests"
     *
     * @param array<string, mixed> $requestOptions
     * @throws ApiException
     * @throws DownloadException
     */
    private function send(string $url, array $requestOptions): ResponseInterface
    {
        $requestOptions += [
            'http_errors' => false,
            'timeout' => self::TIMEOUT,
        ];
        $requestOptions['headers']['User-Agent'] = self::USER_AGENT;
        for ($attempt = 1; ; $attempt++) {
            try {
                $response = $this->requestFactory->request($url, 'GET', $requestOptions);
            } catch (GuzzleException $e) {
                // Exceptions thrown in the callbacks may be wrapped by Guzzle
                $previous = $e->getPrevious();
                if ($previous instanceof DownloadException || $previous instanceof ApiException) {
                    throw $previous;
                }
                throw new ApiException(sprintf('Request to %s failed: %s', $url, $e->getMessage()), 1762862509, $e);
            }
            if ($response->getStatusCode() !== 429 || $attempt >= self::MAX_ATTEMPTS) {
                return $response;
            }
            $delay = $this->getRetryDelay($response, $attempt);
            $this->logger->info(sprintf('Too many requests to %s, retrying in %d seconds.', $url, $delay));
            $this->wait($delay);
        }
    }

    private function getRetryDelay(ResponseInterface $response, int $attempt): int
    {
        $retryAfter = trim($response->getHeaderLine('Retry-After'));
        if ($retryAfter === '') {
            $delay = self::DEFAULT_RETRY_DELAY;
        } elseif (ctype_digit($retryAfter)) {
            $delay = (int)$retryAfter;
        } else {
            $timestamp = strtotime($retryAfter);
            $delay = $timestamp !== false ? $timestamp - time() : self::DEFAULT_RETRY_DELAY;
        }
        return max(1, min(self::MAX_RETRY_DELAY, max($delay, self::DEFAULT_RETRY_DELAY * $attempt)));
    }

    protected function wait(float $seconds): void
    {
        usleep((int)round($seconds * 1000000));
    }

    /**
     * Resolves absolute paths like "/api/newsletters?page=2" against the origin of the base URL
     *
     * @throws ApiException if the URL belongs to another origin, which must not receive the API key
     */
    private function resolveUrl(string $url, ImportOptions $options): string
    {
        if (preg_match('#^https?://#i', $url)) {
            if (UriComparator::isCrossOrigin(new Uri($options->getOrigin()), new Uri($url))) {
                throw new ApiException(sprintf('The Campus Mails API returned the URL %s, which does not belong to %s.', $url, $options->getOrigin()), 1766401202);
            }
            return $url;
        }
        return $options->getOrigin() . '/' . ltrim($url, '/');
    }
}
