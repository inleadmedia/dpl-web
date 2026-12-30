(function (Drupal) {
  'use strict';

  const COVER_COLORS = [
    '#33565b', '#b07839', '#557c67', '#a34d43', '#796c91', '#697b49',
    '#3d4f73', '#c45c26', '#2a6f6f', '#8b3a3a', '#5c4d7a', '#6b7c3b',
  ];

  const SLIDER_KEYS = ['stemning', 'tempo', 'univers', 'sprog', 'foelelser', 'humor'];

  const PROFILE_CHIPS = {
    'Til dig': 'til-dig',
    Hyggelæsning: 'hyggelaesning',
    Nervepirrende: 'nervepirrende',
    'Noget at tænke over': 'taenke',
    Eventyr: 'eventyr',
  };

  const FORMAT_TO_MATERIAL = {
    Bog: 'bog',
    'E-bog': 'e-bog',
    Lydbog: 'lydbog',
  };

  function pickColor(id) {
    let hash = 0;
    const str = String(id);
    for (let i = 0; i < str.length; i += 1) {
      hash = (hash + str.charCodeAt(i) * (i + 1)) % COVER_COLORS.length;
    }
    return COVER_COLORS[hash];
  }

  function axisToSlider(axisValue) {
    const v = Math.max(0, Math.min(4, Number(axisValue)));
    return [0, 25, 50, 75, 100][v];
  }

  function slidersFromAxisValues(values) {
    const sliders = {};
    SLIDER_KEYS.forEach((key, i) => {
      sliders[key] = axisToSlider(values[i] ?? 2);
    });
    return sliders;
  }

  function axisValuesFromSliders(sliders) {
    return SLIDER_KEYS.map((key) => {
      const p = Number(sliders[key] ?? 50);
      if (p <= 33) {
        return p <= 12 ? 0 : 1;
      }
      if (p >= 67) {
        return p >= 88 ? 4 : 3;
      }
      return 2;
    });
  }

  /**
   * @param {object} options
   * @returns {object}
   */
  function buildSearchPayload(options) {
    const {
      values,
      chosenFormats,
      onlyOnShelf,
      chip,
      limit = 24,
      surprise = false,
      materialHints = false,
    } = options;

    const materials = (chosenFormats || [])
      .map((f) => FORMAT_TO_MATERIAL[f])
      .filter(Boolean);

    return {
      chip: chip || '',
      sliders: slidersFromAxisValues(values),
      materials,
      onlyOnShelf: Boolean(onlyOnShelf),
      limit,
      surprise,
      materialHints,
      genres: [],
    };
  }

  /**
   * @param {string} searchUrl
   * @param {object} payload
   * @param {AbortSignal} [signal]
   */
  async function runSearch(searchUrl, payload, signal) {
    const response = await fetch(searchUrl, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
      body: JSON.stringify(payload),
      signal,
    });

    if (!response.ok) {
      throw new Error(`Search failed (${response.status})`);
    }

    return response.json();
  }

  /**
   * @param {object} work
   * @param {number} index
   */
  function normalizeWork(work, index) {
    const id = work.id || '';
    return {
      id,
      title: work.title || work.titles?.[0] || '',
      creator: (work.creators || []).join(', '),
      cover: work.cover || '',
      types: work.types || [],
      abstract: work.abstract || '',
      color: pickColor(id || String(index)),
      profile: work.appeal?.profile || null,
      labels: work.appeal?.labels || null,
      series: work.series || '',
      seriesId: work.seriesId || '',
      seriesNumber: work.seriesNumber || '',
      universeKey: work.universeKey || '',
      universeId: work.universeId || '',
      universeTitle: work.universeTitle || '',
      places: Array.isArray(work.places) ? work.places : [],
      similarity: typeof work.similarity === 'number' ? work.similarity : null,
      workUrl: id ? `/work/${encodeURIComponent(id)}` : '',
    };
  }

  /**
   * @param {string} url
   * @param {object} payload
   * @param {AbortSignal} [signal]
   */
  async function postJson(url, payload, signal) {
    const response = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
      body: JSON.stringify(payload),
      signal,
    });
    if (!response.ok) {
      throw new Error(`Request failed (${response.status})`);
    }
    return response.json();
  }

  function escapeHtml(value) {
    return String(value)
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#039;');
  }

  /**
   * @param {object} profile
   * @returns {{ chip: string, values: number[] }}
   */
  function profileFromServer(profile) {
    if (!profile || typeof profile !== 'object') {
      return { chip: 'til-dig', values: [2, 2, 2, 2, 2, 2] };
    }
    return {
      chip: typeof profile.chip === 'string' ? profile.chip : '',
      values: axisValuesFromSliders(profile.sliders || {}),
    };
  }

  /**
   * Compares a work's appeal profile with the reader's current slider values.
   *
   * Axes the catalogue has no term for come back with `pct: null` and are left
   * out of the overall score, so a work is never penalised for missing data.
   *
   * @param {object} work
   * @param {number[]} values
   * @returns {{overall: number|null, rows: Array<{index: number, label: string|null, pct: number|null}>}}
   */
  function appealMatch(work, values) {
    const rows = values.map((v, index) => {
      const pos = work.profile ? work.profile[index] : null;
      if (pos === null || pos === undefined) {
        return { index, label: null, pct: null };
      }
      return {
        index,
        label: work.labels?.[index] || null,
        pct: Math.round(100 * (1 - Math.abs(v - pos) / 4)),
      };
    });
    const known = rows.filter((r) => r.pct !== null);
    return {
      overall: known.length
        ? Math.round(known.reduce((s, r) => s + r.pct, 0) / known.length)
        : null,
      rows,
    };
  }

  /**
   * Appends one "Stemning · Nuanceret · 100%" line per axis to a card.
   *
   * @param {HTMLElement} container
   * @param {{rows: Array}} match  Result of appealMatch().
   * @param {string[][]} axes  Prototype axis definitions (name is index 0).
   * @param {string[]} colors
   */
  function appendAppealLines(container, match, axes, colors) {
    for (const row of match.rows) {
      const line = document.createElement('div');
      line.className = 'matchline' + (row.pct === null || row.pct < 50 ? ' far' : '');
      line.style.setProperty('--axis', colors[row.index]);
      const name = document.createElement('b');
      name.textContent = axes[row.index][0];
      const pill = document.createElement('span');
      pill.textContent = row.label || 'Ikke angivet';
      pill.title = row.label ? `${row.label} (fra kataloget)` : 'Kataloget har ingen angivelse for dette';
      const pct = document.createElement('small');
      pct.className = 'muted';
      pct.textContent = row.pct === null ? '–' : `${row.pct}%`;
      line.append(name, pill, pct);
      container.append(line);
    }
  }

  /**
   * Orders works by overall appeal match; works without appeal data go last
   * and keep the catalogue's own order.
   *
   * @param {object[]} items
   * @param {number[]} values
   */
  function sortByMatch(items, values) {
    return items
      .map((item, i) => ({ item, i, overall: appealMatch(item, values).overall }))
      .sort((a, b) => {
        if (a.overall === null && b.overall === null) {
          return a.i - b.i;
        }
        if (a.overall === null) {
          return 1;
        }
        if (b.overall === null) {
          return -1;
        }
        return b.overall - a.overall || a.i - b.i;
      })
      .map((x) => x.item);
  }

  /**
   * Keeps --bj-top equal to the bottom of the sticky site header so the
   * floating panel never hides behind it.
   *
   * @param {HTMLElement} root
   */
  function syncStickyOffset(root) {
    const header = document.querySelector('header.header') || document.querySelector('.header');
    if (!header) {
      return;
    }
    const update = () => {
      const rect = header.getBoundingClientRect();
      const bottom = Math.max(0, rect.bottom);
      root.style.setProperty('--bj-top', `${Math.ceil(bottom + 12)}px`);
    };
    update();
    window.addEventListener('resize', update, { passive: true });
    window.addEventListener('scroll', update, { passive: true });
  }

  Drupal.eonextBogjagtenApi = {
    syncStickyOffset,
    appealMatch,
    appendAppealLines,
    sortByMatch,
    SLIDER_KEYS,
    PROFILE_CHIPS,
    FORMAT_TO_MATERIAL,
    pickColor,
    buildSearchPayload,
    runSearch,
    postJson,
    normalizeWork,
    escapeHtml,
    profileFromServer,
    axisValuesFromSliders,
  };
})(Drupal);