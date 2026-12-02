<?php

declare(strict_types=1);

namespace Drupal\media_hotspots\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Keeps hotspots that languages share where the published version has them.
 *
 * Content Translation does the same for the columns it synchronizes: they
 * are only changed in the version every language is taken from, so that one
 * draft cannot undo what another language published.
 */
#[Constraint(
  id: 'MediaHotspotsSharedPositions',
  label: new TranslatableMarkup('Hotspots shared between languages', [], ['context' => 'Validation']),
)]
class MediaHotspotsSharedPositionsConstraint extends SymfonyConstraint {

  /**
   * The message when a draft moves a hotspot.
   */
  public string $defaultRevisionMessage = 'Hotspots are shared by all languages, so they can only be moved when the published version is edited. Titles and texts can be changed here.';

  /**
   * The message when a translation moves a hotspot it may not move.
   */
  public string $defaultTranslationMessage = 'Hotspots are shared by all languages, so they can only be moved in the original language. Titles and texts can be changed here.';

}
