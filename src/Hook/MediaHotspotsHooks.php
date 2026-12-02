<?php

declare(strict_types=1);

namespace Drupal\media_hotspots\Hook;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Element;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\media\MediaInterface;
use Drupal\media_hotspots\Plugin\media\Source\HotspotImage;

/**
 * Hook implementations for Media Hotspots.
 */
class MediaHotspotsHooks {

  use StringTranslationTrait;

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): ?array {
    if ($route_name !== 'help.page.media_hotspots') {
      return NULL;
    }
    return [
      'about' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Media Hotspots provides images with interactive hotspots as a media type. Upload an image once, place pins on it with a title, text and an optional link, and reuse it anywhere media can go.'),
      ],
      'usage' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Add one under Content, Media, Add media, Hotspot image: click the image to add a hotspot and drag it to move it. Zoom, full screen and image sizes are settings of the "Image with hotspots" formatter, under Manage display of the media type.'),
      ],
      'docs' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('The README.md and docs folder of the module describe where hotspot images can be placed and how to change their look.'),
      ],
    ];
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'media_hotspots' => [
        'variables' => [
          'image' => NULL,
          'pins' => [],
          'interactive' => TRUE,
          'zoom' => FALSE,
          'fullscreen' => FALSE,
          'ratio' => NULL,
          'zoom_src' => NULL,
          'media' => NULL,
          'file' => NULL,
          'bundle' => NULL,
          'view_mode' => NULL,
          'attributes' => [],
        ],
      ],
    ];
  }

  /**
   * Implements hook_theme_suggestions_HOOK() for media_hotspots.
   *
   * Lets a theme override the template per media type and per view mode:
   * media-hotspots--BUNDLE.html.twig and media-hotspots--BUNDLE--VIEW-MODE.
   */
  #[Hook('theme_suggestions_media_hotspots')]
  public function themeSuggestions(array $variables): array {
    $suggestions = [];
    $sanitize = fn(string $name): string => strtr($name, '.-', '__');
    if ($variables['bundle']) {
      $bundle = $sanitize($variables['bundle']);
      $suggestions[] = 'media_hotspots__' . $bundle;
      if ($variables['view_mode']) {
        $suggestions[] = 'media_hotspots__' . $bundle . '__' . $sanitize($variables['view_mode']);
      }
    }
    return $suggestions;
  }

  /**
   * Implements hook_modules_installed().
   *
   * Media Library gives every media type a grid display with a plain
   * thumbnail as it installs, before the display in this module's optional
   * config gets its turn. Swap the thumbnail for the image with its pins, so
   * the grid looks the same whichever module came first.
   */
  #[Hook('modules_installed')]
  public function modulesInstalled(array $modules, bool $is_syncing): void {
    if ($is_syncing || !in_array('media_library', $modules, TRUE)) {
      return;
    }
    $displays = $this->entityTypeManager->getStorage('entity_view_display');

    foreach ($this->entityTypeManager->getStorage('media_type')->loadMultiple() as $type) {
      if (!$type->getSource() instanceof HotspotImage) {
        continue;
      }
      /** @var \Drupal\Core\Entity\Display\EntityViewDisplayInterface|null $display */
      $display = $displays->load('media.' . $type->id() . '.media_library');
      // Only the display as Media Library made it: a thumbnail and no more.
      if (!$display || array_keys($display->getComponents()) !== ['thumbnail']) {
        continue;
      }
      $thumbnail = $display->getComponent('thumbnail');
      $source_field = $type->getSource()->getSourceFieldDefinition($type)->getName();
      $display->removeComponent('thumbnail')
        ->setComponent($source_field, [
          'type' => 'media_hotspots',
          'label' => 'hidden',
          'settings' => [
            'image_style' => $thumbnail['settings']['image_style'] ?? 'media_library',
            'interactive' => FALSE,
          ],
          'weight' => 0,
        ])
        ->save();
    }
  }

  /**
   * Implements hook_field_widget_single_element_WIDGET_TYPE_form_alter().
   *
   * A thumbnail says little about a hotspot image. When one is selected in a
   * media library widget, on any entity, show it full width with its pins and
   * link to editing the pins in a new tab, so the form being edited is kept.
   */
  #[Hook('field_widget_single_element_media_library_widget_form_alter')]
  public function mediaLibraryWidgetFormAlter(array &$element, FormStateInterface $form_state, array $context): void {
    if (empty($element['selection'])) {
      return;
    }
    $media_storage = $this->entityTypeManager->getStorage('media');
    $has_hotspot_image = FALSE;

    foreach (Element::children($element['selection']) as $delta) {
      $media_id = $element['selection'][$delta]['target_id']['#value'] ?? NULL;
      $media = $media_id ? $media_storage->load($media_id) : NULL;
      if (!$media instanceof MediaInterface || !$media->getSource() instanceof HotspotImage || !$media->access('view')) {
        continue;
      }
      $has_hotspot_image = TRUE;

      $source_field = $media->getSource()->getSourceFieldDefinition($media->bundle->entity)->getName();
      $element['selection'][$delta]['#attributes']['class'][] = 'media-hotspots-selection';
      $element['selection'][$delta]['rendered_entity'] = $media->get($source_field)->view([
        'type' => 'media_hotspots',
        'label' => 'hidden',
        'settings' => ['image_style' => '', 'interactive' => FALSE],
      ]);
      // The name of the image, and to its right the way to its hotspots.
      $element['selection'][$delta]['footer'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['media-hotspots-selection__footer']],
        '#weight' => 9,
        'label' => [
          '#type' => 'container',
          '#attributes' => ['class' => ['media-hotspots-selection__label']],
          'text' => ['#plain_text' => $media->label()],
        ],
      ];
      if ($media->access('update')) {
        $element['selection'][$delta]['footer']['edit_link'] = [
          '#type' => 'link',
          '#title' => [
            '#type' => 'inline_template',
            '#template' => '{{ label }}<span class="visually-hidden"> {{ hint }}</span>',
            '#context' => [
              'label' => $this->t('Edit hotspots'),
              'hint' => $this->t('(opens in a new tab)'),
            ],
          ],
          '#url' => $media->toUrl('edit-form'),
          '#attributes' => [
            'target' => '_blank',
            'class' => ['media-hotspots-selection__edit', 'button', 'button--small'],
          ],
        ];
      }
    }

    if ($has_hotspot_image) {
      $element['#attached']['library'][] = 'media_hotspots/widget';
    }
  }

}
