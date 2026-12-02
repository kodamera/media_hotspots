<?php

declare(strict_types=1);

namespace Drupal\Tests\media_hotspots\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that translated hotspots stay with their hotspot.
 *
 * @group media_hotspots
 */
#[Group('media_hotspots')]
#[RunTestsInSeparateProcesses]
class TranslationSyncTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'content_translation',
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
   * The ID of the translated hotspot image.
   */
  protected int $mediaId;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('user');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['filter', 'image', 'language', 'media', 'system', 'media_hotspots']);
    ConfigurableLanguage::createFromLangcode('sv')->save();

    // What the "Content language and translation" page saves by default:
    // the texts are translated, the hotspots and where they are is shared.
    $this->container->get('content_translation.manager')->setEnabled('media', 'hotspot_image', TRUE);
    FieldConfig::loadByName('media', 'hotspot_image', 'field_hotspots')
      ->setThirdPartySetting('content_translation', 'translation_sync', ['position' => '0', 'content' => 'content'])
      ->save();

    $file = File::create(['uri' => 'public://map.png']);
    $file->save();
    $media = Media::create([
      'bundle' => 'hotspot_image',
      'name' => 'Site plan',
      'field_media_hotspot_image' => ['target_id' => $file->id(), 'alt' => 'Site plan'],
      'field_hotspots' => [
        ['x' => 10, 'y' => 10, 'title' => 'Main stage'],
        ['x' => 20, 'y' => 20, 'title' => 'Second stage'],
        ['x' => 30, 'y' => 30, 'title' => 'Food court'],
      ],
    ]);
    $media->save();
    $this->mediaId = (int) $media->id();

    $swedish = $media->get('field_hotspots')->getValue();
    foreach (['Stora scenen', 'Lilla scenen', 'Mattorget'] as $delta => $title) {
      $swedish[$delta]['title'] = $title;
    }
    $media->addTranslation('sv', [
      'name' => 'Områdeskarta',
      'content_translation_source' => 'en',
      'field_media_hotspot_image' => $media->get('field_media_hotspot_image')->getValue(),
      'field_hotspots' => $swedish,
    ])->save();
  }

  /**
   * Every hotspot gets an ID that both languages share.
   */
  public function testIds(): void {
    $english = array_column($this->load('en')->get('field_hotspots')->getValue(), 'id');
    $swedish = array_column($this->load('sv')->get('field_hotspots')->getValue(), 'id');
    $this->assertCount(3, array_unique(array_filter($english)));
    $this->assertSame($english, $swedish);

    // An ID is kept when its hotspot is edited.
    $this->edit('en', function (array &$hotspots): void {
      $hotspots[0]['title'] = 'Big stage';
      $hotspots[0]['x'] = 15;
    });
    $this->assertSame($english, array_column($this->load('en')->get('field_hotspots')->getValue(), 'id'));
  }

  /**
   * A moved hotspot keeps its translation, also when the list shifts.
   */
  public function testMoveAndRemoveInOneSave(): void {
    $this->edit('en', function (array &$hotspots): void {
      array_shift($hotspots);
      $hotspots[0]['x'] = 70;
      $hotspots[0]['y'] = 80;
    });
    $this->assertHotspots('en', ['Second stage@70,80', 'Food court@30,30']);
    $this->assertHotspots('sv', ['Lilla scenen@70,80', 'Mattorget@30,30']);
  }

  /**
   * Reordering and moving at once does not mix the translations up.
   */
  public function testReorderAndMove(): void {
    $this->edit('en', function (array &$hotspots): void {
      [$hotspots[0], $hotspots[1]] = [$hotspots[1], $hotspots[0]];
      $hotspots[0]['x'] = 5;
      $hotspots[1]['y'] = 95;
    });
    $this->assertHotspots('en', ['Second stage@5,20', 'Main stage@10,95', 'Food court@30,30']);
    $this->assertHotspots('sv', ['Lilla scenen@5,20', 'Stora scenen@10,95', 'Mattorget@30,30']);
  }

  /**
   * A hotspot moved in a translation moves in every language.
   */
  public function testMoveInTranslation(): void {
    $this->edit('sv', function (array &$hotspots): void {
      $hotspots[2]['x'] = 99;
      $hotspots[2]['title'] = 'Matgatan';
    });
    $this->assertHotspots('en', ['Main stage@10,10', 'Second stage@20,20', 'Food court@99,30']);
    $this->assertHotspots('sv', ['Stora scenen@10,10', 'Lilla scenen@20,20', 'Matgatan@99,30']);
  }

  /**
   * A new hotspot shows up in every language with the texts it was given.
   */
  public function testAdd(): void {
    $this->edit('en', function (array &$hotspots): void {
      array_splice($hotspots, 1, 0, [['x' => 50, 'y' => 50, 'title' => 'First aid']]);
      $hotspots[] = ['x' => 60, 'y' => 60, 'title' => 'Gate B'];
    });
    $this->assertHotspots('en', [
      'Main stage@10,10',
      'First aid@50,50',
      'Second stage@20,20',
      'Food court@30,30',
      'Gate B@60,60',
    ]);
    $this->assertHotspots('sv', [
      'Stora scenen@10,10',
      'First aid@50,50',
      'Lilla scenen@20,20',
      'Mattorget@30,30',
      'Gate B@60,60',
    ]);
  }

  /**
   * A hotspot removed in a translation is removed in every language.
   */
  public function testRemoveInTranslation(): void {
    $this->edit('sv', function (array &$hotspots): void {
      unset($hotspots[1]);
      $hotspots = array_values($hotspots);
    });
    $this->assertHotspots('en', ['Main stage@10,10', 'Food court@30,30']);
    $this->assertHotspots('sv', ['Stora scenen@10,10', 'Mattorget@30,30']);
  }

  /**
   * With the box checked every language has hotspots of its own.
   */
  public function testNotShared(): void {
    FieldConfig::loadByName('media', 'hotspot_image', 'field_hotspots')
      ->setThirdPartySetting('content_translation', 'translation_sync', [
        'position' => 'position',
        'content' => 'content',
      ])
      ->save();
    $this->edit('en', function (array &$hotspots): void {
      array_shift($hotspots);
      $hotspots[0]['x'] = 70;
    });
    $this->assertHotspots('en', ['Second stage@70,20', 'Food court@30,30']);
    $this->assertHotspots('sv', ['Stora scenen@10,10', 'Lilla scenen@20,20', 'Mattorget@30,30']);
  }

  /**
   * A draft translates, the published version is where hotspots are moved.
   */
  public function testPendingRevision(): void {
    /** @var \Drupal\Core\Entity\ContentEntityStorageInterface $storage */
    $storage = $this->container->get('entity_type.manager')->getStorage('media');

    // A Swedish draft changes a title.
    $draft = $storage->createRevision($this->load('sv'), FALSE);
    $hotspots = $draft->get('field_hotspots')->getValue();
    $hotspots[1]['title'] = 'Andra scenen';
    $draft->set('field_hotspots', $hotspots);
    $violations = $draft->validate();
    $this->assertCount(0, $violations->getEntityViolations());
    $this->assertCount(0, $violations->getByFields(['field_hotspots']));
    $draft->save();
    $this->assertHotspots('sv', ['Stora scenen@10,10', 'Lilla scenen@20,20', 'Mattorget@30,30']);

    // Meanwhile the hotspot is moved in the published English version.
    $this->edit('en', function (array &$hotspots): void {
      $hotspots[1]['x'] = 70;
    });

    // Publishing the draft keeps the move: the draft is older than it.
    $storage->resetCache();
    $latest = $storage->loadRevision($storage->getLatestTranslationAffectedRevisionId($this->mediaId, 'sv'));
    $storage->createRevision($latest->getTranslation('sv'), TRUE)->save();
    $this->assertHotspots('en', ['Main stage@10,10', 'Second stage@70,20', 'Food court@30,30']);
    $this->assertHotspots('sv', ['Stora scenen@10,10', 'Andra scenen@70,20', 'Mattorget@30,30']);

    // A draft cannot move a hotspot, or it would undo a move like that one.
    $draft = $storage->createRevision($this->load('sv'), FALSE);
    $hotspots = $draft->get('field_hotspots')->getValue();
    $hotspots[0]['y'] = 55;
    $draft->set('field_hotspots', $hotspots);
    $violations = $draft->validate()->getByFields(['field_hotspots']);
    $this->assertCount(1, $violations);
    $this->assertStringContainsString('published version', (string) $violations[0]->getMessage());

    // Nor add or remove one: Content Translation says so, as it does for the
    // images of an image field.
    $draft = $storage->createRevision($this->load('sv'), FALSE);
    $hotspots = $draft->get('field_hotspots')->getValue();
    array_shift($hotspots);
    $draft->set('field_hotspots', $hotspots);
    $this->assertCount(1, $draft->validate()->getEntityViolations());
  }

  /**
   * Hotspots written without their IDs are still the same hotspots.
   */
  public function testWrittenWithoutIds(): void {
    $ids = array_column($this->load('en')->get('field_hotspots')->getValue(), 'id');

    // As an import or an API client would: the whole list, no IDs. The
    // second hotspot is moved, the third dropped, one is added.
    $media = $this->load('en');
    $media->set('field_hotspots', [
      ['x' => 10, 'y' => 10, 'title' => 'Main stage'],
      ['x' => 25, 'y' => 20, 'title' => 'Second stage'],
      ['x' => 90, 'y' => 90, 'title' => 'Gate B'],
    ])->save();

    $this->assertHotspots('en', ['Main stage@10,10', 'Second stage@25,20', 'Gate B@90,90']);
    // The third place in the list was Food court, so Gate B is taken for it
    // and keeps its translation. That is the best guess there is.
    $this->assertHotspots('sv', ['Stora scenen@10,10', 'Lilla scenen@25,20', 'Mattorget@90,90']);
    $this->assertSame($ids, array_column($this->load('en')->get('field_hotspots')->getValue(), 'id'));

    // A hotspot that keeps its position is known by it, wherever it is in
    // the list.
    $media = $this->load('en');
    $media->set('field_hotspots', [
      ['x' => 25, 'y' => 20, 'title' => 'Second stage'],
      ['x' => 10, 'y' => 10, 'title' => 'Main stage'],
    ])->save();
    $this->assertHotspots('sv', ['Lilla scenen@25,20', 'Stora scenen@10,10']);
  }

  /**
   * The update gives hotspots saved before it an ID.
   */
  public function testUpdate(): void {
    // Two more revisions, so the update has revisions to go through.
    foreach (['en', 'sv'] as $langcode) {
      $media = $this->load($langcode);
      $media->setNewRevision(TRUE);
      $media->save();
    }
    // Back to how the tables were before the update: no ID column.
    $database = $this->container->get('database');
    $tables = ['media__field_hotspots', 'media_revision__field_hotspots'];
    foreach ($tables as $table) {
      $database->schema()->dropField($table, 'field_hotspots_id');
    }

    $this->container->get('module_handler')->loadInclude('media_hotspots', 'install');
    media_hotspots_update_11001();

    foreach ($tables as $table) {
      $rows = $database->select($table, 't')
        ->fields('t', ['langcode', 'revision_id', 'delta', 'field_hotspots_id'])
        ->execute()
        ->fetchAll();
      $this->assertNotEmpty($rows);
      $ids = [];
      foreach ($rows as $row) {
        $this->assertNotEmpty($row->field_hotspots_id, $table);
        $ids[$row->delta][$row->field_hotspots_id] = TRUE;
      }
      // One ID per hotspot, the same in every language and revision.
      $this->assertCount(3, $ids, $table);
      foreach ($ids as $per_delta) {
        $this->assertCount(1, $per_delta, $table);
      }
    }
    // Drupal sees the tables as matching the field again.
    $this->assertArrayNotHasKey('media', $this->container->get('entity.definition_update_manager')->getChangeSummary());

    // Running it again changes nothing.
    $before = array_column($this->load('en')->get('field_hotspots')->getValue(), 'id');
    media_hotspots_update_11001();
    $this->assertSame($before, array_column($this->load('en')->get('field_hotspots')->getValue(), 'id'));

    // And the hotspots of before the update now follow their translation.
    $this->edit('en', function (array &$hotspots): void {
      array_shift($hotspots);
      $hotspots[0]['x'] = 70;
    });
    $this->assertHotspots('sv', ['Lilla scenen@70,20', 'Mattorget@30,30']);
  }

  /**
   * Loads the hotspot image afresh in a language.
   */
  protected function load(string $langcode): MediaInterface {
    $storage = $this->container->get('entity_type.manager')->getStorage('media');
    $storage->resetCache();
    return $storage->load($this->mediaId)->getTranslation($langcode);
  }

  /**
   * Changes the hotspots of one language and saves.
   */
  protected function edit(string $langcode, callable $change): void {
    $media = $this->load($langcode);
    $hotspots = $media->get('field_hotspots')->getValue();
    $change($hotspots);
    $media->set('field_hotspots', $hotspots)->save();
  }

  /**
   * Asserts the hotspots of a language, each as "Title@x,y".
   */
  protected function assertHotspots(string $langcode, array $expected): void {
    $actual = [];
    foreach ($this->load($langcode)->get('field_hotspots') as $item) {
      $actual[] = sprintf('%s@%d,%d', $item->title, $item->x, $item->y);
    }
    $this->assertSame($expected, $actual, $langcode);
  }

}
