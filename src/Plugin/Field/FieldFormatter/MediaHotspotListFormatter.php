<?php

declare(strict_types=1);

namespace Drupal\media_hotspots\Plugin\Field\FieldFormatter;

use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Renders hotspots as a plain list of titles and texts, without the image.
 *
 * Useful as a text alternative, or for search indexing.
 */
#[FieldFormatter(
  id: "media_hotspot_list",
  label: new TranslatableMarkup("List of hotspots"),
  field_types: ["media_hotspot"],
)]
class MediaHotspotListFormatter extends FormatterBase {

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $list = [];
    /** @var \Drupal\media_hotspots\Plugin\Field\FieldType\MediaHotspotItem $item */
    foreach ($items as $item) {
      $list[] = [
        // The title is plain text: #value of html_tag would let markup in.
        'title' => [
          '#type' => 'html_tag',
          '#tag' => 'strong',
          'text' => ['#plain_text' => $item->title],
        ],
        'body' => [
          '#type' => 'processed_text',
          '#text' => $item->body ?? '',
          '#format' => $item->format,
          '#langcode' => $langcode,
        ],
      ];
    }
    if (!$list) {
      return [];
    }
    return [
      0 => [
        '#theme' => 'item_list',
        '#items' => $list,
      ],
    ];
  }

}
