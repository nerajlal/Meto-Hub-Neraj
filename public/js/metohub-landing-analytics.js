(() => {
  'use strict';

  const configEl = document.getElementById('landing-config');
  if (!configEl) return;

  let rootConfig = {};
  try {
    rootConfig = JSON.parse(configEl.textContent || '{}');
  } catch (_) {
    return;
  }

  const cfg = rootConfig.analytics || {};
  const dnt = navigator.doNotTrack === '1' || navigator.globalPrivacyControl === true;

  const noop = {
    track: () => {},
    flushField: () => {},
    context: () => null,
  };

  if (!cfg.enabled || dnt || !cfg.request_id || !cfg.token || !cfg.endpoint) {
    window.MetoLandingAnalytics = noop;
    return;
  }

  const STORAGE_KEY = 'metohub_landing_browser';
  const TRACKABLE_FIELDS = new Set([
    'plan',
    'name',
    'email',
    'whatsapp',
    'business',
    'country',
    'password',
    'password_confirmation',
  ]);

  function uuidv4() {
    if (window.crypto && typeof crypto.randomUUID === 'function') {
      return crypto.randomUUID();
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
      const r = (Math.random() * 16) | 0;
      const v = c === 'x' ? r : (r & 0x3) | 0x8;
      return v.toString(16);
    });
  }

  let browserId = null;
  let storageMode = 'local';

  function resolveBrowserIdSync() {
    if (browserId) return browserId;
    try {
      let existing = window.localStorage.getItem(STORAGE_KEY);
      if (!existing || !/^[A-Za-z0-9_-]{8,64}$/.test(existing)) {
        existing = uuidv4();
        window.localStorage.setItem(STORAGE_KEY, existing);
      }
      browserId = existing;
      storageMode = 'local';
    } catch (_) {
      browserId = uuidv4();
      storageMode = 'memory';
    }
    return browserId;
  }

  if (navigator.locks && typeof navigator.locks.request === 'function') {
    navigator.locks.request('metohub-landing-browser', () => {
      resolveBrowserIdSync();
    }).catch(() => {
      resolveBrowserIdSync();
    });
  }
  resolveBrowserIdSync();

  const queue = [];
  const scrollSent = new Set();
  const fieldFocusStart = new Map();
  let interacted = false;
  let lastInteraction = Date.now();
  let lastTick = Date.now();
  let pendingActiveMs = 0;
  let flushTimer = null;

  function csrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return (meta && meta.content) || cfg.csrf || '';
  }

  function enqueue(kind, extra = {}) {
    if (!kind) return;
    if (queue.length >= 200) {
      queue.shift();
    }
    queue.push({
      event_id: uuidv4(),
      kind,
      target: extra.target || null,
      field_name: extra.field_name || null,
      step: extra.step || null,
      duration_ms: typeof extra.duration_ms === 'number' ? Math.max(0, Math.min(60000, Math.round(extra.duration_ms))) : null,
      depth: typeof extra.depth === 'number' ? Math.max(0, Math.min(100, Math.round(extra.depth))) : null,
      meta: extra.meta || null,
    });
  }

  function scheduleFlush(delayMs = 350) {
    if (flushTimer !== null) return;
    flushTimer = setTimeout(() => {
      flushTimer = null;
      flush(false);
    }, delayMs);
  }

  function flush(useBeacon = false) {
    if (flushTimer !== null) {
      clearTimeout(flushTimer);
      flushTimer = null;
    }
    if (!queue.length) return;
    const batch = queue.splice(0, 30);
    const body = JSON.stringify({
      _token: csrfToken(),
      request_id: cfg.request_id,
      issued_at: cfg.issued_at,
      token: cfg.token,
      browser_id: resolveBrowserIdSync(),
      storage: storageMode,
      events: batch,
    });

    if (useBeacon && navigator.sendBeacon) {
      try {
        const blob = new Blob([body], { type: 'application/json' });
        if (navigator.sendBeacon(cfg.endpoint, blob)) {
          return;
        }
      } catch (_) {}
    }

    fetch(cfg.endpoint, {
      method: 'POST',
      credentials: 'same-origin',
      keepalive: true,
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': csrfToken(),
      },
      body,
    }).catch(() => {});
  }

  function recordHeartbeat() {
    if (pendingActiveMs >= 500) {
      enqueue('heartbeat', { duration_ms: Math.min(30000, pendingActiveMs) });
      pendingActiveMs = 0;
    }
  }

  // Page load & visibility
  enqueue('page_loaded');
  if (!document.hidden) {
    enqueue('page_visible');
  }
  scheduleFlush(250);

  // First trusted user interaction
  function onInteraction(event) {
    if (event && event.isTrusted === false) return;
    const now = Date.now();
    lastInteraction = now;
    if (!interacted) {
      interacted = true;
      enqueue('first_interaction');
      scheduleFlush(400);
    }
  }

  ['pointerdown', 'keydown', 'touchstart'].forEach(evt => {
    window.addEventListener(evt, onInteraction, { passive: true, capture: true });
  });

  // Scroll depth milestones
  function onScroll(event) {
    onInteraction(event);
    const doc = document.documentElement;
    const maxScroll = doc.scrollHeight - window.innerHeight;
    if (maxScroll <= 20) return;
    const pct = Math.min(100, Math.round((window.scrollY / maxScroll) * 100));
    [25, 50, 75, 100].forEach(milestone => {
      if (pct >= milestone && !scrollSent.has(milestone)) {
        scrollSent.add(milestone);
        enqueue('scroll', { depth: milestone });
        scheduleFlush(600);
      }
    });
  }
  window.addEventListener('scroll', onScroll, { passive: true });

  // Active time ticker (1s) and 10s heartbeat
  setInterval(() => {
    const now = Date.now();
    const dt = Math.min(now - lastTick, 2000);
    lastTick = now;
    if (!document.hidden && interacted && now - lastInteraction < 30000) {
      pendingActiveMs += dt;
    }
  }, 1000);

  setInterval(() => {
    recordHeartbeat();
    flush(false);
  }, 10000);

  document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
      enqueue('page_hidden');
      recordHeartbeat();
      flush(true);
    } else {
      lastTick = Date.now();
      enqueue('page_visible');
      scheduleFlush(500);
    }
  });

  window.addEventListener('pagehide', () => {
    recordHeartbeat();
    enqueue('page_exit');
    flush(true);
  });

  // Track CTA button clicks (Get Started / Start Free Trial / Pricing CTAs)
  document.addEventListener('click', event => {
    const cta = event.target.closest('[data-analytics-cta], [data-start]');
    if (!cta) return;
    onInteraction(event);
    const target = cta.getAttribute('data-analytics-cta') || (cta.hasAttribute('data-start') ? 'get_started_btn' : null);
    const plan = cta.getAttribute('data-plan') || null;
    enqueue('get_started_clicked', {
      target,
      meta: plan ? { plan } : null,
    });
    flush(false);
  }, true);

  // Form field click/focus/fill/skip tracking without reading values
  const form = document.getElementById('wForm');
  if (form) {
    const activeStepOf = el => {
      const pane = el.closest('.pane');
      return pane && pane.dataset.step ? Number(pane.dataset.step) : null;
    };

    const handleFieldLeave = el => {
      const name = el.name;
      if (!TRACKABLE_FIELDS.has(name)) return;
      const started = fieldFocusStart.get(name);
      const duration = started ? Date.now() - started : null;
      fieldFocusStart.delete(name);
      const hasValue = (el.value || '').trim().length > 0;
      enqueue(hasValue ? 'field_filled' : 'field_skipped', {
        field_name: name,
        step: activeStepOf(el),
        duration_ms: duration,
      });
      scheduleFlush(300);
    };

    form.addEventListener('focusin', event => {
      const el = event.target;
      if (!el || !TRACKABLE_FIELDS.has(el.name)) return;
      onInteraction(event);
      fieldFocusStart.set(el.name, Date.now());
      enqueue('field_focused', {
        field_name: el.name,
        step: activeStepOf(el),
      });
      scheduleFlush(350);
    });

    form.addEventListener('focusout', event => {
      const el = event.target;
      if (!el || !TRACKABLE_FIELDS.has(el.name)) return;
      handleFieldLeave(el);
    });

    form.addEventListener('change', event => {
      const el = event.target;
      if (!el || el.tagName !== 'SELECT' || !TRACKABLE_FIELDS.has(el.name)) return;
      const hasValue = (el.value || '').trim().length > 0;
      if (hasValue) {
        enqueue('field_filled', {
          field_name: el.name,
          step: activeStepOf(el),
          meta: el.name === 'plan' ? { plan: el.value } : null,
        });
        scheduleFlush(300);
      }
    });
  }

  window.MetoLandingAnalytics = {
    track(kind, extra = {}) {
      enqueue(kind, extra);
      if (['wizard_opened', 'wizard_step_completed', 'submit_clicked', 'wizard_closed'].includes(kind)) {
        flush(false);
      } else {
        scheduleFlush(300);
      }
    },
    flushVisibleFields(stepNumber) {
      if (!form) return;
      const inputs = form.querySelectorAll(`.pane[data-step="${stepNumber}"] input, .pane[data-step="${stepNumber}"] select`);
      inputs.forEach(el => {
        if (!TRACKABLE_FIELDS.has(el.name)) return;
        const hasValue = (el.value || '').trim().length > 0;
        if (hasValue) {
          const started = fieldFocusStart.get(el.name);
          const duration = started ? Date.now() - started : null;
          fieldFocusStart.delete(el.name);
          enqueue('field_filled', {
            field_name: el.name,
            step: stepNumber,
            duration_ms: duration,
          });
        }
      });
      flush(false);
    },
    context() {
      return {
        request_id: cfg.request_id,
        issued_at: cfg.issued_at,
        token: cfg.token,
        browser_id: resolveBrowserIdSync(),
      };
    },
  };
})();
