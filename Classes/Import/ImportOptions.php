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
     * Base URL without trailing slash and without the "/api" path, e.g. "https://mails.example.org"
     */
    public readonly string $baseUrl;

    /**
     * Host of the Campus Mails instance; identifies the import source of the records
     */
    public readonly string $host;

    public readonly string $importSource;

    public function __construct(
        string $baseUrl,
        public readonly string $apiKey,
        public readonly int $pid,
        public readonly string $folderIdentifier = self::DEFAULT_FOLDER,
        public readonly int $languageUid = 0,
        public readonly ?\DateTimeImmutable $since = null,
        public readonly bool $full = false,
        public readonly int $limit = 0,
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
        if ($languageUid < 0 || $limit < 0) {
            throw new \InvalidArgumentException('The language and the limit must not be negative.', 1762862405);
        }
        $this->baseUrl = $baseUrl;
        $this->host = strtolower($host);
        $port = parse_url($baseUrl, PHP_URL_PORT);
        $this->importSource = $this->host . (is_int($port) ? ':' . $port : '');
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
