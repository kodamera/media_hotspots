<?php

declare(strict_types=1);

namespace Drupal\Tests\media_hotspots\Kernel;

use Drupal\Core\Field\FieldPurger;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that uninstalling the module leaves nothing behind.
 *
 * @group media_hotspots
 */
#[Group('media_hotspots')]
#[RunTestsInSeparateProcesses]
class UninstallTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block_content',
    'field',
    'file',
    'filter',
    'image',
    'media',
    'media_hotspots',
    'media_library',
    'system',
    'text',
    'user',
    'views',
  ];

  /**
   * Uninstalling removes the media type and the optional block type.
   */
  public function testUninstall(): void {
    $this->installEntitySchema('block_content');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('user');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['filter', 'image', 'media', 'media_library', 'system', 'media_hotspots']);
    $this->container->get('config.installer')->installOptionalConfig();

    $config_factory = $this->container->get('config.factory');
    $this->assertNotEmpty($config_factory->listAll('block_content.type.hotspot_image'));
    $this->assertNotEmpty($config_factory->listAll('media.type.hotspot_image'));

    // As for any module with a field type, the fields have to go first.
    // Deleting the media type takes them with it.
    $installer = $this->container->get('module_installer');
    $reasons = $installer->validateUninstall(['media_hotspots']);
    $this->assertArrayHasKey('media_hotspots', $reasons);

    $this->container->get('entity_type.manager')
      ->getStorage('media_type')
      ->load('hotspot_image')
      ->delete();
    // FieldPurger replaces the function in 11.4, the module supports 11.3.
    if (class_exists(FieldPurger::class)) {
      $this->container->get(FieldPurger::class)->purgeBatch(50);
    }
    else {
      // @phpstan-ignore function.deprecated
      field_purge_batch(50);
    }
    $this->assertSame([], $installer->validateUninstall(['media_hotspots']));
    $installer->uninstall(['media_hotspots']);

    $left = array_filter(
      $this->container->get('config.factory')->listAll(),
      fn(string $name): bool => str_contains($name, 'hotspot'),
    );
    $this->assertSame([], array_values($left));
  }

}
