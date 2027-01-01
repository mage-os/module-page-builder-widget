/* eslint-disable max-nested-callbacks */
define(['MageOS_PageBuilderWidget/js/wysiwyg/directive-value'], function (readDirectiveValue) {
    'use strict';

    describe('MageOS_PageBuilderWidget/js/wysiwyg/directive-value', function () {
        it('reads values encoded by Plugin\\EncodeWidgetDirectiveValues', function () {
            // the same values as in Test/Unit/Plugin/EncodeWidgetDirectiveValuesTest.php, as the plugin stores them
            expect(readDirectiveValue('100%2525%20off%20%2541')).toBe('100%25 off %41');
            expect(readDirectiveValue('%7Bx%7D%20%26quot%3Bq%26quot%3B')).toBe('{x} &quot;q&quot;');
            expect(readDirectiveValue('a%0Ab')).toBe('a\nb');
            expect(readDirectiveValue('%26%2336%3B100%20off')).toBe('$100 off');
            expect(readDirectiveValue('C%3A%5C%5Cdir%5C%5C')).toBe('C:\\dir\\');
        });

        it('leaves text with a "%" sequence of its own as it was entered', function () {
            ['Sale %41 off 100%25', 'https://example.com/a%20b', 'summer%20sale', '100%', '50% off'].forEach(function (text) {
                expect(readDirectiveValue(text)).toBe(text);
                expect(readDirectiveValue(text, true)).toBe(text);
            });
        });

        it('decodes only what Magento encoded in directives of version 1.x', function () {
            expect(readDirectiveValue('%7Ba%20%22b%22%7D', true)).toBe('{a "b"}');
            expect(readDirectiveValue('100%25', true)).toBe('100%25');
            expect(readDirectiveValue('Promo%0Acode', true)).toBe('Promo%0Acode');
        });
    });
});
