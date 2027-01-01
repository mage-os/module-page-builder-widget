<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Unit\Model\Preview;

use MageOS\PageBuilderWidget\Model\Preview\DirectiveValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DirectiveValidatorTest extends TestCase
{
    /**
     * Directives
     *
     * @return array<string, array{0: mixed, 1: bool}>
     */
    public static function directives(): array
    {
        return [
            'widget' => ['{{widget type="Vendor\Module\Block\Widget" title="A %7B b %7D"}}', true],
            'widget with whitespace around' => ["  {{widget type=\"X\"}}\n", true],
            'other directive' => ['{{block id="footer"}}', false],
            'config directive' => ['{{config path="web/secure/base_url"}}', false],
            'widget and more' => ['{{widget type="X"}}{{block id="y"}}', false],
            'text around' => ['<p>x</p>{{widget type="X"}}', false],
            'nested directive' => ['{{widget type="X" title="{{config path="a"}}"}}', false],
            'single braces' => ['{{widget type="X" title="a {b} c"}}', true],
            'braces next to the end' => ['{{widget type="X" title="{b}}}', false],
            'directive after a brace' => ['{{widget type="X" title="{{{config path=1}}"}}', false],
            'long' => ['{{widget type="X" title="' . str_repeat('a {b} ', 40000) . '"}}', true],
            'too long' => ['{{widget type="X" title="' . str_repeat('a', 262144) . '"}}', false],
            'not a string' => [['{{widget type="X"}}'], false],
        ];
    }

    /**
     * Test only single widget directives are valid
     *
     * @param mixed $directive
     * @param bool $valid
     * @dataProvider directives
     */
    #[DataProvider('directives')]
    public function testOnlySingleWidgetDirectivesAreValid(mixed $directive, bool $valid): void
    {
        $this->assertSame($valid, (new DirectiveValidator())->isValid($directive));
    }

    /**
     * Test preview ids
     */
    public function testPreviewIds(): void
    {
        $validator = new DirectiveValidator();
        $this->assertTrue($validator->isValidId('w12'));
        $this->assertFalse($validator->isValidId('a b'));
        $this->assertFalse($validator->isValidId('"><x'));
    }
}
