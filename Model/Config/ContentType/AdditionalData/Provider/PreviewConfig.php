<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Model\Config\ContentType\AdditionalData\Provider;

use Magento\Framework\UrlInterface;
use Magento\PageBuilder\Model\Config\ContentType\AdditionalData\ProviderInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;

/**
 * What the stage needs to show widget previews: the preview URL and the store views a preview can be shown for.
 */
class PreviewConfig implements ProviderInterface
{
    /**
     * Constructor
     *
     * @param UrlInterface $urlBuilder
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly UrlInterface $urlBuilder,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @inheritdoc
     *
     * @return array<string, mixed>
     */
    public function getData(string $itemName): array
    {
        $stores = [];
        foreach ($this->storeManager->getWebsites() as $website) {
            if (!$website instanceof Website) {
                continue;
            }
            foreach ($website->getStores() as $store) {
                $label = $website->getName() . ' / ' . $store->getName();
                $stores[] = [
                    'value' => (int)$store->getId(),
                    'label' => $store->getIsActive() ? $label : (string)__('%1 (inactive)', $label),
                ];
            }
        }
        $default = $this->storeManager->getDefaultStoreView();

        return [$itemName => [
            'url' => $this->urlBuilder->getUrl('pagebuilderwidget/contenttype_widget/preview'),
            'stores' => $stores,
            'defaultStoreId' => $default ? (int)$default->getId() : 0,
        ]];
    }
}
