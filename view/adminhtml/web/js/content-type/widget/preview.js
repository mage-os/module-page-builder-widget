/**
 * Stage preview of a CMS Widget element: the widget rendered by the storefront of the previewed store view (see
 * MageOS_PageBuilderWidget/js/preview/*), from the widget directive stored in the element.
 */
define([
    'knockout',
    'mage/translate',
    'Magento_PageBuilder/js/events',
    'Magento_PageBuilder/js/content-type-menu/hide-show-option',
    'Magento_PageBuilder/js/content-type/preview',
    'MageOS_PageBuilderWidget/js/preview/context',
    'MageOS_PageBuilderWidget/js/preview/loader',
    'MageOS_PageBuilderWidget/js/preview/frame'
], function (ko, $t, events, HideShowOption, BasePreview, previewContext, loader, frame) {
    'use strict';

    /**
     * @param {ContentTypeInterface} contentType
     * @param {Object} config
     * @param {ObservableUpdater} observableUpdater
     * @constructor
     */
    function Preview(contentType, config, observableUpdater) {
        var self = this;

        BasePreview.call(this, contentType, config, observableUpdater);
        this.displayingBlockPreview = ko.observable(false);
        this.loading = ko.observable(false);
        this.messages = {
            NOT_SELECTED: $t('Widget preview not available'),
            ERROR: $t('This widget could not be rendered because of an error.'),
            NO_PREVIEW: $t('This widget shows no content for the previewed store view.'),
            EMPTY_PREVIEW: $t('This widget shows its content with JavaScript only, which does not run in the preview.')
        };
        this.placeholderText = ko.observable(this.messages.NOT_SELECTED);
        this.widgetDirective = null;
        this.widgetPreviewData = null;
        this.widgetPreviewHost = null;
        this.widgetPreviewFrame = null;
        this.widgetLoadCount = 0;

        // listeners of this element, removed with it (destroy)
        this.eventNamespace = 'mageos-pbw-widget-' + contentType.id;

        previewContext.widgetCount(previewContext.widgetCount() + 1);
        previewContext.refreshOptions();
        this.storeSubscription = previewContext.selectedStoreId.subscribe(function () {
            self.loadPreview();
        });
        this.reloadSubscription = loader.reloads.subscribe(function () {
            self.loadPreview();
        });
        // the viewport, the width picker of mage-os/module-page-builder-viewports and "Hide element frames" (frames.js)
        [
            'stage:viewportChangeAfter',
            'stage:viewportWidthChangeAfter',
            'stage:framesHiddenChangeAfter'
        ].forEach(function (name) {
            events.on(name, function () {
                if (self.widgetPreviewFrame) {
                    self.widgetPreviewFrame.layout();
                }
            }, self.eventNamespace);
        });
    }

    Preview.prototype = Object.create(BasePreview.prototype);
    Preview.prototype.constructor = Preview;

    /**
     * The element is removed: stop loading its preview
     */
    Preview.prototype.destroy = function () {
        BasePreview.prototype.destroy.call(this);
        this.storeSubscription.dispose();
        this.reloadSubscription.dispose();
        events.off(this.eventNamespace);
        // a preview still loading is ignored
        this.widgetLoadCount++;
        if (this.widgetPreviewFrame) {
            this.widgetPreviewFrame.destroy();
            this.widgetPreviewFrame = null;
        }
        previewContext.widgetCount(Math.max(0, previewContext.widgetCount() - 1));
    };

    /**
     * @returns {OptionsInterface}
     */
    Preview.prototype.retrieveOptions = function () {
        var options = BasePreview.prototype.retrieveOptions.call(this);

        options.hideShow = new HideShowOption({
            preview: this,
            icon: HideShowOption.showIcon,
            title: HideShowOption.showText,
            action: this.onOptionVisibilityToggle,
            classes: ['hide-show-content-type'],
            sort: 40
        });

        return options;
    };

    /**
     * Loads the preview when the directive of the element changed
     */
    Preview.prototype.afterObservablesUpdated = function () {
        var content = this.contentType.dataStore.get('content');

        BasePreview.prototype.afterObservablesUpdated.call(this);
        content = typeof content === 'string' ? content.trim() : '';
        if (content !== this.widgetDirective) {
            this.widgetDirective = content;
            this.loadPreview();
        }
    };

    /**
     * Shows the placeholder instead of the preview
     *
     * @param {String} text
     */
    Preview.prototype.showPlaceholder = function (text) {
        this.widgetPreviewData = null;
        this.placeholderText(text);
        this.displayingBlockPreview(false);
    };

    /**
     * Asks the storefront for the preview (batched with the other widgets of the stage)
     */
    Preview.prototype.loadPreview = function () {
        var self = this,
            loadCount = ++this.widgetLoadCount;

        if (!this.widgetDirective) {
            this.showPlaceholder(this.messages.NOT_SELECTED);

            return;
        }
        this.loading(true);
        loader.load(this.widgetDirective).done(function (data) {
            if (loadCount !== self.widgetLoadCount) {
                return;
            }
            if (data.item.error) {
                self.showPlaceholder(data.item.message || self.messages.ERROR);

                return;
            }
            if (!String(data.item.html).trim()) {
                self.showPlaceholder(self.messages.NO_PREVIEW);

                return;
            }
            self.widgetPreviewData = data;
            self.displayingBlockPreview(true);
            self.mountPreview();
        }).fail(function (message) {
            if (loadCount === self.widgetLoadCount) {
                self.showPlaceholder(self.messages.NOT_SELECTED + ': ' + message);
            }
        }).always(function () {
            if (loadCount === self.widgetLoadCount) {
                self.loading(false);
            }
        });
    };

    /**
     * Called by the template each time Page Builder renders the element (also after moving it)
     *
     * @param {HTMLElement} element
     */
    Preview.prototype.onPreviewRender = function (element) {
        this.widgetPreviewHost = element;
        this.mountPreview();
    };

    /**
     * Puts the preview frame into the rendered element
     */
    Preview.prototype.mountPreview = function () {
        if (this.widgetPreviewFrame) {
            this.widgetPreviewFrame.destroy();
            this.widgetPreviewFrame = null;
        }
        if (this.widgetPreviewData && this.widgetPreviewHost && this.widgetPreviewHost.isConnected) {
            this.widgetPreviewFrame = frame.mount(this.widgetPreviewHost, this.widgetPreviewData,
                this.messages.EMPTY_PREVIEW);
        }
    };

    return Preview;
});
