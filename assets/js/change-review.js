(function () {
  'use strict';

  function escape(value) {
    return String(value ?? '').replace(
      /[&<>"']/g,
      (character) =>
        ({
          '&': '&amp;',
          '<': '&lt;',
          '>': '&gt;',
          '"': '&quot;',
          "'": '&#39;',
        })[character]
    );
  }

  function create({
    root,
    iconsUrl,
    labels,
    loadPage,
    bringToFront,
    onError,
    onClose,
  }) {
    const surface = document.createElement('section');
    surface.id = 'mjc-proposal-change-review';
    surface.className = 'mjc-proposal-activity mjc-proposal-change-review';
    surface.hidden = true;
    surface.setAttribute('role', 'dialog');
    surface.setAttribute('aria-modal', 'false');
    surface.setAttribute('aria-labelledby', 'mjc-proposal-change-review-title');
    surface.innerHTML = `
      <header class="mjc-proposal-header mjc-proposal-activity-header" tabindex="0" aria-label="${escape(labels.move)}">
        <div class="mjc-proposal-activity-title"><strong id="mjc-proposal-change-review-title">${escape(labels.title)}</strong><span data-change-count>${escape(labels.subtitle)}</span></div>
        <div class="mjc-proposal-header-actions"><button type="button" data-change-minimize aria-label="${escape(labels.minimize)}" data-mjcps-tooltip="${escape(labels.minimize)}"><img src="${escape(iconsUrl)}minimize.svg" alt="" /></button></div>
      </header>
      <div class="mjc-proposal-activity-scroll" tabindex="0" aria-label="${escape(labels.list)}">
        <p class="mjc-proposal-change-note">${escape(labels.baseline)}</p>
        <p class="mjc-proposal-change-summary" data-change-summary hidden></p>
        <div class="mjc-proposal-change-totals" data-change-totals role="group" aria-label="${escape(labels.filters)}" hidden></div>
        <p class="mjc-proposal-change-status" data-change-status role="status" aria-live="polite"></p>
        <button type="button" class="mjc-proposal-review" data-change-retry hidden>${escape(labels.retry)}</button>
        <div class="mjc-proposal-change-items" id="mjc-proposal-change-items" data-change-items></div>
      </div>
      <footer class="mjc-proposal-activity-footer mjc-proposal-change-footer">
        <span data-change-page aria-label="${escape(labels.page)}"></span>
        <div><button type="button" class="mjc-proposal-review" data-change-previous disabled>${escape(labels.previous)}</button><button type="button" class="mjc-proposal-review" data-change-next disabled>${escape(labels.next)}</button></div>
      </footer>
      <div class="mjc-proposal-activity-resize" role="separator" aria-orientation="vertical" aria-valuemin="320" aria-valuemax="1200" aria-valuenow="620" aria-label="${escape(labels.resize)}" tabindex="0"><img src="${escape(iconsUrl)}resize.svg" alt="" /></div>`;
    root.append(surface);
    const header = surface.querySelector('header');
    const viewport = surface.querySelector('.mjc-proposal-activity-scroll');
    const resizer = surface.querySelector('.mjc-proposal-activity-resize');
    const status = surface.querySelector('[data-change-status]');
    const summary = surface.querySelector('[data-change-summary]');
    const totals = surface.querySelector('[data-change-totals]');
    const items = surface.querySelector('[data-change-items]');
    const count = surface.querySelector('[data-change-count]');
    const pageLabel = surface.querySelector('[data-change-page]');
    const previous = surface.querySelector('[data-change-previous]');
    const next = surface.querySelector('[data-change-next]');
    const retry = surface.querySelector('[data-change-retry]');
    const geometry = window.MJCProposalStudioUI.configureFloatingWindow({
      surface,
      header,
      resizer,
      bringToFront,
    });
    let currentId = 0;
    let currentPage = 1;
    let currentFilter = 'all';
    let pages = 1;
    let pending = false;
    let revision = 0;
    let positioned = false;
    let opener = null;

    function close(restoreFocus = true) {
      revision += 1;
      pending = false;
      surface.hidden = true;
      viewport.removeAttribute('aria-busy');
      if (opener && opener.isConnected) {
        opener.setAttribute('aria-expanded', 'false');
        if (restoreFocus && !opener.disabled) {
          opener.focus({ preventScroll: true });
        } else if (restoreFocus) {
          root
            .querySelector(
              '.mjc-proposal-panel .mjc-proposal-header button:not([disabled])'
            )
            ?.focus({ preventScroll: true });
        }
      }
      onClose();
    }

    function reset() {
      close(surface.contains(document.activeElement));
      currentId = 0;
      currentPage = 1;
      currentFilter = 'all';
      pages = 1;
      items.replaceChildren();
      summary.textContent = '';
      summary.hidden = true;
      totals.replaceChildren();
      totals.hidden = true;
      status.textContent = '';
      retry.hidden = true;
      pageLabel.textContent = '';
    }

    function valueMarkup(item, side) {
      const value = item[side] || {};
      const present = Boolean(item[`${side}_present`]);
      return `<div class="mjc-proposal-change-value"><strong>${escape(labels[side])}</strong><pre>${escape(present ? value.text : labels.notSet)}</pre>${present && value.truncated ? `<small>${escape(labels.shortened)}</small>` : ''}</div>`;
    }

    function groupedSettingsMarkup(item) {
      const element = item.element || {};
      const changes = item.changes;
      const settings = changes
        .map(
          (change) =>
            `<div class="mjc-proposal-change-group-setting"><code>${escape(change.setting)}</code><div class="mjc-proposal-change-values">${valueMarkup(change, 'before')}${valueMarkup(change, 'after')}</div></div>`
        )
        .join('');
      return `<article class="mjc-proposal-change-item mjc-proposal-change-group"><details><summary><span class="mjc-proposal-change-kind">${changes.length} ${escape(labels.settings)}</span> <strong>${escape(element.label)}</strong><span class="mjc-proposal-change-element">${escape(element.name)} <span>· ${escape(element.id)}</span></span></summary><div class="mjc-proposal-change-group-settings">${settings}</div></details></article>`;
    }

    function rowMarkup(item) {
      if (Array.isArray(item.changes) && item.changes.length > 1) {
        return groupedSettingsMarkup(item);
      }
      const element = item.element || {};
      const kindLabel = labels[item.kind] || labels.setting;
      const setting = item.setting
        ? `<code>${escape(item.setting)}</code>`
        : '';
      const values = `<div class="mjc-proposal-change-values">${valueMarkup(item, 'before')}${valueMarkup(item, 'after')}</div>`;
      const detail = ['added', 'removed'].includes(item.kind)
        ? `<details><summary>${escape(labels.values)}</summary>${values}</details>`
        : values;
      return `<article class="mjc-proposal-change-item"><div class="mjc-proposal-change-item-heading"><span class="mjc-proposal-change-kind">${escape(kindLabel)}</span><strong>${escape(element.label)}</strong></div><p class="mjc-proposal-change-element">${escape(element.name)} <span>· ${escape(element.id)}</span></p>${setting}${detail}</article>`;
    }

    async function load(page) {
      const id = currentId;
      const filter = currentFilter;
      const ticket = ++revision;
      pending = true;
      currentPage = page;
      previous.disabled = true;
      next.disabled = true;
      retry.hidden = true;
      status.classList.remove('is-error');
      status.textContent = labels.loading;
      viewport.setAttribute('aria-busy', 'true');
      try {
        const data = await loadPage(id, page, filter);
        if (ticket !== revision || surface.hidden || id !== currentId) {
          return;
        }
        if (
          !data ||
          Number(data.id) !== id ||
          data.filter !== filter ||
          !Array.isArray(data.items)
        ) {
          throw new Error(labels.invalid);
        }
        currentPage = Math.max(1, Number(data.page) || 1);
        pages = Math.max(1, Number(data.pages) || 1);
        count.textContent = `${Number(data.all_total) || 0} · ${labels.subtitle}`;
        summary.textContent = data.summary?.text || '';
        if (data.summary?.truncated) {
          summary.textContent += `… ${labels.shortened}`;
        }
        summary.hidden = !summary.textContent;
        totals.innerHTML = [
          'all',
          'added',
          'removed',
          'updated',
          'moved',
          'reordered',
        ]
          .map((kind) => {
            const amount = Number(data.totals?.[kind]) || 0;
            const label =
              kind === 'updated' && amount === 1
                ? labels.updated1
                : labels[kind];
            const active = kind === currentFilter;
            const text =
              kind === 'all'
                ? escape(label)
                : `<strong>${amount}</strong> ${escape(label)}`;
            return `<button type="button" data-change-filter="${kind}" aria-controls="mjc-proposal-change-items" aria-pressed="${active}" class="${active ? 'is-active' : ''}"${kind !== 'all' && amount === 0 ? ' disabled' : ''}>${text}</button>`;
          })
          .join('');
        totals.hidden = false;
        items.innerHTML = data.items.map(rowMarkup).join('');
        status.textContent = data.items.length ? '' : labels.empty;
        pageLabel.textContent = `${currentPage} / ${pages}`;
        viewport.scrollTop = 0;
      } catch (error) {
        if (ticket !== revision || surface.hidden || id !== currentId) {
          return;
        }
        items.replaceChildren();
        summary.hidden = true;
        totals.hidden = true;
        count.textContent = labels.subtitle;
        pageLabel.textContent = '';
        status.textContent = error.message || labels.invalid;
        status.classList.add('is-error');
        retry.hidden = [403, 404, 410].includes(error.status);
        onError(error, id);
      } finally {
        if (ticket === revision) {
          pending = false;
          viewport.removeAttribute('aria-busy');
          const failed = status.classList.contains('is-error');
          previous.disabled = failed || currentPage <= 1;
          next.disabled = failed || currentPage >= pages;
        }
      }
    }

    function open(id, button) {
      if (id === currentId && !surface.hidden) {
        bringToFront(surface);
        header.focus({ preventScroll: true });
        return;
      }
      reset();
      currentId = id;
      opener = button;
      opener.setAttribute('aria-expanded', 'true');
      surface.hidden = false;
      if (!positioned) {
        const panel = root
          .querySelector('.mjc-proposal-panel')
          .getBoundingClientRect();
        geometry.position(panel.right + 14, panel.top + 30);
        positioned = true;
      }
      const rect = surface.getBoundingClientRect();
      geometry.size(rect.width, rect.height);
      bringToFront(surface);
      header.focus({ preventScroll: true });
      load(1);
    }

    surface
      .querySelector('[data-change-minimize]')
      .addEventListener('click', () => close());
    surface.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        event.stopPropagation();
        close();
      }
    });
    previous.addEventListener('click', () => {
      if (!pending && currentPage > 1) {
        load(currentPage - 1);
      }
    });
    next.addEventListener('click', () => {
      if (!pending && currentPage < pages) {
        load(currentPage + 1);
      }
    });
    retry.addEventListener('click', () => {
      if (!pending) {
        load(currentPage);
      }
    });
    totals.addEventListener('click', (event) => {
      const button = event.target.closest('[data-change-filter]');
      if (!button || !totals.contains(button) || button.disabled) {
        return;
      }
      const filter = button.dataset.changeFilter;
      if (filter === currentFilter) {
        return;
      }
      currentFilter = filter;
      totals.querySelectorAll('[data-change-filter]').forEach((choice) => {
        const active = choice === button;
        choice.classList.toggle('is-active', active);
        choice.setAttribute('aria-pressed', String(active));
      });
      items.replaceChildren();
      pageLabel.textContent = '';
      load(1);
    });
    return {
      open,
      close,
      reset,
      isOpen: (id) => currentId === id && !surface.hidden,
      syncAvailability: (available) => {
        if (currentId && !available(currentId)) {
          reset();
        }
      },
      surface,
    };
  }

  window.MJCProposalStudioChangeReview = { create };
})();
