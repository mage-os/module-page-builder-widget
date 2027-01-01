/**
 * Shows a CMS Widget preview in an iframe with the store's own head (theme styles) and body classes, so admin and
 * theme styles never meet and the theme's media queries work.
 *
 * The iframe is as wide as the page the widget would be on (the stage, or Page Builder's mobile width), the widget
 * inside it as wide as the element, and the rest is clipped: a widget in a narrow column gets the breakpoint of the
 * page, as on the storefront. The iframe ignores the mouse, so Page Builder's toolbar, editing and drag and drop work
 * over it.
 *
 * Scripts don't run unless the widget declares preview JS. Such a preview is isolated: its iframe has an origin of its
 * own, so neither the script nor the widget's HTML can reach the admin page or its session. The admin can't look into
 * it either, so a small script in it (SIZE_SCRIPT) reports the widget's height and takes the width as messages.
 */
define([
    'underscore',
    'Magento_PageBuilder/js/config',
    'MageOS_PageBuilderWidget/js/preview/frames'
], function (_, Config, previewFrames) {
    'use strict';

    // highest preview an isolated iframe may ask for: its messages can come from any script of the widget
    var MAX_ISOLATED_HEIGHT = 50000,
        SIZE_SCRIPT = '<script>(' + function () {
            var content = null;

            /**
             * Tells the admin the height of the widget
             */
            function report() {
                if (content) {
                    window.parent.postMessage({
                        mageosPbwHeight: Math.ceil(content.getBoundingClientRect().height)
                    }, '*');
                }
            }

            window.addEventListener('message', function (event) {
                if (event.source === window.parent && content && event.data &&
                    typeof event.data.mageosPbwWidth === 'number') {
                    content.style.width = event.data.mageosPbwWidth + 'px';
                    report();
                }
            });
            document.addEventListener('DOMContentLoaded', function () {
                content = document.querySelector('.mageos-pbw-preview-content');
                report();
                if (content && window.ResizeObserver) {
                    new window.ResizeObserver(report).observe(content);
                }
            });
            window.addEventListener('load', report);
        } + ')();</script>';

    /**
     * @param {Object} item preview of the widget
     * @returns {Boolean} whether the preview runs scripts, in an iframe with an origin of its own
     */
    function isIsolated(item) {
        return !!(item.js && item.js.length);
    }

    /**
     * @param {String} value
     * @returns {String}
     */
    function escapeAttr(value) {
        return String(value).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
    }

    /**
     * @param {Object} data {head, bodyClass, baseUrl, item: {html, css, js}}
     * @param {Number} width of the element
     * @returns {String}
     */
    function buildDocument(data, width) {
        var item = data.item,
            css = _.map(item.css || [], function (url) {
                return '<link rel="stylesheet" href="' + escapeAttr(url) + '">';
            }).join(''),
            js = _.map(item.js || [], function (url) {
                return '<script src="' + escapeAttr(url) + '"></script>';
            }).join('');

        return '<!DOCTYPE html><html><head><meta charset="utf-8">' + (isIsolated(item) ? SIZE_SCRIPT : '') +
            (data.baseUrl ? '<base href="' + escapeAttr(data.baseUrl) + '" target="_blank">' : '') +
            data.head + css +
            '<style>html,body{background:transparent}html{scrollbar-gutter:auto!important}' +
            '.mageos-pbw-preview-content{box-sizing:border-box;' +
            'display:flow-root}</style>' +
            '</head><body class="' + escapeAttr(data.bodyClass) + '">' +
            '<div class="mageos-pbw-preview-content" style="width:' + width + 'px">' + item.html + '</div>' +
            js + '</body></html>';
    }

    /**
     * @param {HTMLElement} host
     * @returns {HTMLElement} the element whose width the widget gets: the column, or the row, it is placed in
     */
    function getContainer(host) {
        var wrapper = host.closest('.pagebuilder-content-type-wrapper');

        return host.closest('.pagebuilder-column-inner') || (wrapper && wrapper.parentElement) || host.parentElement;
    }

    /**
     * @param {HTMLElement} element
     * @returns {Number} content width
     */
    function innerWidth(element) {
        var style = window.getComputedStyle(element);

        return Math.max(0, Math.floor(element.clientWidth - parseFloat(style.paddingLeft || 0) -
            parseFloat(style.paddingRight || 0)));
    }

    /**
     * Width the widget gets on the storefront when it is in a column (row > column group > column line > column).
     * The stage draws frames around the column group, the column line and the column (editing aids that the storefront
     * does not have), so the element is narrower here than on the storefront. The share of the column in its line is
     * the same in both, so the storefront width is that share of the page. Columns inside columns (more than that) are
     * not corrected: the widget is shown at the width of its element.
     *
     * @param {HTMLElement} host
     * @param {Number} elementWidth
     * @param {Number} pageWidth
     * @returns {Number} width to lay the widget out at (the element width when it needs no correction)
     */
    function getStorefrontWidth(host, elementWidth, pageWidth) {
        var column = host.closest('[data-content-type="column"]'),
            line = column ? column.closest('[data-content-type="column-line"]') : null,
            lineWidth,
            columnBox,
            columnStyle,
            share;

        if (!column || !line || !line.parentElement || line.parentElement.closest('[data-content-type="column"]')) {
            return elementWidth;
        }
        lineWidth = line.clientWidth;
        columnBox = column.getBoundingClientRect();
        columnStyle = window.getComputedStyle(column);
        if (!lineWidth) {
            return elementWidth;
        }
        share = (columnBox.width + (parseFloat(columnStyle.marginLeft) || 0) +
            (parseFloat(columnStyle.marginRight) || 0)) / lineWidth;
        if (!(share > 0) || share > 1.001) {
            return elementWidth;
        }

        return Math.max(elementWidth, Math.round(pageWidth * share));
    }

    /**
     * @param {HTMLElement} host
     * @param {Number} elementWidth
     * @returns {Number} width of the page the widget is on, for the active viewport
     */
    function getPageWidth(host, elementWidth) {
        var viewports = Config.getConfig('viewports') || {},
            viewport = viewports[Config.getConfig('viewport')] || {},
            conditions = viewport.conditions || {},
            maxWidth = parseInt(conditions['max-width'], 10),
            stage = host.closest('.pagebuilder-canvas') || host.closest('.pagebuilder-stage'),
            customWidth = parseInt(Config.getConfig('viewportWidth'), 10);

        // a width chosen in another module's width picker (preview only) wins over the viewport's own width
        if (customWidth) {
            return Math.max(customWidth, elementWidth);
        }

        if (maxWidth) {
            return Math.max(maxWidth, elementWidth);
        }

        return Math.max(stage ? stage.clientWidth : 0, elementWidth);
    }

    /**
     * @param {HTMLElement} host element the preview is shown in
     * @param {Object} data preview of the widget (see loader)
     * @param {String} emptyText shown when the widget has no height (content that only its scripts would show)
     * @returns {{layout: Function, destroy: Function}}
     */
    function mount(host, data, emptyText) {
        var container = getContainer(host),
            wrapper = document.createElement('div'),
            empty = document.createElement('div'),
            iframe = document.createElement('iframe'),
            isolated = isIsolated(data.item),
            elementWidth = Math.min(innerWidth(container), host.clientWidth || Infinity),
            contentWidth = elementWidth,
            scale = 1,
            height = -1,
            contentObserver = null,
            containerObserver,
            destroyed = false;

        /**
         * Height of the element = height of the widget
         *
         * @param {Number} newHeight
         */
        function setHeight(newHeight) {
            // set only when it changes: setting it always would make the observers loop
            if (newHeight !== height) {
                height = newHeight;
                iframe.style.height = height + 'px';
                wrapper.style.height = Math.ceil(height * scale) + 'px';
                empty.style.display = height ? 'none' : '';
            }
        }

        /**
         * Reads the height of the widget (not possible in an isolated preview, which reports it: onMessage)
         */
        function fitHeight() {
            var doc = iframe.contentDocument,
                content = doc ? doc.querySelector('.mageos-pbw-preview-content') : null;

            setHeight(content ? Math.ceil(content.getBoundingClientRect().height) : 0);
        }

        /**
         * The height an isolated preview reports. Any script of the widget can send messages: only a number is taken.
         *
         * @param {MessageEvent} event
         */
        function onMessage(event) {
            var reported = event.source && event.source === iframe.contentWindow && event.data ?
                event.data.mageosPbwHeight : null;

            if (!destroyed && typeof reported === 'number' && reported >= 0) {
                setHeight(Math.min(Math.ceil(reported), MAX_ISOLATED_HEIGHT));
            }
        }

        /**
         * Gives an isolated preview the width of the widget; it answers with the height
         */
        function sendWidth() {
            if (iframe.contentWindow) {
                // "*": an isolated iframe has no origin to name
                iframe.contentWindow.postMessage({mageosPbwWidth: contentWidth}, '*');
            }
        }

        /**
         * Sets the widths: the widget is laid out at contentWidth (the width it has on the storefront) and shown at
         * the width of its element, scaled down when it is wider
         */
        function applyWidths() {
            var pageWidth = getPageWidth(host, elementWidth);

            // frames of the stage hidden ("Hide element frames", frames.js): the element is as wide as on the
            // storefront, so the widget is laid out at its width and not scaled
            contentWidth = previewFrames.hidden() ? elementWidth :
                getStorefrontWidth(host, elementWidth, pageWidth);
            scale = contentWidth > elementWidth ? elementWidth / contentWidth : 1;
            wrapper.style.width = elementWidth + 'px';
            iframe.style.width = Math.max(pageWidth, contentWidth) + 'px';
            iframe.style.transformOrigin = '0 0';
            iframe.style.transform = scale < 1 ? 'scale(' + scale + ')' : '';
        }

        /**
         * Widths after a change of the column, the stage or the viewport
         */
        function layout() {
            var doc = iframe.contentDocument,
                content = doc ? doc.querySelector('.mageos-pbw-preview-content') : null,
                reported = height;

            if (destroyed || !host.isConnected) {
                return;
            }
            elementWidth = Math.min(innerWidth(container), host.clientWidth || Infinity);
            applyWidths();
            if (isolated) {
                if (reported >= 0) {
                    // the scale may have changed
                    height = -1;
                    setHeight(reported);
                }
                sendWidth();

                return;
            }
            if (content) {
                content.style.width = contentWidth + 'px';
            }
            height = -1;
            fitHeight();
        }

        wrapper.className = 'mageos-pbw-preview-frame';
        // inline: the clipping must not depend on the admin theme's compiled styles
        wrapper.style.cssText = 'position:relative;overflow:hidden;max-width:100%;';
        iframe.style.cssText = 'position:absolute;top:0;left:0;border:0;display:block;pointer-events:none;';
        // never both: a preview that runs scripts with the admin's origin could act as the admin user
        iframe.setAttribute('sandbox', isolated ? 'allow-scripts' : 'allow-same-origin');
        iframe.setAttribute('tabindex', '-1');
        iframe.setAttribute('aria-hidden', 'true');
        iframe.setAttribute('title', '');
        iframe.addEventListener('load', function () {
            var doc = iframe.contentDocument,
                content = doc ? doc.querySelector('.mageos-pbw-preview-content') : null;

            // srcdoc: not the empty document an iframe starts with
            if (isolated && !destroyed && iframe.srcdoc) {
                if (height < 0) {
                    // nothing reported (yet): show the note instead of an empty element
                    setHeight(0);
                }
                sendWidth();
            }
            if (!content || destroyed) {
                return;
            }
            height = -1;
            fitHeight();
            if (window.ResizeObserver) {
                contentObserver = new window.ResizeObserver(fitHeight);
                contentObserver.observe(content);
            }
        });
        if (isolated) {
            window.addEventListener('message', onMessage);
        }
        wrapper.appendChild(iframe);
        empty.className = 'pagebuilder-block-placeholder mageos-pbw-preview-empty';
        empty.style.display = 'none';
        empty.textContent = emptyText || '';
        host.innerHTML = '';
        host.appendChild(wrapper);
        host.appendChild(empty);
        applyWidths();
        iframe.srcdoc = buildDocument(data, contentWidth);

        containerObserver = window.ResizeObserver ? new window.ResizeObserver(layout) : null;
        if (containerObserver) {
            containerObserver.observe(container);
        }

        return {
            layout: layout,

            /**
             * Stops observing (the element was rendered again or removed)
             */
            destroy: function () {
                destroyed = true;
                window.removeEventListener('message', onMessage);
                if (contentObserver) {
                    contentObserver.disconnect();
                }
                if (containerObserver) {
                    containerObserver.disconnect();
                }
            }
        };
    }

    return {
        mount: mount,
        buildDocument: buildDocument
    };
});
