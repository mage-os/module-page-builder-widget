/**
 * Adds the "Hide element frames" and "Reload widget previews" buttons and the "Preview as" store view selector of the CMS
 * Widget previews to the stage header (next to the viewport switcher). The selector is shown on CMS pages and blocks with CMS Widget elements, when there is more than one store view to
 * choose from.
 */
define([
    'Magento_PageBuilder/js/events',
    'MageOS_PageBuilderWidget/js/preview/context',
    'MageOS_PageBuilderWidget/js/preview/frames',
    'MageOS_PageBuilderWidget/js/preview/loader'
], function (events, previewContext, previewFrames, previewLoader) {
    'use strict';

    // the store views of the page or block can have changed since the stage was open the last time
    events.on('stage:fullScreenModeChangeAfter', function (args) {
        if (args.fullScreen && previewContext.widgetCount()) {
            previewContext.refreshOptions();
        }
    });

    return function (PageBuilder) {
        Object.defineProperty(PageBuilder.prototype, 'viewportTemplate', {
            configurable: true,

            /**
             * @returns {String}
             */
            get: function () {
                return 'MageOS_PageBuilderWidget/preview/viewport-switcher';
            }
        });
        PageBuilder.prototype.widgetPreviewContext = previewContext;
        PageBuilder.prototype.widgetPreviewFrames = previewFrames;
        PageBuilder.prototype.widgetPreviewLoader = previewLoader;

        return PageBuilder;
    };
});
