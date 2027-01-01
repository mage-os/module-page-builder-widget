<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Unit\Model\Preview;

use MageOS\PageBuilderWidget\Model\Preview\InternalUrlValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The admin sends its preview requests to the internal URL: only http(s) URLs with a host are accepted.
 */
class InternalUrlValidatorTest extends TestCase
{
    /**
     * URLs and whether they are accepted
     *
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function urls(): array
    {
        return [
            'http IP' => ['http://127.0.0.1', true],
            'https host with port and path' => ['https://web:8443/shop', true],
            'upper-case scheme' => ['HTTP://web', true],
            'file' => ['file:///etc/passwd', false],
            'gopher' => ['gopher://127.0.0.1:6379/_', false],
            'no scheme' => ['127.0.0.1', false],
            'scheme-relative' => ['//web', false],
            'user and password' => ['http://user:secret@web', false],
            'query' => ['http://web/?a=1', false],
            'fragment' => ['http://web/#x', false],
            'not a URL' => ['http://', false],
        ];
    }

    /**
     * Test only http(s) URLs with a host and nothing after the path are valid
     *
     * @param string $url
     * @param bool $valid
     * @dataProvider urls
     */
    #[DataProvider('urls')]
    public function testOnlyHttpUrlsWithAHostAreValid(string $url, bool $valid): void
    {
        $this->assertSame($valid, (new InternalUrlValidator())->isValid($url));
    }
}
