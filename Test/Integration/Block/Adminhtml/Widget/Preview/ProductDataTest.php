<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Integration\Block\Adminhtml\Widget\Preview;

use MageOS\PageBuilderWidget\Block\Adminhtml\Widget\Preview\NewWidget;
use MageOS\PageBuilderWidget\Block\Adminhtml\Widget\Preview\ProductsList;
use MageOS\PageBuilderWidget\ViewModel\Adminhtml\Widget\Preview\ProductImagePreview;
use Magento\Catalog\Test\Fixture\Product;
use Magento\CatalogWidget\Model\Rule\Condition\Combine;
use Magento\Framework\App\Area;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AppArea(Area::AREA_ADMINHTML)]
class ProductDataTest extends TestCase
{
    private const TEMPLATE_PATH = 'MageOS_PageBuilderWidget::widget-preview/product/widget/';

    /**
     * Render the preview for a widget.xml that passes only the documented viewModel argument.
     *
     * The preview reads the price and category indexes, which are only updated once the product is committed.
     *
     * @param string $blockClass
     * @param string $template
     * @return void
     */
    #[DbIsolation(false)]
    #[DataProvider('templateProvider')]
    #[DataFixture(Product::class, ['name' => 'Preview product'])]
    public function testRendersWithoutProductDataArgument(string $blockClass, string $template): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $block = $objectManager->create(LayoutInterface::class)->createBlock($blockClass, '', ['data' => [
            'viewModel' => $objectManager->get(ProductImagePreview::class),
            'conditions' => ['1' => ['type' => Combine::class, 'aggregator' => 'all', 'value' => '1']],
            'products_count' => 1,
        ]]);
        $block->setTemplate(self::TEMPLATE_PATH . $template);

        self::assertStringContainsString('Preview product', $block->toHtml());
    }

    /**
     * Provide the preview templates that read product data from the block.
     *
     * @return array
     */
    public static function templateProvider(): array
    {
        return [
            'new products grid' => [NewWidget::class, 'new/content/new_grid.phtml'],
            'new products list' => [NewWidget::class, 'new/content/new_list.phtml'],
            'new products sidebar' => [NewWidget::class, 'new/column/new_default_list.phtml'],
            'new products names' => [NewWidget::class, 'new/column/new_names_list.phtml'],
            'catalog products grid' => [ProductsList::class, 'content/grid.phtml'],
        ];
    }
}
