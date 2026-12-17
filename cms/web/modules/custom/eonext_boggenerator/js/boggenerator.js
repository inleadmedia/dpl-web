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

  function buildMaterialGrid(works, heading) {
    let html =
      '<div class="paragraphs__item paragraphs__item--material_grid_automatic fbiapi">' +
      '<div class="material-grid"><div class="material-grid__text-wrapper">' +
      '<h2 class="material-grid__title material-grid__title--no-description">' +
      escapeHtml(heading) +
      '</h2></div><ul class="material-grid__items">';

    works.forEach((work) => {
      const seriesText = [work.series, work.seriesNumber].filter(Boolean).join(', ');
      const seriesLine = seriesText
        ? `<a href="/work/${escapeHtml(work.id)}" class="recommended-material__author recommended-material__series recommended-material__subtitle">(${escapeHtml(seriesText)})</a>`
        : '';

      const typesHtml = (work.types || [])
        .map((type) => `<span>${escapeHtml(type.replace(/\s+\(/g, '\u00A0('))}</span>`)
        .join(', <wbr>');
      const typesLine =
        work.types && work.types.length
          ? `<a href="/work/${escapeHtml(work.id)}" class="recommended-material__author recommended-material__format recommended-material__subtitle">${typesHtml}</a>`
          : '';

      const creatorsLine =
        work.creators && work.creators.length
          ? `<a href="/work/${escapeHtml(work.id)}" class="recommended-material__author recommended-material__subtitle">${escapeHtml(work.creators.join(', '))}</a>`
          : '';

      const abstractLine = `<a href="/work/${escapeHtml(work.id)}" class="recommended-material__author recommended-material__abstract recommended-material__subtitle">${escapeHtml(work.abstract || '')}</a>`;

      html += `
        <li tabindex="-1">
          <div class="recommended-material recommended-material--in-grid">
            <div></div>
            <a data-cy="link-no-style" rel="noreferrer" tabindex="-1" aria-hidden="true"
               href="/work/${escapeHtml(work.id)}"
               class="hide-linkstyle cover cover--size-large cover--aspect-large">
              <img loading="lazy" class="cover__img cover__img--animate cover__img--shadow-medium"
                   src="${escapeHtml(work.cover || '')}" alt="">
            </a>
            <div class="recommended-material__texts">
              <a href="/work/${escapeHtml(work.id)}" class="recommended-material__description">${escapeHtml(work.title || '')}</a>
              ${seriesLine}
              ${creatorsLine}
              ${typesLine}
              ${abstractLine}
            </div>
          </div>
        </li>`;
    });

    html += '</ul></div></div>';
    return html;
  }

  function removeResultGrids() {
    document.querySelectorAll('.paragraphs__item--material_grid_automatic.fbiapi').forEach((grid) => {
      grid.remove();
    });
  }

  function adjustStickyGrid() {
    const grid = document.querySelector('.paragraphs__item--material_grid_automatic.fbiapi');
    if (!grid) {
      return;
    }
    const gridHeight = grid.offsetHeight - 50;
    grid.style.bottom = `-${Math.max(0, gridHeight)}px`;
  }

  Drupal.behaviors.eonextBoggenerator = {
    attach(context) {
      const settings = drupalSettings.eonextBoggenerator;
      if (!settings || !settings.searchUrl) {
        return;
      }

      once('eonext-boggenerator', '[data-eonext-boggenerator]', context).forEach((root) => {
        const checkboxes = root.querySelectorAll('input[type="checkbox"][name="lg[]"]');
        const results = root.querySelector('[data-eonext-boggenerator-results]');
        const loader = root.querySelector('.eonext-boggenerator__loader');

        const setLoading = (active) => {
          if (!loader) {
            return;
          }
          loader.classList.toggle('visually-hidden', !active);
          loader.classList.toggle('is-active', active);
          loader.setAttribute('aria-hidden', active ? 'false' : 'true');
        };

        const placeResults = (html) => {
          removeResultGrids();
          if (settings.insertAfterMainContent) {
            const mainContent = document.querySelector('#main-content');
            if (mainContent) {
              mainContent.insertAdjacentHTML('afterend', html);
              return;
            }
          }
          if (results) {
            results.innerHTML = html;
          }
        };

        const runSearch = async () => {
          const selections = Array.from(checkboxes)
            .filter((checkbox) => checkbox.checked)
            .map((checkbox) => checkbox.value);

          removeResultGrids();
          if (results) {
            results.innerHTML = '';
          }

          if (selections.length === 0) {
            return;
          }

          setLoading(true);

          try {
            const response = await fetch(settings.searchUrl, {
              method: 'POST',
              headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
              },
              body: JSON.stringify({ selections }),
            });

            if (!response.ok) {
              throw new Error(`Search failed (${response.status})`);
            }

            const data = await response.json();
            const works = data.works || [];
            const hitcount = data.hitcount ?? works.length;
            const heading = `${hitcount} fundne materialer`;

            const html = buildMaterialGrid(works, heading);
            placeResults(html);
            document.querySelectorAll('.paragraphs__item--material_grid_automatic.fbiapi a').forEach((link) => {
              link.setAttribute('target', '_blank');
            });
            adjustStickyGrid();
          } catch (error) {
            placeResults(
              '<div class="paragraphs__item paragraphs__item--text_body fbiapi"><div class="rich-text"><p>Kunne ikke hente materialer lige nu. Prøv igen om lidt.</p></div></div>',
            );
            // eslint-disable-next-line no-console
            console.error(error);
          } finally {
            setLoading(false);
          }
        };

        checkboxes.forEach((checkbox) => {
          checkbox.addEventListener('change', () => {
            removeResultGrids();
            runSearch();
          });
        });
      });
    },
  };
})(Drupal, drupalSettings, once);