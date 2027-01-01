<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Unit\Plugin\Model\Config;

use ArrayIterator;
use DOMDocument;
use MageOS\PageBuilderWidget\Plugin\Model\Config\RemoveLegacyPreviewNodes;
use Magento\Framework\Config\Dom;
use Magento\Framework\Config\Dom\UrnResolver;
use Magento\Widget\Model\Config\Converter;
use Magento\Widget\Model\Config\FileResolver;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Upgrade guard (deprecated, to be removed with the support for 1.x widget.xml files): the old preview elements are
 * removed before Magento validates and converts the files, and each such file is logged.
 */
class RemoveLegacyPreviewNodesTest extends TestCase
{
    private const LEGACY = <<<'XML'
<?xml version="1.0"?>
<widgets xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="urn:magento:module:MageOS_PageBuilderWidget:etc/widget.xsd">
    <widget id="w" class="Vendor\Module\Block\Widget">
        <label>W</label>
        <description>W</description>
        <previewTemplates>
            <!-- comment -->
            <previewTemplate name="Vendor_Module::a.phtml"
                             xsi:type="string">Vendor_Module::preview/a.phtml</previewTemplate>
        </previewTemplates>
        <parameters>
            <parameter name="title" xsi:type="text" visible="true"><label>Title</label></parameter>
        </parameters>
        <previewBlock>Vendor\Module\Block\Preview</previewBlock>
        <previewBlockArguments>
            <argument name="viewModel" xsi:type="object">Vendor\Module\ViewModel\Preview</argument>
        </previewBlockArguments>
        <previewCss>Vendor_Module::css/preview.css</previewCss>
        <previewJs>Vendor_Module/js/preview</previewJs>
    </widget>
</widgets>
XML;

    private const CURRENT = <<<'XML'
<?xml version="1.0"?>
<widgets xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="urn:magento:module:Magento_Widget:etc/widget.xsd">
    <widget id="v" class="Vendor\Module\Block\Other">
        <label>V</label>
        <description>V, mentions previewTemplates only in text</description>
    </widget>
</widgets>
XML;

    /**
     * Plugin
     *
     * @param LoggerInterface|null $logger
     */
    private function plugin(?LoggerInterface $logger = null): RemoveLegacyPreviewNodes
    {
        return new RemoveLegacyPreviewNodes($logger ?? $this->createStub(LoggerInterface::class));
    }

    /**
     * Test old elements are removed and the rest is kept
     */
    public function testOldElementsAreRemovedAndTheRestIsKept(): void
    {
        $stripped = $this->plugin()->strip(self::LEGACY);

        $this->assertIsString($stripped);
        foreach (RemoveLegacyPreviewNodes::LEGACY_NODES as $node) {
            $this->assertStringNotContainsString('<' . $node, $stripped);
        }
        $document = new DOMDocument();
        $document->loadXML($stripped);
        $widget = (new Converter())->convert($document)['w'];
        $this->assertSame('Vendor\Module\Block\Widget', $widget['@']['type']);
        $this->assertSame(['title'], array_keys($widget['parameters']));
    }

    /**
     * Test the result is valid for Magento's own schema
     */
    public function testTheResultIsValidForMagentosOwnSchema(): void
    {
        $document = new DOMDocument();
        $document->loadXML((string)$this->plugin()->strip(self::LEGACY));
        $schema = (new UrnResolver())->getRealPath('urn:magento:module:Magento_Widget:etc/widget_file.xsd');

        $this->assertSame([], Dom::validateDomDocument($document, $schema));
    }

    /**
     * Test files without old elements are not changed
     */
    public function testFilesWithoutOldElementsAreNotChanged(): void
    {
        $this->assertNull($this->plugin()->strip(self::CURRENT));
        $this->assertNull($this->plugin()->strip('<widgets><broken'));
    }

    /**
     * Test only changed files are logged and the resolver result is kept when nothing changed
     */
    public function testOnlyChangedFilesAreLoggedAndTheResolverResultIsKeptWhenNothingChanged(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')
            ->with($this->logicalAnd(
                $this->stringContains('/old/etc/widget.xml'),
                $this->stringContains('pagebuilder_preview')
            ));
        $resolver = $this->createStub(FileResolver::class);

        $result = $this->plugin($logger)->afterGet($resolver, new ArrayIterator([
            '/old/etc/widget.xml' => self::LEGACY,
            '/new/etc/widget.xml' => self::CURRENT,
        ]));

        $this->assertIsArray($result);
        $this->assertSame(['/old/etc/widget.xml', '/new/etc/widget.xml'], array_keys($result));
        $this->assertStringNotContainsString('<previewTemplates', $result['/old/etc/widget.xml']);
        $this->assertSame(self::CURRENT, $result['/new/etc/widget.xml']);

        $unchanged = new ArrayIterator(['/new/etc/widget.xml' => self::CURRENT]);
        $this->assertSame($unchanged, $this->plugin()->afterGet($resolver, $unchanged));
    }

    /**
     * Test only children of a widget are removed
     */
    public function testOnlyChildrenOfAWidgetAreRemoved(): void
    {
        // an element with the same name elsewhere (here: block data) is not a 1.x preview element
        $xml = <<<'XML'
<widgets xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
    <widget id="w" class="A"><label>W</label><description>W</description>
        <parameters><parameter name="p" xsi:type="block" visible="false"><block class="B"><data>
            <item name="previewJs" xsi:type="string">x</item>
        </data></block></parameter></parameters>
    </widget>
</widgets>
XML;
        $this->assertNull($this->plugin()->strip($xml));
    }
}
