<?php

declare(strict_types=1);

namespace Drupal\media_hotspots\Plugin\Field\FieldType;

use Drupal\Core\Field\Attribute\FieldType;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemBase;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\Form\FormStateInterface;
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
 * @property string|null $link_title
 * @property string|null $variant
 */
#[FieldType(
  id: "media_hotspot",
  label: new TranslatableMarkup("Hotspot"),
  description: new TranslatableMarkup("A pin on an image with a title, text and an optional link."),
  default_widget: "media_hotspot_default",
  default_formatter: "media_hotspot_list",
  constraints: ["MediaHotspotsSharedPositions" => []],
  column_groups: [
    "position" => [
      "label" => new TranslatableMarkup("Hotspots and their position"),
      "columns" => ["id"],
      "require_all_groups_for_translation" => TRUE,
    ],
    "content" => [
      "label" => new TranslatableMarkup("Title, text and link"),
      "columns" => ["title", "body", "format", "url", "link_title"],
      "translatable" => TRUE,
    ],
  ],
)]
class MediaHotspotItem extends FieldItemBase {

  /**
   * {@inheritdoc}
   */
  public static function defaultFieldSettings(): array {
    return ['variants' => []] + parent::defaultFieldSettings();
  }

  /**
   * {@inheritdoc}
   */
  public function fieldSettingsForm(array $form, FormStateInterface $form_state): array {
    $lines = [];
    foreach ($this->getSetting('variants') as $key => $label) {
      $lines[] = $key . '|' . $label;
    }
    $element['variants'] = [
      '#type' => 'textarea',
      '#title' => new TranslatableMarkup('Variants'),
      '#description' => new TranslatableMarkup('Kinds of hotspots an editor can choose between, such as "stop|Bus stop". One per line, as key|label. The key is added to the pin as an attribute and a class for the theme to style. Leave empty for a single kind.'),
      '#default_value' => implode("\n", $lines),
      '#rows' => 4,
      '#element_validate' => [[static::class, 'validateVariants']],
    ];
    return $element;
  }

  /**
   * Turns the "key|label" lines of the variants setting into a map.
   */
  public static function validateVariants(array $element, FormStateInterface $form_state): void {
    $variants = [];
    foreach (preg_split('/\R/', trim((string) $element['#value'])) ?: [] as $line) {
      if (trim($line) === '') {
        continue;
      }
      [$key, $label] = array_map('trim', explode('|', $line, 2)) + [1 => ''];
      if (!preg_match('/^[a-z0-9_-]{1,64}$/', $key)) {
        $form_state->setError($element, new TranslatableMarkup('The key %key may only have lowercase letters, numbers, underscores and hyphens, 64 at most.', ['%key' => $key]));
        return;
      }
      $variants[$key] = $label !== '' ? $label : $key;
    }
    $form_state->setValueForElement($element, $variants);
  }

  /**
   * {@inheritdoc}
   */
  public static function propertyDefinitions(FieldStorageDefinitionInterface $field_definition): array {
    $properties['id'] = DataDefinition::create('string')
      ->setLabel(new TranslatableMarkup('ID'));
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
    $properties['link_title'] = DataDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Link text'));
    $properties['variant'] = DataDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Variant'));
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
        'id' => ['type' => 'varchar_ascii', 'length' => 36, 'not null' => FALSE],
        'x' => ['type' => 'float', 'not null' => FALSE],
        'y' => ['type' => 'float', 'not null' => FALSE],
        'title' => ['type' => 'varchar', 'length' => 255, 'not null' => FALSE],
        'body' => ['type' => 'text', 'size' => 'big', 'not null' => FALSE],
        'format' => ['type' => 'varchar_ascii', 'length' => 255, 'not null' => FALSE],
        'url' => ['type' => 'varchar', 'length' => 2048, 'not null' => FALSE],
        'link_title' => ['type' => 'varchar', 'length' => 255, 'not null' => FALSE],
        'variant' => ['type' => 'varchar_ascii', 'length' => 64, 'not null' => FALSE],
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
        'id' => [
          'Regex' => [
            'pattern' => '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i',
            'message' => new TranslatableMarkup('The ID of a hotspot must be a UUID.'),
          ],
        ],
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
        'link_title' => [
          'Length' => ['max' => 255],
        ],
        'variant' => [
          'Regex' => [
            'pattern' => '/^[a-z0-9_-]{0,64}$/',
            'message' => new TranslatableMarkup('The variant may only have lowercase letters, numbers, underscores and hyphens.'),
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
      'link_title' => '',
      'variant' => '',
    ];
  }

}
