<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\PageTitle;

use TYPO3\CMS\Core\PageTitle\AbstractPageTitleProvider;

/**
 * Uses the subject of the newsletter as page title of the detail view
 */
class NewsletterPageTitleProvider extends AbstractPageTitleProvider
{
    public function setTitle(string $title): void
    {
        $this->title = $title;
    }
}
