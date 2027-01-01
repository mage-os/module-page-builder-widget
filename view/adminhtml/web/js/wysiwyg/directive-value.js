/**
 * Reads a parameter value of a stored widget directive as it was entered.
 *
 * Plugin\EncodeWidgetDirectiveValues and Magento url-encode a value as a whole, and only when it has a character that
 * Magento's directive parser would change. Any other value was stored as entered, also when it has a `%` sequence of
 * its own: version 1.x and Magento's own "Insert Widget" stored `Sale %41 off 100%25` like that.
 */
define([], function () {
    'use strict';

    // what Plugin\EncodeWidgetDirectiveValues encodes a value for
    var ENCODED_FOR = /[{}%\\\r\n]|^&#36;/,
        // what Magento encodes a value for
        ENCODED_BY_MAGENTO_FOR = /[{}]/;

    /**
     * PHP's rawurlencode()
     *
     * @param {String} value
     * @returns {String}
     */
    function rawUrlEncode(value) {
        return encodeURIComponent(value).replace(/[!'()*]/g, function (character) {
            return '%' + character.charCodeAt(0).toString(16).toUpperCase();
        });
    }

    /**
     * @param {String} value
     * @param {Boolean} [isLegacy] whether the directive was saved by version 1.x, where only Magento encoded values
     * @returns {String}
     */
    return function (value, isLegacy) {
        var decoded;

        if (value.indexOf('%') === -1) {
            return value;
        }
        try {
            decoded = decodeURIComponent(value);
            if (rawUrlEncode(decoded) !== value) {
                return value;
            }
        } catch (e) {
            // not url-encoded
            return value;
        }
        if (isLegacy) {
            return ENCODED_BY_MAGENTO_FOR.test(decoded) ? decoded : value;
        }
        if (!ENCODED_FOR.test(decoded)) {
            return value;
        }

        // as the plugin writes a backslash and a "$" at the start
        return decoded.replace(/\\\\/g, '\\').replace(/^&#36;/, '$');
    };
});
