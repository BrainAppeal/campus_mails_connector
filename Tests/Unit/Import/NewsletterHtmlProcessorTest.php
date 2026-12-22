<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Tests\Unit\Import;

use BrainAppeal\CampusMailsConnector\Import\NewsletterHtmlProcessor;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class NewsletterHtmlProcessorTest extends UnitTestCase
{
    private const HOST = 'mails.example.org';

    private NewsletterHtmlProcessor $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new NewsletterHtmlProcessor();
    }

    #[Test]
    public function findFileUrlsReturnsDecodedUniqueUrlsOfTheHostOnly(): void
    {
        $html = '<img src="https://mails.example.org/mail/d1/a1/logo.png">'
            . '<img src="https://mails.example.org/mail/d1/a1/logo.png">'
            . '<a href="https://mails.example.org/mail/d1/a2/file.pdf?x=1&amp;y=2">PDF</a>'
            . '<a href="https://mails.example.org/newsletter/web-view/abc.html">Web</a>'
            . '<img src="https://other.example.org/mail/d1/a3/other.png">'
            . '<td style="background:url(https://mails.example.org/mail/d1/a4/bg.png)">';

        self::assertSame(
            [
                'https://mails.example.org/mail/d1/a1/logo.png',
                'https://mails.example.org/mail/d1/a2/file.pdf?x=1&y=2',
                'https://mails.example.org/mail/d1/a4/bg.png',
            ],
            $this->subject->findFileUrls($html, self::HOST)
        );
    }

    #[Test]
    public function findFileUrlsEndsAtEncodedQuotes(): void
    {
        $html = '<td style="background:url(&quot;https://mails.example.org/mail/d1/a1/one.png&quot;)">'
            . '<td style="background:url(&#039;https://mails.example.org/mail/d1/a2/two.png?x=1&amp;y=2&#039;)">'
            . '<td style="background:url(&#x27;https://mails.example.org/mail/d1/a3/three.png&#x27;)">';

        self::assertSame(
            [
                'https://mails.example.org/mail/d1/a1/one.png',
                'https://mails.example.org/mail/d1/a2/two.png?x=1&y=2',
                'https://mails.example.org/mail/d1/a3/three.png',
            ],
            $this->subject->findFileUrls($html, self::HOST)
        );
    }

    #[Test]
    public function replaceUrlsReplacesPlainAndEncodedUrls(): void
    {
        $html = '<img src="https://mails.example.org/mail/d1/a1/logo.png">'
            . '<a href="https://mails.example.org/mail/d1/a2/file.pdf?x=1&amp;y=2">PDF</a>'
            . '<img src="https://mails.example.org/mail/d1/a1/logo.png.webp">';

        $result = $this->subject->replaceUrls($html, [
            'https://mails.example.org/mail/d1/a1/logo.png' => '/fileadmin/campus_mails/k/logo.png',
            'https://mails.example.org/mail/d1/a2/file.pdf?x=1&y=2' => '/fileadmin/campus_mails/k/file.pdf',
            'https://mails.example.org/mail/d1/a1/logo.png.webp' => '/fileadmin/campus_mails/k/logo.webp',
        ]);

        self::assertSame(
            '<img src="/fileadmin/campus_mails/k/logo.png">'
            . '<a href="/fileadmin/campus_mails/k/file.pdf">PDF</a>'
            . '<img src="/fileadmin/campus_mails/k/logo.webp">',
            $result
        );
    }

    #[Test]
    public function removeWebViewLinksRemovesTheMarkedSectionAndUnwrapsOtherLinks(): void
    {
        $html = '<table><!-- Weblink --> <!-- SECTION_BEGIN:webViewLink --> <tr><td><p class="weblink">Zur '
            . '<a href="https://mails.example.org/newsletter/web-view/abc.html">Webansicht</a></p></td></tr> '
            . '<!-- SECTION_END:webViewLink --> <!-- SECTION_BEGIN:content --><tr><td>'
            . '<p>Read <a href="https://mails.example.org/newsletter/web-view/abc.html" target="_blank">online</a>.</p>'
            . '</td></tr><!--SECTION_END:content--></table>';

        self::assertSame(
            '<table><!-- Weblink -->  <tr><td><p>Read online.</p></td></tr></table>',
            $this->subject->removeWebViewLinks($html, self::HOST)
        );
    }

    #[Test]
    public function removeActiveContentRemovesScriptsEventHandlersAndJavascriptUrls(): void
    {
        $html = '<p onclick="alert(1)" class="text">Text</p>'
            . '<script>alert(2)</script>'
            . '<script src="https://evil.example.org/x.js"></script>'
            . '<a href="javascript:alert(3)">Link</a>'
            . '<img src="logo.png" onerror=alert(4)>'
            . '<p>Mention of onclick=something in the text</p>';

        self::assertSame(
            '<p class="text">Text</p>'
            . '<a href="#">Link</a>'
            . '<img src="logo.png">'
            . '<p>Mention of onclick=something in the text</p>',
            $this->subject->removeActiveContent($html)
        );
    }

    #[Test]
    public function conditionalCommentsForOutlookAreKept(): void
    {
        $html = '<!--[if mso]><table><tr><td width="600"><![endif]--><div>Content</div><!--[if mso]></td></tr></table><![endif]-->';

        self::assertSame($html, $this->subject->removeActiveContent($this->subject->removeWebViewLinks($html, self::HOST)));
    }
}
