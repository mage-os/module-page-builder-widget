# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](http://semver.org/spec/v2.0.0.html).

# 2.0.0 - unreleased
A major version: the stage previews are rendered by the storefront, and Magento's own widget schema is used again.
Custom preview templates and preview settings need changes (see "Upgrading from 1.x"). Content saved by 1.x keeps
working.
### Upgrading from 1.x
- **Make a backup of the database before you upgrade.** Content saved by 2.0 must not be edited with 1.5.0 or older again:
  Page Builder then shows the whole page, block or description as one HTML Code element, and saving it stores that, without
  its Page Builder structure. To go back to 1.x, also restore the content from the backup (`cms_page`, `cms_block`, product
  and category descriptions).
- **Preview options move into the widget's parameters.** The module no longer replaces Magento's widget schema (XSD)
  and widget config converter, so `<previewTemplates>`, `<previewBlock>`, `<previewBlockArguments>`, `<previewCss>`
  and `<previewJs>` and the schema `urn:magento:module:MageOS_PageBuilderWidget:etc/widget.xsd` are gone. Declare the
  options as the data of a hidden block parameter `pagebuilder_preview` (items `templates`, `block`, `arguments`,
  `objects`, `css`, `js`; README, "Stage previews", and `docs/widgets-with-previews.md` have the mapping) and point
  `xsi:noNamespaceSchemaLocation` to `urn:magento:module:Magento_Widget:etc/widget.xsd`. A widget.xml that still has
  the old elements keeps working without its preview options, and the system log names the file: this upgrade guard
  is deprecated and will be removed in a later major version. Removed classes: `Model\Config\Converter`,
  `Plugin\Model\Config\SchemaLocator`.
- **Preview templates** (`templates`) are rendered by the storefront: move them to `view/frontend` (or `view/base`)
  and write them as storefront templates. Admin-only code (admin URLs, backend blocks or view models) no longer works
  in them. See the README, "Stage previews".
- **`js`** must be a static script file (`Vendor_Module::js/file.js`); **`css`**, **`block`**, **`arguments`** and
  **`objects`** are applied by the storefront as well.
- **Removed:** the preview templates, blocks and styles this module shipped for Magento's own widgets (catalog products
  list, new, recently compared and viewed products, product, category and CMS page links, CMS static block, review
  summary, guest form): those widgets are previewed with their real storefront templates. Removed classes:
  `Block\Adminhtml\Widget\Preview\NewWidget`, `ProductsList`, `ReviewRenderer`, `Block\Adminhtml\Widget\PreviewAssets`
  and `ViewModel\Adminhtml\Widget\Preview\ProductImagePreview`, with `etc/widget.xml` (the preview mappings of those
  widgets) and `view/adminhtml/templates/preview-assets.phtml`. Code, layout or `widget.xml` that referenced them must be
  updated.
- **Stored content:** elements store only the widget directive. The `content_settings` attribute is no longer written
  and is removed the next time content is saved in Page Builder; code that read it must read the directive instead.
- **Directive values:** values that Magento's directive parser would change (with `{`, `}`, `%` or a line break) are
  url-encoded when a widget is saved. Widget blocks receive them decoded, as before; code that parses the stored
  content itself must url-decode such values. Text with a `%` sequence saved by 1.x (`100%25`) was always shown decoded on
  the storefront (`100%`): once the element is saved again, the storefront shows it as the form does.
  A single word with a sequence like `%0A` or `%25` (`Promo%0Acode`) inserted with Magento's own "Insert Widget" is shown
  decoded in the form: check it before saving (README, "Values Magento's directive parser would change").
- **Previews need the storefront:** the admin calls the storefront to render previews. If the server can't reach its
  own public URL, set "Storefront URL for Widget Previews" (new setting, see the README).
- **Options form:** it is loaded from `pagebuilderwidget/contenttype_widget/options` instead of Magento's
  `admin/widget/loadOptions`. The permission stays Content > Widgets (`Magento_Widget::widget_instance`).
- **Removed classes:** the URL providers `WidgetDataUrl`, `WidgetFormUrl` and `WidgetSaveFormUrl` (now one
  `Model\Config\ContentType\AdditionalData\Provider\RouteUrl` with virtual types), `Component\Form\WidgetData`
  (unused), `Plugin\WidgetContentSettingsCleanup` (now `Plugin\PrepareWidgetElements`). `Metadata` no longer takes a
  `Registry` (the `skip_widgets` registry key was never set for this request).
- **Directives:** the `pagebuilder_widget_directive="1"` parameter is no longer written into every directive (nothing
  read it); content saved before keeps it, harmlessly. The Build response has no `widgetData` key any more (it was a
  copy of `widgetDeclaration`).
- The thumbnails of templates saved with "Save as Template" show an empty box for CMS Widget elements. The templates
  themselves are saved completely.
- `etc/module.xml` no longer loads after `Magento_CatalogWidget` and `Magento_Wishlist` (only the removed admin
  preview templates needed them); `composer.json` now lists `magento/framework`, `magento/module-backend`
  and `magento/module-ui`.
- Deploy the admin static content after upgrading: the module's admin styles are now compiled (`_module.less`).
- **Requires Magento 2.4.7 or later (or the Mage-OS releases based on it) and PHP 8.2 or later**: the Magento modules
  are required with real version constraints instead of `*`, matching the versions CI tests. **`guzzlehttp/guzzle`
  `^7.17.4`** (was `^7.5`): older versions have published security advisories; a store with an older Guzzle locked
  updates it with the module (`composer require mage-os/module-page-builder-widget:^2.0 -W`).
- `Model\Preview\StorefrontClient` takes an `InternalUrlValidator` as a new constructor argument.
### Changed
- The stage header is aligned to the left instead of centered, so the store view selector added to it fits.
- The "Preview widgets as" store view selector has its own light surface, like the width picker of
  `mage-os/module-page-builder-viewports` next to it, so it is readable on the dark stage header of Magento's admin
  theme and on the light one of the Mage-OS admin theme.
- README: new introduction and feature list, and new screenshots in `docs/images` (the documentation folder is now
  `docs/`, excluded from Composer archives by `.gitattributes` with `.github/`); the old screenshot is removed.
- PHPStan level 8 and the Magento coding standard report no errors or warnings; the admin LESS uses variables and
  Magento's LESS conventions (no visual change).
- The "Save Widget Configuration" button of the CMS Widget element is hidden (commented out in the template): Page
  Builder's "Save" builds the widget the same way.
- Stage previews are rendered by the storefront of the previewed store view, with the widget's own storefront template
  and the theme's styles, and shown in iframes (Hyvä, Luma and other themes). All previews of a stage are loaded in one
  request; the admin signs it, and the storefront only renders signed requests. See the README, "Stage previews".
- A "Preview widgets as" store view selector in the stage toolbar of CMS pages and blocks; products and categories use
  the admin scope switcher. The custom theme of the page, product or category is used when set.
- The element stores only the widget directive: the `content_settings` attribute (a second copy of the values plus the
  rendered preview HTML) is no longer written. The form reads the widget and its values from the directive. Existing
  content keeps working; the attribute is dropped the next time the content is saved in Page Builder.
- Preview options are declared in a hidden `pagebuilder_preview` block parameter of Magento's own widget schema
  (items `templates`, `block`, `arguments`, `objects`, `css`, `js`) instead of the module's own schema and config
  converter, which replaced Magento's for every module. The parameter is removed from the widget forms and never
  written to a directive or a widget instance; another module can change a single option (items merge by name).
- Preview options are applied by the storefront: preview templates must be storefront templates (`view/frontend` or
  `view/base`), and the `js` option is a static script file. The preview templates, blocks and styles this module shipped for Magento's own widgets are
  removed: those widgets are previewed with their real templates.
### Added
- A "Reload widget previews" button in the stage toolbar: loads the previews again after a block or product they show was
  changed in another tab, without reloading the page.
- A "Hide element frames" button next to Page Builder's Desktop and Mobile buttons, with a tooltip. It hides what the
  stage draws around the content and the storefront does not have (15px frames around rows, column groups and
  columns, the row names in them, the 1px border and outline of every element, the 1px gaps between rows and between
  columns), so the content has its storefront width and widgets in columns are shown at the width of their element
  without scaling. The element under the mouse keeps its outline. Preview only, nothing is saved. Triggers
  `stage:framesHiddenChangeAfter` for other modules.
  The button has its own light surface, so it is readable on the dark stage header of Magento/backend and on the light
  one of the Mage-OS admin theme.
- A loader while the widget types and the options of a CMS Widget element are loaded, and in the editor's "Insert Widget"
  dialog: they stayed empty. The widget can't be saved meanwhile.
- The stage header wraps on narrower screens, so the template buttons do not cover the controls added to it.
- Translations: `i18n/en_US.csv` and `i18n/it_IT.csv` (Italian) for the CMS Widget element, its previews, the
  settings.
- A README section on the security of preview scripts (`js` option).
- Setting "Storefront URL for Widget Previews" for servers that can't reach their own public URL, and a timeout setting
  ("Widget Preview Timeout (seconds)").
- The Storefront URL for Widget Previews only accepts `http://` and `https://` URLs with a host name (no user name,
  password, query or fragment); a value set outside the admin (`env.php`, `config.php`) that isn't one is ignored with
  a warning in the log.
- `SECURITY.md` (report vulnerabilities to security@mage-os.org or through GitHub's private vulnerability
  reporting), `phpstan.neon` (level 8), `phpunit.xml.dist`, `phpcs.xml.dist` and `require-dev` for running the checks
  in the module folder.
- JavaScript tests (`Test/Js`, Jasmine) for the widget form, the values of directives and the previews.
- Integration tests (`Test/Integration`) for the CMS Widget element's controllers, the signed storefront preview and
  the module's wiring.
- README sections "Compatibility", "Configuration", "Troubleshooting", "Tests" and "Security".

### Fixed
- Editors without Content > Widgets got "A technical problem with the server created an error" on every page with a CMS
  Widget element. Only the element says now that they may not preview widgets.
- "Preview widgets as" stayed as it was when the store views of the page or block were changed while editing: it is
  read again each time the stage is opened.
- Each preview request was counted as a visitor of the storefront (`customer_visitor`).
- Security: the preview of a widget with preview `js` ran its scripts, and any inline script in the widget's HTML, with
  the admin's origin and session. Its iframe now has an origin of its own (`sandbox="allow-scripts"`) and is sized by
  messages. A preview script can no longer use `localStorage`, `sessionStorage` or cookies.
- A double quote in a product condition (`5" pipe`) broke the saved widget: the storefront showed an error instead of
  the products. Conditions are stored as Magento's "Insert Widget" stores them.
- No previews ("The storefront did not return the previews") when those of one request were larger than about 1 MB, for
  example ten product lists.
- Previews of a store view that shares its base URL with another one had that one's language: translations, theme files
  and the page's `lang`.
- Previews were unstyled with "Use CSS critical path" (Stores > Configuration > Advanced > Developer): style sheets that
  a script switches on once they are loaded are switched on in the preview.
- Previews shared the block cache with the storefront. After the preview of a product list, "Add to Cart" on a page with
  the same list could return to the address of the preview (404). Previews don't use that cache now, so they are always
  current too.
- Widgets over 64 KB, or with a single brace in a value, had no preview. The limit is 256 KB now, and a refused widget gets a
  message that says why.
- A category with "Use Parent Category Settings" was previewed with its own custom theme.
- The "Preview widgets as" selector offered inactive store views without a hint: they are marked now.
- The messages of failed previews showed the storefront's URL, also an internal one, to every user of the element. Only
  the log has it now.
- One widget that stops the storefront page (fatal error, `exit`) or is too slow left up to 50 elements without a preview.
  The stage asks again for parts of the batch, so only that element has none, and the log names its directive.
- Other admin requests of the same user waited while previews were rendered (session lock).
- Choosing "-- Please Select --" for an existing widget and saving kept the widget without a word. "Save" asks for a
  widget type now. An element whose widget type doesn't exist (its module is disabled) can still be saved unchanged.
- A preview that failed once stayed that way until the page was reloaded. It is asked for again now.
- A widget that fails while its preview is rendered showed Magento's error text as if it were its content. The stage says
  now that the widget could not be rendered, and the log has the error and the directive.
- The previews used the custom theme of a page, product or category also outside its "from" and "to" dates, and a custom
  theme that was deleted gave no previews at all (HTTP 500): the store view's theme is used then.
- HTML-encoded text in a CMS Widget element that is not a widget directive was output as HTML on the storefront, without
  the check Magento does on saved content. It stays encoded now.
- Widget values that start with `$` (`$100 off`) reached the widget empty, and a backslash at the end of a value damaged
  the parameters after it ("Insert Widget" and the CMS Widget element).
- A module that changed one entry of a nested array in another widget's preview `arguments` broke the configuration of
  all widgets ("More than one node matching the query").
- When the options of a newly selected widget type could not be loaded, saving kept the widget selected before without a
  word. The element can't be saved then, and "Save" loads the options again. An error Magento answers instead of the
  options is shown.
- After selecting another widget type, the options of the type before stayed until the new ones were loaded, and saving meanwhile
  built the new widget from them.
- Saving a CMS Widget element with an empty required field below or above the visible part of the form seemed to do nothing:
  it scrolls to the first message.
- README: the settings are under Stores > Configuration > **General** > Content Management > Page Builder CMS Widget,
  and the timeout setting is now described.
- CMS Widget elements read through GraphQL (CMS pages and blocks, product and category descriptions) got the extra
  HTML-encoding of Page Builder (`Tom &amp; Jerry`): prepared as on the storefront.
- Re-opening a CMS Widget element: until its options form was loaded, saving could build the directive from the form of
  the element opened before, and a late answer to an earlier opening could select that element's widget type.
- A CMS Widget element in a product or category description (Page Builder) printed Magento's own widgets with the
  extra HTML-encoding of the stored directive (`Tom &amp; Jerry`): the decode that CMS pages and blocks got now runs
  for catalog attributes too (`Plugin\PrepareWidgetElements` on `Magento\Catalog\Helper\Output`).
- A removed CMS Widget element still requested its preview on every store view switch of the stage.
- Values of multiselect parameters (lists) were not escaped like the other parameter values.
- The value of a select without options was saved as it was posted; it is sanitized like a text value now.
- The widget form script: the "-- Please Select --" text was used as an option value, the type list and the options
  form called each other, an implicit Prototype global was used; it is now one flow (load the types, select the type
  of the directive, load its form once).
- The admin styles of the module were never compiled (`_extend.less` is only read in themes; now `_module.less`)
- Keep the widget when its preview cannot be rendered: a widget without a `previewTemplates` mapping could not be saved in the CMS Widget element (#23, #24 by @lucafuser)
- A select with a `source_model` was always saved with its first option, and an option given as a plain label
  (`key => label`, as Magento's select element accepts) was never accepted (#25, #26 by @lucafuser)
- The widget form is serialized like a browser submit: with two fields of the same name the last one wins, unchecked checkboxes/radios and disabled fields (also in a disabled `<fieldset>`) are left out, and a list replaces a single value of the same name before it (#27, #28 by @lucafuser)
- A value containing `{` or `}` was shown url-encoded when the element was opened again (Magento url-encodes such values in the directive). Text with a `%` sequence of its own, as 1.x and Magento's "Insert Widget" stored it (`Sale %41 off 100%25`), is shown as it was entered
- Errors of the CMS Widget form (for example a widget that can't be built) are now shown in the form instead of the save silently doing nothing
- Previews of widgets without `previewJs` contained an empty `x-magento-init` script; the preview assets are always rendered through the secure HTML renderer
- Text values reached the widget escaped twice, so a template printing them with `escapeHtml()` showed `Tom &amp; Jerry` for "Tom & Jerry": the element stores the directive as the text of its div, which Page Builder HTML-encodes once more, and the CMS filter passed that layer on. The storefront now removes it before the directive is read, so the widget gets its values escaped once, like a widget instance of Magento itself. Saved content is not changed; elements saved before this version render correctly as well.
- Re-opening a CMS Widget element loaded its options form twice (and the widget type list twice); edits made before the second load were lost
- The CMS Widget form was labelled "Text"; the `Metadata` controller declares `HttpPostActionInterface`
- With Hyvä Widgets installed no CMS Widget element could be saved (`TypeError: trim(): Argument #1 ($string) must be of type string, true given`): the `pagebuilder_widget_directive` parameter is now a string
- Values that Magento's directive parser changes are url-encoded when a widget is saved, in the CMS Widget element and with the editor's "Insert Widget" button: `%` sequences were decoded (`100%25` showed as `100%`, a link lost its `%20`), a `"` in a value with braces cut the value and the following ones, and with Hyvä Widgets installed a value with a line break had its `"` changed to `'` and lost everything after a `}}` (`{{media url="..."}}` images in a WYSIWYG). See the README, "Values Magento's directive parser would change". Widgets already saved change only when they are saved again.
- "Insert Widget": a value with a double quote was cut at the quote when the widget was opened again in a Page Builder Text element (Page Builder writes the quote as `\"` while editing), and saving the dialog stored it cut. The dialog now reads the values with a mixin, and shows url-encoded values decoded.

# 1.5.0 - 2026-05-14
### Added
- Declare PHP 8.5 compatibility in composer.json (now explicitly supports PHP 8.1 through 8.5)
### Fixed
- Fix previewTemplates xml node merge adding reference to xml config reader
- Guard `preg_replace_callback` in `WidgetContentSettingsCleanup` against null/empty content to avoid PHP 8.5 deprecation on null subjects
- Harden `Build::sanitizeWidgetParams` so `preg_replace`/`escapeHtml` never receive non-string values (centralized in `sanitizeStringValue`)
- Loosen `Build::isTypeValid` signature to accept mixed input from the request and validate type safely
- Add missing `getCacheKey(): string` / `getCacheKeyInfo(): array` return types on `Block\Adminhtml\Widget\Preview\NewWidget` to match parent contracts
- Consolidate `use` imports across `Block\Adminhtml\Widget\Preview\*` and related files

# 1.4.1
### Fixed
- Fix getCacheKey() return type from array to string matching parent contract

# 1.4.0
## Updated
- Update composer JSON making the module installable for Magento Opensource also

# 1.3.2
### Fixed
- Fix CSS issue hiding other modal form labels by @melindash (#10)

# 1.3.1
### Fixed
- Improve security and avoid script injection through admin widget preview builder controller

# 1.3.0
### Fixed
- Fix minor code syntax issues and dependencies declaration, add control on widget_type parameter passed for widget preview on adminhtml

# 1.2.0
### Fixed
- Fix not useful and broken validation on pagebuilder widget form ui component

## 1.1.1
### Updated
- Remove content_settings attribute on frontend for pages and blocks widgets placed into content

## 1.1.0
### Fixed
- Fix error for xml compilation on developer mode

## 1.0.0
### Added
- First Commit, now is possible to use CMS widgets with own previews inside pagebuilder with a dedicated component!
