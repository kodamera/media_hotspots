<?php

declare(strict_types=1);

namespace Drupal\media_hotspots\Plugin\Field\FieldType;

use Drupal\Core\Field\Attribute\FieldType;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemBase;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinition;

/**
 * One hotspot (pin) on an image.
 *
 * The position is stored as a percentage of the image's width and height, so
 * pins stay in place whatever size the image is rendered at.
 *
 * @property float|null $x
 * @property float|null $y
 * @property string|null $title
 * @property string|null $body
 * @property string|null $format
 * @property string|null $url
 */
#[FieldType(
  id: "media_hotspot",
  label: new TranslatableMarkup("Hotspot"),
  description: new TranslatableMarkup("A pin on an image with a title, text and an optional link."),
  default_widget: "media_hotspot_default",
  default_formatter: "media_hotspot_list",
  column_groups: [
    "position" => [
      "label" => new TranslatableMarkup("Position"),
      "columns" => ["x", "y"],
      "require_all_groups_for_translation" => TRUE,
    ],
    "content" => [
      "label" => new TranslatableMarkup("Title, text and link"),
      "columns" => ["title", "body", "format", "url"],
      "translatable" => TRUE,
    ],
  ],
)]
class MediaHotspotItem extends FieldItemBase {

  /**
   * {@inheritdoc}
   */
  public static function propertyDefinitions(FieldStorageDefinitionInterface $field_definition): array {
    $properties['x'] = DataDefinition::create('float')
      ->setLabel(new TranslatableMarkup('Horizontal position (%)'));
    $properties['y'] = DataDefinition::create('float')
      ->setLabel(new TranslatableMarkup('Vertical position (%)'));
    $properties['title'] = DataDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Title'));
    $properties['body'] = DataDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Text'));
    $properties['format'] = DataDefinition::create('filter_format')
      ->setLabel(new TranslatableMarkup('Text format'));
    $properties['url'] = DataDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Link'));
    return $properties;
  }

  /**
   * {@inheritdoc}
   */
  public static function mainPropertyName(): string {
    return 'title';
  }

  /**
   * {@inheritdoc}
   */
  public static function schema(FieldStorageDefinitionInterface $field_definition): array {
    return [
      'columns' => [
        'x' => ['type' => 'float', 'not null' => FALSE],
        'y' => ['type' => 'float', 'not null' => FALSE],
        'title' => ['type' => 'varchar', 'length' => 255, 'not null' => FALSE],
        'body' => ['type' => 'text', 'size' => 'big', 'not null' => FALSE],
        'format' => ['type' => 'varchar_ascii', 'length' => 255, 'not null' => FALSE],
        'url' => ['type' => 'varchar', 'length' => 2048, 'not null' => FALSE],
      ],
      'indexes' => [
        'format' => ['format'],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function isEmpty(): bool {
    $title = $this->get('title')->getValue();
    return ($title === NULL || $title === '')
      && $this->get('x')->getValue() === NULL
      && $this->get('y')->getValue() === NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getConstraints(): array {
    $constraints = parent::getConstraints();
    $position = [
      'NotNull' => [],
      'Range' => ['min' => 0, 'max' => 100],
    ];
    $constraints[] = $this->getTypedDataManager()
      ->getValidationConstraintManager()
      ->create('ComplexData', [
        'x' => $position,
        'y' => $position,
        // Every pin needs a title: it is the pin's accessible name.
        'title' => [
          'NotBlank' => [],
          'Length' => ['max' => 255],
        ],
        'url' => [
          'Regex' => [
            'pattern' => '@^(https?://|/|#)@i',
            'message' => new TranslatableMarkup('The link must start with http://, https://, / or #.'),
          ],
        ],
      ]);
    return $constraints;
  }

  /**
   * {@inheritdoc}
   */
  public static function generateSampleValue(FieldDefinitionInterface $field_definition): array {
    return [
      'x' => mt_rand(5, 95),
      'y' => mt_rand(5, 95),
      'title' => 'Hotspot ' . mt_rand(1, 99),
      'body' => 'Sample text for this hotspot.',
      'format' => \Drupal::config('filter.settings')->get('fallback_format'),
      'url' => '',
    ];
  }

}
