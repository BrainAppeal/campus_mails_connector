<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Import;

use GuzzleHttp\Psr7\Uri;

/**
 * Settings of one import run for one Campus Mails instance
 */
final class ImportOptions
{
    public const DEFAULT_FOLDER = '1:/campus_mails/';

    /**
     * Pause between two file downloads in seconds; Campus Mails limits the number of requests in a short time
     */
    public const DEFAULT_DOWNLOAD_DELAY = 1.0;

    /**
     * Base URL without trailing slash and without the "/api" path, e.g. "https://mails.example.org"
     */
    public readonly string $baseUrl;

    /**
     * Host of the Campus Mails instance; identifies the import source of the records
     */
    public readonly string $host;

    public readonly string $importSource;

    /**
     * @var list<int>
     */
    public readonly array $mandators;

    /**
     * Hosts (with port, if it is not the default port) from which files are downloaded
     *
     * @var list<string>
     */
    private readonly array $allowedFileHosts;

    /**
     * @param \DateTimeImmutable|null $since only newsletters created at or after this date
     * @param \DateTimeImmutable|null $before only newsletters created before this date
     * @param bool $partial only request the newsletters created since the last run; newsletters deleted in Campus Mails are not removed
     * @param list<int> $mandators only newsletters of these mandators of Campus Mails; empty: all
     * @param bool $hideNew create new newsletters as hidden
     * @param int $storageDays storage time of the mailings in Campus Mails in days; younger newsletters that are no
     *                         longer listed were deleted on purpose; 0: unknown
     * @param bool $deleteFiles delete the files of the newsletters removed by the import, if they are not used elsewhere
     * @param list<string> $fileHosts additional hosts ("host" or "host:port") from which files may be downloaded; the host
     *                                of the base URL is always allowed
     */
    public function __construct(
        string $baseUrl,
        #[\SensitiveParameter]
        public readonly string $apiKey,
        public readonly int $pid,
        public readonly string $folderIdentifier = self::DEFAULT_FOLDER,
        public readonly int $languageUid = 0,
        public readonly ?\DateTimeImmutable $since = null,
        public readonly bool $partial = false,
        public readonly int $limit = 0,
        public readonly ?\DateTimeImmutable $before = null,
        array $mandators = [],
        public readonly float $downloadDelay = self::DEFAULT_DOWNLOAD_DELAY,
        public readonly bool $hideNew = false,
        public readonly int $storageDays = 0,
        public readonly bool $deleteFiles = false,
        array $fileHosts = [],
    ) {
        $baseUrl = trim($baseUrl);
        if (!preg_match('#^https?://#i', $baseUrl)) {
            $baseUrl = 'https://' . $baseUrl;
        }
        // Accept the API base ("https://host/api") as well
        $baseUrl = (string)preg_replace('#/api/?$#', '', rtrim($baseUrl, '/'));
        $host = parse_url($baseUrl, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            throw new \InvalidArgumentException(sprintf('Invalid base URL "%s".', $baseUrl), 1762862401);
        }
        // Without the URL in the message, because it would be logged with the password
        if (parse_url($baseUrl, PHP_URL_USER) !== null || parse_url($baseUrl, PHP_URL_PASS) !== null) {
            throw new \InvalidArgumentException('The base URL must not contain a user name or password.', 1798370401);
        }
        if ($apiKey === '') {
            throw new \InvalidArgumentException('The API key must not be empty.', 1762862402);
        }
        if ($pid <= 0) {
            throw new \InvalidArgumentException('The storage page id must be greater than 0.', 1762862403);
        }
        if (!preg_match('#^\d+:/#', $folderIdentifier)) {
            throw new \InvalidArgumentException(sprintf('Invalid folder "%s", expected a combined identifier like "1:/campus_mails/".', $folderIdentifier), 1762862404);
        }
        // -1: all languages
        if ($languageUid < -1 || $limit < 0) {
            throw new \InvalidArgumentException('The language must be -1 or greater, the limit must not be negative.', 1762862405);
        }
        if ($since !== null && $before !== null && $since >= $before) {
            throw new \InvalidArgumentException('The start date must be before the end date.', 1762862406);
        }
        foreach ($mandators as $mandator) {
            if ($mandator <= 0) {
                throw new \InvalidArgumentException('The mandator ids must be greater than 0.', 1762862407);
            }
        }
        if ($downloadDelay < 0) {
            throw new \InvalidArgumentException('The download delay must not be negative.', 1762862408);
        }
        if ($storageDays < 0) {
            throw new \InvalidArgumentException('The storage time must not be negative.', 1762862409);
        }
        $this->baseUrl = $baseUrl;
        $this->host = strtolower($host);
        $port = parse_url($baseUrl, PHP_URL_PORT);
        $this->importSource = $this->host . (is_int($port) ? ':' . $port : '');
        $mandators = array_values(array_unique($mandators));
        sort($mandators);
        $this->mandators = $mandators;
        $allowedFileHosts = [(string)self::getHostWithPort($baseUrl)];
        foreach ($fileHosts as $fileHost) {
            $allowedFileHost = preg_match('#^[a-z0-9.-]+(?::\d+)?$#i', $fileHost) ? self::getHostWithPort('https://' . $fileHost) : null;
            if ($allowedFileHost === null) {
                throw new \InvalidArgumentException(sprintf('Invalid file host "%s", expected a host like "files.example.org".', $fileHost), 1798370402);
            }
            $allowedFileHosts[] = $allowedFileHost;
        }
        $this->allowedFileHosts = array_values(array_unique($allowedFileHosts));
    }

    /**
     * Identifies the stored import state: imports of different mandators of the same instance proceed independently
     */
    public function getStateKey(): string
    {
        return $this->importSource . ($this->mandators !== [] ? ':mandator=' . implode(',', $this->mandators) : '');
    }

    /**
     * Scheme, host and port of the base URL; used to resolve absolute paths like "/api/newsletters/40"
     */
    public function getOrigin(): string
    {
        $scheme = strtolower((string)parse_url($this->baseUrl, PHP_URL_SCHEME));
        $port = parse_url($this->baseUrl, PHP_URL_PORT);
        return $scheme . '://' . $this->host . (is_int($port) ? ':' . $port : '');
    }

    /**
     * Without encryption, the API key is sent in plain text
     */
    public function isEncrypted(): bool
    {
        return str_starts_with($this->getOrigin(), 'https://');
    }

    /**
     * The URLs of the files come from Campus Mails. Without this restriction, the import could be used to publish
     * responses of servers that are only accessible from the TYPO3 server.
     */
    public function isAllowedFileUrl(string $url): bool
    {
        return in_array(self::getHostWithPort($url), $this->allowedFileHosts, true);
    }

    /**
     * @return string|null host in lower case, with the port, if it is not the default port of the scheme; null: invalid URL
     */
    private static function getHostWithPort(string $url): ?string
    {
        try {
            $uri = new Uri($url);
        } catch (\InvalidArgumentException) {
            return null;
        }
        if (!in_array($uri->getScheme(), ['http', 'https'], true) || $uri->getHost() === '') {
            return null;
        }
        return strtolower($uri->getHost()) . ($uri->getPort() !== null ? ':' . $uri->getPort() : '');
    }
}
