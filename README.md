# Media Hotspots

Reusable images with interactive hotspots, provided as a media type.

Place an image once, add pins with a title, text and an optional link, and
reuse the same hotspot image anywhere media can go: CKEditor 5, Layout
Builder, Paragraphs and any media reference field.

## Where hotspot images can go

- **Any media reference field.** The media type "Hotspot image" is created
  when the module is installed.
- **CKEditor 5.** Enable "Embed media" in the text format and allow the
  "Hotspot image" media type. In the editor the image previews with its pins
  drawn but not clickable.
- **Layout Builder and the block library.** With Block Content and Media
  Library enabled, a "Hotspot image" block type is created.
- **Paragraphs.** With Paragraphs and Media Library enabled, a "Hotspot image"
  paragraph type is created.

The block and paragraph types are optional config: they are created when
their modules are present, also if those are installed later.

## Status

Early development. Not ready for production.

## Local development

This project uses [ddev-drupal-contrib](https://github.com/ddev/ddev-drupal-contrib):

    ddev start
    ddev poser
    ddev symlink-project
    ddev drush site:install -y
    ddev drush en media_hotspots -y
