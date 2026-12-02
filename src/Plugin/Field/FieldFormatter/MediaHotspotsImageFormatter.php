<?php

declare(strict_types=1);

namespace Drupal\media_hotspots\Plugin\Field\FieldFormatter;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Drupal\image\ImageStyleInterface;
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
 *
 * Images are handled the way core does it: an image style, or a responsive
 * image style when the Responsive Image module is installed. On top of that
 * a larger image can be loaded once a visitor zooms in.
 */
#[FieldFormatter(
  id: "media_hotspots",
  label: new TranslatableMarkup("Image with hotspots"),
  field_types: ["image"],
)]
class MediaHotspotsImageFormatter extends ImageFormatter {

  /**
   * Routes that editors use to preview media inside the content being edited.
   *
   * Pins must not open panels there, so these always get the static image:
   * CKEditor 5 media embeds, and the Gutenberg module's media block.
   */
  public const PREVIEW_ROUTES = [
    'media.filter.preview',
    'gutenberg.media.render',
    'gutenberg.entity.render',
  ];

  /**
   * Value of the zoom image setting that means the uploaded file itself.
   */
  public const ORIGINAL = '_original';

  /**
   * The current route match.
   */
  protected RouteMatchInterface $routeMatch;

  /**
   * The module handler.
   */
  protected ModuleHandlerInterface $moduleHandler;

  /**
   * The entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->routeMatch = $container->get('current_route_match');
    $instance->moduleHandler = $container->get('module_handler');
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public static function defaultSettings(): array {
    return [
      'interactive' => TRUE,
      'zoom' => FALSE,
      'fullscreen' => FALSE,
      'responsive_image_style' => '',
      'zoom_image_style' => '',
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
    $element['image_style']['#description'] = $this->t('Pick a style that keeps the proportions of the image. Hotspots are placed in percent of the uploaded image, so a style that crops it moves them off their spots.');
    if ($this->moduleHandler->moduleExists('responsive_image')) {
      $element['responsive_image_style'] = [
        '#type' => 'select',
        '#title' => $this->t('Responsive image style'),
        '#description' => $this->t('Serves a size that fits the screen. Takes the place of the image style above. Its image styles must keep the proportions of the image too.'),
        '#options' => $this->getResponsiveImageStyleOptions(),
        '#empty_option' => $this->t('None (use the image style)'),
        '#default_value' => $this->getSetting('responsive_image_style'),
        '#weight' => 1,
      ];
    }
    $element['interactive'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Interactive'),
      '#description' => $this->t('Pins open a panel with their text. Turn off for previews, such as in the editor or media library, to only draw the pins.'),
      '#default_value' => $this->getSetting('interactive'),
    ];
    // Zoom and full screen only make sense when the pins can be opened. The
    // field name differs per display, so match the checkbox by its suffix.
    $interactive_only = [
      'visible' => [
        ':input[name$="[settings][interactive]"]' => ['checked' => TRUE],
      ],
    ];
    $element['zoom'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Zoom'),
      '#description' => $this->t('Visitors can zoom in and drag the image, with buttons, a double click or a pinch.'),
      '#default_value' => $this->getSetting('zoom'),
      '#states' => $interactive_only,
    ];
    $element['zoom_image_style'] = [
      '#type' => 'select',
      '#title' => $this->t('Image when zoomed'),
      '#description' => $this->t('A larger image, loaded the first time a visitor zooms in, so the zoomed image stays sharp without everyone downloading it.'),
      '#options' => [self::ORIGINAL => $this->t('Original image')] + $this->getImageStyleOptions(),
      '#empty_option' => $this->t('Same image'),
      '#default_value' => $this->getSetting('zoom_image_style'),
      '#states' => [
        'visible' => [
          ':input[name$="[settings][interactive]"]' => ['checked' => TRUE],
          ':input[name$="[settings][zoom]"]' => ['checked' => TRUE],
        ],
      ],
    ];
    $element['fullscreen'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Full screen'),
      '#description' => $this->t('Adds a button that shows the image on the whole screen.'),
      '#default_value' => $this->getSetting('fullscreen'),
      '#states' => $interactive_only,
    ];
    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function settingsSummary(): array {
    $summary = parent::settingsSummary();
    if ($responsive = $this->getResponsiveImageStyle()) {
      // The first line is the image style, which this takes the place of.
      $summary[0] = $this->t('Responsive image style: @style', ['@style' => $responsive->label()]);
    }
    foreach ($this->getStylesChangingProportions() as $label) {
      $summary[] = $this->t('Warning: "@style" changes the proportions of the image, so hotspots will be off their spots.', ['@style' => $label]);
    }
    $summary[] = $this->getSetting('interactive')
      ? $this->t('Interactive pins')
      : $this->t('Static pins (preview)');
    if ($this->getSetting('interactive')) {
      if ($this->getSetting('zoom')) {
        $zoom_style = $this->getSetting('zoom_image_style');
        $summary[] = match (TRUE) {
          $zoom_style === '' => $this->t('Zoom'),
          $zoom_style === self::ORIGINAL => $this->t('Zoom, loading the original image'),
          default => $this->t('Zoom, loading image style @style', ['@style' => $this->imageStyleStorage->load($zoom_style)?->label() ?? $zoom_style]),
        };
      }
      if ($this->getSetting('fullscreen')) {
        $summary[] = $this->t('Full screen');
      }
    }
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
    $file = $items[0]->entity;
    if ($responsive = $this->getResponsiveImageStyle()) {
      $images[0] = $this->buildResponsiveImage($items, $responsive);
    }

    $interactive = $this->getSetting('interactive')
      && !in_array($this->routeMatch->getRouteName(), self::PREVIEW_ROUTES, TRUE);
    $zoom = $interactive && $this->getSetting('zoom');
    $fullscreen = $interactive && $this->getSetting('fullscreen');
    $pins = [];
    foreach ($this->getHotspots($media) as $delta => $hotspot) {
      $id = Html::getUniqueId('media-hotspot-' . $media->id() . '-' . $delta);
      $pin = [
        'id' => $id,
        'number' => $delta + 1,
        'x' => (float) $hotspot->x,
        'y' => (float) $hotspot->y,
        'title' => $hotspot->title,
        'variant' => preg_match('/^[a-z0-9_-]{1,64}$/', (string) $hotspot->variant) ? $hotspot->variant : NULL,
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
        $link_title = trim((string) $hotspot->link_title);
        $pin['link'] = [
          '#type' => 'link',
          '#title' => $link_title !== ''
            ? $link_title
            : $this->t('Read more<span class="visually-hidden"> about @title</span>', ['@title' => $hotspot->title]),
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
        '#zoom' => $zoom,
        '#fullscreen' => $fullscreen,
        '#ratio' => $this->getRatio($items),
        '#zoom_src' => $zoom && $file instanceof FileInterface ? $this->getZoomSrc($file) : NULL,
        // For templates that build the image themselves.
        '#media' => $media,
        '#file' => $file instanceof FileInterface ? $file : NULL,
        '#bundle' => $media->bundle(),
        '#view_mode' => $this->viewMode,
        // The output differs on the editor preview routes.
        '#cache' => ['contexts' => ['route.name']],
        '#attached' => [
          'library' => [$this->getLibrary($interactive, $zoom || $fullscreen)],
        ],
      ],
    ];
  }

  /**
   * Picks the library for how the image is shown.
   */
  protected function getLibrary(bool $interactive, bool $controls): string {
    if (!$interactive) {
      return 'media_hotspots/media_hotspots.preview';
    }
    return $controls ? 'media_hotspots/controls' : 'media_hotspots/media_hotspots';
  }

  /**
   * Gets the shown image's width divided by its height, or NULL when unknown.
   *
   * Full screen needs it to fit the image inside the screen both ways. With
   * an image style it is that of the styled image. A responsive image style
   * has several, so the uploaded image's is used.
   */
  protected function getRatio(FieldItemListInterface $items): ?float {
    $dimensions = [
      'width' => (int) ($items[0]->width ?? 0),
      'height' => (int) ($items[0]->height ?? 0),
    ];
    $file = $items[0]->entity;
    $style_id = $this->getSetting('image_style');
    if ($style_id && $file instanceof FileInterface && !$this->getResponsiveImageStyle()) {
      $this->imageStyleStorage->load($style_id)?->transformDimensions($dimensions, $file->getFileUri());
    }
    $width = (int) ($dimensions['width'] ?? 0);
    $height = (int) ($dimensions['height'] ?? 0);
    return $width > 0 && $height > 0 ? round($width / $height, 4) : NULL;
  }

  /**
   * Gets the URL of the image to load when zooming, or NULL for the same one.
   */
  protected function getZoomSrc(FileInterface $file): ?string {
    $style_id = $this->getSetting('zoom_image_style');
    if ($style_id === '') {
      return NULL;
    }
    $uri = $file->getFileUri();
    if ($style_id === self::ORIGINAL) {
      return $this->fileUrlGenerator->generateString($uri);
    }
    $style = $this->imageStyleStorage->load($style_id);
    return $style instanceof ImageStyleInterface
      ? $this->fileUrlGenerator->transformRelative($style->buildUrl($uri))
      : NULL;
  }

  /**
   * Gets the configured responsive image style, or NULL when there is none.
   *
   * @return \Drupal\responsive_image\ResponsiveImageStyleInterface|null
   *   The responsive image style.
   */
  protected function getResponsiveImageStyle() {
    $id = $this->getSetting('responsive_image_style');
    if (!$id || !$this->moduleHandler->moduleExists('responsive_image')) {
      return NULL;
    }
    return $this->entityTypeManager->getStorage('responsive_image_style')->load($id);
  }

  /**
   * Gets the image styles to choose from, keyed by id.
   */
  protected function getImageStyleOptions(): array {
    $options = [];
    foreach ($this->imageStyleStorage->loadMultiple() as $id => $style) {
      $options[$id] = $style->label();
    }
    asort($options, SORT_NATURAL | SORT_FLAG_CASE);
    return $options;
  }

  /**
   * Gets the responsive image styles to choose from, keyed by id.
   */
  protected function getResponsiveImageStyleOptions(): array {
    $options = [];
    foreach ($this->entityTypeManager->getStorage('responsive_image_style')->loadMultiple() as $id => $style) {
      if ($style->hasImageStyleMappings()) {
        $options[$id] = $style->label();
      }
    }
    return $options;
  }

  /**
   * Builds the image with a responsive image style, as core's formatter does.
   *
   * @param \Drupal\Core\Field\FieldItemListInterface $items
   *   The image field.
   * @param \Drupal\responsive_image\ResponsiveImageStyleInterface $responsive
   *   The responsive image style.
   */
  protected function buildResponsiveImage(FieldItemListInterface $items, $responsive): array {
    $cache_tags = $responsive->getCacheTags();
    foreach ($this->imageStyleStorage->loadMultiple($responsive->getImageStyleIds()) as $image_style) {
      $cache_tags = Cache::mergeTags($cache_tags, $image_style->getCacheTags());
    }
    // Drupal 11.4 renamed the key, 11.3 only knows the old one.
    $attributes_key = version_compare(\Drupal::VERSION, '11.4', '>=') ? '#attributes' : '#item_attributes';
    return [
      '#theme' => 'responsive_image_formatter',
      '#item' => $items[0],
      $attributes_key => ['loading' => $this->getSetting('image_loading')['attribute']],
      '#responsive_image_style_id' => $responsive->id(),
      '#url' => NULL,
      '#cache' => ['tags' => $cache_tags],
    ];
  }

  /**
   * Gets the labels of the chosen image styles that change proportions.
   *
   * @return string[]
   *   Labels of the image style and the zoom image style, where they crop.
   */
  protected function getStylesChangingProportions(): array {
    $ids = [$this->getSetting('zoom_image_style')];
    if ($responsive = $this->getResponsiveImageStyle()) {
      $ids = array_merge($ids, $responsive->getImageStyleIds());
    }
    else {
      $ids[] = $this->getSetting('image_style');
    }
    $labels = [];
    $ids = array_diff(array_filter($ids), [self::ORIGINAL]);
    foreach ($this->imageStyleStorage->loadMultiple($ids) as $style) {
      if (static::changesProportions($style)) {
        $labels[] = (string) $style->label();
      }
    }
    return $labels;
  }

  /**
   * Checks whether an image style changes the proportions of an image.
   *
   * Tried on a wide and a tall image, since a style can crop one and leave
   * the other alone. What matters is the result, not which effects it uses.
   */
  public static function changesProportions(ImageStyleInterface $style): bool {
    foreach ([[1600, 900], [900, 1600]] as [$width, $height]) {
      $dimensions = ['width' => $width, 'height' => $height];
      $style->transformDimensions($dimensions, 'public://sample.jpg');
      if (empty($dimensions['width']) || empty($dimensions['height'])) {
        continue;
      }
      // Sizes are whole pixels, so allow the height to be one pixel off what
      // the same proportions would give.
      $expected_height = $dimensions['width'] * $height / $width;
      if (abs($dimensions['height'] - $expected_height) > 1) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function calculateDependencies(): array {
    $dependencies = parent::calculateDependencies();
    $zoom_style = $this->getSetting('zoom_image_style');
    if ($zoom_style && $zoom_style !== self::ORIGINAL && ($style = $this->imageStyleStorage->load($zoom_style))) {
      $dependencies[$style->getConfigDependencyKey()][] = $style->getConfigDependencyName();
    }
    if ($responsive = $this->getResponsiveImageStyle()) {
      $dependencies[$responsive->getConfigDependencyKey()][] = $responsive->getConfigDependencyName();
    }
    return $dependencies;
  }

  /**
   * {@inheritdoc}
   */
  public function onDependencyRemoval(array $dependencies): bool {
    $changed = parent::onDependencyRemoval($dependencies);
    $removed = $dependencies['config'] ?? [];
    $settings = [
      'zoom_image_style' => 'image.style.',
      'responsive_image_style' => 'responsive_image.styles.',
    ];
    foreach ($settings as $setting => $prefix) {
      $id = $this->getSetting($setting);
      if ($id && isset($removed[$prefix . $id])) {
        // Fall back to the plain image instead of removing the formatter.
        $this->setSetting($setting, '');
        $changed = TRUE;
      }
    }
    return $changed;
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
