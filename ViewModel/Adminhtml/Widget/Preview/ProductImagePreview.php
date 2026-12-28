<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\ViewModel\Adminhtml\Widget\Preview;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Helper\Image as ImageHelper;

class ProductImagePreview
{
    /**
     * @param ImageHelper $imageHelper
     */
    public function __construct(
        protected ImageHelper $imageHelper
    ) {
    }

    /**
     * Get the admin preview thumbnail URL.
     *
     * @param Product $product
     * @return string
     */
    public function getProductImage(Product $product): string
    {
        return $this->imageHelper->init($product, 'product_listing_thumbnail_preview')->getUrl();
    }
}
