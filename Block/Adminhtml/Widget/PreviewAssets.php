<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Block\Adminhtml\Widget;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\Template;
use Magento\Widget\Block\BlockInterface;
use Magento\Framework\View\Asset\Repository;

/**
 * Resolve static assets for a widget preview.
 */
class PreviewAssets extends Template implements BlockInterface
{
    /**
     * @param Repository $assetRepository
     * @param Template\Context $context
     * @param array $data
     */
    public function __construct(
        protected Repository $assetRepository,
        Template\Context $context,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Resolve a configured asset identifier to its public URL.
     *
     * @param string $asset
     * @return string
     * @throws LocalizedException
     */
    public function getAssetUrl($asset): string
    {
        return $this->assetRepository->createAsset($asset)->getUrl();
    }
}
