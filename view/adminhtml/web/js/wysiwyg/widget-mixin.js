/**
 * Reads the values of a widget correctly when it is opened again with "Insert Widget" in an editor.
 *
 * Magento's dialog reads each value up to the next double quote. Page Builder writes the quotes of a value as `\"`
 * while the content is edited, so a value with a quote was cut there, and saving the dialog stored the rest of it lost.
 * Values that are url-encoded in the directive (see Plugin\EncodeWidgetDirectiveValues) are decoded, so the form shows
 * them as entered and they are not encoded again on save.
 *
 * It also shows a loader while the options of a widget are loaded.
 */
define([
    'mage/translate',
    'MageOS_PageBuilderWidget/js/wysiwyg/directive-value'
], function ($t, readDirectiveValue) {
    'use strict';

    var VALUE = /([a-z0-9_]+)\s*=\s*"((?:\\.|[^"\\])*)"/gi;

    /**
     * @param {String} value
     * @returns {String}
     */
    function decodeValue(value) {
        // Page Builder's escaping of an encoded quote while the content is edited
        return readDirectiveValue(value.replace(/\\+"/g, '&quot;'));
    }

    /**
     * @param {String} widgetCode
     * @returns {Object} parameter values by name
     */
    function parseWidgetCode(widgetCode) {
        var values = {},
            match;

        VALUE.lastIndex = 0;

        while ((match = VALUE.exec(widgetCode)) !== null) {
            values[match[1]] = match[1] === 'type' ? match[2] : decodeValue(match[2]);
        }

        return values;
    }

    /**
     * Shows a loader until the options are there, or no request is left that could bring them. Its empty required field
     * keeps the widget from being inserted without its options.
     *
     * @param {HTMLElement} container Prototype element
     * @param {String} optionsId id of the element with the options
     */
    function showLoader(container, optionsId) {
        var loader = document.createElement('div'),
            responder;

        loader.className = 'widget-form-loader';
        loader.setAttribute('role', 'status');
        loader.innerHTML = '<div class="spinner">' + '<span></span>'.repeat(8) + '</div><span></span>'
            + '<input type="hidden" class="required-entry" name="mageos_widget_options_loading" value="">';
        loader.children[1].textContent = $t('Loading...');
        loader.lastChild.setAttribute(
            'data-msg-required-entry',
            $t('The widget options are still loading. Wait a moment, then save again.')
        );
        container.appendChild(loader);
        responder = {
            onComplete: function () {
                if (document.getElementById(optionsId) || !window.Ajax.activeRequestCount) {
                    window.Ajax.Responders.unregister(responder);
                    loader.remove();
                }
            }
        };
        window.Ajax.Responders.register(responder);
    }

    return function (target) {
        var Widget = window.WysiwygWidget && window.WysiwygWidget.Widget,
            loadOptions;

        if (!Widget) {
            return target;
        }

        /**
         * Same as Magento's initOptionValues() (lib/web/mage/adminhtml/wysiwyg/widget.js, copied from Magento 2.4.9),
         * with the values read by parseWidgetCode(). Compare with that method when Magento changes it.
         */
        Widget.prototype.initOptionValues = function () {
            var e, widgetCode, values;

            if (!this.wysiwygExists()) {
                return false;
            }

            e = this.getWysiwygNode();

            if (e.localName === 'span') {
                e = e.firstElementChild;
            }

            if (e != undefined && e.id) { //eslint-disable-line eqeqeq
                // attempt to Base64-decode id on selected node; exception is thrown if it is in fact not a widget node
                try {
                    widgetCode = window.Base64.idDecode(e.id);
                } catch (ex) {
                    return false;
                }

                if (widgetCode.indexOf('{{widget') !== -1) {
                    this.optionValues = new window.Hash({});
                    values = parseWidgetCode(widgetCode);
                    Object.keys(values).forEach(function (name) {
                        if (name === 'type') {
                            this.widgetEl.value = values[name];
                        } else {
                            this.optionValues.set(name, values[name]);
                        }
                    }, this);

                    this.loadOptions();
                }
            }
        };

        Widget.prototype.parseWidgetCode = parseWidgetCode;

        loadOptions = Widget.prototype.loadOptions;

        /**
         * Magento's loadOptions(), with a loader in the empty dialog until the options are there
         */
        Widget.prototype.loadOptions = function () {
            loadOptions.call(this);
            this.widgetOptionsEl.select('.widget-form-loader').invoke('remove');
            if (this.widgetEl.value && !document.getElementById(this.getOptionsContainerId())) {
                showLoader(this.widgetOptionsEl, this.getOptionsContainerId());
            }
        };

        return target;
    };
});
