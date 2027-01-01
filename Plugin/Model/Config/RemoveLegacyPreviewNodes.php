<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Plugin\Model\Config;

use DOMDocument;
use DOMElement;
use Magento\Widget\Model\Config\FileResolver;
use Psr\Log\LoggerInterface;

/**
 * Upgrade guard for widget.xml files written for version 1.x of this module.
 *
 * Up to 1.x the module replaced Magento's widget schema and config converter, and widgets declared their stage preview
 * options as elements of the widget (previewTemplates, previewBlock, previewBlockArguments, previewCss, previewJs).
 * Since 2.0 the options are the data of a hidden "pagebuilder_preview" parameter and Magento's own schema and converter
 * are used, which reject those elements: Magento would stop with "invalid XML" (developer mode) or "Unsupported child
 * xml node" (any mode). This plugin removes the old elements from the files before Magento reads them, and logs which
 * files still use them. The widgets keep working, without their preview options.
 *
 * @deprecated 2.0.0 Only a transition aid: it will be removed in a later major version, together with the support
 *             for the old elements. Move the options to the "pagebuilder_preview" parameter (README, "Stage previews").
 * @see \MageOS\PageBuilderWidget\Model\Preview\PreviewOptions
 */
class RemoveLegacyPreviewNodes
{
    public const LEGACY_NODES = [
        'previewTemplates', 'previewBlock', 'previewBlockArguments', 'previewCss', 'previewJs',
    ];

    /**
     * Constructor
     *
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Removes the preview nodes of versions before 2.0 from the widget.xml files, with a warning
     *
     * @param FileResolver $subject
     * @param mixed $result widget.xml contents by file path (an iterable; checked, it comes from other plugins too)
     * @return mixed
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    public function afterGet(FileResolver $subject, $result)
    {
        if (!is_iterable($result)) {
            return $result;
        }
        $files = [];
        $changed = false;
        foreach ($result as $path => $content) {
            $files[$path] = $content;
            if (!is_string($content) || !$this->mayContainLegacyNodes($content)) {
                continue;
            }
            $stripped = $this->strip($content);
            if ($stripped !== null) {
                $files[$path] = $stripped;
                $changed = true;
                $this->logger->warning(sprintf(
                    'MageOS_PageBuilderWidget: %s declares stage preview options as <previewTemplates>, <previewBlock>,'
                    . ' <previewBlockArguments>, <previewCss> or <previewJs>. Since version 2.0 they are ignored;'
                    . ' declare them in the hidden "pagebuilder_preview" parameter instead (README, "Stage previews").',
                    (string)$path
                ));
            }
        }

        return $changed ? $files : $result;
    }

    /**
     * Whether the file may declare preview options the old way
     *
     * @param string $content
     */
    private function mayContainLegacyNodes(string $content): bool
    {
        foreach (self::LEGACY_NODES as $node) {
            if (str_contains($content, '<' . $node)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Strip
     *
     * @param string $content
     * @return string|null the content without the old preview elements; null when there were none (or the XML can't
     *                     be read: Magento reports that itself)
     */
    public function strip(string $content): ?string
    {
        $document = new DOMDocument();
        $document->preserveWhiteSpace = true;
        $previous = libxml_use_internal_errors(true);
        try {
            if (!$document->loadXML($content)) {
                return null;
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $remove = [];
        foreach ($document->getElementsByTagName('widget') as $widget) {
            if (!$widget->parentNode instanceof DOMElement || $widget->parentNode->nodeName !== 'widgets') {
                continue;
            }
            foreach ($widget->childNodes as $child) {
                if ($child instanceof DOMElement && in_array($child->nodeName, self::LEGACY_NODES, true)) {
                    $remove[] = $child;
                }
            }
        }
        if ($remove === []) {
            return null;
        }
        foreach ($remove as $node) {
            $node->parentNode?->removeChild($node);
        }

        $xml = $document->saveXML();

        return $xml === false ? null : $xml;
    }
}
