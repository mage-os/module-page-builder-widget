<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\ViewModel\Adminhtml\Widget\Preview;

use Magento\Catalog\Block\Product\Context;
use Magento\Catalog\Helper\Output;
use Magento\Catalog\Model\Product;
use Magento\Framework\Data\Helper\PostHelper;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Prepare product attributes and actions for Page Builder widget previews.
 */
class ProductData implements ArgumentInterface
{
    /**
     * @param Context $context
     * @param Output $output
     * @param PostHelper $postHelper
     * @param Json $json
     */
    public function __construct(
        private readonly Context $context,
        private readonly Output $output,
        private readonly PostHelper $postHelper,
        private readonly Json $json
    ) {
    }

    /**
     * Format the product name using the catalog attribute settings.
     *
     * @param Product $product
     * @return string
     */
    public function getNameHtml(Product $product): string
    {
        return (string)$this->output->productAttribute($product, $product->getName(), 'name');
    }

    /**
     * Format the short description with the same filters as the storefront.
     *
     * @param Product $product
     * @return string
     */
    public function getShortDescriptionHtml(Product $product): string
    {
        return (string)$this->output->productAttribute($product, $product->getShortDescription(), 'short_description');
    }

    /**
     * Check whether the wish list action is enabled.
     *
     * @return bool
     */
    public function isWishlistAllowed(): bool
    {
        return (bool)$this->context->getWishlistHelper()->isAllow();
    }

    /**
     * Get the post data for the comparison list.
     *
     * @param Product $product
     * @return string
     */
    public function getComparePostData(Product $product): string
    {
        return $this->context->getCompareProduct()->getPostDataParams($product);
    }

    /**
     * Get the post data for adding a product directly from a list.
     *
     * @param Product $product
     * @param string $url
     * @return string
     */
    public function getCartPostData(Product $product, string $url): string
    {
        return $this->postHelper->getPostData($url, ['product' => (int)$product->getId()]);
    }

    /**
     * Configure the redirect for products that require option selection.
     *
     * @param string $url
     * @return string
     */
    public function getRedirectConfig(string $url): string
    {
        return $this->json->serialize(['redirectUrl' => ['url' => $url]]);
    }
}
