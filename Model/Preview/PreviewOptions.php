<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Model\Preview;

use Magento\Framework\DataObject;

/**
 * Reads the stage preview options of a widget from its hidden "pagebuilder_preview" parameter.
 *
 * The options are declared with Magento's own widget schema, as the data of a hidden block parameter:
 * ```xml
 * <parameter name="pagebuilder_preview" xsi:type="block" visible="false">
 *     <block class="MageOS\PageBuilderWidget\Block\Adminhtml\Widget\PreviewOptions">
 *         <data>
 *             <item name="templates" xsi:type="array">
 *                 <item name="Vendor_Module::widget/slider.phtml"
 *                       xsi:type="string">Vendor_Module::widget/slider-preview.phtml</item>
 *             </item>
 *             <item name="block" xsi:type="string">Vendor\Module\Block\Widget\SliderPreview</item>
 *             <item name="arguments" xsi:type="array">
 *                 <item name="show_first_slide" xsi:type="string">1</item>
 *             </item>
 *             <item name="objects" xsi:type="array">
 *                 <item name="viewModel" xsi:type="string">Vendor\Module\ViewModel\SliderPreview</item>
 *             </item>
 *             <item name="css" xsi:type="string">Vendor_Module::css/slider-preview.css</item>
 *             <item name="js" xsi:type="string">Vendor_Module::js/slider-preview.js</item>
 *         </data>
 *     </block>
 * </parameter>
 * ```
 * Every option is optional. Values of the wrong type are ignored.
 */
class PreviewOptions
{
    /** Name of the widget parameter that holds the preview options; never part of a directive */
    public const PARAMETER = 'pagebuilder_preview';

    /**
     * Get
     *
     * @param DataObject $widgetConfig
     * @return array{
     *     templates: array<string, string>,
     *     block: string,
     *     arguments: array<string, string|array<mixed>>,
     *     objects: array<string, string>,
     *     css: string,
     *     js: string
     * }
     */
    public function get(DataObject $widgetConfig): array
    {
        $data = $this->readData($widgetConfig);

        return [
            'templates' => $this->stringMap($data['templates'] ?? null),
            'block' => $this->string($data['block'] ?? null),
            'arguments' => $this->arguments($data['arguments'] ?? null),
            'objects' => $this->stringMap($data['objects'] ?? null),
            'css' => $this->string($data['css'] ?? null),
            'js' => $this->string($data['js'] ?? null),
        ];
    }

    /**
     * Whether the widget changes its block, template or block data for the preview
     *
     * @param array<string,mixed> $options the result of get()
     * @return bool
     */
    public function changesBlock(array $options): bool
    {
        return $options['templates'] !== [] || $options['block'] !== ''
            || $options['arguments'] !== [] || $options['objects'] !== [];
    }

    /**
     * The data of the preview options parameter's block
     *
     * @param DataObject $widgetConfig
     * @return array<mixed> the data of the parameter's block, as Magento's widget config converter read it
     */
    private function readData(DataObject $widgetConfig): array
    {
        $parameters = $widgetConfig->getData('parameters');
        $parameter = is_array($parameters) ? ($parameters[self::PARAMETER] ?? null) : null;
        if ($parameter instanceof DataObject) {
            $helper = $parameter->getData('helper_block');
        } elseif (is_array($parameter)) {
            // the raw config, before Widget::getConfigAsObject() made objects of it
            $helper = $parameter['helper_block'] ?? null;
        } else {
            return [];
        }
        if ($helper instanceof DataObject) {
            return $helper->getData();
        }

        return is_array($helper) && is_array($helper['data'] ?? null) ? $helper['data'] : [];
    }

    /**
     * The value as a string (empty for anything else)
     *
     * @param mixed $value
     */
    private function string(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    /**
     * The value as a map of strings (other entries dropped)
     *
     * @param mixed $value
     * @return array<string, string>
     */
    private function stringMap(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $map = [];
        foreach ($value as $key => $item) {
            $item = $this->string($item);
            if ($item !== '' && (string)$key !== '') {
                $map[(string)$key] = $item;
            }
        }

        return $map;
    }

    /**
     * The preview block arguments: strings or arrays
     *
     * @param mixed $value
     * @return array<string, string|array<mixed>>
     */
    private function arguments(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $arguments = [];
        foreach ($value as $key => $item) {
            if ((string)$key === '') {
                continue;
            }
            if (is_string($item) || is_array($item)) {
                // an empty item comes out of the converter as an empty array: keep it as an empty value
                $arguments[(string)$key] = $item === [] ? '' : $item;
            }
        }

        return $arguments;
    }
}
