<?php

declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Unit\Controller\Adminhtml\ContentType\Widget;

use Magento\Backend\App\Action\Context;
use Magento\Catalog\Block\Product\Widget\NewWidget;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Escaper;
use Magento\Framework\ObjectManager\ConfigInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Magento\Widget\Model\Widget;
use MageOS\PageBuilderWidget\Controller\Adminhtml\ContentType\Widget\Build;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class BuildTest extends TestCase
{
    private const WIDGET_TYPE = NewWidget::class;
    private const DECLARATION = '{{widget type="Magento\\Catalog\\Block\\Product\\Widget\\NewWidget"}}';
    private const SELECTED_TEMPLATE = 'js/components.phtml';
    private const OTHER_TEMPLATE = 'product/widget/new/content/new_grid.phtml';
    private const CONVENTION_TEMPLATE = 'Magento_Catalog::widget-preview/js/components.phtml';
    private const PREVIEW_TEMPLATE = 'MageOS_PageBuilderWidget::widget-preview/custom.phtml';
    private const SOURCE_MODEL = 'Vendor\Module\Model\Source\Options';

    /**
     * Options as Magento\Config\Model\Config\Source\Yesno returns them: integer values
     */
    private const YESNO_OPTIONS = [['value' => 1, 'label' => 'Yes'], ['value' => 0, 'label' => 'No']];

    /**
     * A plain label entry, whose key is the option value, mixed with a value/label entry
     */
    private const MIXED_OPTIONS = ['summer' => 'Summer', ['value' => 'winter', 'label' => 'Winter']];

    /** @var Http&Stub */
    private Http $request;

    /** @var Widget&Stub */
    private Widget $widget;

    /** @var LayoutInterface&Stub */
    private LayoutInterface $layout;

    /** @var Context&Stub */
    private Context $context;

    /** @var JsonFactory&Stub */
    private JsonFactory $jsonFactory;

    /** @var Escaper&Stub */
    private Escaper $escaper;

    /** @var array<string, mixed> */
    private array $jsonData = [];

    protected function setUp(): void
    {
        $this->request = $this->createStub(Http::class);
        $this->context = $this->createStub(Context::class);
        $this->context->method('getRequest')->willReturn($this->request);

        $json = $this->createStub(Json::class);
        $json->method('setData')->willReturnCallback(function (array $data) use ($json): Json {
            $this->jsonData = $data;

            return $json;
        });
        $this->jsonFactory = $this->createStub(JsonFactory::class);
        $this->jsonFactory->method('create')->willReturn($json);

        $this->escaper = $this->createStub(Escaper::class);
        $this->escaper->method('escapeHtml')->willReturnArgument(0);

        $this->widget = $this->createStub(Widget::class);
        $this->widget->method('getWidgetDeclaration')->willReturn(self::DECLARATION);
        $this->layout = $this->createStub(LayoutInterface::class);
    }

    public function testRendersMappedPreviewOnLayoutTemplateBlock(): void
    {
        $this->givenWidget(
            [self::SELECTED_TEMPLATE => self::PREVIEW_TEMPLATE],
            Template::class
        );
        $block = $this->createMock(Template::class);
        $block->method('getTemplateFile')->willReturnCallback(
            static fn (?string $template = null): string|false => $template === self::PREVIEW_TEMPLATE
                ? '/preview.phtml'
                : false
        );
        $block->expects($this->once())->method('setTemplate')->with(self::PREVIEW_TEMPLATE);
        $block->expects($this->once())->method('addChild');
        $block->method('toHtml')->willReturn('<p>preview</p>');
        $createdTypes = [];
        $this->layout->method('createBlock')->willReturnCallback(
            static function (string $type) use (&$createdTypes, $block): Template {
                $createdTypes[] = $type;

                return $block;
            }
        );

        $this->executeController();

        $this->assertSame([Template::class], $createdTypes);
        $this->assertSame(self::DECLARATION, $this->jsonData['widgetDeclaration']);
        $this->assertSame('<p>preview</p>', $this->jsonData['widgetPreview']);
    }

    public function testSkipsStorefrontTemplateResolvingInAdminWhenNoPreviewIsSelected(): void
    {
        $this->givenWidget([self::OTHER_TEMPLATE => self::PREVIEW_TEMPLATE]);
        $block = $this->createMock(NewWidget::class);
        $block->method('getTemplate')->willReturn(self::SELECTED_TEMPLATE);
        $block->method('getTemplateFile')->willReturnCallback(
            static fn (?string $template = null): string|false => $template === null
                || $template === self::SELECTED_TEMPLATE
                ? '/view/base/templates/js/components.phtml'
                : false
        );
        $block->expects($this->never())->method('setTemplate');
        $block->expects($this->never())->method('toHtml');
        $this->layout->method('createBlock')->willReturn($block);

        $this->executeController();

        $this->assertSame(self::DECLARATION, $this->jsonData['widgetDeclaration']);
        $this->assertNull($this->jsonData['widgetPreview']);
    }

    public function testRendersConventionPreviewWhenItResolves(): void
    {
        $this->givenWidget([self::OTHER_TEMPLATE => self::PREVIEW_TEMPLATE]);
        $block = $this->createMock(NewWidget::class);
        $block->method('getTemplateFile')->willReturnCallback(
            static fn (?string $template = null): string|false => $template === self::CONVENTION_TEMPLATE
                ? '/convention.phtml'
                : false
        );
        $block->expects($this->once())->method('setTemplate')->with(self::CONVENTION_TEMPLATE);
        $block->method('toHtml')->willReturn('<p>convention</p>');
        $this->layout->method('createBlock')->willReturn($block);

        $this->executeController();

        $this->assertSame('<p>convention</p>', $this->jsonData['widgetPreview']);
    }

    public function testSkipsMappedPreviewThatDoesNotResolve(): void
    {
        $this->givenWidget([self::SELECTED_TEMPLATE => self::PREVIEW_TEMPLATE]);
        $block = $this->createMock(NewWidget::class);
        $block->method('getTemplateFile')->willReturn(false);
        $block->expects($this->never())->method('toHtml');
        $this->layout->method('createBlock')->willReturn($block);

        $this->executeController();

        $this->assertSame(self::DECLARATION, $this->jsonData['widgetDeclaration']);
        $this->assertNull($this->jsonData['widgetPreview']);
    }

    public function testRendersLayoutBlockThatIsNotTemplateBlock(): void
    {
        $this->givenWidget([], AbstractBlock::class);
        $block = $this->createMock(AbstractBlock::class);
        $block->expects($this->once())->method('addChild');
        $block->method('toHtml')->willReturn('<p>block</p>');
        $this->layout->method('createBlock')->willReturn($block);

        $this->executeController();

        $this->assertSame('<p>block</p>', $this->jsonData['widgetPreview']);
    }

    public function testKeepsDeclarationWhenPreviewRenderingFails(): void
    {
        $this->givenWidget([self::SELECTED_TEMPLATE => self::PREVIEW_TEMPLATE]);
        $block = $this->createStub(NewWidget::class);
        $block->method('getTemplateFile')->willReturn('/preview.phtml');
        $exception = new \TypeError('broken preview');
        $block->method('toHtml')->willThrowException($exception);
        $this->layout->method('createBlock')->willReturn($block);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with($this->stringContains('broken preview'), ['exception' => $exception]);

        $this->executeController($logger);

        $this->assertSame(self::DECLARATION, $this->jsonData['widgetDeclaration']);
        $this->assertNull($this->jsonData['widgetPreview']);
    }

    public function testKeepsDeclarationOfWidgetWithoutTemplateParameter(): void
    {
        $this->givenWidget([], null, false);
        $block = $this->createMock(NewWidget::class);
        $block->expects($this->never())->method('toHtml');
        $this->layout->method('createBlock')->willReturn($block);

        $this->executeController();

        $this->assertSame(self::DECLARATION, $this->jsonData['widgetDeclaration']);
        $this->assertNull($this->jsonData['widgetPreview']);
    }

    /**
     * @dataProvider sourceModelSelectProvider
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

    public function testSelectWithoutOptionsSanitizesThePostedValue(): void
    {
        $build = $this->createBuild([]);
        $config = $this->createWidgetConfig(['type' => 'select', 'values' => [], 'source_model' => self::SOURCE_MODEL]);

        self::assertSame(
            'safe',
            $build->sanitizeWidgetParams(['option' => '<script>alert(1)</script>safe'], $config)['option']
        );
        self::assertSame('', $build->sanitizeWidgetParams(['option' => ['a' => ['b' => '1']]], $config)['option']);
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

    private function executeController(?LoggerInterface $logger = null): void
    {
        (new Build(
            $this->context,
            $this->widget,
            $this->jsonFactory,
            $this->layout,
            $this->createStub(ObjectManagerInterface::class),
            $this->createStub(ConfigInterface::class),
            $this->escaper,
            $logger ?? $this->createStub(LoggerInterface::class)
        ))->execute();
    }

    /**
     * @param array<string, string> $previewTemplates
     */
    private function givenWidget(
        array $previewTemplates,
        ?string $previewBlock = null,
        bool $withTemplateParameter = true
    ): void {
        $parameters = [];
        $postedParameters = [];
        if ($withTemplateParameter) {
            $parameters['template'] = new DataObject([
                'type' => 'select',
                'value' => self::OTHER_TEMPLATE,
                'values' => [
                    ['value' => self::OTHER_TEMPLATE],
                    ['value' => self::SELECTED_TEMPLATE],
                ],
            ]);
            $postedParameters['template'] = self::SELECTED_TEMPLATE;
        }

        $this->request->method('getPost')->willReturnMap([
            ['widget_type', null, self::WIDGET_TYPE],
            ['parameters', [], $postedParameters],
        ]);
        $this->widget->method('getConfigAsObject')->willReturn(new DataObject([
            'type' => self::WIDGET_TYPE,
            'parameters' => $parameters,
            'previewTemplates' => $previewTemplates,
            'previewBlock' => $previewBlock,
        ]));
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
            $this->context,
            $this->widget,
            $this->jsonFactory,
            $this->layout,
            $objectManager,
            $this->createStub(ConfigInterface::class),
            $this->escaper,
            $this->createStub(LoggerInterface::class)
        );
    }
}
