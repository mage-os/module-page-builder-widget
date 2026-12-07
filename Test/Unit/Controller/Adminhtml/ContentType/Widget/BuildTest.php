<?php

declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Unit\Controller\Adminhtml\ContentType\Widget;

use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Escaper;
use Magento\Framework\ObjectManager\ConfigInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Widget\Model\Widget;
use MageOS\PageBuilderWidget\Controller\Adminhtml\ContentType\Widget\Build;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BuildTest extends TestCase
{
    private const SOURCE_MODEL = 'Vendor\Module\Model\Source\Options';

    /**
     * Options as Magento\Config\Model\Config\Source\Yesno returns them: integer values
     */
    private const YESNO_OPTIONS = [['value' => 1, 'label' => 'Yes'], ['value' => 0, 'label' => 'No']];

    /**
     * A plain label entry, whose key is the option value, mixed with a value/label entry
     */
    private const MIXED_OPTIONS = ['summer' => 'Summer', ['value' => 'winter', 'label' => 'Winter']];

    /**
     * @param array<mixed> $sourceOptions
     */
    #[DataProvider('sourceModelSelectProvider')]
    public function testSourceModelSelectKeepsAnAllowedPostedValue(
        array $sourceOptions,
        string $posted,
        string|int $expected
    ): void {
        $build = $this->createBuild($sourceOptions);

        $params = $build->sanitizeWidgetParams(
            ['option' => $posted],
            $this->createWidgetConfig(['type' => 'select', 'values' => [], 'source_model' => self::SOURCE_MODEL])
        );

        self::assertSame($expected, $params['option']);
    }

    /**
     * @return iterable<string, array{array<mixed>, string, string|int}>
     */
    public static function sourceModelSelectProvider(): iterable
    {
        yield 'yesno: posted 0 is kept' => [self::YESNO_OPTIONS, '0', '0'];
        yield 'yesno: posted 1 is kept' => [self::YESNO_OPTIONS, '1', '1'];
        yield 'yesno: unknown value falls back to the first option' => [self::YESNO_OPTIONS, 'maybe', 1];
        yield 'mixed: plain label key is kept' => [self::MIXED_OPTIONS, 'summer', 'summer'];
        yield 'mixed: value/label entry is kept' => [self::MIXED_OPTIONS, 'winter', 'winter'];
        yield 'mixed: unknown value falls back to the plain label key' => [self::MIXED_OPTIONS, 'autumn', 'summer'];
    }

    public function testDeclaredMixedOptionsKeepThePlainLabelKey(): void
    {
        $build = $this->createBuild([]);

        $params = $build->sanitizeWidgetParams(
            ['option' => 'summer'],
            $this->createWidgetConfig(['type' => 'select', 'values' => self::MIXED_OPTIONS])
        );

        self::assertSame('summer', $params['option']);
    }

    public function testGroupedOptionsFallBackToTheFirstScalarValue(): void
    {
        $build = $this->createBuild([
            ['label' => 'Seasons', 'value' => [['value' => 'spring', 'label' => 'Spring']]],
            ['value' => 'other', 'label' => 'Other'],
        ]);
        $config = $this->createWidgetConfig(['type' => 'select', 'values' => [], 'source_model' => self::SOURCE_MODEL]);

        self::assertSame('other', $build->sanitizeWidgetParams(['option' => 'other'], $config)['option']);
        self::assertSame('spring', $build->sanitizeWidgetParams(['option' => 'invalid'], $config)['option']);
    }

    public function testSelectWithoutOptionsKeepsThePostedValue(): void
    {
        $build = $this->createBuild([]);

        $params = $build->sanitizeWidgetParams(
            ['option' => 'anything'],
            $this->createWidgetConfig(['type' => 'select'])
        );

        self::assertSame('anything', $params['option']);
    }

    public function testUndeclaredParameterIsRemoved(): void
    {
        $build = $this->createBuild([]);

        $params = $build->sanitizeWidgetParams(
            ['unknown' => 'value', 'pagebuilder_widget_directive' => true],
            new DataObject(['parameters' => []])
        );

        self::assertSame(['pagebuilder_widget_directive' => true], $params);
    }

    /**
     * @param array<string, mixed> $paramConfig
     */
    private function createWidgetConfig(array $paramConfig): DataObject
    {
        return new DataObject(['parameters' => ['option' => new DataObject($paramConfig)]]);
    }

    /**
     * @param array<mixed> $sourceOptions
     */
    private function createBuild(array $sourceOptions): Build
    {
        $source = $this->createStub(OptionSourceInterface::class);
        $source->method('toOptionArray')->willReturn($sourceOptions);
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturn($source);

        return new Build(
            $this->createStub(Context::class),
            $this->createStub(Widget::class),
            $this->createStub(JsonFactory::class),
            $this->createStub(LayoutInterface::class),
            $objectManager,
            $this->createStub(ConfigInterface::class),
            $this->createStub(Escaper::class)
        );
    }
}
