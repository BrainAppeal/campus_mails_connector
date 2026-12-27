<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Tests\Functional\Controller;

use BrainAppeal\CampusMailsConnector\Domain\Repository\NewsletterRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Requests the page type with the HTML of the newsletter
 */
final class NewsletterHtmlTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['brainappeal/campus_mails_connector'];

    protected array $configurationToUseInTestInstance = [
        // Default of updated installations: the uid of the newsletter is accepted without "cHash"
        'FE' => [
            'cacheHash' => ['enforceValidation' => false],
            // Extbase adds the content elements of the plugins after this template
            'contentRenderingTemplates' => ['campusmailsconnector/Configuration/TypoScript/'],
        ],
        'SYS' => ['encryptionKey' => '4408d27a916d51e624b69af3554f516dbab61037a9f7b9fd6f81b4d3bedeccb6'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->insert('fe_groups', ['uid' => 1, 'pid' => 1, 'title' => 'Members']);
        $this->insert('fe_users', ['uid' => 1, 'pid' => 1, 'username' => 'member', 'usergroup' => '1']);
        $this->insert('pages', ['uid' => 1, 'pid' => 0, 'title' => 'Home', 'slug' => '/', 'doktype' => 1, 'is_siteroot' => 1]);
        $this->insert('pages', ['uid' => 2, 'pid' => 1, 'title' => 'Public folder', 'slug' => '/public', 'doktype' => 254]);
        $this->insert('pages', ['uid' => 3, 'pid' => 1, 'title' => 'Protected folder', 'slug' => '/protected', 'doktype' => 254, 'fe_group' => '1']);
        $this->insert('pages', ['uid' => 4, 'pid' => 1, 'title' => 'Protected page', 'slug' => '/page', 'doktype' => 1, 'fe_group' => '1', 'extendToSubpages' => 1]);
        $this->insert('pages', ['uid' => 5, 'pid' => 4, 'title' => 'Folder of the protected page', 'slug' => '/page/folder', 'doktype' => 254]);
        $this->insert('pages', ['uid' => 6, 'pid' => 1, 'title' => 'Hidden folder', 'slug' => '/hidden', 'doktype' => 254, 'hidden' => 1]);
        foreach ([2, 3, 5, 6] as $pid) {
            $this->insert(NewsletterRepository::TABLE, ['uid' => $pid * 10, 'pid' => $pid, 'subject' => 'Newsletter', 'html' => '<html><head></head><body>Newsletter ' . $pid . '</body></html>']);
        }
        $this->get(SiteWriter::class)->write('test', [
            'rootPageId' => 1,
            'base' => 'http://localhost/',
            'languages' => [['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/', 'enabled' => true, 'navigationTitle' => '', 'flag' => 'us']],
        ]);
    }

    private function setUpTypoScript(string $typoScript = ''): void
    {
        $this->insert('sys_template', [
            'pid' => 1,
            'title' => 'Test',
            'root' => 1,
            'clear' => 3,
            'include_static_file' => 'EXT:campus_mails_connector/Configuration/TypoScript/',
            'config' => $typoScript,
        ]);
    }

    private function requestNewsletter(int $uid, ?int $frontendUserId = null, int $pageType = 1762870): ResponseInterface
    {
        $request = new InternalRequest('http://localhost/?' . http_build_query([
            'type' => $pageType,
            'tx_campusmailsconnector_newsletterhtml' => ['newsletter' => $uid],
        ]));
        $context = new InternalRequestContext();
        return $this->executeFrontendSubRequest($request, $frontendUserId !== null ? $context->withFrontendUserId($frontendUserId) : $context);
    }

    #[Test]
    #[TestWith([20, false, 200])]
    #[TestWith([30, false, 404])]
    #[TestWith([50, false, 404])]
    #[TestWith([60, false, 200])]
    #[TestWith([30, true, 200])]
    #[TestWith([50, true, 200])]
    public function newslettersOfProtectedFoldersAreOnlyDisplayedToTheirUserGroup(int $uid, bool $isLoggedIn, int $expectedStatusCode): void
    {
        $this->setUpTypoScript();

        $response = $this->requestNewsletter($uid, $isLoggedIn ? 1 : null);

        self::assertSame($expectedStatusCode, $response->getStatusCode());
        self::assertSame($expectedStatusCode === 200, str_contains((string)$response->getBody(), 'Newsletter ' . $uid / 10));
    }

    #[Test]
    public function thePolicyOfTheWebsiteDoesNotReplaceTheSandbox(): void
    {
        $this->setUpTypoScript("config.additionalHeaders.100.header = Content-Security-Policy: frame-ancestors 'self'");

        $response = $this->requestNewsletter(20);

        self::assertCount(1, $response->getHeader('Content-Security-Policy'));
        self::assertStringContainsString('sandbox allow-same-origin', $response->getHeaderLine('Content-Security-Policy'));
        self::assertSame('noindex', $response->getHeaderLine('X-Robots-Tag'));
    }

    #[Test]
    public function theHtmlIsNotAvailableAsContentElement(): void
    {
        $this->setUpTypoScript("page = PAGE\npage.10 = TEXT\npage.10.value = Page\npage.20 < tt_content.campusmailsconnector_newsletterhtml.20");

        $body = (string)$this->requestNewsletter(20, null, 0)->getBody();

        self::assertStringContainsString('Page', $body);
        self::assertStringNotContainsString('Newsletter 2', $body);
    }

    /**
     * @param array<string, int|string> $row
     */
    private function insert(string $table, array $row): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable($table)->insert($table, $row);
    }
}
