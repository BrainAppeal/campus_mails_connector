<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Import;

/**
 * Counters and messages of one import run
 */
final class ImportResult
{
    public int $created = 0;

    /**
     * Newsletters that were imported before (or deleted in TYPO3)
     */
    public int $skipped = 0;

    /**
     * Newsletters listed by the API, but no longer available in the detail view (HTTP 404)
     */
    public int $unavailable = 0;

    /**
     * Newsletters removed from TYPO3, because Campus Mails no longer lists them (full import only)
     */
    public int $removed = 0;

    /**
     * Files of the removed newsletters deleted from the file storage
     */
    public int $removedFiles = 0;

    public int $failed = 0;

    public bool $limitReached = false;

    /**
     * Value of "createdAt[after]" used for the list request
     */
    public ?string $createdAfter = null;

    /**
     * End of the requested period (exclusive)
     */
    public ?string $createdBefore = null;

    /**
     * Stored import state after the run
     */
    public ?string $cursor = null;

    /**
     * @var list<string>
     */
    public array $warnings = [];

    /**
     * @var list<string>
     */
    public array $errors = [];

    public function addWarning(string $message): void
    {
        $this->warnings[] = $message;
    }

    public function addError(string $message): void
    {
        $this->errors[] = $message;
    }
}
