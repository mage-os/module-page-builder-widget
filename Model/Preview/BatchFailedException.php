<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Model\Preview;

use Magento\Framework\Exception\LocalizedException;

/**
 * The storefront was reached, but gave no previews: one widget of the batch may be the reason (a fatal error, "exit",
 * too slow), so the others can be asked for without it.
 */
class BatchFailedException extends LocalizedException
{
}
