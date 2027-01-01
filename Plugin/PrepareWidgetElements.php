<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Plugin;

/**
 * Prepares the CMS Widget elements of Page Builder content for the storefront: CMS pages and blocks, product and
 * category attributes (descriptions).
 *
 * - Removes the `content_settings` attribute (the admin preview of 1.x).
 * - Restores the widget directive as Magento built it: the element stores the directive as the text of its div, so
 *   Page Builder HTML-encodes it once more (`&` becomes `&amp;`), and the CMS filter would pass that extra layer to the
 *   widget (`Tom &amp; Jerry` printed for "Tom & Jerry"). Any other text stays encoded: as HTML it would reach the page
 *   without the check Magento does on saved content.
 */
class PrepareWidgetElements
{
    private const WIDGET_ELEMENT_REGEX = '/(<div[^>]*data-content-type="widget"[^>]*>)([^<]*)(<\/div>)/i';

    /**
     * CMS page and block content
     *
     * @param mixed $subject
     * @param string|null $result
     * @return string|null
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    public function afterGetContent($subject, ?string $result): ?string
    {
        return $this->prepare($result);
    }

    /**
     * Product attributes, before Magento's template filter renders their directives
     *
     * @param mixed $subject Magento\Catalog\Helper\Output
     * @param mixed $product
     * @param mixed $attributeHtml
     * @param mixed $attributeName
     * @return array<mixed>
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    public function beforeProductAttribute($subject, $product, $attributeHtml, $attributeName): array
    {
        return [$product, is_string($attributeHtml) ? $this->prepare($attributeHtml) : $attributeHtml, $attributeName];
    }

    /**
     * Category attributes, before Magento's template filter renders their directives
     *
     * @param mixed $subject Magento\Catalog\Helper\Output
     * @param mixed $category
     * @param mixed $attributeHtml
     * @param mixed $attributeName
     * @return array<mixed>
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    public function beforeCategoryAttribute($subject, $category, $attributeHtml, $attributeName): array
    {
        return [$category, is_string($attributeHtml) ? $this->prepare($attributeHtml) : $attributeHtml, $attributeName];
    }

    /**
     * The content without the content_settings attributes of its widget elements
     *
     * @param string|null $content
     */
    public function prepare(?string $content): ?string
    {
        if ($content === null || $content === '' || stripos($content, 'data-content-type="widget"') === false) {
            return $content;
        }

        // a failed regular expression gives null: the content stays as it is
        $content = preg_replace_callback(
            '/<div[^>]*data-content-type="widget"[^>]*>/i',
            static fn(array $matches): string => preg_replace(
                '/\s*content_settings="[^"]*"/i',
                '',
                $matches[0]
            ) ?? $matches[0],
            $content
        ) ?? $content;

        return preg_replace_callback(
            self::WIDGET_ELEMENT_REGEX,
            fn(array $matches): string => $matches[1] . $this->decodeTextNode($matches[2]) . $matches[3],
            $content
        ) ?? $content;
    }

    /**
     * Reverses the HTML serialization of a widget directive
     *
     * `&amp;`, `&lt;`, `&gt;`, `&quot;` and `&nbsp;`, once. Any other text is returned as it is.
     *
     * @param string $text
     */
    private function decodeTextNode(string $text): string
    {
        if (!str_contains($text, '&')) {
            return $text;
        }

        $decoded = str_replace('&nbsp;', "\u{a0}", htmlspecialchars_decode($text, ENT_QUOTES | ENT_HTML5));

        return $this->isWidgetDirective($decoded) ? $decoded : $text;
    }

    /**
     * Whether the text is one widget directive and nothing else: the first `}}` ends it
     *
     * @param string $text
     */
    private function isWidgetDirective(string $text): bool
    {
        $text = trim($text);

        return preg_match('/^\{\{widget\s/', $text) === 1 && strpos($text, '}}') === strlen($text) - 2;
    }
}
