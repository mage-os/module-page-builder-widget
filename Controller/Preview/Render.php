<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Controller\Preview;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Cache\StateInterface as CacheState;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\TranslateInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\PageBuilderWidget\Model\Preview\Batch;
use MageOS\PageBuilderWidget\Model\Preview\DirectiveValidator;
use MageOS\PageBuilderWidget\Model\Preview\RequestSigner;

/**
 * Renders a batch of widget previews as a storefront page. Only accepts batches signed by the admin of this
 * installation (see the admin controller pagebuilderwidget/contenttype_widget/preview), so it is not a public widget
 * renderer.
 */
class Render implements HttpPostActionInterface, CsrfAwareActionInterface
{
    /**
     * Constructor
     *
     * @param HttpRequest $request
     * @param PageFactory $pageFactory
     * @param RawFactory $rawFactory
     * @param RequestSigner $signer
     * @param DirectiveValidator $validator
     * @param Batch $batch
     * @param StoreManagerInterface $storeManager
     * @param DesignInterface $design
     * @param ScopeConfigInterface $scopeConfig
     * @param ResolverInterface $localeResolver
     * @param TranslateInterface $translate
     * @param CacheState $cacheState
     */
    public function __construct(
        private readonly HttpRequest $request,
        private readonly PageFactory $pageFactory,
        private readonly RawFactory $rawFactory,
        private readonly RequestSigner $signer,
        private readonly DirectiveValidator $validator,
        private readonly Batch $batch,
        private readonly StoreManagerInterface $storeManager,
        private readonly DesignInterface $design,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ResolverInterface $localeResolver,
        private readonly TranslateInterface $translate,
        private readonly CacheState $cacheState
    ) {
    }

    /**
     * Renders a signed batch of widget directives as a storefront page
     */
    public function execute(): ResultInterface
    {
        try {
            $payload = $this->signer->verify(
                (string)$this->request->getContent(),
                (string)$this->request->getHeader(RequestSigner::HEADER)
            );
            $directives = $this->getDirectives($payload);
            $this->applyStoreAndTheme($payload);
        } catch (LocalizedException $e) {
            return $this->rawFactory->create()
                ->setHttpResponseCode(403)
                ->setHeader('Cache-Control', 'no-store', true)
                ->setContents($e->getMessage());
        }

        // Only for this request (not saved): blocks cache what depends on the page without having it in their cache
        // key, such as the address "Add to Cart" returns to, or the preview options. Shared with the storefront, its
        // visitors would get the preview's version.
        $this->cacheState->setEnabled(AbstractBlock::CACHE_GROUP, false);
        $this->batch->set($directives, (string)$payload['nonce']);
        $page = $this->pageFactory->create();
        $page->setHeader('Cache-Control', 'no-store, private', true);
        $page->setHeader('X-Robots-Tag', 'noindex, nofollow', true);

        return $page;
    }

    /**
     * The valid widget directives of the signed payload
     *
     * @param array<string,mixed> $payload
     * @return array<string, string>
     * @throws LocalizedException
     */
    private function getDirectives(array $payload): array
    {
        $items = $payload['items'] ?? null;
        if (!is_array($items) || $items === [] || count($items) > DirectiveValidator::MAX_ITEMS) {
            throw new LocalizedException(__('Invalid request.'));
        }
        $directives = [];
        foreach ($items as $id => $directive) {
            if (!$this->validator->isValidId((string)$id) || !$this->validator->isValid($directive)) {
                throw new LocalizedException(__('Invalid request.'));
            }
            $directives[(string)$id] = trim($directive);
        }

        return $directives;
    }

    /**
     * Apply store and theme
     *
     * The batch is sent to the store's own URL, so the store is normally already the right one; a different one
     * (store views that share a URL, an internal URL) is switched to, with its theme and language.
     *
     * @param array<string,mixed> $payload
     * @throws LocalizedException
     */
    private function applyStoreAndTheme(array $payload): void
    {
        $storeId = (int)($payload['store_id'] ?? 0);
        try {
            $store = $this->storeManager->getStore($storeId);
        } catch (\Exception $e) {
            throw new LocalizedException(__('Invalid request.'));
        }
        $switched = (int)$this->storeManager->getStore()->getId() !== (int)$store->getId();
        if ($switched) {
            $this->storeManager->setCurrentStore($store->getId());
            $this->design->setDefaultDesignTheme();
        }
        $themeId = (int)($payload['theme_id'] ?? 0);
        if ($themeId > 0) {
            try {
                $this->design->setDesignTheme($themeId);
            } catch (\LogicException $e) {
                $themeId = 0; // the theme was deleted: the store view's theme, which is still set
            }
        }
        if ($switched) {
            $this->applyLocale((int)$store->getId());
        }
    }

    /**
     * Apply the language of the store view after a switch to it
     *
     * Magento read the locale and the translations for the store the request came in with. Called after the theme is
     * set, which has translations too.
     *
     * @param int $storeId
     */
    private function applyLocale(int $storeId): void
    {
        $locale = (string)$this->scopeConfig->getValue(
            $this->localeResolver->getDefaultLocalePath(),
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        $this->localeResolver->setLocale($locale);
        $this->translate->setLocale($locale);
        $this->translate->loadData();
    }

    /**
     * No form key on this route: the requests are signed instead
     *
     * @param RequestInterface $request
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * Signed server-to-server requests carry no form key: the signature is checked instead
     *
     * @param RequestInterface $request
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }
}
