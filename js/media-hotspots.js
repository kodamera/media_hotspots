/**
 * @param Drupal
 * @param once
 * @file
 * Places an open hotspot panel next to its pin.
 *
 * Opening, closing, Escape and click-outside come from the native popover
 * attribute. Without this script a panel still opens, centred on the screen.
 */

((Drupal, once) => {
  const GAP = 8;

  /**
   * Gives every panel an id unique on the page.
   *
   * The same media can be rendered twice on a page from render cache, which
   * repeats its ids. Rename later copies so each pin opens its own panel.
   *
   * @param {HTMLElement} root
   *   The hotspot image wrapper.
   */
  function ensureUniqueIds(root) {
    root.querySelectorAll('[data-media-hotspots-panel]').forEach((panel) => {
      const { id } = panel;
      if (document.querySelectorAll(`#${CSS.escape(id)}`).length < 2) {
        return;
      }
      const newId = `${id}--${Math.random().toString(36).slice(2, 8)}`;
      root
        .querySelectorAll(`[popovertarget="${CSS.escape(id)}"]`)
        .forEach((button) => button.setAttribute('popovertarget', newId));
      // The panel's title, whatever element and id a template gave it.
      const titleId = panel.getAttribute('aria-labelledby');
      const title = titleId && panel.querySelector(`#${CSS.escape(titleId)}`);
      if (title) {
        title.id = `${newId}-title`;
        panel.setAttribute('aria-labelledby', title.id);
      }
      panel.id = newId;
    });
  }

  /**
   * Positions a panel below its pin, or above when there is no room below.
   *
   * @param {HTMLElement} panel
   *   The open panel.
   */
  function place(panel) {
    const pin = document.querySelector(
      `[data-media-hotspots-pin][popovertarget="${CSS.escape(panel.id)}"]`,
    );
    if (!pin) {
      return;
    }
    panel.classList.add('is-positioned');
    const pinBox = pin.getBoundingClientRect();
    const panelBox = panel.getBoundingClientRect();
    const viewportWidth = document.documentElement.clientWidth;
    const viewportHeight = window.innerHeight;

    let left = pinBox.left + pinBox.width / 2 - panelBox.width / 2;
    left = Math.max(GAP, Math.min(left, viewportWidth - panelBox.width - GAP));

    let top = pinBox.bottom + GAP;
    const roomAbove = pinBox.top - GAP - panelBox.height;
    if (top + panelBox.height > viewportHeight - GAP && roomAbove >= GAP) {
      top = roomAbove;
    }
    // Too tall for either side: keep it on screen, over the pin if need be.
    top = Math.min(top, viewportHeight - panelBox.height - GAP);
    top = Math.max(GAP, top);

    panel.style.left = `${left}px`;
    panel.style.top = `${top}px`;
  }

  function placeOpenPanels() {
    document
      .querySelectorAll('[data-media-hotspots-panel].is-positioned')
      .forEach((panel) => {
        if (panel.matches(':popover-open')) {
          place(panel);
        }
      });
  }

  Drupal.behaviors.mediaHotspots = {
    attach(context) {
      once(
        'media-hotspots',
        '[data-media-hotspots="interactive"]',
        context,
      ).forEach((root) => {
        ensureUniqueIds(root);
        root
          .querySelectorAll('[data-media-hotspots-panel]')
          .forEach((panel) => {
            panel.addEventListener('toggle', (event) => {
              if (event.newState === 'open') {
                place(panel);
              }
            });
          });
      });

      if (once('media-hotspots-viewport', 'html').length) {
        window.addEventListener('resize', placeOpenPanels, { passive: true });
        window.addEventListener('scroll', placeOpenPanels, { passive: true });
      }
    },
  };
})(Drupal, once);
