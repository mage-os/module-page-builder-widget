<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Controller\Adminhtml\ContentType\Widget;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface as HttpPostActionInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\DataObject;
use Magento\Widget\Model\Widget;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\ObjectManager\ConfigInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Escaper;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Template;
use MageOS\PageBuilderWidget\Block\Adminhtml\Widget\PreviewAssets;
use Magento\Framework\App\ObjectManager;
use Psr\Log\LoggerInterface;

class Build extends \Magento\Backend\App\Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Widget::widget_instance';

    public const SCRIPT_REPLACE_REGEX = '#<script\b[^>]*>.*?</script>#is';

    /**
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    /**
     * @param Context $context
     * @param Widget $widget
     * @param JsonFactory $jsonFactory
     * @param LayoutInterface $layout
     * @param ObjectManagerInterface $objectManager
     * @param ConfigInterface $objectManagerConfig
     * @param Escaper $escaper
     * @param LoggerInterface|null $logger
     */
    public function __construct(
        protected Context $context,
        protected Widget $widget,
        protected JsonFactory $jsonFactory,
        protected LayoutInterface $layout,
        protected ObjectManagerInterface $objectManager,
        protected ConfigInterface $objectManagerConfig,
        protected Escaper $escaper,
        ?LoggerInterface $logger = null
    ) {
        parent::__construct($context);
        $this->logger = $logger ?? ObjectManager::getInstance()->get(LoggerInterface::class);
    }

    /**
     * Build the widget directive and its preview for the Page Builder stage.
     *
     * @return ResponseInterface|Json|ResultInterface
     */
    public function execute()
    {
        $type = $this->getRequest()->getPost('widget_type');
        if (!$this->isTypeValid($type)) {
            return $this->returnEmptyResult();
        }
        $params = $this->getRequest()->getPost('parameters', []);
        $widgetConfig = $this->widget->getConfigAsObject($type);
        $params['pagebuilder_widget_directive'] = true;
        $params = $this->sanitizeWidgetParams($params, $widgetConfig);

        $widgetDeclaration = $this->widget->getWidgetDeclaration($type, $params, true);
        $widgetData = $widgetDeclaration;
        $templateParam = $widgetConfig["parameters"]["template"] ?? null;
        $widgetTemplate = $params["template"] ?? ($templateParam["value"] ?? null);

        if (!$widgetConfig->getType()) {
            return $this->returnEmptyResult();
        }

        $widgetPreview = null;

        try {
            $params = $this->applyPreviewBlockArguments($widgetConfig, $params);
            $blockType = (string)($widgetConfig->getData('previewBlock') ?: $type);
            $widgetBlock = $this->layout->createBlock($blockType, 'widgetPreview', ['data' => $params]);
            if ($widgetBlock instanceof AbstractBlock
                && $this->applyPreviewTemplate($widgetConfig, $widgetBlock, $blockType, $widgetTemplate)
            ) {
                $this->addPreviewAssets($widgetConfig, $widgetBlock);
                $widgetPreview = $widgetBlock->toHtml();
            }
        } catch (\Throwable $e) {
            $widgetPreview = null;
            $this->logger->warning(
                'MageOS_PageBuilderWidget: unable to render the preview of widget ' . $type
                . ': ' . $e->getMessage(),
                ['exception' => $e]
            );
        }

        $result = $this->jsonFactory->create();
        $result->setData([
            'widgetDeclaration' => $widgetDeclaration,
            'widgetPreview' => $widgetPreview,
            'widgetData' => $widgetData
        ]);
        return $result;
    }

    /**
     * Return an empty response when the widget cannot be rendered.
     *
     * @return Json
     */
    private function returnEmptyResult(): Json
    {
        $result = $this->jsonFactory->create();
        $result->setData([
            'widgetDeclaration' => null,
            'widgetPreview' => null,
            'widgetData' => null
        ]);
        return $result;
    }

    /**
     * Add the arguments configured in previewBlockArguments to the block parameters.
     *
     * @param DataObject $widgetConfig
     * @param array<string,mixed> $params
     * @return array<string,mixed>
     */
    private function applyPreviewBlockArguments(DataObject $widgetConfig, array $params): array
    {
        foreach ((array)$widgetConfig->getData('previewBlockArguments') as $key => $argument) {
            if (!is_array($argument) || !array_key_exists('value', $argument)) {
                continue;
            }
            if (($argument['type'] ?? '') !== 'object') {
                $params[$key] = $argument['value'];
                continue;
            }
            $allowedObject = $argument['value'];
            $params[$key] = class_exists($allowedObject) || interface_exists($allowedObject)
                ? $this->objectManager->get($allowedObject)
                : null;
        }

        return $params;
    }

    /**
     * Point the block at its admin preview template and tell whether the block can be previewed
     *
     * A template block is previewed only with a template selected for the preview, from previewTemplates
     * or from the widget-preview/ convention, that resolves in the area it is rendered in: the template
     * the block was constructed with is meant for the storefront, even when it also resolves in Admin.
     * A layout block that is not a template block renders itself and is always previewed.
     *
     * @param DataObject $widgetConfig
     * @param AbstractBlock $widgetBlock
     * @param string $blockType
     * @param string|null $widgetTemplate
     * @return bool
     */
    private function applyPreviewTemplate(
        DataObject $widgetConfig,
        AbstractBlock $widgetBlock,
        string $blockType,
        ?string $widgetTemplate
    ): bool {
        if (!$widgetBlock instanceof Template) {
            return true;
        }

        $previewTemplates = (array)$widgetConfig->getData('previewTemplates');
        if ($widgetTemplate !== null && isset($previewTemplates[$widgetTemplate])) {
            return $this->setResolvableTemplate($widgetBlock, (string)$previewTemplates[$widgetTemplate]);
        }

        if ($widgetTemplate === null || $widgetTemplate === '') {
            return false;
        }

        $typePath = explode('\\', $blockType);
        if (!isset($typePath[1])) {
            return false;
        }

        return $this->setResolvableTemplate(
            $widgetBlock,
            $typePath[0] . '_' . $typePath[1] . '::widget-preview/' . $widgetTemplate
        );
    }

    /**
     * Set the template when it resolves in the current area and tell whether it did.
     *
     * @param Template $widgetBlock
     * @param string $template
     * @return bool
     */
    private function setResolvableTemplate(Template $widgetBlock, string $template): bool
    {
        if ($template === '' || !$widgetBlock->getTemplateFile($template)) {
            return false;
        }
        $widgetBlock->setTemplate($template);

        return true;
    }

    /**
     * Add the configured preview CSS and JavaScript as a child block.
     *
     * @param DataObject $widgetConfig
     * @param AbstractBlock $widgetBlock
     * @return void
     */
    private function addPreviewAssets(DataObject $widgetConfig, AbstractBlock $widgetBlock): void
    {
        $previewData = ['template' => 'MageOS_PageBuilderWidget::preview-assets.phtml'];
        if ($widgetConfig->getData('previewCss')) {
            $previewData['css'] = $widgetConfig->getData('previewCss');
        }
        if ($widgetConfig->getData('previewJs')) {
            $previewData['js'] = $widgetConfig->getData('previewJs');
        }
        $widgetBlock->addChild('previewAssets', PreviewAssets::class, $previewData);
    }

    /**
     * Sanitize submitted values according to the widget parameter definitions.
     *
     * @param array $params
     * @param DataObject $widgetConfig
     * @return array
     */
    public function sanitizeWidgetParams(array $params, DataObject $widgetConfig): array
    {
        $paramsConfig = $widgetConfig->getData('parameters') ?? [];
        $paramKeys = array_keys($paramsConfig);
        foreach ($params as $key => $value) {
            if ($key === "pagebuilder_widget_directive") {
                continue;
            }
            if (!in_array($key, $paramKeys)) {
                unset($params[$key]);
            }
            $paramsConfigKey = $key;
            if (!isset($paramsConfig[$key]) && $key === 'conditions') {
                $paramsConfigKey = 'condition';
            }
            if (!isset($paramsConfig[$paramsConfigKey])) {
                unset($params[$key]);
                continue;
            }
            switch ($paramsConfig[$paramsConfigKey]->getType()) {
                case 'select':
                    $options = $this->getSelectOptions($paramsConfig[$paramsConfigKey]);
                    if ($options === []) {
                        $params[$key] = $this->sanitizeStringValue($value);
                    } elseif (!$this->isAllowedSelectValue($value, $options)) {
                        $params[$key] = $options[0]['value'];
                    }
                    break;
                case 'text':
                    $params[$key] = $this->sanitizeStringValue($value);
                    break;
                default:
                    $params[$key] = is_array($value)
                        ? $this->sanitizeRepeatableItems($value)
                        : $this->sanitizeStringValue($value);
                    break;
            }
        }
        return $params;
    }

    /**
     * Collect the option values a select parameter allows
     *
     * @param DataObject $paramConfig
     * @return list<array<string, mixed>>
     */
    private function getSelectOptions(DataObject $paramConfig): array
    {
        $values = $paramConfig->getData('values');
        if (!is_array($values) || $values === []) {
            $sourceModel = $paramConfig->getData('source_model');
            $values = $sourceModel ? $this->objectManager->get($sourceModel)->toOptionArray() : [];
        }

        return $this->flattenSelectOptions(is_array($values) ? $values : []);
    }

    /**
     * Normalize the options the same way the admin select element renders them
     *
     * Option groups are flattened, so that a grouped source model cannot yield an array as fallback value,
     * and a plain label entry keeps its array key as option value, as
     * Magento\Framework\Data\Form\Element\Select::getElementHtml() does.
     *
     * @param array<mixed> $values
     * @return list<array<string, mixed>>
     */
    private function flattenSelectOptions(array $values): array
    {
        $groups = [];
        foreach ($values as $key => $option) {
            if (!is_array($option)) {
                $groups[] = [['value' => $key, 'label' => $option]];
                continue;
            }
            if (!array_key_exists('value', $option)) {
                continue;
            }
            $groups[] = is_array($option['value']) ? $this->flattenSelectOptions($option['value']) : [$option];
        }

        return array_merge([], ...$groups);
    }

    /**
     * Whether the posted value is one of the allowed option values
     *
     * @param mixed $value
     * @param list<array<string,mixed>> $options
     * @return bool
     */
    private function isAllowedSelectValue(mixed $value, array $options): bool
    {
        if (!is_scalar($value)) {
            return false;
        }
        foreach ($options as $option) {
            if ((string)$option['value'] === (string)$value) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sanitize the fields in each repeatable row, preserving flat option lists.
     *
     * @param array $items
     * @return array
     */
    private function sanitizeRepeatableItems(array $items): array
    {
        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                continue;
            }
            foreach ($item as $key => $value) {
                $items[$index][$key] = $this->sanitizeStringValue($value);
            }
        }
        return $items;
    }

    /**
     * Check whether the class or virtual type resolves to a widget block.
     *
     * @param mixed $type
     * @return bool
     */
    public function isTypeValid($type): bool
    {
        if (!is_string($type) || $type === '') {
            return false;
        }

        $classToValidate = $type;
        if (!class_exists($type)) {
            $classToValidate = $this->objectManagerConfig->getInstanceType($type);
        }

        return is_string($classToValidate)
            && class_exists($classToValidate)
            && is_subclass_of($classToValidate, \Magento\Widget\Block\BlockInterface::class);
    }

    /**
     * Strip scripts and escape the remaining widget text.
     *
     * @param mixed $value
     * @return string
     */
    protected function sanitizeStringValue($value): string
    {
        if (!is_string($value)) {
            return '';
        }
        $stripped = preg_replace(self::SCRIPT_REPLACE_REGEX, '', $value);

        return $this->escaper->escapeHtml($stripped ?? '');
    }
}
