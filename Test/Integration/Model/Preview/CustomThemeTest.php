<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Integration\Model\Preview;

use MageOS\PageBuilderWidget\Model\Preview\CustomTheme;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The dates of a custom theme, as the admin forms have them
 *
 * @magentoAppArea adminhtml
 */
class CustomThemeTest extends TestCase
{
    /**
     * Dates provider: admin language, date format, days from today of "from" and "to", whether the theme is used
     *
     * @return array<string, array{string, string, int|null, int|null, bool}>
     */
    public static function datesProvider(): array
    {
        return [
            'no dates' => ['en_US', 'Y-m-d', null, null, true],
            'saved: in range' => ['en_US', 'Y-m-d', -40, 40, true],
            'saved: not yet' => ['en_US', 'Y-m-d', 40, null, false],
            'saved: over' => ['en_US', 'Y-m-d', null, -40, false],
            'saved with a time: over' => ['en_US', 'Y-m-d 00:00:00', null, -40, false],
            'changed, US format: in range' => ['en_US', 'm/d/Y', -40, 40, true],
            'changed, US format: not yet' => ['en_US', 'm/d/Y', 40, null, false],
            'changed, UK format: in range' => ['en_GB', 'd/m/Y', -40, 40, true],
            'changed, UK format: not yet' => ['en_GB', 'd/m/Y', 40, null, false],
            'changed, UK format: over' => ['en_GB', 'd/m/Y', null, -40, false],
            'saved, UK admin: over' => ['en_GB', 'Y-m-d', null, -40, false],
        ];
    }

    /**
     * Test the theme is used only between its dates
     *
     * @param string $locale
     * @param string $format
     * @param int|null $from
     * @param int|null $to
     * @param bool $isUsed
     * @dataProvider datesProvider
     */
    #[DataProvider('datesProvider')]
    public function testTheThemeIsUsedBetweenItsDates(
        string $locale,
        string $format,
        ?int $from,
        ?int $to,
        bool $isUsed
    ): void {
        $objectManager = Bootstrap::getObjectManager();
        $resolver = $objectManager->get(ResolverInterface::class);
        $store = $objectManager->get(StoreManagerInterface::class)->getStore(1);
        $date = static fn(?int $days): string => $days === null
            ? ''
            : (new \DateTimeImmutable())->modify(sprintf('%+d days', $days))->format($format);
        $before = $resolver->getLocale();
        $resolver->setLocale($locale);
        try {
            $themeId = $objectManager->create(CustomTheme::class)->getActiveId($store, 3, $date($from), $date($to));
        } finally {
            $resolver->setLocale($before);
        }

        $this->assertSame($isUsed ? 3 : 0, $themeId);
    }
}
