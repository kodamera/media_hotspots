<?php

declare(strict_types=1);

namespace Drupal\Tests\media_hotspots\Kernel;

use Drupal\Core\File\FileExists;
use Drupal\Core\Form\FormState;
use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\media_hotspots\Plugin\media\Source\HotspotImage;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the default hotspot image media type and how it renders.
 *
 * @group media_hotspots
 */
#[Group('media_hotspots')]
class HotspotImageRenderTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'file',
    'filter',
    'image',
    'media',
    'media_hotspots',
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

    // Only the safe link renders.
    $this->assertCount(1, $this->cssSelect('a.media-hotspots__link'));
    $this->assertStringNotContainsString('javascript:', $this->getRawContent());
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
    media_hotspots_field_widget_single_element_media_library_widget_form_alter($empty, new FormState(), []);
    $this->assertSame(['#type' => 'container'], $empty);

    $element = [
      'selection' => [
        0 => [
          'rendered_entity' => ['#markup' => 'thumbnail'],
          'target_id' => ['#type' => 'hidden', '#value' => $media->id()],
        ],
      ],
    ];
    media_hotspots_field_widget_single_element_media_library_widget_form_alter($element, new FormState(), []);

    $this->assertContains('media-hotspots-selection', $element['selection'][0]['#attributes']['class']);
    $this->assertArrayHasKey('edit_link', $element['selection'][0]);
    $this->render($element);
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
