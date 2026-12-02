(function () {
  'use strict';

  const cfg = window.MJCProposalStudio;
  const panelUI = window.MJCProposalStudioUI;
  if (
    !cfg ||
    !panelUI ||
    !window.MJCProposalStudioChangeReview ||
    !cfg.postId ||
    window.top !== window.self ||
    document.querySelector('.mjc-proposal-studio')
  ) {
    return;
  }

  const sessionKey = `mjc-proposal-studio:${location.origin}:${cfg.postId}`;
  const historyKey = `mjc-proposal-studio:history:${location.origin}:${cfg.userId || 0}:${cfg.postId}`;
  const state = {
    snapshot: null,
    proposal: null,
    model: null,
    image: null,
    imageLoading: false,
    imageReadToken: 0,
    history: [],
    previewAvailability: {},
    recoveryAvailability: {},
    busy: false,
    generationController: null,
    generationRequestId: '',
    stopPromise: null,
    theme: 'purple',
    lastBackup: 0,
    dragging: false,
    dragOrigin: null,
    panelDragOrigin: null,
    composerHeight: 300,
    composerResizeOrigin: null,
    composerWidthResizeOrigin: null,
    skipLauncherClick: false,
    loadingNode: null,
    rejectingProposalId: 0,
    tooltipTarget: null,
    tooltipPinned: false,
    tooltipTimer: 0,
  };
  const themes = [
    'purple',
    'ocean',
    'forest',
    'strawberry-milk',
    'saffron-yellow',
    'lilac-mist',
  ];
  const historyLimit = Number(cfg.chatHistoryLimit) || 100;
  const legacyChatSaveWarning =
    'Chat history could not be saved in WordPress. Keep this editor open and try another action, or check your connection.';
  let historyReady = false;
  let historySaveFailed = false;
  let historySaveQueue = Promise.resolve();
  let historyLoadPromise = Promise.resolve();
  const chatSaveEvents = [];
  let chatSaveEventSequence = 0;
  const proposalStatusRequests = new Map();
  const recoveryStatusRequests = new Map();

  if (themes.includes(cfg.theme)) {
    state.theme = cfg.theme;
  }

  const root = document.createElement('div');
  root.className = `mjc-proposal-studio mjc-proposal-theme-${state.theme}`;
  root.innerHTML = `
    <button type="button" class="mjc-proposal-launcher" aria-expanded="false" aria-controls="mjc-proposal-panel" aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown Alt+ArrowLeft Alt+ArrowRight" aria-label="Open AI Proposal Studio. Drag to move; use Alt and arrow keys to reposition.">
      <img src="${escapeAttr(cfg.iconUrl)}" alt="" /> <span>AI Proposal Studio</span><span class="mjc-proposal-launcher-grip" aria-hidden="true">⠿</span>
    </button>
    <section id="mjc-proposal-panel" class="mjc-proposal-panel" hidden aria-label="MJC Designs AI Proposal Studio">
      <header class="mjc-proposal-header" tabindex="0" aria-label="Move panel with Shift and arrow keys; drag the header to reposition">
        <div class="mjc-proposal-brand">
          <img class="mjc-proposal-brand-logo" src="${escapeAttr(cfg.iconUrl)}" alt="" />
          <div class="mjc-proposal-title"><strong>MJC Designs AI Proposal Studio</strong></div>
        </div>
        <div class="mjc-proposal-header-actions">
          <button type="button" data-abilities-toggle data-mjcps-tooltip="Bricks AI abilities" aria-label="Bricks AI abilities" aria-expanded="false" aria-controls="mjc-proposal-abilities"><img src="${escapeAttr(cfg.iconsUrl)}admin-menu.svg" alt="" /></button>
          <button type="button" data-theme aria-controls="mjc-proposal-theme-menu" aria-expanded="false" data-mjcps-tooltip="Theme presets" aria-label="Theme presets"><img src="${escapeAttr(cfg.iconsUrl)}theme-drop.svg" alt="" /></button>
          <button type="button" data-clear-page data-mjcps-tooltip="Delete this page’s proposals and panel data" aria-label="Delete this page’s proposals and panel data"><img src="${escapeAttr(cfg.iconsUrl)}clear-data.svg" alt="" /></button>
          <button type="button" data-activity-toggle data-mjcps-tooltip="Activity log" aria-label="Activity" aria-controls="mjc-proposal-activity" aria-expanded="false"><img src="${escapeAttr(cfg.iconsUrl)}activity.svg" alt="" /><span data-activity-count hidden></span></button>
          <a data-settings href="${escapeAttr(cfg.settingsUrl)}" target="_blank" rel="noopener" data-mjcps-tooltip="Settings → Connectors" aria-label="Settings"><img src="${escapeAttr(cfg.iconsUrl)}settings.svg" alt="" /></a>
          <a href="${escapeAttr(cfg.adminUrl)}" target="_blank" rel="noopener" data-mjcps-tooltip="Quick guide" aria-label="Quick guide">?</a>
          <button type="button" data-close data-mjcps-tooltip="Minimize panel" aria-label="Minimize panel"><img src="${escapeAttr(cfg.iconsUrl)}minimize.svg" alt="" /></button>
        </div>
      </header>
      <div id="mjc-proposal-abilities" class="mjc-proposal-abilities" data-abilities hidden role="region" aria-label="Bricks AI abilities"><strong>Bricks AI abilities</strong><p><span class="mjc-proposal-core-dot" aria-hidden="true"></span> The marked abilities are the minimum required for capture, proposal validation, and apply. Other abilities add design context when enabled.</p><div data-abilities-list></div><a href="${escapeAttr(cfg.abilitiesUrl)}" target="_blank" rel="noopener">Enable abilities in Bricks → AI → Abilities ↗</a></div>
      <div id="mjc-proposal-theme-menu" class="mjc-proposal-theme-menu" data-theme-menu hidden role="group" aria-label="Panel theme presets"></div>
      <div class="mjc-proposal-chat-save-notice" data-chat-save-notice role="alert" hidden><div><strong>Chat not saved</strong><p>Recent messages are still visible here, but may be lost if you close or refresh this editor. This warning concerns chat history, not your proposal.</p><p data-chat-save-reason></p></div><button type="button" data-chat-save-retry>Retry saving chat</button></div>
      <div class="screen-reader-text" data-chat-save-announcement role="status"></div>
      <div id="mjc-proposal-chat" class="mjc-proposal-chat" data-chat>
        <div class="mjc-proposal-welcome" data-welcome><span class="mjc-proposal-welcome-icon" aria-hidden="true">✦</span><h2>Your design co-pilot</h2><p>Describe a change, review the private proposal, then apply it to the saved page.</p></div>
        <div class="mjc-proposal-privacy-note">Your request, any reference image, and relevant saved Bricks and design data go to your selected AI provider. Full-page requests may use a separate planning call. Recent chat messages are saved privately in WordPress and are not sent as design examples. Review the private preview before applying.</div>
        <div class="mjc-proposal-messages" data-messages aria-live="polite"></div>
      </div>
      <div class="mjc-proposal-compose-resizer" data-compose-resizer role="separator" tabindex="0" aria-label="Resize chat history and prompt areas" aria-orientation="horizontal" aria-controls="mjc-proposal-chat mjc-proposal-composer" aria-valuemin="160" aria-valuemax="600" aria-valuenow="300" title="Drag to resize the chat history and prompt areas"><span aria-hidden="true"></span></div>
      <div id="mjc-proposal-composer" class="mjc-proposal-composer">
        <div class="mjc-proposal-compose-drag" data-compose-drag tabindex="0" aria-label="Drag the prompt area outside the panel to detach it, or back into the panel to dock it"><span aria-hidden="true">⠿</span><span>Prompt area</span><span class="mjc-proposal-compose-drag-hint">Drag to detach or dock</span></div>
        <div class="mjc-proposal-compose-body">
        <div class="mjc-proposal-model-picker"><label for="mjc-proposal-model-picker">AI MODEL</label><div id="mjc-proposal-model-picker" class="mjc-proposal-model-custom-picker" data-model-picker></div><select id="mjc-proposal-model" data-model aria-label="Choose AI provider and model" tabindex="-1" aria-hidden="true"><option>Loading models…</option></select><span class="mjc-proposal-model-help">Provider credentials and model access are managed in Settings → Connectors.</span></div>
        <div class="mjc-proposal-presets" aria-label="Prompt presets">
        <button type="button" data-preset="Design the full page from top to bottom, creating a cohesive visual direction while preserving its purpose and essential content.">Design full page</button>
          <button type="button" data-preset="Improve spacing, typography, and visual hierarchy while keeping the existing structure.">Improve hierarchy</button>
          <button type="button" data-preset="Make this page feel more polished and cohesive while preserving its content.">Polish page</button>
          <button type="button" data-preset="Make the page easier to scan on mobile while retaining the existing content.">Improve mobile</button>
        </div>
        <form class="mjc-proposal-prompt-form" data-form>
          <label class="screen-reader-text" for="mjc-proposal-prompt">Describe your design request</label>
          <div class="mjc-proposal-prompt-dropzone" data-prompt-dropzone><textarea id="mjc-proposal-prompt" data-prompt rows="3" maxlength="6000" placeholder="Describe what you want to design or change…"></textarea><div class="mjc-proposal-drop-overlay" aria-hidden="true"><span class="mjc-proposal-image-icon"></span><strong>Drop image here</strong><span>Use it as a design reference</span></div></div>
          <div class="mjc-proposal-image-row"><input type="file" data-image-input accept="image/jpeg,image/png,image/webp" hidden /><button type="button" class="mjc-proposal-image-button" data-image-button><span class="mjc-proposal-image-icon" aria-hidden="true"></span> Add reference image</button><button type="button" class="mjc-proposal-image-info" data-mjcps-tooltip="JPG, PNG, or WebP up to 5 MB. The image guides the AI design but is not placed on the page or saved in chat history." aria-label="Reference image information">i</button></div>
          <div class="mjc-proposal-attachment" data-attachment hidden></div>
          <div class="mjc-proposal-capture-row"><button type="button" class="mjc-proposal-button mjc-proposal-button-secondary mjc-proposal-capture" data-capture data-mjcps-tooltip="Captures the latest saved Bricks data. Unsaved editor changes are not included." disabled>Capture latest saved version</button></div>
          <button type="submit" class="mjc-proposal-button" data-generate disabled>Generate design proposal</button>
          <button type="button" class="mjc-proposal-button mjc-proposal-button-secondary mjc-proposal-stop" data-stop-generation hidden>Stop generating</button>
          <div class="mjc-proposal-prompt-footer"><span>AI suggestions are reviewed before saving.</span></div>
        </form>
        </div>
        <div class="mjc-proposal-compose-width-resizer" data-compose-width-resizer role="separator" tabindex="0" aria-label="Resize detached prompt area width" aria-orientation="vertical" aria-controls="mjc-proposal-composer" title="Drag to resize prompt area width" hidden><span aria-hidden="true"></span></div>
      </div>
    </section>
    <dialog class="mjc-proposal-modal" data-modal hidden aria-labelledby="mjc-proposal-modal-title" aria-describedby="mjc-proposal-modal-copy">
      <div class="mjc-proposal-modal-card"><span class="mjc-proposal-modal-icon" aria-hidden="true">✦</span><h2 id="mjc-proposal-modal-title" data-modal-title></h2><p id="mjc-proposal-modal-copy" data-modal-copy></p><div class="mjc-proposal-modal-actions"><button type="button" class="mjc-proposal-button mjc-proposal-button-secondary" data-modal-cancel>Cancel</button><button type="button" class="mjc-proposal-button" data-modal-confirm></button></div></div>
    </dialog>
    <div id="mjc-proposal-studio-tooltip" class="mjc-proposal-tooltip" data-tooltip role="tooltip" hidden></div>`;
  document.body.append(root);

  const $ = (selector) => root.querySelector(selector);
  const launcher = $('[aria-controls="mjc-proposal-panel"]');
  const panel = $('.mjc-proposal-panel');
  const chat = $('[data-chat]');
  const messages = $('[data-messages]');
  const chatSaveNotice = $('[data-chat-save-notice]');
  const chatSaveReason = $('[data-chat-save-reason]');
  const chatSaveRetry = $('[data-chat-save-retry]');
  const chatSaveAnnouncement = $('[data-chat-save-announcement]');
  const prompt = $('[data-prompt]');
  const imageInput = $('[data-image-input]');
  const attachment = $('[data-attachment]');
  const promptDropzone = $('[data-prompt-dropzone]');
  const generateButton = $('[data-generate]');
  const stopButton = $('[data-stop-generation]');
  const captureButton = $('[data-capture]');
  const clearPageButton = $('[data-clear-page]');
  const composer = $('.mjc-proposal-composer');
  function bringSurfaceToFront(surface) {
    const active =
      surface === composer && !composer.classList.contains('is-detached')
        ? panel
        : surface;
    root
      .querySelectorAll(
        '.mjc-proposal-panel, .mjc-proposal-composer, .mjc-proposal-activity'
      )
      .forEach((item) => {
        item.classList.toggle('is-front', item === active);
      });
  }
  panel.addEventListener('pointerdown', () => bringSurfaceToFront(panel));
  composer.addEventListener('pointerdown', () => bringSurfaceToFront(composer));
  panel.addEventListener('focusin', () => bringSurfaceToFront(panel));
  composer.addEventListener('focusin', () => bringSurfaceToFront(composer));
  const composerDragHandle = $('[data-compose-drag]');
  const composeResizer = $('[data-compose-resizer]');
  const composeWidthResizer = $('[data-compose-width-resizer]');
  const panelDragHandle = $('.mjc-proposal-header');
  const modelPicker = $('[data-model-picker]');
  const tooltip = $('[data-tooltip]');
  const activityWindow = panelUI.createActivityWindow({
    root,
    trigger: $('[data-activity-toggle]'),
    iconsUrl: cfg.iconsUrl,
    formatTime: localMessageTime,
    renderUsage: renderUsageReport,
    bringToFront: bringSurfaceToFront,
  });
  const status = activityWindow.currentStatus;
  const changeReviewWindow = window.MJCProposalStudioChangeReview.create({
    root,
    iconsUrl: cfg.iconsUrl,
    labels: cfg.changeReview,
    loadPage: (id, page, filter) =>
      request(
        `${cfg.studioRestUrl}proposal/${id}/changes?post_id=${encodeURIComponent(cfg.postId)}&page=${page}&filter=${encodeURIComponent(filter)}`
      ),
    bringToFront: bringSurfaceToFront,
    onClose: hideTooltip,
    onError: (error, id) => {
      setStatus(error.message || cfg.changeReview.invalid, true);
      if ([403, 404, 410].includes(error.status)) {
        refreshProposalAvailability(id);
      }
    },
  });
  const abilitiesToggle = $('[data-abilities-toggle]');
  const abilitiesPanel = $('[data-abilities]');
  const abilitiesList = $('[data-abilities-list]');
  function sizeAbilitiesPanel() {
    if (abilitiesPanel.hidden) {
      return;
    }
    const panelRect = panel.getBoundingClientRect();
    const available =
      panelRect.bottom - (panelRect.top + abilitiesPanel.offsetTop) - 10;
    abilitiesPanel.style.maxHeight = `${Math.max(0, available)}px`;
  }
  if (typeof ResizeObserver !== 'undefined') {
    const abilitiesResizeObserver = new ResizeObserver(sizeAbilitiesPanel);
    abilitiesResizeObserver.observe(panel);
    abilitiesResizeObserver.observe(composer);
  }
  window.addEventListener('resize', sizeAbilitiesPanel);
  function renderAbilityStatuses(abilities) {
    abilitiesList.replaceChildren();
    const categoryNames = {
      'bricks-breakpoints': 'Bricks Breakpoints',
      'bricks-design': 'Bricks Design System',
      'bricks-elements': 'Bricks Elements',
      'bricks-reference': 'Bricks Reference',
    };
    const categoryLists = new Map();
    abilities.forEach((ability) => {
      const category = ability.category || 'other';
      if (!categoryLists.has(category)) {
        const section = document.createElement('section');
        const heading = document.createElement('h3');
        const list = document.createElement('ul');
        section.className = 'mjc-proposal-ability-group';
        heading.textContent = categoryNames[category] || category;
        section.append(heading, list);
        abilitiesList.append(section);
        categoryLists.set(category, list);
      }
      const row = document.createElement('li');
      const details = document.createElement('details');
      const summary = document.createElement('summary');
      const name = document.createElement('span');
      const stateLabel = document.createElement('span');
      const arrow = document.createElement('img');
      const description = document.createElement('p');
      if (ability.required) {
        const indicator = document.createElement('span');
        indicator.className = 'mjc-proposal-core-dot';
        indicator.setAttribute('aria-label', 'Required ability');
        summary.append(indicator);
      }
      name.className = 'mjc-proposal-ability-name';
      name.textContent = ability.name;
      stateLabel.textContent = ability.enabled ? 'Enabled' : 'Disabled';
      stateLabel.className = `mjc-proposal-ability-state ${ability.enabled ? 'is-available' : 'is-unavailable'}`;
      arrow.src = `${cfg.iconsUrl}arrow-down.svg`;
      arrow.alt = '';
      arrow.className = 'mjc-proposal-ability-arrow';
      description.textContent =
        ability.description ||
        'Bricks did not provide a description for this ability.';
      summary.append(name, stateLabel, arrow);
      details.append(summary, description);
      details.addEventListener('toggle', () => {
        if (details.open) {
          abilitiesList.querySelectorAll('details[open]').forEach((other) => {
            if (other !== details) {
              other.open = false;
            }
          });
        }
      });
      row.append(details);
      categoryLists.get(category).append(row);
    });
  }
  abilitiesToggle.addEventListener('click', async () => {
    abilitiesPanel.hidden = !abilitiesPanel.hidden;
    abilitiesToggle.setAttribute(
      'aria-expanded',
      String(!abilitiesPanel.hidden)
    );
    if (!abilitiesPanel.hidden) {
      sizeAbilitiesPanel();
      $('[data-theme-menu]').hidden = true;
      $('[data-theme]').setAttribute('aria-expanded', 'false');
      abilitiesList.replaceChildren();
      const loading = document.createElement('p');
      loading.textContent = 'Checking current ability settings…';
      abilitiesList.append(loading);
      try {
        const abilities = await request(
          `${cfg.restUrl}abilities?post_id=${cfg.postId}&_=${Date.now()}`
        );
        if (Array.isArray(abilities)) {
          renderAbilityStatuses(abilities);
        } else {
          throw new Error('WordPress returned an invalid ability list.');
        }
      } catch (error) {
        abilitiesList.replaceChildren();
        const failure = document.createElement('p');
        failure.textContent =
          error.message || 'Could not refresh ability settings.';
        abilitiesList.append(failure);
      }
    }
  });
  document.addEventListener('pointerdown', (event) => {
    if (
      !abilitiesPanel.hidden &&
      !abilitiesPanel.contains(event.target) &&
      !event.target.closest('[data-abilities-toggle]')
    ) {
      abilitiesPanel.hidden = true;
      abilitiesToggle.setAttribute('aria-expanded', 'false');
    }
  });
  let modalResolve;
  let modalReturnFocus;
  let modalUsesNative = false;

  function escapeHtml(value) {
    return String(value || '').replace(
      /[&<>"']/g,
      (char) =>
        ({
          '&': '&amp;',
          '<': '&lt;',
          '>': '&gt;',
          '"': '&quot;',
          "'": '&#39;',
        })[char]
    );
  }
  function escapeAttr(value) {
    return escapeHtml(value);
  }
  function chatSaveFailureReason(error) {
    if (error.code === 'rest_cookie_invalid_nonce' || error.status === 401) {
      return 'Your WordPress sign-in may have expired.';
    }
    if (error.status === 403) {
      return 'WordPress no longer allows this account to save chat for this page.';
    }
    if (error instanceof TypeError) {
      return 'The connection to WordPress was interrupted.';
    }
    return error.message || 'WordPress did not confirm the chat save.';
  }
  function recordChatSaveActivity(role, text) {
    chatSaveEvents.push({
      role,
      text,
      extra: { activity: true },
      time: Date.now(),
      key: `chat-save-${++chatSaveEventSequence}`,
    });
    if (chatSaveEvents.length > 10) {
      chatSaveEvents.shift();
    }
    renderMessages();
  }
  function showChatSaveFailure(error) {
    const reason = chatSaveFailureReason(error);
    chatSaveReason.textContent = `Reason: ${reason}`;
    chatSaveNotice.hidden = false;
    chatSaveAnnouncement.textContent = '';
    if (historySaveFailed) {
      return;
    }
    historySaveFailed = true;
    recordChatSaveActivity(
      'error',
      `Chat history was not saved. ${reason} The proposal result is separate from this chat save.`
    );
  }
  function clearChatSaveFailure() {
    if (chatSaveNotice.hidden) {
      return;
    }
    chatSaveNotice.hidden = true;
    chatSaveReason.textContent = '';
    chatSaveAnnouncement.textContent = 'Chat history saved to WordPress.';
    recordChatSaveActivity(
      'assistant',
      'Chat history saved to WordPress. The earlier chat-save warning is resolved.'
    );
  }
  chatSaveRetry.addEventListener('click', async () => {
    chatSaveRetry.disabled = true;
    chatSaveRetry.textContent = 'Saving chat…';
    try {
      await saveHistory();
    } catch (error) {
      /* The save handler keeps the notice visible with the current reason. */
    } finally {
      chatSaveRetry.disabled = false;
      chatSaveRetry.textContent = 'Retry saving chat';
    }
  });
  function saveHistory() {
    if (!historyReady) {
      return historySaveQueue;
    }
    const history = JSON.parse(
      JSON.stringify(state.history.slice(-historyLimit))
    );
    historySaveQueue = historySaveQueue
      .catch(() => {})
      .then(async () => {
        const result = await request(`${cfg.restUrl}chat-history`, 'POST', {
          post_id: cfg.postId,
          history,
        });
        if (!result || result.saved !== true) {
          throw new Error('WordPress did not confirm the chat save.');
        }
        historySaveFailed = false;
        clearChatSaveFailure();
      });
    historySaveQueue.catch(showChatSaveFailure);
    return historySaveQueue;
  }
  function mergeHistory(...groups) {
    const seen = new Set();
    return groups
      .flat()
      .filter((item) => {
        if (
          !item ||
          !['user', 'assistant', 'error'].includes(item.role) ||
          typeof item.text !== 'string'
        ) {
          return false;
        }
        if (item.role === 'error' && item.text === legacyChatSaveWarning) {
          return false;
        }
        const identity = `${item.role}:${item.time}:${item.text}`;
        if (seen.has(identity)) {
          return false;
        }
        seen.add(identity);
        return true;
      })
      .sort(
        (first, second) => Number(first.time || 0) - Number(second.time || 0)
      )
      .slice(-historyLimit);
  }
  async function loadHistory() {
    try {
      const result = await request(
        `${cfg.restUrl}chat-history?post_id=${encodeURIComponent(cfg.postId)}`
      );
      if (!Array.isArray(result.history)) {
        throw new Error('WordPress returned an invalid chat history.');
      }
      const legacyWarningPresent = result.history.some(
        (item) =>
          item && item.role === 'error' && item.text === legacyChatSaveWarning
      );
      const pendingHistory = state.history.slice();
      state.history = mergeHistory(result.history, pendingHistory);
      historyReady = true;
      if (!state.busy) {
        setBusy(false);
      }
      renderMessages();
      refreshProposalAvailabilityForHistory();
      refreshRecoveryAvailabilityForHistory();
      if (pendingHistory.length || legacyWarningPresent) {
        try {
          await saveHistory();
        } catch (error) {
          return;
        }
      }
      try {
        localStorage.removeItem(historyKey);
        sessionStorage.removeItem(sessionKey);
      } catch (error) {
        /* The WordPress copy remains authoritative. */
      }
    } catch (error) {
      historyReady = false;
      if (!state.busy) {
        setBusy(false);
      }
      state.history.push({
        role: 'error',
        text: `Chat history could not be loaded from WordPress: ${error.message} Reload the editor before generating so existing chat is preserved.`,
        extra: null,
        time: Date.now(),
      });
      state.history = state.history.slice(-historyLimit);
      renderMessages();
    }
  }
  function addMessage(role, text, extra) {
    const item = {
      role,
      text: String(text || ''),
      extra: extra || null,
      time: Date.now(),
    };
    state.history.push(item);
    state.history = state.history.slice(-historyLimit);
    renderMessages();
    saveHistory();
  }
  function isRestoreNotice(item) {
    return (
      item.role === 'assistant' &&
      (Boolean(item.extra && item.extra.restoreNotice) ||
        /^Previous saved design restored\.|^The previous design was restored\./.test(
          item.text
        ))
    );
  }
  function isChatMessage(item) {
    const extra = item.extra || {};
    if (item.role === 'user' || item.role === 'error') {
      return true;
    }
    // Keep AI proposal outcomes, even when no editable changes were returned.
    return (
      Boolean(
        extra.proposalId ||
          extra.backupId ||
          extra.restoreNotice ||
          extra.elapsed ||
          (extra.usageSummary && !extra.activity)
      ) || isRestoreNotice(item)
    );
  }
  function isActivityMessage(item) {
    return (
      item.role === 'error' ||
      !isChatMessage(item) ||
      Boolean(
        item.extra &&
          (item.extra.activity ||
            item.extra.backupId ||
            item.extra.restoreNotice)
      )
    );
  }
  function shortActivityMessage(item) {
    const text = String(item.text || '')
      .replace(/\s+/g, ' ')
      .trim();
    const sentence = text.match(/^.*?[.!?](?:\s|$)/);
    const short = sentence ? sentence[0].trim() : text;
    return short.length > 115 ? `${short.slice(0, 112).trim()}…` : short;
  }
  function safePreviewUrl(value) {
    try {
      const url = new URL(String(value || ''), location.href);
      return url.origin === location.origin &&
        ['http:', 'https:'].includes(url.protocol)
        ? url.href
        : '';
    } catch (error) {
      return '';
    }
  }
  function localMessageTime(value) {
    const date = new Date(Number(value) || Date.now());
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    const year = String(date.getFullYear()).slice(-2);
    const hour = date.getHours() % 12 || 12;
    const minute = String(date.getMinutes()).padStart(2, '0');
    return {
      label: `${month}/${day}/${year} - ${hour}:${minute} ${date.getHours() < 12 ? 'AM' : 'PM'}`,
      iso: date.toISOString(),
    };
  }
  function renderMessages() {
    const following =
      chat.scrollHeight - chat.scrollTop - chat.clientHeight < 60;
    const occurrences = new Map();
    const keys = state.history.map((item) => {
      const identity = JSON.stringify([item.role, item.time, item.text]);
      const count = occurrences.get(identity) || 0;
      occurrences.set(identity, count + 1);
      return `${identity}:${count}`;
    });
    const markup = state.history.map((item, index) => {
      if (!isChatMessage(item)) {
        return null;
      }
      let actions = '';
      const extra = item.extra || {};
      const proposalId = absInt(extra.proposalId);
      const previewUrl = safePreviewUrl(extra.preview);
      if (proposalId) {
        const previewAvailable =
          state.previewAvailability[proposalId] === true && Boolean(previewUrl);
        const disabled = Boolean(
          extra.applied ||
            extra.rejected ||
            extra.rejecting ||
            state.busy ||
            state.rejectingProposalId === proposalId ||
            !previewAvailable
        );
        const label = extra.applied
          ? 'Applied'
          : extra.rejected
            ? 'Rejected'
            : extra.rejecting || state.rejectingProposalId === proposalId
              ? 'Rejecting…'
              : previewAvailable
                ? 'Apply proposal'
                : 'Unavailable';
        const reviewLabel =
          extra.applied || extra.rejected
            ? 'Preview removed'
            : previewAvailable
              ? 'Review proposal ↗'
              : state.previewAvailability[proposalId] === null
                ? 'Could not check preview'
                : state.previewAvailability[proposalId] === undefined
                  ? 'Checking preview…'
                  : 'Preview unavailable';
        const rejectButton = `<button type="button" class="mjc-proposal-reject" data-reject="${proposalId}" aria-label="Reject proposal" title="Reject proposal"${disabled ? ' disabled' : ''}><img src="${escapeAttr(cfg.iconsUrl)}cross.svg" alt="" /></button>`;
        const applyButton = `<button type="button" class="mjc-proposal-button mjc-proposal-apply" data-apply="${proposalId}"${disabled ? ' disabled' : ''}>${label}</button>`;
        const changesButton = `<button type="button" class="mjc-proposal-review mjc-proposal-changes-button" data-change-review="${proposalId}" aria-haspopup="dialog" aria-controls="mjc-proposal-change-review" aria-expanded="${changeReviewWindow.isOpen(proposalId)}"${disabled ? ' disabled' : ''}>${escapeHtml(cfg.changeReview.button)}</button>`;
        const reviewButton =
          previewAvailable && !extra.applied && !extra.rejected && !state.busy
            ? `<a class="mjc-proposal-review" href="${escapeAttr(previewUrl)}" target="_blank" rel="noopener">${reviewLabel}</a>`
            : `<span class="mjc-proposal-review is-disabled" aria-disabled="true">${reviewLabel}</span>`;
        actions = `<div class="mjc-proposal-message-actions">${rejectButton}${applyButton}${changesButton}${reviewButton}</div>`;
      }
      const backupId = absInt(extra.backupId);
      if (backupId) {
        const available =
          state.recoveryAvailability[backupId] === true && !extra.restored;
        const label = extra.restored
          ? 'Previous design restored'
          : state.recoveryAvailability[backupId] === undefined
            ? 'Checking recovery…'
            : available
              ? 'Restore previous saved design'
              : 'Recovery unavailable';
        actions += `<div class="mjc-proposal-recovery-actions"><button type="button" class="mjc-proposal-link-button" data-restore="${backupId}"${available && !state.busy ? '' : ' disabled'}>${label}</button><button type="button" class="mjc-proposal-link-button" data-refresh-editor data-mjcps-tooltip="Reload the Bricks editor to show the saved design. Unsaved editor changes may be lost.">Refresh page</button></div>`;
      }
      if (!backupId && isRestoreNotice(item)) {
        actions += `<div class="mjc-proposal-recovery-actions"><button type="button" class="mjc-proposal-link-button" data-refresh-editor data-mjcps-tooltip="Reload the Bricks editor to show the restored design. Unsaved editor changes may be lost.">Refresh page</button></div>`;
      }
      if (
        item.role === 'error' &&
        extra.timeout &&
        state.snapshot &&
        index === state.history.length - 1
      ) {
        actions += `<button type="button" class="mjc-proposal-link-button" data-retry-generation="${index}"${state.busy ? ' disabled' : ''}>Retry proposal</button>`;
      }
      const elapsed =
        item.extra && item.extra.elapsed
          ? `<span class="mjc-proposal-elapsed">Generated in ${escapeHtml(item.extra.elapsed)}</span>`
          : '';
      const error = item.role === 'error';
      const usage = error ? '' : renderUsageReport(extra.usageSummary);
      const copy = error ? shortActivityMessage(item) : item.text;
      const activityLink = error
        ? `<button type="button" class="mjc-proposal-activity-link" data-activity-entry="${escapeAttr(keys[index])}">View in Activity</button>`
        : '';
      const sent = localMessageTime(item.time);
      const timestamp = `<time class="mjc-proposal-message-time" datetime="${escapeAttr(sent.iso)}">${escapeHtml(sent.label)}</time>`;
      if (item.role === 'user') {
        return `<article class="mjc-proposal-message is-user"><div class="mjc-proposal-user-stack"><div class="mjc-proposal-user-bubble"><p>${escapeHtml(item.text)}</p></div>${timestamp}</div><span class="mjc-proposal-user-avatar" aria-hidden="true"><img src="${escapeAttr(cfg.iconsUrl)}user-avatar.svg" alt="" /></span></article>`;
      }
      return `<article class="mjc-proposal-message${proposalId ? ' is-proposal' : ''}${item.role === 'error' ? ' is-error' : ''}"><span class="mjc-proposal-ai-avatar" aria-hidden="true">✦</span><div class="mjc-proposal-ai-stack"><div class="mjc-proposal-ai-content"><div class="mjc-proposal-ai-copy">${item.role === 'error' ? '<span class="mjc-proposal-error-label">ERROR</span>' : ''}<p>${escapeHtml(copy)}</p>${activityLink}${elapsed}${usage}</div>${actions}</div>${timestamp}</div></article>`;
    });
    panelUI.reconcileMessages(
      messages,
      markup
        .map((html, index) => ({ key: keys[index], html }))
        .filter((row) => row.html !== null)
    );
    if (state.loadingNode && state.loadingNode.parentNode !== chat) {
      chat.append(state.loadingNode);
    }
    chat
      .querySelectorAll('.mjc-proposal-generation-loading')
      .forEach((node) => {
        if (node !== state.loadingNode) {
          node.remove();
        }
      });
    activityWindow.render([
      ...state.history
        .map((item, index) => ({ ...item, key: keys[index] }))
        .filter(isActivityMessage),
      ...chatSaveEvents,
    ]);
    changeReviewWindow.syncAvailability((id) => {
      const item = state.history.find(
        (entry) => absInt(entry.extra?.proposalId) === id
      );
      return Boolean(
        item &&
          !item.extra.applied &&
          !item.extra.rejected &&
          state.previewAvailability[id] !== false
      );
    });
    if (following) {
      chat.scrollTop = chat.scrollHeight;
    }
  }
  function closeModal(confirmed) {
    const modal = $('[data-modal]');
    if (modalUsesNative && modal.open && typeof modal.close === 'function') {
      modal.close();
    } else {
      modal.removeAttribute('open');
    }
    modal.hidden = true;
    const returnFocus = modalReturnFocus;
    modalReturnFocus = null;
    if (modalResolve) {
      const resolve = modalResolve;
      modalResolve = null;
      resolve(Boolean(confirmed));
    }
    if (
      returnFocus &&
      returnFocus.isConnected &&
      typeof returnFocus.focus === 'function'
    ) {
      returnFocus.focus({ preventScroll: true });
    }
  }
  function showModal(title, copy, confirmLabel) {
    const modal = $('[data-modal]');
    $('[data-modal-title]').textContent = title;
    $('[data-modal-copy]').textContent = copy;
    $('[data-modal-confirm]').textContent = confirmLabel;
    modalReturnFocus = document.activeElement;
    modal.hidden = false;
    modal.removeAttribute('hidden');
    return new Promise((resolve) => {
      modalResolve = resolve;
      if (typeof modal.showModal === 'function') {
        modalUsesNative = true;
        modal.showModal();
      } else {
        modalUsesNative = false;
        modal.setAttribute('open', '');
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
      }
      $('[data-modal-cancel]').focus({ preventScroll: true });
    });
  }
  $('[data-modal-cancel]').addEventListener('click', () => {
    closeModal(false);
  });
  $('[data-modal-confirm]').addEventListener('click', () => {
    closeModal(true);
  });
  $('[data-modal]').addEventListener('cancel', (event) => {
    event.preventDefault();
    closeModal(false);
  });
  $('[data-modal]').addEventListener('keydown', (event) => {
    const modal = $('[data-modal]');
    if (modalUsesNative || event.key !== 'Tab') {
      return;
    }
    const focusable = Array.from(
      modal.querySelectorAll(
        'button:not([disabled]), a[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
      )
    ).filter((element) => !element.hidden);
    if (!focusable.length) {
      event.preventDefault();
      return;
    }
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  });
  $('[data-modal]').addEventListener('click', (event) => {
    if (event.target === $('[data-modal]')) {
      closeModal(false);
    }
  });
  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') {
      return;
    }
    const modal = $('[data-modal]');
    if (modalUsesNative && modal.open) {
      return;
    }
    if (!modal.hidden) {
      $('[data-modal-cancel]').click();
      return;
    }
    if (!abilitiesPanel.hidden) {
      abilitiesPanel.hidden = true;
      abilitiesToggle.setAttribute('aria-expanded', 'false');
      abilitiesToggle.focus({ preventScroll: true });
      return;
    }
    if (!themeMenu.hidden) {
      themeMenu.hidden = true;
      $('[data-theme]').setAttribute('aria-expanded', 'false');
      $('[data-theme]').focus({ preventScroll: true });
      return;
    }
    const openPicker = root.querySelector(
      '.mjc-proposal-model-picker-details[open]'
    );
    if (openPicker) {
      openPicker.open = false;
      openPicker.querySelector('summary')?.focus({ preventScroll: true });
      return;
    }
    if (!panel.hidden) {
      minimizePanel();
    }
  });

  function tooltipText(target) {
    if (!target) {
      return '';
    }
    const title = target.getAttribute('title');
    if (title && !target.hasAttribute('data-mjcps-tooltip')) {
      target.setAttribute('data-mjcps-tooltip', title);
    }
    const text = target.getAttribute('data-mjcps-tooltip') || '';
    if (target.hasAttribute('title')) {
      target.removeAttribute('title');
    }
    return text;
  }
  function hideTooltip() {
    window.clearTimeout(state.tooltipTimer);
    if (state.tooltipTarget) {
      const describedBy = (
        state.tooltipTarget.getAttribute('aria-describedby') || ''
      )
        .split(/\s+/)
        .filter((id) => id && id !== tooltip.id);
      if (describedBy.length) {
        state.tooltipTarget.setAttribute(
          'aria-describedby',
          describedBy.join(' ')
        );
      } else {
        state.tooltipTarget.removeAttribute('aria-describedby');
      }
    }
    state.tooltipTarget = null;
    state.tooltipPinned = false;
    tooltip.hidden = true;
    tooltip.classList.remove('is-visible', 'is-below');
  }
  function showTooltip(target, pinned) {
    window.clearTimeout(state.tooltipTimer);
    if (
      !target ||
      !root.contains(target) ||
      target.disabled ||
      !target.getClientRects().length
    ) {
      hideTooltip();
      return;
    }
    const text = tooltipText(target);
    if (!text) {
      return;
    }
    const rect = target.getBoundingClientRect();
    if (!rect.width || !rect.height) {
      hideTooltip();
      return;
    }
    if (state.tooltipTarget !== target) {
      hideTooltip();
    }
    state.tooltipTarget = target;
    state.tooltipPinned = Boolean(pinned);
    tooltip.textContent = text;
    tooltip.hidden = false;
    tooltip.classList.remove('is-visible');
    void tooltip.offsetWidth;
    tooltip.classList.add('is-visible');
    const describedBy = (target.getAttribute('aria-describedby') || '')
      .split(/\s+/)
      .filter(Boolean);
    if (!describedBy.includes(tooltip.id)) {
      describedBy.push(tooltip.id);
    }
    target.setAttribute('aria-describedby', describedBy.join(' '));
    const bounds = tooltip.getBoundingClientRect();
    const below = rect.top < bounds.height + 14;
    tooltip.classList.toggle('is-below', below);
    tooltip.style.left = `${Math.max(8, Math.min(window.innerWidth - bounds.width - 8, rect.left + rect.width / 2 - bounds.width / 2))}px`;
    tooltip.style.top = `${Math.max(8, below ? rect.bottom + 10 : rect.top - bounds.height - 10)}px`;
  }
  root.addEventListener('pointerover', (event) => {
    const target = event.target.closest('[data-mjcps-tooltip], [title]');
    if (!target) {
      return;
    }
    tooltipText(target);
    window.clearTimeout(state.tooltipTimer);
    state.tooltipTimer = window.setTimeout(
      () => showTooltip(target, false),
      500
    );
  });
  root.addEventListener('pointerout', (event) => {
    const target = event.target.closest('[data-mjcps-tooltip], [title]');
    if (
      state.tooltipPinned ||
      !target ||
      target.contains(event.relatedTarget)
    ) {
      return;
    }
    hideTooltip();
  });
  root.addEventListener('focusin', (event) => {
    const target = event.target.closest('[data-mjcps-tooltip], [title]');
    if (!target) {
      return;
    }
    tooltipText(target);
    window.clearTimeout(state.tooltipTimer);
    state.tooltipTimer = window.setTimeout(
      () => showTooltip(target, false),
      500
    );
  });
  root.addEventListener('focusout', (event) => {
    const target = event.target.closest('[data-mjcps-tooltip], [title]');
    if (
      !state.tooltipPinned &&
      target &&
      !target.contains(event.relatedTarget)
    ) {
      hideTooltip();
    }
  });
  root.addEventListener('click', (event) => {
    if (event.target.closest('button, a')) {
      hideTooltip();
    }
    if (!event.target.closest('.mjc-proposal-model-custom-picker')) {
      root
        .querySelectorAll('.mjc-proposal-model-picker-details[open]')
        .forEach((picker) => {
          picker.open = false;
        });
    }
    if (state.tooltipPinned && !state.tooltipTarget?.contains(event.target)) {
      hideTooltip();
    }
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && state.tooltipTarget) {
      hideTooltip();
    }
  });
  window.addEventListener('resize', hideTooltip);

  async function request(url, method, data, options = {}) {
    const response = await fetch(url, {
      method: method || 'GET',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'X-WP-Nonce': cfg.restNonce,
      },
      body: data ? JSON.stringify(data) : undefined,
      signal: options.signal,
    });
    let result;
    try {
      result = await response.json();
    } catch (error) {
      throw new Error('WordPress returned an unreadable response.');
    }
    if (!response.ok) {
      const error = new Error(
        result.message || 'The request could not be completed.'
      );
      error.status = response.status;
      error.code = result.code || '';
      error.usage = result.data && result.data.usage;
      throw error;
    }
    return result;
  }
  function renderUsageReport(summary) {
    if (typeof summary !== 'string' || !summary.trim()) {
      return '';
    }
    // Read the saved text format as well, so existing chat reports gain the new layout.
    const calls = [];
    const blocks = [];
    const labels = {
      instructions: 'Design instructions',
      element_control_schemas: 'Bricks element controls',
      shared_control_definitions: 'Shared control definitions',
      bricks_ability_context: 'Page and site context',
      control_value_shapes: 'Control value formats',
      bricks_elements: 'Saved page content',
      design_plan: 'Page design plan',
      reference_visual_brief: 'Image analysis',
      request: 'Your prompt',
      document: 'Page information',
      responsive_breakpoints: 'Responsive breakpoints',
      reference_image_note: 'Image guidance',
    };
    for (const line of summary.split('\n')) {
      const match = line.match(
        /^([^:]+): (.+); ([\d.]+) KB text( \+ image)?; ([\d.]+)s/
      );
      if (match) {
        const tokens = match[2].match(
          /^([\d\s,.\u00a0\u202f]+) input \/ ([\d\s,.\u00a0\u202f]+) output tokens$/
        );
        const attempt = match[1].match(/^proposal-(\d+)$/);
        const thinking = line.match(
          /thinking tokens reported: ([\d\s,.\u00a0\u202f]+)/
        );
        let name =
          match[1] === 'planning'
            ? 'Design planning'
            : match[1] === 'image-analysis'
              ? 'Image analysis'
              : match[1];
        if (attempt) {
          name =
            Number(attempt[1]) === 1
              ? 'Design generation'
              : `Correction ${Number(attempt[1]) - 1}`;
        }
        calls.push({
          name,
          input: tokens ? Number(tokens[1].replace(/\D/g, '')) : null,
          output: tokens ? Number(tokens[2].replace(/\D/g, '')) : null,
          size: Number(match[3]),
          image: Boolean(match[4]),
          seconds: Number(match[5]),
          thinking: thinking ? Number(thinking[1].replace(/\D/g, '')) : null,
        });
      }
      if (line.startsWith('Proposal context blocks (before corrections): ')) {
        const pattern = /([a-z_]+): ([\d.]+) KB/g;
        let block;
        while ((block = pattern.exec(line)) !== null) {
          blocks.push({
            name: labels[block[1]] || block[1].replace(/_/g, ' '),
            size: Number(block[2]),
          });
        }
      }
    }
    if (!calls.length) {
      return `<details class="mjc-proposal-usage"><summary>AI usage details</summary><div class="mjc-proposal-usage-body mjc-proposal-usage-legacy">${escapeHtml(summary)}</div></details>`;
    }
    const reported = calls.filter(
      (call) => call.input !== null && call.output !== null
    );
    const number = (value) =>
      Number.isFinite(value) ? value.toLocaleString() : 'Unavailable';
    const input = reported.length
      ? reported.reduce((total, call) => total + call.input, 0)
      : null;
    const output = reported.length
      ? reported.reduce((total, call) => total + call.output, 0)
      : null;
    const partial = reported.length > 0 && reported.length < calls.length;
    const metric = (label, value) =>
      `<div class="mjc-proposal-usage-metric"><span>${label}</span><strong>${value}</strong></div>`;
    const rows = calls
      .map(
        (call, index) => `
      <li class="mjc-proposal-usage-call">
        <div class="mjc-proposal-usage-call-heading">
          <strong>${index + 1}. ${escapeHtml(call.name)}</strong><span>${call.seconds.toFixed(1)}s</span>
        </div>
        <dl>
          <div><dt>Input tokens</dt><dd>${number(call.input)}</dd></div>
          <div><dt>Output tokens</dt><dd>${number(call.output)}</dd></div>
        </dl>
        <small>${call.size.toLocaleString()} KB of text${call.image ? ' · Includes a reference image' : ''}</small>
        ${call.thinking > 0 ? `<small>Thinking tokens reported: ${number(call.thinking)}</small>` : ''}
      </li>`
      )
      .join('');
    const totalSize = blocks.reduce((total, block) => total + block.size, 0);
    blocks.sort((a, b) => b.size - a.size);
    const context = blocks.length
      ? `<details class="mjc-proposal-usage-context"><summary>What was sent to the AI?</summary><div class="mjc-proposal-usage-context-body"><p>Largest text components in the design request. Sizes are not token counts.</p>${blocks.map((block) => `<div class="mjc-proposal-usage-block"><div><span>${escapeHtml(block.name)}</span><strong>${block.size.toFixed(1)} KB</strong></div><div class="mjc-proposal-usage-bar" aria-hidden="true"><span style="width:${Math.max(1, Math.min(100, (block.size / totalSize) * 100)).toFixed(1)}%"></span></div></div>`).join('')}</div></details>`
      : '';
    return `<details class="mjc-proposal-usage"><summary><span>AI usage</span><span class="mjc-proposal-usage-count">${calls.length} ${calls.length === 1 ? 'request' : 'requests'}</span></summary><div class="mjc-proposal-usage-body"><div class="mjc-proposal-usage-totals">${metric('Input tokens', number(input))}${metric('Output tokens', number(output))}</div><p class="mjc-proposal-usage-caption">${partial ? 'Partial totals — some requests did not report usage.' : reported.length ? 'Provider-reported totals for this generation.' : 'The provider did not report token usage.'}</p><h4>Request breakdown</h4><ol class="mjc-proposal-usage-calls">${rows}</ol>${calls.some((call) => call.name.startsWith('Correction')) ? '<p class="mjc-proposal-usage-caption">Corrections are additional AI requests made to resolve validation issues.</p>' : ''}${context}<div class="mjc-proposal-usage-note">Input tokens measure what the AI received; output tokens measure what it returned. These numbers are usage, not a price or remaining quota. Thinking-token accounting varies by provider. Text sizes exclude image data and provider formatting.</div></div></details>`;
  }
  function requestUsageSummary(usage) {
    if (!usage || !Array.isArray(usage.calls) || !usage.calls.length) {
      return '';
    }
    let input = 0;
    let output = 0;
    let known = 0;
    const lines = usage.calls.map((call) => {
      const reported =
        Number.isFinite(call.input) && Number.isFinite(call.output);
      if (reported) {
        input += call.input;
        output += call.output;
        known += 1;
      }
      const tokens = reported
        ? `${call.input.toLocaleString()} input / ${call.output.toLocaleString()} output tokens`
        : 'token usage unavailable';
      const thinking = Number.isFinite(call.thinking)
        ? `; thinking tokens reported: ${call.thinking.toLocaleString()} (provider accounting varies)`
        : '';
      return `${call.stage}: ${tokens}; ${Math.ceil(call.text_bytes / 1024)} KB text${call.has_image ? ' + image' : ''}; ${call.seconds}s${thinking}`;
    });
    const totals = known
      ? `Reported totals${known < usage.calls.length ? ' (partial)' : ''}: ${input.toLocaleString()} input / ${output.toLocaleString()} output tokens`
      : 'Provider token totals unavailable';
    lines.push(
      `${totals} across ${usage.calls.length} calls. Text size excludes images and provider formatting. Provider usage may include thinking tokens; these are not added again.`
    );
    if (usage.context_blocks) {
      const blocks = Object.entries(usage.context_blocks)
        .filter(([, bytes]) => Number.isFinite(bytes) && bytes >= 1024)
        .sort((a, b) => b[1] - a[1])
        .map(([name, bytes]) => `${name}: ${(bytes / 1024).toFixed(1)} KB`);
      if (blocks.length) {
        lines.push(
          `Proposal context blocks (before corrections): ${blocks.join('; ')}.`
        );
      }
    }
    return lines.join('\n');
  }
  function setBusy(value) {
    if (value) {
      hideTooltip();
    }
    state.busy = Boolean(value);
    captureButton.disabled = state.busy || !historyReady;
    clearPageButton.disabled = state.busy;
    captureButton.setAttribute('aria-busy', state.busy ? 'true' : 'false');
    captureButton.setAttribute(
      'aria-label',
      state.busy ? 'Please wait' : 'Capture latest saved version'
    );
    captureButton.title = state.busy
      ? 'Please wait…'
      : 'Capture latest saved version';
    updateGenerateButton();
    generateButton.textContent = state.busy
      ? 'Working…'
      : 'Generate design proposal';
    stopButton.hidden = !state.generationController;
  }
  function selectedModelSupportsImage() {
    return $('[data-model]').selectedOptions[0]?.dataset.supportsImage === '1';
  }
  function updateGenerateButton() {
    generateButton.disabled =
      state.busy ||
      !historyReady ||
      state.imageLoading ||
      !state.snapshot ||
      !state.model ||
      (Boolean(state.image) && !selectedModelSupportsImage());
    $('[data-image-button]').disabled = state.busy || state.imageLoading;
  }
  function renderAttachment() {
    attachment.replaceChildren();
    attachment.hidden = !state.image && !state.imageLoading;
    if (state.imageLoading) {
      attachment.textContent = 'Reading reference image…';
      updateGenerateButton();
      return;
    }
    if (!state.image) {
      updateGenerateButton();
      return;
    }
    const thumbnail = document.createElement('img');
    thumbnail.src = state.image.dataUrl;
    thumbnail.alt = 'Attached design reference';
    const details = document.createElement('span');
    details.className = 'mjc-proposal-attachment-details';
    details.textContent = state.image.name;
    const remove = document.createElement('button');
    remove.type = 'button';
    remove.textContent = 'Remove';
    remove.setAttribute(
      'aria-label',
      `Remove reference image ${state.image.name}`
    );
    remove.addEventListener('click', clearReferenceImage);
    attachment.append(thumbnail, details, remove);
    updateGenerateButton();
  }
  function clearReferenceImage() {
    state.imageReadToken += 1;
    state.image = null;
    state.imageLoading = false;
    imageInput.value = '';
    renderAttachment();
  }
  async function clearPagePanelData() {
    if (state.busy) {
      return;
    }
    const confirmed = await showModal(
      'Delete this page’s proposals and panel data?',
      'This permanently deletes your private proposals, preview pages, recovery backups, and WordPress chat and Activity history for this Bricks page. Restore will no longer be available for those backups. It also clears the captured version, prompt, and reference image in this editor. The saved Bricks page itself will not change.',
      'Delete page data'
    );
    if (!confirmed || state.busy) {
      return;
    }

    setBusy(true);
    clearPageButton.classList.add('is-clearing');
    clearPageButton.setAttribute('aria-busy', 'true');
    setStatus('Deleting this page’s private records and WordPress chat…');
    renderMessages();
    try {
      await historyLoadPromise;
      await historySaveQueue.catch(() => {});
      const [result] = await Promise.all([
        request(`${cfg.studioRestUrl}page-records`, 'DELETE', {
          post_id: cfg.postId,
        }),
        new Promise((resolve) => window.setTimeout(resolve, 350)),
      ]);
      if (!result || result.cleared !== true) {
        throw new Error(
          'WordPress did not confirm that the private records were deleted.'
        );
      }
      try {
        localStorage.removeItem(historyKey);
        sessionStorage.removeItem(sessionKey);
      } catch (error) {
        /* Old browser copies are no longer used by the panel. */
      }
      state.history = [];
      chatSaveEvents.length = 0;
      historySaveFailed = false;
      chatSaveNotice.hidden = true;
      chatSaveReason.textContent = '';
      chatSaveAnnouncement.textContent = '';
      historyReady = true;
      state.snapshot = null;
      state.proposal = null;
      state.previewAvailability = {};
      state.recoveryAvailability = {};
      state.lastBackup = 0;
      state.loadingNode = null;
      prompt.value = '';
      captureButton.classList.remove('is-captured');
      clearReferenceImage();
      renderMessages();
      setStatus(
        'This page’s private records and WordPress chat were cleared. Capture the latest saved version to start again.'
      );
    } catch (error) {
      state.previewAvailability = {};
      state.recoveryAvailability = {};
      setStatus(
        error.message ||
          'Could not delete this page’s private records or chat. Try again.',
        true
      );
      refreshProposalAvailabilityForHistory();
      refreshRecoveryAvailabilityForHistory();
    } finally {
      setBusy(false);
      clearPageButton.classList.remove('is-clearing');
      clearPageButton.removeAttribute('aria-busy');
      renderMessages();
    }
  }
  clearPageButton.addEventListener('click', clearPagePanelData);
  function attachReferenceImage(file) {
    if (!file || state.busy) {
      return;
    }
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
      setStatus('Choose a JPG, PNG, or WebP reference image.', true);
      return;
    }
    if (file.size > 5 * 1024 * 1024) {
      setStatus('Reference images must be 5 MB or smaller.', true);
      return;
    }
    const readToken = ++state.imageReadToken;
    state.image = null;
    state.imageLoading = true;
    renderAttachment();
    const reader = new FileReader();
    reader.onload = () => {
      if (readToken !== state.imageReadToken) {
        return;
      }
      state.imageLoading = false;
      const dataUrl = String(reader.result || '');
      const match = dataUrl.match(
        /^data:(image\/(?:jpeg|png|webp));base64,([A-Za-z0-9+/=]+)$/
      );
      if (!match) {
        setStatus(
          'Could not read that reference image. Please try another file.',
          true
        );
        renderAttachment();
        return;
      }
      state.image = {
        name: file.name,
        mimeType: match[1],
        base64: match[2],
        dataUrl,
      };
      renderAttachment();
      if (!selectedModelSupportsImage()) {
        setStatus(
          'Choose an image-capable AI model to use this reference.',
          true
        );
      }
    };
    reader.onerror = () => {
      if (readToken !== state.imageReadToken) {
        return;
      }
      state.imageLoading = false;
      setStatus(
        'Could not read that reference image. Please try another file.',
        true
      );
      renderAttachment();
    };
    reader.readAsDataURL(file);
  }
  $('[data-image-button]').addEventListener('click', () => imageInput.click());
  imageInput.addEventListener('change', () => {
    attachReferenceImage(imageInput.files?.[0]);
    imageInput.value = '';
  });
  const hasImageFile = (event) =>
    Array.from(event.dataTransfer?.items || []).some(
      (item) => item.kind === 'file' && item.type.startsWith('image/')
    ) ||
    Array.from(event.dataTransfer?.files || []).some((file) =>
      file.type.startsWith('image/')
    );
  ['dragenter', 'dragover'].forEach((type) =>
    promptDropzone.addEventListener(type, (event) => {
      if (!hasImageFile(event)) {
        return;
      }
      event.preventDefault();
      event.dataTransfer.dropEffect = 'copy';
      promptDropzone.classList.add('is-dragging-image');
    })
  );
  promptDropzone.addEventListener('dragleave', (event) => {
    if (!promptDropzone.contains(event.relatedTarget)) {
      promptDropzone.classList.remove('is-dragging-image');
    }
  });
  promptDropzone.addEventListener('drop', (event) => {
    promptDropzone.classList.remove('is-dragging-image');
    if (!hasImageFile(event)) {
      return;
    }
    event.preventDefault();
    attachReferenceImage(
      Array.from(event.dataTransfer.files || []).find((file) =>
        file.type.startsWith('image/')
      )
    );
  });
  function setStatus(text, isError, extra) {
    const message = String(text || '').trim();
    status.textContent = message;
    status.classList.toggle('is-error', Boolean(isError));
    if (!message) {
      return;
    }
    const previous = state.history[state.history.length - 1];
    const role = isError ? 'error' : 'assistant';
    if (
      previous &&
      previous.role === role &&
      previous.text === message &&
      isActivityMessage(previous)
    ) {
      return;
    }
    addMessage(role, message, { ...extra, activity: true });
  }

  async function loadModels() {
    const select = $('[data-model]');
    try {
      const result = await request(`${cfg.restUrl}models`);
      select.innerHTML = '';
      const saved = result.selected;
      (result.providers || []).forEach((provider) => {
        const group = document.createElement('optgroup');
        group.label = provider.name;
        (provider.models || []).forEach((model) => {
          const option = document.createElement('option');
          option.value = JSON.stringify({
            provider_id: provider.id,
            model_id: model.id,
          });
          option.textContent = model.name;
          option.dataset.supportsImage = model.supports_reference_image
            ? '1'
            : '0';
          if (
            saved &&
            saved.provider_id === provider.id &&
            saved.model_id === model.id
          ) {
            option.selected = true;
          }
          group.append(option);
        });
        if (group.children.length) {
          select.append(group);
        }
      });
      if (!select.options.length) {
        select.innerHTML =
          '<option value="">No compatible model configured</option>';
        select.disabled = true;
        $('[data-settings]').classList.add('mjc-proposal-needs-setup');
        setStatus(cfg.i18n.connectorsMissing, true);
        renderModelPicker();
        return;
      }
      state.model = JSON.parse(select.value);
      updateGenerateButton();
      renderModelPicker();
    } catch (error) {
      select.innerHTML =
        '<option value="">Connect a provider to continue</option>';
      select.disabled = true;
      renderModelPicker();
      setStatus(error.message || cfg.i18n.connectorsMissing, true);
    }
  }

  function renderModelPicker() {
    const select = $('[data-model]');
    const details = document.createElement('details');
    details.className = 'mjc-proposal-model-picker-details';
    const summary = document.createElement('summary');
    const value = document.createElement('span');
    value.className = 'mjc-proposal-model-picker-value';
    const selected = select.selectedOptions[0];
    value.textContent = selected
      ? selected.textContent
      : 'Loading configured models…';
    const arrow = document.createElement('span');
    arrow.className = 'mjc-proposal-model-picker-arrow';
    arrow.setAttribute('aria-hidden', 'true');
    arrow.textContent = '▾';
    summary.setAttribute('aria-label', `AI model: ${value.textContent}`);
    summary.append(value, arrow);
    details.append(summary);
    if (!select.disabled && select.options.length) {
      const list = document.createElement('div');
      list.className = 'mjc-proposal-model-picker-list';
      const search = document.createElement('input');
      search.type = 'search';
      search.className = 'mjc-proposal-model-picker-search';
      search.placeholder = 'Search models…';
      search.setAttribute('aria-label', 'Search AI models');
      search.autocomplete = 'off';
      list.append(search);
      const results = document.createElement('div');
      results.className = 'mjc-proposal-model-picker-results';
      results.setAttribute('role', 'listbox');
      results.setAttribute('aria-label', 'AI models');
      const sections = [];
      Array.from(select.children).forEach((group) => {
        if (group.tagName !== 'OPTGROUP') {
          return;
        }
        const section = document.createElement('div');
        section.className = 'mjc-proposal-model-picker-section';
        const heading = document.createElement('div');
        heading.className = 'mjc-proposal-model-picker-group';
        heading.textContent = group.label;
        section.append(heading);
        Array.from(group.children).forEach((option) => {
          const choice = document.createElement('button');
          choice.type = 'button';
          choice.className = 'mjc-proposal-model-picker-option';
          choice.setAttribute('role', 'option');
          choice.setAttribute(
            'aria-selected',
            String(option.value === select.value)
          );
          choice.textContent = option.textContent;
          choice.dataset.searchText =
            `${group.label} ${option.textContent}`.toLocaleLowerCase();
          choice.addEventListener('click', () => {
            select.value = option.value;
            select.dispatchEvent(new Event('change', { bubbles: true }));
            renderModelPicker();
            modelPicker.querySelector('summary').focus();
          });
          section.append(choice);
        });
        sections.push(section);
        results.append(section);
      });
      const empty = document.createElement('div');
      empty.className = 'mjc-proposal-model-picker-empty';
      empty.textContent = 'No models match your search.';
      empty.hidden = true;
      results.append(empty);
      search.addEventListener('input', () => {
        const query = search.value.trim().toLocaleLowerCase();
        let matches = 0;
        sections.forEach((section) => {
          let groupMatches = 0;
          section
            .querySelectorAll('.mjc-proposal-model-picker-option')
            .forEach((option) => {
              const match = !query || option.dataset.searchText.includes(query);
              option.hidden = !match;
              if (match) {
                groupMatches += 1;
              }
            });
          section.hidden = groupMatches === 0;
          matches += groupMatches;
        });
        empty.hidden = matches > 0;
      });
      details.addEventListener('toggle', () => {
        if (details.open) {
          search.focus();
        }
      });
      list.append(results);
      details.append(list);
    } else {
      summary.setAttribute('aria-disabled', 'true');
      summary.addEventListener('click', (event) => event.preventDefault());
    }
    modelPicker.replaceChildren(details);
  }

  async function captureSnapshot() {
    setBusy(true);
    setStatus('Reading the latest saved Bricks data…');
    try {
      const snapshot = await request(`${cfg.restUrl}document/${cfg.postId}`);
      if (!Array.isArray(snapshot.elements)) {
        throw new Error(
          'Bricks did not return page elements. Check the enabled Bricks AI abilities.'
        );
      }
      state.snapshot = snapshot;
      captureButton.classList.add('is-captured');
      updateGenerateButton();
      setStatus('');
      setStatus(
        'Latest saved Bricks version captured. Unsaved editor changes are not included.'
      );
    } catch (error) {
      state.snapshot = null;
      captureButton.classList.remove('is-captured');
      generateButton.disabled = true;
      setStatus(error.message, true);
    } finally {
      setBusy(false);
      renderMessages();
    }
  }

  async function generateProposal(text) {
    if (!state.snapshot) {
      setStatus('Capture the latest saved page version first.', true);
      return;
    }
    const model = state.model;
    if (!model) {
      setStatus(cfg.i18n.connectorsMissing, true);
      return;
    }
    if (state.imageLoading) {
      setStatus('Wait for the reference image to finish loading.', true);
      return;
    }
    if (state.image && !selectedModelSupportsImage()) {
      setStatus(
        'Choose an image-capable AI model to use this reference.',
        true
      );
      return;
    }
    const referenceImage = state.image;
    const pageWideRequest =
      /\b(?:full|whole|entire|complete)(?:\s+[a-z-]+){0,3}\s+(?:page|website|homepage)\b|\bfrom\s+top\s+to\s+bottom\b|\b(?:design|redesign|build|create)\s+(?:(?:a|the|this)\s+)?(?:page|website|homepage)\s+from\s+scratch\b/i.test(
        text
      );
    const controller = new AbortController();
    const requestId = Array.from(
      crypto.getRandomValues(new Uint32Array(4)),
      (value) => value.toString(16).padStart(8, '0')
    ).join('');
    state.generationController = controller;
    state.generationRequestId = requestId;
    setBusy(true);
    addMessage(
      'user',
      referenceImage ? `${text}\nReference image: ${referenceImage.name}` : text
    );
    prompt.value = '';
    setStatus(
      pageWideRequest
        ? 'Planning the full page, then generating its Bricks proposal…'
        : referenceImage
          ? 'Analyzing the reference and generating a proposal…'
          : 'Generating a proposal from the captured saved page…'
    );
    const startedAt = performance.now();
    state.loadingNode = document.createElement('article');
    state.loadingNode.className = 'mjc-proposal-generation-loading';
    state.loadingNode.setAttribute('role', 'status');
    state.loadingNode.innerHTML = `<span class="mjc-proposal-ai-avatar" aria-hidden="true">✦</span><span data-loading-text>${pageWideRequest ? 'Planning your page design' : referenceImage ? 'Studying your reference image' : 'Working on your design'}</span><span class="mjc-proposal-loading-dots" aria-hidden="true"><i></i><i></i><i></i></span>`;
    const loadingText = state.loadingNode.querySelector('[data-loading-text]');
    const loadingTimer = window.setInterval(() => {
      const elapsed = Math.floor((performance.now() - startedAt) / 1000);
      loadingText.textContent = `${pageWideRequest ? 'Planning and building your page' : referenceImage ? 'Analyzing reference and designing' : 'Waiting for the AI provider'} · ${elapsed} seconds elapsed`;
    }, 30000);
    renderMessages();
    let generationUsage = '';
    try {
      const generated = await request(
        `${cfg.restUrl}generate`,
        'POST',
        {
          post_id: cfg.postId,
          request_id: requestId,
          prompt: text,
          model,
          elements: state.snapshot.elements,
          hash: state.snapshot.hash,
          bricks_hash: state.snapshot.bricks_hash,
          image: referenceImage
            ? {
                mime_type: referenceImage.mimeType,
                data: referenceImage.base64,
              }
            : null,
        },
        { signal: controller.signal }
      );
      if (controller.signal.aborted) {
        throw new DOMException('Generation stopped.', 'AbortError');
      }
      state.generationController = null;
      stopButton.hidden = true;
      generationUsage = requestUsageSummary(generated.usage);
      const elapsedSeconds = (performance.now() - startedAt) / 1000;
      const elapsed =
        elapsedSeconds < 1
          ? 'less than a second'
          : `${elapsedSeconds.toFixed(elapsedSeconds < 10 ? 1 : 0)} seconds`;
      if (
        generated.no_changes ||
        !Array.isArray(generated.operations) ||
        generated.operations.length === 0
      ) {
        state.loadingNode = null;
        clearReferenceImage();
        addMessage(
          'assistant',
          generated.summary ||
            'The AI returned no editable Bricks changes. Try describing the specific section or design outcome you want.',
          { elapsed, usageSummary: requestUsageSummary(generated.usage) }
        );
        setStatus('');
        return;
      }
      const saved = await request(`${cfg.studioRestUrl}proposal`, 'POST', {
        post_id: cfg.postId,
        elements: state.snapshot.elements,
        hash: state.snapshot.hash,
        bricks_hash: state.snapshot.bricks_hash,
        operations: generated.operations,
        summary: generated.summary,
      });
      state.proposal = saved;
      state.loadingNode = null;
      clearReferenceImage();
      addMessage(
        'assistant',
        saved.summary || 'Your design proposal is ready to review.',
        {
          preview: saved.preview_url,
          proposalId: saved.id,
          elapsed,
          usageSummary: requestUsageSummary(generated.usage),
        }
      );
      refreshProposalAvailability(saved.id);
      state.snapshot = null;
      captureButton.classList.remove('is-captured');
      generateButton.disabled = true;
      setStatus(
        'Proposal ready. Review the preview, then return here to apply it.'
      );
    } catch (error) {
      state.loadingNode = null;
      renderMessages();
      if (controller.signal.aborted) {
        let confirmed = false;
        try {
          confirmed = await state.stopPromise;
        } catch (stopError) {
          confirmed = false;
        }
        setStatus(
          confirmed
            ? 'Generation stopped. A provider request already in progress may still finish and count toward usage.'
            : 'Stopped waiting in this panel. The server could not confirm cancellation; an AI request may still finish and count toward usage.',
          !confirmed
        );
      } else if (error.code === 'mjcdesigns_ai_generation_stopped') {
        setStatus(error.message);
      } else if (error.status === 409) {
        state.snapshot = null;
        captureButton.classList.remove('is-captured');
        generateButton.disabled = true;
        setStatus(
          'The saved page changed after capture. Capture the latest saved version again.',
          true
        );
      } else {
        setStatus(error.message, true, {
          usageSummary: requestUsageSummary(error.usage) || generationUsage,
          timeout: error.code === 'mjcdesigns_ai_provider_timeout',
          retryPrompt: text,
        });
      }
      prompt.value = text;
    } finally {
      window.clearInterval(loadingTimer);
      state.generationController = null;
      state.generationRequestId = '';
      state.stopPromise = null;
      stopButton.hidden = true;
      stopButton.disabled = false;
      stopButton.textContent = 'Stop generating';
      setBusy(false);
      renderMessages();
    }
  }

  function updateProposalMessage(id, changes) {
    const item = state.history.find(
      (entry) => entry.extra && absInt(entry.extra.proposalId) === absInt(id)
    );
    if (!item) {
      return;
    }
    item.extra = Object.assign({}, item.extra, changes);
    if (changes.applied || changes.rejected) {
      delete item.extra.preview;
      state.previewAvailability[absInt(id)] = false;
    }
    saveHistory();
    renderMessages();
  }

  function refreshProposalAvailability(id) {
    id = absInt(id);
    if (!id) {
      return Promise.resolve(false);
    }
    if (!proposalStatusRequests.has(id)) {
      proposalStatusRequests.set(
        id,
        fetchProposalAvailability(id).finally(() =>
          proposalStatusRequests.delete(id)
        )
      );
    }
    return proposalStatusRequests.get(id);
  }
  function showProposalAvailabilityError(availability) {
    if (availability === null) {
      setStatus(
        'The preview for this proposal could not be checked, so no action was taken. Another editor may be saving this page, or the connection may be interrupted. Try again after checking the latest saved page.',
        true
      );
      return;
    }
    setStatus(
      "This proposal's private preview may have expired, been replaced, or been removed. Its actions are disabled. If another editor saved this page, review the latest saved design and capture it before generating a new proposal.",
      true
    );
  }
  async function fetchProposalAvailability(id) {
    id = absInt(id);
    if (!id) {
      return;
    }
    try {
      const result = await request(
        `${cfg.studioRestUrl}proposal/${id}/status?post_id=${encodeURIComponent(cfg.postId)}`
      );
      state.previewAvailability[id] = Boolean(result.available);
      if (result.applied) {
        updateProposalMessage(id, { applied: true });
      } else if (!result.available) {
        const item = state.history.find(
          (entry) => entry.extra && absInt(entry.extra.proposalId) === id
        );
        if (item && item.extra) {
          item.extra.previewUnavailable = true;
        }
        saveHistory();
      }
    } catch (error) {
      state.previewAvailability[id] = null;
    }
    renderMessages();
    return state.previewAvailability[id];
  }

  function refreshProposalAvailabilityForHistory() {
    const ids = [
      ...new Set(
        state.history
          .filter(
            (item) =>
              item.extra &&
              item.extra.proposalId &&
              !item.extra.applied &&
              !item.extra.rejected
          )
          .map((item) => absInt(item.extra.proposalId))
          .filter(Boolean)
      ),
    ];
    ids.forEach((id) => {
      if (
        state.previewAvailability[id] === undefined ||
        state.previewAvailability[id] === null
      ) {
        refreshProposalAvailability(id);
      }
    });
  }

  function refreshActiveProposalPreviews() {
    Object.keys(state.previewAvailability).forEach((id) => {
      if (
        state.previewAvailability[id] === true ||
        state.previewAvailability[id] === null
      ) {
        refreshProposalAvailability(id);
      }
    });
  }

  function refreshActiveRecoveries() {
    Object.keys(state.recoveryAvailability).forEach((id) => {
      if (state.recoveryAvailability[id] === true) {
        refreshRecoveryAvailability(id);
      }
    });
  }

  function refreshRecoveryAvailability(id) {
    id = absInt(id);
    if (!id) {
      return Promise.resolve(false);
    }
    if (!recoveryStatusRequests.has(id)) {
      recoveryStatusRequests.set(
        id,
        fetchRecoveryAvailability(id).finally(() =>
          recoveryStatusRequests.delete(id)
        )
      );
    }
    return recoveryStatusRequests.get(id);
  }
  async function fetchRecoveryAvailability(id) {
    id = absInt(id);
    if (!id) {
      return false;
    }
    try {
      const result = await request(
        `${cfg.studioRestUrl}recovery/${id}/status?post_id=${encodeURIComponent(cfg.postId)}`
      );
      state.recoveryAvailability[id] = Boolean(result.available);
    } catch (error) {
      state.recoveryAvailability[id] = false;
    }
    renderMessages();
    return state.recoveryAvailability[id] === true;
  }

  function refreshRecoveryAvailabilityForHistory() {
    const ids = [
      ...new Set(
        state.history
          .filter(
            (item) => item.extra && item.extra.backupId && !item.extra.restored
          )
          .map((item) => absInt(item.extra.backupId))
          .filter(Boolean)
      ),
    ];
    ids.forEach((id) => {
      if (state.recoveryAvailability[id] === undefined) {
        refreshRecoveryAvailability(id);
      }
    });
  }

  async function applyProposal(id, overwrite, confirmed) {
    if (state.busy) {
      return;
    }
    if (!confirmed) {
      const availability = await refreshProposalAvailability(id);
      if (availability !== true) {
        showProposalAvailabilityError(availability);
        return;
      }
      const accepted = await showModal(
        'Apply this design proposal?',
        'This will replace the saved Bricks design with the reviewed proposal. The current saved design will be backed up for recovery. Refresh the Bricks editor after applying to load the changes.',
        'Apply proposal'
      );
      if (!accepted) {
        return;
      }
    }
    const availability = await refreshProposalAvailability(id);
    if (availability !== true) {
      showProposalAvailabilityError(availability);
      return;
    }
    const data = {
      post_id: cfg.postId,
      proposal_id: id,
      overwrite: Boolean(overwrite),
    };
    setBusy(true);
    state.loadingNode = document.createElement('article');
    state.loadingNode.className = 'mjc-proposal-generation-loading';
    state.loadingNode.setAttribute('role', 'status');
    state.loadingNode.innerHTML =
      '<span class="mjc-proposal-ai-avatar" aria-hidden="true">✦</span><span>Applying your design</span><span class="mjc-proposal-loading-dots" aria-hidden="true"><i></i><i></i><i></i></span>';
    renderMessages();
    try {
      const result = await request(
        `${cfg.studioRestUrl}proposal/apply`,
        'POST',
        data
      );
      state.lastBackup = result.backup_id;
      updateProposalMessage(id, { applied: true });
      addMessage(
        'assistant',
        'Design applied to the saved page. Use Refresh page below to load the updated design. The previous saved design is available to restore for 30 days.',
        { backupId: result.backup_id }
      );
      refreshRecoveryAvailability(result.backup_id);
      setStatus('Design applied. Use Refresh page to see the changes.');
      if (result.cleanup_warning) {
        setStatus(result.cleanup_warning);
      }
    } catch (error) {
      if (
        error.status === 409 &&
        error.code === 'mjc_proposal_page_changed' &&
        !overwrite
      ) {
        state.loadingNode = null;
        setBusy(false);
        renderMessages();
        const accepted = await showModal(
          'This page has changed since the proposal was generated.',
          'Another editor or browser session may have saved this page. Applying this proposal now would replace those newer saved changes. Cancel to review the latest page and generate a new proposal, or choose Overwrite if you intend to replace them. Unsaved Bricks editor changes are not included.',
          'Overwrite latest saved page'
        );
        if (accepted) {
          await applyProposal(id, true, true);
        }
        return;
      }
      if (error.code === 'mjc_proposal_already_applied') {
        updateProposalMessage(id, { applied: true });
      }
      if (
        [
          'bricks_conflict_document_digest_mismatch',
          'bricks_conflict_document_write_conflict',
        ].includes(error.code)
      ) {
        setStatus(
          'Another save changed this page while your proposal was being applied, so this proposal was not saved. Review the latest saved design, capture it, and generate a new proposal before trying again.',
          true
        );
        return;
      }
      if (error.code === 'bricks_locked_by_other_user') {
        setStatus(
          'Another editor has the Bricks editing lock for this page, so this proposal was not applied. Wait for them to finish, then review the latest saved design before trying again.',
          true
        );
        return;
      }
      setStatus(error.message, true);
    } finally {
      state.loadingNode = null;
      setBusy(false);
      renderMessages();
    }
  }

  async function rejectProposal(id, confirmed) {
    id = absInt(id);
    if (!id || state.rejectingProposalId) {
      return;
    }
    if (!confirmed) {
      const availability = await refreshProposalAvailability(id);
      if (availability !== true) {
        showProposalAvailabilityError(availability);
        return;
      }
      const accepted = await showModal(
        'Reject this design proposal?',
        'This removes the proposal and its private preview. You will no longer be able to review or apply this design.',
        'Reject proposal'
      );
      if (!accepted) {
        return;
      }
    }
    const availability = await refreshProposalAvailability(id);
    if (availability !== true) {
      showProposalAvailabilityError(availability);
      return;
    }
    state.rejectingProposalId = id;
    renderMessages();
    setStatus('Removing the proposal and its private preview…');
    try {
      await request(`${cfg.studioRestUrl}proposal/${id}`, 'DELETE', {
        post_id: cfg.postId,
      });
      state.rejectingProposalId = 0;
      updateProposalMessage(id, { rejected: true });
      setStatus('Proposal rejected. Its private preview was removed.');
    } catch (error) {
      state.rejectingProposalId = 0;
      renderMessages();
      setStatus(error.message || 'The proposal could not be removed.', true);
    }
  }

  async function restoreBackup(id) {
    id = absInt(id);
    if (!(await refreshRecoveryAvailability(id))) {
      setStatus('This recovery record is no longer available.', true);
      return;
    }
    const accepted = await showModal(
      'Restore the previous saved design?',
      'This replaces the current saved Bricks design with the backup made before the AI proposal was applied. It will stop if the page has changed since that apply.',
      'Restore previous design'
    );
    if (!accepted) {
      return;
    }
    if (!(await refreshRecoveryAvailability(id))) {
      setStatus('This recovery record is no longer available.', true);
      return;
    }
    try {
      await request(`${cfg.studioRestUrl}recovery/${id}`, 'POST', {
        post_id: cfg.postId,
      });
      state.recoveryAvailability[id] = false;
      const item = state.history.find(
        (entry) => entry.extra && absInt(entry.extra.backupId) === id
      );
      if (item) {
        item.extra.restored = true;
        saveHistory();
        renderMessages();
      }
      setStatus(
        'Previous saved design restored. Refresh Bricks to load it.',
        false,
        { restoreNotice: true }
      );
    } catch (error) {
      setStatus(error.message, true);
    }
  }

  launcher.addEventListener('click', () => {
    if (state.skipLauncherClick) {
      state.skipLauncherClick = false;
      return;
    }
    if (panel.hidden) {
      openPanel();
    } else {
      minimizePanel();
    }
  });
  $('[data-close]').addEventListener('click', minimizePanel);
  captureButton.addEventListener('click', captureSnapshot);
  stopButton.addEventListener('click', () => {
    const controller = state.generationController;
    if (!controller || controller.signal.aborted) {
      return;
    }
    stopButton.disabled = true;
    stopButton.textContent = 'Stopping…';
    state.stopPromise = request(`${cfg.restUrl}generate/stop`, 'POST', {
      post_id: cfg.postId,
      request_id: state.generationRequestId,
    }).then(
      () => true,
      () => false
    );
    controller.abort();
  });
  $('[data-form]').addEventListener('submit', async (event) => {
    event.preventDefault();
    const text = prompt.value.trim();
    if (!text || !state.snapshot || state.busy || state.imageLoading) {
      return;
    }
    if (state.image && !selectedModelSupportsImage()) {
      setStatus(
        'Choose an image-capable AI model to use this reference.',
        true
      );
      return;
    }
    const accepted = await showModal(
      'Generate a design proposal?',
      'The proposal will use the latest saved version captured for this page. Any unsaved Bricks editor changes will not be included. Save in Bricks first if you want those edits included.',
      'Proceed to generate'
    );
    if (accepted) {
      await generateProposal(text);
    }
  });
  messages.addEventListener('click', (event) => {
    const activityLink = event.target.closest('[data-activity-entry]');
    if (activityLink) {
      activityWindow.open(activityLink.dataset.activityEntry);
      return;
    }
    const button = event.target.closest('[data-retry-generation]');
    if (!button || !state.snapshot || state.busy) {
      return;
    }
    const entry = state.history[Number(button.dataset.retryGeneration)];
    if (
      !entry ||
      !entry.extra ||
      !entry.extra.timeout ||
      !entry.extra.retryPrompt
    ) {
      return;
    }
    prompt.value = entry.extra.retryPrompt;
    $('[data-form]').requestSubmit();
  });
  root.querySelectorAll('[data-preset]').forEach((button) =>
    button.addEventListener('click', () => {
      if (state.busy) {
        return;
      }
      prompt.value = button.dataset.preset;
      prompt.focus();
    })
  );
  $('[data-model]').addEventListener('change', async (event) => {
    try {
      state.model = JSON.parse(event.target.value);
      updateGenerateButton();
      await request(`${cfg.restUrl}model-preference`, 'POST', state.model);
      if (state.image && !selectedModelSupportsImage()) {
        setStatus(
          'Choose an image-capable AI model to use this reference.',
          true
        );
      } else {
        setStatus('AI model preference saved for this user.');
      }
      renderModelPicker();
    } catch (error) {
      setStatus(error.message, true);
    }
  });
  const themeMenu = $('[data-theme-menu]');
  const themeNames = {
    purple: 'Classic Purple',
    ocean: 'Ocean Blue',
    forest: 'Forest Green',
    'strawberry-milk': 'Strawberry Milk',
    'saffron-yellow': 'Saffron Yellow',
    'lilac-mist': 'Lilac Mist',
  };
  const themeColors = {
    purple: '#5f41b0',
    ocean: '#256bc1',
    forest: '#218252',
    'strawberry-milk': '#b74370',
    'saffron-yellow': '#f4c73a',
    'lilac-mist': '#f4eeff',
  };
  const themeHeading = document.createElement('strong');
  themeHeading.className = 'mjc-proposal-theme-menu-title';
  themeHeading.textContent = 'Color theme';
  const themeNote = document.createElement('p');
  themeNote.className = 'mjc-proposal-theme-menu-note';
  themeNote.textContent = 'Saved to your WordPress account.';
  themeMenu.append(themeHeading, themeNote);
  themes.forEach((theme) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.dataset.themeChoice = theme;
    const swatch = document.createElement('span');
    swatch.className = 'mjc-proposal-theme-swatch';
    swatch.style.backgroundColor = themeColors[theme];
    swatch.setAttribute('aria-hidden', 'true');
    const name = document.createElement('span');
    name.className = 'mjc-proposal-theme-name';
    name.textContent = themeNames[theme];
    const check = document.createElement('img');
    check.className = 'mjc-proposal-theme-check';
    check.src = `${cfg.iconsUrl}check.svg`;
    check.alt = '';
    button.append(swatch, name, check);
    button.addEventListener('click', async () => {
      root.className = `mjc-proposal-studio mjc-proposal-theme-${theme}`;
      state.theme = theme;
      try {
        await request(`${cfg.restUrl}theme-preference`, 'POST', { theme });
      } catch (error) {
        addMessage('error', `The theme could not be saved: ${error.message}`);
      }
      themeMenu.querySelectorAll('[data-theme-choice]').forEach((choice) => {
        const active = choice.dataset.themeChoice === theme;
        choice.setAttribute('aria-pressed', String(active));
        choice.setAttribute(
          'aria-label',
          `${themeNames[choice.dataset.themeChoice]}${active ? ', selected' : ''}`
        );
        choice.querySelector('.mjc-proposal-theme-check').hidden = !active;
      });
      $('[data-theme]').setAttribute(
        'data-mjcps-tooltip',
        `Color theme: ${themeNames[theme]}`
      );
      themeMenu.hidden = true;
      $('[data-theme]').setAttribute('aria-expanded', 'false');
    });
    button.setAttribute('aria-pressed', String(theme === state.theme));
    button.setAttribute(
      'aria-label',
      `${themeNames[theme]}${theme === state.theme ? ', selected' : ''}`
    );
    check.hidden = theme !== state.theme;
    themeMenu.append(button);
  });
  $('[data-theme]').setAttribute('aria-expanded', 'false');
  $('[data-theme]').setAttribute(
    'data-mjcps-tooltip',
    `Color theme: ${themeNames[state.theme]}`
  );
  $('[data-theme]').addEventListener('click', () => {
    themeMenu.hidden = !themeMenu.hidden;
    $('[data-theme]').setAttribute('aria-expanded', String(!themeMenu.hidden));
    if (!themeMenu.hidden) {
      abilitiesPanel.hidden = true;
      abilitiesToggle.setAttribute('aria-expanded', 'false');
    }
    if (!themeMenu.hidden) {
      themeMenu.querySelector(`[data-theme-choice="${state.theme}"]`)?.focus();
    }
  });
  document.addEventListener('pointerdown', (event) => {
    if (
      !themeMenu.hidden &&
      !themeMenu.contains(event.target) &&
      !event.target.closest('[data-theme]')
    ) {
      themeMenu.hidden = true;
      $('[data-theme]').setAttribute('aria-expanded', 'false');
    }
  });
  chat.addEventListener('click', (event) => {
    if (state.busy) {
      return;
    }
    const apply = event.target.closest('[data-apply]');
    const reject = event.target.closest('[data-reject]');
    const restore = event.target.closest('[data-restore]');
    const refresh = event.target.closest('[data-refresh-editor]');
    const changes = event.target.closest('[data-change-review]');
    if (changes && !changes.disabled) {
      hideTooltip();
      changeReviewWindow.open(absInt(changes.dataset.changeReview), changes);
    }
    if (apply) {
      applyProposal(absInt(apply.dataset.apply), false);
    }
    if (reject) {
      rejectProposal(absInt(reject.dataset.reject), false);
    }
    if (restore) {
      restoreBackup(absInt(restore.dataset.restore));
    }
    if (refresh) {
      window.location.reload();
    }
  });

  const launcherPositionKey = `mjc-proposal-studio-launcher:${location.origin}`;
  function clampLauncherPosition(left, top) {
    const rect = launcher.getBoundingClientRect();
    return {
      left: Math.max(10, Math.min(window.innerWidth - rect.width - 10, left)),
      top: Math.max(10, Math.min(window.innerHeight - rect.height - 10, top)),
    };
  }
  function setLauncherPosition(left, top, persist) {
    const position = clampLauncherPosition(left, top);
    launcher.style.left = `${position.left}px`;
    launcher.style.top = `${position.top}px`;
    launcher.style.right = 'auto';
    launcher.style.bottom = 'auto';
    if (persist) {
      try {
        localStorage.setItem(launcherPositionKey, JSON.stringify(position));
      } catch (error) {
        /* Default positioning remains available. */
      }
    }
  }
  function keepLauncherInViewport() {
    if (launcher.hidden) {
      return;
    }
    const rect = launcher.getBoundingClientRect();
    setLauncherPosition(rect.left, rect.top, true);
  }
  function clampPanelPosition(left, top) {
    const rect = panel.getBoundingClientRect();
    return {
      left: Math.max(10, Math.min(window.innerWidth - rect.width - 10, left)),
      top: Math.max(10, Math.min(window.innerHeight - rect.height - 10, top)),
    };
  }
  function setPanelPosition(left, top) {
    const position = clampPanelPosition(left, top);
    panel.style.left = `${position.left}px`;
    panel.style.top = `${position.top}px`;
    panel.style.right = 'auto';
    panel.style.bottom = 'auto';
  }
  function placePanelByLauncher() {
    const anchor = launcher.getBoundingClientRect();
    const panelRect = panel.getBoundingClientRect();
    let left = anchor.left;
    if (left + panelRect.width > window.innerWidth - 10) {
      left = anchor.right - panelRect.width;
    }
    let top = anchor.top - panelRect.height - 12;
    if (top < 10) {
      top = anchor.bottom + 12;
    }
    setPanelPosition(left, top);
  }
  function openPanel() {
    keepLauncherInViewport();
    panel.hidden = false;
    composer.hidden = false;
    placePanelByLauncher();
    launcher.hidden = true;
    launcher.setAttribute('aria-expanded', 'true');
    setComposerHeight(state.composerHeight);
    prompt.focus({ preventScroll: true });
    chat.scrollTop = chat.scrollHeight;
    window.requestAnimationFrame(() => {
      if (!panel.hidden) {
        chat.scrollTop = chat.scrollHeight;
      }
    });
  }
  function minimizePanel() {
    hideTooltip();
    if (!$('[data-modal]').hidden) {
      $('[data-modal-cancel]').click();
    }
    panel.hidden = true;
    if (!activityWindow.surface.hidden) {
      activityWindow.close(false);
    }
    if (!changeReviewWindow.surface.hidden) {
      changeReviewWindow.close(false);
    }
    if (composer.classList.contains('is-detached')) {
      composer.hidden = true;
    }
    themeMenu.hidden = true;
    $('[data-theme]').setAttribute('aria-expanded', 'false');
    abilitiesPanel.hidden = true;
    abilitiesToggle.setAttribute('aria-expanded', 'false');
    root
      .querySelectorAll('.mjc-proposal-model-picker-details[open]')
      .forEach((picker) => {
        picker.open = false;
      });
    launcher.hidden = false;
    // Hidden launchers have no measurable size during a viewport resize.
    // Clamp after revealing it so fullscreen coordinates cannot hide the button.
    keepLauncherInViewport();
    launcher.setAttribute('aria-expanded', 'false');
    launcher.focus({ preventScroll: true });
  }

  const composerHeightKey = `mjc-proposal-studio-composer-height:${location.origin}`;
  try {
    const savedHeight = Number(sessionStorage.getItem(composerHeightKey));
    if (
      Number.isFinite(savedHeight) &&
      savedHeight >= 160 &&
      savedHeight <= 1200
    ) {
      state.composerHeight = savedHeight;
    }
  } catch (error) {
    /* The default composer height works without browser storage. */
  }
  function composerHeightBounds() {
    const available =
      panel.getBoundingClientRect().bottom -
      chat.getBoundingClientRect().top -
      composeResizer.offsetHeight;
    const max = Math.max(160, Math.floor(available - 90));
    return { min: Math.min(160, max), max };
  }
  function setComposerHeight(requestedHeight) {
    if (!panel.clientHeight || composer.classList.contains('is-detached')) {
      return;
    }
    const bounds = composerHeightBounds();
    const height = Math.max(
      bounds.min,
      Math.min(bounds.max, Math.round(requestedHeight))
    );
    state.composerHeight = height;
    composer.style.height = `${height}px`;
    composeResizer.setAttribute('aria-valuemin', String(bounds.min));
    composeResizer.setAttribute('aria-valuemax', String(bounds.max));
    composeResizer.setAttribute('aria-valuenow', String(height));
    composeResizer.setAttribute(
      'aria-valuetext',
      `${height} pixels for the prompt area`
    );
  }
  if ('ResizeObserver' in window) {
    new ResizeObserver(() => {
      if (panel.hidden) {
        return;
      }
      const rect = panel.getBoundingClientRect();
      setPanelPosition(rect.left, rect.top);
      setComposerHeight(state.composerHeight);
    }).observe(panel);
    new ResizeObserver(() => {
      if (!composer.classList.contains('is-detached') || composer.hidden) {
        return;
      }
      const rect = composer.getBoundingClientRect();
      floatingComposerPosition(rect.left, rect.top);
    }).observe(composer);
  }
  function rememberComposerHeight() {
    try {
      sessionStorage.setItem(composerHeightKey, String(state.composerHeight));
    } catch (error) {
      /* Resizing still works without browser storage. */
    }
  }
  function floatingComposerPosition(left, top) {
    const rect = composer.getBoundingClientRect();
    composer.style.left = `${Math.max(10, Math.min(window.innerWidth - rect.width - 10, left))}px`;
    composer.style.top = `${Math.max(10, Math.min(window.innerHeight - rect.height - 10, top))}px`;
  }
  function setDetachedComposerWidth(requestedWidth) {
    if (!composer.classList.contains('is-detached')) {
      return;
    }
    const rect = composer.getBoundingClientRect();
    const max = Math.max(260, window.innerWidth - rect.left - 10);
    const width = Math.max(
      Math.min(320, max),
      Math.min(max, Math.round(requestedWidth))
    );
    composer.style.width = `${width}px`;
    composeWidthResizer.setAttribute(
      'aria-valuemin',
      String(Math.min(320, max))
    );
    composeWidthResizer.setAttribute('aria-valuemax', String(max));
    composeWidthResizer.setAttribute('aria-valuenow', String(width));
  }
  function detachComposer() {
    if (composer.classList.contains('is-detached')) {
      return;
    }
    const rect = composer.getBoundingClientRect();
    composer.style.width = `${rect.width}px`;
    composer.style.removeProperty('height');
    composer.classList.add('is-detached');
    root.append(composer);
    bringSurfaceToFront(composer);
    composeResizer.hidden = true;
    composeWidthResizer.hidden = false;
    floatingComposerPosition(rect.left, rect.top);
    setDetachedComposerWidth(rect.width);
    composerDragHandle.setAttribute(
      'aria-label',
      'Drag this prompt area into the design panel to dock it'
    );
  }
  function dockComposer() {
    if (!composer.classList.contains('is-detached')) {
      return;
    }
    composer.classList.remove('is-detached');
    composer.classList.remove('is-front');
    panel.classList.remove('is-front');
    composer.style.removeProperty('left');
    composer.style.removeProperty('top');
    composer.style.removeProperty('width');
    composer.style.removeProperty('height');
    composeWidthResizer.hidden = true;
    panel.append(composer);
    composeResizer.hidden = false;
    composerDragHandle.setAttribute(
      'aria-label',
      'Drag the prompt area outside the panel to detach it'
    );
    setComposerHeight(state.composerHeight);
  }
  composerDragHandle.addEventListener('pointerdown', (event) => {
    if (event.pointerType === 'mouse' && event.button !== 0) {
      return;
    }
    root.style.pointerEvents = 'auto';
    try {
      root.setPointerCapture(event.pointerId);
    } catch (error) {
      /* The viewport drag surface still receives pointer events. */
    }
    const rect = composer.getBoundingClientRect();
    state.composerDragOrigin = {
      x: event.clientX,
      y: event.clientY,
      left: rect.left,
      top: rect.top,
      moved: false,
    };
    const move = (pointerEvent) => {
      if (!state.composerDragOrigin) {
        return;
      }
      const dx = pointerEvent.clientX - state.composerDragOrigin.x;
      const dy = pointerEvent.clientY - state.composerDragOrigin.y;
      if (!state.composerDragOrigin.moved && Math.hypot(dx, dy) < 6) {
        return;
      }
      state.composerDragOrigin.moved = true;
      detachComposer();
      floatingComposerPosition(
        state.composerDragOrigin.left + dx,
        state.composerDragOrigin.top + dy
      );
      const bounds = panel.getBoundingClientRect();
      panel.classList.toggle(
        'is-dock-target',
        pointerEvent.clientX >= bounds.left &&
          pointerEvent.clientX <= bounds.right &&
          pointerEvent.clientY >= bounds.top &&
          pointerEvent.clientY <= bounds.bottom
      );
    };
    const finish = (pointerEvent) => {
      document.removeEventListener('pointermove', move);
      document.removeEventListener('pointerup', finish);
      document.removeEventListener('pointercancel', finish);
      root.style.removeProperty('pointer-events');
      panel.classList.remove('is-dock-target');
      if (
        state.composerDragOrigin?.moved &&
        pointerEvent.type !== 'pointercancel'
      ) {
        const bounds = panel.getBoundingClientRect();
        if (
          pointerEvent.clientX >= bounds.left &&
          pointerEvent.clientX <= bounds.right &&
          pointerEvent.clientY >= bounds.top &&
          pointerEvent.clientY <= bounds.bottom
        ) {
          dockComposer();
        }
      }
      state.composerDragOrigin = null;
    };
    document.addEventListener('pointermove', move);
    document.addEventListener('pointerup', finish);
    document.addEventListener('pointercancel', finish);
  });
  composerDragHandle.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' || event.key === ' ') {
      event.preventDefault();
      if (composer.classList.contains('is-detached')) {
        dockComposer();
      } else {
        detachComposer();
        const bounds = panel.getBoundingClientRect();
        floatingComposerPosition(
          bounds.right + 12,
          bounds.bottom - composer.getBoundingClientRect().height
        );
      }
    }
    if (
      composer.classList.contains('is-detached') &&
      ['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].includes(event.key)
    ) {
      event.preventDefault();
      const rect = composer.getBoundingClientRect();
      const step = event.shiftKey ? 40 : 20;
      floatingComposerPosition(
        rect.left +
          (event.key === 'ArrowLeft'
            ? -step
            : event.key === 'ArrowRight'
              ? step
              : 0),
        rect.top +
          (event.key === 'ArrowUp'
            ? -step
            : event.key === 'ArrowDown'
              ? step
              : 0)
      );
    }
  });
  composeWidthResizer.addEventListener('pointerdown', (event) => {
    if (event.pointerType === 'mouse' && event.button !== 0) {
      return;
    }
    event.preventDefault();
    event.stopPropagation();
    state.composerWidthResizeOrigin = {
      x: event.clientX,
      width: composer.getBoundingClientRect().width,
    };
    composeWidthResizer.setPointerCapture(event.pointerId);
    root.classList.add('is-resizing-composer-width');
  });
  composeWidthResizer.addEventListener('pointermove', (event) => {
    if (!state.composerWidthResizeOrigin) {
      return;
    }
    setDetachedComposerWidth(
      state.composerWidthResizeOrigin.width +
        event.clientX -
        state.composerWidthResizeOrigin.x
    );
  });
  function finishComposerWidthResize() {
    state.composerWidthResizeOrigin = null;
    root.classList.remove('is-resizing-composer-width');
  }
  composeWidthResizer.addEventListener('pointerup', finishComposerWidthResize);
  composeWidthResizer.addEventListener(
    'pointercancel',
    finishComposerWidthResize
  );
  composeWidthResizer.addEventListener(
    'lostpointercapture',
    finishComposerWidthResize
  );
  composeWidthResizer.addEventListener('keydown', (event) => {
    if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) {
      return;
    }
    event.preventDefault();
    setDetachedComposerWidth(
      composer.getBoundingClientRect().width +
        (event.key === 'ArrowRight' ? 1 : -1) * (event.shiftKey ? 40 : 20)
    );
  });
  composeResizer.addEventListener('pointerdown', (event) => {
    if (event.pointerType === 'mouse' && event.button !== 0) {
      return;
    }
    event.preventDefault();
    state.composerResizeOrigin = {
      y: event.clientY,
      height: composer.getBoundingClientRect().height,
    };
    composeResizer.setPointerCapture(event.pointerId);
    root.classList.add('is-resizing-composer');
  });
  composeResizer.addEventListener('pointermove', (event) => {
    if (!state.composerResizeOrigin) {
      return;
    }
    const requestedHeight =
      state.composerResizeOrigin.height +
      state.composerResizeOrigin.y -
      event.clientY;
    setComposerHeight(requestedHeight);
  });
  function finishComposerResize() {
    if (!state.composerResizeOrigin) {
      return;
    }
    state.composerResizeOrigin = null;
    root.classList.remove('is-resizing-composer');
    rememberComposerHeight();
  }
  composeResizer.addEventListener('pointerup', finishComposerResize);
  composeResizer.addEventListener('pointercancel', finishComposerResize);
  composeResizer.addEventListener('lostpointercapture', finishComposerResize);
  composeResizer.addEventListener('keydown', (event) => {
    const bounds = composerHeightBounds();
    let height;
    if (event.key === 'ArrowUp') {
      height =
        composer.getBoundingClientRect().height + (event.shiftKey ? 40 : 20);
    } else if (event.key === 'ArrowDown') {
      height =
        composer.getBoundingClientRect().height - (event.shiftKey ? 40 : 20);
    } else if (event.key === 'Home') {
      height = bounds.min;
    } else if (event.key === 'End') {
      height = bounds.max;
    } else {
      return;
    }
    event.preventDefault();
    setComposerHeight(height);
    rememberComposerHeight();
  });

  panelDragHandle.addEventListener('pointerdown', (event) => {
    if (event.pointerType === 'mouse' && event.button !== 0) {
      return;
    }
    if (
      event.target.closest('button, a, input, select, textarea, [data-no-drag]')
    ) {
      return;
    }
    const rect = panel.getBoundingClientRect();
    state.panelDragOrigin = {
      x: event.clientX,
      y: event.clientY,
      left: rect.left,
      top: rect.top,
      moved: false,
    };
    panelDragHandle.setPointerCapture(event.pointerId);
  });
  panelDragHandle.addEventListener('pointermove', (event) => {
    if (!state.panelDragOrigin) {
      return;
    }
    const dx = event.clientX - state.panelDragOrigin.x;
    const dy = event.clientY - state.panelDragOrigin.y;
    if (!state.panelDragOrigin.moved && Math.hypot(dx, dy) < 4) {
      return;
    }
    event.preventDefault();
    state.panelDragOrigin.moved = true;
    setPanelPosition(
      state.panelDragOrigin.left + dx,
      state.panelDragOrigin.top + dy
    );
  });
  function finishPanelDrag() {
    state.panelDragOrigin = null;
  }
  panelDragHandle.addEventListener('pointerup', finishPanelDrag);
  panelDragHandle.addEventListener('pointercancel', finishPanelDrag);
  panelDragHandle.addEventListener('keydown', (event) => {
    if (
      !event.shiftKey ||
      !['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].includes(event.key)
    ) {
      return;
    }
    event.preventDefault();
    const rect = panel.getBoundingClientRect();
    const delta = event.altKey ? 48 : 16;
    const x =
      event.key === 'ArrowLeft'
        ? -delta
        : event.key === 'ArrowRight'
          ? delta
          : 0;
    const y =
      event.key === 'ArrowUp' ? -delta : event.key === 'ArrowDown' ? delta : 0;
    setPanelPosition(rect.left + x, rect.top + y);
  });

  try {
    const position = JSON.parse(
      localStorage.getItem(launcherPositionKey) || 'null'
    );
    if (
      position &&
      Number.isFinite(position.left) &&
      Number.isFinite(position.top)
    ) {
      setLauncherPosition(position.left, position.top, false);
    }
  } catch (error) {
    /* Default positioning remains available. */
  }
  launcher.addEventListener('pointerdown', (event) => {
    if (event.button !== 0) {
      return;
    }
    const rect = launcher.getBoundingClientRect();
    state.dragOrigin = {
      x: event.clientX,
      y: event.clientY,
      left: rect.left,
      top: rect.top,
    };
    state.dragging = false;
    launcher.setPointerCapture(event.pointerId);
  });
  launcher.addEventListener('pointermove', (event) => {
    if (!state.dragOrigin) {
      return;
    }
    const dx = event.clientX - state.dragOrigin.x;
    const dy = event.clientY - state.dragOrigin.y;
    if (!state.dragging && Math.hypot(dx, dy) < 6) {
      return;
    }
    state.dragging = true;
    launcher.classList.add('is-dragging');
    setLauncherPosition(
      state.dragOrigin.left + dx,
      state.dragOrigin.top + dy,
      false
    );
  });
  function finishLauncherDrag() {
    if (!state.dragOrigin) {
      return;
    }
    if (state.dragging) {
      const rect = launcher.getBoundingClientRect();
      setLauncherPosition(rect.left, rect.top, true);
      state.skipLauncherClick = true;
      window.setTimeout(() => {
        state.skipLauncherClick = false;
      }, 150);
    }
    state.dragOrigin = null;
    state.dragging = false;
    launcher.classList.remove('is-dragging');
  }
  launcher.addEventListener('pointerup', finishLauncherDrag);
  launcher.addEventListener('pointercancel', finishLauncherDrag);
  launcher.addEventListener('keydown', (event) => {
    if (
      !event.altKey ||
      !['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].includes(event.key)
    ) {
      return;
    }
    event.preventDefault();
    const rect = launcher.getBoundingClientRect();
    const delta = event.shiftKey ? 48 : 16;
    const horizontal =
      event.key === 'ArrowLeft'
        ? -delta
        : event.key === 'ArrowRight'
          ? delta
          : 0;
    const vertical =
      event.key === 'ArrowUp' ? -delta : event.key === 'ArrowDown' ? delta : 0;
    setLauncherPosition(rect.left + horizontal, rect.top + vertical, true);
  });
  window.addEventListener('resize', () => {
    keepLauncherInViewport();
    if (!panel.hidden) {
      const panelRect = panel.getBoundingClientRect();
      setPanelPosition(panelRect.left, panelRect.top);
      setComposerHeight(state.composerHeight);
    }
    if (composer.classList.contains('is-detached') && !composer.hidden) {
      const rect = composer.getBoundingClientRect();
      floatingComposerPosition(rect.left, rect.top);
    }
  });

  function absInt(value) {
    const number = Number(value);
    return Number.isFinite(number) && number > 0 ? Math.floor(number) : 0;
  }
  renderMessages();
  historyLoadPromise = loadHistory();
  window.setInterval(refreshActiveProposalPreviews, 60000);
  window.setInterval(refreshActiveRecoveries, 300000);
  loadModels();

  // Bricks does not currently expose a documented third-party toolbar button API.
  // Render one accessible, movable launcher in the top-level builder window.
})();
