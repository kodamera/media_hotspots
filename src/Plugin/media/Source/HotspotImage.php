<?php

declare(strict_types=1);

namespace Drupal\media_hotspots\Plugin\media\Source;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\media\Attribute\MediaSource;
use Drupal\media\Plugin\media\Source\Image;

/**
 * Media source for an image with interactive hotspots.
 *
 * The image itself behaves exactly like core's image source: it is the source
 * field, it provides the thumbnail and its metadata. The hotspots live in a
 * separate "media_hotspot" field on the same media type. Having a dedicated
 * source lets code recognize hotspot media without relying on a bundle name.
 */
#[MediaSource(
  id: "hotspot_image",
  label: new TranslatableMarkup("Hotspot image"),
  description: new TranslatableMarkup("A locally hosted image with interactive hotspots."),
  allowed_field_types: ["image"],
  default_thumbnail_filename: "no-thumbnail.png",
  thumbnail_alt_metadata_attribute: "thumbnail_alt_value"
)]
class HotspotImage extends Image {

}
