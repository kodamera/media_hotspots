<?php

declare(strict_types=1);

namespace Drupal\Tests\media_hotspots\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\field\Entity\FieldConfig;
use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\media_hotspots\Plugin\Field\FieldType\MediaHotspotItem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the hotspot field: what it accepts and how its values are output.
 *
 * @group media_hotspots
 */
#[Group('media_hotspots')]
#[RunTestsInSeparateProcesses]
class HotspotFieldTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'file',
    'filter',
    'image',
    'language',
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
   * Creates an unsaved hotspot image with the given hotspots.
   */
  protected function createHotspotImage(array $hotspots): MediaInterface {
    $file = File::create(['uri' => 'public://map.png']);
    $file->save();
    return Media::create([
      'bundle' => 'hotspot_image',
      'name' => 'Campus map',
      'field_media_hotspot_image' => ['target_id' => $file->id(), 'alt' => 'Campus'],
      'field_hotspots' => $hotspots,
    ]);
  }

  /**
   * A hotspot is checked on every value an editor or an import can set.
   */
  #[DataProvider('providerHotspots')]
  public function testValidation(array $hotspot, ?string $invalid_property): void {
    $violations = $this->createHotspotImage([$hotspot])->get('field_hotspots')->validate();
    if ($invalid_property === NULL) {
      $this->assertCount(0, $violations, (string) $violations);
      return;
    }
    $this->assertCount(1, $violations, (string) $violations);
    $this->assertSame('0.' . $invalid_property, $violations[0]->getPropertyPath());
  }

  /**
   * Provides hotspots and the property that should fail, if any.
   */
  public static function providerHotspots(): array {
    $valid = ['x' => 10, 'y' => 20, 'title' => 'Stage'];
    return [
      'minimal' => [$valid, NULL],
      'edges' => [['x' => 0, 'y' => 100] + $valid, NULL],
      'all values' => [
        $valid + [
          'body' => 'Text',
          'format' => 'plain_text',
          'url' => 'https://example.com/a?b=c#d',
          'link_title' => 'Go',
          'variant' => 'bus-stop_2',
        ],
        NULL,
      ],
      'internal path' => [$valid + ['url' => '/node/1'], NULL],
      'fragment' => [$valid + ['url' => '#map'], NULL],
      'x below 0' => [['x' => -1] + $valid, 'x'],
      'x above 100' => [['x' => 100.01] + $valid, 'x'],
      'y above 100' => [['y' => 250] + $valid, 'y'],
      'no title' => [['title' => ''] + $valid, 'title'],
      'title too long' => [['title' => str_repeat('a', 256)] + $valid, 'title'],
      'url without scheme' => [$valid + ['url' => 'www.example.com'], 'url'],
      'script url' => [$valid + ['url' => 'javascript:alert(1)'], 'url'],
      'link text too long' => [$valid + ['link_title' => str_repeat('a', 256)], 'link_title'],
      'variant with markup' => [$valid + ['variant' => '"><b>'], 'variant'],
      'variant in upper case' => [$valid + ['variant' => 'Stop'], 'variant'],
    ];
  }

  /**
   * Values that got past validation are still harmless when rendered.
   */
  public function testOutputIsEscaped(): void {
    $media = $this->createHotspotImage([
      [
        'x' => 10,
        'y' => 20,
        'title' => '<script>alert("title")</script>',
        'body' => '<script>alert("body")</script><b onclick="x()">Bold</b>',
        'format' => 'plain_text',
        'url' => '/node/1',
        'link_title' => '<img src=x onerror=alert("link")>',
        'variant' => '" onmouseover="alert(1)',
      ],
    ]);
    $media->save();

    $build = $this->container->get('entity_type.manager')->getViewBuilder('media')->view($media);
    $this->render($build);
    $html = $this->getRawContent();

    $this->assertStringNotContainsString('<script>alert', $html);
    $this->assertStringNotContainsString('<img src=x', $html);
    $this->assertStringNotContainsString('onclick="x()"', $html);
    $this->assertStringNotContainsString('onmouseover="alert', $html);
    // An unusable variant is dropped instead of reaching an attribute.
    $this->assertCount(0, $this->cssSelect('[data-media-hotspots-variant]'));
    // The text is there, as text.
    $this->assertStringContainsString('&lt;script&gt;alert(&quot;title&quot;)&lt;/script&gt;', $html);
    $this->assertSame('<img src=x onerror=alert("link")>', (string) $this->cssSelect('a.media-hotspots__link')[0]);
  }

  /**
   * The variants setting is typed as key|label lines and stored as a map.
   */
  public function testVariantsSetting(): void {
    $element = ['#value' => "stop|Bus stop\n\n food | Food and drink \nplain", '#parents' => ['settings', 'variants']];
    $form_state = new FormState();
    MediaHotspotItem::validateVariants($element, $form_state);
    $this->assertSame(
      ['stop' => 'Bus stop', 'food' => 'Food and drink', 'plain' => 'plain'],
      $form_state->getValue(['settings', 'variants']),
    );
    $this->assertEmpty($form_state->getErrors());

    $element['#value'] = 'Bus Stop|Bus stop';
    $form_state = new FormState();
    MediaHotspotItem::validateVariants($element, $form_state);
    $this->assertNotEmpty($form_state->getErrors());

    // The stored map is valid config.
    $field = FieldConfig::loadByName('media', 'hotspot_image', 'field_hotspots');
    $field->setSetting('variants', ['stop' => 'Bus stop'])->save();
    $this->assertSame(['stop' => 'Bus stop'], FieldConfig::loadByName('media', 'hotspot_image', 'field_hotspots')->getSetting('variants'));
  }

  /**
   * The list formatter prints titles and texts without the image.
   */
  public function testListFormatter(): void {
    $media = $this->createHotspotImage([
      ['x' => 10, 'y' => 20, 'title' => 'Stage <b>one</b>', 'body' => 'Main stage.', 'format' => 'plain_text'],
      ['x' => 30, 'y' => 40, 'title' => 'Parking'],
    ]);
    $media->save();

    $build = $media->get('field_hotspots')->view(['type' => 'media_hotspot_list', 'label' => 'hidden']);
    $this->render($build);

    $items = $this->cssSelect('li');
    $this->assertCount(2, $items);
    $this->assertSame('Stage <b>one</b>', (string) $items[0]->strong);
    $this->assertStringContainsString('Main stage.', $this->getRawContent());
    $this->assertCount(0, $this->cssSelect('li b'));
    $this->assertCount(0, $this->cssSelect('img'));
  }

  /**
   * Values survive a save and a reload unchanged.
   */
  public function testStorage(): void {
    $hotspot = [
      'x' => 12.34,
      'y' => 56.78,
      'title' => 'Stage',
      'body' => 'Text',
      'format' => 'plain_text',
      'url' => '/node/1',
      'link_title' => 'Go',
      'variant' => 'stop',
    ];
    $media = $this->createHotspotImage([$hotspot, ['x' => 1, 'y' => 2, 'title' => 'Second']]);
    $media->save();

    $storage = $this->container->get('entity_type.manager')->getStorage('media');
    $storage->resetCache();
    $loaded = $storage->load($media->id())->get('field_hotspots');
    $this->assertCount(2, $loaded);
    foreach ($hotspot as $property => $value) {
      $this->assertEqualsWithDelta($value, $loaded[0]->{$property}, 0.001, $property);
    }
    $this->assertSame('Second', $loaded[1]->title);
    $this->assertFalse($loaded[1]->isEmpty());
  }

  /**
   * A translation has its own titles and texts, shown in its language.
   */
  public function testTranslation(): void {
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('sv')->save();

    $media = $this->createHotspotImage([
      ['x' => 10, 'y' => 20, 'title' => 'Stage', 'body' => 'Main stage.', 'format' => 'plain_text'],
    ]);
    $media->save();
    $media->addTranslation('sv', [
      'name' => 'Karta',
      'field_media_hotspot_image' => $media->get('field_media_hotspot_image')->getValue(),
      'field_hotspots' => [
        ['x' => 10, 'y' => 20, 'title' => 'Scen', 'body' => 'Stora scenen.', 'format' => 'plain_text'],
      ],
    ])->save();

    $storage = $this->container->get('entity_type.manager')->getStorage('media');
    $storage->resetCache();
    $media = $storage->load($media->id());
    $this->assertSame('Stage', $media->get('field_hotspots')->title);
    $this->assertSame('Scen', $media->getTranslation('sv')->get('field_hotspots')->title);

    $view_builder = $this->container->get('entity_type.manager')->getViewBuilder('media');
    $build = $view_builder->view($media, 'full', 'sv');
    $this->render($build);
    $this->assertStringContainsString('Stora scenen.', $this->getRawContent());
    $this->assertStringNotContainsString('Main stage.', $this->getRawContent());

    $build = $view_builder->view($media, 'full', 'en');
    $this->render($build);
    $this->assertStringContainsString('Main stage.', $this->getRawContent());
    $this->assertStringNotContainsString('Stora scenen.', $this->getRawContent());
  }

}
