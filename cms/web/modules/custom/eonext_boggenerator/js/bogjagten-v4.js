(function (Drupal, drupalSettings, once) {
  'use strict';

  const api = Drupal.eonextBogjagtenApi;

  const GROUPS = [
    {
      title: 'Stemning',
      tags: ['hyggelig', 'glad', 'varm', 'romantisk', 'spændende', 'gribende', 'dyster', 'uhyggelig', 'melankolsk', 'humoristisk', 'tankevækkende', 'dramatisk'],
    },
    {
      title: 'Tempo og univers',
      tags: ['dvælende', 'hæsblæsende', 'realistisk', 'fantastisk', 'eventyrlig', 'magisk'],
    },
    {
      title: 'Følelser og sprog',
      tags: ['følelsesladet', 'bevægende', 'charmerende', 'filosofisk', 'almindeligt sprog', 'poetisk sprog'],
    },
  ];

  function titleCase(value) {
    return String(value).replace(/(^|\s)(\p{L})/gu, (_, space, letter) => space + letter.toUpperCase());
  }

  function init(root) {
    const chosenEl = root.querySelector('[data-v4-chosen]');
    const cloudEl = root.querySelector('[data-v4-cloud]');
    const booksEl = root.querySelector('[data-v4-books]');
    const countEl = root.querySelector('[data-v4-count]');
    const input = root.querySelector('[data-v4-suggest]');
    const suggestEl = root.querySelector('[data-v4-suggest-list]');
    const settings = drupalSettings.eonextBoggenerator || {};

    const state = {};
    let timer;
    let suggestTimer;
    let controller;
    let seq = 0;

    function cycle(tag) {
      const key = tag.toLowerCase();
      if (!state[key]) {
        state[key] = 'plus';
      } else if (state[key] === 'plus') {
        state[key] = 'minus';
      } else {
        delete state[key];
      }
      paint();
      schedule();
    }

    function selected(kind) {
      return Object.keys(state).filter((tag) => state[tag] === kind);
    }

    function paint() {
      const plus = selected('plus');
      const minus = selected('minus');
      chosenEl.replaceChildren();
      if (!plus.length && !minus.length) {
        const empty = document.createElement('p');
        empty.className = 'bj-compass__empty';
        empty.textContent = 'Vælg mindst ét ord, du gerne vil have.';
        chosenEl.append(empty);
      }
      plus.forEach((tag) => chosenEl.append(pill(tag, 'plus')));
      minus.forEach((tag) => chosenEl.append(pill(tag, 'minus')));

      cloudEl.querySelectorAll('button[data-tag]').forEach((btn) => {
        const tag = btn.getAttribute('data-tag');
        btn.classList.toggle('is-plus', state[tag] === 'plus');
        btn.classList.toggle('is-minus', state[tag] === 'minus');
        btn.setAttribute('aria-pressed', state[tag] ? 'true' : 'false');
      });
    }

    function pill(tag, kind) {
      const el = document.createElement('span');
      el.className = `bj-pill bj-pill--${kind}`;
      el.append(document.createTextNode(`${kind === 'plus' ? '+' : '−'} ${titleCase(tag)}`));
      const clear = document.createElement('button');
      clear.type = 'button';
      clear.setAttribute('aria-label', `Fjern ${tag}`);
      clear.textContent = '×';
      clear.addEventListener('click', () => {
        delete state[tag];
        paint();
        schedule();
      });
      el.append(clear);
      return el;
    }

    function renderCloud() {
      cloudEl.replaceChildren();
      GROUPS.forEach((group) => {
        const section = document.createElement('section');
        const heading = document.createElement('h2');
        heading.textContent = group.title;
        const row = document.createElement('div');
        row.className = 'bj-cloud__row';
        group.tags.forEach((tag) => {
          const btn = document.createElement('button');
          btn.type = 'button';
          btn.dataset.tag = tag;
          btn.textContent = titleCase(tag);
          btn.addEventListener('click', () => cycle(tag));
          row.append(btn);
        });
        section.append(heading, row);
        cloudEl.append(section);
      });
    }

    function schedule() {
      clearTimeout(timer);
      timer = setTimeout(refresh, 220);
    }

    async function refresh() {
      const plus = selected('plus');
      const minus = selected('minus');
      if (!settings.moodUrl) {
        countEl.textContent = 'Søgning er ikke konfigureret';
        return;
      }
      if (!plus.length) {
        booksEl.replaceChildren();
        countEl.textContent = '';
        return;
      }

      const id = ++seq;
      controller?.abort();
      controller = new AbortController();
      root.classList.add('is-loading');
      countEl.textContent = 'Henter fra kataloget …';

      try {
        const data = await api.postJson(settings.moodUrl, { plus, minus, limit: 24 }, controller.signal);
        if (id !== seq) {
          return;
        }
        const works = (data.works || []).map((work, index) => api.normalizeWork(work, index));
        renderBooks(works);
        countEl.textContent = `${works.length} forslag`;
      } catch (error) {
        if (id !== seq || error.name === 'AbortError') {
          return;
        }
        countEl.textContent = 'Kunne ikke hente bøger lige nu';
        booksEl.replaceChildren();
      } finally {
        if (id === seq) {
          root.classList.remove('is-loading');
        }
      }
    }

    function renderBooks(works) {
      booksEl.replaceChildren();
      if (!works.length) {
        const empty = document.createElement('p');
        empty.textContent = 'Ingen titler matcher det kompas. Prøv færre minus-ord.';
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
      const labels = (work.labels || []).filter(Boolean).slice(0, 3).join(' · ');
      if (labels) {
        const tags = document.createElement('p');
        tags.textContent = labels;
        body.append(tags);
      }
      const actions = document.createElement('div');
      actions.className = 'bj-card__actions';
      if (work.workUrl) {
        const open = document.createElement('a');
        open.href = work.workUrl;
        open.target = '_blank';
        open.rel = 'noreferrer';
        open.textContent = 'Åbn i kataloget';
        actions.append(open);
      }
      if (work.id) {
        const similar = document.createElement('a');
        similar.href = `/bogjagten-v5?work=${encodeURIComponent(work.id)}`;
        similar.textContent = 'Hvis du kunne lide';
        actions.append(similar);
      }
      body.append(actions);
      article.append(cover, body);
      return article;
    }

    async function runSuggest(q) {
      if (!settings.suggestUrl || q.trim().length < 2) {
        suggestEl.hidden = true;
        suggestEl.replaceChildren();
        return;
      }
      try {
        const data = await api.postJson(settings.suggestUrl, { q, limit: 8 });
        const tags = (data.suggestions || []).filter((item) => item.type === 'TAG' && item.term);
        suggestEl.replaceChildren();
        tags.forEach((item) => {
          const btn = document.createElement('button');
          btn.type = 'button';
          btn.textContent = titleCase(item.term);
          btn.addEventListener('click', () => {
            cycle(item.term);
            input.value = '';
            suggestEl.hidden = true;
          });
          suggestEl.append(btn);
        });
        suggestEl.hidden = tags.length === 0;
      } catch (error) {
        suggestEl.hidden = true;
      }
    }

    input?.addEventListener('input', () => {
      clearTimeout(suggestTimer);
      suggestTimer = setTimeout(() => runSuggest(input.value), 180);
    });

    renderCloud();
    paint();
    cycle('hyggelig');
  }

  Drupal.behaviors.eonextBogjagtenV4 = {
    attach(context) {
      once('eonext-bogjagten-v4', '.eonext-bogjagten-prototype--v4', context).forEach((root) => {
        init(root);
      });
    },
  };
})(Drupal, drupalSettings, once);
