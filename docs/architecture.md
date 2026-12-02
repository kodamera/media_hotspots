# Architecture

How the module is built, and the reasons behind the choices that are not
obvious from the code.

## The pieces

| Piece | Where | Role |
| --- | --- | --- |
| Media source `hotspot_image` | `src/Plugin/media/Source/HotspotImage.php` | Marks a media type as a hotspot image. Otherwise identical to core's image source. |
| Field type `media_hotspot` | `src/Plugin/Field/FieldType/MediaHotspotItem.php` | One pin: `x`, `y`, `title`, `body`, `format`, `url`, `link_title`, `variant`. Multi-value, one item per pin. |
| Formatter `media_hotspots` | `src/Plugin/Field/FieldFormatter/MediaHotspotsImageFormatter.php` | Renders the image with its pins. The main output of the module. |
| Formatter `media_hotspot_list` | `src/Plugin/Field/FieldFormatter/MediaHotspotListFormatter.php` | Renders the pins as a plain list, as a text alternative. |
| Widget `media_hotspot_default` | `src/Plugin/Field/FieldWidget/MediaHotspotDefaultWidget.php` | Plain form fields per pin. Works without JavaScript. |
| Widget `media_hotspot_editor` | `src/Plugin/Field/FieldWidget/MediaHotspotEditorWidget.php` | The same fields with the image on top to click and drag on. |
| Translation | `src/Hook/TranslationHooks.php` | Pin IDs, and positions shared between languages. See [Translation](#translation). |
| Hooks | `src/Hook/MediaHotspotsHooks.php` | Help, the theme hook and its suggestions, the media library widget preview, the media library grid display when Media Library is installed afterwards. There is no `.module` file. |
| Template `media_hotspots` | `templates/media-hotspots.html.twig` | All front-end markup. |
| Front-end scripts | `js/media-hotspots.js`, `js/media-hotspots.controls.js` | Placing panels, and zoom plus full screen. |
| Editor script | `js/media-hotspots.editor.js` | The visual editor in the media form. |
| Default config | `config/install` | The media type "Hotspot image" with its fields and displays. |
| Optional config | `config/optional` | Block and paragraph types, and media library displays (the image with its pins drawn, not clickable, in the grid). |

## Data model

A hotspot image is a media entity with two fields:

- an image field, which is the media source field
- a `media_hotspot` field holding the pins

Positions are stored as percent of the image's width and height, so pins stay
in place at any rendered size and with any image style of the same
proportions.

`title` is required because it is the pin's accessible name. `body` is
formatted text with its own `format`. `url` is a path or absolute URL, checked
on input and again on output (`buildUrl()` drops anything with a dangerous
protocol).

`variant` is a key from the field's `variants` setting, a map of key to label
that a site fills in. The module only passes the key to the markup: what a
variant looks like is the theme's business.

`id` is a UUID that tells one pin from another. It is set when a pin is first
saved and never shown.

### Translation

Translation uses core's column synchronization, the same that shares the file
of an image field between languages and translates its alt text. The field
type declares two column groups: "Hotspots and their position" (`id`) and
"Title, text and link" (`title`, `body`, `format`, `url`, `link_title`).

Content Translation tells the values of a field apart by the columns it
synchronizes. That is why the group holds the ID and not `x` and `y`: a
position changes when a pin is moved, and core would then pair the pin with
the translation of whichever pin had its place in the list. With the ID, core
handles adding, removing and reordering.

`TranslationHooks` does the two things core cannot:

- `assignIds()` runs before Content Translation and gives new pins an ID. It
  always runs. Pins saved without one, as by an import or over an API, are
  matched to the pins that were there: by position, then by place in the
  list. Only what is left gets a new ID.
- `synchronizePositions()` runs after it and copies `x`, `y` and `variant`
  to the other languages, by ID. A pin that is new gets all its values
  copied, where core would give it the texts of the pin that had its place.
  It only acts when the group is synchronized, which is the default once
  translation is switched on for the media type.

The language copied from is the one Content Translation copies from
(`getSourceLangcode()` mirrors `synchronizeFields()`): the one being saved,
or, when a draft is published over a newer published version, one of the
others, which hold what is published now.

That last rule is why a draft cannot move a pin. Core already refuses a
draft that adds or removes one, since that changes a synchronized column.
The `MediaHotspotsSharedPositions` constraint refuses a move the same way.
Drafts translate. The published version is where pins are placed.

In the editor the ID is a hidden field in each row, not a server-side value:
rows can be dragged, and after a rebuild a value would belong to another row
than the one it was typed in.

## Decisions

**A media type, not a paragraph or block.** Media is the one thing every
editor in Drupal can already embed: reference fields, CKEditor 5, Gutenberg,
Layout Builder, Paragraphs. Building on it means one hotspot image is reusable
everywhere, and the block and paragraph types are thin wrappers holding a
media reference.

**Its own media source.** `HotspotImage` adds nothing to core's `Image`. It
exists so code can ask "is this a hotspot image?" with
`$media->getSource() instanceof HotspotImage` instead of comparing bundle
names. Sites can then create more media types of this kind, with any name.

**A field item per pin, not JSON in a text field.** Each pin is validated,
translated, revisioned and exposed to Views, JSON:API and search like any
field value. The cost is a custom field type and widget.

**The formatter sits on the image field, not on the pin field.** The image
then renders also before any pins exist, and image styles and lazy loading
come from core's image formatter, which this one extends. It reads the pins
from whichever `media_hotspot` field the media type has. The pin field itself
is hidden in the display.

**Images the core way, nothing site-specific.** The formatter extends core's
image formatter, so image styles, lazy loading and cache tags come from core.
A responsive image style is offered when the Responsive Image module is
installed, without depending on it. The module never depends on a particular
image module: a site with its own pipeline builds the image in a template
override from the `media` and `file` variables.

**Pins are percent of the uploaded image**, so every image style has to keep
its proportions. That cannot be enforced, since whether a style crops depends
on the image, so `changesProportions()` tries the style on a wide and a tall
image and the settings summary warns.

**The zoom image loads on first zoom.** At four times zoom the displayed image
is too small to stay sharp, and serving the large file to everyone would cost
the visitors who never zoom. The script preloads it off screen and swaps it in.

**Panels are native popovers.** Opening, closing, Escape, click outside and
focus return come from the browser. Without JavaScript a pin still opens its
panel, centred on the screen. The script only moves the panel next to its pin.

**Scripts and required CSS select on data attributes.** Classes are left
entirely to themes. See "What a template must keep" in
[theming.md](theming.md), which is the contract between template, CSS and
scripts. A change to any of the three has to keep that table true.

**Required CSS and look are separate files.** Library groups `component` and
`theme`, so a theme can switch the look off with `libraries-override` and keep
a working image. No `@layer` and no `:where()`: both would let a theme's
element resets, such as Tailwind's preflight on `button`, win over the
module's CSS.

**Zoom transforms the stage.** The stage holds the image and the pins, so one
`transform` moves both and no pin needs recalculating. Pins get the inverse
scale to keep their size on screen. The viewport around the stage clips it,
but only while zoomed.

**The editor widget keeps the form fields as source of truth.** The script
reads and writes the regular Form API fields and draws the image above them.
Saving, validation, Ajax "add another" and text editors work as in any
multi-value field, and without JavaScript the plain fields remain.

## Rendering, step by step

1. A media entity is viewed in some view mode. Its display uses the
   `media_hotspots` formatter on the image field.
2. The formatter builds the image with core's `ImageFormatter`, reads the
   pins, and decides `interactive`: the setting must be on and the current
   route must not be one of `PREVIEW_ROUTES`.
3. It returns a `media_hotspots` render array with the image, pins, the zoom
   and full screen flags, the ratio of the image as shown, the URL of the zoom
   image, the media and file entities, and the bundle and view mode for
   template suggestions.
4. It attaches one library: `media_hotspots.preview` (styles only) when
   static, `media_hotspots` when interactive, `controls` when zoom or full
   screen is on.

The output varies by route name, which is added as a cache context.

## Static previews

Editors render media inside the content being edited. Pins that open panels
there would get in the way, so those renders are static: pins drawn as plain
elements, no panels, no buttons.

| Where | How it becomes static | How the styles get there |
| --- | --- | --- |
| CKEditor 5 | Route `media.filter.preview` is in `PREVIEW_ROUTES`. | `media_hotspots.ckeditor5.yml` loads the `ckeditor` library when media embedding is on. |
| Gutenberg | Routes `gutenberg.media.render` and `gutenberg.entity.render` are in `PREVIEW_ROUTES`. | `media_hotspots.gutenberg.yml` lists a library under `libraries-edit`, which Gutenberg also injects into its editor iframe. |
| Media library widget | `MediaHotspotsHooks::mediaLibraryWidgetFormAlter()` renders the selection with `interactive` false. | The `widget` library, attached by the same hook. |

## Optional integrations

Nothing in `media_hotspots.info.yml` depends on Paragraphs, Block Content,
Media Library or Gutenberg. Each integration is either optional config, which
Drupal installs when the modules it depends on are present, or a discovery
file the other module reads (`*.ckeditor5.yml`, `*.gutenberg.yml`). Keep it
that way: a new integration must not add a hard dependency.

Optional config that does not use a plugin of this module, such as a block
type, has an enforced dependency on it. Without one it stays behind on
uninstall.

## Tests

| Test | Covers |
| --- | --- |
| `Kernel/HotspotImageRenderTest` | The default media type, rendering, static previews per route, formatter settings, image styles, responsive image styles, the media library widget. |
| `Kernel/HotspotFieldTest` | What a hotspot accepts, that every value is escaped on output, the variants setting, the list formatter, storage. |
| `Kernel/OptionalConfigTest` | Integrations appear when their modules are installed after this one. |
| `Kernel/UninstallTest` | Uninstalling leaves no config behind. |
| `FunctionalJavascript/HotspotImageTest` | In a browser: panels, zoom, keyboard, and the visual editor from click to save. |

Looks, dragging, pinch and full screen have no automated tests and are checked
in a browser, see [development.md](development.md).
