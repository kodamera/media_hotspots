<?php

declare(strict_types=1);

namespace Drupal\Tests\media_hotspots\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that integrations appear whenever their modules are installed.
 *
 * @group media_hotspots
 */
#[Group('media_hotspots')]
#[RunTestsInSeparateProcesses]
class OptionalConfigTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user'];

  /**
   * The block type is created when Block Content is installed afterwards.
   */
  public function testInstalledAfterwards(): void {
    $this->installEntitySchema('user');
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['system']);
    $installer = $this->container->get('module_installer');

    $installer->install(['media_hotspots']);
    $config = $this->container->get('config.factory');
    $this->assertFalse($config->get('media.type.hotspot_image')->isNew());
    $this->assertTrue($config->get('block_content.type.hotspot_image')->isNew());
    $this->assertTrue($config->get('core.entity_view_display.media.hotspot_image.media_library')->isNew());

    $installer->install(['block_content', 'media_library']);
    $config = $this->container->get('config.factory');
    $this->assertFalse($config->get('block_content.type.hotspot_image')->isNew());
    $this->assertFalse($config->get('field.field.block_content.hotspot_image.field_hotspot_image')->isNew());
    $display = $config->get('core.entity_view_display.media.hotspot_image.media_library');
    $this->assertFalse($display->isNew());
    // The grid shows the pins, so a hotspot image is told from a plain image.
    $this->assertSame('media_hotspots', $display->get('content.field_media_hotspot_image.type'));
    $this->assertFalse($display->get('content.field_media_hotspot_image.settings.interactive'));
    // Paragraphs is not installed, so its type is not there.
    $this->assertTrue($config->get('paragraphs.paragraphs_type.hotspot_image')->isNew());
  }

}
