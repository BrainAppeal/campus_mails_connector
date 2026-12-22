<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Import;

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
     * @param \DateTimeImmutable|null $since only newsletters created at or after this date
     * @param \DateTimeImmutable|null $before only newsletters created before this date
     * @param bool $partial only request the newsletters created since the last run; newsletters deleted in Campus Mails are not removed
     * @param list<int> $mandators only newsletters of these mandators of Campus Mails; empty: all
     * @param bool $hideNew create new newsletters as hidden
     * @param int $storageDays storage time of the mailings in Campus Mails in days; younger newsletters that are no
     *                         longer listed were deleted on purpose; 0: unknown
     * @param bool $deleteFiles delete the files of the newsletters removed by the import, if they are not used elsewhere
     */
    public function __construct(
        string $baseUrl,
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
}
