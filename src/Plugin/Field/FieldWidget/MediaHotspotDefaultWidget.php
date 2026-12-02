<?php

declare(strict_types=1);

namespace Drupal\media_hotspots\Plugin\Field\FieldWidget;

use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Plain form widget for hotspots: position, title, text and link per pin.
 *
 * This is the fallback editor. The visual drag-and-drop editor builds on the
 * same values.
 */
#[FieldWidget(
  id: "media_hotspot_default",
  label: new TranslatableMarkup("Hotspot fields"),
  field_types: ["media_hotspot"],
)]
class MediaHotspotDefaultWidget extends WidgetBase {

  /**
   * {@inheritdoc}
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state): array {
    /** @var \Drupal\media_hotspots\Plugin\Field\FieldType\MediaHotspotItem $item */
    $item = $items[$delta];

    // Replace the generic "Hotspots (value 1)" title of multi-value fields.
    $element['#type'] = 'details';
    $element['#open'] = $item->isEmpty();
    $element['#title'] = $item->title ?: $this->t('New hotspot');
    $element['#title_display'] = 'before';

    // A hidden field and not a value, so it stays with what is typed in its
    // row when rows are dragged and the form is rebuilt.
    $element['id'] = [
      '#type' => 'hidden',
      '#default_value' => $item->id,
    ];
    $element['title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Title'),
      '#description' => $this->t('Required. Screen readers announce the pin by this title.'),
      '#default_value' => $item->title,
      '#maxlength' => 255,
    ];
    $element['position'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['container-inline']],
    ];
    foreach (['x' => $this->t('From left (%)'), 'y' => $this->t('From top (%)')] as $axis => $label) {
      $element['position'][$axis] = [
        '#type' => 'number',
        '#title' => $label,
        '#default_value' => $item->{$axis} ?? 50,
        '#min' => 0,
        '#max' => 100,
        '#step' => 0.01,
        '#size' => 6,
      ];
    }
    $element['body'] = [
      '#type' => 'text_format',
      '#title' => $this->t('Text'),
      '#default_value' => $item->body,
      '#format' => $item->format,
      '#rows' => 4,
    ];
    $element['url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Link'),
      '#description' => $this->t('Optional. An internal path like /node/1, or a full URL starting with https://.'),
      '#default_value' => $item->url,
      '#maxlength' => 2048,
    ];
    $element['link_title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Link text'),
      '#description' => $this->t('Optional. "Read more" is used when empty.'),
      '#default_value' => $item->link_title,
      '#maxlength' => 255,
    ];
    $variants = $this->getFieldSetting('variants');
    if ($variants) {
      // A value no longer among the variants is kept until the editor
      // changes it.
      if ($item->variant && !isset($variants[$item->variant])) {
        $variants[$item->variant] = $item->variant;
      }
      $element['variant'] = [
        '#type' => 'select',
        '#title' => $this->t('Variant'),
        '#options' => $variants,
        '#empty_option' => $this->t('- Standard -'),
        '#default_value' => $item->variant,
      ];
    }

    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function massageFormValues(array $values, array $form, FormStateInterface $form_state): array {
    foreach ($values as &$value) {
      $title = trim((string) ($value['title'] ?? ''));
      $body = $value['body'] ?? [];
      $value = [
        'id' => ($value['id'] ?? '') !== '' ? (string) $value['id'] : NULL,
        'title' => $title,
        'x' => $title === '' ? NULL : (float) ($value['position']['x'] ?? 0),
        'y' => $title === '' ? NULL : (float) ($value['position']['y'] ?? 0),
        'body' => $body['value'] ?? '',
        'format' => $body['format'] ?? NULL,
        'url' => trim((string) ($value['url'] ?? '')),
        'link_title' => trim((string) ($value['link_title'] ?? '')),
        'variant' => (string) ($value['variant'] ?? ''),
        '_weight' => $value['_weight'] ?? 0,
      ];
    }
    return $values;
  }

}
