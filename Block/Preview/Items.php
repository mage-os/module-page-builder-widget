<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Block\Preview;

use Magento\Framework\View\Element\Template;
use MageOS\PageBuilderWidget\Model\Preview\Batch;
use MageOS\PageBuilderWidget\Model\Preview\WidgetFilterFactory;
use Psr\Log\LoggerInterface;

/**
 * Renders the widget directives of a preview batch, each one as on the storefront, and prints them as JSON for the
 * admin (which shows each one in its own frame with the head of this page).
 */
class Items extends Template
{
    /**
     * Constructor
     *
     * @param Template\Context $context
     * @param Batch $batch
     * @param WidgetFilterFactory $filterFactory
     * @param LoggerInterface $logger
     * @param array<string,mixed> $data
     */
    public function __construct(
        Template\Context $context,
        private readonly Batch $batch,
        private readonly WidgetFilterFactory $filterFactory,
        private readonly LoggerInterface $logger,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * The marker that separates the previews in the page
     */
    public function getMarker(): string
    {
        return $this->batch->getMarker();
    }

    /**
     * Each directive of the batch rendered, with its CSS and JS
     *
     * @return array<string, array{html: string, css: list<string>, js: list<string>, error: bool}>
     */
    public function renderItems(): array
    {
        $filter = $this->filterFactory->create();
        $filter->setStoreId((int)$this->_storeManager->getStore()->getId());
        $items = [];
        foreach ($this->batch->getDirectives() as $id => $directive) {
            $filter->resetPreview();
            try {
                $html = (string)$filter->filter($directive);
                $error = $filter->getPreviewError();
            } catch (\Throwable $e) {
                $error = $e;
            }
            if ($error !== null) {
                $this->logger->error(
                    'MageOS_PageBuilderWidget: unable to render the preview of ' . $directive . ': '
                    . $error->getMessage(),
                    ['exception' => $error]
                );
                $html = '';
            }
            $items[$id] = ['html' => $html, 'error' => $error !== null] + $filter->getPreviewAssets();
        }

        return $items;
    }
}
