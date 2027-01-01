<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Model\Preview;

use Magento\Framework\DataObject;
use Magento\Framework\View\Element\Template;
use Magento\Widget\Block\BlockInterface;
use Magento\Widget\Model\Template\Filter;

/**
 * The storefront widget filter, plus the preview options a widget may declare in widget.xml (templates, block,
 * arguments, objects, css, js of its hidden "pagebuilder_preview" parameter, see PreviewOptions). Without them a widget
 * is rendered exactly as on the storefront.
 */
class WidgetFilter extends Filter
{
    /**
     * Stateless; created here so the parent's long constructor doesn't have to be repeated
     *
     * @var PreviewOptions|null
     */
    private ?PreviewOptions $previewOptions = null;

    /** @var list<string> */
    private array $previewCss = [];

    /** @var list<string> */
    private array $previewJs = [];

    /** @var \Throwable|null */
    private ?\Throwable $previewError = null;

    /**
     * Forgets the assets and the error of the previous widget
     */
    public function resetPreview(): void
    {
        $this->previewError = null;
        $this->previewCss = [];
        $this->previewJs = [];
    }

    /**
     * The CSS and JS the rendered previews asked for
     *
     * @return array{css: list<string>, js: list<string>} asset URLs of the widgets rendered since the last reset
     */
    public function getPreviewAssets(): array
    {
        return [
            'css' => array_values(array_unique($this->previewCss)),
            'js' => array_values(array_unique($this->previewJs)),
        ];
    }

    /**
     * The error that kept the widget from being rendered since the last reset
     */
    public function getPreviewError(): ?\Throwable
    {
        return $this->previewError;
    }

    /**
     * Generate widget
     *
     * An error is kept for getPreviewError(). Magento's filter would put its message in place of the widget, and would
     * take the next widgets for nested ones (its depth counter is not set back).
     *
     * @param string[] $construction
     * @return string
     */
    public function generateWidget($construction)
    {
        try {
            return $this->renderWidget($construction);
        } catch (\Throwable $e) {
            $this->previewError = $e;

            return '';
        }
    }

    /**
     * The widget with its preview options applied
     *
     * @param string[] $construction
     * @return string
     */
    private function renderWidget(array $construction)
    {
        $params = $this->getParameters($construction[2]);
        $type = is_string($params['type'] ?? null) ? $params['type'] : '';
        if ($type === '' || $this->_widget->getWidgetByClassType($type) === null) {
            return parent::generateWidget($construction);
        }
        $config = $this->_widget->getConfigAsObject($type);
        $options = $this->getPreviewOptionsReader()->get($config);
        $this->collectAssets($options);

        $previewTemplate = $this->findPreviewTemplate($options['templates'], $config, $params);
        $previewBlock = $options['block'];
        if (!$this->getPreviewOptionsReader()->changesBlock($options)) {
            return parent::generateWidget($construction);
        }

        /** @var int|null $storeId set by setStoreId() (null until then) */
        $storeId = $this->_storeId;
        if ($storeId !== null && !isset($params['store_id'])) {
            $params['store_id'] = $storeId;
        }
        unset($params[PreviewOptions::PARAMETER]);
        $params = $this->applyPreviewBlockArguments($options, $params);
        /** @var class-string<\Magento\Framework\View\Element\BlockInterface> $blockClass declared in widget.xml */
        $blockClass = $previewBlock !== '' ? $previewBlock : $type;
        $block = $this->_layout->createBlock($blockClass, '', ['data' => $params]);
        if (!$block instanceof BlockInterface) {
            return '';
        }
        if ($previewTemplate !== null && $block instanceof Template) {
            // the preview template replaces the widget's own one on a block that already exists (the widget's block
            // class decides which template is its own), so the setter is the only way
            $widgetTemplate = $block->getTemplate();
            $block->setTemplate($previewTemplate); // @phpstan-ignore bitExpertMagento.setTemplateDisallowedForBlock
            if (!$block->getTemplateFile()) {
                // a preview template made for another area (older versions rendered previews in the admin)
                $block->setTemplate($widgetTemplate); // @phpstan-ignore bitExpertMagento.setTemplateDisallowedForBlock
            }
        }

        return $block->toHtml();
    }

    /**
     * The preview template for the widget's template, if one is declared
     *
     * @param array<string,string> $templates preview template per widget template
     * @param DataObject $config
     * @param array<string,mixed> $params
     */
    private function findPreviewTemplate(array $templates, DataObject $config, array $params): ?string
    {
        if ($templates === []) {
            return null;
        }
        $template = $params['template'] ?? null;
        if (!is_string($template) || $template === '') {
            $parameters = $config->getData('parameters');
            $default = is_array($parameters) ? ($parameters['template'] ?? null) : null;
            $template = $default instanceof DataObject ? $default->getData('value') : null;
        }
        if (!is_string($template) || $template === '') {
            return null;
        }

        return $templates[$template] ?? null;
    }

    /**
     * The block data with the preview block arguments applied
     *
     * @param array{arguments:array<string,mixed>,objects:array<string,string>} $options
     * @param array<string,mixed> $params
     * @return array<string, mixed>
     */
    private function applyPreviewBlockArguments(array $options, array $params): array
    {
        foreach ($options['arguments'] as $key => $value) {
            $params[$key] = $value;
        }
        foreach ($options['objects'] as $key => $class) {
            // the parent's constructor takes no object manager, and the classes are named in widget.xml
            // phpcs:ignore Magento2.Classes.DiscouragedDependencies
            $params[$key] = class_exists($class) || interface_exists($class)
                ? \Magento\Framework\App\ObjectManager::getInstance()->get($class)
                : null;
        }

        return $params;
    }

    /**
     * Remembers the CSS and JS of a widget's preview options
     *
     * @param array{css:string,js:string} $options
     */
    private function collectAssets(array $options): void
    {
        if ($options['css'] !== '') {
            $this->previewCss[] = $this->_assetRepo->getUrl($options['css']);
        }
        if ($options['js'] !== '') {
            $this->previewJs[] = $this->_assetRepo->getUrl($this->toAssetId($options['js']));
        }
    }

    /**
     * The reader of the widgets' preview options
     */
    private function getPreviewOptionsReader(): PreviewOptions
    {
        return $this->previewOptions ??= new PreviewOptions();
    }

    /**
     * To asset id
     *
     * A RequireJS module name (Vendor_Module/js/file, the format of earlier versions) or an asset id
     * (Vendor_Module::js/file.js) as asset id.
     *
     * @param string $js
     */
    private function toAssetId(string $js): string
    {
        if (!str_contains($js, '::') && preg_match('#^([A-Za-z0-9]+_[A-Za-z0-9]+)/(.+)$#', $js, $matches)) {
            $js = $matches[1] . '::' . $matches[2];
        }

        return str_ends_with($js, '.js') ? $js : $js . '.js';
    }
}
