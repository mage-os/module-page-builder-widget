<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Model\Preview;

/**
 * Checks the "Storefront URL for Widget Previews" setting: an http or https URL with a host, optionally a port and a
 * path, and nothing else (no user name or password, query or fragment). The admin sends its preview requests there,
 * so any other scheme (file://, gopher://, ...) is refused.
 */
class InternalUrlValidator
{
    /**
     * Whether the URL can be used as the internal storefront URL
     *
     * @param string $url
     */
    public function isValid(string $url): bool
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction -- only splits the URL, no file access
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['scheme'], $parts['host']) || $parts['host'] === '') {
            return false;
        }

        return in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && !isset($parts['query'])
            && !isset($parts['fragment']);
    }
}
