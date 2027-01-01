<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Unit\Block\Adminhtml\Widget;

use MageOS\PageBuilderWidget\Block\Adminhtml\Widget\PreviewOptions;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\Framework\Data\Form\Element\Hidden;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\TestCase;

/**
 * The hidden "pagebuilder_preview" field is removed from the widget forms, so it is never posted.
 */
#[\PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations]
class PreviewOptionsTest extends TestCase
{
    /**
     * Block
     *
     * @param string $fieldsetId
     */
    private function block(string $fieldsetId): PreviewOptions
    {
        /** @var PreviewOptions $block */
        $block = (new ObjectManager($this))->getObject(PreviewOptions::class);
        $block->setData('fieldset_id', $fieldsetId);

        return $block;
    }

    /**
     * Test the field is removed from its fieldset
     */
    public function testTheFieldIsRemovedFromItsFieldset(): void
    {
        $element = $this->createMock(Hidden::class);
        $element->method('getId')->willReturn('options_fieldset_pagebuilder_preview');
        $fieldset = $this->createMock(Fieldset::class);
        $fieldset->expects($this->once())->method('removeField')->with('options_fieldset_pagebuilder_preview');
        $form = $this->createMock(Form::class);
        $form->method('getElement')->with('options_fieldset')->willReturn($fieldset);
        $element->method('getForm')->willReturn($form);

        $this->assertSame($element, $this->block('options_fieldset')->prepareElementHtml($element));
    }

    /**
     * Test the fieldset is found among the form elements when it is not indexed
     */
    public function testTheFieldsetIsFoundAmongTheFormElementsWhenItIsNotIndexed(): void
    {
        $element = $this->createMock(Hidden::class);
        $element->method('getId')->willReturn('f_pagebuilder_preview');
        $fieldset = $this->createMock(Fieldset::class);
        $fieldset->method('getId')->willReturn('f');
        $fieldset->expects($this->once())->method('removeField')->with('f_pagebuilder_preview');
        $form = $this->createMock(Form::class);
        $form->method('getElement')->willReturn(null);
        $form->method('getElements')->willReturn([$fieldset]);
        $element->method('getForm')->willReturn($form);

        $this->block('f')->prepareElementHtml($element);
    }

    /**
     * Test without a fieldset the field is removed from the form
     */
    public function testWithoutAFieldsetTheFieldIsRemovedFromTheForm(): void
    {
        $element = $this->createMock(Hidden::class);
        $element->method('getId')->willReturn('pagebuilder_preview');
        $form = $this->createMock(Form::class);
        $form->expects($this->once())->method('removeField')->with('pagebuilder_preview');
        $element->method('getForm')->willReturn($form);

        $this->block('')->prepareElementHtml($element);
    }

    /**
     * Test the block renders nothing
     */
    public function testTheBlockRendersNothing(): void
    {
        $toHtml = new \ReflectionMethod(PreviewOptions::class, '_toHtml');

        $this->assertSame('', $toHtml->invoke($this->block('f')));
    }
}
