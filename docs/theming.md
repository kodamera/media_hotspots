# Theming

The module ships a neutral look and stays out of the way of yours. Nothing
here depends on a particular CSS setup: plain CSS, Sass, Tailwind and
component libraries all work the same way.

There are three levels. Pick the lowest one that does the job.

1. [Adjust the default look](#1-adjust-the-default-look) with custom
   properties.
2. [Replace the look](#2-replace-the-look) and keep the markup.
3. [Change the markup](#3-change-the-markup) with your own template.

## How the CSS is split

Each library keeps what is needed to work apart from the default look.

| File | Library group | What it does |
| --- | --- | --- |
| `css/media-hotspots.css` | component | Places pins on the image and panels next to pins. |
| `css/media-hotspots.theme.css` | theme | Colors, sizes, shadows of pins and panels. |
| `css/media-hotspots.controls.css` | component | Clipping, dragging and full screen layout for zoom. |
| `css/media-hotspots.controls.theme.css` | theme | The row of zoom and full screen buttons. |

The component files select on `data-media-hotspots-*` attributes. The theme
files select on `.media-hotspots__*` classes. That is what lets you drop or
rename every class without breaking anything.

All selectors are a single class or attribute, so one class of your own,
loaded after the module's CSS, is enough to win.

## 1. Adjust the default look

Set custom properties on `.media-hotspots` or any ancestor.

    .media-hotspots {
      --media-hotspots-pin-bg: #0a7a5c;
      --media-hotspots-panel-radius: 0;
    }

| Property | Default | Styles |
| --- | --- | --- |
| `--media-hotspots-pin-size` | `clamp(1.5rem, 5%, 2rem)` | Pin diameter. The percentage is of the image width. Keep it at 24 pixels or more, the smallest target WCAG 2.2 accepts. |
| `--media-hotspots-pin-bg` | `#1d4ed8` | Pin background. |
| `--media-hotspots-pin-color` | `#fff` | Pin number. |
| `--media-hotspots-pin-border` | `#fff` | Pin border. |
| `--media-hotspots-focus` | `#1d4ed8` | Focus outline of pins and buttons. |
| `--media-hotspots-panel-width` | `20rem` | Panel width, capped to the screen. |
| `--media-hotspots-panel-bg` | `#fff` | Panel background. |
| `--media-hotspots-panel-color` | `#1f2937` | Panel text. |
| `--media-hotspots-panel-radius` | `0.5rem` | Panel corners. |
| `--media-hotspots-control-bg` | `#1f2937` | Zoom and full screen buttons. |
| `--media-hotspots-control-color` | `#fff` | Their icons. |
| `--media-hotspots-control-size` | `2.5rem` | Their width and height. |
| `--media-hotspots-controls-height` | control size + `0.5rem` | Room full screen leaves below the image for the buttons. Set it if your buttons are taller. |

### Variants

When the hotspot field has variants, a pin with one chosen gets the key as an
attribute and as a class. The module gives them no look of their own.

    .media-hotspots__pin--stop {
      --media-hotspots-pin-bg: #b45309;
    }

    [data-media-hotspots-variant="stop"] { … }

In a template the key is `pin.variant`.

## 2. Replace the look

Switch the theme files off in your theme's `.info.yml`. The pins still sit in
the right place and zoom still works, but nothing has a color or a size until
you style it.

    libraries-override:
      media_hotspots/media_hotspots:
        css:
          theme:
            css/media-hotspots.theme.css: false
      media_hotspots/media_hotspots.preview:
        css:
          theme:
            css/media-hotspots.theme.css: false
      media_hotspots/controls:
        css:
          theme:
            css/media-hotspots.controls.theme.css: false

`media_hotspots.preview` is the styles-only library used for static previews,
such as in CKEditor 5. Leave it on if you want the default look in the editor.

Then style the classes from your own CSS:

    .media-hotspots__pin {
      width: 2rem;
      aspect-ratio: 1;
      border-radius: 50%;
      background: var(--brand);
      color: white;
    }

## 3. Change the markup

Copy `templates/media-hotspots.html.twig` to your theme. More specific names
win:

- `media-hotspots.html.twig`
- `media-hotspots--BUNDLE.html.twig`, for example
  `media-hotspots--hotspot-image.html.twig`
- `media-hotspots--BUNDLE--VIEW-MODE.html.twig`

The variables are documented at the top of the template.

With utility classes you typically do level 2 and 3 together: switch the look
off, then put your classes in the template.

    <button type="button" data-media-hotspots-pin
      class="grid size-8 place-items-center rounded-full bg-brand text-white"
      style="--media-hotspots-x: {{ pin.x }}%; --media-hotspots-y: {{ pin.y }}%;"
      popovertarget="{{ pin.id }}">

### What a template must keep

Classes are only for styling. The scripts and the component CSS use the
following, so keep them.

| Keep | On | Used for |
| --- | --- | --- |
| `data-media-hotspots="interactive"` or `"static"` | Wrapper | Finding the image. Scripts only run on `interactive`. |
| `data-media-hotspots-zoomable` | Wrapper, when zoom is on | Zoom styles: dragging, pins that keep their size. |
| `style="--media-hotspots-ratio: …"` | Wrapper | Fitting the image inside the screen in full screen. |
| `data-media-hotspots-zoom-src="URL"` | Wrapper, when a zoom image is set | The larger image to load on the first zoom. |
| `data-media-hotspots-viewport` | Element around the stage | Clipping the zoomed image. Must be a direct child of the wrapper. |
| `data-media-hotspots-stage` | Element holding the image and pins | What zooming scales and moves. Pins are placed relative to it. |
| `data-media-hotspots-pin` | Each pin | Placing it, and telling a pin from the image when clicking. |
| `style="--media-hotspots-x: …; --media-hotspots-y: …"` | Each pin | Its position, in percent of the image. |
| `popovertarget="ID"` | Each pin button | Opening its panel. Native browser behavior. |
| `data-media-hotspots-panel`, `popover`, `id="ID"` | Each panel | Being opened by its pin and placed next to it. |
| `aria-labelledby` pointing at the title's `id` | Each panel | The panel's accessible name. |
| `data-media-hotspots-controls`, `hidden` | Element around the buttons | Shown by the script once it runs. Must be a direct child of the wrapper. |
| `data-media-hotspots-zoom="in"` and `"out"` | Zoom buttons | Zooming. Both are needed if either is there. |
| `data-media-hotspots-fullscreen` | Full screen button | Full screen. Its first `<span>` gets the label "Full screen" or "Exit full screen". |

Free to change: every class, the element of the panel title (make it a heading
if you know which level fits your pages), the icons,
the close button, the order of the elements inside a panel, and anything you
add.

### What the scripts set

Style these, do not set them yourself.

| Set by script | On | When |
| --- | --- | --- |
| `is-zoomed` | Wrapper | The image is zoomed in. |
| `is-panning` | Stage | It is being dragged or pinched. |
| `is-positioned` | Panel | It has been placed next to its pin. Without the script a panel opens centred on the screen. |
| `--media-hotspots-counter-scale` | Stage | Always: 1 divided by the zoom level, for things that should keep their size. |
| `transform` | Stage | While zoomed. |
| `src` of the image | Image in the stage | Swapped once for the zoom image, when one is set. |
| `disabled` | Zoom buttons | At the smallest and largest zoom. |
| `aria-pressed` | Full screen button | `true` in full screen. |

### Building the image yourself

`{{ image }}` is the image as the formatter settings say: image style or
responsive image style. A site with its own image pipeline can skip it and
build the element from `media` and `file`, which the template also gets.

    {# Instead of {{ image }}, inside the stage: #}
    <img src="{{ file_url(file.uri.value) }}" alt="{{ media.field_media_hotspot_image.alt }}"
      width="{{ media.field_media_hotspot_image.width }}"
      height="{{ media.field_media_hotspot_image.height }}" loading="lazy">

Two things to keep in mind:

- Keep the proportions of the uploaded image. Pins are placed in percent of
  it, so a cropped image moves them off their spots.
- The stage must contain exactly one `<img>`, with or without a `<picture>`
  around it. Zooming swaps its `src` for the zoom image and removes any
  `<source>`, `srcset` and `sizes`.

## Pins inside previews

In CKEditor 5, Gutenberg and the media library the image is rendered with
`interactive` false. The template then prints pins as plain `<span>`s, without
panels or buttons. An overridden template should keep that branch, or editors
get pins that open panels inside the text they are editing.

## Extra fields on the media type

The template only renders the image, pins and panels. Other fields you add to
the media type, such as a caption or a credit, render through the normal
`media.html.twig` of your theme, next to the image field.
