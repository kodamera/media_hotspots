/**
 * @file
 * Visual hotspot editor.
 *
 * Draws the image with its pins above the regular hotspot fields and keeps
 * both in sync. The fields stay the source of truth: the script only reads
 * and writes their values, so saving and validation work as without it.
 */

((Drupal, drupalSettings, once) => {
  const STEP = 0.5;
  const BIG_STEP = 5;
  const DRAG_THRESHOLD = 3;

  const round = (value) => Math.round(value * 100) / 100;
  const clamp = (value) => Math.min(100, Math.max(0, value));

  /**
   * Finds the image to draw: the one in the upload widget, or the saved one.
   *
   * The upload widget links to the original file, also right after an upload
   * before the media is saved. Its preview is a small image style derivative,
   * possibly in another format, so it is not used.
   *
   * @param {HTMLElement} canvas
   *   The editor canvas.
   *
   * @return {string}
   *   The image URL, or an empty string.
   */
  function imageUrl(canvas) {
    const field = canvas.dataset.sourceField;
    const upload =
      field &&
      canvas
        .closest('form')
        ?.querySelector(
          `[data-drupal-selector="edit-${field.replace(/_/g, '-')}-wrapper"]`,
        );
    if (upload) {
      // No file link means the image was removed.
      return upload.querySelector('.file a[href]')?.href || '';
    }
    return canvas.dataset.imageUrl || '';
  }

  /**
   * An editor for one hotspot field.
   */
  class HotspotEditor {
    constructor(field, canvas) {
      this.field = field;
      this.canvas = canvas;
      this.pending = null;

      this.stage = document.createElement('div');
      this.stage.className = 'media-hotspots__stage';
      this.image = document.createElement('img');
      this.image.alt = '';
      this.image.draggable = false;
      this.stage.append(this.image);
      this.wrapper = document.createElement('div');
      this.wrapper.className = 'media-hotspots media-hotspots-editor__image';
      this.wrapper.append(this.stage);
      canvas.append(this.wrapper);

      // The selected hotspot's fields are moved here, right below the image,
      // and a placeholder keeps their place in the list.
      this.slot = document.createElement('div');
      this.slot.className = 'media-hotspots-editor__selected';
      canvas.append(this.slot);
      this.selected = null;
      this.selectedIndex = null;

      this.stage.addEventListener('click', (event) => this.onStageClick(event));
      field.addEventListener('input', () => this.render());
      // Dragging a row in the list changes the order, and so the numbers.
      new MutationObserver((mutations) => {
        if (mutations.some((mutation) => mutation.target.matches?.('tbody'))) {
          this.render();
        }
      }).observe(field, { childList: true, subtree: true });
      // Opening a hotspot in the list selects it. Handled on the summary
      // click, not on "toggle", which also fires for hotspots the server
      // renders open.
      field.addEventListener('click', (event) => {
        const summary = event.target.closest('summary');
        const item = summary?.parentElement;
        if (!item?.matches('.js-media-hotspot-item') || summary !== item.querySelector(':scope > summary')) {
          return;
        }
        event.preventDefault();
        if (item === this.selected) {
          this.deselect();
        }
        else {
          this.select(item, true);
        }
      });
    }

    /**
     * The hotspots in list order, including the one moved below the image.
     */
    items() {
      const table = this.field.querySelector('.field-multiple-table');
      if (!table) {
        return [];
      }
      return [...table.querySelectorAll(':scope > tbody > tr')]
        .map(
          (row) =>
            row.querySelector('.js-media-hotspot-item') ||
            row.querySelector('.media-hotspots-editor__placeholder')
              ?.mediaHotspotItem,
        )
        .filter(Boolean);
    }

    static values(item) {
      return {
        title: item.querySelector('.js-media-hotspot-title')?.value.trim(),
        x: parseFloat(item.querySelector('.js-media-hotspot-x')?.value),
        y: parseFloat(item.querySelector('.js-media-hotspot-y')?.value),
      };
    }

    static isPlaced(item) {
      return (
        item.dataset.placed === 'true' ||
        HotspotEditor.values(item).title !== ''
      );
    }

    /**
     * Sets a hotspot's heading in the list: its pin number and title.
     */
    static label(item, number) {
      const summary = item.querySelector(':scope > summary');
      if (!summary) {
        return;
      }
      const title =
        HotspotEditor.values(item).title || Drupal.t('New hotspot');
      const badge = summary.querySelector('.media-hotspots-editor__number');
      if (
        summary.lastChild?.nodeValue === title &&
        (badge?.textContent ?? null) === (number ? String(number) : null)
      ) {
        return;
      }
      const children = [document.createTextNode(title)];
      if (number) {
        const numberBadge = document.createElement('span');
        numberBadge.className = 'media-hotspots-editor__number';
        numberBadge.textContent = number;
        children.unshift(numberBadge);
      }
      summary.replaceChildren(...children);
    }

    /**
     * Redraws the image and pins from the current field values.
     */
    render() {
      const url = imageUrl(this.canvas);
      this.canvas.classList.toggle('has-image', url !== '');
      if (url && this.image.getAttribute('src') !== url) {
        this.image.src = url;
      }

      // Pins are reused, not recreated, so a focused pin keeps focus and the
      // arrow keys keep working after a click or a move.
      const pins = [];
      this.items().forEach((item, index) => {
        const placed = HotspotEditor.isPlaced(item);
        HotspotEditor.label(item, placed ? index + 1 : null);
        if (!placed) {
          return;
        }
        const { title, x, y } = HotspotEditor.values(item);
        let pin = item.mediaHotspotPin;
        if (!pin) {
          pin = document.createElement('button');
          pin.type = 'button';
          pin.className = 'media-hotspots__pin';
          this.bindPin(pin, item);
          item.mediaHotspotPin = pin;
        }
        pins.push(pin);
        pin.classList.toggle('is-selected', item === this.selected);
        pin.style.setProperty('--media-hotspots-x', `${clamp(x || 0)}%`);
        pin.style.setProperty('--media-hotspots-y', `${clamp(y || 0)}%`);
        pin.textContent = index + 1;
        pin.setAttribute(
          'aria-label',
          Drupal.t('Hotspot @number: @title', {
            '@number': index + 1,
            '@title': title || Drupal.t('untitled'),
          }),
        );
      });
      this.stage
        .querySelectorAll('.media-hotspots__pin')
        .forEach((pin) => pins.includes(pin) || pin.remove());
      // Keep the tab order in list order. Only moves pins when the order
      // changed, since moving the focused pin would drop its focus.
      const current = [
        ...this.stage.querySelectorAll('.media-hotspots__pin'),
      ];
      if (pins.some((pin, i) => current[i] !== pin)) {
        const focused = document.activeElement;
        this.stage.append(...pins);
        if (pins.includes(focused)) {
          focused.focus();
        }
      }

      if (this.selected?.mediaHotspotPlaceholder) {
        const index = this.items().indexOf(this.selected) + 1;
        this.selected.mediaHotspotPlaceholder.textContent = Drupal.t(
          '@number. @title, edited below the image',
          {
            '@number': index,
            '@title':
              HotspotEditor.values(this.selected).title ||
              Drupal.t('New hotspot'),
          },
        );
      }
    }

    /**
     * Makes a pin draggable, selectable and movable with the arrow keys.
     */
    bindPin(pin, item) {
      let start = null;

      pin.addEventListener('pointerdown', (event) => {
        start = { x: event.clientX, y: event.clientY, moved: false };
        pin.setPointerCapture(event.pointerId);
      });
      pin.addEventListener('pointermove', (event) => {
        if (!start) {
          return;
        }
        const distance = Math.hypot(
          event.clientX - start.x,
          event.clientY - start.y,
        );
        if (!start.moved && distance < DRAG_THRESHOLD) {
          return;
        }
        start.moved = true;
        pin.classList.add('is-dragging');
        const box = this.image.getBoundingClientRect();
        const x = clamp(((event.clientX - box.left) / box.width) * 100);
        const y = clamp(((event.clientY - box.top) / box.height) * 100);
        pin.style.setProperty('--media-hotspots-x', `${x}%`);
        pin.style.setProperty('--media-hotspots-y', `${y}%`);
        this.setPosition(item, x, y, false);
      });
      pin.addEventListener('pointerup', () => {
        const moved = start?.moved;
        start = null;
        pin.classList.remove('is-dragging');
        if (moved) {
          this.render();
        }
        else {
          this.select(item);
        }
        // Safari does not focus buttons on click. Focus the pin so the
        // arrow keys move it right away.
        pin.focus();
      });
      pin.addEventListener('click', (event) => event.stopPropagation());
      pin.addEventListener('keydown', (event) => {
        const keys = {
          ArrowLeft: [-1, 0],
          ArrowRight: [1, 0],
          ArrowUp: [0, -1],
          ArrowDown: [0, 1],
        };
        if (event.key === 'Enter' || event.key === ' ') {
          event.preventDefault();
          this.select(item);
          return;
        }
        if (!keys[event.key]) {
          return;
        }
        event.preventDefault();
        const step = event.shiftKey ? BIG_STEP : STEP;
        const { x, y } = HotspotEditor.values(item);
        const [dx, dy] = keys[event.key];
        this.setPosition(item, x + dx * step, y + dy * step);
      });
    }

    setPosition(item, x, y, redraw = true) {
      item.querySelector('.js-media-hotspot-x').value = round(clamp(x));
      item.querySelector('.js-media-hotspot-y').value = round(clamp(y));
      if (redraw) {
        this.render();
      }
    }

    /**
     * Shows a hotspot's fields right below the image.
     */
    select(item, focus = false) {
      if (this.selected && this.selected !== item) {
        this.deselect(false);
      }
      if (this.selected !== item) {
        const placeholder = document.createElement('button');
        placeholder.type = 'button';
        placeholder.className = 'media-hotspots-editor__placeholder';
        placeholder.mediaHotspotItem = item;
        placeholder.addEventListener('click', () => this.select(item, true));
        item.mediaHotspotPlaceholder = placeholder;
        item.replaceWith(placeholder);
        this.slot.append(item);
        this.selected = item;
      }
      item.open = true;
      this.selectedIndex = this.items().indexOf(item);
      item.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      if (focus) {
        // Wait for Drupal's Ajax handling, which may move focus itself.
        setTimeout(() => item.querySelector('.js-media-hotspot-title')?.focus());
      }
      this.render();
    }

    /**
     * Puts the selected hotspot's fields back in the list.
     */
    deselect(redraw = true) {
      const item = this.selected;
      if (!item) {
        return;
      }
      this.selected = null;
      this.selectedIndex = null;
      item.mediaHotspotPlaceholder?.replaceWith(item);
      item.mediaHotspotPlaceholder = null;
      item.open = false;
      if (redraw) {
        this.render();
      }
    }

    /**
     * Adds a hotspot where the image was clicked.
     *
     * Uses the empty hotspot at the end of the list when there is one,
     * otherwise asks the form for a new one and places it once it arrives.
     */
    onStageClick(event) {
      const box = this.image.getBoundingClientRect();
      const position = {
        x: ((event.clientX - box.left) / box.width) * 100,
        y: ((event.clientY - box.top) / box.height) * 100,
      };
      const empty = this.items().find((item) => !HotspotEditor.isPlaced(item));
      if (empty) {
        this.place(empty, position);
        return;
      }
      const addMore = this.field.querySelector('.field-add-more-submit');
      if (addMore) {
        this.pending = position;
        addMore.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
      }
    }

    place(item, position) {
      item.dataset.placed = 'true';
      this.setPosition(item, position.x, position.y, false);
      this.select(item, true);
    }

    /**
     * Places a hotspot that was requested before the form added it.
     */
    afterRebuild() {
      // "Add another" and "Remove" rebuild the whole list, including a fresh
      // copy of the selected hotspot. Drop the old copy below the image and
      // select the fresh one.
      const placeholder = this.selected?.mediaHotspotPlaceholder;
      if (this.selected && !placeholder?.isConnected) {
        const index = this.selectedIndex;
        const stale = this.selected;
        this.selected = null;
        Drupal.detachBehaviors(stale, drupalSettings, 'unload');
        stale.remove();
        const fresh = this.items()[index];
        if (fresh && !this.pending) {
          this.select(fresh);
        }
      }
      if (this.pending) {
        const empty = this.items().find(
          (item) => !HotspotEditor.isPlaced(item),
        );
        if (empty) {
          this.place(empty, this.pending);
        }
        this.pending = null;
      }
      this.render();
    }
  }

  Drupal.behaviors.mediaHotspotsEditor = {
    attach(context) {
      once(
        'media-hotspots-editor',
        '.js-media-hotspots-editor',
        context,
      ).forEach((canvas) => {
        const field = canvas.closest('.media-hotspots-editor');
        field.mediaHotspotsEditor = new HotspotEditor(field, canvas);
        const form = canvas.closest('form');
        // The image upload widget is replaced by Ajax after an upload or
        // removal. Watch only that widget: watching the whole form would
        // also see the pins being redrawn.
        const source = canvas.dataset.sourceField;
        const upload =
          source &&
          form?.querySelector(
            `[data-drupal-selector="edit-${source.replace(/_/g, '-')}-wrapper"]`,
          );
        if (upload) {
          new MutationObserver(() =>
            field.mediaHotspotsEditor.render(),
          ).observe(upload, { childList: true, subtree: true });
        }
      });

      // Called again after the list was rebuilt by "Add another" or "Remove".
      document
        .querySelectorAll('.media-hotspots-editor')
        .forEach((field) => field.mediaHotspotsEditor?.afterRebuild());
    },
  };
})(Drupal, drupalSettings, once);
