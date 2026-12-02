# Media Hotspots

Drupal contrib module: images with interactive hotspots as a media type.
Maintained by Kodamera, to be released on drupal.org. Other sites install it,
so it stays generic: nothing site-specific, no opinionated styling.

## Read before you change

- Markup, CSS or front-end scripts: `docs/theming.md`. Its table "What a
  template must keep" is a public contract that themes rely on.
- PHP, config, or why something is built the way it is:
  `docs/architecture.md`.
- Setup, the test site, gotchas, adding an editor integration:
  `docs/development.md`.

## Invariants

- Scripts and `css/*.css` component files select on `data-media-hotspots-*`
  attributes. Only `css/*.theme.css` selects on classes.
- A rule goes in a component file only if the feature breaks without it.
  Colours, sizes and spacing go in the theme file, as custom properties when
  a theme is likely to change them.
- Renaming or removing an attribute, state class or custom property breaks
  existing themes. Add instead, and update the tables in `docs/theming.md` in
  the same change.
- Integrations with other modules are optional: `config/optional` or a
  discovery file, never `dependencies` in `media_hotspots.info.yml`.
- Media rendered inside an editor is static. A new editor route goes in
  `MediaHotspotsImageFormatter::PREVIEW_ROUTES`.
- Images are rendered the core way: image styles and, when installed,
  responsive image styles. No dependency on any other image module.
- No build step and no front-end dependencies beyond Drupal core.
- Every user-facing string is translatable.

## Done means

All five pass: `ddev phpunit`, `ddev phpcs`, `ddev phpstan`, `ddev eslint`
(no errors, warnings accepted), `ddev stylelint`.

A change to a script, the template or CSS is also checked in a browser, with
the list under "Checking in a browser" in `docs/development.md`. Say so
plainly when that was not done.

User-visible behaviour is documented in `README.md`, theming surface in
`docs/theming.md`, structure and reasons in `docs/architecture.md`.

## Gotchas

- A new file in the repository root is invisible to Drupal until
  `ddev symlink-project` has run.
- Changed `config/install` or new `config/optional` does not reach the
  existing test site by itself. See `docs/development.md`.
- `ddev drush cr` after changing a template, library or CSS.
