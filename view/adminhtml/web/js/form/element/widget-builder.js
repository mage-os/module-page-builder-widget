/**
 * The "Widget Type" select and the options form of a CMS Widget element. The element value is the widget directive:
 * the form reads its values back from it and "Save" builds a new one (Build controller).
 *
 * Flow: renderWidgetBuilder() loads the widget types, then selects the type of the directive (or nothing); selecting a
 * type loads its options form (Options controller, Magento's widget options form) with the directive's values.
 */
define([
    'jquery',
    'underscore',
    'Magento_Ui/js/form/element/abstract',
    'Magento_PageBuilder/js/config',
    'mage/translate',
    'mage/utils/objects'
], function ($, _, Abstract, Config, $t, objectUtils) {
    'use strict';

    return Abstract.extend({
        defaults: {
            elementTmpl: 'MageOS_PageBuilderWidget/form/element/widget-builder',
            chooserOptions: [],
            selectedWidgetCode: '',
            selectedWidgetDescription: '',
            saveIsAvailable: false,
            errorMessage: null,
            // the widget types or the options form are being loaded
            isLoading: false,
            widgetHtmlForm: null,
            // code of the widget whose options form is loaded (or loading)
            formWidgetCode: null,
            // code of the element's saved widget, empty when it has none or its type doesn't exist (module disabled)
            savedWidgetCode: '',
            // number of the current opening of the element: answers to an earlier opening are ignored
            openCount: 0
        },
        loadingText: $t('The widget options are still loading. Wait a moment, then save again.'),
        selectText: $t('Select a widget type, or close this panel to keep the widget as it was.'),
        errorText: $t('Sorry, there was an error getting requested content. Please contact the store owner.'),

        /**
         * @returns {exports}
         */
        initObservable: function () {
            this._super();
            this.observe('chooserOptions selectedWidgetCode selectedWidgetDescription saveIsAvailable errorMessage ' +
                'widgetHtmlForm isLoading');
            this.selectedWidgetCode.subscribe(this.selectWidget, this);

            return this;
        },

        /**
         * Called when the template is rendered (each time the element is opened)
         */
        renderWidgetBuilder: function () {
            var type = this.parseDirective(this.value()).widget_type,
                openCount = ++this.openCount;

            // the form component is shared by every CMS Widget element: forget the previous element's form, so
            // nothing is built from it before this element's form is loaded
            this.formWidgetCode = null;
            this.savedWidgetCode = '';
            this.widgetHtmlForm(null);
            this.errorMessage(null);
            this.isLoading(true);
            this.loadTypes().done(function (options) {
                var code = type ? (_.findWhere(options, {type: type}) || {code: ''}).code : '';

                if (openCount !== this.openCount) {
                    // the element was closed and another one opened meanwhile
                    return;
                }
                this.savedWidgetCode = code;
                this.chooserOptions(options);
                // the select shows its first option once the options are rendered: select the widget again
                this.selectedWidgetCode(code);
                this.selectWidget(code);
            }.bind(this)).fail(function () {
                if (openCount === this.openCount) {
                    this.isLoading(false);
                    this.chooserOptions([{type: '', code: '', name: $t('-- Please Select --'), description: ''}]);
                    this.errorMessage(this.errorText);
                }
            }.bind(this));
        },

        /**
         * The widget types (Metadata controller), the first one being "-- Please Select --" with an empty code
         *
         * @returns {jQuery.Promise}
         */
        loadTypes: function () {
            return this.request('dataUrlConfigPath', {}).then(function (response) {
                if (!_.isArray(response)) {
                    return $.Deferred().reject().promise();
                }

                return response;
            });
        },

        /**
         * Shows the description and the options form of the selected widget
         *
         * @param {String} code
         */
        selectWidget: function (code) {
            var option = code ? _.findWhere(this.chooserOptions(), {code: code}) : null,
                values = {},
                current;

            if (this.errorMessage() === this.selectText) {
                this.errorMessage(null);
            }
            this.saveIsAvailable(!!option);
            this.selectedWidgetDescription(option ? option.description : '');
            // once per selected widget: the select binding selects the same widget again on re-render, which must not
            // reload the form and drop the edits made meanwhile
            if (!option || this.formWidgetCode === code) {
                this.isLoading(!!option && this.widgetHtmlForm() === null);

                return;
            }
            current = this.parseDirective(this.value());
            if (current.widget_type === option.type) {
                values = current.values;
            }
            this.loadWidgetForm(code, JSON.stringify({widget_type: option.type, values: values}));
        },

        /**
         * @param {String} code
         * @param {String} widgetJson {"widget_type": ..., "values": {...}}
         */
        loadWidgetForm: function (code, widgetJson) {
            this.formWidgetCode = code;
            // the form of the widget selected before is not the one of this widget
            this.widgetHtmlForm(null);
            this.isLoading(true);
            this.request('formUrlConfigPath', {widget: widgetJson})
                .then(function (response) {
                    // the form is HTML; Magento answers an error or an expired session with JSON and HTTP 200
                    return _.isString(response) ? response : $.Deferred().reject(response).promise();
                })
                .done(function (response) {
                    if (this.formWidgetCode === code) {
                        this.isLoading(false);
                        this.errorMessage(null);
                        this.widgetHtmlForm(response);
                    }
                }.bind(this))
                .fail(function (response) {
                    if (this.formWidgetCode === code) {
                        this.formWidgetCode = null;
                        this.isLoading(false);
                        this.errorMessage(response && response.error === true && response.message || this.errorText);
                    }
                }.bind(this));
        },

        /**
         * "Save Widget Configuration"
         */
        updateValue: function () {
            this.prepareForSave().fail(function () {});
        },

        /**
         * Builds the directive of the open options form (also called by the form provider before the element is saved)
         *
         * @returns {jQuery.Promise}
         */
        prepareForSave: function () {
            var $form = $('#widgetForm' + this.uid),
                option = _.findWhere(this.chooserOptions(), {code: this.selectedWidgetCode()}),
                params;

            if (this.isLoading()) {
                this.errorMessage(this.loadingText);

                return $.Deferred().reject().promise();
            }
            if (this.savedWidgetCode && (!option || !option.type)) {
                // "-- Please Select --" chosen: saving would keep the widget without a word
                this.errorMessage(this.selectText);

                return $.Deferred().reject().promise();
            }
            if (!this.saveIsAvailable() || !option || !$form.length) {
                return $.Deferred().resolve().promise();
            }
            if (this.widgetHtmlForm() === null) {
                // its options form could not be loaded: saving would keep the widget selected before. Try again.
                this.selectWidget(option.code);

                return $.Deferred().reject().promise();
            }
            if (!this.validateForm($form)) {
                return $.Deferred().reject().promise();
            }
            params = this.serializeElements($form.find(':input').filter(function () {
                return !$(this).closest('.skip-submit, .no-display').length;
            }).get());
            params.widget_type = option.type;

            return this.request('saveFormUrlConfigPath', params).then(function (response) {
                if (!response || !response.widgetDeclaration) {
                    return $.Deferred().reject().promise();
                }
                this.errorMessage(null);
                // the directive is the only copy of the widget: the form reads its values back from it
                this.value(response.widgetDeclaration);
                this.savedWidgetCode = option.code;

                return response;
            }.bind(this)).fail(function () {
                this.errorMessage(this.errorText);
            }.bind(this));
        },

        /**
         * Validates the options form (not named validate(): that is the UI element's own validation, run by the form)
         *
         * @param {jQuery} $form
         * @returns {Boolean}
         */
        validateForm: function ($form) {
            $.data($form[0], 'validator', null);
            $form.validate({
                ignore: function () {
                    return $(this).closest('.skip-submit, .no-display').length;
                },
                errorClass: 'mage-error'
            });

            if ($form.valid()) {
                return true;
            }
            // the first wrong field can be outside of the visible part of a long form
            $form.find('label.mage-error:visible').first().each(function () {
                this.scrollIntoView({block: 'center'});
            });

            return false;
        },

        /**
         * POST to one of the configured URLs, with the admin spinner
         *
         * @param {String} urlConfigPath
         * @param {Object} data
         * @returns {jQuery.Promise}
         */
        request: function (urlConfigPath, data) {
            $('body').trigger('processStart');

            return $.ajax(objectUtils.nested(Config.getConfig(), this[urlConfigPath]), {
                method: 'POST',
                data: $.extend({}, data, {'form_key': window.FORM_KEY})
            }).always(function () {
                $('body').trigger('processStop');
            });
        },

        /**
         * The widget type and parameter values of a widget directive, in the format of the widget form request
         *
         * @param {String} directive
         * @returns {{widget_type: String, values: Object}}
         */
        parseDirective: function (directive) {
            var regex = /(\w+)="([^"]*)"/g,
                result = {widget_type: '', values: {}},
                match;

            while ((match = regex.exec(directive || '')) !== null) {
                result.values[match[1]] = this.decodeDirectiveValue(match[2]);
            }
            result.widget_type = result.values.type || '';

            return result;
        },

        /**
         * A parameter value read back from the widget directive. Magento url-encodes values that contain reserved
         * characters ({ or }) and its directive parser url-decodes every parameter, so the form must do the same to show
         * the value as it was entered.
         *
         * @param {String} value
         * @returns {String}
         */
        decodeDirectiveValue: function (value) {
            if (value.indexOf('%') !== -1) {
                try {
                    value = decodeURIComponent(value);
                } catch (e) {
                    // not url-encoded: the value as it is
                }
            }

            // as Plugin\EncodeWidgetDirectiveValues writes a backslash and a "$" at the start
            return value.replace(/\\\\/g, '\\').replace(/^&#36;/, '$');
        },

        /**
         * The values a browser would submit: serializeArray() leaves out disabled fields (also those in a disabled
         * fieldset), buttons, files and unchecked boxes, and gives one entry per selected option of a multiselect.
         *
         * @param {HTMLElement[]} elements
         * @returns {Object} values by field name; fields named "name[]" give a list
         */
        serializeElements: function (elements) {
            var result = {};

            _.each($(elements).serializeArray(), function (field) {
                // serializeArray() writes line breaks as \r\n
                var value = field.value.replace(/\r\n/g, '\n'),
                    listKey;

                if (/\[\]$/.test(field.name)) {
                    listKey = field.name.slice(0, -2);
                    // a single value of the same name before the list is replaced by it
                    result[listKey] = _.isArray(result[listKey]) ? result[listKey] : [];
                    result[listKey].push(value);
                } else {
                    result[field.name] = value;
                }
            });

            return result;
        }
    });
});
