/* Mira docs: generated "on this page" nav, scrollspy and section filter. */
(function () {
  const article = document.querySelector('.doc-prose');
  if (!article) return;

  /* Prefer explicit section wrappers; fall back to headings with ids so the
     CMS content can be edited without special markup. */
  let sections = Array.from(article.querySelectorAll('[data-doc-section]'));

  if (!sections.length) {
    sections = Array.from(article.querySelectorAll('section[id], h2[id]'));
  }

  const navLinks = Array.from(document.querySelectorAll('[data-doc-link]'));

  /* ---------- On this page ---------- */
  const toc = document.getElementById('docs-toc');
  if (toc) {
    toc.innerHTML = sections
      .map((section) => {
        if (!section.id) return '';
        const heading = section.matches('h2') ? section : section.querySelector('h2');
        const title = (heading ? heading.textContent : section.textContent || '').trim();
        if (!title) return '';
        return `<a class="block border-l-2 border-transparent py-1 pl-3 text-[12px] leading-snug text-sub transition hover:text-ink" data-toc-link="${section.id}" href="#${section.id}">${title}</a>`;
      })
      .join('');
  }

  const tocLinks = Array.from(document.querySelectorAll('[data-toc-link]'));
  const sectionElements = sections.filter((section) => section.id);

  function markActive(id) {
    navLinks.forEach((link) => {
      link.setAttribute('aria-current', String(link.dataset.docLink === id));
    });
    tocLinks.forEach((link) => {
      const active = link.dataset.tocLink === id;
      link.setAttribute('aria-current', String(active));
      link.classList.toggle('border-link', active);
      link.classList.toggle('font-medium', active);
      link.classList.toggle('text-link', active);
    });
  }

  let ticking = false;
  function updateActive() {
    ticking = false;
    if (!sectionElements.length) return;
    const offset = 120;
    let current = sectionElements[0].id;
    sectionElements.forEach((section) => {
      if (section.getBoundingClientRect().top - offset <= 0) current = section.id;
    });
    // The final section may never reach the offset line; treat the page end as its start.
    if (window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2) {
      current = sectionElements[sectionElements.length - 1].id;
    }
    markActive(current);
  }

  function onScroll() {
    if (ticking) return;
    ticking = true;
    window.requestAnimationFrame(updateActive);
  }

  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onScroll);
  updateActive();

  /* ---------- Section filter ---------- */
  const filter = document.getElementById('docs-filter');
  const nav = document.getElementById('docs-nav');
  const empty = document.getElementById('docs-filter-empty');

  if (filter && nav) {
    const groups = Array.from(nav.querySelectorAll('[data-doc-group]'));

    filter.addEventListener('input', () => {
      const query = filter.value.trim().toLowerCase();
      let visible = 0;

      navLinks.forEach((link) => {
        const match = !query || link.textContent.toLowerCase().includes(query);
        link.classList.toggle('hidden', !match);
        if (match) visible++;
      });

      groups.forEach((label) => {
        const list = label.nextElementSibling;
        if (!list) return;
        const count = Array.from(list.querySelectorAll('[data-doc-link]')).filter((l) => !l.classList.contains('hidden')).length;
        label.classList.toggle('hidden', count === 0);
        list.classList.toggle('hidden', count === 0);
      });

      if (empty) empty.classList.toggle('hidden', visible > 0);
    });

    filter.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        filter.value = '';
        filter.dispatchEvent(new Event('input'));
        filter.blur();
      }
    });
  }

  /* ---------- Command-style docs search (Ctrl/Cmd + K) ---------- */
  const searchDialog = document.getElementById('docs-search');
  if (searchDialog) {
    const searchInput = document.getElementById('docs-search-input');
    const searchResults = document.getElementById('docs-search-results');
    const isMac = /Mac|iPhone|iPad/.test(navigator.platform || '');
    document.querySelectorAll('.js-docs-kbd').forEach((el) => (el.textContent = isMac ? '⌘ K' : 'Ctrl K'));

    const compact = (value, max) => {
      const text = String(value || '').replace(/\s+/g, ' ').trim();
      return text.length > max ? text.slice(0, max - 1).trimEnd() + '…' : text;
    };

    const copyText = async (text, label) => {
      try {
        await navigator.clipboard.writeText(text);
      } catch (e) {
        const temp = document.createElement('textarea');
        temp.value = text;
        temp.setAttribute('readonly', '');
        temp.style.position = 'fixed';
        temp.style.opacity = '0';
        document.body.appendChild(temp);
        temp.select();
        try {
          document.execCommand('copy');
        } catch (_) {}
        temp.remove();
      }
      if (window.Mira && Mira.toast) {
        Mira.toast({ title: 'Copied', message: label, type: 'success' });
      }
    };

    const sectionItems = sections
      .filter((section) => section.id)
      .map((section) => {
        const heading = section.matches('h2') ? section : section.querySelector('h2');
        const title = compact(heading ? heading.textContent : section.id, 80);
        const body = compact(section.textContent, 180);
        return {
          label: title,
          excerpt: body,
          group: 'Section',
          icon: 'hash',
          keys: [title, section.id, body].join(' ').toLowerCase(),
          run: () => {
            searchDialog.close();
            if (window.history && window.history.replaceState) {
              window.history.replaceState(null, '', '#' + section.id);
            }
            const target = document.getElementById(section.id);
            if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
          },
        };
      });

    const dataset = searchDialog.dataset;
    const actionItems = [
      {
        label: 'Toggle light / dark theme',
        excerpt: 'Switch the site color theme instantly.',
        group: 'Action',
        icon: 'sun-moon',
        keys: 'theme dark light appearance color mode',
        run: () => {
          if (window.Mira && Mira.toggleTheme) Mira.toggleTheme();
        },
      },
      {
        label: 'Copy current page link',
        excerpt: 'Copy the documentation URL to share with your team.',
        group: 'Action',
        icon: 'link',
        keys: 'copy share url link page',
        run: () => copyText(window.location.href, 'Documentation link copied.'),
      },
      {
        label: 'Copy API base URL',
        excerpt: dataset.apiBase || '',
        group: 'Action',
        icon: 'copy',
        keys: 'copy api base url endpoint',
        run: () => copyText(dataset.apiBase || '', 'API base URL copied.'),
      },
      {
        label: 'Open dashboard',
        excerpt: 'Go to your Mira workspace overview.',
        group: 'Action',
        icon: 'layout-dashboard',
        keys: 'dashboard app workspace home',
        run: () => {
          if (dataset.dashboardUrl) window.location.href = dataset.dashboardUrl;
        },
      },
      {
        label: 'Get an API key',
        excerpt: 'Open API keys in the dashboard and create a project key.',
        group: 'Action',
        icon: 'key-round',
        keys: 'api key token secret create',
        run: () => {
          if (dataset.keysUrl) window.location.href = dataset.keysUrl;
        },
      },
      {
        label: 'Service status',
        excerpt: 'Check uptime and incident history.',
        group: 'Action',
        icon: 'activity',
        keys: 'status uptime incidents health',
        run: () => {
          if (dataset.statusUrl) window.location.href = dataset.statusUrl;
        },
      },
      {
        label: 'Jump to pricing',
        excerpt: 'Compare plans on the Mira home page.',
        group: 'Action',
        icon: 'credit-card',
        keys: 'pricing plans billing upgrade cost',
        run: () => {
          window.location.href = (dataset.homeUrl || '/') + '#pricing';
        },
      },
      {
        label: 'Back to top',
        excerpt: 'Scroll to the start of this documentation page.',
        group: 'Action',
        icon: 'arrow-up',
        keys: 'top scroll start beginning',
        run: () => {
          searchDialog.close();
          window.scrollTo({ top: 0, behavior: 'smooth' });
        },
      },
    ];

    let items = [];
    let selected = 0;

    const renderSearch = () => {
      const query = searchInput.value.trim().toLowerCase();
      items = [...sectionItems, ...actionItems].filter((item) => !query || item.keys.includes(query));
      if (!items.length) {
        searchResults.innerHTML = `
          <div class="px-3 py-9 text-center">
            <span class="empty-icon mx-auto"><i data-lucide="search-x" class="size-5"></i></span>
            <p class="text-[13px] font-medium text-ink">No results for “${compact(searchInput.value, 60)}”</p>
            <p class="mt-1 text-xs text-muted">Try “webhooks”, “authentication”, “pricing” or “theme”.</p>
          </div>`;
        if (window.lucide) window.lucide.createIcons();
        searchInput.removeAttribute('aria-activedescendant');
        return;
      }

      selected = Math.min(selected, items.length - 1);
      searchResults.innerHTML = items
        .map(
          (item, index) => `
          <button type="button" class="palette-item !items-start" role="option" id="docs-search-opt-${index}" data-index="${index}" aria-selected="${index === selected}">
            <i data-lucide="${item.icon}" class="mt-0.5 size-4 shrink-0 ${item.group === 'Action' ? 'text-link' : 'text-muted'}"></i>
            <span class="min-w-0 flex-1 text-left">
              <span class="block truncate text-[13.5px] font-medium text-ink">${compact(item.label, 90)}</span>
              ${item.excerpt ? `<span class="mt-0.5 block truncate text-[11.5px] font-normal text-muted">${compact(item.excerpt, 140)}</span>` : ''}
            </span>
            <span class="mt-0.5 shrink-0 text-[10px] font-semibold uppercase tracking-wider text-muted">${item.group}</span>
          </button>`
        )
        .join('');
      if (window.lucide) window.lucide.createIcons();
      const active = searchResults.querySelector('[aria-selected="true"]');
      if (active) {
        searchInput.setAttribute('aria-activedescendant', active.id);
      } else {
        searchInput.removeAttribute('aria-activedescendant');
      }
    };

    const runItem = (item) => {
      if (!item) return;
      if (item.run) item.run();
      if (item.group === 'Action' && searchDialog.open) searchDialog.close();
    };

    const openSearch = (trigger) => {
      searchDialog._trigger = trigger || document.activeElement;
      searchInput.value = '';
      selected = 0;
      renderSearch();
      if (window.Mira && Mira.openDialog) Mira.openDialog(searchDialog);
      else if (!searchDialog.open) searchDialog.showModal();
      window.setTimeout(() => searchInput.focus(), 35);
    };

    document.querySelectorAll('[data-docs-search-open]').forEach((btn) => {
      btn.addEventListener('click', () => openSearch(btn));
    });

    window.addEventListener('keydown', (event) => {
      if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        if (searchDialog.open) searchDialog.close();
        else openSearch(document.activeElement);
      }
    });

    searchInput.addEventListener('input', () => {
      selected = 0;
      renderSearch();
    });

    searchInput.addEventListener('keydown', (event) => {
      if (!items.length) return;
      if (event.key === 'ArrowDown') {
        event.preventDefault();
        selected = (selected + 1) % items.length;
        renderSearch();
        searchResults.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' });
      } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        selected = (selected - 1 + items.length) % items.length;
        renderSearch();
        searchResults.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' });
      } else if (event.key === 'Enter') {
        event.preventDefault();
        runItem(items[selected]);
      }
    });

    searchResults.addEventListener('click', (event) => {
      const btn = event.target.closest('[data-index]');
      if (!btn) return;
      runItem(items[Number(btn.dataset.index)]);
    });

    searchResults.addEventListener('mousemove', (event) => {
      const btn = event.target.closest('[data-index]');
      if (!btn) return;
      const index = Number(btn.dataset.index);
      if (index === selected) return;
      selected = index;
      searchResults.querySelectorAll('[data-index]').forEach((el) => {
        el.setAttribute('aria-selected', String(Number(el.dataset.index) === selected));
      });
      searchInput.setAttribute('aria-activedescendant', 'docs-search-opt-' + selected);
    });

    searchDialog.addEventListener('click', (event) => {
      if (event.target === searchDialog) searchDialog.close();
    });
  }
})();
