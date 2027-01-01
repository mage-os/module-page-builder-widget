<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Unit\Model\Preview;

use DOMDocument;
use MageOS\PageBuilderWidget\Model\Preview\PreviewOptions;
use Magento\Framework\Config\Dom;
use Magento\Framework\Config\Dom\UrnResolver;
use Magento\Framework\DataObject;
use Magento\Widget\Model\Config\Converter;
use PHPUnit\Framework\TestCase;

/**
 * The preview options are declared with Magento's own widget schema and read by Magento's own config converter.
 */
class PreviewOptionsTest extends TestCase
{
    private const FULL = <<<'XML'
<widgets xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
    <widget id="w" class="Vendor\Module\Block\Widget">
        <label>W</label>
        <description>W</description>
        <parameters>
            <parameter name="template" xsi:type="select" visible="false">
                <options>
                    <option name="default" value="Vendor_Module::widget/a.phtml" selected="true">
                        <label>A</label>
                    </option>
                </options>
            </parameter>
            <parameter name="pagebuilder_preview" xsi:type="block" visible="false">
                <block class="MageOS\PageBuilderWidget\Block\Adminhtml\Widget\PreviewOptions">
                    <data>
                        <item name="templates" xsi:type="array">
                            <item name="Vendor_Module::widget/a.phtml"
                                  xsi:type="string">Vendor_Module::widget/a-preview.phtml</item>
                            <item name="widget/b.phtml" xsi:type="string">Vendor_Module::widget/b-preview.phtml</item>
                        </item>
                        <item name="block" xsi:type="string">Vendor\Module\Block\Preview</item>
                        <item name="arguments" xsi:type="array">
                            <item name="mode" xsi:type="string">static</item>
                            <item name="empty" xsi:type="string"></item>
                            <item name="list" xsi:type="array">
                                <item name="a" xsi:type="string">1</item>
                            </item>
                        </item>
                        <item name="objects" xsi:type="array">
                            <item name="viewModel" xsi:type="string">Vendor\Module\ViewModel\Preview</item>
                        </item>
                        <item name="css" xsi:type="string">Vendor_Module::css/preview.css</item>
                        <item name="js" xsi:type="string">
                            Vendor_Module::js/preview.js
                        </item>
                    </data>
                </block>
            </parameter>
        </parameters>
    </widget>
</widgets>
XML;

    /**
     * Convert
     *
     * @param string $xml
     * @return array<string, mixed> the widget's config as Magento's converter reads it
     */
    private function convert(string $xml): array
    {
        $document = new DOMDocument();
        $document->loadXML($xml);

        return (new Converter())->convert($document)['w'];
    }

    /**
     * The shape Widget::getConfigAsObject() gives: parameters and their helper block as DataObjects
     *
     * @param array<string,mixed> $widget
     * @return DataObject
     */
    private function asConfigObject(array $widget): DataObject
    {
        $parameters = [];
        foreach ($widget['parameters'] ?? [] as $name => $parameter) {
            if (isset($parameter['helper_block'])) {
                $helper = new DataObject($parameter['helper_block']['data'] ?? []);
                $helper->setData('type', $parameter['helper_block']['type']);
                $parameter['helper_block'] = $helper;
            }
            $parameters[$name] = new DataObject($parameter);
        }

        return new DataObject(['parameters' => $parameters]);
    }

    /**
     * Test the declaration is valid for Magento's own schema
     */
    public function testTheDeclarationIsValidForMagentosOwnSchema(): void
    {
        $document = new DOMDocument();
        $document->loadXML(self::FULL);
        $schema = (new UrnResolver())->getRealPath('urn:magento:module:Magento_Widget:etc/widget_file.xsd');

        $this->assertSame([], Dom::validateDomDocument($document, $schema));
    }

    /**
     * Test every option is read
     */
    public function testEveryOptionIsRead(): void
    {
        $options = (new PreviewOptions())->get($this->asConfigObject($this->convert(self::FULL)));

        $this->assertSame([
            'templates' => [
                'Vendor_Module::widget/a.phtml' => 'Vendor_Module::widget/a-preview.phtml',
                'widget/b.phtml' => 'Vendor_Module::widget/b-preview.phtml',
            ],
            'block' => 'Vendor\Module\Block\Preview',
            'arguments' => ['mode' => 'static', 'empty' => '', 'list' => ['a' => '1']],
            'objects' => ['viewModel' => 'Vendor\Module\ViewModel\Preview'],
            'css' => 'Vendor_Module::css/preview.css',
            'js' => 'Vendor_Module::js/preview.js',
        ], $options);
        $this->assertTrue((new PreviewOptions())->changesBlock($options));
    }

    /**
     * Test the raw config array is read too
     */
    public function testTheRawConfigArrayIsReadToo(): void
    {
        $widget = $this->convert(self::FULL);
        $options = (new PreviewOptions())->get(new DataObject(['parameters' => $widget['parameters']]));

        $this->assertSame('Vendor\Module\Block\Preview', $options['block']);
        $this->assertSame('Vendor_Module::js/preview.js', $options['js']);
    }

    /**
     * Test a widget without the parameter has no options
     */
    public function testAWidgetWithoutTheParameterHasNoOptions(): void
    {
        $options = (new PreviewOptions())->get(new DataObject(['parameters' => [
            'title' => new DataObject(['type' => 'text']),
        ]]));

        $this->assertSame(
            ['templates' => [], 'block' => '', 'arguments' => [], 'objects' => [], 'css' => '', 'js' => ''],
            $options
        );
        $this->assertFalse((new PreviewOptions())->changesBlock($options));
        $this->assertSame([], (new PreviewOptions())->get(new DataObject())['templates']);
    }

    /**
     * Test assets only do not change the block
     */
    public function testAssetsOnlyDoNotChangeTheBlock(): void
    {
        $options = (new PreviewOptions())->get($this->asConfigObject($this->convert(<<<'XML'
<widgets xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
    <widget id="w" class="Vendor\Module\Block\Widget">
        <label>W</label>
        <description>W</description>
        <parameters>
            <parameter name="pagebuilder_preview" xsi:type="block" visible="false">
                <block class="MageOS\PageBuilderWidget\Block\Adminhtml\Widget\PreviewOptions">
                    <data>
                        <item name="js" xsi:type="string">Vendor_Module/js/preview</item>
                    </data>
                </block>
            </parameter>
        </parameters>
    </widget>
</widgets>
XML)));

        $this->assertSame('Vendor_Module/js/preview', $options['js']);
        $this->assertFalse((new PreviewOptions())->changesBlock($options));
    }

    /**
     * Test values of the wrong type are ignored
     */
    public function testValuesOfTheWrongTypeAreIgnored(): void
    {
        $helper = new DataObject([
            'type' => 'Any\Block',
            'templates' => 'not a map',
            'block' => ['not', 'a', 'string'],
            'arguments' => 'not a map',
            'objects' => ['empty' => '', 'nested' => ['x'], 'ok' => 'Vendor\Module\ViewModel\Ok'],
            'css' => '',
            'js' => 5,
        ]);
        $config = new DataObject(['parameters' => [
            PreviewOptions::PARAMETER => new DataObject(['type' => 'label', 'helper_block' => $helper]),
        ]]);

        $this->assertSame(
            ['templates' => [], 'block' => '', 'arguments' => [], 'objects' => ['ok' => 'Vendor\Module\ViewModel\Ok'],
                'css' => '', 'js' => ''],
            (new PreviewOptions())->get($config)
        );
    }

    /**
     * Test a parameter without block data has no options
     */
    public function testAParameterWithoutBlockDataHasNoOptions(): void
    {
        $config = new DataObject(['parameters' => [
            PreviewOptions::PARAMETER => new DataObject(['type' => 'text', 'visible' => '0']),
        ]]);

        $this->assertSame('', (new PreviewOptions())->get($config)['block']);
    }
}
