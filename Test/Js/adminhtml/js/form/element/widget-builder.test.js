/* eslint-disable max-nested-callbacks */
define([
    'jquery',
    'MageOS_PageBuilderWidget/js/form/element/widget-builder'
], function ($, WidgetBuilder) {
    'use strict';

    describe('MageOS_PageBuilderWidget/js/form/element/widget-builder', function () {
        var builder = WidgetBuilder.prototype;

        describe('"parseDirective" method', function () {
            it('reads the widget type and the values', function () {
                expect(builder.parseDirective('{{widget type="Vendor\\Module\\Block\\Widget" title="A" text="a%0Ab"}}')).toEqual({
                    'widget_type': 'Vendor\\Module\\Block\\Widget',
                    values: {type: 'Vendor\\Module\\Block\\Widget', title: 'A', text: 'a\nb'}
                });
            });

            it('keeps the text of version 1.x as it was entered', function () {
                var values = builder.parseDirective(
                    '{{widget type="A\\B" title="100%25" text="%7Bx%7D" pagebuilder_widget_directive="1"}}'
                ).values;

                expect(values.title).toBe('100%25');
                expect(values.text).toBe('{x}');
            });

            it('gives no type for an empty element', function () {
                expect(builder.parseDirective('').widget_type).toBe('');
                expect(builder.parseDirective(undefined).widget_type).toBe('');
            });
        });

        describe('"serializeElements" method', function () {
            var $form;

            /**
             * @param {String} html
             * @returns {Object} the values of every field of the form, in document order
             */
            function serialize(html) {
                $form.html(html);

                return builder.serializeElements($form.find(':input').get());
            }

            beforeEach(function () {
                $form = $('<form></form>').appendTo(document.body);
            });

            afterEach(function () {
                $form.remove();
            });

            it('keeps the last value when two fields share a name', function () {
                expect(serialize(
                    '<input type="hidden" name="parameters[show_pager]" value="0">' +
                    '<select name="parameters[show_pager]">' +
                    '<option value="0">No</option><option value="1" selected>Yes</option></select>'
                )).toEqual({'parameters[show_pager]': '1'});
            });

            it('uses a checked checkbox, and its hidden default when it is not checked', function () {
                expect(serialize(
                    '<input type="hidden" name="parameters[on]" value="0">' +
                    '<input type="checkbox" name="parameters[on]" value="1" checked>' +
                    '<input type="hidden" name="parameters[off]" value="0">' +
                    '<input type="checkbox" name="parameters[off]" value="1">'
                )).toEqual({'parameters[on]': '1', 'parameters[off]': '0'});
            });

            it('collects a multiselect into a list, which replaces a single value of the same name', function () {
                expect(serialize(
                    '<input type="hidden" name="parameters[flags]" value="all">' +
                    '<select multiple name="parameters[flags][]">' +
                    '<option value="red">Red</option><option value="mint" selected>Mint</option>' +
                    '<option value="blue" selected>Blue</option></select>'
                )).toEqual({'parameters[flags]': ['mint', 'blue']});
            });

            it('leaves out disabled fields, also those in a disabled fieldset', function () {
                expect(serialize(
                    '<input name="parameters[disabled]" value="a" disabled>' +
                    '<fieldset disabled><legend><input name="parameters[legend]" value="b"></legend>' +
                    '<input name="parameters[fieldset]" value="c"></fieldset>' +
                    '<input name="parameters[enabled]" value="d">'
                )).toEqual({'parameters[legend]': 'b', 'parameters[enabled]': 'd'});
            });

            it('leaves out files and buttons', function () {
                expect(serialize(
                    '<input type="file" name="parameters[file]"><input type="submit" name="parameters[submit]" value="s">' +
                    '<input type="button" name="parameters[button]" value="b"><button name="parameters[b]">b</button>' +
                    '<input type="reset" name="parameters[reset]" value="r"><input type="image" name="parameters[image]" alt="i">' +
                    '<input name="parameters[text]" value="t">'
                )).toEqual({'parameters[text]': 't'});
            });

            it('keeps line breaks as they were entered', function () {
                expect(serialize('<textarea name="parameters[text]">a\nb</textarea>')).toEqual({'parameters[text]': 'a\nb'});
            });
        });
    });
});
