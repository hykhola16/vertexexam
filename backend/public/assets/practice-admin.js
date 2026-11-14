(() => {
  'use strict';
  const $ = selector => document.querySelector(selector);
  const fmtDateTime = value => window.VertexDateTime.format(value);
  const state = { base: '', token: '', sessionPage: 1, sessionLast: 1, sessionQuery: '', draft: null };
  const formValue = (form, key) => String(new FormData(form).get(key) || '').trim();
  const node = (tag, className, text) => {
    const el = document.createElement(tag);
    if (className) el.className = className;
    if (text !== undefined) el.textContent = text;
    return el;
  };
  function note(message, bad = false) {
    $('#notice').textContent = String(message);
    $('#notice').classList.toggle('error', bad);
  }
  function allowedBase(value) {
    const url = new URL(value);
    const localHost = ['localhost', '127.0.0.1', window.location.hostname].includes(url.hostname);
    if (url.protocol !== 'https:' && !(url.protocol === 'http:' && localHost)) throw Error('HTTPS required outside local development');
    return url.href.replace(/\/+$/, '');
  }
  async function api(path, method = 'GET', body) {
    const headers = { Accept: 'application/json' };
    if (state.token) headers.Authorization = 'Bearer ' + state.token;
    if (body !== undefined) headers['Content-Type'] = 'application/json';
    const response = await fetch(state.base + '/api/v1/' + path, { method, headers, credentials: 'omit',
      body: body === undefined ? undefined : JSON.stringify(body) });
    let out;
    try { out = await response.json(); } catch { throw Error('HTTP ' + response.status + ': invalid API response'); }
    if (!response.ok || out.ok === false) throw Error(out.error || out.message || Object.values(out.errors || {}).flat().join('; ') || 'HTTP ' + response.status);
    return out.data;
  }
  function tabs(name) {
    document.querySelectorAll('[data-tab]').forEach(button => button.setAttribute('aria-selected', String(button.dataset.tab === name)));
    for (const section of ['overview', 'sessions', 'rules']) $('#tab-' + section).hidden = section !== name;
  }
  function replaceCodeBox(id, className) {
    const old = $('#' + id);
    if (!old || old.tagName !== 'PRE') return old;
    const replacement = node('div', className);
    replacement.id = id;
    old.replaceWith(replacement);
    return replacement;
  }
  function metric(label, value, help = '') {
    const card = node('article', 'admin-metric');
    card.append(node('span', '', label), node('strong', '', value), node('small', '', help));
    return card;
  }
  async function overview() {
    const data = await api('admin/practice/overview');
    const box = replaceCodeBox('overview', 'admin-metrics');
    box.replaceChildren(
      metric('All sessions', data.sessions, 'Selected scope'),
      metric('Active', data.active, 'Currently open'),
      metric('Finished', data.finished, 'Submitted or expired'),
      metric('Evidence exports', data.evidence_exports, 'Separate from official results')
    );
    const modes = node('div', 'admin-mode-summary');
    for (const [mode, total] of Object.entries(data.by_mode || {})) modes.append(metric(mode.replaceAll('_', ' '), total));
    if (modes.childElementCount) box.append(modes);
  }
  function ensureSessionPager() {
    let pager = $('#practice-session-pager');
    if (pager) return pager;
    pager = node('div', 'admin-paging');
    pager.id = 'practice-session-pager';
    const prev = node('button', 'btn', 'Previous'); prev.type = 'button'; prev.id = 'sessions-prev';
    const label = node('span', '', 'Page 1'); label.id = 'sessions-page';
    const next = node('button', 'btn', 'Next'); next.type = 'button'; next.id = 'sessions-next';
    pager.append(prev, label, next);
    $('#sessions').after(pager);
    prev.onclick = () => { if (state.sessionPage > 1) { state.sessionPage--; sessions().catch(e => note(e.message, true)); } };
    next.onclick = () => { if (state.sessionPage < state.sessionLast) { state.sessionPage++; sessions().catch(e => note(e.message, true)); } };
    return pager;
  }
  function statusBadge(status) {
    return node('span', 'admin-status status-' + String(status).replace(/[^a-z_-]/gi, ''), status);
  }
  async function sessions() {
    const result = await api(`admin/practice/sessions?per_page=25&page=${state.sessionPage}${state.sessionQuery}`);
    state.sessionLast = result.last_page || 1;
    const box = replaceCodeBox('sessions', 'admin-table-wrap');
    box.replaceChildren();
    const table = node('table', 'admin-table');
    const head = document.createElement('thead');
    head.innerHTML = '<tr><th>ID</th><th>Student</th><th>Exam</th><th>Mode</th><th>Questions</th><th>Status</th><th>Started</th></tr>';
    const body = document.createElement('tbody');
    for (const row of result.data || []) {
      const tr = document.createElement('tr');
      for (const value of [row.id, row.user_id, row.exam_id, String(row.mode || '').replaceAll('_', ' '), row.question_count]) tr.append(node('td', '', value));
      const status = document.createElement('td'); status.append(statusBadge(row.status)); tr.append(status);
      tr.append(node('td', '', fmtDateTime(row.started_at)));
      body.append(tr);
    }
    table.append(head, body); box.append(table);
    if (!body.childElementCount) box.append(node('p', 'hint', 'No sessions found for these filters.'));
    ensureSessionPager();
    $('#sessions-page').textContent = `Page ${state.sessionPage} / ${state.sessionLast} · ${result.total || 0} sessions`;
    $('#sessions-prev').disabled = state.sessionPage <= 1;
    $('#sessions-next').disabled = state.sessionPage >= state.sessionLast;
  }
  function ensureRuleButtons() {
    const form = $('#draft');
    const submit = form.querySelector('button[type="submit"], button:not([type])');
    if (submit) { submit.id = 'save-rule-draft'; submit.textContent = state.draft ? 'Save Draft Changes' : 'Create Draft'; }
    let discard = $('#discard-rule-draft');
    if (!discard) {
      discard = node('button', 'btn', 'Discard Draft'); discard.type = 'button'; discard.id = 'discard-rule-draft';
      submit?.after(discard);
      discard.onclick = discardDraft;
    }
    discard.hidden = !state.draft;
    const publish = $('#publish');
    publish.elements.version.value = state.draft?.version || '';
    publish.querySelector('button[type="submit"]').disabled = !state.draft;
  }
  function renderRuleHistory(versions) {
    const box = replaceCodeBox('rules', 'rule-history');
    box.replaceChildren();
    for (const version of versions) {
      const card = node('article', 'rule-version');
      const top = node('div', 'rule-version-top');
      top.append(node('strong', '', `Version ${version.version}`), statusBadge(version.status));
      card.append(top, node('p', 'hint', `Revision ${version.revision || 1} · ${version.published_at ? 'Published ' + fmtDateTime(version.published_at) : 'Not published'}`));
      const details = document.createElement('details'); details.className = 'technical-details';
      details.append(node('summary', '', 'Technical details'), node('code', '', 'SHA-256 ' + version.rules_sha256));
      card.append(details); box.append(card);
    }
  }
  async function rules() {
    const [schema, versions] = await Promise.all([api('admin/practice/rules/schema'), api('admin/practice/rules')]);
    window.VertexRuleGuide.configure('practice', schema);
    state.draft = versions.find(item => item.status === 'draft') || null;
    const active = versions.find(item => item.status === 'published') || null;
    const editable = state.draft || active;
    if (!editable) throw Error('Practice rules are not seeded');
    window.VertexRuleGuide.load('practice', editable.rules_json, { message: state.draft
      ? `Draft v${state.draft.version}, revision ${state.draft.revision}. Save karne par isi draft ka naya revision बनेगा.`
      : `Published v${active.version} loaded. Change karke Create Draft karein.` });
    renderRuleHistory(versions);
    ensureRuleButtons();
  }
  async function discardDraft() {
    if (!state.draft || !confirm(`Discard unpublished practice draft v${state.draft.version}?`)) return;
    try {
      await api(`admin/practice/rules/${state.draft.version}/draft`, 'DELETE', { expected_revision: state.draft.revision });
      note('Draft discarded. Published policy was not changed.'); await rules();
    } catch (error) { note(error.message, true); }
  }

  document.querySelectorAll('[data-tab]').forEach(button => button.addEventListener('click', () => tabs(button.dataset.tab)));
  $('#login-form').addEventListener('submit', async event => {
    event.preventDefault();
    try {
      const form = event.target; state.base = allowedBase(formValue(form, 'api'));
      const result = await api('auth/login/password', 'POST', { identifier: formValue(form, 'identifier'), password: formValue(form, 'password'), device_name: 'vertex-practice-admin' });
      state.token = result.access_token; form.querySelector('[name=password]').value = '';
      if (!state.token) throw Error('Backend did not issue a session token');
      await Promise.all([overview(), rules(), sessions()]);
      $('#login-panel').hidden = true; $('#dashboard').hidden = false; note('Authenticated admin API connected.');
    } catch (error) { state.token = ''; note(error.message, true); }
  });
  $('#reload').onclick = () => overview().catch(e => note(e.message, true));
  $('#reload-rules').onclick = () => rules().catch(e => note(e.message, true));
  $('#reload-sessions').onclick = () => sessions().catch(e => note(e.message, true));
  $('#filter').onsubmit = event => {
    event.preventDefault(); const params = new URLSearchParams();
    for (const [key, value] of new FormData(event.target)) if (value) params.set(key, value);
    state.sessionPage = 1; state.sessionQuery = params.size ? '&' + params.toString() : '';
    sessions().catch(e => note(e.message, true));
  };
  $('#draft').onsubmit = async event => {
    event.preventDefault();
    try {
      const payload = { rules: window.VertexRuleGuide.values('practice') };
      const result = state.draft
        ? await api(`admin/practice/rules/${state.draft.version}/draft`, 'PATCH', { ...payload, expected_revision: state.draft.revision })
        : await api('admin/practice/rules/draft', 'POST', payload);
      note(`Draft v${result.version}, revision ${result.revision} saved.`); await rules();
    } catch (error) { note(error.message, true); }
  };
  $('#publish').onsubmit = async event => {
    event.preventDefault();
    if (!state.draft || !confirm('Publish this practice policy for future sessions?')) return;
    try {
      await api(`admin/practice/rules/${state.draft.version}/publish`, 'POST', { expected_revision: state.draft.revision });
      note(`Published rule version ${state.draft.version}; old sessions remain frozen.`); await rules();
    } catch (error) { note(error.message, true); }
  };
  $('#expire').onclick = async () => {
    try { const out = await api('admin/practice/expire', 'POST', { limit: 100 }); note('Finalized expired sessions: ' + out.expired); await Promise.all([overview(), sessions()]); }
    catch (error) { note(error.message, true); }
  };
  window.addEventListener('message', async event => {
    if(window.parent===window||event.source!==window.parent||event.origin!==window.location.origin)return;
    const data = event.data;
    if (!data || data.type !== 'vertex-admin-session-v1' || typeof data.base !== 'string' || typeof data.token !== 'string' || data.token.length < 10) return;
    try {
      state.base = allowedBase(data.base); state.token = data.token;
      await Promise.all([overview(), rules(), sessions()]);
      $('#login-panel').hidden = true; $('#dashboard').hidden = false; note('Connected through the central Admin Console.');
    } catch (error) { note(error.message, true); }
  });
})();
