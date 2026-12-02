/**
 * @param Drupal
 * @param once
 * @file
 * Zoom, pan and full screen for an image with hotspots.
 *
 * Zooming scales and moves the stage, which holds both the image and the
 * pins, so the pins follow the image without any maths per pin.
 *
 * - The zoom buttons zoom around the centre of the image.
 * - A double click zooms in on that spot, or back out.
 * - Ctrl + wheel, which is also how a trackpad pinch arrives, zooms around
 *   the pointer. A plain wheel still scrolls the page.
 * - Once zoomed, a drag moves the image and a two-finger pinch zooms it.
 * - Once zoomed, the arrow keys move the image too, and a pin reached with
 *   Tab is moved into view.
 * - Escape, and entering or leaving full screen, go back to normal size.
 */

((Drupal, once) => {
  const MIN_SCALE = 1;
  const MAX_SCALE = 4;
  const BUTTON_STEP = 1;
  // Pixels a pointer must move before it counts as a drag and not a click.
  const DRAG_THRESHOLD = 3;
  // Share of the visible image an arrow key moves a zoomed image.
  const KEY_STEP = 0.15;
  // Pixels kept between a focused pin and the edge of the visible image.
  const FOCUS_MARGIN = 32;

  const clamp = (value, min, max) => Math.max(min, Math.min(max, value));

  /**
   * Adds zooming and panning to one hotspot image.
   *
   * @param {HTMLElement} root
   *   The hotspot image wrapper.
   *
   * @return {Function}
   *   Resets the image to normal size.
   */
  function initZoom(root) {
    const stage = root.querySelector('[data-media-hotspots-stage]');
    const zoomIn = root.querySelector('[data-media-hotspots-zoom="in"]');
    const zoomOut = root.querySelector('[data-media-hotspots-zoom="out"]');
    let scale = MIN_SCALE;
    let x = 0;
    let y = 0;

    /**
     * Swaps in the larger image, the first time the image is zoomed.
     *
     * It is loaded off screen first, so the image never goes blank.
     */
    function loadZoomImage() {
      const src = root.dataset.mediaHotspotsZoomSrc;
      const image = stage.querySelector('img');
      if (!src || !image || root.mediaHotspotsZoomImage) {
        return;
      }
      root.mediaHotspotsZoomImage = new Image();
      root.mediaHotspotsZoomImage.addEventListener('load', () => {
        // Sources of a responsive image would otherwise keep winning.
        image
          .closest('picture')
          ?.querySelectorAll('source')
          .forEach((source) => source.remove());
        image.removeAttribute('srcset');
        image.removeAttribute('sizes');
        image.src = src;
      });
      root.mediaHotspotsZoomImage.src = src;
    }

    function closePanels() {
      root
        .querySelectorAll('[data-media-hotspots-panel]:popover-open')
        .forEach((panel) => panel.hidePopover());
    }

    function apply() {
      // Keep the image covering the viewport.
      const maxX = (stage.offsetWidth * (scale - 1)) / 2;
      const maxY = (stage.offsetHeight * (scale - 1)) / 2;
      x = clamp(x, -maxX, maxX);
      y = clamp(y, -maxY, maxY);

      stage.style.transform =
        scale === MIN_SCALE ? '' : `translate(${x}px, ${y}px) scale(${scale})`;
      stage.style.setProperty('--media-hotspots-counter-scale', 1 / scale);
      root.classList.toggle('is-zoomed', scale > MIN_SCALE);
      if (scale > MIN_SCALE) {
        loadZoomImage();
      }
      // A disabled button drops keyboard focus, so hand it to the other one.
      const active = document.activeElement;
      zoomIn.disabled = scale >= MAX_SCALE;
      zoomOut.disabled = scale <= MIN_SCALE;
      if (active === zoomIn && zoomIn.disabled) {
        zoomOut.focus();
      } else if (active === zoomOut && zoomOut.disabled) {
        zoomIn.focus();
      }
      // An open panel would be left behind when its pin moves.
      closePanels();
    }

    /**
     * Zooms while keeping the given point of the screen where it is.
     *
     * @param {number} clientX
     *   Horizontal position in the viewport.
     * @param {number} clientY
     *   Vertical position in the viewport.
     * @param {number} newScale
     *   The scale to zoom to.
     */
    function zoomAt(clientX, clientY, newScale) {
      newScale = clamp(newScale, MIN_SCALE, MAX_SCALE);
      if (newScale === scale) {
        return;
      }
      const box = stage.getBoundingClientRect();
      const dx = clientX - (box.left + box.width / 2);
      const dy = clientY - (box.top + box.height / 2);
      const ratio = newScale / scale;
      x = dx * (1 - ratio) + x * ratio;
      y = dy * (1 - ratio) + y * ratio;
      scale = newScale;
      apply();
    }

    function zoomAtCentre(newScale) {
      const box = stage.getBoundingClientRect();
      zoomAt(box.left + box.width / 2, box.top + box.height / 2, newScale);
    }

    function reset() {
      if (scale === MIN_SCALE) {
        return;
      }
      scale = MIN_SCALE;
      x = 0;
      y = 0;
      apply();
    }

    zoomIn.addEventListener('click', () => zoomAtCentre(scale + BUTTON_STEP));
    zoomOut.addEventListener('click', () => zoomAtCentre(scale - BUTTON_STEP));

    stage.addEventListener('dblclick', (event) => {
      // A double click on a pin is two clicks on the pin.
      if (event.target.closest('[data-media-hotspots-pin]')) {
        return;
      }
      event.preventDefault();
      zoomAt(
        event.clientX,
        event.clientY,
        scale > MIN_SCALE ? MIN_SCALE : MAX_SCALE,
      );
    });

    root.addEventListener(
      'wheel',
      (event) => {
        if (!event.ctrlKey) {
          return;
        }
        event.preventDefault();
        zoomAt(event.clientX, event.clientY, scale - event.deltaY * 0.01);
      },
      { passive: false },
    );

    const pointers = new Map();
    let pinch = null;
    let drag = null;
    let dragging = false;
    let justDragged = false;

    const distance = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);

    stage.addEventListener('pointerdown', (event) => {
      pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
      if (pointers.size === 2) {
        const [a, b] = [...pointers.values()];
        pinch = { distance: distance(a, b), scale };
        drag = null;
        dragging = false;
      } else if (pointers.size === 1 && scale > MIN_SCALE) {
        // The pointer is captured only once this turns out to be a drag.
        // Capturing now would send the click to the stage, and a click on a
        // pin would never reach the pin.
        drag = {
          x: event.clientX,
          y: event.clientY,
          startX: x,
          startY: y,
          pointerId: event.pointerId,
        };
        dragging = false;
      }
    });

    stage.addEventListener('pointermove', (event) => {
      if (!pointers.has(event.pointerId)) {
        return;
      }
      pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });

      if (pinch && pointers.size === 2) {
        const [a, b] = [...pointers.values()];
        stage.classList.add('is-panning');
        zoomAt(
          (a.x + b.x) / 2,
          (a.y + b.y) / 2,
          pinch.scale * (distance(a, b) / pinch.distance),
        );
        return;
      }
      if (!drag) {
        return;
      }
      const dx = event.clientX - drag.x;
      const dy = event.clientY - drag.y;
      if (!dragging && Math.hypot(dx, dy) > DRAG_THRESHOLD) {
        dragging = true;
        stage.classList.add('is-panning');
        stage.setPointerCapture(drag.pointerId);
      }
      if (dragging) {
        x = drag.startX + dx;
        y = drag.startY + dy;
        apply();
      }
    });

    function endPointer(event) {
      pointers.delete(event.pointerId);
      if (pointers.size < 2) {
        pinch = null;
        stage.classList.remove('is-panning');
      }
      if (dragging) {
        justDragged = true;
        // The click that ends a drag arrives right after. If none comes, do
        // not swallow a later, real click.
        setTimeout(() => {
          justDragged = false;
        }, 0);
      }
      drag = null;
      dragging = false;
    }
    stage.addEventListener('pointerup', endPointer);
    stage.addEventListener('pointercancel', endPointer);

    // Firefox starts dragging the image itself out of the page, which cancels
    // the pointer. The CSS that stops this elsewhere does not exist there.
    stage.addEventListener('dragstart', (event) => event.preventDefault());

    // The click that ends a drag must not also open a pin.
    stage.addEventListener(
      'click',
      (event) => {
        if (justDragged) {
          event.preventDefault();
          event.stopPropagation();
          justDragged = false;
        }
      },
      true,
    );

    // Everything a drag does can be done from the keyboard: with focus on a
    // button or pin of a zoomed image, the arrow keys move it.
    root.addEventListener('keydown', (event) => {
      const directions = {
        ArrowLeft: [1, 0],
        ArrowRight: [-1, 0],
        ArrowUp: [0, 1],
        ArrowDown: [0, -1],
      };
      const direction = directions[event.key];
      if (
        !direction ||
        scale === MIN_SCALE ||
        event.target.closest('[data-media-hotspots-panel]')
      ) {
        return;
      }
      event.preventDefault();
      const viewport = root.querySelector('[data-media-hotspots-viewport]');
      x += direction[0] * viewport.offsetWidth * KEY_STEP;
      y += direction[1] * viewport.offsetHeight * KEY_STEP;
      apply();
    });

    // A pin reached with Tab may be outside the visible part of a zoomed
    // image. Move the image so the pin can be seen. Not for a pin focused by
    // a click, which is visible already and must not move under the pointer.
    stage.addEventListener('focusin', (event) => {
      const pin = event.target.closest('[data-media-hotspots-pin]');
      if (!pin || scale === MIN_SCALE || !pin.matches(':focus-visible')) {
        return;
      }
      const visible = root
        .querySelector('[data-media-hotspots-viewport]')
        .getBoundingClientRect();
      const box = pin.getBoundingClientRect();
      const centerX = box.left + box.width / 2;
      const centerY = box.top + box.height / 2;
      const dx =
        Math.max(0, visible.left + FOCUS_MARGIN - centerX) -
        Math.max(0, centerX - (visible.right - FOCUS_MARGIN));
      const dy =
        Math.max(0, visible.top + FOCUS_MARGIN - centerY) -
        Math.max(0, centerY - (visible.bottom - FOCUS_MARGIN));
      if (dx || dy) {
        x += dx;
        y += dy;
        apply();
      }
    });

    // On the document, since focus is rarely inside the image after a drag.
    document.addEventListener('keydown', (event) => {
      // With a panel open, Escape closes that and leaves the zoom alone.
      if (
        event.key === 'Escape' &&
        !root.querySelector('[data-media-hotspots-panel]:popover-open')
      ) {
        reset();
      }
    });

    return reset;
  }

  /**
   * Adds the full screen button to one hotspot image.
   *
   * @param {HTMLElement} root
   *   The hotspot image wrapper.
   * @param {Function} reset
   *   Resets the zoom.
   */
  function initFullscreen(root, reset) {
    const button = root.querySelector('[data-media-hotspots-fullscreen]');
    // iPhones cannot show an element full screen.
    if (!document.fullscreenEnabled || !root.requestFullscreen) {
      button.hidden = true;
      return;
    }
    // The button's text, for screen readers. A template may leave it out.
    const label = button.querySelector('span');

    button.addEventListener('click', () => {
      if (document.fullscreenElement === root) {
        document.exitFullscreen();
      } else {
        root.requestFullscreen().catch(() => {});
      }
    });

    root.addEventListener('fullscreenchange', () => {
      const active = document.fullscreenElement === root;
      button.setAttribute('aria-pressed', active ? 'true' : 'false');
      if (label) {
        label.textContent = active
          ? Drupal.t('Exit full screen')
          : Drupal.t('Full screen');
      }
      // The image changes size, so a zoom would no longer line up.
      reset();
    });
  }

  Drupal.behaviors.mediaHotspotsControls = {
    attach(context) {
      once(
        'media-hotspots-controls',
        '[data-media-hotspots]:has(> [data-media-hotspots-controls])',
        context,
      ).forEach((root) => {
        let reset = () => {};
        if (root.querySelector('[data-media-hotspots-zoom]')) {
          reset = initZoom(root);
        }
        if (root.querySelector('[data-media-hotspots-fullscreen]')) {
          initFullscreen(root, reset);
        }
        root.querySelector('[data-media-hotspots-controls]').hidden = false;
      });
    },
  };
})(Drupal, once);
