(function () {
  'use strict';

  // Preserve message nodes, focus, and native disclosure state during polling.
  function patchNode(current, next) {
    if (
      current.nodeType !== next.nodeType ||
      current.nodeName !== next.nodeName
    ) {
      current.replaceWith(next.cloneNode(true));
      return;
    }
    if (current.nodeType === Node.TEXT_NODE) {
      if (current.nodeValue !== next.nodeValue) {
        current.nodeValue = next.nodeValue;
      }
      return;
    }
    if (current.nodeType !== Node.ELEMENT_NODE) {
      return;
    }
    for (const attribute of Array.from(current.attributes)) {
      if (current.tagName === 'DETAILS' && attribute.name === 'open') {
        continue;
      }
      if (!next.hasAttribute(attribute.name)) {
        current.removeAttribute(attribute.name);
      }
    }
    for (const attribute of Array.from(next.attributes)) {
      if (current.tagName === 'DETAILS' && attribute.name === 'open') {
        continue;
      }
      if (current.getAttribute(attribute.name) !== attribute.value) {
        current.setAttribute(attribute.name, attribute.value);
      }
    }
    const children = Array.from(next.childNodes);
    children.forEach((child, index) => {
      if (current.childNodes[index]) {
        patchNode(current.childNodes[index], child);
      } else {
        current.append(child.cloneNode(true));
      }
    });
    while (current.childNodes.length > children.length) {
      current.lastChild.remove();
    }
  }

  function reconcileMessages(container, rows) {
    const existing = new Map(
      Array.from(container.children).map((node) => [
        node.dataset.messageKey,
        node,
      ])
    );
    const wanted = new Set();
    rows.forEach((row, index) => {
      wanted.add(row.key);
      let node = existing.get(row.key);
      if (!node || node._mjcMarkup !== row.html) {
        const template = document.createElement('template');
        template.innerHTML = row.html.trim();
        const next = template.content.firstElementChild;
        if (node) {
          patchNode(node, next);
        } else {
          node = next;
        }
        node.dataset.messageKey = row.key;
        node._mjcMarkup = row.html;
      }
      if (container.children[index] !== node) {
        container.insertBefore(node, container.children[index] || null);
      }
    });
    for (const node of Array.from(container.children)) {
      if (!wanted.has(node.dataset.messageKey)) {
        node.remove();
      }
    }
  }

  // Share movement, sizing, stacking, and keyboard behavior between floating tools.
  function configureFloatingWindow({
    surface,
    header,
    resizer,
    bringToFront,
    minWidth = 320,
    minHeight = 220,
  }) {
    let pointer = null;
    function position(left, top) {
      const rect = surface.getBoundingClientRect();
      surface.style.left = `${Math.max(10, Math.min(innerWidth - rect.width - 10, left))}px`;
      surface.style.top = `${Math.max(10, Math.min(innerHeight - rect.height - 10, top))}px`;
    }
    function size(width, height) {
      surface.style.width = `${Math.max(Math.min(minWidth, innerWidth - 20), Math.min(innerWidth - 20, width))}px`;
      surface.style.height = `${Math.max(Math.min(minHeight, innerHeight - 20), Math.min(innerHeight - 20, height))}px`;
      const rect = surface.getBoundingClientRect();
      resizer.setAttribute(
        'aria-valuemin',
        String(Math.min(minWidth, innerWidth - 20))
      );
      resizer.setAttribute('aria-valuemax', String(innerWidth - 20));
      resizer.setAttribute('aria-valuenow', String(Math.round(rect.width)));
      position(rect.left, rect.top);
    }
    surface.addEventListener('pointerdown', () => bringToFront(surface));
    surface.addEventListener('focusin', () => bringToFront(surface));
    [header, resizer].forEach((handle) => {
      handle.addEventListener('pointerdown', (event) => {
        if (event.button !== 0 || event.target.closest('button, a')) {
          return;
        }
        pointer = {
          x: event.clientX,
          y: event.clientY,
          rect: surface.getBoundingClientRect(),
          resize: handle === resizer,
        };
        handle.setPointerCapture(event.pointerId);
        event.preventDefault();
      });
      handle.addEventListener('pointermove', (event) => {
        if (!pointer) {
          return;
        }
        const dx = event.clientX - pointer.x;
        const dy = event.clientY - pointer.y;
        if (pointer.resize) {
          size(pointer.rect.width + dx, pointer.rect.height + dy);
        } else {
          position(pointer.rect.left + dx, pointer.rect.top + dy);
        }
      });
      const finish = () => {
        pointer = null;
      };
      handle.addEventListener('pointerup', finish);
      handle.addEventListener('pointercancel', finish);
      handle.addEventListener('lostpointercapture', finish);
      handle.addEventListener('keydown', (event) => {
        if (
          !['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(
            event.key
          )
        ) {
          return;
        }
        if (handle === header && !event.shiftKey) {
          return;
        }
        if (event.target !== handle) {
          return;
        }
        event.preventDefault();
        const rect = surface.getBoundingClientRect();
        const dx =
          event.key === 'ArrowLeft' ? -16 : event.key === 'ArrowRight' ? 16 : 0;
        const dy =
          event.key === 'ArrowUp' ? -16 : event.key === 'ArrowDown' ? 16 : 0;
        if (handle === resizer) {
          size(rect.width + dx, rect.height + dy);
        } else {
          position(rect.left + dx, rect.top + dy);
        }
      });
    });
    window.addEventListener('resize', () => {
      if (surface.hidden) {
        return;
      }
      const rect = surface.getBoundingClientRect();
      size(rect.width, rect.height);
    });
    return { position, size };
  }

  function createActivityWindow({
    root,
    trigger,
    iconsUrl,
    formatTime,
    renderUsage,
    bringToFront,
  }) {
    const escape = (text) =>
      String(text || '').replace(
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
    const surface = document.createElement('section');
    surface.id = 'mjc-proposal-activity';
    surface.className = 'mjc-proposal-activity';
    surface.hidden = true;
    surface.setAttribute('aria-label', 'Activity log');
    surface.innerHTML = `
      <header class="mjc-proposal-header mjc-proposal-activity-header" tabindex="0" aria-label="Move Activity with Shift and arrow keys or drag this header">
        <div class="mjc-proposal-activity-title"><strong>Activity</strong><span>Page actions and errors</span></div>
        <div class="mjc-proposal-header-actions">
          <button type="button" data-activity-close data-mjcps-tooltip="Minimize Activity" aria-label="Minimize Activity"><img src="${escape(iconsUrl)}minimize.svg" alt="" /></button>
        </div>
      </header>
      <div class="mjc-proposal-status" data-activity-current role="status" aria-live="polite"></div>
      <div class="mjc-proposal-activity-scroll" tabindex="0" aria-label="Activity messages">
        <p class="mjc-proposal-activity-empty">No activity yet. Page actions and errors will appear here.</p>
        <div data-activity-messages></div>
      </div>
      <div class="mjc-proposal-activity-footer">Times use your device’s timezone. Clear data removes this history.</div>
      <div class="mjc-proposal-activity-resize" role="separator" aria-orientation="vertical" aria-valuemin="320" aria-valuemax="1200" aria-valuenow="440" aria-label="Resize Activity width and height with arrow keys or drag" tabindex="0"><img src="${escape(iconsUrl)}resize.svg" alt="" /></div>`;
    root.append(surface);
    const header = surface.querySelector('header');
    const viewport = surface.querySelector('.mjc-proposal-activity-scroll');
    const messages = surface.querySelector('[data-activity-messages]');
    const empty = surface.querySelector('.mjc-proposal-activity-empty');
    const resizer = surface.querySelector('.mjc-proposal-activity-resize');
    const badge = trigger.querySelector('[data-activity-count]');
    const { position, size } = configureFloatingWindow({
      surface,
      header,
      resizer,
      bringToFront,
    });
    let seen = new Set();
    let unread = 0;
    let positioned = false;

    function updateBadge() {
      badge.hidden = unread === 0;
      const label = unread > 9 ? '9+' : String(unread);
      if (badge.textContent !== label) {
        badge.textContent = label;
      }
      trigger.setAttribute(
        'aria-label',
        unread ? `Activity, ${unread} unread messages` : 'Activity'
      );
    }
    function open(key) {
      surface.hidden = false;
      trigger.setAttribute('aria-expanded', 'true');
      if (!positioned) {
        const panel = root
          .querySelector('.mjc-proposal-panel')
          .getBoundingClientRect();
        position(panel.right + 14, panel.top + 20);
        positioned = true;
      }
      const current = surface.getBoundingClientRect();
      size(current.width, current.height);
      unread = 0;
      updateBadge();
      bringToFront(surface);
      if (key) {
        const target = Array.from(messages.children).find(
          (node) => node.dataset.messageKey === key
        );
        if (target) {
          viewport.scrollTop = target.offsetTop - messages.offsetTop;
          target.tabIndex = -1;
          target.focus({ preventScroll: true });
        }
      } else {
        viewport.scrollTop = viewport.scrollHeight;
      }
      if (!key) {
        header.focus({ preventScroll: true });
      }
    }
    function close(restoreFocus = true) {
      surface.hidden = true;
      trigger.setAttribute('aria-expanded', 'false');
      if (!restoreFocus) {
        return;
      }
      if (!root.querySelector('.mjc-proposal-panel').hidden) {
        trigger.focus({ preventScroll: true });
      } else {
        root
          .querySelector('.mjc-proposal-launcher')
          .focus({ preventScroll: true });
      }
    }
    function render(items) {
      const following =
        viewport.scrollHeight - viewport.scrollTop - viewport.clientHeight < 50;
      const keys = new Set(items.map((item) => item.key));
      for (const key of keys) {
        if (!seen.has(key) && surface.hidden) {
          unread += 1;
        }
      }
      if (!items.length) {
        unread = 0;
      }
      unread = Math.min(unread, items.length);
      seen = keys;
      empty.hidden = items.length !== 0;
      reconcileMessages(
        messages,
        items.map((item) => {
          const time = formatTime(item.time);
          const error = item.role === 'error';
          return {
            key: item.key,
            html: `<article class="mjc-proposal-activity-entry${error ? ' is-error' : ''}"><div class="mjc-proposal-activity-entry-heading"><span>${error ? 'Error' : 'Action'}</span><time datetime="${escape(time.iso)}">${escape(time.label)}</time></div><p>${escape(item.text)}</p>${renderUsage(item.extra && item.extra.usageSummary)}</article>`,
          };
        })
      );
      updateBadge();
      if (following && !surface.hidden) {
        viewport.scrollTop = viewport.scrollHeight;
      }
    }
    trigger.addEventListener('click', () =>
      surface.hidden ? open() : close()
    );
    surface
      .querySelector('[data-activity-close]')
      .addEventListener('click', close);
    surface.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        event.stopPropagation();
        close();
      }
    });
    return {
      render,
      open,
      close,
      surface,
      currentStatus: surface.querySelector('[data-activity-current]'),
    };
  }

  window.MJCProposalStudioUI = {
    reconcileMessages,
    createActivityWindow,
    configureFloatingWindow,
  };
})();
