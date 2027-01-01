<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Unit\Plugin;

use MageOS\PageBuilderWidget\Plugin\EncodeWidgetDirectiveValues;
use Magento\Framework\Escaper;
use Magento\Framework\Filter\Template\Tokenizer\Parameter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EncodeWidgetDirectiveValuesTest extends TestCase
{
    /**
     * Encode
     *
     * @param array<string|int,mixed> $params
     * @return array<string|int, mixed>
     */
    private function encode(array $params): array
    {
        return (new EncodeWidgetDirectiveValues(new Escaper()))->encode($params);
    }

    /**
     * Values provider
     *
     * @return array<string, array<int, mixed>>
     */
    public static function valuesProvider(): array
    {
        return [
            'percent sequence' => ['100%25 off %41', '100%25 off %41'],
            'link with %20' => ['https://example.com/a%20b?q=a%26b', 'https://example.com/a%20b?q=a%26b'],
            'braces and quotes' => ['Use {{this}} "q" <b>', 'Use {{this}} &quot;q&quot; &lt;b&gt;'],
            'media directive in multi-line html' => [
                "<p>A</p>\r\n<p><img src=\"{{media url=\"a.jpg\"}}\"></p>",
                "&lt;p&gt;A&lt;/p&gt;\r\n"
                . "&lt;p&gt;&lt;img src=&quot;{{media url=&quot;a.jpg&quot;}}&quot;&gt;&lt;/p&gt;",
            ],
            'multi-line text with quotes' => ["Say \"hi\"\nand 's'", "Say &quot;hi&quot;\nand &#039;s&#039;"],
            'already escaped (CMS Widget element)' => ['{x} &quot;q&quot; &amp; 50%', '{x} &quot;q&quot; &amp; 50%'],
        ];
    }

    /**
     * Test values that the parser would change are encoded
     *
     * The parser url-decodes the parameter: the widget gets the value escaped once, like any other value, and nothing
     * in the directive can end the value or the directive.
     *
     * @param string $value
     * @param string $received
     * @dataProvider valuesProvider
     */
    #[DataProvider('valuesProvider')]
    public function testValuesThatTheParserWouldChangeAreEncoded(string $value, string $received): void
    {
        $encoded = $this->encode(['v' => $value])['v'];

        $this->assertDoesNotMatchRegularExpression('/[{}"\s<>&\'%](?![0-9A-F]{2})/', $encoded);
        $this->assertSame($received, rawurldecode($encoded));
    }

    /**
     * Values provider: as entered, as the widget receives them
     *
     * @return array<string, array{string, string}>
     */
    public static function parserProvider(): array
    {
        return [
            'dollar at the start' => ['$100 off', '&#36;100 off'],
            'dollar later' => ['From $100', 'From $100'],
            'dollar and braces' => ['$5 {x}', '&#36;5 {x}'],
            'backslash at the end' => ['C:\\dir\\', 'C:\\dir\\'],
            'two backslashes' => ['a\\\\b', 'a\\\\b'],
            'backslash before a quote' => ['a\\"b', 'a\\&quot;b'],
            'percent' => ['50% off', '50% off'],
        ];
    }

    /**
     * Test Magento's directive parser gives the widget the entered value, and the parameter after it
     *
     * @param string $value
     * @param string $received
     * @dataProvider parserProvider
     */
    #[DataProvider('parserProvider')]
    public function testTheParserReadsTheValueAsEntered(string $value, string $received): void
    {
        $encoded = $this->encode(['v' => $value])['v'];
        $tokenizer = new Parameter();
        $tokenizer->setString(' v="' . $encoded . '" next="x"');

        $this->assertSame(['v' => $received, 'next' => 'x'], $tokenizer->tokenize());
    }

    /**
     * Test other values are left to magento
     */
    public function testOtherValuesAreLeftToMagento(): void
    {
        $params = [
            'text' => "Tom & Jerry \"q\" 's' <b>",
            'conditions' => '{a}%',
            'rows' => [['text' => '{a}%']],
            'number' => 1,
            'empty' => null,
            'blank' => '',
        ];

        $this->assertSame($params, $this->encode($params));
    }

    /**
     * Test the preview options parameter is never part of a directive
     */
    public function testThePreviewOptionsParameterIsNeverPartOfADirective(): void
    {
        $widget = $this->createStub(\Magento\Widget\Model\Widget::class);
        [$type, $params, $asIs] = (new EncodeWidgetDirectiveValues(new Escaper()))->beforeGetWidgetDeclaration(
            $widget,
            'Vendor\\Module\\Block\\Widget',
            ['title' => 'T', 'pagebuilder_preview' => '', 'rows' => ['x']],
            false
        );

        $this->assertSame('Vendor\\Module\\Block\\Widget', $type);
        $this->assertSame(['title' => 'T', 'rows' => ['x']], $params);
        $this->assertFalse($asIs);
    }
}
