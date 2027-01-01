<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Unit;

use DOMDocument;
use DOMElement;
use DOMNodeList;
use DOMXPath;
use Magento\Framework\Config\Dom;
use Magento\Framework\Config\ValidationStateInterface;
use MageOS\PageBuilderWidget\Plugin\Model\Config\RemoveLegacyPreviewNodes;
use PHPUnit\Framework\TestCase;

/**
 * Since 2.0 the module uses Magento's own widget schema and config converter: it must not replace them again.
 */
class DiConfigTest extends TestCase
{
    /** @var DOMXPath */
    private DOMXPath $xpath;

    /**
     * Set up
     */
    protected function setUp(): void
    {
        $document = new DOMDocument();
        $document->load(dirname(__DIR__, 2) . '/etc/di.xml');
        $this->xpath = new DOMXPath($document);
    }

    /**
     * Test Magento's widget schema and converter are not replaced
     */
    public function testMagentosWidgetSchemaAndConverterAreNotReplaced(): void
    {
        $this->assertSame(0, $this->query('//preference[@for="Magento\Widget\Model\Config\Converter"]')->length);
        $this->assertSame(0, $this->query('//type[@name="Magento\Widget\Model\Config\SchemaLocator"]')->length);
        $this->assertFileDoesNotExist(dirname(__DIR__, 2) . '/etc/widget.xsd');
        $this->assertFileDoesNotExist(dirname(__DIR__, 2) . '/etc/widget_file.xsd');
    }

    /**
     * Test preview requests are not counted as visitors of the storefront
     */
    public function testPreviewRequestsAreNotCountedAsVisitors(): void
    {
        $frontend = new DOMDocument();
        $frontend->load(dirname(__DIR__, 2) . '/etc/frontend/di.xml');
        $ignored = (new DOMXPath($frontend))->evaluate(
            'string(//type[@name="Magento\Customer\Model\Visitor"]//argument[@name="ignores"]/item/@name)'
        );
        $routes = new DOMDocument();
        $routes->load(dirname(__DIR__, 2) . '/etc/frontend/routes.xml');

        $this->assertSame((new DOMXPath($routes))->evaluate('string(//route/@id)'), $ignored);
    }

    /**
     * Test preview options merge by item name
     */
    public function testPreviewOptionsMergeByItemName(): void
    {
        $ids = $this->idAttributes();

        $this->assertSame('name', $ids['/widgets/widget/parameters/parameter/block/data(/item)+'] ?? null);
        // Magento's own ids stay (the argument replaces the reader's defaults)
        $this->assertSame('id', $ids['/widgets/widget'] ?? null);
        $this->assertSame('name', $ids['/widgets/widget/parameters/parameter'] ?? null);
        $this->assertSame('name', $ids['/widgets/widget/containers/container/template'] ?? null);
    }

    /**
     * A second widget.xml changes one entry of an array in the preview arguments, at any depth
     */
    public function testNestedPreviewArgumentsMergeByItemName(): void
    {
        $validationState = $this->createStub(ValidationStateInterface::class);
        $config = new Dom($this->widgetXml('a', 'b', 'c'), $validationState, $this->idAttributes());

        $config->merge($this->widgetXml('a', 'changed', null));

        $xpath = new DOMXPath($config->getDom());
        $values = [];
        foreach (['first', 'second', 'deep'] as $name) {
            $nodes = $xpath->query('//item[@name="' . $name . '"]');
            $this->assertNotFalse($nodes);
            $this->assertSame(1, $nodes->length, $name);
            $item = $nodes->item(0);
            $this->assertInstanceOf(DOMElement::class, $item);
            $values[] = $item->textContent;
        }
        $this->assertSame(['a', 'changed', 'c'], $values);
    }

    /**
     * A widget.xml with nested preview arguments
     *
     * @param string $first
     * @param string $second
     * @param string|null $deep
     */
    private function widgetXml(string $first, string $second, ?string $deep): string
    {
        $deepItem = $deep === null ? '' : '<item name="deep">' . $deep . '</item><item name="other">x</item>';

        return '<widgets><widget id="w"><parameters><parameter name="pagebuilder_preview"><block><data>'
            . '<item name="arguments"><item name="options"><item name="first">' . $first . '</item>'
            . '<item name="second">' . $second . '</item><item name="more">' . $deepItem . '</item></item></item>'
            . '</data></block></parameter></parameters></widget></widgets>';
    }

    /**
     * The attributes that identify the nodes of widget.xml when files are merged
     *
     * @return array<string, string>
     */
    private function idAttributes(): array
    {
        $ids = [];
        foreach ($this->query(
            '//type[@name="Magento\Widget\Model\Config\Reader"]/arguments/argument[@name="idAttributes"]/item'
        ) as $item) {
            $this->assertInstanceOf(DOMElement::class, $item);
            $ids[$item->getAttribute('name')] = trim($item->textContent);
        }

        return $ids;
    }

    /**
     * Test the upgrade guard is registered
     */
    public function testTheUpgradeGuardIsRegistered(): void
    {
        $plugins = $this->query('//type[@name="Magento\Widget\Model\Config\FileResolver"]/plugin');

        $this->assertSame(1, $plugins->length);
        $plugin = $plugins->item(0);
        $this->assertInstanceOf(DOMElement::class, $plugin);
        $this->assertSame(RemoveLegacyPreviewNodes::class, $plugin->getAttribute('type'));
    }

    /**
     * The nodes of an XPath expression in etc/di.xml
     *
     * @param string $expression
     * @return DOMNodeList<\DOMNode|\DOMNameSpaceNode>
     */
    private function query(string $expression): DOMNodeList
    {
        $nodes = $this->xpath->query($expression);
        $this->assertNotFalse($nodes);

        return $nodes;
    }
}
