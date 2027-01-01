<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Plugin;

use Magento\Framework\Escaper;
use MageOS\PageBuilderWidget\Model\Preview\PreviewOptions;
use Magento\Widget\Model\Widget;

/**
 * Url-encodes the widget parameter values that Magento's directive parser would change.
 *
 * The parser url-decodes the parameters of a `{{widget}}` directive before it reads them. Magento url-encodes a value
 * only when it contains `{` or `}`, and without HTML-escaping it first, so:
 * - a `%` sequence in any other value is decoded (`100%25` becomes `100%`, a link loses its `%20`);
 * - a `"` in a value with braces ends the value once decoded, and the rest of the directive is lost;
 * - a value that starts with `$` is read as a template variable (`$100 off` becomes empty);
 * - a `\` before the closing quote takes the quote into the value, and `\\` becomes `\`;
 * - a plugin that replaces getWidgetDeclaration() may change values with a line break (Hyvä Widgets: `"` becomes `'`,
 *   braces are not encoded and `}}` ends the directive).
 *
 * Such values are HTML-escaped the way Magento escapes every other value, then url-encoded. The parser looks at `$` and
 * `\` after decoding: a `$` at the start is written as the entity `&#36;` and each `\` twice.
 * Magento leaves the encoded value as it is, and the widget receives what it receives for any other value. Used by
 * "Insert Widget" in the editors and by the CMS Widget element.
 *
 * The hidden "pagebuilder_preview" parameter (the widget's stage preview options) is never written to a directive.
 */
class EncodeWidgetDirectiveValues
{
    /**
     * Constructor
     *
     * @param Escaper $escaper
     */
    public function __construct(
        protected Escaper $escaper
    ) {
    }

    /**
     * Encodes the values the directive parser would change
     *
     * @param Widget $subject
     * @param mixed $type
     * @param mixed $params
     * @param mixed $asIs
     * @return array{0: mixed, 1: array<string|int, mixed>, 2: mixed}
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    public function beforeGetWidgetDeclaration(Widget $subject, $type, $params = [], $asIs = true): array
    {
        if (is_array($params)) {
            unset($params[PreviewOptions::PARAMETER]);
            $params = $this->encode($params);
        }

        return [$type, $params, $asIs];
    }

    /**
     * The parameters with the values the directive parser would change encoded
     *
     * @param array<string|int,mixed> $params
     * @return array<string|int, mixed>
     */
    public function encode(array $params): array
    {
        foreach ($params as $name => $value) {
            if ($name === 'conditions' || !is_string($value) || !$this->isChangedByParser($value)) {
                continue;
            }
            // as Magento escapes the other values (no double encoding of existing entities)
            $escaped = str_replace('\\', '\\\\', $this->escaper->escapeHtmlAttr($value, false));
            if (str_starts_with($escaped, '$')) {
                $escaped = '&#36;' . substr($escaped, 1);
            }
            $params[$name] = rawurlencode($escaped);
        }

        return $params;
    }

    /**
     * Whether the directive parser would change the value
     *
     * @param string $value
     */
    private function isChangedByParser(string $value): bool
    {
        return str_starts_with($value, '$') || strpbrk($value, "{}%\\\r\n") !== false;
    }
}
