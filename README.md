# Media Hotspots

Reusable images with interactive hotspots, provided as a media type.

Upload an image once, place pins on it with a title, text and an optional
link, and reuse the same hotspot image anywhere media can go: CKEditor 5,
Gutenberg, Layout Builder, Paragraphs and any media reference field.

- Pins are placed by clicking and dragging on the image.
- Visitors open a pin to read its text. They can zoom in, drag the image and
  show it full screen.
- The look is neutral and easy to replace. Templates and CSS can be overridden
  whatever your front-end setup is.

![A site plan with numbered pins. A pin opens a panel with a title, text and a link, then the image is zoomed in and dragged.](docs/images/demo.gif)

**Status:** early development, not ready for production.

## Requirements

- Drupal 11.3 or later.
- The core Media, Image and Filter modules.
- A browser with the `popover` attribute (all current browsers, since 2024).

Optional, each adds one place to put a hotspot image:

- Media Library, with Block Content or
  [Paragraphs](https://www.drupal.org/project/paragraphs)
- [Gutenberg](https://www.drupal.org/project/gutenberg)

## Installation

Install as any other module, see
[Installing modules](https://www.drupal.org/docs/extending-drupal/installing-modules).

Installing it creates the media type "Hotspot image". No further setup is
needed.

## Creating a hotspot image

1. Go to Content, Media, Add media, Hotspot image.
2. Give it a name and upload an image. Fill in the alternative text.
3. Click the image to add a hotspot. Drag it to move it, or select it and use
   the arrow keys. To line hotspots up exactly, type the numbers under
   "Exact position".
4. Give each hotspot a title. It is required, since screen readers announce
   the pin by it. Text, link and link text are optional. The text takes a
   text format, so with CKEditor 5 on that format it can have bold, lists
   and links.
5. Save.

![The media form: a click on the image adds hotspot 7, its title is typed in the fields below, and the pin is dragged to a new spot.](docs/images/editor.gif)

Each hotspot has its own fields under the image:

![The fields of one hotspot: title, text, link, link text, variant and the closed "Exact position" section.](docs/images/editor-fields.png)

## Kinds of hotspots

A map often has more than one kind of pin, such as venues and bus stops. List
them under Structure, Media types, Hotspot image, Manage fields, Hotspots, as
"Variants". Editors then choose one per hotspot.

The module does not style variants. Each pin gets the chosen key as
`data-media-hotspots-variant` and as a class, for your theme to give a color
or an icon, see [docs/theming.md](docs/theming.md).

## Translation

Hotspot images are translated like other media. Switch translation on for the
"Hotspot image" media type under Configuration, Content language and
translation, and leave the boxes of the Hotspots field as they are.

- Title, text, link and link text are translated per language.
- The hotspots themselves are shared. Adding, moving or removing one in any
  language does so in all of them, and every hotspot keeps its translation.
- A new hotspot starts out in the other languages with the texts it was given,
  ready to be translated.

With Content Moderation, a draft can change titles and texts. Hotspots are
added, moved and removed in the published version, so that one language's
draft cannot undo what another has published.

To give every language hotspots of its own, check "Hotspots and their
position" for the field on that page.

## Where hotspot images can go

- **Any media reference field.** Allow the "Hotspot image" media type.
- **CKEditor 5.** Enable "Embed media" in the text format and allow the
  "Hotspot image" media type.
- **Gutenberg.** Add it with the "Media" block.
- **Layout Builder and the block library.** With Block Content and Media
  Library enabled, a "Hotspot image" block type is created.
- **Paragraphs.** With Paragraphs and Media Library enabled, a "Hotspot image"
  paragraph type is created.

The block and paragraph types are created when their modules are present,
also if those are installed after this one.

In CKEditor 5, Gutenberg and the media library, the image is shown with its
pins drawn but not clickable. On the page they work as usual.

## Zoom and full screen

The "Image with hotspots" formatter has two settings, both on in the default
display of the media type. Change them under Structure, Media types, Hotspot
image, Manage display.

- **Zoom.** Buttons, a double click, Ctrl + scroll or a pinch zoom the image.
  Once zoomed, a drag moves it.
- **Full screen.** A button shows the image on the whole screen. It is left
  out on devices that cannot do that, such as iPhones.

## Image sizes

Images are handled the way Drupal core does it, in the same formatter
settings:

- **Image style.** Any style that keeps the proportions of the image.
- **Responsive image style.** Shown when the core Responsive Image module is
  installed. Serves a size that fits the screen, and takes the place of the
  image style.
- **Image when zoomed.** A larger style, or the original image, loaded the
  first time a visitor zooms in. The zoomed image stays sharp without everyone
  downloading the large file.

Hotspots are placed in percent of the uploaded image. A style that crops it,
such as "Scale and crop", moves them off their spots. The settings summary
warns when a chosen style does that.

A site with its own way of building images can do so in the template, see
[docs/theming.md](docs/theming.md).

## Uninstalling

Delete the hotspot images and the "Hotspot image" media type first, as Drupal
asks for any module that provides a field type. The block and paragraph types
the module created are removed with it.

## Changing the look

- **Adjust** colors and sizes with CSS custom properties.
- **Replace** the look by switching the module's look files off in your theme.
- **Change the markup** by overriding the template, also per media type and
  view mode.

[docs/theming.md](docs/theming.md) has all of it, with examples.

## Accessibility

- Every pin is a button with its title as accessible name, reachable and
  operable by keyboard.
- Panels use the native `popover` attribute: Escape closes them and focus
  returns to the pin. A panel is named by its title and always stays inside
  the screen.
- Zoom and full screen are buttons too. Zooming is never the only way to read
  a pin's text.
- Zoomed in, the arrow keys move the image, and a pin that gets keyboard
  focus is moved into view.
- The "List of hotspots" formatter renders the pins as plain text, as a text
  alternative or for search indexing.

## More documentation

- [docs/theming.md](docs/theming.md): custom properties, switching the look
  off, overriding templates, what a template must keep.
- [docs/architecture.md](docs/architecture.md): how the module is built and
  why.
- [docs/development.md](docs/development.md): local setup, checks, the test
  site, how to add support for another editor.
- [AGENTS.md](AGENTS.md): the short brief for coding agents.

## Maintainers

Maintained by [Kodamera](https://www.kodamera.se).
