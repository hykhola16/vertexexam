/* Backend-driven, versioned rule editor shared by Weakness, Practice and Recovery. */
(() => {
  'use strict';

  const pageConfig = {
    weakness: { form: '#rules-form', textarea: '[name="rules"]' },
    practice: { form: '#draft', textarea: '[name="rules"]' },
    recovery: { form: '#draft-form', textarea: '#rule-json' }
  };
  const instances = {};
  const make = (tag, className, text) => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
  };

  function configure(mode, schema) {
    const location = pageConfig[mode];
    if (!location || !schema?.fields?.length) return null;
    instances[mode]?.panel?.remove();
    const form = document.querySelector(location.form);
    const textarea = form?.querySelector(location.textarea);
    const sourceLabel = textarea?.closest('label');
    if (!form || !textarea || !sourceLabel?.parentNode) return null;

    const panel = make('section', 'vrg-panel');
    const heading = make('div', 'vrg-header');
    heading.append(make('h3', 'vrg-heading', schema.title || 'Rule settings'));
    heading.append(make('span', 'vrg-badge', 'Backend schema v' + (schema.schema_version || 1)));
    panel.append(heading, make('p', 'vrg-intro',
      'Fields aur limits backend se load hue hain. Save karne par draft update hoga; students par asar Publish ke baad hoga.'));

    const grid = make('div', 'vrg-grid');
    const inputs = {};
    for (const field of schema.fields) {
      const card = make('div', 'vrg-card');
      const id = `vrg-${mode}-${field.key}`;
      const label = make('label', 'vrg-label', field.label);
      label.htmlFor = id;
      card.append(label);
      if (field.readonly || field.type === 'fixed') {
        const fixed = make('div', 'vrg-static');
        fixed.id = id;
        card.append(fixed);
        inputs[field.key] = fixed;
      } else {
        const input = make('input', 'vrg-input');
        input.id = id;
        input.type = 'number';
        input.min = String(field.min);
        input.max = String(field.max);
        input.step = String(field.step ?? 1);
        input.required = true;
        input.disabled = true;
        card.append(input);
        inputs[field.key] = input;
        input.addEventListener('input', () => sync(instances[mode]));
      }
      if (field.suffix) card.append(make('span', 'vrg-suffix', field.suffix));
      card.append(make('p', 'vrg-help', field.help || ''));
      card.append(make('p', 'vrg-recommendation', `Default: ${format(field, field.default)}`));
      grid.append(card);
    }
    panel.append(grid);
    const status = make('p', 'vrg-status', 'Rule versions load ho rahe hain…');
    status.setAttribute('role', 'status');
    status.setAttribute('aria-live', 'polite');
    panel.append(status);
    let details = sourceLabel.closest('details');
    const anchor = details || sourceLabel;
    anchor.parentNode.insertBefore(panel, anchor);
    if (!details) {
      details = make('details', 'vrg-details');
      details.append(make('summary', '', 'Technical details: generated JSON'));
      sourceLabel.parentNode.insertBefore(details, sourceLabel);
      details.append(sourceLabel);
    }
    textarea.readOnly = true;
    textarea.classList.add('vrg-json');
    const instance = { mode, schema, form, textarea, panel, inputs, status, rules: null, valid: false };
    instances[mode] = instance;
    return instance;
  }

  function format(field, value) {
    if (field.type === 'percent_bps') return `${Number(value || 0) / 100}%`;
    if (Array.isArray(value)) return value.join(', ');
    return String(value ?? '—') + (field.suffix && field.type !== 'percent_bps' ? ` ${field.suffix}` : '');
  }

  function load(mode, rules, options = {}) {
    const instance = instances[mode];
    if (!instance || !rules || typeof rules !== 'object') return false;
    const expected = instance.schema.fields.map(field => field.key);
    if (expected.some(key => !(key in rules)) || Object.keys(rules).some(key => !expected.includes(key))) {
      instance.status.textContent = 'Backend rule keys schema se match nahi karte. Editing safety ke liye roki gayi hai.';
      instance.status.classList.add('vrg-error');
      return false;
    }
    instance.rules = JSON.parse(JSON.stringify(rules));
    for (const field of instance.schema.fields) {
      const control = instance.inputs[field.key];
      if (control instanceof HTMLInputElement) {
        control.value = String(field.type === 'percent_bps' ? Number(rules[field.key]) / 100 : rules[field.key]);
        control.disabled = options.editable === false;
      } else if (control) {
        control.textContent = format(field, rules[field.key]);
      }
    }
    sync(instance);
    if (options.message) instance.status.textContent = options.message;
    return true;
  }

  function sync(instance) {
    if (!instance?.rules) return;
    const next = JSON.parse(JSON.stringify(instance.rules));
    const errors = [];
    for (const field of instance.schema.fields) {
      const control = instance.inputs[field.key];
      if (!(control instanceof HTMLInputElement)) continue;
      const shown = Number(control.value);
      const value = field.type === 'percent_bps' ? Math.round(shown * 100) : shown;
      if (!Number.isFinite(shown) || shown < Number(field.min) || shown > Number(field.max) || !Number.isInteger(value)) {
        errors.push(field.label);
      } else next[field.key] = value;
    }
    if (instance.mode === 'weakness') {
      if (next.minimum_distinct_tests > next.minimum_independent_questions) errors.push('Distinct tests cannot exceed independent questions');
      if (!(next.critical_mastery_bps < next.high_mastery_bps && next.high_mastery_bps < next.moderate_mastery_bps)) {
        errors.push('Threshold order must be Critical < High < Moderate');
      }
    }
    if (instance.mode === 'practice' && next.default_questions > next.max_questions) {
      errors.push('Default questions cannot exceed maximum questions');
    }
    instance.valid = errors.length === 0;
    instance.status.classList.toggle('vrg-error', !instance.valid);
    instance.status.textContent = instance.valid
      ? 'Settings valid hain. Save Draft se changes safe draft me rahenge.'
      : 'Please correct: ' + errors.join('; ');
    if (instance.valid) {
      instance.rules = next;
      instance.textarea.value = JSON.stringify(next, null, 2);
    }
    const submit = instance.form.querySelector('[type="submit"]');
    if (submit) submit.disabled = !instance.valid;
  }

  function values(mode) {
    const instance = instances[mode];
    if (!instance?.valid) throw new Error('Rule form is not valid');
    return JSON.parse(JSON.stringify(instance.rules));
  }

  window.VertexRuleGuide = { configure, load, values };
})();
