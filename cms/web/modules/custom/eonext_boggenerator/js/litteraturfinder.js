(function (Drupal, drupalSettings, once) {
  'use strict';

  const COVER_COLORS = [
    '#3d4f73', '#c45c26', '#2a6f6f', '#8b3a3a', '#5c4d7a', '#6b7c3b', '#1f4d3a', '#7a4b2a',
  ];

  function escapeHtml(value) {
    return String(value)
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#039;');
  }

  function pickColor(id) {
    let hash = 0;
    for (let i = 0; i < id.length; i += 1) {
      hash = (hash + id.charCodeAt(i) * (i + 1)) % COVER_COLORS.length;
    }
    return COVER_COLORS[hash];
  }

  function renderBooks(container, works, tagsLabel) {
    if (!container) {
      return;
    }
    if (!works.length) {
      container.innerHTML = '<p class="lf__empty">Ingen bøger matcher din profil endnu. Prøv at justere filtrene.</p>';
      return;
    }

    container.innerHTML = works
      .map((work, index) => {
        const title = work.title || work.titles?.[0] || '';
        const author = (work.creators || []).join(', ');
        const cover = work.cover || '';
        const hasImage = Boolean(cover && !cover.includes('default-forsider.dbc.dk'));
        const color = pickColor(work.id || String(index));
        const tags = tagsLabel || (work.types || []).slice(0, 3).join(' · ');

        return `
          <a class="lf__book" href="/work/${escapeHtml(work.id)}" target="_blank" rel="noreferrer">
            <div class="lf__book-cover ${hasImage ? 'has-image' : ''}" style="--lf-cover-bg:${color}">
              ${hasImage ? `<img src="${escapeHtml(cover)}" alt="" loading="lazy">` : ''}
              <div class="lf__book-cover-text">
                <div class="lf__book-cover-title">${escapeHtml(title)}</div>
                <div class="lf__book-cover-author">${escapeHtml(author)}</div>
              </div>
            </div>
            <div class="lf__book-meta">
              <strong>${escapeHtml(title)}</strong>
              <span>${escapeHtml(author)}</span>
              <div class="lf__book-tags">${escapeHtml(tags)}</div>
            </div>
          </a>`;
      })
      .join('');
  }

  function collectPayload(root) {
    const chip =
      root.querySelector('[data-lf-chip].lf__chip--active') ||
      root.querySelector('[data-lf-chip].is-active') ||
      root.querySelector('[data-lf-chip][aria-pressed="true"]');
    const sliders = {};
    root.querySelectorAll('[data-lf-slider]').forEach((input) => {
      sliders[input.getAttribute('data-lf-slider')] = Number(input.value);
    });

    const materials = [];
    root.querySelectorAll('[data-lf-material]:checked').forEach((input) => {
      materials.push(input.value);
    });

    return {
      chip: chip ? chip.getAttribute('data-chip-value') : 'til-dig',
      sliders,
      materials,
      onlyOnShelf: Boolean(root.querySelector('[data-lf-only-home]')?.checked),
      limit: 24,
    };
  }

  async function runSearch(root, options = {}) {
    const settings = drupalSettings.eonextBoggenerator;
    if (!settings?.searchUrl) {
      return;
    }

    const payload = { ...collectPayload(root), ...options };
    const results =
      root.querySelector('[data-lf-results]') || root.querySelector('.lf__books-track');

    if (results) {
      results.setAttribute('aria-busy', 'true');
    }

    try {
      const response = await fetch(settings.searchUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
        },
        body: JSON.stringify(payload),
      });

      if (!response.ok) {
        throw new Error(`Search failed (${response.status})`);
      }

      const data = await response.json();
      if (data.surpriseProfile) {
        applySurpriseProfile(root, data.surpriseProfile);
      }
      const tagsFromSliders = Object.values(payload.sliders || {})
        .filter((v) => v <= 33 || v >= 67)
        .length
        ? ''
        : '';
      renderBooks(results, data.works || [], tagsFromSliders);
    } catch (error) {
      if (results) {
        results.innerHTML = '<p class="lf__empty">Kunne ikke hente bøger lige nu.</p>';
      }
      // eslint-disable-next-line no-console
      console.error(error);
    } finally {
      if (results) {
        results.removeAttribute('aria-busy');
      }
    }
  }

  function resetProfile(root) {
    root.querySelectorAll('[data-lf-slider]').forEach((input) => {
      const initial = input.getAttribute('data-lf-default');
      input.value = initial !== null ? initial : input.defaultValue;
      paintRangeTrack(input);
    });
    root.querySelectorAll('[data-lf-material]').forEach((input) => {
      input.checked = true;
    });
    const onlyHome = root.querySelector('[data-lf-only-home]');
    if (onlyHome) {
      onlyHome.checked = false;
    }
    root.querySelectorAll('[data-lf-chip]').forEach((chip) => {
      chip.classList.toggle('lf__chip--active', chip.getAttribute('data-chip-value') === 'til-dig');
    });
  }

  function applySurpriseProfile(root, profile) {
    if (!profile || typeof profile !== 'object') {
      return;
    }

    if (profile.chip) {
      root.querySelectorAll('[data-lf-chip]').forEach((chip) => {
        chip.classList.toggle(
          'lf__chip--active',
          chip.getAttribute('data-chip-value') === profile.chip,
        );
      });
    }

    root.querySelectorAll('[data-lf-slider]').forEach((input) => {
      const key = input.getAttribute('data-lf-slider');
      const value = profile.sliders && key in profile.sliders ? profile.sliders[key] : 50;
      input.value = String(value);
      paintRangeTrack(input);
    });
  }

  function applySurprise(root) {
    runSearch(root, { surprise: true });
  }

  function findSiteHeader() {
    return document.querySelector('header .header') || document.querySelector('.header');
  }

  function syncStickyPanelOffset(root) {
    const header = findSiteHeader();
    if (!header) {
      return undefined;
    }

    const update = () => {
      const height = header.getBoundingClientRect().height;
      const top = Math.ceil(height + 12);
      root.style.setProperty('--lf-sticky-top', `${top}px`);
    };

    update();

    let scrollScheduled = false;
    const onScroll = () => {
      if (scrollScheduled) {
        return;
      }
      scrollScheduled = true;
      window.requestAnimationFrame(() => {
        update();
        scrollScheduled = false;
      });
    };

    window.addEventListener('resize', update, { passive: true });
    window.addEventListener('scroll', onScroll, { passive: true });

    if (typeof ResizeObserver !== 'undefined') {
      const observer = new ResizeObserver(update);
      observer.observe(header);
      return () => {
        observer.disconnect();
        window.removeEventListener('resize', update);
        window.removeEventListener('scroll', onScroll);
      };
    }

    return () => {
      window.removeEventListener('resize', update);
      window.removeEventListener('scroll', onScroll);
    };
  }

  function paintRangeTrack(input) {
    const min = Number(input.min || 0);
    const max = Number(input.max || 100);
    const value = Number(input.value || 0);
    const pct = ((value - min) / (max - min)) * 100;
    input.style.setProperty('--lf-range-pct', `${pct}%`);
  }

  Drupal.behaviors.eonextLitteraturfinder = {
    attach(context) {
      once('eonext-lf', '[data-eonext-boggenerator]', context).forEach((root) => {
        syncStickyPanelOffset(root);

        const panel = root.querySelector('[data-lf-panel]');
        const fab = root.querySelector('[data-lf-panel-toggle]');

        const setPanelOpen = (open) => {
          if (!panel) {
            return;
          }
          panel.classList.toggle('lf__panel--open', open);
          panel.classList.toggle('lf__panel--closed', !open);
          root.classList.toggle('lf--panel-closed', !open);
          if (fab) {
            fab.setAttribute('aria-expanded', open ? 'true' : 'false');
            fab.hidden = open;
          }
        };

        root.querySelectorAll('[data-lf-chip]').forEach((chip) => {
          chip.addEventListener('click', () => {
            root.querySelectorAll('[data-lf-chip]').forEach((el) => el.classList.remove('lf__chip--active'));
            chip.classList.add('lf__chip--active');
            runSearch(root);
          });
        });

        root.querySelectorAll('[data-lf-slider]').forEach((input) => {
          if (!input.hasAttribute('data-lf-default')) {
            input.setAttribute('data-lf-default', input.value);
          }
          paintRangeTrack(input);
          input.addEventListener('input', () => paintRangeTrack(input));
          input.addEventListener('change', () => runSearch(root));
        });

        root.querySelectorAll('[data-lf-material], [data-lf-only-home]').forEach((input) => {
          input.addEventListener('change', () => runSearch(root));
        });

        root.querySelectorAll('[data-lf-reset]').forEach((btn) => {
          btn.addEventListener('click', () => {
            resetProfile(root);
            runSearch(root);
          });
        });

        root.querySelector('[data-lf-surprise]')?.addEventListener('click', () => {
          applySurprise(root);
        });

        root.querySelector('[data-lf-panel-close]')?.addEventListener('click', () => setPanelOpen(false));
        root.querySelector('[data-lf-panel-minimize]')?.addEventListener('click', () => setPanelOpen(false));
        fab?.addEventListener('click', () => setPanelOpen(true));

        setPanelOpen(panel.classList.contains('lf__panel--open'));

        runSearch(root);
      });
    },
  };
})(Drupal, drupalSettings, once);