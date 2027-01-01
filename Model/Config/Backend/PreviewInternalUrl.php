<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Model\Config\Backend;

use MageOS\PageBuilderWidget\Model\Preview\InternalUrlValidator;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;

/**
 * "Storefront URL for Widget Previews": saved trimmed and without a trailing slash, refused unless it is an http or
 * https URL (see InternalUrlValidator). Empty means the store view's own base URL.
 */
class PreviewInternalUrl extends Value
{
    /**
     * Constructor
     *
     * @param Context $context
     * @param Registry $registry
     * @param ScopeConfigInterface $config
     * @param TypeListInterface $cacheTypeList
     * @param InternalUrlValidator $validator
     * @param AbstractResource|null $resource
     * @param AbstractDb<Value>|null $resourceCollection
     * @param array<string,mixed> $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        private readonly InternalUrlValidator $validator,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    /**
     * Normalizes the value and refuses URLs the admin must not send requests to
     *
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $value = rtrim(trim((string)$this->getValue()), '/');
        if ($value !== '' && !$this->validator->isValid($value)) {
            throw new LocalizedException(__(
                'The Storefront URL for Widget Previews must be an http:// or https:// URL with a host name, for '
                . 'example http://127.0.0.1, and nothing after the path.'
            ));
        }
        $this->setValue($value);

        return parent::beforeSave();
    }
}
