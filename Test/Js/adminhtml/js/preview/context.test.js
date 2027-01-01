/* eslint-disable max-nested-callbacks */
define([
    'uiRegistry',
    'Magento_PageBuilder/js/config',
    'Magento_PageBuilder/js/events',
    'MageOS_PageBuilderWidget/js/preview/context',
    'MageOS_PageBuilderWidget/js/page-builder-mixin'
], function (registry, Config, events, context, mixin) {
    'use strict';

    describe('MageOS_PageBuilderWidget/js/preview/context', function () {
        var provider = 'cms_page_form.page_form_data_source',
            form;

        /**
         * @returns {Array} ids of the store views to choose from
         */
        function offered() {
            return context.options().map(function (store) {
                return store.value;
            });
        }

        beforeAll(function () {
            mixin(function () {});
        });

        beforeEach(function () {
            form = {data: {'store_id': ['1']}};
            registry.set(provider, form);
            spyOn(Config, 'getContentTypeConfig').and.returnValue({
                'additional_data': {widgetPreview: {config: {
                    url: '', defaultStoreId: 1, stores: [{value: 1, label: 'A'}, {value: 2, label: 'B'}, {value: 4, label: 'C'}]
                }}}
            });
            context.widgetCount(1);
            context.selectedStoreId(null);
            context.refreshOptions();
        });

        afterEach(function () {
            registry.remove(provider);
            context.widgetCount(0);
            context.options([]);
        });

        it('offers the store views of the page, all of them for "All Store Views"', function () {
            expect(offered()).toEqual([1]);
            expect(context.isSelectorVisible()).toBe(false);

            form.data['store_id'] = ['0'];
            context.refreshOptions();
            expect(offered()).toEqual([1, 2, 4]);
            expect(context.isSelectorVisible()).toBe(true);
        });

        it('follows a changed assignment when the stage is opened again', function () {
            form.data['store_id'] = ['2', '4'];
            events.trigger('stage:fullScreenModeChangeAfter', {fullScreen: false});
            expect(offered()).toEqual([1]);

            events.trigger('stage:fullScreenModeChangeAfter', {fullScreen: true});
            expect(offered()).toEqual([2, 4]);
            expect(context.isSelectorVisible()).toBe(true);
            // the store view shown before isn't assigned any more
            expect(context.selectedStoreId()).toBe(2);
        });
    });
});
