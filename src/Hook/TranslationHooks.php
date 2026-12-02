<?php

declare(strict_types=1);

namespace Drupal\media_hotspots\Hook;

use Drupal\Component\Uuid\UuidInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\TranslatableRevisionableInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\OrderAfter;
use Drupal\Core\Hook\Order\OrderBefore;

/**
 * Keeps the hotspots of a translated entity together.
 *
 * Content Translation tells the values of a field apart by the columns it
 * synchronizes. A hotspot's position is not fit for that, since moving the
 * hotspot changes it. So every hotspot has an ID, the only column Content
 * Translation synchronizes, and the position follows the ID here.
 */
class TranslationHooks {

  public function __construct(
    protected UuidInterface $uuid,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_entity_presave().
   *
   * Gives new hotspots an ID before Content Translation looks at them.
   */
  #[Hook('entity_presave', order: new OrderBefore(modules: ['content_translation']))]
  public function assignIds(EntityInterface $entity): void {
    foreach ($this->getHotspotFields($entity) as $field_name) {
      /** @var \Drupal\Core\Entity\ContentEntityInterface $entity */
      if ($entity->isNew()) {
        // The same hotspot in every language of a new entity gets the same
        // ID.
        $ids = [];
        foreach (array_keys($entity->getTranslationLanguages()) as $langcode) {
          $items = $entity->getTranslation($langcode)->get($field_name);
          $values = $items->getValue();
          foreach ($values as $delta => $value) {
            if (!empty($value['id'])) {
              $ids[$delta] ??= $value['id'];
            }
            elseif (!$items->get($delta)->isEmpty()) {
              $values[$delta]['id'] = $ids[$delta] ??= $this->uuid->generate();
            }
          }
          $items->setValue($values);
        }
        continue;
      }

      $items = $entity->get($field_name);
      $values = $items->getValue();
      $missing = [];
      foreach ($values as $delta => $value) {
        if (empty($value['id']) && !$items->get($delta)->isEmpty()) {
          $missing[] = $delta;
        }
      }
      if (!$missing) {
        continue;
      }
      // Hotspots written without an ID, as by an import or over an API, are
      // the ones that were there before when they can be told: first by
      // where they are, then by their place in the list. A new ID would cost
      // them their translations.
      $free = $this->getOriginalValues($entity, $field_name);
      $taken = array_flip(array_filter(array_column($values, 'id')));
      $free = array_filter($free, fn (array $value): bool => !empty($value['id']) && !isset($taken[$value['id']]));
      foreach ($missing as $key => $delta) {
        foreach ($free as $original_delta => $original) {
          if ((float) $original['x'] === (float) $values[$delta]['x'] && (float) $original['y'] === (float) $values[$delta]['y']) {
            $values[$delta]['id'] = $original['id'];
            unset($free[$original_delta], $missing[$key]);
            break;
          }
        }
      }
      foreach ($missing as $delta) {
        $values[$delta]['id'] = $free[$delta]['id'] ?? $this->uuid->generate();
        unset($free[$delta]);
      }
      $items->setValue($values);
    }
  }

  /**
   * Implements hook_entity_presave().
   *
   * Content Translation has by now given every language the same hotspots in
   * the same order. Copy where they are and of which kind from the language
   * being saved to the others.
   */
  #[Hook('entity_presave', order: new OrderAfter(modules: ['content_translation']))]
  public function synchronizePositions(EntityInterface $entity): void {
    $fields = $this->getHotspotFields($entity);
    /** @var \Drupal\Core\Entity\ContentEntityInterface $entity */
    if (!$fields || $entity->isNew() || count($entity->getTranslationLanguages()) < 2) {
      return;
    }
    $source_langcode = $this->getSourceLangcode($entity);
    if ($source_langcode === NULL) {
      return;
    }

    foreach ($fields as $field_name) {
      $source = $entity->getTranslation($source_langcode)->get($field_name);
      if (!$this->sharesPositions($source)) {
        continue;
      }
      // Hotspots that were not there before the save. Content Translation
      // gives those the texts of whichever hotspot had their place in the
      // list, where the texts of the language being saved are the ones meant.
      $known = [];
      $original = $entity->getOriginal();
      if ($original instanceof ContentEntityInterface) {
        foreach (array_keys($original->getTranslationLanguages()) as $langcode) {
          $known += array_flip(array_filter(array_column($original->getTranslation($langcode)->get($field_name)->getValue(), 'id')));
        }
      }
      $positions = [];
      foreach ($source->getValue() as $value) {
        if (empty($value['id'])) {
          continue;
        }
        $positions[$value['id']] = isset($known[$value['id']])
          ? array_intersect_key($value, ['x' => 1, 'y' => 1, 'variant' => 1])
          : $value;
      }
      foreach (array_keys($entity->getTranslationLanguages()) as $langcode) {
        if ($langcode === $source_langcode) {
          continue;
        }
        $items = $entity->getTranslation($langcode)->get($field_name);
        $values = $items->getValue();
        foreach ($values as $delta => $value) {
          if (isset($positions[$value['id'] ?? ''])) {
            $values[$delta] = $positions[$value['id']] + $value;
          }
        }
        $items->setValue($values);
      }
    }
  }

  /**
   * Gets the language whose hotspots the other languages follow.
   *
   * The same choice Content Translation makes for the columns it
   * synchronizes, so that both always copy from the same language.
   *
   * @return string|null
   *   The language code, or NULL when nothing is to be copied.
   *
   * @see \Drupal\content_translation\FieldTranslationSynchronizer::synchronizeFields()
   */
  protected function getSourceLangcode(ContentEntityInterface $entity): ?string {
    $langcode = $entity->language()->getId();
    if (!$entity instanceof TranslatableRevisionableInterface || !$entity->isNewRevision()) {
      return $langcode;
    }
    if ($entity->isDefaultTranslationAffectedOnly()) {
      // A draft leaves the other languages alone. What is published follows
      // the original language.
      return $entity->isDefaultRevision() ? $entity->getUntranslated()->language()->getId() : NULL;
    }
    if ($entity->isDefaultRevision()) {
      // A draft that is published may be older than what is published now.
      // The other languages were taken from there, so they are right.
      /** @var \Drupal\Core\Entity\ContentEntityInterface $default */
      $default = $this->entityTypeManager->getStorage($entity->getEntityTypeId())->load($entity->id());
      if ($default instanceof TranslatableRevisionableInterface && $default->getLoadedRevisionId() !== $entity->getLoadedRevisionId()) {
        $others = array_diff_key($default->getTranslationLanguages(), [$langcode => FALSE]);
        if ($others) {
          return (string) key($others);
        }
      }
    }
    return $langcode;
  }

  /**
   * Gets the hotspots of a field as they were before the save.
   *
   * @return array[]
   *   The field values of the language being saved, or of the original
   *   language when this one is new.
   */
  protected function getOriginalValues(ContentEntityInterface $entity, string $field_name): array {
    $original = $entity->getOriginal();
    if (!$original instanceof ContentEntityInterface) {
      return [];
    }
    $langcode = $entity->language()->getId();
    $original = $original->hasTranslation($langcode) ? $original->getTranslation($langcode) : $original->getUntranslated();
    return $original->get($field_name)->getValue();
  }

  /**
   * Gets the names of the translatable hotspot fields of an entity.
   *
   * @return string[]
   *   The field names.
   */
  protected function getHotspotFields(EntityInterface $entity): array {
    if (!$entity instanceof ContentEntityInterface) {
      return [];
    }
    $names = [];
    foreach ($entity->getFieldDefinitions() as $name => $definition) {
      if ($definition->getType() === 'media_hotspot') {
        $names[] = $name;
      }
    }
    return $names;
  }

  /**
   * Whether the languages of a field share their hotspots.
   *
   * That is the "Hotspots and their position" box left unchecked in the
   * translation settings of the field, which is the default.
   */
  public function sharesPositions(FieldItemListInterface $items): bool {
    $definition = $items->getFieldDefinition();
    if (!$definition->isTranslatable() || !method_exists($definition, 'getThirdPartySetting')) {
      return FALSE;
    }
    $sync = $definition->getThirdPartySetting('content_translation', 'translation_sync');
    return is_array($sync) && empty($sync['position']);
  }

}
