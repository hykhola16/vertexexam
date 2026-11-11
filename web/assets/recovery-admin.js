(() => {
  'use strict';
  const $ = selector => document.querySelector(selector);
  const state = { token: '', base: '', draft: null, sessionPage: 1, sessionLast: 1, eventPage: 1, eventLast: 1 };
  const make = (tag, className, text) => { const el = document.createElement(tag); if (className) el.className = className; if (text !== undefined) el.textContent = text; return el; };
  function note(message, error = false) { $('#notice').textContent = String(message); $('#notice').classList.toggle('error', error); }
  function allowedBase(value) {
    const url = new URL(value); const local = ['localhost', '127.0.0.1', window.location.hostname].includes(url.hostname);
    if (url.protocol !== 'https:' && !(url.protocol === 'http:' && local)) throw Error('HTTPS required outside local development');
    return url.href.replace(/\/+$/, '');
  }
  async function api(path, method = 'GET', body) {
    const headers = { Accept: 'application/json' }; if (state.token) headers.Authorization = 'Bearer ' + state.token;
    if (body !== undefined) headers['Content-Type'] = 'application/json';
    const response = await fetch(state.base + '/api/v1/' + path, { method, headers, credentials: 'omit', body: body === undefined ? undefined : JSON.stringify(body) });
    let out; try { out = await response.json(); } catch { throw Error('Invalid API response (' + response.status + ')'); }
    if (!response.ok || out.ok === false) throw Error(out.error || out.message || Object.values(out.errors || {}).flat().join('; ') || 'HTTP ' + response.status);
    return out.data;
  }
  function replacePre(id, className) {
    const old = $('#' + id); if (old?.tagName !== 'PRE') return old;
    const replacement = make('div', className); replacement.id = id; old.replaceWith(replacement); return replacement;
  }
  function status(value) { return make('span', 'admin-status status-' + String(value || '').replace(/[^a-z_-]/gi, ''), value || 'unknown'); }
  function renderOverview(data) {
    const labels = { active_sessions: 'Active sessions', provisional_concepts: 'Provisional concepts', verified_concepts: 'Verified concepts', needs_practice: 'Needs practice', revisions_due: 'Revisions due' };
    const box = $('#overview'); box.replaceChildren();
    for (const [key, value] of Object.entries(data)) { const card = make('div', 'recovery-metric'); card.append(make('span', '', labels[key] || key), make('strong', '', value)); box.append(card); }
  }
  function ensurePager(kind, after) {
    if ($('#' + kind + '-pager')) return;
    const pager = make('div', 'admin-paging'); pager.id = kind + '-pager';
    const prev = make('button', 'btn small', 'Previous'); prev.type = 'button'; prev.id = kind + '-prev';
    const label = make('span', 'hint', 'Page 1'); label.id = kind + '-page';
    const next = make('button', 'btn small', 'Next'); next.type = 'button'; next.id = kind + '-next';
    pager.append(prev, label, next); after.after(pager);
    prev.onclick = () => changePage(kind, -1); next.onclick = () => changePage(kind, 1);
  }
  function changePage(kind, delta) {
    const key = kind === 'sessions' ? 'sessionPage' : 'eventPage'; const lastKey = kind === 'sessions' ? 'sessionLast' : 'eventLast';
    const next = state[key] + delta; if (next < 1 || next > state[lastKey]) return; state[key] = next;
    (kind === 'sessions' ? loadSessions() : loadEvents()).catch(error => note(error.message, true));
  }
  async function loadSessions() {
    const data = await api(`admin/recovery/sessions?per_page=25&page=${state.sessionPage}`); state.sessionLast = data.last_page || 1;
    const box = replacePre('sessions', 'admin-table-wrap'); box.replaceChildren();
    const table = make('table', 'admin-table'); const head = document.createElement('thead');
    head.innerHTML = '<tr><th>ID</th><th>Student</th><th>Exam</th><th>Mode</th><th>Phase</th><th>Questions</th><th>Status</th><th>Started</th></tr>';
    const body = document.createElement('tbody');
    for (const row of data.data || []) {
      const tr = document.createElement('tr');
      for (const value of [row.id, row.user_id, row.exam_id, row.mode, row.phase, row.question_count]) tr.append(make('td', '', value));
      const badge = document.createElement('td'); badge.append(status(row.status)); tr.append(badge, make('td', '', row.started_at ? new Date(row.started_at).toLocaleString() : '—')); body.append(tr);
    }
    table.append(head, body); box.append(table); if (!body.childElementCount) box.append(make('p', 'hint', 'No recovery sessions found.'));
    ensurePager('sessions', box); $('#sessions-page').textContent = `Page ${state.sessionPage} / ${state.sessionLast} · ${data.total || 0} sessions`;
    $('#sessions-prev').disabled = state.sessionPage <= 1; $('#sessions-next').disabled = state.sessionPage >= state.sessionLast;
  }
  async function loadEvents() {
    const data = await api(`admin/recovery/events?per_page=25&page=${state.eventPage}`); state.eventLast = data.last_page || 1;
    const box = replacePre('events', 'recovery-timeline'); box.replaceChildren();
    for (const row of data.data || []) {
      const item = make('article', 'timeline-event');
      const transition = make('div', 'timeline-transition'); transition.append(status(row.previous_status), make('span', 'timeline-arrow', '→'), status(row.next_status));
      item.append(transition, make('strong', '', row.reason || 'State transition'), make('p', 'hint', `State #${row.state_id} · Session ${row.session_id || '—'} · ${row.created_at ? new Date(row.created_at).toLocaleString() : '—'}`)); box.append(item);
    }
    if (!box.childElementCount) box.append(make('p', 'hint', 'No recovery state events found.'));
    ensurePager('events', box); $('#events-page').textContent = `Page ${state.eventPage} / ${state.eventLast} · ${data.total || 0} events`;
    $('#events-prev').disabled = state.eventPage <= 1; $('#events-next').disabled = state.eventPage >= state.eventLast;
  }
  function ensureRuleActions() {
    const save = $('#draft-form button:not([type]), #draft-form button[type="submit"]');
    if (save) { save.id = 'save-rule-draft'; save.textContent = state.draft ? 'Save Draft Changes' : 'Create Draft'; }
    let discard = $('#discard-rule-draft');
    if (!discard) { discard = make('button', 'btn danger', 'Discard Draft'); discard.type = 'button'; discard.id = 'discard-rule-draft'; save?.after(discard); discard.onclick = discardDraft; }
    discard.hidden = !state.draft; $('#version').value = state.draft?.version || ''; $('#publish').disabled = !state.draft;
  }
  async function loadRules() {
    const [schema, paged] = await Promise.all([api('admin/recovery/rules/schema'), api('admin/recovery/rules')]);
    const versions = paged.data || []; state.draft = versions.find(item => item.status === 'draft') || null;
    const published = versions.find(item => item.status === 'published') || null; const editable = state.draft || published;
    if (!editable) throw Error('Recovery rules are not seeded');
    window.VertexRuleGuide.configure('recovery', schema);
    window.VertexRuleGuide.load('recovery', editable.rules_json, { message: state.draft
      ? `Editing draft v${state.draft.version}, revision ${state.draft.revision}.`
      : `Published v${published.version} loaded. Change fields to create a draft.` });
    $('#rules-meta').textContent = state.draft
      ? `Draft version ${state.draft.version}, revision ${state.draft.revision} · Published version ${published?.version || 'none'}`
      : `Published version ${published.version} · No pending draft`;
    ensureRuleActions();
  }
  async function refresh() {
    try { const overview = await api('admin/recovery/overview'); renderOverview(overview); await Promise.all([loadSessions(), loadEvents(), loadRules()]); note('Recovery monitoring loaded from live backend.'); }
    catch (error) { note(error.message, true); }
  }
  async function discardDraft() {
    if (!state.draft || !confirm(`Discard unpublished recovery draft v${state.draft.version}?`)) return;
    try { await api(`admin/recovery/rules/${state.draft.version}/draft`, 'DELETE', { expected_revision: state.draft.revision }); note('Draft discarded. Published rules unchanged.'); await loadRules(); }
    catch (error) { note(error.message, true); }
  }
  $('#login-form').onsubmit = async event => {
    event.preventDefault();
    try { const form = event.target; state.base = allowedBase(form.backend.value); const result = await api('auth/login/password', 'POST', { identifier: form.identifier.value, password: form.password.value, device_name: 'vertex-recovery-admin' }); state.token = result.access_token || ''; if (!state.token) throw Error('Token missing'); form.password.value = ''; $('#login-panel').hidden = true; $('#workspace').hidden = false; await refresh(); }
    catch (error) { note(error.message, true); }
  };
  $('#refresh').onclick = refresh;
  $('#draft-form').onsubmit = async event => {
    event.preventDefault();
    try { const payload = { rules: window.VertexRuleGuide.values('recovery') }; const result = state.draft
      ? await api(`admin/recovery/rules/${state.draft.version}/draft`, 'PATCH', { ...payload, expected_revision: state.draft.revision })
      : await api('admin/recovery/rules/draft', 'POST', payload);
      note(`Recovery draft v${result.version}, revision ${result.revision} saved.`); await loadRules(); }
    catch (error) { note(error.message, true); }
  };
  $('#publish').onclick = async () => {
    if (!state.draft || !confirm('Publish recovery rules? Already started sessions keep their frozen version.')) return;
    try { await api(`admin/recovery/rules/${state.draft.version}/publish`, 'POST', { expected_revision: state.draft.revision }); note('Recovery rules published.'); await loadRules(); }
    catch (error) { note(error.message, true); }
  };
  window.addEventListener('message', async event => {
    if(window.parent===window||event.source!==window.parent||event.origin!==window.location.origin)return;
    const data = event.data; if (!data || data.type !== 'vertex-admin-session-v1' || typeof data.base !== 'string' || typeof data.token !== 'string' || data.token.length < 10) return;
    try { state.base = allowedBase(data.base); state.token = data.token; $('#login-panel').hidden = true; $('#workspace').hidden = false; await refresh(); note('Connected through the central Admin Console.'); }
    catch (error) { note(error.message, true); }
  });
})();
