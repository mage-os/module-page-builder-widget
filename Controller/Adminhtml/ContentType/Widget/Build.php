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

class Build extends \Magento\Backend\App\Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Widget::widget_instance';

    public const SCRIPT_REPLACE_REGEX = '#<script\b[^>]*>.*?</script>#is';

    /**
     * @param Context $context
     * @param Widget $widget
     * @param JsonFactory $jsonFactory
     * @param LayoutInterface $layout
     * @param ObjectManagerInterface $objectManager
     * @param ConfigInterface $objectManagerConfig
     * @param Escaper $escaper
     */
    public function __construct(
        protected Context $context,
        protected Widget $widget,
        protected JsonFactory $jsonFactory,
        protected LayoutInterface $layout,
        protected ObjectManagerInterface $objectManager,
        protected ConfigInterface $objectManagerConfig,
        protected Escaper $escaper
    ) {
        parent::__construct($context);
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
        $widgetTemplate = $params["template"] ?? $widgetConfig["parameters"]["template"]["value"];

        if (!$widgetConfig->getType()) {
            return $this->returnEmptyResult();
        }

        try {
            if ($widgetConfig->getData('previewBlockArguments')) {
                foreach ($widgetConfig->getData('previewBlockArguments') as $key => $argument) {
                    if ($argument["type"] === "object") {
                        $allowedObject = $argument['value'];
                        if (class_exists($allowedObject) || interface_exists($allowedObject)) {
                            $params[$key] = $this->objectManager->get($argument["value"]);
                        } else {
                            $params[$key] = null;
                        }
                    } else {
                        $params[$key] = $argument["value"];
                    }
                }
            }
            if ($widgetConfig->getData('previewBlock')) {
                $type = $widgetConfig->getData('previewBlock');
            }

            $widgetBlock = $this->layout->createBlock($type, 'widgetPreview', ['data' => $params]);
            if ($widgetConfig->getData('previewTemplates')) {
                foreach ($widgetConfig->getData('previewTemplates') as $mainTemplate => $previewTemplate) {
                    if ($mainTemplate === $widgetTemplate) {
                        $widgetBlock->setTemplate($previewTemplate);
                    }
                }
            } else {
                $typePath = explode('\\', $type);
                $moduleTemplate = $typePath[0] . '_' . $typePath[1] . '::widget-preview/'
                    . $widgetConfig["parameters"]["template"]["value"];
                $widgetBlock->setTemplate($moduleTemplate);
            }

            $previewData = [
                'template' => 'MageOS_PageBuilderWidget::preview-assets.phtml'
            ];
            if ($widgetConfig->getData('previewCss')) {
                $previewData['css'] = $widgetConfig->getData('previewCss');
            }
            if ($widgetConfig->getData('previewJs')) {
                $previewData['js'] = $widgetConfig->getData('previewJs');
            }
            $widgetBlock->addChild(
                'previewAssets',
                \MageOS\PageBuilderWidget\Block\Adminhtml\Widget\PreviewAssets::class,
                $previewData
            );
            $widgetPreview = $widgetBlock->toHtml();
        } catch (\Exception $e) {
            return $this->returnEmptyResult();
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
     * Sanitize submitted values according to the widget parameter definitions.
     *
     * @param array $params
     * @param DataObject $widgetConfig
     * @return array
     */
    public function sanitizeWidgetParams(array $params, DataObject $widgetConfig): array
    {
        $paramsConfig = $widgetConfig->getData('parameters');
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
            switch ($paramsConfig[$paramsConfigKey]->getType()) {
                case 'select':
                    $valueFound = false;
                    foreach ($paramsConfig[$paramsConfigKey]['values'] as $valueKey => $valueData) {
                        if ($value === $valueData['value']) {
                            $valueFound = true;
                            break;
                        }
                    }
                    if (!$valueFound) {
                        if (isset($paramsConfig[$paramsConfigKey]['source_model'])) {
                            $paramsConfig[$paramsConfigKey]['values'] = $this->objectManager->get(
                                $paramsConfig[$paramsConfigKey]['source_model']
                            )->toOptionArray();
                        }
                        $params[$key] = $paramsConfig[$paramsConfigKey]['values'][0]['value'];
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
