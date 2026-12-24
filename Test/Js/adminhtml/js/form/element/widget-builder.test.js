/**
 * Copyright © MageOS. All rights reserved.
 * See LICENSE for license details.
 */

/* eslint-disable max-nested-callbacks */
define([
    'squire',
    'jquery'
], function (Squire, $) {
    'use strict';

    describe('MageOS_PageBuilderWidget/js/form/element/widget-builder', function () {
        var injector = new Squire(),
            mocks = {
                'Magento_PageBuilder/js/config': {
                    getConfig: jasmine.createSpy('getConfig').and.returnValue({})
                }
            },
            serializeElements,
            widgetBuilder,
            registry,
            ajax,
            $form;

        /**
         * Serialize every control of the fixture form, in document order.
         *
         * @param {String} html
         * @returns {Object}
         */
        function serialize(html) {
            $form.html(html);

            return serializeElements($form[0].elements);
        }

        beforeAll(function (done) {
            injector.mock(mocks);
            injector.require([
                'MageOS_PageBuilderWidget/js/form/element/widget-builder',
                'uiRegistry',
                'jquery'
            ], function (WidgetBuilder, uiRegistry, jQuery) {
                serializeElements = WidgetBuilder.prototype.serializeElements;
                widgetBuilder = WidgetBuilder.prototype;
                registry = uiRegistry;
                ajax = jQuery;
                done();
            });
        });

        afterAll(function () {
            injector.clean();
            injector.remove();
        });

        beforeEach(function () {
            $form = $('<form></form>').appendTo(document.body);
        });

        afterEach(function () {
            $form.remove();
        });

        describe('"renderWidgetBuilder" method', function () {
            var form;

            /**
             * Open the form of a saved widget with the given content_settings value.
             *
             * @param {*} contentSettings
             */
            function open(contentSettings) {
                registry.set('widget_form.content_settings', {
                    value: function () {
                        return contentSettings;
                    }
                });
                form = {
                    parentName: 'widget_form',
                    requestData: {
                        data: {}
                    },
                    value: function () {
                        return '{{widget type="Vendor\\Module\\Block\\Widget"}}';
                    },
                    getContentSettings: widgetBuilder.getContentSettings,
                    renderWidgetSelect: jasmine.createSpy('renderWidgetSelect')
                };
                widgetBuilder.renderWidgetBuilder.call(form);
            }

            beforeEach(function () {
                spyOn(ajax, 'ajax').and.returnValue(ajax.Deferred());
            });

            afterEach(function () {
                registry.remove('widget_form.content_settings');
            });

            [undefined, null, '', 'null', '{"code":"new_pro', '{}'].forEach(function (contentSettings) {
                it('Offers the widget list for content_settings ' + JSON.stringify(contentSettings), function () {
                    open(contentSettings);

                    expect(form.renderWidgetSelect).toHaveBeenCalledWith();
                    expect(ajax.ajax).not.toHaveBeenCalled();
                });
            });

            it('Loads the saved widget when content_settings is valid', function () {
                open('{"code":"new_products","data":"{\\"values\\":{}}"}');

                expect(form.renderWidgetSelect).toHaveBeenCalledWith('new_products');
                expect(ajax.ajax.calls.mostRecent().args[1].data.widget).toBe('{"values":{}}');
            });
        });

        describe('"serializeElements" method', function () {
            it('Keeps the last value when two scalar fields share a name', function () {
                expect(serialize(
                    '<input type="hidden" name="parameters[show_pager]" value="0">' +
                    '<select name="parameters[show_pager]">' +
                    '<option value="0">No</option><option value="1" selected>Yes</option>' +
                    '</select>'
                )).toEqual({
                    'parameters[show_pager]': '1'
                });
            });

            it('Uses a checked checkbox value and falls back to its hidden default when unchecked', function () {
                expect(serialize(
                    '<input type="hidden" name="parameters[checked]" value="0">' +
                    '<input type="checkbox" name="parameters[checked]" value="1" checked>' +
                    '<input type="hidden" name="parameters[unchecked]" value="0">' +
                    '<input type="checkbox" name="parameters[unchecked]" value="1">'
                )).toEqual({
                    'parameters[checked]': '1',
                    'parameters[unchecked]': '0'
                });
            });

            it('Collects every selected option of a "[]" multiselect into a list', function () {
                expect(serialize(
                    '<select multiple name="parameters[colors][]">' +
                    '<option value="red" selected>Red</option>' +
                    '<option value="green">Green</option>' +
                    '<option value="blue" selected>Blue</option>' +
                    '</select>'
                )).toEqual({
                    'parameters[colors]': ['red', 'blue']
                });
            });

            it('Replaces a preceding hidden default instead of concatenating the list into it', function () {
                expect(serialize(
                    '<input type="hidden" name="parameters[colors]" value="default">' +
                    '<select multiple name="parameters[colors][]">' +
                    '<option value="red" selected>Red</option>' +
                    '<option value="blue" selected>Blue</option>' +
                    '</select>'
                )).toEqual({
                    'parameters[colors]': ['red', 'blue']
                });
            });

            it('Skips controls disabled directly or by an enclosing fieldset', function () {
                expect(serialize(
                    '<input name="parameters[disabled]" value="a" disabled>' +
                    '<fieldset disabled>' +
                    '<legend><input name="parameters[in_legend]" value="b"></legend>' +
                    '<input name="parameters[in_fieldset]" value="c">' +
                    '</fieldset>' +
                    '<input name="parameters[enabled]" value="d">'
                )).toEqual({
                    'parameters[in_legend]': 'b',
                    'parameters[enabled]': 'd'
                });
            });

            it('Skips file, submit, button, reset and image inputs', function () {
                expect(serialize(
                    '<input type="file" name="parameters[file]">' +
                    '<input type="submit" name="parameters[submit]" value="s">' +
                    '<input type="button" name="parameters[button]" value="b">' +
                    '<input type="reset" name="parameters[reset]" value="r">' +
                    '<input type="image" name="parameters[image]" alt="i">' +
                    '<input name="parameters[text]" value="t">'
                )).toEqual({
                    'parameters[text]': 't'
                });
            });

            it('Serializes fields without an id', function () {
                expect(serialize(
                    '<input name="parameters[no_id]" value="kept">'
                )).toEqual({
                    'parameters[no_id]': 'kept'
                });
            });
        });
    });
});
