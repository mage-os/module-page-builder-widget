<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Controller\Adminhtml\ContentType\Widget;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\PageBuilderWidget\Model\Preview\BatchFailedException;
use MageOS\PageBuilderWidget\Model\Preview\CustomTheme;
use MageOS\PageBuilderWidget\Model\Preview\DirectiveValidator;
use MageOS\PageBuilderWidget\Model\Preview\StorefrontClient;

/**
 * Previews of all CMS Widget elements of a Page Builder stage, in one request: sent to the storefront of the chosen
 * store view, which renders them with its theme.
 */
class Preview extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Widget::widget_instance';

    /**
     * Constructor
     *
     * @param Context $context
     * @param JsonFactory $jsonFactory
     * @param StorefrontClient $client
     * @param DirectiveValidator $validator
     * @param StoreManagerInterface $storeManager
     * @param CustomTheme $customTheme
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly StorefrontClient $client,
        private readonly DirectiveValidator $validator,
        private readonly StoreManagerInterface $storeManager,
        private readonly CustomTheme $customTheme
    ) {
        parent::__construct($context);
    }

    /**
     * The storefront previews of the posted widget directives, as JSON
     */
    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $items = $this->getRequest()->getParam('items');
        if (!is_array($items) || $items === [] || count($items) > DirectiveValidator::MAX_ITEMS) {
            return $result->setData(['error' => (string)__('Nothing to preview.')]);
        }
        $directives = [];
        $invalid = [];
        foreach ($items as $id => $directive) {
            if (!$this->validator->isValidId((string)$id)) {
                continue;
            }
            if ($this->validator->isValid($directive)) {
                $directives[(string)$id] = trim($directive);
            } else {
                $invalid[(string)$id] = [
                    'html' => '',
                    'css' => [],
                    'js' => [],
                    'error' => true,
                    'message' => (string)__('This widget is too long to preview, or its code is not valid.'),
                ];
            }
        }
        if ($directives === []) {
            return $result->setData(['items' => $invalid]);
        }

        try {
            $store = $this->getStore((int)$this->getRequest()->getParam('store_id'));
            // nothing is written to the session from here on: other requests of the admin don't wait for this one
            $this->_getSession()->writeClose();
            $preview = $this->client->render($store, $this->getThemeId($store), $directives);
        } catch (BatchFailedException $e) {
            // the stage asks again for parts of the batch, to find the widget that fails
            return $result->setData(['error' => $e->getMessage(), 'retry' => true]);
        } catch (LocalizedException $e) {
            return $result->setData(['error' => $e->getMessage()]);
        }
        $preview['items'] = array_intersect_key($preview['items'], $directives) + $invalid;
        $preview['store_id'] = (int)$store->getId();

        return $result->setData($preview);
    }

    /**
     * The custom theme of the page, product or category being edited, 0 when it has none or not today
     *
     * @param StoreInterface $store
     */
    private function getThemeId(StoreInterface $store): int
    {
        $from = $this->getRequest()->getParam('theme_from');
        $to = $this->getRequest()->getParam('theme_to');

        return $this->customTheme->getActiveId(
            $store,
            (int)$this->getRequest()->getParam('theme_id'),
            is_string($from) ? $from : '',
            is_string($to) ? $to : ''
        );
    }

    /**
     * The chosen store view, the default store view for "All Store Views" or a store view that doesn't exist
     *
     * @param int $storeId
     */
    private function getStore(int $storeId): StoreInterface
    {
        if ($storeId > 0) {
            try {
                return $this->storeManager->getStore($storeId);
            } catch (\Exception $e) {
                $store = null; // the store view doesn't exist: the default store view below
            }
        }
        $store = $this->storeManager->getDefaultStoreView();
        if ($store === null) {
            throw new LocalizedException(__('There is no store view to preview the widgets with.'));
        }

        return $store;
    }
}
