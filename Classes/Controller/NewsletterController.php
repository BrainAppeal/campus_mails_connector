<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Controller;

use BrainAppeal\CampusMailsConnector\Access\FolderAccessVoter;
use BrainAppeal\CampusMailsConnector\Domain\Model\Newsletter;
use BrainAppeal\CampusMailsConnector\Domain\Repository\NewsletterRepository;
use BrainAppeal\CampusMailsConnector\PageTitle\NewsletterPageTitleProvider;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Pagination\SlidingWindowPagination;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;
use TYPO3\CMS\Extbase\Pagination\QueryResultPaginator;
use TYPO3\CMS\Frontend\Controller\ErrorController;

/**
 * Newsletter archive: list, detail view and the newsletter HTML for the iframe of the detail view
 */
class NewsletterController extends ActionController
{
    public function __construct(
        private readonly NewsletterRepository $newsletterRepository,
        private readonly NewsletterPageTitleProvider $pageTitleProvider,
        private readonly FolderAccessVoter $folderAccessVoter,
    ) {}

    /**
     * @throws PropagateResponseException with "404 Not Found", if the page of the pagination does not exist
     */
    public function listAction(int $currentPage = 1): ResponseInterface
    {
        $itemsPerPage = max(1, (int)($this->settings['itemsPerPage'] ?? 10));
        $paginator = new QueryResultPaginator($this->newsletterRepository->findAll(), max(1, $currentPage), $itemsPerPage);
        $pagination = new SlidingWindowPagination($paginator, max(1, (int)($this->settings['maximumNumberOfLinks'] ?? 5)));
        // New newsletters must appear immediately; the DataHandler flushes this tag on import
        $this->addCacheTags(new CacheTag(NewsletterRepository::TABLE));
        // The paginator displays the last page instead, so each number would be a separate page with the same content
        if ($currentPage > max(1, $paginator->getNumberOfPages())) {
            $this->throwPageNotFound('The page of the newsletter list does not exist.', 1766400201);
        }
        $this->view->assignMultiple([
            'paginator' => $paginator,
            'pagination' => $pagination,
        ]);
        return $this->htmlResponse();
    }

    /**
     * @param int $newsletter uid; without a newsletter nothing is displayed
     */
    public function showAction(int $newsletter = 0): ResponseInterface
    {
        if ($newsletter <= 0) {
            return $this->htmlResponse('');
        }
        $record = $this->findNewsletter($newsletter);
        $this->pageTitleProvider->setTitle($record->getSubject());
        $this->view->assign('newsletter', $record);
        return $this->htmlResponse();
    }

    /**
     * Outputs the HTML document of the newsletter. Used in the page type of the iframe in the detail view,
     * which sends its own Content-Security-Policy header.
     */
    public function htmlAction(int $newsletter = 0): ResponseInterface
    {
        return $this->htmlResponse($this->addBaseTarget($this->findNewsletter($newsletter)->getHtml()));
    }

    /**
     * @throws PropagateResponseException with "404 Not Found", if the newsletter does not exist, is hidden, belongs to another archive or to a folder the visitor may not access
     */
    private function findNewsletter(int $uid): Newsletter
    {
        $newsletter = $uid > 0 ? $this->newsletterRepository->findByUid($uid) : null;
        if (!$newsletter instanceof Newsletter
            || !$this->isInStorage($newsletter)
            || !$this->folderAccessVoter->isAccessGranted((int)$newsletter->getPid())
        ) {
            $this->throwPageNotFound('The newsletter does not exist.', 1762870101);
        }
        $this->addCacheTags(new CacheTag(NewsletterRepository::TABLE . '_' . $newsletter->getUid()));
        return $newsletter;
    }

    /**
     * @throws PropagateResponseException
     */
    private function throwPageNotFound(string $message, int $code): never
    {
        $response = GeneralUtility::makeInstance(ErrorController::class)->pageNotFoundAction($this->request, $message);
        throw new PropagateResponseException($response, $code);
    }

    /**
     * Repository::findByUid() ignores the storage page, so newsletters of other archives would be displayed as well.
     * Without a configured storage page, the newsletters of all folders are allowed that the visitor may access.
     */
    private function isInStorage(Newsletter $newsletter): bool
    {
        $configuration = $this->configurationManager->getConfiguration(ConfigurationManagerInterface::CONFIGURATION_TYPE_FRAMEWORK);
        $storagePids = array_filter(GeneralUtility::intExplode(',', (string)($configuration['persistence']['storagePid'] ?? ''), true));
        return $storagePids === [] || in_array($newsletter->getPid(), $storagePids, true);
    }

    /**
     * Links of the newsletter open in a new window instead of the iframe
     */
    private function addBaseTarget(string $html): string
    {
        if (preg_match('#<base\b#i', $html)) {
            return $html;
        }
        $base = '<base target="_blank">';
        $result = preg_replace('#<head\b[^>]*>#i', '$0' . $base, $html, 1, $count);
        return $result !== null && $count > 0 ? $result : $base . $html;
    }

    private function addCacheTags(CacheTag ...$cacheTags): void
    {
        $cacheDataCollector = $this->request->getAttribute('frontend.cache.collector');
        if ($cacheDataCollector instanceof CacheDataCollector) {
            $cacheDataCollector->addCacheTags(...$cacheTags);
        }
    }
}
