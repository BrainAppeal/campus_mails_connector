<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Import;

use TYPO3\CMS\Core\Registry;

/**
 * Stores the "createdAt" value of Campus Mails up to which all newsletters of an import source (and its mandators) were handled.
 * The next run requests the list with "createdAt[after]" (inclusive) from this value.
 */
class ImportCursor
{
    private const REGISTRY_NAMESPACE = 'tx_campusmailsconnector';

    public function __construct(
        private readonly Registry $registry,
    ) {}

    public function get(string $stateKey): ?string
    {
        $value = $this->registry->get(self::REGISTRY_NAMESPACE, $this->getKey($stateKey));
        return is_string($value) && $value !== '' ? $value : null;
    }

    public function set(string $stateKey, string $createdAt): void
    {
        $this->registry->set(self::REGISTRY_NAMESPACE, $this->getKey($stateKey), $createdAt);
    }

    public function reset(string $stateKey): void
    {
        $this->registry->remove(self::REGISTRY_NAMESPACE, $this->getKey($stateKey));
    }

    private function getKey(string $stateKey): string
    {
        return 'createdAt:' . $stateKey;
    }
}
