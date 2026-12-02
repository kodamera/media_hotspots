<?php

declare(strict_types=1);

namespace Drupal\Tests\media_hotspots\Kernel;

use Drupal\Core\File\FileExists;
use Drupal\Core\Form\FormState;
use Drupal\file\Entity\File;
use Drupal\image\Entity\ImageStyle;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\media_hotspots\Hook\MediaHotspotsHooks;
use Drupal\media_hotspots\Plugin\Field\FieldFormatter\MediaHotspotsImageFormatter;
use Drupal\media_hotspots\Plugin\media\Source\HotspotImage;
use Drupal\responsive_image\Entity\ResponsiveImageStyle;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\Core\Routing\RouteObjectInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Route;

/**
 * Tests the default hotspot image media type and how it renders.
 *
 * @group media_hotspots
 */
#[Group('media_hotspots')]
#[RunTestsInSeparateProcesses]
class HotspotImageRenderTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'breakpoint',
    'field',
    'file',
    'filter',
    'image',
    'media',
    'media_hotspots',
    'responsive_image',
    'system',
    'text',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('user');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['filter', 'image', 'media', 'system', 'media_hotspots']);
  }

  /**
   * Installing the module provides a hotspot image media type.
   */
  public function testDefaultMediaType(): void {
    $media_type = $this->container->get('entity_type.manager')
      ->getStorage('media_type')
      ->load('hotspot_image');
    $this->assertNotNull($media_type);
    $this->assertInstanceOf(HotspotImage::class, $media_type->getSource());
  }

  /**
   * Pins render as buttons that open their own panel.
   */
  public function testRender(): void {
    $media = $this->createHotspotImage([
      [
        'x' => 25,
        'y' => 40,
        'title' => 'Main entrance',
        'body' => '<p>Open 8–17.</p>',
        'format' => 'plain_text',
        'url' => '/node/1',
        'link_title' => 'Plan your visit',
        'variant' => 'entrance',
      ],
      ['x' => 75.5, 'y' => 10, 'title' => 'Parking', 'url' => 'javascript:alert(1)'],
    ]);

    $build = $this->container->get('entity_type.manager')
      ->getViewBuilder('media')
      ->view($media);
    $this->render($build);

    $buttons = $this->cssSelect('button.media-hotspots__pin');
    $this->assertCount(2, $buttons);
    $this->assertSame('Main entrance', trim((string) $buttons[0]->span[1]));
    $this->assertStringContainsString('--media-hotspots-x: 75.5%', (string) $buttons[1]['style']);

    $panels = $this->cssSelect('.media-hotspots__panel[popover]');
    $this->assertCount(2, $panels);
    $this->assertSame((string) $buttons[0]['popovertarget'], (string) $panels[0]['id']);
    $this->assertNotSame((string) $panels[0]['id'], (string) $panels[1]['id']);

    // Only the safe link renders, with the pin's own link text.
    $links = $this->cssSelect('a.media-hotspots__link');
    $this->assertCount(1, $links);
    $this->assertSame('Plan your visit', (string) $links[0]);

    // A variant is exposed for the theme to style, and only when chosen.
    $this->assertSame('entrance', (string) $buttons[0]['data-media-hotspots-variant']);
    $this->assertStringContainsString('media-hotspots__pin--entrance', (string) $buttons[0]['class']);
    $this->assertNull($buttons[1]['data-media-hotspots-variant']);
    $this->assertStringNotContainsString('javascript:', $this->getRawContent());
  }

  /**
   * Editors preview the image with its pins drawn, but not clickable.
   */
  #[DataProvider('providerPreviewRoutes')]
  public function testEditorPreview(string $route_name): void {
    $media = $this->createHotspotImage([
      ['x' => 25, 'y' => 40, 'title' => 'Main entrance', 'body' => 'Open 8–17.', 'format' => 'plain_text'],
    ]);

    $request = Request::create('/');
    $request->attributes->set(RouteObjectInterface::ROUTE_NAME, $route_name);
    $request->attributes->set(RouteObjectInterface::ROUTE_OBJECT, new Route('/'));
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->container->get('request_stack')->push($request);

    $build = $this->container->get('entity_type.manager')
      ->getViewBuilder('media')
      ->view($media);
    // Rendering a whole page would build URLs from the fake route.
    $this->setRawContent((string) $this->container->get('renderer')->renderRoot($build));

    $this->assertCount(1, $this->cssSelect('span.media-hotspots__pin'));
    $this->assertCount(0, $this->cssSelect('.media-hotspots__panel'));
    $this->assertCount(0, $this->cssSelect('[data-media-hotspots-controls]'));
  }

  /**
   * Provides the routes editors preview media through.
   */
  public static function providerPreviewRoutes(): array {
    return [
      'CKEditor 5' => ['media.filter.preview'],
      'Gutenberg media block' => ['gutenberg.media.render'],
      'Gutenberg entity block' => ['gutenberg.entity.render'],
    ];
  }

  /**
   * Zoom and full screen buttons follow the formatter settings.
   */
  public function testControls(): void {
    $media = $this->createHotspotImage([
      ['x' => 25, 'y' => 40, 'title' => 'Main entrance'],
    ]);
    $field = $media->get('field_media_hotspot_image');
    $settings = ['image_style' => '', 'interactive' => TRUE];

    // The default display turns both on.
    $build = $this->container->get('entity_type.manager')
      ->getViewBuilder('media')
      ->view($media);
    $this->render($build);
    $this->assertCount(2, $this->cssSelect('[data-media-hotspots-zoom]'));
    $this->assertCount(1, $this->cssSelect('[data-media-hotspots-fullscreen]'));
    // The druplicon is 88 by 100 pixels.
    $this->assertStringContainsString('--media-hotspots-ratio: 0.88', (string) $this->cssSelect('.media-hotspots')[0]['style']);

    // A theme can override the template per media type and view mode.
    $suggestions = $this->container->get(MediaHotspotsHooks::class)->themeSuggestions([
      'bundle' => 'hotspot_image',
      'view_mode' => 'media_library',
    ]);
    $this->assertSame([
      'media_hotspots__hotspot_image',
      'media_hotspots__hotspot_image__media_library',
    ], $suggestions);

    // Off unless asked for.
    $build = $field->view(['type' => 'media_hotspots', 'settings' => $settings]);
    $this->render($build);
    $this->assertCount(0, $this->cssSelect('[data-media-hotspots-controls]'));

    $build = $field->view(['type' => 'media_hotspots', 'settings' => ['zoom' => TRUE] + $settings]);
    $this->render($build);
    $this->assertCount(2, $this->cssSelect('[data-media-hotspots-zoom]'));
    $this->assertCount(0, $this->cssSelect('[data-media-hotspots-fullscreen]'));

    // A static preview never gets controls.
    $build = $field->view([
      'type' => 'media_hotspots',
      'settings' => ['interactive' => FALSE, 'zoom' => TRUE, 'fullscreen' => TRUE] + $settings,
    ]);
    $this->render($build);
    $this->assertCount(0, $this->cssSelect('[data-media-hotspots-controls]'));
  }

  /**
   * Image styles work as in core, and cropping ones are warned about.
   */
  public function testImageStyles(): void {
    $this->createImageStyle('hs_scale', 'image_scale', ['width' => 40, 'height' => NULL, 'upscale' => FALSE]);
    $square = $this->createImageStyle('hs_square', 'image_scale_and_crop', ['width' => 40, 'height' => 40]);
    $media = $this->createHotspotImage([
      ['x' => 25, 'y' => 40, 'title' => 'Main entrance'],
    ]);
    $field = $media->get('field_media_hotspot_image');
    $settings = ['interactive' => TRUE, 'zoom' => TRUE];

    $this->assertFalse(MediaHotspotsImageFormatter::changesProportions(ImageStyle::load('hs_scale')));
    $this->assertTrue(MediaHotspotsImageFormatter::changesProportions($square));

    // A scaling style keeps the proportions of the 88 by 100 pixel image.
    $build = $field->view(['type' => 'media_hotspots', 'settings' => ['image_style' => 'hs_scale'] + $settings]);
    $this->render($build);
    $root = $this->cssSelect('[data-media-hotspots]')[0];
    $this->assertStringContainsString('/styles/hs_scale/', (string) $this->cssSelect('[data-media-hotspots-stage] img')[0]['src']);
    $this->assertStringContainsString('--media-hotspots-ratio: 0.8', (string) $root['style']);
    // No larger image is loaded on zoom unless one is chosen.
    $this->assertNull($root['data-media-hotspots-zoom-src']);

    // Full screen fits the image as it is shown, here cropped to a square.
    $build = $field->view([
      'type' => 'media_hotspots',
      'settings' => [
        'image_style' => 'hs_square',
        'zoom_image_style' => MediaHotspotsImageFormatter::ORIGINAL,
      ] + $settings,
    ]);
    $this->render($build);
    $root = $this->cssSelect('[data-media-hotspots]')[0];
    $this->assertStringContainsString('--media-hotspots-ratio: 1;', (string) $root['style']);
    $this->assertStringEndsWith('/druplicon.png', (string) $root['data-media-hotspots-zoom-src']);

    $build = $field->view([
      'type' => 'media_hotspots',
      'settings' => ['zoom_image_style' => 'hs_scale'] + $settings,
    ]);
    $this->render($build);
    $this->assertStringContainsString('/styles/hs_scale/', (string) $this->cssSelect('[data-media-hotspots]')[0]['data-media-hotspots-zoom-src']);

    // The display's summary warns about the cropping style only.
    $display = $this->container->get('entity_display.repository')
      ->getViewDisplay('media', 'hotspot_image');
    $component = $display->getComponent('field_media_hotspot_image');
    $component['settings']['image_style'] = 'hs_square';
    $component['settings']['zoom_image_style'] = 'hs_scale';
    $display->setComponent('field_media_hotspot_image', $component)->save();
    $summary = implode(' ', array_map('strval', $display->getRenderer('field_media_hotspot_image')->settingsSummary()));
    $this->assertStringContainsString('"hs_square" changes the proportions', $summary);
    $this->assertStringNotContainsString('"hs_scale" changes', $summary);
    // Both styles are dependencies, so removing one updates the display.
    $dependencies = $display->getDependencies()['config'];
    $this->assertContains('image.style.hs_square', $dependencies);
    $this->assertContains('image.style.hs_scale', $dependencies);
  }

  /**
   * A responsive image style takes the place of the image style.
   */
  public function testResponsiveImageStyle(): void {
    $this->createImageStyle('hs_scale', 'image_scale', ['width' => 40, 'height' => NULL, 'upscale' => FALSE]);
    $this->createImageStyle('hs_big', 'image_scale', ['width' => 80, 'height' => NULL, 'upscale' => FALSE]);
    ResponsiveImageStyle::create([
      'id' => 'hotspots',
      'label' => 'Hotspots',
      'breakpoint_group' => 'responsive_image',
      'fallback_image_style' => 'hs_scale',
    ])->addImageStyleMapping('responsive_image.viewport_sizing', '1x', [
      'image_mapping_type' => 'sizes',
      'image_mapping' => [
        'sizes' => '100vw',
        'sizes_image_styles' => ['hs_scale', 'hs_big'],
      ],
    ])->save();
    $media = $this->createHotspotImage([
      ['x' => 25, 'y' => 40, 'title' => 'Main entrance'],
    ]);

    $display = $this->container->get('entity_display.repository')
      ->getViewDisplay('media', 'hotspot_image');
    $component = $display->getComponent('field_media_hotspot_image');
    $component['settings']['responsive_image_style'] = 'hotspots';
    $display->setComponent('field_media_hotspot_image', $component)->save();
    $this->assertContains('responsive_image.styles.hotspots', $display->getDependencies()['config']);

    $build = $this->container->get('entity_type.manager')
      ->getViewBuilder('media')
      ->view($media);
    $this->render($build);
    $image = $this->cssSelect('[data-media-hotspots-stage] img')[0];
    $this->assertStringContainsString('/styles/hs_big/', (string) $image['srcset']);
    $this->assertSame('100vw', (string) $image['sizes']);
    $this->assertSame('lazy', (string) $image['loading']);
    $this->assertCount(1, $this->cssSelect('button[data-media-hotspots-pin]'));

    // Removing the responsive image style falls back to the plain image.
    ResponsiveImageStyle::load('hotspots')->delete();
    $display = $this->container->get('entity_display.repository')
      ->getViewDisplay('media', 'hotspot_image');
    $component = $display->getComponent('field_media_hotspot_image');
    $this->assertSame('media_hotspots', $component['type']);
    $this->assertSame('', $component['settings']['responsive_image_style']);
  }

  /**
   * Creates an image style with one effect.
   */
  protected function createImageStyle(string $name, string $effect, array $data): ImageStyle {
    $style = ImageStyle::create(['name' => $name, 'label' => $name]);
    $style->addImageEffect(['id' => $effect, 'data' => $data]);
    $style->save();
    return $style;
  }

  /**
   * A pin without a title or outside the image does not validate.
   */
  public function testValidation(): void {
    $media = $this->createHotspotImage([
      ['x' => 120, 'y' => 50, 'title' => ''],
    ], FALSE);
    $violations = $media->validate();
    $paths = array_map(fn($violation) => $violation->getPropertyPath(), iterator_to_array($violations));
    $this->assertContains('field_hotspots.0.x', $paths);
    $this->assertContains('field_hotspots.0.title', $paths);
  }

  /**
   * A selected hotspot image in a media library widget shows its pins.
   */
  public function testMediaLibraryWidgetPreview(): void {
    $this->setUpCurrentUser([], ['view media', 'update any media']);
    $media = $this->createHotspotImage([
      ['x' => 25, 'y' => 40, 'title' => 'Main entrance'],
    ]);

    // A widget with nothing selected is left alone.
    $empty = ['#type' => 'container'];
    $this->container->get(MediaHotspotsHooks::class)->mediaLibraryWidgetFormAlter($empty, new FormState(), []);
    $this->assertSame(['#type' => 'container'], $empty);

    $element = [
      'selection' => [
        0 => [
          'rendered_entity' => ['#markup' => 'thumbnail'],
          'target_id' => ['#type' => 'hidden', '#value' => $media->id()],
        ],
      ],
    ];
    $this->container->get(MediaHotspotsHooks::class)->mediaLibraryWidgetFormAlter($element, new FormState(), []);

    $this->assertContains('media-hotspots-selection', $element['selection'][0]['#attributes']['class']);
    $this->assertArrayHasKey('edit_link', $element['selection'][0]['footer']);
    $this->render($element);
    // The name of the image and a button to its hotspots, in a new tab.
    $this->assertSame('Campus map', trim((string) $this->cssSelect('.media-hotspots-selection__label')[0]));
    $link = $this->cssSelect('a.media-hotspots-selection__edit.button[target="_blank"]');
    $this->assertCount(1, $link);
    $this->assertSame('Edit hotspots (opens in a new tab)', trim(strip_tags($link[0]->asXML())));
    // Static preview: pins are drawn, but do not open panels.
    $this->assertCount(1, $this->cssSelect('span.media-hotspots__pin'));
    $this->assertCount(0, $this->cssSelect('.media-hotspots__panel'));
  }

  /**
   * Creates a hotspot image media entity with the given pins.
   */
  protected function createHotspotImage(array $hotspots, bool $save = TRUE): MediaInterface {
    $file_system = $this->container->get('file_system');
    $uri = $file_system->copy(
      $this->root . '/core/misc/druplicon.png',
      'public://druplicon.png',
      FileExists::Replace,
    );
    $file = File::create(['uri' => $uri]);
    $file->setPermanent();
    $file->save();

    $media = Media::create([
      'bundle' => 'hotspot_image',
      'name' => 'Campus map',
      'field_media_hotspot_image' => ['target_id' => $file->id(), 'alt' => 'Campus'],
      'field_hotspots' => $hotspots,
    ]);
    if ($save) {
      $media->save();
    }
    return $media;
  }

}
