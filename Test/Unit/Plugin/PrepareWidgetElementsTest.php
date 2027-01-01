<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Unit\Plugin;

use MageOS\PageBuilderWidget\Plugin\PrepareWidgetElements;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PrepareWidgetElementsTest extends TestCase
{
    /**
     * Clean
     *
     * @param string|null $content
     */
    private function clean(?string $content): ?string
    {
        return (new PrepareWidgetElements())->afterGetContent(null, $content);
    }

    /**
     * Test preview is removed and the directive is restored
     */
    public function testPreviewIsRemovedAndTheDirectiveIsRestored(): void
    {
        $stored = '<div data-content-type="widget" data-appearance="default" content_settings="{&quot;preview&quot;:1}"'
            . ' class="bypass-html-filter">'
            . '{{widget type="X" title="Tom &amp;amp; Jerry &amp;quot;q&amp;quot; &amp;lt;b&amp;gt;"}}</div>';

        $this->assertSame(
            '<div data-content-type="widget" data-appearance="default" class="bypass-html-filter">'
            . '{{widget type="X" title="Tom &amp; Jerry &quot;q&quot; &lt;b&gt;"}}</div>',
            $this->clean($stored)
        );
    }

    /**
     * Test other content is unchanged
     */
    public function testOtherContentIsUnchanged(): void
    {
        $content = '<div data-content-type="text">A &amp;amp; B</div><p>{{widget type="X" title="&amp;amp;"}}</p>';

        $this->assertSame($content, $this->clean($content));
        $this->assertNull($this->clean(null));
        $this->assertSame('', $this->clean(''));
    }

    /**
     * Texts that are not one widget directive
     *
     * @return array<string, array{string}>
     */
    public static function otherTextProvider(): array
    {
        $html = '&lt;img src=x onerror=alert(1)&gt;';

        return [
            'html' => [$html],
            'html after a directive' => ['{{widget type="X"}}' . $html],
            'html before a directive' => [$html . '{{widget type="X"}}'],
            'html between directives' => ['{{widget type="X"}}' . $html . '{{widget type="X"}}'],
            'html after an end inside a value' => ['{{widget type="X" title="}}' . $html . '"}}'],
            'another directive' => ['{{block class="X" title="' . $html . '"}}'],
        ];
    }

    /**
     * Test text that is not one widget directive stays encoded
     *
     * @param string $text
     * @dataProvider otherTextProvider
     */
    #[DataProvider('otherTextProvider')]
    public function testOtherTextInAWidgetElementStaysEncoded(string $text): void
    {
        $content = '<div data-content-type="widget">' . $text . '</div>';

        $this->assertSame($content, $this->clean($content));
    }

    /**
     * Test large directives, and values with a single brace, are restored
     */
    public function testLargeDirectivesAndValuesWithABraceAreRestored(): void
    {
        $long = str_repeat('a &amp;amp; b ', 20000);
        $element = static fn(string $text): string => '<div data-content-type="widget">' . $text . '</div>';

        $this->assertSame(
            $element("\n" . '{{widget type="X" a="{b}" title="' . str_replace('&amp;amp;', '&amp;', $long) . '"}} '),
            $this->clean($element("\n" . '{{widget type="X" a="{b}" title="' . $long . '"}} '))
        );
    }

    /**
     * Test product and category attributes are prepared before the template filter
     */
    public function testProductAndCategoryAttributesArePreparedBeforeTheTemplateFilter(): void
    {
        $plugin = new PrepareWidgetElements();
        $stored = '<div data-content-type="widget">{{widget type="X" title="Tom &amp;amp; Jerry"}}</div>';
        $expected = '<div data-content-type="widget">{{widget type="X" title="Tom &amp; Jerry"}}</div>';

        $expectedArguments = [null, $expected, 'description'];
        $this->assertSame($expectedArguments, $plugin->beforeProductAttribute(null, null, $stored, 'description'));
        $this->assertSame($expectedArguments, $plugin->beforeCategoryAttribute(null, null, $stored, 'description'));
        $this->assertSame([null, 12.5, 'price'], $plugin->beforeProductAttribute(null, null, 12.5, 'price'));
    }
}
