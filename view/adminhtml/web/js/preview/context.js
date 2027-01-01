/**
 * Store view and theme the CMS Widget previews are rendered with.
 *
 * - CMS pages and blocks: the store view chosen in the stage's "Preview as" selector, by default the first store view
 *   the page or block is assigned to (the default store view for "All Store Views").
 * - Products and categories: the store view of the admin scope switcher (the default store view for "All Store
 *   Views").
 * - Theme: the custom theme of the page, product or category being edited, otherwise the store view's theme. The
 *   server checks its dates. A category with "Use Parent Category Settings" has no theme of its own: the store view's
 *   theme is used, also when the parent has a custom theme.
 *
 * The selected store view only changes how previews look; it never changes which values are edited or saved.
 */
define([
    'ko',
    'underscore',
    'uiRegistry',
    'Magento_PageBuilder/js/config'
], function (ko, _, registry, Config) {
    'use strict';

    var forms = [
            {kind: 'cms', provider: 'cms_page_form.page_form_data_source', theme: 'custom_theme'},
            {kind: 'cms', provider: 'cms_block_form.block_form_data_source', theme: null},
            {kind: 'catalog', provider: 'product_form.product_form_data_source', theme: 'product.custom_design'},
            {kind: 'catalog', provider: 'category_form.category_form_data_source', theme: 'custom_design',
                parentTheme: 'custom_use_parent_settings'}
        ],
        selectedStoreId = ko.observable(null),
        options = ko.observable([]),
        widgetCount = ko.observable(0);

    /**
     * @returns {Object} preview configuration of the widget content type (url, stores, defaultStoreId)
     */
    function getConfig() {
        var contentType = Config.getContentTypeConfig('widget') || {},
            additional = contentType.additional_data || {};

        return (additional.widgetPreview || {}).config || {url: '', stores: [], defaultStoreId: 0};
    }

    /**
     * @returns {Object|null} the form being edited: {kind, data, theme}
     */
    function getForm() {
        var form = _.find(forms, function (candidate) {
                var provider = registry.get(candidate.provider);

                return provider && provider.data;
            }),
            provider;

        if (!form) {
            return null;
        }
        provider = registry.get(form.provider);

        return {kind: form.kind, data: provider.data, theme: form.theme, parentTheme: form.parentTheme};
    }

    /**
     * @param {Object} data
     * @param {String} path
     * @returns {*}
     */
    function read(data, path) {
        return _.reduce(path.split('.'), function (value, key) {
            return value && typeof value === 'object' ? value[key] : undefined;
        }, data);
    }

    /**
     * @returns {Number} store view of the admin scope switcher (products, categories), 0 for "All Store Views"
     */
    function getScopeStoreId() {
        var match = window.location.pathname.match(/\/store\/(\d+)(\/|$)/);

        return match ? parseInt(match[1], 10) : 0;
    }

    /**
     * @returns {Array} store views the page or block is assigned to: all for "All Store Views"
     */
    function getAssignedStores(form) {
        var stores = getConfig().stores,
            assigned = form ? form.data.store_id : null,
            ids;

        if (assigned === undefined || assigned === null || assigned === '') {
            return stores;
        }
        ids = _.map(_.isArray(assigned) ? assigned : [assigned], function (id) {
            return parseInt(id, 10);
        });
        if (_.contains(ids, 0)) {
            return stores;
        }

        return _.filter(stores, function (store) {
            return _.contains(ids, store.value);
        });
    }

    /**
     * @param {Array} stores store views to choose from
     * @returns {Number} the default store view when it is one of them, otherwise the first one
     */
    function getDefaultStoreId(stores) {
        var defaultStoreId = getConfig().defaultStoreId;

        return !stores.length || _.findWhere(stores, {value: defaultStoreId}) ? defaultStoreId : stores[0].value;
    }

    /**
     * Reads the store views of the form again (the store view assignment can change while editing)
     */
    function refreshOptions() {
        var form = getForm(),
            stores = form && form.kind === 'cms' ? getAssignedStores(form) : [];

        options(stores);
        if (stores.length && !_.findWhere(stores, {value: selectedStoreId()})) {
            selectedStoreId(getDefaultStoreId(stores));
        }
    }

    return {
        selectedStoreId: selectedStoreId,
        options: options,
        widgetCount: widgetCount,
        getConfig: getConfig,
        refreshOptions: refreshOptions,

        /**
         * The "Preview as" selector: CMS pages and blocks with more than one store view to choose from
         *
         * @returns {Boolean}
         */
        isSelectorVisible: function () {
            return widgetCount() > 0 && options().length > 1;
        },

        /**
         * @returns {{storeId: Number, themeId: Number, themeFrom: String, themeTo: String}}
         */
        get: function () {
            var form = getForm(),
                config = getConfig(),
                storeId = 0,
                stores,
                theme,
                date;

            if (form && form.kind === 'cms') {
                stores = getAssignedStores(form);
                storeId = selectedStoreId();
                if (!_.findWhere(stores, {value: storeId})) {
                    storeId = getDefaultStoreId(stores);
                }
            } else {
                storeId = getScopeStoreId();
            }
            // the checkbox gives "0" or "1"
            theme = form && form.theme && !(form.parentTheme && parseInt(read(form.data, form.parentTheme), 10)) ?
                parseInt(read(form.data, form.theme), 10) || 0 : 0;
            date = function (suffix) {
                return theme ? read(form.data, form.theme + suffix) || '' : '';
            };

            return {
                storeId: storeId || config.defaultStoreId,
                themeId: theme,
                themeFrom: date('_from'),
                themeTo: date('_to')
            };
        }
    };
});
