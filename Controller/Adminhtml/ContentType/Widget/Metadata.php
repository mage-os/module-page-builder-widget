<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Controller\Adminhtml\ContentType\Widget;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Widget\Model\WidgetFactory;

/**
 * The widget types for the CMS Widget element (requested with POST by widget-builder.js).
 */
class Metadata extends \Magento\Backend\App\AbstractAction implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Widget::widget_instance';

    /**
     * Constructor
     *
     * @param WidgetFactory $widgetFactory
     * @param Context $context
     */
    public function __construct(
        protected WidgetFactory $widgetFactory,
        Context $context
    ) {
        parent::__construct($context);
    }

    /**
     * The widgets the CMS Widget element can insert, as JSON
     */
    public function execute()
    {
        $widgetChooserConfig = $this->getAvailableWidgets();
        return $this->resultFactory->create(ResultFactory::TYPE_JSON)->setData($widgetChooserConfig);
    }

    /**
     * Return array of available widgets based on configuration
     *
     * @return list<array<string, mixed>>
     */
    protected function getAvailableWidgets(): array
    {
        $result = array_values($this->widgetFactory->create()->getWidgetsArray());
        array_unshift($result, [
            'type' => '',
            'code' => '',
            'name' => __('-- Please Select --'),
            'description' => ''
        ]);

        return $result;
    }
}
