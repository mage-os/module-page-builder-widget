<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Model\Preview;

use Magento\Framework\Exception\LocalizedException;

/**
 * Reads the storefront's preview page: the theme's styles from its head, its body classes and the rendered widgets.
 */
class ResponseParser
{
    /**
     * The styles, body classes and previews of a rendered page
     *
     * @param string $html
     * @param string $marker
     * @return array{head: string, body_class: string, items: array<string, mixed>}
     * @throws LocalizedException when the page is not a preview page of this batch
     */
    public function parse(string $html, string $marker): array
    {
        // no regular expression: previews longer than pcre.backtrack_limit (1 MB by default) would not be found
        $openTag = '<script type="application/json" id="mageos-pbw-preview-' . $marker . '">';
        $start = strpos($html, $openTag);
        $end = $start === false ? false : strpos($html, '</script>', $start);
        if ($start === false || $end === false) {
            throw new LocalizedException(__('The storefront did not return the previews.'));
        }
        $start += strlen($openTag);
        $items = json_decode(substr($html, $start, $end - $start), true);
        if (!is_array($items)) {
            throw new LocalizedException(__('The storefront did not return the previews.'));
        }

        return [
            'head' => $this->getHeadStyles($html),
            'body_class' => $this->getBodyClass($html),
            'items' => $items,
        ];
    }

    /**
     * The style sheets, style elements and font/style preloads of the page head, without scripts or anything else.
     *
     * @param string $html
     */
    public function getHeadStyles(string $html): string
    {
        if (!preg_match('#<head\b[^>]*>(.*?)</head>#is', $html, $matches)) {
            return '';
        }
        // no scripts, also no "<link" written inside a script
        $head = (string)preg_replace('#<script\b[^>]*>.*?</script>#is', '', $matches[1]);
        preg_match_all('#<link\b[^>]*>|<style\b[^>]*>.*?</style>#is', $head, $elements);
        $styles = [];
        foreach ($elements[0] as $element) {
            if (stripos($element, '<style') === 0) {
                $styles[] = $element;
            } elseif ($this->isStyleLink($element)) {
                $styles[] = $this->applyLoadHandler($element);
            }
        }

        return implode("\n", $styles);
    }

    /**
     * The link as it is once it has loaded, without event handlers
     *
     * Style sheets loaded asynchronously get their final media or rel in "onload", which previews don't run: Magento's
     * "Use CSS critical path" (`media="print" onload="this.media='all'"`), preloads (`onload="this.rel='stylesheet'"`).
     *
     * @param string $link
     */
    private function applyLoadHandler(string $link): string
    {
        if (preg_match('#\sonload\s*=\s*(["\'])(.*?)\1#is', $link, $onload)) {
            // phpcs:ignore Magento2.Functions.DiscouragedFunction -- the attribute value as the browser reads it
            $script = html_entity_decode($onload[2], ENT_QUOTES | ENT_HTML5);
            foreach (['media', 'rel'] as $name) {
                if (preg_match('#\bthis\.' . $name . '\s*=\s*(["\'])(.*?)\1#', $script, $value)) {
                    $attribute = ' ' . $name . '="' . str_replace(['&', '"'], ['&amp;', '&quot;'], $value[2]) . '"';
                    $link = (string)preg_replace_callback(
                        '#\s' . $name . '\s*=\s*(["\']).*?\1#is',
                        static fn(): string => $attribute,
                        $link
                    );
                }
            }
        }

        return (string)preg_replace('#\son\w+\s*=\s*("[^"]*"|\'[^\']*\')#i', '', $link);
    }

    /**
     * The class attribute of the page's body
     *
     * @param string $html
     */
    public function getBodyClass(string $html): string
    {
        if (!preg_match('#<body\b[^>]*?\bclass\s*=\s*(["\'])(.*?)\1#is', $html, $matches)) {
            return '';
        }

        // phpcs:ignore Magento2.Functions.DiscouragedFunction -- the attribute value as the browser reads it
        return trim(html_entity_decode($matches[2], ENT_QUOTES | ENT_HTML5));
    }

    /**
     * Whether a link tag loads a stylesheet
     *
     * @param string $link
     */
    private function isStyleLink(string $link): bool
    {
        if (!preg_match('#\brel\s*=\s*(["\'])(.*?)\1#i', $link, $rel)) {
            return false;
        }
        $rel = strtolower(trim($rel[2]));
        if ($rel === 'stylesheet' || $rel === 'preconnect') {
            return true;
        }
        if ($rel === 'preload') {
            return (bool)preg_match('#\bas\s*=\s*(["\'])(style|font)\1#i', $link);
        }

        return false;
    }
}
