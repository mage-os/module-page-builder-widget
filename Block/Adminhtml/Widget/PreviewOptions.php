<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Block\Adminhtml\Widget;

use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\Framework\View\Element\AbstractBlock;

/**
 * Helper block of the hidden "pagebuilder_preview" widget parameter (see Model\Preview\PreviewOptions).
 *
 * The parameter only carries the stage preview options of a widget. Magento's widget forms ("Insert Widget…", the CMS
 * Widget element, widget instances) create a hidden field for it and call this block; the block removes the field
 * again, so the options are never posted, stored in a directive or saved with a widget instance.
 */
class PreviewOptions extends AbstractBlock
{
    /**
     * Called by Magento\Widget\Block\Adminhtml\Widget\Options for the parameter's field
     *
     * @param AbstractElement $element
     */
    public function prepareElementHtml(AbstractElement $element): AbstractElement
    {
        $fieldset = $this->findFieldset($element);
        /** @var Form|null $form the element is not always in a form */
        $form = $element->getForm();
        if ($fieldset !== null) {
            $fieldset->removeField((string)$element->getId());
        } elseif ($form !== null) {
            $form->removeField((string)$element->getId());
        }

        return $element;
    }

    /**
     * @inheritdoc
     */
    protected function _toHtml()
    {
        return '';
    }

    /**
     * The fieldset of the widget form that holds the element
     *
     * @param AbstractElement $element
     */
    private function findFieldset(AbstractElement $element): ?Fieldset
    {
        /** @var Form|null $form the element is not always in a form */
        $form = $element->getForm();
        $fieldsetId = (string)$this->getData('fieldset_id');
        if ($form === null || $fieldsetId === '') {
            return null;
        }
        $fieldset = $form->getElement($fieldsetId);
        if ($fieldset instanceof Fieldset) {
            return $fieldset;
        }
        foreach ($form->getElements() as $child) {
            if ($child instanceof Fieldset && $child->getId() === $fieldsetId) {
                return $child;
            }
        }

        return null;
    }
}
