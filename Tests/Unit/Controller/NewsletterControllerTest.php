<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Tests\Unit\Controller;

use BrainAppeal\CampusMailsConnector\Controller\NewsletterController;
use BrainAppeal\CampusMailsConnector\Domain\Model\Newsletter;
use BrainAppeal\CampusMailsConnector\Domain\Repository\NewsletterRepository;
use BrainAppeal\CampusMailsConnector\PageTitle\NewsletterPageTitleProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ResponseFactory;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\CMS\Frontend\Controller\ErrorController;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class NewsletterControllerTest extends UnitTestCase
{
    private function createSubject(string|int|null $storagePid): NewsletterController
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

        $subject = new NewsletterController($repository, new NewsletterPageTitleProvider());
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
    public function newslettersOfOtherFoldersAreNotFound(): void
    {
        $errorController = self::createStub(ErrorController::class);
        $errorController->method('pageNotFoundAction')->willReturn(new Response(null, 404));
        GeneralUtility::addInstance(ErrorController::class, $errorController);

        $this->expectException(PropagateResponseException::class);
        $this->expectExceptionCode(1762870101);

        $this->createSubject('10')->htmlAction(7);
    }
}
