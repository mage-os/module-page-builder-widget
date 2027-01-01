<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Model\Preview;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime\Filter\Date;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Api\Data\StoreInterface;

/**
 * The custom theme of a page, product or category: like the storefront, only between its "from" and "to" dates.
 */
class CustomTheme
{
    /**
     * Constructor
     *
     * @param TimezoneInterface $localeDate
     * @param Date $dateFilter
     */
    public function __construct(
        private readonly TimezoneInterface $localeDate,
        private readonly Date $dateFilter
    ) {
    }

    /**
     * The id of the theme when it is used today in the store view, otherwise 0 (the theme of the store view)
     *
     * @param StoreInterface $store
     * @param int $themeId
     * @param string $from
     * @param string $to
     */
    public function getActiveId(StoreInterface $store, int $themeId, string $from, string $to): int
    {
        if ($themeId <= 0) {
            return 0;
        }
        $isActive = $this->localeDate->isScopeDateInInterval(
            (int)$store->getId(),
            $this->normalize($from),
            $this->normalize($to)
        );

        return $isActive ? $themeId : 0;
    }

    /**
     * The date as Magento saves it
     *
     * The form has a saved date as `Y-m-d`, and a date changed since in the format of the admin's language.
     *
     * @param string $date
     */
    private function normalize(string $date): ?string
    {
        $date = trim($date);
        if ($date === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $date, $match) === 1) {
            return $match[0];
        }
        try {
            return (string)$this->dateFilter->filter($date);
        } catch (LocalizedException $e) {
            return null; // not a date: the form can't be saved with it
        }
    }
}
