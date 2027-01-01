/* eslint-disable max-nested-callbacks */
define([
    'jquery',
    'MageOS_PageBuilderWidget/js/preview/context',
    'MageOS_PageBuilderWidget/js/preview/loader'
], function ($, context, loader) {
    'use strict';

    var URL = 'https://example.com/preview';

    /**
     * The preview requests: the page the tests run in may send others
     *
     * @returns {Array} settings given to $.ajax
     */
    function requests() {
        return $.ajax.calls.allArgs().map(function (args) {
            return args[0];
        }).filter(function (settings) {
            return settings.url === URL;
        });
    }

    describe('MageOS_PageBuilderWidget/js/preview/loader', function () {
        beforeEach(function () {
            spyOn(context, 'get').and.returnValue({storeId: 1, themeId: 0, themeFrom: '', themeTo: ''});
            spyOn(context, 'getConfig').and.returnValue({url: URL, stores: []});
        });

        it('gives a refused request to the element, not to the general error message of the admin', function (done) {
            spyOn($, 'ajax').and.returnValue($.Deferred().reject({status: 403}).promise());

            loader.load('{{widget type="A" n="refused"}}').fail(function (message) {
                expect(message).toContain('not allowed');
                expect(typeof requests()[0].error).toBe('function');
                done();
            });
        });

        it('asks for the previews of one moment in one request', function (done) {
            spyOn($, 'ajax').and.callFake(function (settings) {
                var items = {};

                if (settings.url !== URL) {
                    return $.Deferred().promise();
                }
                Object.keys(settings.data.items).forEach(function (id) {
                    items[id] = {html: settings.data.items[id]};
                });

                return $.Deferred().resolve({items: items}).promise();
            });

            $.when(loader.load('{{widget n="1"}}'), loader.load('{{widget n="2"}}')).done(function (first, second) {
                expect(first.item.html).toBe('{{widget n="1"}}');
                expect(second.item.html).toBe('{{widget n="2"}}');
                expect(requests().length).toBe(1);
                done();
            });
        });
    });
});
