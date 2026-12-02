/**
 * @param Drupal
 * @param drupalSettings
 * @param once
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
      // The attributes are what the shared CSS places the pins by.
      this.stage.dataset.mediaHotspotsStage = '';
      this.image = document.createElement('img');
      this.image.alt = '';
      this.image.draggable = false;
      this.stage.append(this.image);
      this.wrapper = document.createElement('div');
      this.wrapper.className = 'media-hotspots media-hotspots-editor__image';
      this.wrapper.append(this.stage);
      canvas.append(this.wrapper);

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
      // The list works as an accordion: opening a hotspot selects it and
      // closes the others. Handled on the summary click, not on "toggle",
      // which also fires for hotspots the server renders open.
      field.addEventListener('click', (event) => {
        const summary = event.target.closest('summary');
        const item = summary?.parentElement;
        if (
          !item?.matches('.js-media-hotspot-item') ||
          summary !== item.querySelector(':scope > summary')
        ) {
          return;
        }
        event.preventDefault();
        if (item.open) {
          this.deselect();
        } else {
          this.select(item, true);
        }
      });
    }

    /**
     * The hotspots in list order.
     */
    items() {
      const table = this.field.querySelector('.field-multiple-table');
      if (!table) {
        return [];
      }
      return [...table.querySelectorAll(':scope > tbody > tr')]
        .map((row) => row.querySelector('.js-media-hotspot-item'))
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
     * @param item
     * @param number
     */
    static label(item, number) {
      const summary = item.querySelector(':scope > summary');
      if (!summary) {
        return;
      }
      const title = HotspotEditor.values(item).title || Drupal.t('New hotspot');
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
          pin.dataset.mediaHotspotsPin = '';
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
      const current = [...this.stage.querySelectorAll('.media-hotspots__pin')];
      if (pins.some((pin, i) => current[i] !== pin)) {
        const focused = document.activeElement;
        this.stage.append(...pins);
        if (pins.includes(focused)) {
          focused.focus({ preventScroll: true });
        }
      }
    }

    /**
     * Makes a pin draggable, selectable and movable with the arrow keys.
     * @param pin
     * @param item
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
        } else {
          this.select(item);
        }
        // Safari does not focus buttons on click. Focus the pin so the
        // arrow keys move it right away, without scrolling back to it.
        pin.focus({ preventScroll: true });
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
     * Opens a hotspot in the list, closes the others and scrolls to it.
     * @param item
     * @param focus
     * @param scroll
     */
    select(item, focus = false, scroll = true) {
      this.items().forEach((other) => {
        if (other !== item) {
          other.open = false;
        }
      });
      item.open = true;
      this.selected = item;
      this.selectedIndex = this.items().indexOf(item);
      if (scroll) {
        item.scrollIntoView({ block: 'start', behavior: 'smooth' });
      }
      if (focus) {
        // Wait for Drupal's Ajax handling, which may move focus itself.
        setTimeout(() =>
          item
            .querySelector('.js-media-hotspot-title')
            ?.focus({ preventScroll: true }),
        );
      }
      this.render();
    }

    /**
     * Closes the selected hotspot.
     */
    deselect() {
      if (this.selected) {
        this.selected.open = false;
      }
      this.selected = null;
      this.selectedIndex = null;
      this.render();
    }

    /**
     * Adds a hotspot where the image was clicked.
     *
     * Uses the empty hotspot at the end of the list when there is one,
     * otherwise asks the form for a new one and places it once it arrives.
     * @param event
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
      // "Add another" and "Remove" rebuild the whole list. Keep the
      // hotspot that was open open in the fresh list.
      if (this.selected && !this.selected.isConnected) {
        const fresh = this.items()[this.selectedIndex];
        this.selected = null;
        if (fresh && !this.pending) {
          this.select(fresh, false, false);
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
          // Give the image field the same width as the editor.
          upload.classList.add('media-hotspots-editor__source');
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
