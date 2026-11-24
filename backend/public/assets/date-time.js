(function (global) {
  'use strict';

  const DATE_ONLY = /^(\d{4})-(\d{2})-(\d{2})$/;
  const DATE_TIME_WITHOUT_ZONE = /^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?$/;
  const formatter = new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Kolkata',
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hour12: true
  });

  function format(value, fallback) {
    const empty = fallback === undefined ? '—' : fallback;
    if (value === null || value === undefined || value === '') return empty;

    const raw = String(value).trim();
    const dateOnly = raw.match(DATE_ONLY);
    if (dateOnly) return dateOnly[3] + '/' + dateOnly[2] + '/' + dateOnly[1];

    const normalized = DATE_TIME_WITHOUT_ZONE.test(raw)
      ? raw.replace(' ', 'T') + '+05:30'
      : raw;
    const date = new Date(normalized);
    if (!Number.isFinite(date.getTime())) return raw;

    const parts = Object.fromEntries(
      formatter.formatToParts(date)
        .filter(part => part.type !== 'literal')
        .map(part => [part.type, part.value])
    );
    return parts.day + '/' + parts.month + '/' + parts.year + ', ' +
      parts.hour + ':' + parts.minute + ' ' + String(parts.dayPeriod || '').toUpperCase();
  }

  function isDateKey(key) {
    return /(?:_at|_date|_time)$/.test(String(key || '')) ||
      ['date', 'timestamp', 'registered_at'].includes(String(key || ''));
  }

  const ISO_IN_TEXT = /\b\d{4}-\d{2}-\d{2}(?:(?:T| )\d{2}:\d{2}(?::\d{2}(?:\.\d{1,9})?)?(?:Z|[+-]\d{2}:\d{2})?)?\b/g;
  const ignoredParents = new Set(['SCRIPT', 'STYLE', 'TEXTAREA', 'INPUT', 'CODE']);

  function formatTextNode(node) {
    if (!node || node.nodeType !== Node.TEXT_NODE || ignoredParents.has(node.parentElement?.tagName)) return;
    const current = node.nodeValue || '';
    if (!ISO_IN_TEXT.test(current)) {
      ISO_IN_TEXT.lastIndex = 0;
      return;
    }
    ISO_IN_TEXT.lastIndex = 0;
    node.nodeValue = current.replace(ISO_IN_TEXT, match => format(match, match));
  }

  function formatTree(root) {
    if (!root) return;
    if (root.nodeType === Node.TEXT_NODE) {
      formatTextNode(root);
      return;
    }
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    let node;
    while ((node = walker.nextNode())) formatTextNode(node);
  }

  function startDisplayGuard() {
    formatTree(document.body);
    new MutationObserver(records => {
      for (const record of records) {
        if (record.type === 'characterData') formatTextNode(record.target);
        for (const node of record.addedNodes) formatTree(node);
      }
    }).observe(document.body, { childList: true, subtree: true, characterData: true });
  }

  global.VertexDateTime = Object.freeze({ format, isDateKey });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', startDisplayGuard, { once: true });
  else startDisplayGuard();
})(window);
