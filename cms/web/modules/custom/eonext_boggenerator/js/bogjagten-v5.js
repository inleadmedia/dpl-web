(function (Drupal, drupalSettings, once) {
  'use strict';

  const api = Drupal.eonextBogjagtenApi;
  const STARTERS = [
    'Piranesi',
    'Stoner',
    'Kvinden i buret',
    'Harry Potter og de vises sten',
  ];

  function init(root) {
    const settings = drupalSettings.eonextBoggenerator || {};
    const input = root.querySelector('[data-v5-query]');
    const suggestEl = root.querySelector('[data-v5-suggest]');
    const startersEl = root.querySelector('[data-v5-starters]');
    const workEl = root.querySelector('[data-v5-work]');
    const tabsEl = root.querySelector('[data-v5-tabs]');
    const booksEl = root.querySelector('[data-v5-books]');
    const countEl = root.querySelector('[data-v5-count]');
    const headingEl = root.querySelector('[data-v5-heading]');
    const noteEl = root.querySelector('[data-v5-note]');

    let explore = null;
    let tab = 'mood';
    let timer;
    let controller;
    let seq = 0;

    function setNote(text) {
      if (!text) {
        noteEl.hidden = true;
        noteEl.textContent = '';
        return;
      }
      noteEl.hidden = false;
      noteEl.textContent = text;
    }

    function renderStarters() {
      startersEl.replaceChildren();
      STARTERS.forEach((title) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.textContent = title;
        btn.addEventListener('click', () => {
          input.value = title;
          load({ q: title });
        });
        startersEl.append(btn);
      });
    }

    function renderWork(work) {
      if (!work) {
        workEl.hidden = true;
        workEl.replaceChildren();
        return;
      }
      workEl.hidden = false;
      workEl.replaceChildren();
      const cover = document.createElement('div');
      cover.className = 'bj-work__cover';
      if (work.cover) {
        const img = document.createElement('img');
        img.src = work.cover;
        img.alt = '';
        cover.append(img);
      }
      const body = document.createElement('div');
      const title = document.createElement('h2');
      title.textContent = work.title;
      const author = document.createElement('p');
      author.textContent = (work.creators || []).join(', ');
      const abstract = document.createElement('p');
      abstract.textContent = work.abstract || '';
      const meta = document.createElement('div');
      meta.className = 'bj-work__meta';
      if (work.series) {
        const pill = document.createElement('span');
        pill.className = 'bj-pill bj-pill--plus';
        pill.textContent = work.seriesNumber ? `${work.series} · ${work.seriesNumber}` : work.series;
        meta.append(pill);
      }
      if (work.universeTitle) {
        const pill = document.createElement('span');
        pill.className = 'bj-pill bj-pill--plus';
        pill.textContent = work.universeTitle;
        meta.append(pill);
      }
      (work.places || []).slice(0, 4).forEach((place) => {
        const pill = document.createElement('span');
        pill.className = 'bj-pill';
        pill.textContent = place.value;
        meta.append(pill);
      });
      body.append(title, author, abstract, meta);
      workEl.append(cover, body);
    }

    function availableTabs() {
      const tabs = [
        ['mood', 'Lignende stemning'],
        ['readers', 'Læsere valgte også'],
      ];
      if (explore?.series?.works?.length) {
        tabs.push(['series', explore.series.title || 'Serien']);
      }
      if (explore?.universe?.works?.length) {
        tabs.push(['universe', explore.universe.title || 'Universet']);
      }
      if (explore?.work?.places?.length) {
        tabs.push(['place', 'Samme sted']);
      }
      return tabs;
    }

    function renderTabs() {
      const tabs = availableTabs();
      tabsEl.replaceChildren();
      tabsEl.hidden = !explore?.work;
      tabs.forEach(([id, label]) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.textContent = label;
        btn.setAttribute('aria-pressed', tab === id ? 'true' : 'false');
        btn.addEventListener('click', () => {
          tab = id;
          renderTabs();
          showTab();
        });
        tabsEl.append(btn);
      });
    }

    function worksForTab() {
      if (!explore) {
        return [];
      }
      if (tab === 'readers') {
        return explore.similarReaders || [];
      }
      if (tab === 'series') {
        return explore.series?.works || [];
      }
      if (tab === 'universe') {
        return explore.universe?.works || [];
      }
      return explore.similarMood || [];
    }

    async function showTab() {
      if (tab === 'place') {
        const place = explore?.work?.places?.[0];
        if (!place || !settings.browseUrl) {
          renderBooks([]);
          return;
        }
        headingEl.textContent = `Samme sted · ${place.value}`;
        setNote('Titler med samme sted eller setting i kataloget.');
        root.classList.add('is-loading');
        try {
          const data = await api.postJson(settings.browseUrl, {
            kind: place.kind,
            value: place.value,
            limit: 16,
          });
          renderBooks((data.works || []).map((work, index) => api.normalizeWork(work, index)));
        } catch (error) {
          renderBooks([]);
          countEl.textContent = 'Kunne ikke hente bøger lige nu';
        } finally {
          root.classList.remove('is-loading');
        }
        return;
      }

      const labels = {
        mood: 'Lignende stemning',
        readers: 'Læsere valgte også',
        series: explore?.series?.title || 'Serien',
        universe: explore?.universe?.title || 'Universet',
      };
      headingEl.textContent = labels[tab] || 'Forslag';
      if (tab === 'universe') {
        setNote(explore?.universe?.description || '');
      } else if (tab === 'mood' && !(explore?.similarMood || []).length) {
        setNote('Kataloget har ingen appeldata for denne bog, så stemningsforslag mangler.');
      } else {
        setNote('');
      }
      renderBooks(worksForTab().map((work, index) => api.normalizeWork(work, index)));
    }

    function renderBooks(works) {
      booksEl.replaceChildren();
      countEl.textContent = works.length ? `${works.length} forslag` : '';
      if (!works.length) {
        const empty = document.createElement('p');
        empty.textContent = explore?.work
          ? 'Ingen titler i denne visning.'
          : 'Søg efter en bog for at komme i gang.';
        booksEl.append(empty);
        return;
      }
      works.forEach((work) => booksEl.append(card(work)));
    }

    function card(work) {
      const article = document.createElement('article');
      article.className = 'bj-card';
      const cover = document.createElement('div');
      cover.className = 'bj-card__cover';
      cover.style.setProperty('--c', work.color);
      if (work.cover) {
        const img = document.createElement('img');
        img.src = work.cover;
        img.alt = '';
        img.loading = 'lazy';
        img.onerror = () => img.remove();
        cover.append(img);
      }
      const strong = document.createElement('strong');
      strong.textContent = work.title;
      const author = document.createElement('span');
      author.textContent = work.creator;
      cover.append(strong, author);
      const body = document.createElement('div');
      body.className = 'bj-card__body';
      const title = document.createElement('h3');
      title.textContent = work.title;
      const meta = document.createElement('p');
      meta.textContent = work.creator;
      body.append(title, meta);
      if (work.similarity !== null) {
        const score = document.createElement('div');
        score.className = 'bj-card__score';
        score.textContent = `${work.similarity}% match`;
        body.append(score);
      }
      const actions = document.createElement('div');
      actions.className = 'bj-card__actions';
      if (work.id) {
        const again = document.createElement('button');
        again.type = 'button';
        again.textContent = 'Brug som udgangspunkt';
        again.addEventListener('click', () => load({ id: work.id }));
        actions.append(again);
      }
      if (work.workUrl) {
        const open = document.createElement('a');
        open.href = work.workUrl;
        open.target = '_blank';
        open.rel = 'noreferrer';
        open.textContent = 'Åbn i kataloget';
        actions.append(open);
      }
      body.append(actions);
      article.append(cover, body);
      return article;
    }

    async function load(payload) {
      if (!settings.exploreUrl) {
        countEl.textContent = 'Søgning er ikke konfigureret';
        return;
      }
      const id = ++seq;
      controller?.abort();
      controller = new AbortController();
      root.classList.add('is-loading');
      countEl.textContent = 'Henter fra kataloget …';
      try {
        const data = await api.postJson(settings.exploreUrl, payload, controller.signal);
        if (id !== seq) {
          return;
        }
        explore = data;
        if ((data.similarMood || []).length) {
          tab = 'mood';
        } else if ((data.similarReaders || []).length) {
          tab = 'readers';
        } else if (data.series?.works?.length) {
          tab = 'series';
        } else if (data.universe?.works?.length) {
          tab = 'universe';
        } else {
          tab = 'mood';
        }
        renderWork(data.work);
        renderTabs();
        await showTab();
      } catch (error) {
        if (id !== seq || error.name === 'AbortError') {
          return;
        }
        countEl.textContent = 'Kunne ikke hente bogen lige nu';
      } finally {
        if (id === seq) {
          root.classList.remove('is-loading');
        }
      }
    }

    async function runSuggest(q) {
      if (!settings.suggestUrl || q.trim().length < 2) {
        suggestEl.hidden = true;
        suggestEl.replaceChildren();
        return;
      }
      try {
        const data = await api.postJson(settings.suggestUrl, { q, limit: 8 });
        const items = (data.suggestions || []).filter((item) => item.work?.id);
        suggestEl.replaceChildren();
        items.forEach((item) => {
          const btn = document.createElement('button');
          btn.type = 'button';
          btn.textContent = item.work.title || item.term;
          btn.addEventListener('click', () => {
            input.value = item.work.title || item.term;
            suggestEl.hidden = true;
            load({ id: item.work.id });
          });
          suggestEl.append(btn);
        });
        suggestEl.hidden = items.length === 0;
      } catch (error) {
        suggestEl.hidden = true;
      }
    }

    input?.addEventListener('input', () => {
      clearTimeout(timer);
      timer = setTimeout(() => runSuggest(input.value), 180);
    });
    input?.addEventListener('keydown', (event) => {
      if (event.key === 'Enter') {
        event.preventDefault();
        load({ q: input.value });
      }
    });

    renderStarters();
    const params = new URLSearchParams(window.location.search);
    const workId = params.get('work');
    if (workId) {
      load({ id: workId });
    } else {
      renderBooks([]);
    }
  }

  Drupal.behaviors.eonextBogjagtenV5 = {
    attach(context) {
      once('eonext-bogjagten-v5', '.eonext-bogjagten-prototype--v5', context).forEach((root) => {
        init(root);
      });
    },
  };
})(Drupal, drupalSettings, once);
