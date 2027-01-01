<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Integration\Model;

use MageOS\PageBuilderWidget\Model\Config\ContentType\AdditionalData\Provider\PreviewConfig;
use Magento\Store\Test\Fixture\Store as StoreFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * The store views of the "Preview widgets as" selector
 *
 * @magentoAppArea adminhtml
 */
class PreviewConfigTest extends TestCase
{
    /**
     * Test an inactive store view is marked
     *
     * No transaction: a new store view may need new sequence tables. The fixture removes what it creates.
     */
    #[
        DbIsolation(false),
        DataFixture(StoreFixture::class, ['code' => 'pbw_inactive', 'name' => 'Not Open Yet', 'is_active' => 0])
    ]
    public function testAnInactiveStoreViewIsMarked(): void
    {
        $data = Bootstrap::getObjectManager()->create(PreviewConfig::class)->getData('config');
        $labels = array_column($data['config']['stores'], 'label', 'value');

        $this->assertContains('Main Website / Not Open Yet (inactive)', $labels);
        $this->assertSame('Main Website / Default Store View', $labels[1]);
    }
}
