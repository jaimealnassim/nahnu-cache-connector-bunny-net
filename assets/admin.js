/* WP Bunny Cache Connector — Admin JS v0.0.1 */
(function () {
  'use strict';

  // Sanitise untrusted text before injecting via innerHTML
  function sanitizeText(str) {
    const d = document.createElement('div');
    d.textContent = String(str ?? '');
    return d.innerHTML;
  }

  const cfg = window.wpbc || {};
  const TAB_ORDER = ['stats','settings','edge','purge','log','integrations','about','more'];

  /* ── Header badges ─────────────────────────────────────────────────────── */
  function updateBadges(state) {
    // state = { apiKey: bool, zone: bool, rules: int|null }
    // null for a field means "don't update it"
    if (state.apiKey !== undefined) {
      const b = document.getElementById('wpbc-badge-api');
      if (b) {
        const ok = !!state.apiKey;
        b.className = 'wpbc-badge ' + (ok ? 'wpbc-badge-ok' : 'wpbc-badge-warn');
        b.innerHTML = (ok ? '<span class="wpbc-status-dot"></span>' : '') +
                      (ok ? 'API connected' : 'API not configured');
      }
    }
    if (state.zone !== undefined) {
      const b = document.getElementById('wpbc-badge-zone');
      if (b) {
        const ok = !!state.zone;
        b.className = 'wpbc-badge ' + (ok ? 'wpbc-badge-ok' : 'wpbc-badge-warn');
        b.innerHTML = (ok ? '<span class="wpbc-status-dot"></span>' : '') +
                      (ok ? 'Pull zone set' : 'No pull zone configured');
      }
    }
    if (state.rules !== undefined && state.rules !== null) {
      const b = document.getElementById('wpbc-badge-rules');
      if (b) {
        const ok = state.rules > 0;
        b.className = 'wpbc-badge ' + (ok ? 'wpbc-badge-ok' : 'wpbc-badge-warn');
        b.innerHTML = (ok ? '<span class="wpbc-status-dot"></span>' : '') +
                      (ok ? state.rules + ' rules active' : 'Rules not deployed');
      }
    }
  }
  // Keep badges in sync with cfg on load (PHP already rendered correct state,
  // but cfg lets JS update them after AJAX actions)
  cfg._apiKey = cfg.apiKeySet;
  cfg._zone   = cfg.hasZone;
  cfg._rules  = cfg.rulesDeployed ?? 0;

  /* ── Tabs ──────────────────────────────────────────────────────────────── */
  const allPanels  = Array.from( document.querySelectorAll('.wpbc-panel') );
  const allTabBtns = Array.from( document.querySelectorAll('.wpbc-tab-btn') );

  function switchTab(id) {
    allPanels.forEach(p => { p.classList.remove('active'); p.hidden = true; });
    let activeBtn = null;
    allTabBtns.forEach(b => {
      const isActive = b.dataset.tab === id;
      b.classList.toggle('active', isActive);
      b.setAttribute('aria-selected', isActive ? 'true' : 'false');
      if (isActive) activeBtn = b;
    });
    const panel = document.getElementById('wpbc-tab-' + id);
    if (panel) { panel.classList.add('active'); panel.hidden = false; }
    if (activeBtn) activeBtn.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
  }

  allTabBtns.forEach(btn => {
    btn.addEventListener('click', () => switchTab(btn.dataset.tab));
  });

  // Swipe to navigate tabs
  (function () {
    const main = document.querySelector('.wpbc-wrap');
    if (!main) return;
    let startX = 0, startY = 0, moved = false;
    main.addEventListener('touchstart', e => { startX = e.touches[0].clientX; startY = e.touches[0].clientY; moved = false; }, { passive: true });
    main.addEventListener('touchmove', () => { moved = true; }, { passive: true });
    main.addEventListener('touchend', e => {
      if (!moved) return;
      const dx = e.changedTouches[0].clientX - startX;
      const dy = e.changedTouches[0].clientY - startY;
      if (Math.abs(dx) < 40 || Math.abs(dy) > Math.abs(dx) * 0.8) return;
      const active = allTabBtns.find(b => b.classList.contains('active'));
      const idx = active ? TAB_ORDER.indexOf(active.dataset.tab) : 0;
      const next = dx < 0 ? idx + 1 : idx - 1;
      if (next >= 0 && next < TAB_ORDER.length) switchTab(TAB_ORDER[next]);
    }, { passive: true });
  })();

  /* ── Toggles ───────────────────────────────────────────────────────────── */
  document.querySelectorAll('.wpbc-toggle input').forEach(inp => {
    inp.addEventListener('change', () => {
      const thumb = inp.parentElement.querySelector('.wpbc-toggle-thumb');
      if (thumb) thumb.classList.toggle('is-on', inp.checked);
    });
  });

  /* ── Helpers ───────────────────────────────────────────────────────────── */
  function post(action, data, nonce, nonceField) {
    const body = new FormData();
    body.append('action', action);
    body.append('nonce', nonce);
    if (data) Object.entries(data).forEach(([k, v]) => {
      if (Array.isArray(v)) v.forEach(i => body.append(k + '[]', i));
      else body.append(k, v);
    });
    return fetch(cfg.ajaxUrl, { method: 'POST', body }).then(r => r.json());
  }

  function setStatus(el, msg, ok) {
    if (!el) return;
    el.textContent = msg;
    el.className = 'wpbc-inline ' + (ok ? 'ok' : ok === false ? 'fail' : '');
  }

  /* ── Stats ─────────────────────────────────────────────────────────────── */
  function loadStats() {
    if (cfg.debugMode) console.log('[WP Bunny] loadStats called. cfg.savedZoneId=' + JSON.stringify(cfg.savedZoneId));
    if (!cfg.savedZoneId) { if (cfg.debugMode) console.log('[WP Bunny] loadStats: skipping — no zone ID'); return; }
    const days = document.getElementById('js-stats-days')?.value || 7;
    const status = document.getElementById('js-stats-status');
    setStatus(status, 'Loading...', null);
    post('wpbc_fetch_stats', { days }, cfg.nonceStats).then(res => {
      if (!res.success) { setStatus(status, res.data?.message || 'Error', false); return; }
      setStatus(status, '', null);
      const d = res.data;
      const s = d.stats;
      setText('stat-hit-rate', s.hit_rate + '%');
      setText('stat-bw',      s.bandwidth_fmt);
      setText('stat-bw-sub',  'Cached: ' + s.cached_fmt + ' · Origin: ' + s.origin_fmt);
      setText('stat-req',     s.requests_fmt);
      setText('stat-origin',  s.avg_origin_ms + 'ms');
      // Sync status
      setText('wpbc-sync-bunny',  d.bunny_last  || '—');
      setText('wpbc-sync-plugin', d.plugin_last || '—');
      const badge = document.getElementById('wpbc-sync-result');
      if (badge) {
        badge.className = 'wpbc-sync-badge ' + (d.in_sync ? 'wpbc-sync-ok' : (d.bunny_last && d.plugin_last ? 'wpbc-sync-warn' : ''));
        badge.textContent = d.in_sync ? '✓ In sync' : (d.bunny_last && d.plugin_last ? '⚠ Out of sync' : '—');
      }
    }).catch(() => setStatus(status, 'Network error', false));
  }

  document.getElementById('js-refresh-stats')?.addEventListener('click', () => {
    loadStats();
    if (cfg.savedDnsZoneId) loadDnsStats(cfg.savedDnsZoneId);
  });
  document.getElementById('js-stats-days')?.addEventListener('change', loadStats);

  // Auto-load stats when stats tab is clicked (if not already loaded)
  let statsLoaded = false;
  allTabBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      if (btn.dataset.tab === 'stats' && !statsLoaded) {
        statsLoaded = true;
        loadStats();
        if (cfg.savedDnsZoneId) loadDnsStats(cfg.savedDnsZoneId);
      }
    });
  });

  // Load stats automatically on page load once DOM is ready
  function maybeAutoLoadStats() {
    if (cfg.debugMode) console.log('[WP Bunny] maybeAutoLoadStats fired. statsLoaded=' + statsLoaded + ' cfg.savedZoneId=' + JSON.stringify(cfg.savedZoneId) + ' readyState=' + document.readyState);
    if (statsLoaded) return;
    statsLoaded = true;
    loadStats();
    if (cfg.savedDnsZoneId) loadDnsStats(cfg.savedDnsZoneId);
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', maybeAutoLoadStats);
  } else {
    maybeAutoLoadStats();
  }

  /* ── Clear purge log ─────────────────────────────────────────────────────── */
  document.getElementById('js-clear-log')?.addEventListener('click', function () {
    if (!confirm('Clear the purge log?')) return;
    const btn = this;
    btn.disabled = true;
    post('wpbc_clear_log', {}, cfg.nonceClearLog).then(res => {
      if (res.success) {
        const list = document.getElementById('js-log-list');
        if (list) list.innerHTML = '';
        btn.style.display = 'none';
        const label = document.querySelector('#wpbc-tab-log .wpbc-section-label');
        if (label) label.textContent = '0 purge events';
      }
      btn.disabled = false;
    });
  });

  function setText(id, val) {
    const el = document.getElementById(id);
    if (el) el.textContent = val;
  }

  /* ── Test connection ────────────────────────────────────────────────────── */
  document.getElementById('js-test-connection')?.addEventListener('click', function () {
    const result = document.getElementById('js-test-result');
    setStatus(result, 'Testing...', null);
    post('wpbc_test_connection', {}, cfg.nonceTest).then(res => {
      setStatus(result, res.success ? '✓ ' + res.data.message : '✗ ' + (res.data?.message || 'Failed'), res.success);
      if (res.success) updateBadges({ apiKey: true });
    });
  });

  /* ── Load pull zones (searchable picker) ──────────────────────────────── */
  function buildZoneList(zones, savedId) {
    const list    = document.getElementById('wpbc-zone-list');
    const hiddenSel = document.getElementById('wpbc-pull-zone-select');
    const label   = document.getElementById('wpbc-zone-label');
    if (!list) return;

    list.innerHTML = '';

    // Keep/update the hidden select for form submission
    if (hiddenSel) {
      hiddenSel.innerHTML = '<option value=""></option>';
      zones.forEach(z => {
        const o = document.createElement('option');
        o.value = z.id;
        o.textContent = z.name;
        if (String(z.id) === String(savedId)) o.selected = true;
        hiddenSel.appendChild(o);
      });
    }

    if (!zones.length) {
      list.innerHTML = '<div class="wpbc-zone-empty">No zones found</div>';
      return;
    }

    zones.forEach(z => {
      const sub = z.hostnames?.length ? z.hostnames[0] : 'ID: ' + z.id;
      const div = document.createElement('div');
      div.className = 'wpbc-zone-option' + (String(z.id) === String(savedId) ? ' is-active' : '');
      div.dataset.id   = z.id;
      div.dataset.name = z.name;
      div.dataset.sub  = sub;
      div.innerHTML = '<strong>' + sanitizeText(z.name) + '</strong><span>' + sanitizeText(sub) + '</span>';
      div.addEventListener('click', () => {
        // Update hidden select
        if (hiddenSel) {
          [...hiddenSel.options].forEach(o => { o.selected = String(o.value) === String(z.id); });
        }
        // Update label
        if (label) label.textContent = z.name;
        // Mark active
        list.querySelectorAll('.wpbc-zone-option').forEach(el => el.classList.remove('is-active'));
        div.classList.add('is-active');
        // Zone now selected — update badge immediately (still needs Save to persist)
        updateBadges({ zone: true });
        // Close
        closeZonePicker();
      });
      list.appendChild(div);
    });
  }

  function filterZoneList(query) {
    const q = query.toLowerCase();
    document.querySelectorAll('#wpbc-zone-list .wpbc-zone-option').forEach(el => {
      const match = el.dataset.name.toLowerCase().includes(q) || el.dataset.sub.toLowerCase().includes(q);
      el.style.display = match ? '' : 'none';
    });
  }

  function openZonePicker() {
    const trigger  = document.getElementById('wpbc-zone-trigger');
    const dropdown = document.getElementById('wpbc-zone-dropdown');
    const search   = document.getElementById('wpbc-zone-search');
    if (!dropdown) return;
    dropdown.hidden = false;
    trigger?.classList.add('is-open');
    search?.focus();
  }

  function closeZonePicker() {
    const trigger  = document.getElementById('wpbc-zone-trigger');
    const dropdown = document.getElementById('wpbc-zone-dropdown');
    if (!dropdown) return;
    dropdown.hidden = true;
    trigger?.classList.remove('is-open');
  }

  // Trigger click
  document.getElementById('wpbc-zone-trigger')?.addEventListener('click', () => {
    const dropdown = document.getElementById('wpbc-zone-dropdown');
    dropdown?.hidden ? openZonePicker() : closeZonePicker();
  });
  document.getElementById('wpbc-zone-trigger')?.addEventListener('keydown', e => {
    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openZonePicker(); }
    if (e.key === 'Escape') closeZonePicker();
  });

  // Live search filter
  document.getElementById('wpbc-zone-search')?.addEventListener('input', e => filterZoneList(e.target.value));

  // Close on outside click
  document.addEventListener('click', e => {
    if (!document.getElementById('wpbc-zone-picker-wrap')?.contains(e.target)) closeZonePicker();
  });

  function populateZones(zones, savedId) {
    buildZoneList(zones, savedId);
  }

  function fetchAndPopulateZones(btn) {
    const orig = btn ? btn.textContent : null;
    if (btn) { btn.textContent = 'Loading...'; btn.disabled = true; }
    return post('wpbc_fetch_zones', {}, cfg.nonceZones).then(res => {
      if (btn) { btn.textContent = orig; btn.disabled = false; }
      if (!res.success) {
        if (btn) alert(res.data?.message || 'Failed to load zones');
        return;
      }
      populateZones(res.data, cfg.savedZoneId);
    }).catch(() => { if (btn) { btn.textContent = orig; btn.disabled = false; } });
  }

  document.getElementById('js-load-zones')?.addEventListener('click', function () {
    fetchAndPopulateZones(this);
  });

  // Auto-populate on page load if API key + zone already saved
  if (cfg.apiKeySet && cfg.savedZoneId) {
    fetchAndPopulateZones(null);
  }

  /* ── DNS zone lookup (searchable inline list) ──────────────────────────── */
  function closeDnsZonePicker() {
    const wrap = document.getElementById('js-dns-zone-picker-wrap');
    if (wrap) wrap.style.display = 'none';
    const search = document.getElementById('wpbc-dns-zone-search');
    if (search) search.value = '';
    document.querySelectorAll('#wpbc-dns-zone-list .wpbc-zone-option').forEach(el => {
      el.style.display = '';
    });
  }

  function buildDnsZoneList(zones) {
    const list  = document.getElementById('wpbc-dns-zone-list');
    const wrap  = document.getElementById('js-dns-zone-picker-wrap');
    const input = document.getElementById('wpbc-dns-zone-id-input');
    if (!list || !wrap) return;

    list.innerHTML = '';
    wrap.style.display = '';

    if (!zones.length) {
      list.innerHTML = '<div class="wpbc-zone-empty">No DNS zones found</div>';
      return;
    }

    const currentVal = input?.value || '';
    zones.forEach(z => {
      const div = document.createElement('div');
      div.className = 'wpbc-zone-option' + (String(z.id) === currentVal ? ' is-active' : '');
      div.dataset.id     = z.id;
      div.dataset.domain = z.domain;
      div.innerHTML = '<strong>' + sanitizeText(z.domain) + '</strong><span>ID: ' + sanitizeText(z.id) + '</span>';
      div.addEventListener('click', () => {
        if (input) input.value = z.id;
        list.querySelectorAll('.wpbc-zone-option').forEach(el => el.classList.remove('is-active'));
        div.classList.add('is-active');
        // Close the picker after selection, same as the pull zone picker
        closeDnsZonePicker();
        // Auto-load DNS stats for the selected zone
        loadDnsStats(z.id);
      });
      list.appendChild(div);
    });
  }

  // Close DNS picker on outside click
  document.addEventListener('click', e => {
    const wrap = document.getElementById('js-dns-zone-picker-wrap');
    const btn  = document.getElementById('js-load-dns-zones');
    if (wrap && !wrap.contains(e.target) && e.target !== btn) {
      closeDnsZonePicker();
    }
  });

  function loadDnsStats(zoneId) {
    const days = 7;
    setText('stat-dns-queries', 'Loading...');
    setText('stat-dns-smart', 'Loading...');
    post('wpbc_fetch_dns_stats', { zone_id: zoneId, days }, cfg.nonceDns).then(res => {
      if (!res.success) {
        setText('stat-dns-queries', '—');
        setText('stat-dns-smart', '—');
        return;
      }
      const raw = res.data?.raw || {};
      setText('stat-dns-queries', res.data?.total_queries ?? '—');
      // SmartQueriesServedChart = geo-routed Smart DNS queries
      const smartChart = raw.SmartQueriesServedChart ?? {};
      const smartTotal = Object.values(smartChart).reduce((a, b) => a + b, 0);
      setText('stat-dns-smart', smartTotal ? Number(Math.round(smartTotal)).toLocaleString() : '—');
    }).catch(() => {
      setText('stat-dns-queries', '—');
      setText('stat-dns-smart', '—');
    });
  }

  document.getElementById('wpbc-dns-zone-search')?.addEventListener('input', function () {
    const q = this.value.toLowerCase();
    document.querySelectorAll('#wpbc-dns-zone-list .wpbc-zone-option').forEach(el => {
      el.style.display = el.dataset.domain.toLowerCase().includes(q) ? '' : 'none';
    });
  });

  /* ── DNS zone lookup ────────────────────────────────────────────────────── */
  document.getElementById('js-load-dns-zones')?.addEventListener('click', function () {
    const btn = this;
    const orig = btn.textContent;
    btn.textContent = 'Loading...';
    btn.disabled = true;
    post('wpbc_fetch_dns_zones', {}, cfg.nonceDns).then(res => {
      btn.textContent = orig;
      btn.disabled = false;
      if (!res.success) { alert(res.data?.message || 'Failed'); return; }
      buildDnsZoneList(res.data);
    }).catch(() => { btn.textContent = orig; btn.disabled = false; });
  });
  /* ── Manual purge ───────────────────────────────────────────────────────── */
  document.getElementById('js-purge')?.addEventListener('click', function () {
    const result = document.getElementById('js-purge-result');
    setStatus(result, 'Purging...', null);
    post('wpbc_manual_purge', {}, cfg.noncePurge).then(res => {
      setStatus(result, res.success ? '✓ ' + (res.data?.message || 'Cache purged') : '✗ ' + (res.data?.message || 'Failed'), res.success);
    });
  });

  /* ── Warm now ───────────────────────────────────────────────────────────── */
  document.getElementById('js-warm-now')?.addEventListener('click', function () {
    const result = document.getElementById('js-warm-result');
    const btn = this;
    btn.disabled = true;
    btn.textContent = 'Starting...';
    setStatus(result, '', null);
    post('wpbc_warm_now', {}, cfg.nonceWarm).then(res => {
      btn.disabled = false;
      btn.textContent = 'Warm cache now';
      setStatus(result, res.success ? '✓ ' + (res.data?.message || 'Warmer started') : '✗ Failed', res.success);
    }).catch(() => {
      btn.disabled = false;
      btn.textContent = 'Warm cache now';
      setStatus(result, '✗ Network error', false);
    });
  });

  /* ── Deploy / Update / Remove edge rules ────────────────────────────────── */
  function getEdgePayload() {
    const ttl         = document.getElementById('js-ttl')?.value || 604800;
    const bypass      = document.getElementById('wpbc-custom-bypass')?.value || '';
    const checked     = [...document.querySelectorAll('.wpbc-rules-table input[type=checkbox]:checked')].map(i => i.value);
    return { ttl, custom_bypass_paths: bypass, enabled_rules: checked };
  }

  function getEnabledRuleCount() {
    return document.querySelectorAll('.wpbc-rules-table input[type=checkbox]:checked').length;
  }

  function updateEdgeStatusText(deployedCount) {
    const el = document.getElementById('js-edge-status-text');
    const dot = document.querySelector('.wpbc-edge-status-dot');
    if (!el) return;
    if (deployedCount !== null) {
      el.textContent = deployedCount + ' rules deployed';
      dot?.classList.remove('is-idle'); dot?.classList.add('is-ok');
    } else {
      el.textContent = getEnabledRuleCount() + ' rules ready to deploy';
      dot?.classList.remove('is-ok'); dot?.classList.add('is-idle');
    }
  }

  // Update the "X rules ready to deploy" count live as toggles change
  document.querySelectorAll('.wpbc-rules-table input[type=checkbox]').forEach(cb => {
    cb.addEventListener('change', () => updateEdgeStatusText(null));
  });

  function showDeployResults(results) {
    const table = document.getElementById('js-deploy-table');
    const tbody = document.getElementById('js-deploy-rows');
    const countEl = document.getElementById('js-deploy-count');
    if (!table || !tbody) return;
    tbody.innerHTML = '';
    const entries = Object.values(results);
    const ok    = entries.filter(r => r.success).length;
    const total = entries.length;
    entries.forEach(r => {
      const tr  = document.createElement('tr');
      const td1 = document.createElement('td');
      const td2 = document.createElement('td');
      const td3 = document.createElement('td');
      td1.textContent = r.label ?? '';
      td2.textContent = r.success ? 'OK' : 'Error';
      td2.style.color  = r.success ? 'var(--wpbc-green)' : 'var(--wpbc-red)';
      td3.textContent = r.message ?? '';
      tr.appendChild(td1); tr.appendChild(td2); tr.appendChild(td3);
      tbody.appendChild(tr);
    });
    if (countEl) {
      const hasErrors = ok < total;
      countEl.textContent = hasErrors ? ok + '/' + total + ' succeeded' : ok + ' rules deployed';
      countEl.className = 'wpbc-deploy-count' + (hasErrors ? ' has-errors' : '');
    }
    table.hidden = false;
    // Update header status
    updateEdgeStatusText(ok);
  }

  document.getElementById('js-deploy')?.addEventListener('click', function () {
    const result = document.getElementById('js-deploy-result');
    setStatus(result, 'Deploying...', null);
    post('wpbc_deploy_rules', getEdgePayload(), cfg.nonceDeploy).then(res => {
      setStatus(result, res.success ? '✓ Edge rules deployed' : '✗ Deploy had errors', res.success);
      if (res.data?.results) {
        showDeployResults(res.data.results);
        const count = Object.values(res.data.results).filter(r => r.success).length;
        updateBadges({ rules: count });
      }
    });
  });

  document.getElementById('js-update')?.addEventListener('click', function () {
    const result = document.getElementById('js-deploy-result');
    setStatus(result, 'Removing then redeploying...', null);
    post('wpbc_update_rules', getEdgePayload(), cfg.nonceUpdate).then(res => {
      setStatus(result, res.success ? '✓ Edge rules updated' : '✗ Update had errors', res.success);
      if (res.data?.results) {
        showDeployResults(res.data.results);
        const count = Object.values(res.data.results).filter(r => r.success).length;
        updateBadges({ rules: count });
      }
    });
  });

  document.getElementById('js-remove')?.addEventListener('click', function () {
    if (!confirm('Remove all WP Bunny edge rules from Bunny CDN?')) return;
    const result = document.getElementById('js-deploy-result');
    setStatus(result, 'Removing...', null);
    post('wpbc_remove_rules', {}, cfg.nonceRemove).then(res => {
      setStatus(result, res.success ? '✓ Edge rules removed' : '✗ Remove failed', res.success);
      if (res.success) { updateEdgeStatusText(null); updateBadges({ rules: 0 }); }
    });
  });

  document.getElementById('js-deploy-save')?.addEventListener('click', function () {
    const result = document.getElementById('js-deploy-result');
    setStatus(result, 'Saving settings...', null);
    saveSettings().then(saveRes => {
      if (!saveRes.success) { setStatus(result, '✗ Save failed', false); return; }
      setStatus(result, 'Deploying...', null);
      post('wpbc_deploy_rules', getEdgePayload(), cfg.nonceDeploy).then(res => {
        setStatus(result, res.success ? '✓ Edge rules deployed' : '✗ Deploy had errors', res.success);
        if (res.data?.results) {
          showDeployResults(res.data.results);
          const count = Object.values(res.data.results).filter(r => r.success).length;
          updateBadges({ rules: count });
        }
      });
    }).catch(() => setStatus(result, '✗ Network error', false));
  });

  document.getElementById('js-save-rules-only')?.addEventListener('click', function () {
    const result = document.getElementById('js-deploy-result');
    setStatus(result, 'Saving...', null);
    // Build FormData from both the settings form AND the edge tab values
    const form   = document.querySelector('#wpbc-tab-settings form');
    const body   = form ? new FormData(form) : new FormData();
    body.set('action', 'wpbc_save_settings');
    body.set('nonce', cfg.nonceSave);
    // Merge edge tab values into the payload
    const payload = getEdgePayload();
    body.set('wpbc_settings[custom_bypass_paths]', payload.custom_bypass_paths);
    body.delete('wpbc_settings[enabled_rules][]');
    payload.enabled_rules.forEach(r => body.append('wpbc_settings[enabled_rules][]', r));
    fetch(cfg.ajaxUrl, { method: 'POST', body }).then(r => r.json()).then(res => {
      setStatus(result, res.success ? '✓ Saved (not deployed)' : '✗ ' + (res.data?.message || 'Save failed'), res.success);
    }).catch(() => setStatus(result, '✗ Network error', false));
  });

  /* ── Perma-Cache ────────────────────────────────────────────────────────── */
  function getPermaPayload() {
    return {
      zone_name:     document.querySelector('[name="wpbc_settings[perma_cache_zone_name]"]')?.value || '',
      zone_password: document.querySelector('[name="wpbc_settings[perma_cache_zone_password]"]')?.value || '',
      region:        document.querySelector('[name="wpbc_settings[perma_cache_region]"]')?.value || 'de',
      keep:          document.querySelector('[name="wpbc_settings[perma_cache_keep]"]')?.value || 1,
    };
  }
  document.getElementById('js-test-perma')?.addEventListener('click', function () {
    const result = document.getElementById('js-perma-result');
    setStatus(result, 'Testing...', null);
    post('wpbc_test_perma', getPermaPayload(), cfg.noncePerma).then(res => {
      setStatus(result, res.success ? '✓ ' + res.data?.message : '✗ ' + (res.data?.message || 'Failed'), res.success);
    });
  });
  document.getElementById('js-cleanup-perma')?.addEventListener('click', function () {
    const result = document.getElementById('js-perma-result');
    setStatus(result, 'Cleaning...', null);
    post('wpbc_cleanup_perma', getPermaPayload(), cfg.noncePerma).then(res => {
      setStatus(result, res.success ? '✓ ' + res.data?.message : '✗ ' + (res.data?.message || 'Failed'), res.success);
    });
  });

  /* ── Sitemap test ───────────────────────────────────────────────────────── */
  document.getElementById('js-test-sitemap')?.addEventListener('click', function () {
    const url    = document.getElementById('wpbc-sitemap-url')?.value;
    const result = document.getElementById('js-sitemap-result');
    if (!url) { setStatus(result, 'Enter a URL first', false); return; }
    setStatus(result, 'Testing...', null);
    post('wpbc_test_sitemap', { url }, cfg.nonceSitemap).then(res => {
      setStatus(result, res.success ? '✓ ' + res.data?.message : '✗ ' + (res.data?.message || 'Failed'), res.success);
    });
  });

  /* ── Save settings (AJAX) ───────────────────────────────────────────────── */
  function saveSettings() {
    const form = document.querySelector('#wpbc-tab-settings form');
    if (!form) return Promise.reject('No form found');
    const body = new FormData(form);
    body.append('action', 'wpbc_save_settings');
    body.append('nonce',  cfg.nonceSave);
    return fetch(cfg.ajaxUrl, { method: 'POST', body }).then(r => r.json()).then(res => {
      if (res.success) {
        // Update runtime cfg so subsequent deploys use the freshly saved values
        const prevZoneId = cfg.savedZoneId;
        cfg.apiKeySet   = res.data.api_key_set;
        cfg.savedZoneId = res.data.pull_zone_id;
        cfg.hasZone     = !!res.data.has_zone;
        // Always update badges on any successful save
        updateBadges({ apiKey: !!res.data.api_key_set, zone: !!res.data.has_zone });
        if (res.data.configured) {
          // Fully configured — re-enable buttons and switch to edge tab
          ['js-deploy', 'js-deploy-save', 'js-update', 'js-remove',
           'js-purge', 'js-purge-url', 'js-test-connection'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.disabled = false;
          });
          document.querySelectorAll('#wpbc-purge-url-input').forEach(el => { el.disabled = false; });
          fetchAndPopulateZones(null);
          // Refresh stats whenever pull zone changes or is set for the first time
          if (res.data.pull_zone_id && res.data.pull_zone_id !== prevZoneId) {
            statsLoaded = false; // reset so next stats tab visit reloads
            loadStats();
          }
          switchTab('edge');
        }
        // Refresh DNS stats if a DNS zone ID is now saved
        const newDnsZoneId = res.data.dns_zone_id || '';
        if (newDnsZoneId && newDnsZoneId !== cfg.savedDnsZoneId) {
          cfg.savedDnsZoneId = newDnsZoneId;
          loadDnsStats(newDnsZoneId);
        }
      }
      return res;
    });
  }

  document.getElementById('js-save-only')?.addEventListener('click', function () {
    const result = document.getElementById('js-save-result');
    setStatus(result, 'Saving...', null);
    saveSettings().then(res => {
      setStatus(result, res.success ? '✓ Saved' : '✗ ' + (res.data?.message || 'Error'), res.success);
    }).catch(() => setStatus(result, '✗ Network error', false));
  });

  document.getElementById('js-save-and-test')?.addEventListener('click', function () {
    const result   = document.getElementById('js-save-result');
    const testResult = document.getElementById('js-test-result');
    setStatus(result, 'Saving...', null);
    setStatus(testResult, '', null);
    saveSettings().then(res => {
      if (!res.success) {
        setStatus(result, '✗ ' + (res.data?.message || 'Save failed'), false);
        return;
      }
      setStatus(result, '✓ Saved', true);
      setStatus(testResult, 'Testing...', null);
      return post('wpbc_test_connection', {}, cfg.nonceTest).then(tr => {
        setStatus(testResult, tr.success ? '✓ ' + tr.data.message : '✗ ' + (tr.data?.message || 'Failed'), tr.success);
        // Test confirmed the API key works — update API badge regardless of zone state
        if (tr.success) updateBadges({ apiKey: true });
      });
    }).catch(() => setStatus(result, '✗ Network error', false));
  });

  /* ── Single URL purge ───────────────────────────────────────────────────── */
  document.getElementById('js-purge-url')?.addEventListener('click', function () {
    const input  = document.getElementById('wpbc-purge-url-input');
    const result = document.getElementById('js-purge-url-result');
    const url    = input?.value?.trim();
    if (!url) { setStatus(result, '✗ Enter a URL first', false); input?.focus(); return; }
    setStatus(result, 'Purging...', null);
    post('wpbc_purge_url', { url }, cfg.noncePurgeUrl).then(res => {
      setStatus(result, res.success ? '✓ ' + (res.data?.message || 'Purged') : '✗ ' + (res.data?.message || 'Error'), res.success);
      if (res.success) input.value = '';
    }).catch(() => setStatus(result, '✗ Network error', false));
  });

  document.getElementById('wpbc-purge-url-input')?.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); document.getElementById('js-purge-url')?.click(); }
  });

  const adminBarBtn = document.getElementById('wp-admin-bar-wpbc-purge');
  if (adminBarBtn) {
    adminBarBtn.querySelector('a')?.addEventListener('click', function (e) {
      e.preventDefault();
      post('wpbc_admin_bar_purge', {}, cfg.nonceBarPurge).then(res => {
        alert(res.success ? '✓ Bunny CDN cache purged.' : '✗ Purge failed.');
      });
    });
  }


  /* ── WAF role bypass ─────────────────────────────────────────────────────── */
  const wafAllChk  = document.getElementById('wpbc-waf-all-roles');
  const roleList   = document.getElementById('wpbc-role-list');
  if (wafAllChk && roleList) {
    wafAllChk.addEventListener('change', function () {
      const allOn = this.checked;
      roleList.style.opacity       = allOn ? '0.4' : '1';
      roleList.style.pointerEvents = allOn ? 'none' : 'auto';
      roleList.querySelectorAll('input[type="checkbox"]').forEach(cb => {
        cb.checked = allOn;
      });
    });
    roleList.querySelectorAll('input[type="checkbox"]').forEach(cb => {
      cb.addEventListener('change', function () {
        const allChecked = Array.from(roleList.querySelectorAll('input[type="checkbox"]')).every(c => c.checked);
        wafAllChk.checked            = allChecked;
        roleList.style.opacity       = allChecked ? '0.4' : '1';
        roleList.style.pointerEvents = allChecked ? 'none' : 'auto';
      });
    });
  }



})();