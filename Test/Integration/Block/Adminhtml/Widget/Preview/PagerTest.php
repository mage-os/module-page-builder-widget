<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Integration\Block\Adminhtml\Widget\Preview;

use MageOS\PageBuilderWidget\Block\Adminhtml\Widget\Preview\NewWidget;
use MageOS\PageBuilderWidget\Block\Adminhtml\Widget\Preview\ProductsList;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Test\Fixture\Product;
use Magento\Framework\App\Area;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AppArea(Area::AREA_ADMINHTML)]
class PagerTest extends TestCase
{
    /**
     * Render a link to page two with the default or explicitly supplied page parameter.
     *
     * @param string $blockClass
     * @param array $data
     * @param string $expectedParam
     * @return void
     */
    #[DataProvider('previewProvider')]
    #[DataFixture(Product::class)]
    #[DataFixture(Product::class)]
    public function testPageLinks(string $blockClass, array $data, string $expectedParam): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $layout = $objectManager->create(LayoutInterface::class);
        $block = $layout->createBlock($blockClass, '', ['data' => $data + [
            'product_collection' => $objectManager->create(Collection::class),
            'show_pager' => true,
            'products_per_page' => 1,
            'products_count' => 2,
        ]]);

        $html = $block->getPagerHtml();

        self::assertStringContainsString('pages-item-next', $html);
        self::assertStringContainsString('?' . $expectedParam . '=2', $html);
    }

    /**
     * Provide both product previews with default and explicit page parameters.
     *
     * @return array
     */
    public static function previewProvider(): array
    {
        return [
            'new products' => [NewWidget::class, [], 'p'],
            'catalog products' => [ProductsList::class, [], 'p'],
            'new products with custom name' => [NewWidget::class, ['page_var_name' => 'page_new'], 'page_new'],
            'catalog products with custom name' => [ProductsList::class, ['page_var_name' => 'page_list'], 'page_list'],
        ];
    }
}
