<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Import;

/**
 * Prepares the newsletter HTML from Campus Mails for the archive.
 *
 * Works on the HTML source with regular expressions instead of a DOM parser, because the HTML of e-mails
 * (conditional comments for Outlook, table layouts) does not survive a round trip through DOMDocument.
 */
class NewsletterHtmlProcessor
{
    /**
     * Returns the URLs of files hosted by Campus Mails ("/mail/<draftKey>/<assetKey>/<fileName>"),
     * with HTML entities decoded
     *
     * @return list<string>
     */
    public function findFileUrls(string $html, string $host): array
    {
        $pattern = '#https?://' . preg_quote($host, '#') . '(?::\d+)?/mail/[^\s"\'<>()]+#i';
        preg_match_all($pattern, $html, $matches);
        $urls = [];
        foreach ($matches[0] as $url) {
            $urls[] = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return array_values(array_unique($urls));
    }

    /**
     * Returns the asset key of a Campus Mails file URL. Resized variants of an image share the key of the original.
     */
    public function getAssetKeyFromUrl(string $url): ?string
    {
        $path = (string)parse_url($url, PHP_URL_PATH);
        $segments = explode('/', trim($path, '/'));
        if (count($segments) < 4 || $segments[0] !== 'mail' || $segments[2] === '') {
            return null;
        }
        return $segments[2];
    }

    /**
     * Replaces URLs as they are and in their HTML-encoded form ("&" as "&amp;")
     *
     * @param array<string, string> $replacements original URL => new URL
     */
    public function replaceUrls(string $html, array $replacements): string
    {
        $pairs = [];
        foreach ($replacements as $from => $to) {
            $from = (string)$from;
            if ($from === '') {
                continue;
            }
            $pairs[$from] = $to;
            $encodedFrom = htmlspecialchars($from, ENT_QUOTES | ENT_HTML5, 'UTF-8', false);
            if ($encodedFrom !== $from) {
                $pairs[$encodedFrom] = htmlspecialchars($to, ENT_QUOTES | ENT_HTML5, 'UTF-8', false);
            }
        }
        // strtr() replaces the longest matches first and does not replace inside replaced text
        return $pairs === [] ? $html : strtr($html, $pairs);
    }

    /**
     * Removes the link to the web view in Campus Mails, which expires and is pointless in the archive.
     * The paragraph "weblink" of the Campus Mails templates is removed completely; other links to
     * the web view are replaced by their text.
     */
    public function removeWebViewLinks(string $html, string $host): string
    {
        $webViewPattern = '#https?://' . preg_quote($host, '#') . '(?::\d+)?/newsletter/web-view/#i';
        $html = $this->replaceCallback(
            '#<p\b[^>]*\bclass\s*=\s*["\'][^"\']*\bweblink\b[^"\']*["\'][^>]*>.*?</p\s*>#is',
            static fn(array $match): string => preg_match($webViewPattern, $match[0]) ? '' : $match[0],
            $html
        );
        return $this->replace(
            '#<a\b[^>]*\bhref\s*=\s*["\']https?://' . preg_quote($host, '#') . '(?::\d+)?/newsletter/web-view/[^"\']*["\'][^>]*>(.*?)</a\s*>#is',
            '$1',
            $html
        );
    }

    /**
     * Removes scripts, event handler attributes and "javascript:" URLs.
     * Only an additional safeguard: the website must still render the HTML isolated (sandboxed iframe).
     */
    public function removeActiveContent(string $html): string
    {
        $html = $this->replace('#<script\b[^>]*>.*?</script\s*>#is', '', $html);
        $html = $this->replace('#<script\b[^>]*>#i', '', $html);
        return $this->replaceCallback(
            '#<[a-z][a-z0-9-]*\b[^>]*>#i',
            fn(array $match): string => $this->replace(
                [
                    '#\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)#i',
                    '#(\s(?:href|src|action|formaction|xlink:href)\s*=\s*["\']?)\s*javascript:[^"\'\s>]*#i',
                ],
                ['', '$1#'],
                $match[0]
            ),
            $html
        );
    }

    /**
     * @param string|list<string> $pattern
     * @param string|list<string> $replacement
     */
    private function replace(string|array $pattern, string|array $replacement, string $subject): string
    {
        $result = preg_replace($pattern, $replacement, $subject);
        if ($result === null) {
            throw new \RuntimeException('Processing the newsletter HTML failed: ' . preg_last_error_msg(), 1762862601);
        }
        return $result;
    }

    private function replaceCallback(string $pattern, callable $callback, string $subject): string
    {
        $result = preg_replace_callback($pattern, $callback, $subject);
        if ($result === null) {
            throw new \RuntimeException('Processing the newsletter HTML failed: ' . preg_last_error_msg(), 1762862602);
        }
        return $result;
    }
}
