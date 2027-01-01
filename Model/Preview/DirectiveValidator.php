<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Model\Preview;

/**
 * Previews render widget directives only: a single {{widget ...}} directive, nothing around it, so that a preview
 * request can't be used to render other directives ({{block}}, {{config}}, {{customvar}}...) or content.
 */
class DirectiveValidator
{
    public const MAX_ITEMS = 200;
    /**
     * Bytes of a directive: also url-encoded (up to three times as long) below 1 MB, the default request size limit
     * of nginx. Magento's template filter gives up at about 1 MB too (pcre.backtrack_limit): it shows the directive.
     */
    public const MAX_LENGTH = 262144;

    /**
     * Whether the value is a single widget directive
     *
     * @param mixed $directive
     */
    public function isValid(mixed $directive): bool
    {
        return is_string($directive)
            && strlen($directive) <= self::MAX_LENGTH
            // Two braces start or end a directive: none inside. Magento url-encodes values with braces, but content
            // saved otherwise can have single ones.
            && preg_match(
                '/^\{\{widget\s[^{}]*+(?:(?:\{(?!\{)|\}(?!\}))[^{}]*+)*+\}\}$/s',
                trim($directive)
            ) === 1;
    }

    /**
     * Whether the value is a valid preview id
     *
     * @param mixed $id
     */
    public function isValidId(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id) === 1;
    }
}
