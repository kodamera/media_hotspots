# Development

## Local setup

The project uses
[ddev-drupal-contrib](https://github.com/ddev/ddev-drupal-contrib): the
repository is the module, and DDEV builds a Drupal site around it in `web/`.

    ddev start
    ddev poser
    ddev symlink-project
    ddev drush site:install -y
    ddev drush en media_hotspots -y

The site is at https://media-hotspots.ddev.site. `ddev drush uli` gives a
login link.

`web/`, `vendor/` and `composer.lock` are not committed. `composer.json` is
the module's own: dependencies only the test site needs go in `require-dev`.

## Checks

Run all five before committing. All must pass.

| Command | Checks |
| --- | --- |
| `ddev phpunit` | Kernel tests, and browser tests of panels, zoom, keyboard and the visual editor. `ddev phpunit tests/src/Kernel` runs only the fast ones. |
| `ddev phpcs` | PHP and YAML coding standards. `ddev phpcbf` fixes what it can. |
| `ddev phpstan` | Static analysis. |
| `ddev eslint` | JavaScript, with core's rules and Prettier. `--fix` fixes what it can. Warnings are accepted, errors are not. |
| `ddev stylelint` | CSS, with core's rules. `--fix` fixes what it can. |

drupal.org's CI also spell-checks with cspell, in US English. Words it should
accept go in `.cspell-project-words.txt`, one per line.

`eslint` and `stylelint` need core's JavaScript dependencies, once per site:

    ddev exec "cd web/core && yarn install"
    ddev eslint
    ddev symlink-project

The last two lines are explained in the next section.

## Things that will trip you up

- **A new file in the repository root is not seen by Drupal** until
  `ddev symlink-project` has run again. Files inside existing folders are
  picked up directly.
- **New optional config is not installed on an existing site.** Run
  `ddev drush php:eval '\Drupal::service("config.installer")->installOptionalConfig();'`
- **Changed default config does not reach an existing site either.** Change
  the active config too, or reinstall the site.
- **The standard profile in Drupal 11.4 has no content types.** Apply
  `core/recipes/article_content_type` and `core/recipes/page_content_type`.
- **`ddev eslint` reports errors in every YAML file on a fresh checkout**,
  and `--fix` then rewrites `{  }` to `{}` in the config. Its first run
  creates a `.prettierignore` in the repository root, which Drupal's copy of
  the module only sees after `ddev symlink-project`. Run `ddev eslint` once,
  then `ddev symlink-project`, and it is quiet from then on.
- **A kernel test with a fake route cannot render a whole page**, since page
  rendering builds URLs from the route. Render the element with
  `renderer->renderRoot()` and `setRawContent()`, as `testEditorPreview()`
  does.
- **Browser tests need a current Chromium.** The Selenium add-on release that
  fits older DDEV versions ships Chrome 101, which has no `popover`.
  `.ddev/docker-compose.selenium-chrome_extras.yaml` swaps the image and
  `.ddev/config.zz-webdriver.yaml` switches the tests to W3C WebDriver.
- **Native key presses in a browser test** go through the focused element:
  see `pressKeys()` in `HotspotImageTest`. Mink's own key methods send
  synthetic events, which do not close a popover or move focus.
- **`#value` of an `html_tag` element is filtered, not escaped.** Plain text
  goes in a child with `#plain_text`.
- **Firefox and Safari behave differently from Chromium in two places.**
  Firefox drags an image out of the page unless `dragstart` is cancelled,
  and both scroll an `overflow: hidden` box to show a focused element inside
  it. After changing zoom or dragging, check in all three.
- **Full screen fails silently in an automated browser that is not in front.**
  Bring the page to the front before clicking the button.
- **Clear the cache after changing a template, a library or CSS**:
  `ddev drush cr`.

## Checking in a browser

`tests/src/FunctionalJavascript` covers the basics in a headless Chromium.
What it cannot see, such as looks, dragging, pinch and full screen, is checked
by hand, or with a browser automation tool, after changing a script, the
template or the CSS.

On an interactive image:

- A pin opens its panel next to the pin. Escape closes it and focus returns.
- Zoom in and out with the buttons, a double click, and Ctrl + scroll.
- Zoomed in: dragging moves the image, pins keep their size, a pin still
  opens its panel, and the drag does not open one.
- Escape closes an open panel first, then resets the zoom.
- Zoomed in, with the keyboard: the arrow keys move the image, and tabbing to
  a pin outside the visible part moves it into view.
- With "Image when zoomed" set: the image gets sharper shortly after the
  first zoom, without a blank moment, and pins stay on their spots.
- Full screen fits the whole image, the buttons stay visible below it, and
  panels open.
- At 390 px wide nothing overflows.

In editors:

- CKEditor 5, Gutenberg and the media library widget show pins in the right
  place, as plain elements that do nothing when clicked.
- The visual editor in the media form: click adds a pin, drag and arrow keys
  move it, the list below follows.

## Adding support for another editor

An editor integration has up to three parts. Gutenberg is the smallest
example to copy.

1. **Static preview.** If the editor renders media through its own route, add
   the route name to `MediaHotspotsImageFormatter::PREVIEW_ROUTES` and to the
   data provider of `testEditorPreview()`.
2. **Styles in the editor.** Load the `media_hotspots.preview` library where
   the editor shows its content, through whatever discovery file or hook the
   editor offers. Check that the styles reach an editor iframe, if it has one.
3. **A way to insert it.** Often already there, since it is media. Otherwise
   add optional config under `config/optional`, with the other module as a
   config dependency.

Never add the other module to `dependencies` in `media_hotspots.info.yml`.
Add it to `require-dev` in `composer.json` if the test site needs it, and
document the integration in `README.md` and in the table in
[architecture.md](architecture.md).

## Changing markup, CSS or scripts

The table "What a template must keep" in [theming.md](theming.md) is a public
contract: themes override the template and rely on it.

- Select on `data-media-hotspots-*` attributes in scripts and in the
  component CSS files, on classes only in the `*.theme.css` files.
- Put a rule in a component file if the feature breaks without it, otherwise
  in the theme file.
- A new attribute, state class or custom property goes into the tables in
  theming.md in the same change.
- Removing or renaming one breaks existing themes. Avoid it, and call it out
  in the release notes if it is unavoidable.

## Coding conventions

- PHP: Drupal coding standards, `declare(strict_types=1)`, PHP attributes for
  plugins, hooks as methods with `#[Hook]` in `src/Hook`, services injected.
- JavaScript: plain scripts with `Drupal.behaviors` and `once`, no build
  step, no dependencies beyond core.
- CSS: plain CSS, no build step. Properties in core's stylelint order.
- Every user-facing string is translatable: `$this->t()`, `|t` in Twig,
  `Drupal.t()` in scripts.
- Comments say why, in plain words. Commit messages are in English and say
  what changed and why.
