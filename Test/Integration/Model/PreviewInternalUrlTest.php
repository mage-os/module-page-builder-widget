<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Integration\Model;

use MageOS\PageBuilderWidget\Model\Config\Backend\PreviewInternalUrl;
use MageOS\PageBuilderWidget\Model\Preview\StorefrontClient;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * The "Storefront URL for Widget Previews" setting as the admin saves it.
 *
 * @magentoAppArea adminhtml
 * @magentoDbIsolation enabled
 */
class PreviewInternalUrlTest extends TestCase
{
    /**
     * Test an http URL is saved without its trailing slash
     */
    public function testAnHttpUrlIsSaved(): void
    {
        $this->save(' http://web:8080/ ');

        $saved = Bootstrap::getObjectManager()->create(PreviewInternalUrl::class)
            ->load(StorefrontClient::XML_PATH_INTERNAL_URL, 'path');
        $this->assertSame('http://web:8080', $saved->getValue());
    }

    /**
     * Test other schemes are refused
     */
    public function testOtherSchemesAreRefused(): void
    {
        $this->expectException(LocalizedException::class);

        $this->save('file:///etc/passwd');
    }

    /**
     * Test the setting can be emptied
     */
    public function testTheSettingCanBeEmptied(): void
    {
        $this->save('');

        $this->assertSame(
            '',
            (string)Bootstrap::getObjectManager()->get(ScopeConfigInterface::class)
                ->getValue(StorefrontClient::XML_PATH_INTERNAL_URL)
        );
    }

    /**
     * Saves the setting through its backend model
     *
     * @param string $value
     */
    private function save(string $value): void
    {
        Bootstrap::getObjectManager()->create(PreviewInternalUrl::class)
            ->setPath(StorefrontClient::XML_PATH_INTERNAL_URL)
            ->setScope(ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
            ->setScopeId(0)
            ->setValue($value)
            ->save();
    }
}
