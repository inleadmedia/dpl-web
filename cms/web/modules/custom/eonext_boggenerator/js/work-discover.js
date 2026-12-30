(function (Drupal, drupalSettings, once) {
  'use strict';

  function escapeHtml(value) {
    return String(value)
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#039;');
  }

  function workUrl(id) {
    const prefix = window.location.pathname.match(/^\/[a-z]{2}(?=\/)/)?.[0] || '';
    return `${prefix}/work/${encodeURIComponent(id)}`;
  }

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

  function withoutCurrent(works, wid) {
    return (works || []).filter((work) => work && work.id && work.id !== wid);
  }

  function card(work) {
    const href = workUrl(work.id);
    const creators = (work.creators || []).join(', ');
    const types = (work.types || [])
      .map((type) => `<span>${escapeHtml(type.replace(/\s+\(/g, '\u00A0('))}</span>`)
      .join(', <wbr>');
    const seriesText = [work.series, work.seriesNumber].filter(Boolean).join(', ');

    return `
      <li tabindex="-1">
        <div class="recommended-material recommended-material--in-grid">
          <div></div>
          <a data-cy="link-no-style" rel="noreferrer" tabindex="-1" aria-hidden="true"
             href="${escapeHtml(href)}"
             class="hide-linkstyle cover cover--size-large cover--aspect-large">
            <img loading="lazy" class="cover__img cover__img--animate cover__img--shadow-medium"
                 src="${escapeHtml(work.cover || '')}" alt="">
          </a>
          <div class="recommended-material__texts">
            <a href="${escapeHtml(href)}" class="recommended-material__description">${escapeHtml(work.title || '')}</a>
            ${seriesText ? `<a href="${escapeHtml(href)}" class="recommended-material__author recommended-material__series recommended-material__subtitle">(${escapeHtml(seriesText)})</a>` : ''}
            ${creators ? `<a href="${escapeHtml(href)}" class="recommended-material__author recommended-material__subtitle">${escapeHtml(creators)}</a>` : ''}
            ${types ? `<a href="${escapeHtml(href)}" class="recommended-material__author recommended-material__format recommended-material__subtitle">${types}</a>` : ''}
          </div>
        </div>
      </li>`;
  }

  function init(root) {
    const settings = drupalSettings.eonextWorkDiscover || {};
    const wid = root.getAttribute('data-wid') || settings.wid || '';
    const filtersEl = root.querySelector('[data-eonext-work-filters]');
    const placesEl = root.querySelector('[data-eonext-work-places]');
    const noteEl = root.querySelector('[data-eonext-work-note]');
    const statusEl = root.querySelector('[data-eonext-work-status]');
    const gridEl = root.querySelector('[data-eonext-work-grid]');

    if (!wid || !settings.exploreUrl || !filtersEl || !gridEl) {
      return;
    }

    let explore = null;
    let tab = '';
    let placeIndex = 0;
    let seq = 0;
    let controller;

    function setNote(text) {
      if (!noteEl) {
        return;
      }
      if (!text) {
        noteEl.hidden = true;
        noteEl.textContent = '';
        return;
      }
      noteEl.hidden = false;
      noteEl.textContent = text;
    }

    function availableTabs() {
      const tabs = [];
      if ((explore?.similarMood || []).length) {
        tabs.push(['mood', 'Lignende stemning', explore.similarMood.length]);
      }
      if ((explore?.similarReaders || []).length) {
        tabs.push(['readers', 'Læsere valgte også', explore.similarReaders.length]);
      }
      if ((explore?.series?.works || []).length) {
        tabs.push(['series', 'Resten af serien', explore.series.works.length]);
      }
      if ((explore?.universe?.works || []).length) {
        tabs.push(['universe', explore.universe.title || 'Universet', explore.universe.works.length]);
      }
      if ((explore?.work?.places || []).length) {
        tabs.push(['place', 'Samme sted', null]);
      }
      return tabs;
    }

    function renderFilters() {
      const tabs = availableTabs();
      filtersEl.replaceChildren();
      tabs.forEach(([id, label, count]) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'eonext-work-discover__filter';
        btn.setAttribute('role', 'tab');
        btn.setAttribute('aria-selected', tab === id ? 'true' : 'false');
        btn.textContent = count === null ? label : `${label} ${count}`;
        btn.addEventListener('click', () => {
          tab = id;
          renderFilters();
          showTab();
        });
        filtersEl.append(btn);
      });
    }

    function renderPlaces() {
      if (!placesEl) {
        return;
      }
      const places = explore?.work?.places || [];
      placesEl.replaceChildren();
      if (tab !== 'place' || places.length < 2) {
        placesEl.hidden = true;
        return;
      }
      placesEl.hidden = false;
      places.forEach((place, index) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'eonext-work-discover__place';
        btn.setAttribute('aria-pressed', placeIndex === index ? 'true' : 'false');
        btn.textContent = place.value;
        btn.addEventListener('click', () => {
          placeIndex = index;
          renderPlaces();
          showTab();
        });
        placesEl.append(btn);
      });
    }

    function renderWorks(works) {
      const items = withoutCurrent(works, wid);
      gridEl.innerHTML = items.map(card).join('');
      if (statusEl) {
        statusEl.textContent = items.length ? '' : 'Ingen titler i denne visning.';
      }
    }

    async function showTab() {
      renderPlaces();
      if (tab === 'place') {
        const place = explore?.work?.places?.[placeIndex];
        if (!place || !settings.browseUrl) {
          setNote('');
          renderWorks([]);
          return;
        }
        setNote(`Titler med samme sted: ${place.value}`);
        const id = ++seq;
        controller?.abort();
        controller = new AbortController();
        root.classList.add('is-loading');
        if (statusEl) {
          statusEl.textContent = 'Henter forslag …';
        }
        try {
          const data = await postJson(settings.browseUrl, {
            kind: place.kind,
            value: place.value,
            id: wid,
            limit: 16,
          }, controller.signal);
          if (id !== seq) {
            return;
          }
          renderWorks(data.works || []);
        } catch (error) {
          if (id !== seq || error.name === 'AbortError') {
            return;
          }
          renderWorks([]);
          if (statusEl) {
            statusEl.textContent = 'Kunne ikke hente forslag lige nu.';
          }
        } finally {
          if (id === seq) {
            root.classList.remove('is-loading');
          }
        }
        return;
      }

      if (tab === 'universe') {
        setNote(explore?.universe?.description || '');
      } else if (tab === 'series') {
        setNote(explore?.series?.title ? `Andre titler i ${explore.series.title}` : '');
      } else {
        setNote('');
      }

      const works = {
        mood: explore?.similarMood,
        readers: explore?.similarReaders,
        series: explore?.series?.works,
        universe: explore?.universe?.works,
      }[tab] || [];
      renderWorks(works);
    }

    async function load() {
      root.hidden = false;
      try {
        const data = await postJson(settings.exploreUrl, { id: wid });
        explore = data;
        explore.similarMood = withoutCurrent(data.similarMood, wid);
        explore.similarReaders = withoutCurrent(data.similarReaders, wid);
        if (explore.series) {
          explore.series.works = withoutCurrent(data.series.works, wid);
        }
        if (explore.universe) {
          explore.universe.works = withoutCurrent(data.universe.works, wid);
        }
        const tabs = availableTabs();
        if (!tabs.length) {
          root.hidden = true;
          return;
        }
        tab = tabs[0][0];
        renderFilters();
        await showTab();
      } catch (error) {
        root.hidden = true;
      }
    }

    load();
  }

  Drupal.behaviors.eonextWorkDiscover = {
    attach(context) {
      once('eonext-work-discover', '[data-eonext-work-discover]', context).forEach((root) => {
        init(root);
      });
    },
  };
})(Drupal, drupalSettings, once);
