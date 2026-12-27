<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Tests\Unit\Controller;

use BrainAppeal\CampusMailsConnector\Access\FolderAccessVoter;
use BrainAppeal\CampusMailsConnector\Controller\NewsletterController;
use BrainAppeal\CampusMailsConnector\Domain\Model\Newsletter;
use BrainAppeal\CampusMailsConnector\Domain\Repository\NewsletterRepository;
use BrainAppeal\CampusMailsConnector\PageTitle\NewsletterPageTitleProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ResponseFactory;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewInterface;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\CMS\Extbase\Persistence\QueryInterface;
use TYPO3\CMS\Extbase\Persistence\QueryResultInterface;
use TYPO3\CMS\Frontend\Controller\ErrorController;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class NewsletterControllerTest extends UnitTestCase
{
    private function createSubject(string|int|null $storagePid, ?NewsletterRepository $listRepository = null, bool $isAccessGranted = true): NewsletterController
    {
        $newsletter = new Newsletter();
        $newsletter->setPid(20);
        $newsletter->_setProperty('uid', 7);
        $newsletter->_setProperty('html', '<html><head></head><body>Text</body></html>');
        $repository = self::createStub(NewsletterRepository::class);
        $repository->method('findByUid')->willReturn($newsletter);

        $configurationManager = self::createStub(ConfigurationManagerInterface::class);
        $configurationManager->method('getConfiguration')->willReturn(
            $storagePid !== null ? ['persistence' => ['storagePid' => $storagePid]] : []
        );

        $folderAccessVoter = self::createStub(FolderAccessVoter::class);
        $folderAccessVoter->method('isAccessGranted')->willReturnCallback(static fn(int $pid): bool => $pid === 20 && $isAccessGranted);

        $subject = new NewsletterController($listRepository ?? $repository, new NewsletterPageTitleProvider(), $folderAccessVoter);
        $subject->injectConfigurationManager($configurationManager);
        $subject->injectResponseFactory(new ResponseFactory());
        $subject->injectStreamFactory(new StreamFactory());
        $request = new Request((new ServerRequest('https://www.example.org/'))->withAttribute('extbase', new ExtbaseRequestParameters()));
        (new \ReflectionProperty($subject, 'request'))->setValue($subject, $request);
        return $subject;
    }

    /**
     * @return array<string, array{string|int|null}>
     */
    public static function allowedStoragePids(): array
    {
        return [
            'not configured' => [null],
            'empty' => [''],
            'default of Extbase' => [0],
            'same folder' => ['20'],
            'several folders' => ['10, 20'],
        ];
    }

    #[Test]
    #[DataProvider('allowedStoragePids')]
    public function newslettersOfTheConfiguredStorageAreDisplayed(string|int|null $storagePid): void
    {
        $response = $this->createSubject($storagePid)->htmlAction(7);

        self::assertSame('<html><head><base target="_blank"></head><body>Text</body></html>', (string)$response->getBody());
    }

    #[Test]
    #[TestWith(['10', true])]
    #[TestWith(['20', false])]
    #[TestWith([null, false])]
    public function newslettersOfOtherOrProtectedFoldersAreNotFound(?string $storagePid, bool $isAccessGranted): void
    {
        $errorController = self::createStub(ErrorController::class);
        $errorController->method('pageNotFoundAction')->willReturn(new Response(null, 404));
        GeneralUtility::addInstance(ErrorController::class, $errorController);

        $this->expectException(PropagateResponseException::class);
        $this->expectExceptionCode(1762870101);

        $this->createSubject($storagePid, null, $isAccessGranted)->htmlAction(7);
    }

    #[Test]
    #[TestWith([0, 1, false])]
    #[TestWith([0, 2, true])]
    #[TestWith([11, 2, false])]
    #[TestWith([11, 3, true])]
    public function pagesBehindTheEndOfTheListAreNotFound(int $newsletterCount, int $currentPage, bool $isNotFound): void
    {
        $errorController = self::createStub(ErrorController::class);
        $errorController->method('pageNotFoundAction')->willReturn(new Response(null, 404));
        if ($isNotFound) {
            GeneralUtility::addInstance(ErrorController::class, $errorController);
            $this->expectException(PropagateResponseException::class);
            $this->expectExceptionCode(1766400201);
        }

        $query = self::createStub(QueryInterface::class);
        $newsletters = self::createStub(QueryResultInterface::class);
        $newsletters->method('getQuery')->willReturn($query);
        $newsletters->method('count')->willReturn($newsletterCount);
        $query->method('setLimit')->willReturnSelf();
        $query->method('setOffset')->willReturnSelf();
        $query->method('execute')->willReturn($newsletters);
        $repository = self::createStub(NewsletterRepository::class);
        $repository->method('findAll')->willReturn($newsletters);
        $view = self::createStub(ViewInterface::class);
        $view->method('render')->willReturn('List');

        $subject = $this->createSubject(null, $repository);
        (new \ReflectionProperty($subject, 'view'))->setValue($subject, $view);

        self::assertSame('List', (string)$subject->listAction($currentPage)->getBody());
    }
}
