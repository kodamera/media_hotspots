<?php

declare(strict_types=1);

namespace Drupal\media_hotspots\Plugin\Field\FieldFormatter;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\image\Plugin\Field\FieldFormatter\ImageFormatter;
use Drupal\media\MediaInterface;
use Drupal\media_hotspots\Plugin\media\Source\HotspotImage;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders a hotspot image: the image with its pins on top.
 *
 * Applies to the image source field, not the hotspot field, so the image
 * renders even before any pins exist. The pins are read from the media
 * type's hotspot field, which should be hidden in the display.
 */
#[FieldFormatter(
  id: "media_hotspots",
  label: new TranslatableMarkup("Image with hotspots"),
  field_types: ["image"],
)]
class MediaHotspotsImageFormatter extends ImageFormatter {

  /**
   * The current route match.
   */
  protected RouteMatchInterface $routeMatch;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->routeMatch = $container->get('current_route_match');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public static function defaultSettings(): array {
    return [
      'interactive' => TRUE,
    ] + parent::defaultSettings();
  }

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(FieldDefinitionInterface $field_definition): bool {
    if ($field_definition->getTargetEntityTypeId() !== 'media' || !$field_definition->getTargetBundle()) {
      return FALSE;
    }
    $media_type = \Drupal::entityTypeManager()
      ->getStorage('media_type')
      ->load($field_definition->getTargetBundle());
    return $media_type && $media_type->getSource() instanceof HotspotImage;
  }

  /**
   * {@inheritdoc}
   */
  public function settingsForm(array $form, FormStateInterface $form_state): array {
    $element = parent::settingsForm($form, $form_state);
    // A link around the image would swallow clicks meant for the pins.
    $element['image_link']['#access'] = FALSE;
    $element['interactive'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Interactive'),
      '#description' => $this->t('Pins open a panel with their text. Turn off for previews, such as in the editor or media library, to only draw the pins.'),
      '#default_value' => $this->getSetting('interactive'),
    ];
    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function settingsSummary(): array {
    $summary = parent::settingsSummary();
    $summary[] = $this->getSetting('interactive')
      ? $this->t('Interactive pins')
      : $this->t('Static pins (preview)');
    return $summary;
  }

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $this->setSetting('image_link', '');
    $images = parent::viewElements($items, $langcode);
    $media = $items->getEntity();
    if (!isset($images[0]) || !$media instanceof MediaInterface) {
      return $images;
    }

    // CKEditor 5 previews embedded media through this route. Pins must not
    // open panels inside the editor, so the preview is always static.
    $interactive = $this->getSetting('interactive')
      && $this->routeMatch->getRouteName() !== 'media.filter.preview';
    $pins = [];
    foreach ($this->getHotspots($media) as $delta => $hotspot) {
      $id = Html::getUniqueId('media-hotspot-' . $media->id() . '-' . $delta);
      $pin = [
        'id' => $id,
        'number' => $delta + 1,
        'x' => (float) $hotspot->x,
        'y' => (float) $hotspot->y,
        'title' => $hotspot->title,
        'body' => NULL,
        'link' => NULL,
      ];
      if ($interactive && trim((string) $hotspot->body) !== '') {
        $pin['body'] = [
          '#type' => 'processed_text',
          '#text' => $hotspot->body,
          '#format' => $hotspot->format,
          '#langcode' => $langcode,
        ];
      }
      if ($interactive && ($url = $this->buildUrl((string) $hotspot->url))) {
        $pin['link'] = [
          '#type' => 'link',
          '#title' => $this->t('Read more<span class="visually-hidden"> about @title</span>', ['@title' => $hotspot->title]),
          '#url' => $url,
          '#attributes' => ['class' => ['media-hotspots__link']],
        ];
      }
      $pins[] = $pin;
    }

    return [
      0 => [
        '#theme' => 'media_hotspots',
        '#image' => $images[0],
        '#pins' => $pins,
        '#interactive' => $interactive,
        // The output differs on the editor preview route, see above.
        '#cache' => ['contexts' => ['route.name']],
        '#attached' => [
          'library' => [$interactive ? 'media_hotspots/media_hotspots' : 'media_hotspots/media_hotspots.preview'],
        ],
      ],
    ];
  }

  /**
   * Gets the non-empty hotspot items of the media's hotspot field.
   *
   * @return \Drupal\media_hotspots\Plugin\Field\FieldType\MediaHotspotItem[]
   *   The hotspots, keyed by delta.
   */
  protected function getHotspots(MediaInterface $media): array {
    foreach ($media->getFieldDefinitions() as $name => $definition) {
      if ($definition->getType() === 'media_hotspot') {
        return iterator_to_array($media->get($name)->filterEmptyItems());
      }
    }
    return [];
  }

  /**
   * Builds a URL from a stored link, or NULL if it is empty or unsafe.
   */
  protected function buildUrl(string $link): ?Url {
    if ($link === '' || UrlHelper::stripDangerousProtocols($link) !== $link) {
      return NULL;
    }
    try {
      return UrlHelper::isExternal($link)
        ? Url::fromUri($link)
        : Url::fromUserInput($link);
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }
  }

}
