<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Access;

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Domain\Access\RecordAccessVoter;
use TYPO3\CMS\Core\Exception\Page\RootLineException;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;

/**
 * Checks if the current visitor may see the records of a folder. Extbase repositories do not respect the user groups
 * of the page on which a record is stored.
 */
class FolderAccessVoter
{
    public function __construct(
        private readonly RecordAccessVoter $recordAccessVoter,
        private readonly Context $context,
    ) {}

    /**
     * Only the user groups are checked: folders are often hidden, although their records are displayed
     */
    public function isAccessGranted(int $pid): bool
    {
        try {
            $rootline = GeneralUtility::makeInstance(RootlineUtility::class, $pid)->get();
        } catch (RootLineException) {
            return false;
        }
        foreach ($rootline as $page) {
            $isRelevant = (int)$page['uid'] === $pid || (bool)($page['extendToSubpages'] ?? false);
            if ($isRelevant && !$this->recordAccessVoter->groupAccessGranted('pages', $page, $this->context)) {
                return false;
            }
        }
        return true;
    }
}
