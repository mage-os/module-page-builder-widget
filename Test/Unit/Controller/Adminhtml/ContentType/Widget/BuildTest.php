<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Unit\Controller\Adminhtml\ContentType\Widget;

use MageOS\PageBuilderWidget\Controller\Adminhtml\ContentType\Widget\Build;
use Magento\Config\Model\Config\Source\Yesno;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Escaper;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Magento's ObjectManager helper mocks the other constructor arguments of the controller.
 */
#[AllowMockObjectsWithoutExpectations]
class BuildTest extends TestCase
{
    private const SOURCE_MODEL = 'Vendor\\Module\\Model\\Source\\Options';

    /**
     * A plain label entry, whose key is the option value, mixed with a value/label entry
     */
    private const MIXED_OPTIONS = ['summer' => 'Summer', ['value' => 'winter', 'label' => 'Winter']];

    /** @var array<mixed> what the source model SOURCE_MODEL returns */
    private array $sourceOptions = [];

    /** @var Build */
    private Build $build;

    /**
     * Set up
     */
    protected function setUp(): void
    {
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnCallback(
            fn (string $class) => match ($class) {
                Yesno::class => new Yesno(),
                self::SOURCE_MODEL => $this->sourceModel(),
                default => null,
            }
        );
        $build = (new ObjectManager($this))->getObject(Build::class, [
            'objectManager' => $objectManager,
            'escaper' => new Escaper(),
        ]);
        $this->assertInstanceOf(Build::class, $build);
        $this->build = $build;
    }

    /**
     * Widget config
     */
    private function widgetConfig(): DataObject
    {
        return new DataObject(['parameters' => [
            'title' => new DataObject(['type' => 'text']),
            'mode' => new DataObject(['type' => 'select', 'values' => [
                ['value' => 'one', 'label' => 'One'],
                ['value' => 'two', 'label' => 'Two'],
            ]]),
            'enabled' => new DataObject(['type' => 'select', 'values' => [], 'source_model' => Yesno::class]),
            'tags' => new DataObject(['type' => 'multiselect']),
            'rows' => new DataObject(['type' => 'label']),
        ]]);
    }

    /**
     * Test unknown parameters are dropped instead of failing
     */
    public function testUnknownParametersAreDroppedInsteadOfFailing(): void
    {
        $params = $this->build->sanitizeWidgetParams(
            ['title' => 'Hello', 'not_declared' => 'x', 'pagebuilder_widget_directive' => '1'],
            $this->widgetConfig()
        );

        // pagebuilder_widget_directive was added by 1.x to every directive: not a parameter any more
        $this->assertSame(['title' => 'Hello'], $params);
    }

    /**
     * Test the preview options parameter is dropped even when the widget declares it
     */
    public function testThePreviewOptionsParameterIsDroppedEvenWhenTheWidgetDeclaresIt(): void
    {
        $config = $this->widgetConfig();
        $parameters = $config->getData('parameters');
        $parameters['pagebuilder_preview'] = new DataObject(['type' => 'label', 'visible' => '0']);
        $config->setData('parameters', $parameters);

        $params = $this->build->sanitizeWidgetParams(['title' => 'Hello', 'pagebuilder_preview' => 'x'], $config);

        $this->assertSame(['title' => 'Hello'], $params);
    }

    /**
     * Test selects keep an allowed value
     */
    public function testSelectsKeepAnAllowedValue(): void
    {
        $params = $this->build->sanitizeWidgetParams(['mode' => 'two', 'enabled' => '0'], $this->widgetConfig());

        $this->assertSame('two', $params['mode']);
        $this->assertSame('0', $params['enabled']);
    }

    /**
     * Test selects fall back to the first option for a value that is not allowed
     */
    public function testSelectsFallBackToTheFirstOptionForAValueThatIsNotAllowed(): void
    {
        $params = $this->build->sanitizeWidgetParams(['mode' => 'evil', 'enabled' => '7'], $this->widgetConfig());

        $this->assertSame('one', $params['mode']);
        $this->assertSame(1, $params['enabled']);
    }

    /**
     * Test text parameters lose script blocks
     */
    public function testTextParametersLoseScriptBlocks(): void
    {
        $params = $this->build->sanitizeWidgetParams(['title' => 'a<script>alert(1)</script>b'], $this->widgetConfig());

        $this->assertStringNotContainsString('<script', $params['title']);
        $this->assertStringNotContainsString('alert', $params['title']);
    }

    /**
     * A value with braces is url-encoded in the directive and url-decoded by the parser: its quotes must be entities.
     */
    public function testTextParametersAreEscapedOnceForTheDirective(): void
    {
        $params = $this->build->sanitizeWidgetParams(['title' => '{x} "q" & &amp;'], $this->widgetConfig());

        $this->assertSame('{x} &quot;q&quot; &amp; &amp;', $params['title']);
    }

    /**
     * Test every string of a list or of rows is sanitized
     */
    public function testEveryStringOfAListOrOfRowsIsSanitized(): void
    {
        $params = $this->build->sanitizeWidgetParams([
            'tags' => ['a&b', '<b>x</b>'],
            'rows' => ['1' => ['title' => 'T & C', 'list' => ['"q"'], 'object' => 5]],
        ], $this->widgetConfig());

        $this->assertSame(['a&amp;b', '&lt;b&gt;x&lt;/b&gt;'], $params['tags']);
        $this->assertSame(
            ['1' => ['title' => 'T &amp; C', 'list' => ['&quot;q&quot;'], 'object' => '']],
            $params['rows']
        );
    }

    /**
     * The widgets HTML-decode the encoded conditions before they read the JSON: an escaped quote would break it.
     */
    public function testConditionsAreNotEscaped(): void
    {
        $conditions = [
            '1' => ['type' => 'Combine', 'aggregator' => 'all', 'value' => '1', 'new_child' => ''],
            '1--1' => ['type' => 'Product', 'attribute' => 'name', 'operator' => '>=', 'value' => '5" pipe & <b>'],
        ];
        $config = new DataObject(['parameters' => ['condition' => new DataObject(['type' => 'label'])]]);

        $params = $this->build->sanitizeWidgetParams(['conditions' => $conditions], $config);

        $this->assertSame(['conditions' => $conditions], $params);
    }

    /**
     * Magento encodes conditions from an array only
     */
    public function testConditionsThatAreNoListAreDropped(): void
    {
        $config = new DataObject(['parameters' => ['conditions' => new DataObject(['type' => 'label'])]]);

        $this->assertSame([], $this->build->sanitizeWidgetParams(['conditions' => 'x'], $config));
    }

    /**
     * Test a source model select keeps an allowed posted value, also of a plain label option
     *
     * Magento's select element renders an option given as a plain label with its array key as value.
     *
     * @param array<mixed> $sourceOptions
     * @param string $posted
     * @param string $expected
     * @dataProvider sourceModelSelectProvider
     */
    #[DataProvider('sourceModelSelectProvider')]
    public function testSourceModelSelectKeepsAnAllowedPostedValue(
        array $sourceOptions,
        string $posted,
        string $expected
    ): void {
        $this->sourceOptions = $sourceOptions;

        $params = $this->build->sanitizeWidgetParams(
            ['option' => $posted],
            $this->optionConfig(['type' => 'select', 'values' => [], 'source_model' => self::SOURCE_MODEL])
        );

        $this->assertSame($expected, $params['option']);
    }

    /**
     * Source model options, posted value, expected value
     *
     * @return iterable<string, array{array<mixed>, string, string}>
     */
    public static function sourceModelSelectProvider(): iterable
    {
        yield 'mixed: plain label key is kept' => [self::MIXED_OPTIONS, 'summer', 'summer'];
        yield 'mixed: value/label entry is kept' => [self::MIXED_OPTIONS, 'winter', 'winter'];
        yield 'mixed: unknown value falls back to the plain label key' => [self::MIXED_OPTIONS, 'autumn', 'summer'];
    }

    /**
     * Test declared options keep the key of a plain label option
     */
    public function testDeclaredMixedOptionsKeepThePlainLabelKey(): void
    {
        $params = $this->build->sanitizeWidgetParams(
            ['option' => 'summer'],
            $this->optionConfig(['type' => 'select', 'values' => self::MIXED_OPTIONS])
        );

        $this->assertSame('summer', $params['option']);
    }

    /**
     * Test grouped options fall back to the first value inside a group
     */
    public function testGroupedOptionsFallBackToTheFirstScalarValue(): void
    {
        $this->sourceOptions = [
            ['label' => 'Seasons', 'value' => [['value' => 'spring', 'label' => 'Spring']]],
            ['value' => 'other', 'label' => 'Other'],
        ];
        $config = $this->optionConfig(['type' => 'select', 'values' => [], 'source_model' => self::SOURCE_MODEL]);

        $this->assertSame('other', $this->build->sanitizeWidgetParams(['option' => 'other'], $config)['option']);
        $this->assertSame('spring', $this->build->sanitizeWidgetParams(['option' => 'invalid'], $config)['option']);
    }

    /**
     * Test a select without options keeps the posted value
     */
    public function testSelectWithoutOptionsKeepsThePostedValue(): void
    {
        $params = $this->build->sanitizeWidgetParams(
            ['option' => 'anything'],
            $this->optionConfig(['type' => 'select'])
        );

        $this->assertSame('anything', $params['option']);
    }

    /**
     * Test a select without options is sanitized like a text parameter
     */
    public function testSelectWithoutOptionsSanitizesThePostedValue(): void
    {
        $config = $this->optionConfig(['type' => 'select', 'values' => [], 'source_model' => self::SOURCE_MODEL]);
        $this->sourceOptions = [];

        $this->assertSame(
            'safe',
            $this->build->sanitizeWidgetParams(['option' => '<script>alert(1)</script>safe'], $config)['option']
        );
        $this->assertSame(
            '',
            $this->build->sanitizeWidgetParams(['option' => ['a' => ['b' => '1']]], $config)['option']
        );
    }

    /**
     * Widget config with one parameter "option"
     *
     * @param array<string, mixed> $paramConfig
     * @return DataObject
     */
    private function optionConfig(array $paramConfig): DataObject
    {
        return new DataObject(['parameters' => ['option' => new DataObject($paramConfig)]]);
    }

    /**
     * Source model returning $this->sourceOptions
     */
    private function sourceModel(): OptionSourceInterface
    {
        $source = $this->createStub(OptionSourceInterface::class);
        $source->method('toOptionArray')->willReturnCallback(fn (): array => $this->sourceOptions);

        return $source;
    }
}
