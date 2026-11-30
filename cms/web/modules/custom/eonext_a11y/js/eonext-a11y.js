/**
 * @file
 * Patron font size and contrast toggles.
 */
(function eonextA11y(Drupal, once, drupalSettings) {
  const DEFAULT_SETTINGS = {
    storageKey: 'eonext_a11y',
    persist: true,
    classLargeText: 'eonext-a11y-large-text',
    classHighContrast: 'eonext-a11y-high-contrast',
  };

  /**
   * @return {object}
   *   Module settings from drupalSettings.
   */
  function getSettings() {
    if (drupalSettings.eonextA11y) {
      return { ...DEFAULT_SETTINGS, ...drupalSettings.eonextA11y };
    }
    return DEFAULT_SETTINGS;
  }

  /**
   * @param {object} settings
   *   Module settings.
   *
   * @return {{largeText: boolean, highContrast: boolean}}
   *   Stored state.
   */
  function readState(settings) {
    if (!settings.persist) {
      return { largeText: false, highContrast: false };
    }
    try {
      const raw = localStorage.getItem(settings.storageKey);
      if (!raw) {
        return { largeText: false, highContrast: false };
      }
      const parsed = JSON.parse(raw);
      return {
        largeText: Boolean(parsed.largeText),
        highContrast: Boolean(parsed.highContrast),
      };
    } catch (e) {
      return { largeText: false, highContrast: false };
    }
  }

  /**
   * @param {object} settings
   *   Module settings.
   * @param {{largeText: boolean, highContrast: boolean}} state
   *   Patron choices.
   */
  function writeState(settings, state) {
    if (!settings.persist) {
      return;
    }
    try {
      localStorage.setItem(settings.storageKey, JSON.stringify(state));
    } catch (e) {
      // Ignore quota / private mode errors.
    }
  }

  /**
   * @param {object} settings
   *   Module settings.
   * @param {{largeText: boolean, highContrast: boolean}} state
   *   Patron choices.
   */
  function applyState(settings, state) {
    const root = document.documentElement;
    root.classList.toggle(settings.classLargeText, state.largeText);
    root.classList.toggle(settings.classHighContrast, state.highContrast);
  }

  /**
   * @param {HTMLButtonElement} button
   *   Toggle button.
   * @param {boolean} active
   *   Whether the mode is on.
   */
  function syncButton(button, active) {
    button.setAttribute('aria-pressed', active ? 'true' : 'false');
    button.classList.toggle('is-active', active);
  }

  Drupal.behaviors.eonextA11y = {
    attach(context) {
      const settings = getSettings();
      let state = readState(settings);

      // Sync classes if persistence is off but user navigated with class set.
      if (!settings.persist) {
        const root = document.documentElement;
        state = {
          largeText: root.classList.contains(settings.classLargeText),
          highContrast: root.classList.contains(settings.classHighContrast),
        };
      } else {
        applyState(settings, state);
      }

      once('eonext-a11y-controls', '.eonext-a11y-controls', context).forEach(
        (container) => {
          const textButton = container.querySelector(
            '[data-eonext-a11y-toggle="large-text"]',
          );
          const contrastButton = container.querySelector(
            '[data-eonext-a11y-toggle="high-contrast"]',
          );

          if (textButton) {
            syncButton(textButton, state.largeText);
          }
          if (contrastButton) {
            syncButton(contrastButton, state.highContrast);
          }

          if (textButton) {
            textButton.addEventListener('click', () => {
              state.largeText = !state.largeText;
              applyState(settings, state);
              writeState(settings, state);
              syncButton(textButton, state.largeText);
            });
          }

          if (contrastButton) {
            contrastButton.addEventListener('click', () => {
              state.highContrast = !state.highContrast;
              applyState(settings, state);
              writeState(settings, state);
              syncButton(contrastButton, state.highContrast);
            });
          }
        },
      );
    },
  };
})(Drupal, once, drupalSettings);
