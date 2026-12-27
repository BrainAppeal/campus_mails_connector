<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Tests\Unit\Import;

use BrainAppeal\CampusMailsConnector\Import\NewsletterHtmlProcessor;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * @return array<string, array{string, string}>
     */
    public static function activeContentDataProvider(): array
    {
        return [
            'slash instead of space' => ['<svg/onload="alert(1)"></svg>', '<svg></svg>'],
            'no space after a value' => ['<img src="x"onerror=alert(1)>', '<img src="x">'],
            'tag end in a value' => ['<img alt=">" onerror="alert(1)">', '<img alt=">">'],
            'script in a script' => ['<scr<script></script>ipt>alert(1)</script><p>Text</p>', 'alert(1)<p>Text</p>'],
            'end tag with attribute' => ['<p>a</p><script>alert(1)</script foo="b"><p>c</p>', '<p>a</p><p>c</p>'],
            'document in an attribute' => ['<iframe srcdoc="<b>x</b>" width="1"></iframe>', '<iframe width="1"></iframe>'],
            'encoded URL' => ['<a href="&#106ava&#x73;cript:alert(1)">x</a>', '<a href="#">x</a>'],
            'URL with white space' => ['<a href=" java&Tab;script&colon;alert(1)">x</a>', '<a href="#">x</a>'],
            'URL without quotes' => ['<a class=b href=javascript:alert(1)>x</a>', '<a class=b href="#">x</a>'],
            'URL with an HTML document' => ['<a href="data:text/html,x">x</a>', '<a href="#">x</a>'],
        ];
    }

    #[Test]
    #[DataProvider('activeContentDataProvider')]
    public function removeActiveContentHandlesUnusualNotations(string $html, string $expected): void
    {
        self::assertSame($expected, $this->subject->removeActiveContent($html));
    }

    #[Test]
    public function removeActiveContentDoesNotChangeOtherMarkup(): void
    {
        $html = '<!DOCTYPE html><html lang="de"><head><style>td > a { color: red }</style></head>'
            . "<body bgcolor=#ffffff style='margin:0'>\n<table width=\"100%\"\n  border=0><tr><td background=\"https://www.example.org/a.png?x=1&amp;y=2\">"
            . '<a href="https://www.example.org/?online=1&amp;q=javascript:x" title="Set onclick=no">It\'s < 5 &amp; > 3</a><br/><br />'
            . '<img src="data:image/png;base64,AAAA" alt=""/><input disabled></td></tr></table></body></html>';

        self::assertSame($html, $this->subject->removeActiveContent($html));
    }
}
