(function (Drupal, drupalSettings, once) {
  'use strict';

  const api = Drupal.eonextBogjagtenApi;

  const axes = [
    ['Stemning', '☀', '☾', 'Lys', 'Dyster', 'moods'],
    ['Tempo', '◷', 'ϟ', 'Dvælende', 'Hæsblæsende', 'TEMPO'],
    ['Univers', '⌂', '✧', 'Realistisk', 'Fantastisk', 'REALITY'],
    ['Sprog', 'Aa', '¶', 'Let', 'Krævende', 'STYLE'],
    ['Følelser', '○', '♡', 'Nøgtern', 'Følelsesladet', 'moods'],
    ['Humor', '−', '☺', 'Alvorlig', 'Humoristisk', 'moods'],
  ];
  const colors = ['#8061A8', '#B66B20', '#287E73', '#487DB6', '#BD5876', '#887323'];
  const words = [
    ['Lys', 'Opløftende', 'Nuanceret', 'Melankolsk', 'Dyster'],
    ['Dvælende', 'Roligt', 'Afbalanceret', 'Tempofyldt', 'Hæsblæsende'],
    ['Realistisk', 'Virkelighedsnært', 'Spekulativt', 'Eventyrligt', 'Fantastisk'],
    ['Let', 'Enkelt', 'Flydende', 'Litterært', 'Krævende'],
    ['Nøgtern', 'Behersket', 'Indlevende', 'Rørende', 'Følelsesladet'],
    ['Alvorlig', 'Underspillet', 'Lun', 'Vittig', 'Humoristisk'],
  ];

  const demoMapping = axes.map((a, i) => ({ field: a[5], positions: words[i].map((w) => [w]) }));
  const formats = ['Bog', 'E-bog', 'Lydbog'];
  const profiles = [
    ['Til dig', [2, 2, 2, 2, 2, 2], 'til-dig'],
    ['Hyggelæsning', [0, 1, 2, 0, 3, 3], 'hyggelaesning'],
    ['Nervepirrende', [4, 4, 2, 2, 2, 2], 'nervepirrende'],
    ['Noget at tænke over', [3, 1, 2, 4, 2, 2], 'taenke'],
    ['Eventyr', [2, 3, 4, 1, 2, 2], 'eventyr'],
  ];

  function init(root) {
    const $ = (id) => root.querySelector(`#${id}`) || document.getElementById(id);
    let mapping = demoMapping;
    let values = axes.map(() => 2);
    let chosen = [...formats];
    let activeChip = 'til-dig';
    let timer;
    let controller;
    let seq = 0;
    let lastCql = '';

    function el(tag, txt, cls) {
      const e = document.createElement(tag);
      if (txt !== undefined) {
        e.textContent = txt;
      }
      if (cls) {
        e.className = cls;
      }
      return e;
    }

    function searchUrl() {
      return drupalSettings.eonextBoggenerator?.searchUrl;
    }

    function buildPayload(extra = {}) {
      return api.buildSearchPayload({
        values,
        chosenFormats: chosen,
        onlyOnShelf: $('available')?.checked,
        chip: activeChip,
        limit: 24,
        ...extra,
      });
    }

    function schedule(extra = {}) {
      clearTimeout(timer);
      timer = setTimeout(() => refresh(extra), 280);
      markProfile();
    }

    function applyServerProfile(profile) {
      const parsed = api.profileFromServer(profile);
      values = [...parsed.values];
      if (parsed.chip) {
        activeChip = parsed.chip;
      }
      if (profile?.materials && Array.isArray(profile.materials)) {
        const reverse = { bøger: 'Bog', ebøger: 'E-bog', lydbøger: 'Lydbog' };
        const next = profile.materials.map((m) => reverse[m]).filter(Boolean);
        if (next.length) {
          chosen = next;
        }
      }
      if (typeof profile?.onlyOnShelf === 'boolean' && $('available')) {
        $('available').checked = profile.onlyOnShelf;
      }
      controls();
      markProfile();
    }

    async function refresh(extra = {}) {
      const url = searchUrl();
      if (!url) {
        const countEl = $('count');
        if (countEl) {
          countEl.textContent = 'Søgning er ikke konfigureret';
        }
        return;
      }

      const id = ++seq;
      root.classList.add('is-loading');
      controller?.abort();
      controller = new AbortController();
      const payload = buildPayload(extra);

      const queryPre = $('query');
      const mappingPre = $('mapping');
      const statusEl = $('status');
      if (queryPre) {
        queryPre.textContent = JSON.stringify(payload, null, 2);
      }
      if (mappingPre) {
        mappingPre.textContent = lastCql || JSON.stringify(mapping, null, 2);
      }

      try {
        const data = await api.runSearch(url, payload, controller.signal);
        if (id !== seq) {
          return;
        }

        if (data.surpriseProfile) {
          applyServerProfile(data.surpriseProfile);
        }
        if (data.relaxed && data.appliedProfile) {
          applyServerProfile(data.appliedProfile);
        }
        lastCql = data.cql || '';
        if (mappingPre && lastCql) {
          mappingPre.textContent = lastCql;
        }
        if (statusEl) {
          statusEl.textContent = data.relaxedMessage
            ? `FBI · ${data.relaxedMessage}`
            : `FBI · ${data.hitcount ?? 0} hit`;
        }

        const items = api.sortByMatch(
          (data.works || []).map((work, index) => api.normalizeWork(work, index)),
          values,
        );
        root.classList.remove('is-loading');
        render(items, data.relaxedMessage);
      } catch (e) {
        if (id !== seq || e.name === 'AbortError') {
          return;
        }
        root.classList.remove('is-loading');
        const countEl = $('count');
        if (countEl) {
          countEl.textContent = 'Kunne ikke hente materialer';
        }
        if (statusEl) {
          statusEl.textContent = e.message;
        }
      }
    }

    function render(items, relaxedMessage) {
      const countEl = $('count');
      const grid = $('books');
      if (!grid) {
        return;
      }

      const suffix = relaxedMessage ? ` · ${relaxedMessage}` : '';
      if (countEl) {
        countEl.textContent = `${items.length} forslag${suffix}`;
      }
      grid.replaceChildren();

      if (!items.length) {
        grid.append(
          el(
            'p',
            'Ingen materialer matcher. Prøv at slå flere materialetyper til eller fjerne “Kun hjemme”.',
            'muted',
          ),
        );
        return;
      }

      for (const [rank, b] of items.entries()) {
        const card = el('article', undefined, 'book');
        const c = el('div', undefined, 'cover');
        c.style.setProperty('--c', b.color || '#45665a');

        if (b.workUrl) {
          const coverLink = document.createElement('a');
          coverLink.href = b.workUrl;
          coverLink.target = '_blank';
          coverLink.rel = 'noreferrer';
          coverLink.append(el('strong', b.title), el('span', b.creator || ''));
          c.append(coverLink);
        } else {
          c.append(el('strong', b.title), el('span', b.creator || ''));
        }

        if (b.cover) {
          const im = el('img');
          im.src = b.cover;
          im.alt = `Forside: ${b.title}`;
          im.loading = 'lazy';
          im.onerror = () => im.remove();
          c.append(im);
        }

        const info = el('div', undefined, 'bookinfo');
        const meta = el('div', undefined, 'bookmeta');
        const match = api.appealMatch(b, values);
        const score = el('div', undefined, 'score');
        if (match.overall === null) {
          score.append(el('span', `#${rank + 1} · Match ikke tilgængeligt`));
          info.append(score);
        } else {
          score.append(el('b', `${match.overall}%`), el('span', `match · #${rank + 1}`));
          const bar = el('div', undefined, 'scorebar');
          const fill = el('i');
          fill.style.width = `${match.overall}%`;
          bar.append(fill);
          info.append(score, bar);
          api.appendAppealLines(info, match, axes, colors);
        }

        if (b.types.length) {
          const facts = el('p', undefined, 'facts');
          facts.append(document.createTextNode(b.types.slice(0, 3).join(' · ')));
          meta.append(facts);
        }

        if (b.workUrl) {
          const open = el('a', 'Åbn i kataloget');
          open.href = b.workUrl;
          open.target = '_blank';
          open.rel = 'noreferrer';
          meta.append(open);
        }

        if (match.overall !== null) {
          const use = el('button', 'Brug bogens appelprofil');
          use.type = 'button';
          use.addEventListener('click', () => {
            values = values.map((v, i) => (b.profile[i] === null ? v : b.profile[i]));
            controls();
            schedule();
          });
          meta.append(use);
        }

        const more = el('details');
        more.append(
          el('summary', 'Læs mere'),
          el('p', b.abstract || 'Ingen beskrivelse fra katalogen.'),
        );
        meta.append(more);

        card.append(c, info, meta);
        grid.append(card);
      }
    }

    function controls() {
      const axesEl = $('axes');
      if (!axesEl) {
        return;
      }
      axesEl.replaceChildren();

      axes.forEach((a, i) => {
        const div = el('div', undefined, 'axis');
        div.style.setProperty('--axis', colors[i]);
        const label = el('label', a[0]);
        label.htmlFor = `axis${i}`;
        const track = el('div', undefined, 'wordtrack');
        const ticks = el('div', undefined, 'ticks');
        for (let j = 0; j < 5; j += 1) {
          const t = el('span');
          t.style.left = `${21 + j * 14.5}%`;
          ticks.append(t);
        }
        const input = el('input');
        Object.assign(input, {
          type: 'range',
          min: 0,
          max: 4,
          step: 1,
          value: values[i],
          id: `axis${i}`,
        });
        const thumb = el('div', undefined, 'wordthumb');
        const list = el('div', undefined, 'wordlist');
        const terms = mapping[i].positions.map((p, j) => p.join(' / ') || words[i][j]);
        const buttons = terms.map((word, j) => {
          const btn = el('button', word);
          btn.type = 'button';
          btn.tabIndex = -1;
          btn.onclick = () => {
            input.value = j;
            update();
          };
          list.append(btn);
          return btn;
        });

        function paint() {
          const v = values[i];
          thumb.textContent = terms[v];
          thumb.style.left = `${v * 14.5}%`;
          input.setAttribute('aria-valuetext', terms[v]);
          buttons.forEach((btn, j) => btn.classList.toggle('active', j === v));
        }

        function update() {
          values[i] = Number(input.value);
          activeChip = '';
          paint();
          schedule({ materialHints: false });
        }

        input.oninput = update;
        track.append(ticks, thumb, input);
        div.append(label, track, list);
        axesEl.append(div);
        paint();
      });

      const formatsEl = $('formats');
      if (formatsEl) {
        formatsEl.replaceChildren();
        formats.forEach((f) => {
          const b = el('button', f);
          b.type = 'button';
          b.setAttribute('aria-pressed', chosen.includes(f) ? 'true' : 'false');
          b.onclick = () => {
            if (chosen.includes(f)) {
              if (chosen.length === 1) {
                return;
              }
              chosen = chosen.filter((x) => x !== f);
            } else {
              chosen = [...chosen, f];
            }
            formatsEl.querySelectorAll('button').forEach((btn) => {
              btn.setAttribute('aria-pressed', chosen.includes(btn.textContent || '') ? 'true' : 'false');
            });
            schedule({ materialHints: true });
          };
          formatsEl.append(b);
        });
      }
    }

    const profileButtons = [];
    const profilesNav = $('profiles');
    if (profilesNav) {
      profilesNav.replaceChildren();
      profiles.forEach(([n, v, chip]) => {
        const b = el('button', n);
        b.type = 'button';
        b.onclick = () => {
          values = [...v];
          activeChip = chip;
          controls();
          schedule({ materialHints: true });
        };
        profilesNav.append(b);
        profileButtons.push(b);
      });
    }

    function markProfile() {
      profiles.forEach(([, v], k) => {
        const match = v.every((x, i) => x === values[i]);
        profileButtons[k]?.setAttribute('aria-pressed', match ? 'true' : 'false');
      });
    }

    const panel = $('panel');
    function panelState() {
      root.classList.toggle('panel-off', Boolean(panel?.hidden));
      root.classList.toggle('panel-left', Boolean(panel?.classList.contains('left')));
      root.classList.toggle('panel-compact', Boolean(panel?.classList.contains('compact')));
      const launch = $('launch');
      if (launch) {
        launch.hidden = !panel?.hidden;
      }
      const mini = $('mini');
      if (mini) {
        mini.textContent = panel?.classList.contains('compact') ? '▢' : '▁';
        mini.setAttribute(
          'aria-label',
          panel?.classList.contains('compact') ? 'Fuldt panel' : 'Kompakt panel',
        );
      }
    }

    $('side')?.addEventListener('click', () => {
      panel?.classList.toggle('left');
      panelState();
    });
    $('mini')?.addEventListener('click', () => {
      panel?.classList.toggle('compact');
      panelState();
    });
    $('hide')?.addEventListener('click', () => {
      if (panel) {
        panel.hidden = true;
      }
      panelState();
      $('launch')?.focus();
    });
    $('launch')?.addEventListener('click', () => {
      if (panel) {
        panel.hidden = false;
      }
      panelState();
      $('axis0')?.focus();
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && panel && !panel.hidden && matchMedia('(max-width:650px)').matches) {
        panel.hidden = true;
        panelState();
      }
    });

    $('reset')?.addEventListener('click', () => {
      values = axes.map(() => 2);
      chosen = [...formats];
      activeChip = 'til-dig';
      if ($('available')) {
        $('available').checked = false;
      }
      controls();
      schedule();
    });

    $('surprise')?.addEventListener('click', () => {
      refresh({ surprise: true });
    });

    $('available')?.addEventListener('change', () => schedule());

    $('dev')?.addEventListener('click', () => $('developer')?.showModal());
    $('mock')?.addEventListener('click', () => refresh());

    const liveBtn = $('live');
    if (liveBtn) {
      liveBtn.hidden = true;
    }

    if (matchMedia('(max-width:650px)').matches && panel) {
      panel.hidden = true;
    }
    api.syncStickyOffset(root);
    panelState();
    controls();
    markProfile();
    refresh();
  }

  Drupal.behaviors.eonextBogjagtenV3 = {
    attach(context) {
      once('eonext-bogjagten-v3', '.eonext-bogjagten-prototype--v3', context).forEach((root) => {
        init(root);
      });
    },
  };
})(Drupal, drupalSettings, once);