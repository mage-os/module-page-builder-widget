<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Model\Preview;

use GuzzleHttp\ClientFactory;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\Store;
use Psr\Log\LoggerInterface;

/**
 * Sends a preview batch from the admin to the storefront of a store view (signed, see RequestSigner) and returns the
 * rendered previews. The storefront renders them as a genuine storefront request: its URLs, its configuration and
 * its caches.
 *
 * The error messages are shown in the stage and don't name the URL, which can be an internal one: the log has it.
 */
class StorefrontClient
{
    public const PATH = 'pagebuilderwidget/preview/render';
    public const XML_PATH_INTERNAL_URL = 'cms/pagebuilder_widget/preview_internal_url';
    public const XML_PATH_TIMEOUT = 'cms/pagebuilder_widget/preview_timeout';

    /**
     * Answers of a storefront whose rendering failed (not 503: maintenance mode)
     */
    private const RENDERING_FAILED = [500, 502, 504];

    /**
     * Constructor
     *
     * @param ClientFactory $clientFactory
     * @param RequestSigner $signer
     * @param ResponseParser $parser
     * @param ScopeConfigInterface $scopeConfig
     * @param LoggerInterface $logger
     * @param InternalUrlValidator $internalUrlValidator
     */
    public function __construct(
        private readonly ClientFactory $clientFactory,
        private readonly RequestSigner $signer,
        private readonly ResponseParser $parser,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly LoggerInterface $logger,
        private readonly InternalUrlValidator $internalUrlValidator
    ) {
    }

    /**
     * Renders the directives on the storefront of the store and theme
     *
     * @param StoreInterface $store
     * @param int $themeId
     * @param array<string,string> $directives widget directives by preview id
     * @return array{head: string, body_class: string, base_url: string, items: array<string, mixed>}
     * @throws BatchFailedException when one of the widgets may be the reason
     * @throws LocalizedException when the storefront can't be reached or answers with something else
     */
    public function render(StoreInterface $store, int $themeId, array $directives): array
    {
        /** @var Store $store */
        $baseUrl = (string)$store->getBaseUrl(UrlInterface::URL_TYPE_LINK, true);
        [$url, $headers] = $this->getTarget($baseUrl . self::PATH);
        $body = $this->signer->createBody([
            'store_id' => (int)$store->getId(),
            'theme_id' => $themeId,
            'items' => $directives,
        ]);
        $marker = (string)json_decode($body, true)['nonce'];
        $headers[RequestSigner::HEADER] = $this->signer->sign($body);
        $headers['Content-Type'] = 'application/json';

        try {
            $response = $this->clientFactory->create()->request('POST', $url, [
                'headers' => $headers,
                'body' => $body,
                'timeout' => max(1, (int)$this->scopeConfig->getValue(self::XML_PATH_TIMEOUT) ?: 30),
                'connect_timeout' => 5,
                'allow_redirects' => false,
                'http_errors' => false,
            ]);
        } catch (\Throwable $e) {
            $this->logger->warning(
                'MageOS_PageBuilderWidget: preview request to ' . $url . ' failed: ' . $e->getMessage()
                . $this->describe($directives)
            );
            if ($this->wasSent($e)) {
                throw new BatchFailedException(__('The storefront gave no answer in time.'));
            }
            throw new LocalizedException(__('The storefront could not be reached.'));
        }
        if ($response->getStatusCode() !== 200) {
            $this->logger->warning(
                'MageOS_PageBuilderWidget: preview request to ' . $url . ' answered HTTP ' . $response->getStatusCode()
                . $this->describe($directives)
            );
            $message = __('The storefront answered with HTTP %1.', $response->getStatusCode());
            throw in_array($response->getStatusCode(), self::RENDERING_FAILED, true)
                ? new BatchFailedException($message)
                : new LocalizedException($message);
        }
        try {
            return $this->parser->parse((string)$response->getBody(), $marker) + ['base_url' => $baseUrl];
        } catch (LocalizedException $e) {
            $this->logger->warning(
                'MageOS_PageBuilderWidget: preview request to ' . $url . ' returned no previews'
                . $this->describe($directives)
            );
            throw new BatchFailedException(__('The storefront did not return the previews.'), $e);
        }
    }

    /**
     * Whether the storefront got the request before it failed (too slow, connection closed)
     *
     * @param \Throwable $error
     */
    private function wasSent(\Throwable $error): bool
    {
        return ($error instanceof ConnectException || $error instanceof RequestException)
            && (float)($error->getHandlerContext()['pretransfer_time'] ?? 0) > 0;
    }

    /**
     * The widgets of a failed request for the log: the directive when it is only one
     *
     * @param array<string,string> $directives
     */
    private function describe(array $directives): string
    {
        return count($directives) === 1
            ? ' - widget: ' . reset($directives)
            : ' - ' . count($directives) . ' widgets';
    }

    /**
     * Get target
     *
     * The storefront URL, or the same path on the internal URL configured for servers that can't call their own
     * public URL (the request then carries the public host and scheme as headers).
     *
     * @param string $url
     * @return array{0: string, 1: array<string, string>}
     */
    private function getTarget(string $url): array
    {
        $internal = trim((string)$this->scopeConfig->getValue(self::XML_PATH_INTERNAL_URL));
        if ($internal === '') {
            return [$url, []];
        }
        if (!$this->internalUrlValidator->isValid(rtrim($internal, '/'))) {
            // set outside the admin (env.php, config.php), where the backend model doesn't check it
            $this->logger->warning(
                'MageOS_PageBuilderWidget: ' . self::XML_PATH_INTERNAL_URL . ' is not an http(s) URL, ignored'
            );

            return [$url, []];
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction -- splits the store's own URL, no file access
        $public = parse_url($url);
        $host = (string)($public['host'] ?? '') . (isset($public['port']) ? ':' . $public['port'] : '');
        $path = (string)($public['path'] ?? '/') . (isset($public['query']) ? '?' . $public['query'] : '');

        return [
            rtrim($internal, '/') . $path,
            ['Host' => $host, 'X-Forwarded-Proto' => (string)($public['scheme'] ?? 'https')],
        ];
    }
}
