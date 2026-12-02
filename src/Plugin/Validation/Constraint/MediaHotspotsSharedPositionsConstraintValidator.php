<?php

declare(strict_types=1);

namespace Drupal\media_hotspots\Plugin\Validation\Constraint;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\TranslatableRevisionableInterface;
use Drupal\Core\Field\FieldItemInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\media_hotspots\Hook\TranslationHooks;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the MediaHotspotsSharedPositions constraint.
 */
class MediaHotspotsSharedPositionsConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected TranslationHooks $translation,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get(TranslationHooks::class),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    assert($constraint instanceof MediaHotspotsSharedPositionsConstraint);
    // The constraints of a field type are those of each of its items.
    $items = $value instanceof FieldItemInterface ? $value->getParent() : NULL;
    if (!$items instanceof FieldItemListInterface || empty($value->id)) {
      return;
    }
    $entity = $items->getEntity();
    if (!$entity instanceof TranslatableRevisionableInterface || $entity->isNew() || !$this->translation->sharesPositions($items)) {
      return;
    }
    $default_translation_only = $entity->isDefaultTranslationAffectedOnly();
    // The published version is where hotspots are moved, in any language or,
    // when the site says so, in the original language.
    if ($entity->isDefaultRevision() && (!$default_translation_only || $entity->isDefaultTranslation())) {
      return;
    }

    $storage = $this->entityTypeManager->getStorage($entity->getEntityTypeId());
    $original = $entity->wasDefaultRevision()
      ? $storage->loadUnchanged($entity->id())
      : $storage->loadRevision($entity->getLoadedRevisionId());
    if (!$original instanceof ContentEntityInterface) {
      return;
    }
    $langcode = $entity->language()->getId();
    $original = $original->hasTranslation($langcode) ? $original->getTranslation($langcode) : $original->getUntranslated();

    foreach ($original->get($items->getName())->getValue() as $was) {
      if (($was['id'] ?? NULL) !== $value->id) {
        continue;
      }
      $moved = abs((float) $was['x'] - (float) $value->x) > 0.001
        || abs((float) $was['y'] - (float) $value->y) > 0.001
        || (string) ($was['variant'] ?? '') !== (string) $value->variant;
      if ($moved) {
        $this->context->addViolation($default_translation_only ? $constraint->defaultTranslationMessage : $constraint->defaultRevisionMessage);
      }
      return;
    }
  }

}
