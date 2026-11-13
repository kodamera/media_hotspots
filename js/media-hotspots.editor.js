/**
 * @file
 * Visual hotspot editor.
 *
 * Draws the image with its pins above the regular hotspot fields and keeps
 * both in sync. The fields stay the source of truth: the script only reads
 * and writes their values, so saving and validation work as without it.
 */

((Drupal, once) => {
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

      this.stage.addEventListener('click', (event) => this.onStageClick(event));
      field.addEventListener('input', (event) => {
        // Keep a hotspot's heading in the list in step with its title.
        if (event.target.matches('.js-media-hotspot-title')) {
          const summary = event.target
            .closest('.js-media-hotspot-item')
            ?.querySelector(':scope > summary');
          if (summary) {
            summary.textContent =
              event.target.value.trim() || Drupal.t('New hotspot');
          }
        }
        this.render();
      });
      field.addEventListener('toggle', () => this.render(), true);
    }

    items() {
      return [...this.field.querySelectorAll('.js-media-hotspot-item')];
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
     * Redraws the image and pins from the current field values.
     */
    render() {
      const url = imageUrl(this.canvas);
      this.canvas.classList.toggle('has-image', url !== '');
      if (url && this.image.getAttribute('src') !== url) {
        this.image.src = url;
      }

      this.stage
        .querySelectorAll('.media-hotspots__pin')
        .forEach((pin) => pin.remove());
      this.items().forEach((item, index) => {
        if (!HotspotEditor.isPlaced(item)) {
          return;
        }
        const { title, x, y } = HotspotEditor.values(item);
        const pin = document.createElement('button');
        pin.type = 'button';
        pin.className = 'media-hotspots__pin';
        pin.classList.toggle('is-selected', item.open);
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
        this.bindPin(pin, item);
        this.stage.append(pin);
      });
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
        const index = this.items().indexOf(item);
        this.stage.querySelectorAll('.media-hotspots__pin')[index]?.focus();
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
     * Opens a hotspot's fields, closes the others and moves focus there.
     */
    select(item, focus = false) {
      this.items().forEach((other) => {
        other.open = other === item;
      });
      item.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      if (focus) {
        // Wait for Drupal's Ajax handling, which may move focus itself.
        setTimeout(() => item.querySelector('.js-media-hotspot-title')?.focus());
      }
      this.render();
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
})(Drupal, once);
