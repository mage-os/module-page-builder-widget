/**
 * "Hide element frames" button of the stage header.
 *
 * The stage draws frames that the storefront does not have: 15px around rows, column groups and columns, a 1px border
 * and outline around every element and 1px gaps between rows and between columns. A widget in a column is therefore
 * narrower on the stage than on the storefront, and the CMS Widget previews scale it down to make up for it (see
 * frame.js). Hiding the frames gives the content its storefront width, so the previews show widgets at the width of
 * their element without scaling. Preview only, nothing is saved.
 *
 * Triggers "stage:framesHiddenChangeAfter" ({hidden}) after each change, so other modules can follow it (the width
 * picker of mage-os/module-page-builder-viewports measures the stage frame again).
 */
define([
    'ko',
    'Magento_PageBuilder/js/events'
], function (ko, events) {
    'use strict';

    var hidden = ko.observable(false);

    /**
     * Puts the state on the stage wrapper (class read by the style sheet)
     */
    ko.bindingHandlers.mageosPbwFrames = {
        /**
         * @param {HTMLElement} element
         * @param {Function} valueAccessor
         */
        update: function (element, valueAccessor) {
            var wrapper = element.closest('.pagebuilder-stage-wrapper');

            if (wrapper) {
                wrapper.classList.toggle('mageos-pbw-frameless', !!ko.unwrap(valueAccessor()));
            }
        }
    };

    return {
        hidden: hidden,

        /**
         * Hides the frames, or shows them again
         */
        toggle: function () {
            hidden(!hidden());
            events.trigger('stage:framesHiddenChangeAfter', {hidden: hidden()});
        }
    };
});
