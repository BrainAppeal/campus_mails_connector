<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Import;

use TYPO3\CMS\Core\Registry;

/**
 * Stores the "createdAt" value of Campus Mails up to which all newsletters of an import source were handled.
 * The next run requests the list with "createdAt[after]" (inclusive) from this value.
 */
class ImportCursor
{
    private const REGISTRY_NAMESPACE = 'tx_campusmailsconnector';

    public function __construct(
        private readonly Registry $registry,
    ) {}

    public function get(string $importSource): ?string
    {
        $value = $this->registry->get(self::REGISTRY_NAMESPACE, $this->getKey($importSource));
        return is_string($value) && $value !== '' ? $value : null;
    }

    public function set(string $importSource, string $createdAt): void
    {
        $this->registry->set(self::REGISTRY_NAMESPACE, $this->getKey($importSource), $createdAt);
    }

    public function reset(string $importSource): void
    {
        $this->registry->remove(self::REGISTRY_NAMESPACE, $this->getKey($importSource));
    }

    private function getKey(string $importSource): string
    {
        return 'createdAt:' . $importSource;
    }
}
