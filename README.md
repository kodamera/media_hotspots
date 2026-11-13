# Media Hotspots

Reusable images with interactive hotspots, provided as a media type.

Place an image once, add pins with a title, text and an optional link, and
reuse the same hotspot image anywhere media can go: CKEditor 5, Layout
Builder, Paragraphs and any media reference field.

## Status

Early development. Not ready for production.

## Local development

This project uses [ddev-drupal-contrib](https://github.com/ddev/ddev-drupal-contrib):

    ddev start
    ddev poser
    ddev symlink-project
    ddev drush site:install -y
    ddev drush en media_hotspots -y
