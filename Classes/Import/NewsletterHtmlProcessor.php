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
    private const URL_ATTRIBUTES = ['href', 'src', 'action', 'formaction', 'xlink:href', 'data'];

    private const MAX_NESTED_SCRIPTS = 20;

    /**
     * Returns the URLs of files hosted by Campus Mails ("/mail/<draftKey>/<assetKey>/<fileName>"),
     * with HTML entities decoded
     *
     * @return list<string>
     */
    public function findFileUrls(string $html, string $host): array
    {
        // Encoded quotes end the URL as well, e.g. in style="background:url(&quot;https://...&quot;)"
        $encodedQuote = '&(?:quot|apos|\#0*3[49]|\#x0*2[27]);';
        $pattern = '#https?://' . preg_quote($host, '#') . '(?::\d+)?/mail/(?:(?!' . $encodedQuote . ')[^\s"\'<>()])+#i';
        preg_match_all($pattern, $html, $matches);
        $urls = [];
        foreach ($matches[0] as $url) {
            $urls[] = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return array_values(array_unique($urls));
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
     * Campus Mails marks it as section "webViewLink" with HTML comments; the section is removed including
     * the markers, the markers of other sections are removed as well. Remaining links to the web view
     * are replaced by their text.
     */
    public function removeWebViewLinks(string $html, string $host): string
    {
        $html = $this->replace(
            [
                '#<!--\s*SECTION_BEGIN:webViewLink\s*-->.*?<!--\s*SECTION_END:webViewLink\s*-->#s',
                '#<!--\s*SECTION_(?:BEGIN|END):[A-Za-z0-9_-]+\s*-->#',
            ],
            '',
            $html
        );
        return $this->replace(
            '#<a\b[^>]*\bhref\s*=\s*["\']https?://' . preg_quote($host, '#') . '(?::\d+)?/newsletter/web-view/[^"\']*["\'][^>]*>(.*?)</a\s*>#is',
            '$1',
            $html
        );
    }

    /**
     * Removes scripts, event handler attributes, "srcdoc" and "javascript:" URLs.
     * Only an additional safeguard: the website must still render the HTML isolated (sandboxed iframe).
     */
    public function removeActiveContent(string $html): string
    {
        $rounds = 0;
        do {
            // Removing a script may join the parts of another one, e.g. "<scr<script>ipt>"
            if (++$rounds > self::MAX_NESTED_SCRIPTS) {
                throw new \RuntimeException('Processing the newsletter HTML failed: too many nested scripts.', 1798370406);
            }
            $previousHtml = $html;
            $html = $this->replace(['#<script\b[^>]*>.*?</script\b[^>]*>#is', '#</?script\b[^>]*>#i'], '', $html);
        } while ($html !== $previousHtml);
        // ">" may be part of a quoted attribute value
        return $this->replaceCallback(
            '#(<[a-z][^\s/>]*+)((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>)#i',
            fn(array $tag): string => $tag[1] . $this->replaceCallback(
                '#[\s/]*+([^\s/>=]++)(\s*+=\s*+)?+(?(2)("[^"]*+"|\'[^\']*+\'|[^\s>]*+))#',
                fn(array $attribute): string => $this->filterAttribute($attribute),
                $tag[2]
            ),
            $html
        );
    }

    /**
     * @param array<int, string> $attribute 0: attribute with leading separators, 1: name, 2: equals sign, 3: value with quotes
     */
    private function filterAttribute(array $attribute): string
    {
        $name = strtolower($attribute[1]);
        if (preg_match('#^on[a-z]#', $name) || $name === 'srcdoc') {
            return '';
        }
        if (isset($attribute[3]) && in_array($name, self::URL_ATTRIBUTES, true)) {
            // Browsers decode entities, also without semicolon, and ignore white space and control characters
            $url = (string)preg_replace('/&#(x[0-9a-f]+|\d+);?/i', '&#$1;', trim($attribute[3], '"\''));
            $url = (string)preg_replace('/[\x00-\x20]+/', '', html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (preg_match('#^(?:javascript:|vbscript:|data:(?:text/html|application/xhtml))#i', $url)) {
                return substr($attribute[0], 0, -strlen($attribute[3])) . '"#"';
            }
        }
        return $attribute[0];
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
