<?php

declare(strict_types=1);

namespace Drupal\media_hotspots\Plugin\Field\FieldWidget;

use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\file\FileInterface;
use Drupal\media\MediaInterface;
use Drupal\media_hotspots\Plugin\media\Source\HotspotImage;

/**
 * Visual hotspot editor: place and drag pins directly on the image.
 *
 * Builds on the plain fields widget. Every pin keeps its regular form
 * fields, including a text editor for the text, so the form works and
 * validates as usual. The script adds the image on top and keeps it in sync
 * with the fields. Without JavaScript the plain fields remain.
 */
#[FieldWidget(
  id: "media_hotspot_editor",
  label: new TranslatableMarkup("Visual hotspot editor"),
  field_types: ["media_hotspot"],
)]
class MediaHotspotEditorWidget extends MediaHotspotDefaultWidget {

  /**
   * {@inheritdoc}
   */
  public function form(FieldItemListInterface $items, array &$form, FormStateInterface $form_state, $get_delta = NULL): array {
    $elements = parent::form($items, $form, $form_state, $get_delta);

    // One frame around the image and the list, so they read as one field:
    // a click in the image adds a row to the list below it.
    $elements['#type'] = 'fieldset';
    $elements['#title'] = $this->fieldDefinition->getLabel();
    $elements['#attributes']['class'][] = 'media-hotspots-editor';
    $elements['canvas'] = [
      '#type' => 'container',
      '#weight' => -10,
      '#attributes' => [
        'class' => ['media-hotspots-editor__canvas', 'js-media-hotspots-editor'],
        'data-image-url' => $this->getImageUrl($items),
        'data-source-field' => $this->getSourceFieldName($items),
      ],
      'help' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Click the image to add a hotspot. Drag a hotspot to move it, or select it and use the arrow keys.'),
        '#attributes' => ['class' => ['media-hotspots-editor__help', 'form-item__description']],
      ],
      'empty' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Upload an image to start placing hotspots.'),
        '#attributes' => ['class' => ['media-hotspots-editor__empty']],
      ],
    ];
    $elements['#attached']['library'][] = 'media_hotspots/editor';

    // Small remove buttons, like the add button.
    foreach ($elements['widget'] ?? [] as $delta => $element) {
      if (is_int($delta) && isset($element['_actions']['delete'])) {
        $elements['widget'][$delta]['_actions']['delete']['#button_type'] = 'small';
      }
    }

    return $elements;
  }

  /**
   * {@inheritdoc}
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state): array {
    $element = parent::formElement($items, $delta, $element, $form, $form_state);
    // The script opens a hotspot's fields when it is selected.
    $element['#open'] = FALSE;
    $element['#attributes']['class'][] = 'js-media-hotspot-item';
    $element['title']['#attributes']['class'][] = 'js-media-hotspot-title';
    $element['position']['x']['#attributes']['class'][] = 'js-media-hotspot-x';
    $element['position']['y']['#attributes']['class'][] = 'js-media-hotspot-y';
    // The image is where a hotspot is placed. The numbers stay for lining
    // hotspots up exactly and as what the script reads and writes, tucked
    // away below the fields an editor fills in.
    $element['position']['#type'] = 'details';
    $element['position']['#title'] = $this->t('Exact position');
    $element['position']['#open'] = FALSE;
    $element['position']['#weight'] = 100;
    return $element;
  }

  /**
   * Gets the URL of the saved image, or an empty string.
   *
   * For a new media item the script reads the image from the upload widget.
   */
  protected function getImageUrl(FieldItemListInterface $items): string {
    $media = $items->getEntity();
    $source_field = $this->getSourceFieldName($items);
    if (!$media instanceof MediaInterface || $source_field === '' || $media->get($source_field)->isEmpty()) {
      return '';
    }
    $file = $media->get($source_field)->entity;
    return $file instanceof FileInterface ? $file->createFileUrl() : '';
  }

  /**
   * Gets the name of the media type's image field, or an empty string.
   */
  protected function getSourceFieldName(FieldItemListInterface $items): string {
    $media = $items->getEntity();
    if (!$media instanceof MediaInterface || !$media->getSource() instanceof HotspotImage) {
      return '';
    }
    return $media->getSource()->getSourceFieldDefinition($media->bundle->entity)?->getName() ?? '';
  }

}
