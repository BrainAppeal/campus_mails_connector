<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Domain\Repository;

use BrainAppeal\CampusMailsConnector\Domain\Model\Newsletter;
use TYPO3\CMS\Extbase\Persistence\QueryInterface;
use TYPO3\CMS\Extbase\Persistence\Repository;

/**
 * @extends Repository<Newsletter>
 */
class NewsletterRepository extends Repository
{
    public const TABLE = 'tx_campusmailsconnector_domain_model_newsletter';

    protected $defaultOrderings = [
        'dispatchedAt' => QueryInterface::ORDER_DESCENDING,
    ];
}
