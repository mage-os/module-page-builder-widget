<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Integration\Fixture;

use Magento\Cms\Api\BlockRepositoryInterface;
use Magento\Cms\Model\Block;
use Magento\Cms\Model\BlockFactory;
use Magento\Framework\DataObject;
use Magento\TestFramework\Fixture\RevertibleDataFixtureInterface;

/**
 * A CMS block in all store views. Magento has a fixture for blocks since 2.4.8 only.
 */
class CmsBlock implements RevertibleDataFixtureInterface
{
    /**
     * @param BlockFactory $blockFactory
     * @param BlockRepositoryInterface $blockRepository
     */
    public function __construct(
        private readonly BlockFactory $blockFactory,
        private readonly BlockRepositoryInterface $blockRepository
    ) {
    }

    /**
     * Create the block
     *
     * @param array<string, mixed> $data
     * @return DataObject
     */
    public function apply(array $data = []): DataObject
    {
        $block = $this->blockFactory->create();
        $block->setData($data + [
            'identifier' => uniqid('mageos-pbw-block-'),
            'title' => 'PBW block',
            'content' => 'PBW block',
            'is_active' => true,
            'stores' => [0],
        ]);
        $this->blockRepository->save($block);

        return $block;
    }

    /**
     * Delete the block
     *
     * @param DataObject $data
     * @return void
     */
    public function revert(DataObject $data): void
    {
        if ($data instanceof Block) {
            $this->blockRepository->deleteById($data->getId());
        }
    }
}
