<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Unit\Model\Preview;

use Magento\Framework\Exception\LocalizedException;
use MageOS\PageBuilderWidget\Model\Preview\ResponseParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ResponseParserTest extends TestCase
{
    // phpcs:disable Generic.Files.LineLength.TooLong -- a storefront page as the parser receives it
    private const PAGE = <<<'HTML'
<!doctype html>
<html><head>
<meta charset="utf-8"/>
<script src="https://shop.test/static/requirejs/require.js"></script>
<script>var x = '<link rel="stylesheet" href="https://evil.test/x.css">';</script>
<link rel="stylesheet" type="text/css" media="all" href="https://shop.test/static/css/styles-m.css" />
<link rel="stylesheet" media="screen and (min-width: 768px)" href="https://shop.test/static/css/styles-l.css" />
<link rel="preload" as="font" crossorigin="anonymous" href="https://shop.test/static/fonts/a.woff2" />
<link rel="preload" as="script" href="https://shop.test/static/x.js" />
<link rel="icon" href="https://shop.test/favicon.ico" />
<style>.a{color:red}</style>
</head>
<body data-container="body" class="cms-page page-layout-1column">
<script type="application/json" id="mageos-pbw-preview-abc">{"w1":{"html":"<p>Hi<\/p>","css":[],"js":[],"error":false}}</script>
</body></html>
HTML;
    // phpcs:enable Generic.Files.LineLength.TooLong

    /**
     * Test reads styles body classes and items
     */
    public function testReadsStylesBodyClassesAndItems(): void
    {
        $result = (new ResponseParser())->parse(self::PAGE, 'abc');

        $this->assertStringContainsString('styles-m.css', $result['head']);
        $this->assertStringContainsString('min-width: 768px', $result['head']);
        $this->assertStringContainsString('a.woff2', $result['head']);
        $this->assertStringContainsString('.a{color:red}', $result['head']);
        $this->assertStringNotContainsString('script', $result['head']);
        $this->assertStringNotContainsString('evil.test', $result['head']);
        $this->assertStringNotContainsString('x.js', $result['head']);
        $this->assertStringNotContainsString('favicon', $result['head']);
        $this->assertSame('cms-page page-layout-1column', $result['body_class']);
        $this->assertSame('<p>Hi</p>', $result['items']['w1']['html']);
    }

    /**
     * Style sheets that a script would switch on once loaded are switched on: previews run no scripts
     *
     * @param string $link
     * @param string $expected
     * @dataProvider asynchronousStyleProvider
     */
    #[DataProvider('asynchronousStyleProvider')]
    public function testAsynchronousStylesAreApplied(string $link, string $expected): void
    {
        $head = (new ResponseParser())->getHeadStyles('<html><head>' . $link . '</head></html>');

        $this->assertSame($expected, $head);
    }

    /**
     * Link of the page, link of the preview
     *
     * @return iterable<string, array{string, string}>
     */
    public static function asynchronousStyleProvider(): iterable
    {
        yield 'critical path' => [
            '<link rel="stylesheet" media="print" onload="this.onload=null;this.media=\'all\'" href="a.css">',
            '<link rel="stylesheet" media="all" href="a.css">',
        ];
        yield 'critical path, escaped, with a media query' => [
            '<link rel="stylesheet" media="print" onload="this.onload=null;this.media=&#039;screen and '
                . '(min-width: 768px)&#039;" href="b.css">',
            '<link rel="stylesheet" media="screen and (min-width: 768px)" href="b.css">',
        ];
        yield 'preload' => [
            '<link rel="preload" as="style" onload="this.onload=null;this.rel=\'stylesheet\'" href="c.css">',
            '<link rel="stylesheet" as="style" href="c.css">',
        ];
        yield 'print styles stay print styles' => [
            '<link rel="stylesheet" media="print" href="print.css">',
            '<link rel="stylesheet" media="print" href="print.css">',
        ];
    }

    /**
     * The previews of a stage with many widgets are longer than pcre.backtrack_limit (1000000 by default)
     */
    public function testReadsPreviewsLongerThanTheBacktrackLimit(): void
    {
        $html = str_repeat('a', 3 * (int)ini_get('pcre.backtrack_limit'));
        $page = str_replace('Hi', $html, self::PAGE);

        $result = (new ResponseParser())->parse($page, 'abc');

        $this->assertSame('<p>' . $html . '</p>', $result['items']['w1']['html']);
    }

    /**
     * Test rejects the previews of another batch
     */
    public function testRejectsThePreviewsOfAnotherBatch(): void
    {
        $this->expectException(LocalizedException::class);
        (new ResponseParser())->parse(self::PAGE, 'other');
    }
}
