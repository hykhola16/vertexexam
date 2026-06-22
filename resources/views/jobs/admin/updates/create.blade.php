@php
    $icon = static function (string $name): string {
        return match ($name) {
            'briefcase-business' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M8 6V4.8A1.8 1.8 0 0 1 9.8 3h4.4A1.8 1.8 0 0 1 16 4.8V6"/><rect x="3" y="6" width="18" height="14" rx="2.4"/><path d="M3 11.5h18"/><path d="M10 11.5v2h4v-2"/></svg>',
            'trophy' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M8 21h8"/><path d="M12 17v4"/><path d="M7 4h10v5a5 5 0 0 1-10 0Z"/><path d="M5 6H3v2a4 4 0 0 0 4 4h1"/><path d="M19 6h2v2a4 4 0 0 1-4 4h-1"/></svg>',
            'badge-id-card' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2.4"/><path d="M8 10h8"/><path d="M8 14h5"/><circle cx="17" cy="12" r="2"/></svg>',
            'key-round' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="7.5" cy="15.5" r="4.5"/><path d="m21 2-9.6 9.6"/><path d="M16 5h4v4"/><path d="M18 7l2 2"/></svg>',
            'file-text' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H7a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/><path d="M10 9H8"/></svg>',
            'map-pin' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-5.15 7-11a7 7 0 1 0-14 0c0 5.85 7 11 7 11Z"/><circle cx="12" cy="10" r="2.7"/></svg>',
            'graduation-cap' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m2 9 10-5 10 5-10 5Z"/><path d="M6 11v5c0 1.7 2.7 3 6 3s6-1.3 6-3v-5"/><path d="M22 9v6"/></svg>',
            'list-checks' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m9 11 2 2 4-4"/><path d="M20 6H9"/><path d="M20 12H15"/><path d="M20 18H9"/><path d="M5 6h.01"/><path d="M5 12h.01"/><path d="M5 18h.01"/></svg>',
            'indian-rupee' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12"/><path d="M6 8h12"/><path d="M6 13h7"/><path d="m6 21 8-8"/><path d="M14 13c2.2 0 4-1.8 4-4s-1.8-4-4-4"/></svg>',
            'files' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v12"/><path d="M14 2v6h6"/><path d="M18 22H10a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h5l5 5v9a2 2 0 0 1-2 2Z"/></svg>',
            'wallet-cards' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="14" rx="2.4"/><path d="M16 12h4"/><path d="M6 10h6"/></svg>',
            'external-link' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 5h5v5"/><path d="M10 14 19 5"/><path d="M19 14v4a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h4"/></svg>',
            'search-check' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m2 2 20 20"/><path d="m9 11 2 2 4-4"/><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>',
            'send' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2 11 13"/><path d="m22 2-7 20-4-9-9-4Z"/></svg>',
            'badge-check' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m7 10 5-7 5 7"/><path d="m7 14 5 7 5-7"/><path d="m3 12 4 2 10-4 4 2"/><path d="m9 12 2 2 4-4"/></svg>',
            'save' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M15.2 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7.8L15.2 3Z"/><path d="M17 21v-8H7v8"/><path d="M7 3v5h8"/></svg>',
            'eye' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M2.06 12C3.67 8.55 7.43 6 12 6s8.33 2.55 9.94 6c-1.61 3.45-5.37 6-9.94 6s-8.33-2.55-9.94-6Z"/><circle cx="12" cy="12" r="2.5"/></svg>',
            'arrow-left' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/><path d="M9 12h12"/></svg>',
            'plus' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"><path d="M12 5v14"/><path d="M5 12h14"/></svg>',
            'calendar-days' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2.4"/><path d="M8 3v4"/><path d="M16 3v4"/><path d="M3 10h18"/><path d="M8 14h.01"/><path d="M12 14h.01"/><path d="M16 14h.01"/><path d="M8 18h.01"/><path d="M12 18h.01"/><path d="M16 18h.01"/></svg>',
            'image' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2.4"/><circle cx="9" cy="10" r="1.4"/><path d="m21 15-4.5-4.5L9 18"/></svg>',
            'tags' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41 11 3H4v7l9.59 9.59a2 2 0 0 0 2.82 0l4.18-4.18a2 2 0 0 0 0-2.82Z"/><path d="M7 7h.01"/></svg>',
            'layers' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5"/><path d="m3 16 9 5 9-5"/></svg>',
            'hash' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 9h16"/><path d="M4 15h16"/><path d="m10 3-2 18"/><path d="m16 3-2 18"/></svg>',
            'clock' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
            'pin' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 17v5"/><path d="M5 8.5 12 2l7 6.5-3 2.5v6H8v-6Z"/></svg>',
            'bell' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M15 17h5l-1.4-1.4a2 2 0 0 1-.6-1.4V11a6 6 0 0 0-12 0v3.2a2 2 0 0 1-.6 1.4L4 17h5"/><path d="M10 21h4"/></svg>',
            'shield-alert' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 5 6v5.6c0 4.1 2.7 7.9 7 9.4 4.3-1.5 7-5.3 7-9.4V6l-7-3Z"/><path d="M12 8v4"/><path d="M12 16h.01"/></svg>',
            'trash' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>',
            'copy' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>',
            'check-circle' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m9 12 2 2 4-4"/></svg>',
            'circle' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><circle cx="12" cy="12" r="9"/></svg>',
            'globe' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a15 15 0 0 1 0 18"/><path d="M12 3a15 15 0 0 0 0 18"/></svg>',
            default => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><circle cx="12" cy="12" r="8"/></svg>',
        };
    };
@endphp

<x-layouts.jobs-admin title="Create New Update" :sidebar-items="$sidebarItems">
    <style>
        [x-cloak] { display: none !important; }
        .jobs-create-page { display: grid; gap: 16px; }
        .jobs-create-card { background: #FFFFFF; border: 1px solid #ECEFFA; border-radius: 20px; box-shadow: 0 10px 30px rgba(31, 41, 55, 0.04); }
        .jobs-create-header { border-radius: 22px; padding: 20px 22px; display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
        .jobs-create-eyebrow { margin: 0 0 6px; font-size: 11px; font-weight: 700; letter-spacing: 1.6px; color: #7C3AED; text-transform: uppercase; }
        .jobs-create-title { margin: 0; font-size: 27px; font-weight: 700; line-height: 1.2; color: #0F172A; }
        .jobs-create-subtitle { margin: 6px 0 0; font-size: 13.5px; line-height: 1.6; color: #64748B; }
        .jobs-create-header-actions { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
        .jobs-create-backbtn, .jobs-create-previewbtn { height: 42px; padding: 0 16px; border-radius: 12px; border: 1px solid #E5EAF5; background: #FFFFFF; color: #475569; font-size: 12.5px; font-weight: 600; display: inline-flex; align-items: center; justify-content: center; gap: 8px; }
        .jobs-create-previewbtn { color: #7C3AED; border-color: #DCCFFF; background: #FBF8FF; }
        .jobs-create-previewbtn[disabled] { opacity: .55; cursor: not-allowed; }
        .jobs-create-header svg, .jobs-create-sectionicon svg, .jobs-create-action svg, .jobs-create-quality svg, .jobs-create-chip svg, .jobs-create-typecheck svg { width: 16px; height: 16px; flex-shrink: 0; }
        .jobs-create-layout { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 18px; align-items: start; }
        .jobs-create-main, .jobs-create-sidebar { min-width: 0; display: grid; gap: 16px; }
        .jobs-create-sidebar { position: sticky; top: 18px; align-self: start; }
        .jobs-create-section { padding: 20px; }
        .jobs-create-sectionhead { display: flex; align-items: flex-start; gap: 10px; margin-bottom: 16px; }
        .jobs-create-sectionicon { width: 38px; height: 38px; border-radius: 12px; background: #F3E8FF; color: #7C3AED; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .jobs-create-sectiontitle { margin: 0; font-size: 15px; font-weight: 700; color: #0F172A; }
        .jobs-create-sectionhelp { margin: 3px 0 0; font-size: 11px; color: #64748B; }
        .jobs-create-formgrid-2, .jobs-create-formgrid-3, .jobs-create-formgrid-4 { display: grid; gap: 14px; }
        .jobs-create-formgrid-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .jobs-create-formgrid-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .jobs-create-formgrid-4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        .jobs-create-field label, .jobs-create-label { display: block; margin-bottom: 6px; font-size: 11px; font-weight: 600; color: #475569; }
        .jobs-create-required { color: #DC2626; }
        .jobs-create-input, .jobs-create-select, .jobs-create-textarea { width: 100%; border: 1px solid #DDE3EE; border-radius: 11px; background: #FFFFFF; font-size: 12.5px; color: #0F172A; }
        .jobs-create-input, .jobs-create-select { height: 44px; padding: 0 12px; }
        .jobs-create-textarea { min-height: 110px; padding: 12px; line-height: 1.6; resize: vertical; }
        .jobs-create-editor { min-height: 150px; }
        .jobs-create-input:focus, .jobs-create-select:focus, .jobs-create-textarea:focus { border-color: #7C3AED; box-shadow: 0 0 0 3px rgba(124,58,237,0.10); outline: none; }
        .jobs-create-help { margin-top: 5px; font-size: 10px; color: #94A3B8; }
        .jobs-create-error { margin-top: 5px; font-size: 10.5px; color: #DC2626; }
        .jobs-create-charcount { font-size: 10px; color: #94A3B8; text-align: right; margin-top: 5px; }
        .jobs-create-mini-master { margin-top: 12px; padding: 12px; border-radius: 14px; border: 1px solid #E5EAF5; background: #FAFBFF; display: grid; gap: 10px; }
        .jobs-create-mini-master__head { display: flex; justify-content: space-between; gap: 12px; align-items: flex-start; }
        .jobs-create-mini-master__title { margin: 0; font-size: 11px; font-weight: 700; color: #0F172A; }
        .jobs-create-mini-master__sub { margin: 3px 0 0; font-size: 10px; line-height: 1.5; color: #64748B; }
        .jobs-create-mini-master__full { grid-column: 1 / -1; }
        .jobs-create-workflowgrid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
        .jobs-create-workflowtile { position: relative; min-height: 112px; padding: 16px; border-radius: 18px; border: 1px solid #E5EAF5; background: #FFFFFF; display: grid; gap: 8px; cursor: pointer; transition: all .2s ease; }
        .jobs-create-workflowtile:hover { transform: translateY(-1px); box-shadow: 0 12px 28px rgba(15, 23, 42, 0.06); }
        .jobs-create-workflowtitle { margin: 0; font-size: 14px; font-weight: 700; color: #0F172A; }
        .jobs-create-workflowdesc { margin: 0; font-size: 11px; line-height: 1.55; color: #64748B; }
        .jobs-create-summarycard { margin-top: 14px; padding: 14px; border-radius: 16px; border: 1px solid #E9E4FF; background: linear-gradient(135deg, #FCFAFF 0%, #F7F3FF 100%); display: grid; gap: 12px; }
        .jobs-create-summarygrid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
        .jobs-create-summaryitem { min-width: 0; padding: 12px; border-radius: 14px; background: #FFFFFF; border: 1px solid #ECEFFA; }
        .jobs-create-summarylabel { margin: 0 0 6px; font-size: 10px; font-weight: 700; letter-spacing: .9px; text-transform: uppercase; color: #7C8DB5; }
        .jobs-create-summaryvalue { margin: 0; font-size: 13px; font-weight: 700; line-height: 1.45; color: #0F172A; overflow-wrap: anywhere; }
        .jobs-create-summarymeta { margin: 0; font-size: 11px; color: #64748B; line-height: 1.55; }
        .jobs-create-typegrid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
        .jobs-create-typeradio { position: absolute; opacity: 0; pointer-events: none; }
        .jobs-create-typetile { position: relative; min-height: 92px; padding: 14px; border-radius: 16px; border: 1px solid #E5EAF5; background: #FFFFFF; cursor: pointer; display: flex; align-items: center; gap: 12px; transition: all .2s ease; }
        .jobs-create-typetile:hover { transform: translateY(-1px); box-shadow: 0 10px 24px rgba(31, 41, 55, 0.05); }
        .jobs-create-typeicon { width: 44px; height: 44px; border-radius: 14px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .jobs-create-typetitle { margin: 0 0 6px; font-size: 14px; font-weight: 700; color: #0F172A; }
        .jobs-create-typedesc { margin: 0; font-size: 10.5px; line-height: 1.4; color: #64748B; }
        .jobs-create-typecheck { position: absolute; top: 10px; right: 10px; width: 18px; height: 18px; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid currentColor; background: #FFFFFF; }
        .jobs-create-inlineactions { display: flex; gap: 10px; flex-wrap: wrap; }
        .jobs-create-inlinebtn { height: 44px; padding: 0 14px; border-radius: 11px; border: 1px solid #DDE3EE; background: #FFFFFF; color: #475569; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; justify-content: center; gap: 7px; }
        .jobs-create-slugrow { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 10px; align-items: start; }
        .jobs-create-upload { border: 1px dashed #CBD5E1; border-radius: 14px; min-height: 124px; padding: 12px; display: grid; place-items: center; text-align: center; background: #FAFBFF; }
        .jobs-create-uploadthumb { width: 96px; height: 96px; border-radius: 14px; background: linear-gradient(135deg, #EFE5FF 0%, #D7E5FF 100%); border: 1px solid #E5EAF5; display: grid; place-items: center; color: #7C3AED; }
        .jobs-create-chiplist { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
        .jobs-create-chip { display: inline-flex; align-items: center; gap: 6px; padding: 7px 10px; border-radius: 999px; background: #F8FAFC; border: 1px solid #E2E8F0; font-size: 11px; color: #475569; }
        .jobs-create-repeater { display: grid; gap: 12px; }
        .jobs-create-repeatcard { border: 1px solid #E8ECF6; border-radius: 16px; padding: 14px; background: #FCFCFF; display: grid; gap: 12px; }
        .jobs-create-repeathead { display: flex; justify-content: space-between; gap: 10px; align-items: center; }
        .jobs-create-repeattitle { margin: 0; font-size: 12px; font-weight: 700; color: #0F172A; }
        .jobs-create-dangerbtn, .jobs-create-addbtn { height: 38px; padding: 0 12px; border-radius: 10px; border: 1px solid #E5EAF5; background: #FFFFFF; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; justify-content: center; gap: 7px; white-space: nowrap; }
        .jobs-create-dangerbtn { color: #EF4444; border-color: #FECACA; background: #FFF7F7; }
        .jobs-create-addbtn { color: #5B21B6; background: #FBF8FF; border-color: #DCCFFF; }
        .jobs-create-dangerbtn svg, .jobs-create-addbtn svg { width: 15px; height: 15px; flex-shrink: 0; }
        .jobs-create-links-grid { display: grid; grid-template-columns: minmax(0, 1.15fr) minmax(0, .95fr) minmax(0, 1.7fr); gap: 12px; }
        .jobs-create-links-grid + .jobs-create-links-grid { margin-top: 12px; grid-template-columns: minmax(0, .9fr) minmax(0, .9fr) minmax(0, .7fr); }
        .jobs-create-links-footer { display: flex; justify-content: flex-end; margin-top: 2px; }
        .jobs-create-addbtn--wide { min-width: 188px; padding-inline: 16px; }
        .jobs-create-tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 12px; }
        .jobs-create-tab { height: 36px; padding: 0 12px; border-radius: 999px; border: 1px solid #E5EAF5; background: #FFFFFF; color: #475569; font-size: 11px; font-weight: 600; }
        .jobs-create-tab--active { border-color: #7C3AED; background: #F8F3FF; color: #7C3AED; }
        .jobs-create-summarybar { margin-top: 12px; padding: 12px 14px; border-radius: 14px; background: #F8FAFC; border: 1px solid #E5EAF5; display: flex; gap: 12px; flex-wrap: wrap; font-size: 12px; color: #475569; }
        .jobs-create-warning { margin-top: 10px; padding: 10px 12px; border-radius: 12px; background: #FFF7ED; color: #C2410C; font-size: 11px; border: 1px solid #FED7AA; }
        .jobs-create-timeline { padding: 18px 20px; display: grid; gap: 16px; }
        .jobs-create-timeline__head { display: flex; justify-content: space-between; gap: 16px; align-items: flex-start; flex-wrap: wrap; }
        .jobs-create-timeline__track { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(160px, 1fr); gap: 12px; overflow-x: auto; padding-bottom: 4px; }
        .jobs-create-timeline__node { min-width: 0; border-radius: 18px; border: 1px solid #E8ECF6; background: #FFFFFF; padding: 14px; display: grid; gap: 8px; }
        .jobs-create-timeline__status { display: inline-flex; width: fit-content; padding: 5px 10px; border-radius: 999px; font-size: 10px; font-weight: 700; }
        .jobs-create-timeline__node--completed .jobs-create-timeline__status { background: #DCFCE7; color: #16A34A; }
        .jobs-create-timeline__node--current .jobs-create-timeline__status { background: #F3E8FF; color: #6D28D9; }
        .jobs-create-timeline__node--not-added .jobs-create-timeline__status { background: #F1F5F9; color: #64748B; }
        .jobs-create-timeline__node--draft .jobs-create-timeline__status { background: #F8FAFC; color: #64748B; }
        .jobs-create-timeline__title { margin: 0; font-size: 13px; font-weight: 700; color: #0F172A; }
        .jobs-create-timeline__meta { margin: 0; font-size: 11px; line-height: 1.55; color: #64748B; }
        .jobs-create-timeline__action { height: 36px; border-radius: 10px; border: 1px solid #E5EAF5; background: #FFFFFF; color: #5B21B6; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; }
        .jobs-create-richtoolbar { display: flex; flex-wrap: wrap; gap: 8px; padding: 9px 10px; border: 1px solid #DDE3EE; border-bottom: 0; border-radius: 11px 11px 0 0; background: #F8FAFC; }
        .jobs-create-tool { width: 30px; height: 30px; border-radius: 8px; border: 1px solid #E2E8F0; background: #FFFFFF; display: inline-flex; align-items: center; justify-content: center; color: #475569; font-size: 12px; font-weight: 700; }
        .jobs-create-editor { border-top-left-radius: 0; border-top-right-radius: 0; }
        .jobs-create-related { display: grid; gap: 10px; }
        .jobs-create-relatedcard { border: 1px solid #E5EAF5; background: #FCFCFF; border-radius: 14px; padding: 12px; display: flex; justify-content: space-between; gap: 12px; align-items: flex-start; }
        .jobs-create-relatedmeta { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px; }
        .jobs-create-badge { display: inline-flex; align-items: center; justify-content: center; padding: 5px 10px; border-radius: 999px; font-size: 10px; font-weight: 700; white-space: nowrap; }
        .jobs-create-previewsearch, .jobs-create-previewsocial { border: 1px solid #E8ECF6; border-radius: 16px; padding: 14px; background: #FFFFFF; }
        .jobs-create-previewsearch-url { color: #16A34A; font-size: 11px; }
        .jobs-create-previewsearch-title { color: #1D4ED8; font-size: 16px; font-weight: 500; margin: 4px 0; }
        .jobs-create-previewsearch-desc { color: #475569; font-size: 12px; line-height: 1.5; }
        .jobs-create-previewsocial-card { display: grid; grid-template-columns: 120px minmax(0, 1fr); gap: 12px; align-items: center; }
        .jobs-create-previewsocial-thumb { height: 96px; border-radius: 14px; background: linear-gradient(135deg, #E9D5FF 0%, #DBEAFE 100%); border: 1px solid #E5EAF5; }
        .jobs-create-stickycard { padding: 18px; display: grid; gap: 14px; }
        .jobs-create-actionrow { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
        .jobs-create-action { height: 42px; border-radius: 12px; border: 1px solid #DDE3EE; background: #FFFFFF; color: #475569; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; justify-content: center; gap: 8px; }
        .jobs-create-action--soft { color: #7C3AED; border-color: #DCCFFF; background: #FBF8FF; }
        .jobs-create-action--primary { width: 100%; height: 46px; border: 0; background: linear-gradient(135deg, #F97316 0%, #FB923C 100%); color: #FFFFFF; font-size: 13px; font-weight: 700; box-shadow: 0 14px 26px rgba(249,115,22,.24); }
        .jobs-create-togglelist { display: grid; gap: 10px; }
        .jobs-create-toggle { display: flex; justify-content: space-between; gap: 12px; align-items: center; font-size: 12px; color: #334155; }
        .jobs-create-switch { position: relative; width: 42px; height: 24px; border-radius: 999px; background: #E2E8F0; border: 0; transition: .2s ease; }
        .jobs-create-switch::after { content: ''; position: absolute; top: 3px; left: 3px; width: 18px; height: 18px; border-radius: 999px; background: #FFFFFF; box-shadow: 0 2px 5px rgba(15,23,42,.18); transition: .2s ease; }
        .jobs-create-switch--on { background: linear-gradient(135deg, #6D28D9 0%, #7C3AED 100%); }
        .jobs-create-switch--on::after { left: 21px; }
        input[type="checkbox"]:checked + .jobs-create-switch { background: linear-gradient(135deg, #6D28D9 0%, #7C3AED 100%); }
        input[type="checkbox"]:checked + .jobs-create-switch::after { left: 21px; }
        .jobs-create-quality { display: grid; gap: 8px; }
        .jobs-create-qualityrow { display: flex; align-items: center; gap: 8px; font-size: 11px; color: #475569; }
        .jobs-create-qualityrow--ok { color: #16A34A; }
        .jobs-create-qualityrow--warn { color: #F59E0B; }
        .jobs-create-readiness { display: flex; align-items: center; gap: 12px; }
        .jobs-create-readinessring { width: 48px; height: 48px; border-radius: 999px; background: conic-gradient(#7C3AED calc(var(--progress) * 1%), #E9ECF5 0); display: grid; place-items: center; }
        .jobs-create-readinessring span { width: 36px; height: 36px; border-radius: 999px; background: #FFFFFF; display: grid; place-items: center; font-size: 11px; font-weight: 700; color: #0F172A; }
        .jobs-create-statusline { font-size: 11px; color: #64748B; }
        .jobs-create-dangerzone { border: 1px solid #FECACA; background: #FFF7F7; }
        .jobs-create-dangerzone .jobs-create-sectionicon { background: #FEE2E2; color: #EF4444; }
        @media (max-width: 1100px) { .jobs-create-layout { grid-template-columns: 1fr; } .jobs-create-sidebar { position: static; } }
        @media (max-width: 991px) { .jobs-create-workflowgrid, .jobs-create-typegrid, .jobs-create-summarygrid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .jobs-create-formgrid-4, .jobs-create-formgrid-3, .jobs-create-links-grid, .jobs-create-links-grid + .jobs-create-links-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 640px) { .jobs-create-formgrid-2, .jobs-create-formgrid-3, .jobs-create-formgrid-4, .jobs-create-slugrow, .jobs-create-actionrow, .jobs-create-previewsocial-card, .jobs-create-links-grid, .jobs-create-links-grid + .jobs-create-links-grid, .jobs-create-workflowgrid, .jobs-create-summarygrid, .jobs-create-typegrid { grid-template-columns: 1fr; } .jobs-create-section { padding: 15px; } .jobs-create-title { font-size: 22px; } .jobs-create-links-footer { justify-content: stretch; } .jobs-create-addbtn--wide { width: 100%; } .jobs-create-timeline__track { grid-auto-flow: row; grid-auto-columns: unset; } }
        @media (max-width: 340px) { .jobs-create-typegrid { grid-template-columns: 1fr; } }
    </style>

    @include('jobs.admin.updates._form')

    <script>
        window.jobsAdminUpdateForm = function (config) {
            const clone = (value) => JSON.parse(JSON.stringify(value));
            const defaults = {
                selectionStages: [{ title: '', description: '' }],
                feeRules: [{ category: '', gender: 'All', amount: '', currency: 'INR', exempted: false, notes: '' }],
                requiredDocuments: [{ name: '', required: true, notes: '' }],
                importantLinks: [{ label: '', type: 'Official Notification', url: '', new_tab: true, primary: true, sort: 1 }],
                relatedUpdateIds: [],
                distributions: {
                    state: [{ state: '', vacancy_count: '', notes: '' }],
                    district: [{ state: '', district: '', vacancy_count: '', notes: '' }],
                    department: [{ department: '', vacancy_count: '', notes: '' }],
                    post: [{ post_name: '', post_code: '', total: '', ur: '', obc: '', ews: '', sc: '', st: '', pwd: '', other: '' }],
                    category: [{ category: '', vacancy_count: '', notes: '' }],
                    gender: [{ gender: '', vacancy_count: '', notes: '' }],
                    zone: [{ zone: '', vacancy_count: '', notes: '' }]
                }
            };

            return {
                workflowMode: config.workflowMode || 'new_lifecycle',
                activeTab: config.activeTab || (config.selectedType ? 'overview' : 'create-workflow'),
                selectedRecruitmentId: config.selectedRecruitmentId || '',
                recruitments: clone(config.recruitments || []),
                selectedType: config.selectedType || '',
                title: config.title || '',
                shortDescription: config.shortDescription || '',
                slug: config.slug || '',
                publishStatus: config.publishStatus || 'Draft',
                verificationStatus: config.verificationStatus || 'Unverified',
                officialSourceChecked: !!config.officialSourceChecked,
                selectionStages: clone(config.selectionStages?.length ? config.selectionStages : defaults.selectionStages),
                feeRules: clone(config.feeRules?.length ? config.feeRules : defaults.feeRules),
                requiredDocuments: clone(config.requiredDocuments?.length ? config.requiredDocuments : defaults.requiredDocuments),
                importantLinks: clone(config.importantLinks?.length ? config.importantLinks : defaults.importantLinks),
                relatedUpdateIds: clone(config.relatedUpdateIds || []),
                distributions: clone(config.distributions || defaults.distributions),
                releaseDraftItems: [{ exam_date: '', shift_name: '', session_label: '', start_time: '', end_time: '', paper_name: '', subject_name: '', post_name: '', set_series: '', language: 'English', answer_key_url: '', response_sheet_url: '', question_paper_url: '', objection_url: '', pdf_path: '', notes: '', is_published: '1', sort_order: 1 }],
                dirty: false,
                saveStatus: config.saved ? 'Draft saved' : 'Unsaved changes',
                activeDistribution: 'state',
                init() {
                    if (!this.slug && this.title) this.slug = this.slugify(this.title);
                    window.addEventListener('beforeunload', (event) => {
                        if (!this.dirty) return;
                        event.preventDefault();
                        event.returnValue = '';
                    });
                    this.$watch('title', (value) => {
                        if (!this.slug || this.slug === this.slugify(this.title)) this.slug = this.slugify(value);
                    });
                },
                setTab(tab) {
                    this.activeTab = tab;
                    const url = new URL(window.location.href);
                    url.searchParams.set('tab', tab);
                    window.history.replaceState({}, '', url.toString());
                },
                markDirty() {
                    this.dirty = true;
                    this.saveStatus = 'Unsaved changes';
                },
                handleSubmit() {
                    this.dirty = false;
                    this.saveStatus = 'Saving...';
                },
                slugify(value) {
                    return (value || '').toString().toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, '');
                },
                generateSlug() {
                    this.slug = this.slugify(this.title);
                    this.markDirty();
                },
                copySlug() {
                    if (!this.slug) return;
                    navigator.clipboard?.writeText(this.slug);
                },
                previewReady() {
                    return this.selectedType && this.title.trim().length >= 3 && this.shortDescription.trim().length >= 10;
                },
                selectedRecruitment() {
                    return this.recruitments.find((recruitment) => String(recruitment.id) === String(this.selectedRecruitmentId)) || null;
                },
                applySelectedRecruitment() {
                    const recruitment = this.selectedRecruitment();
                    if (!recruitment) return;

                    this.title = recruitment.title || this.title;
                    this.slug = recruitment.slug || this.slug;
                    this.shortDescription = recruitment.short_description || this.shortDescription;
                    this.markDirty();
                },
                publishLabel() {
                    if (this.publishStatus === 'Scheduled') return 'Schedule Update';
                    if (this.publishStatus === 'Published') return 'Update Published Post';
                    return 'Publish Update';
                },
                addRow(key, row) {
                    this[key].push(clone(row));
                    this.markDirty();
                },
                removeRow(key, index) {
                    if (this[key].length === 1) return;
                    this[key].splice(index, 1);
                    this.markDirty();
                },
                addDistributionRow(key, row) {
                    this.distributions[key].push(clone(row));
                    this.markDirty();
                },
                removeDistributionRow(key, index) {
                    if (this.distributions[key].length === 1) return;
                    this.distributions[key].splice(index, 1);
                    this.markDirty();
                },
                addReleaseDraftItem() {
                    this.releaseDraftItems.push({ exam_date: '', shift_name: '', session_label: '', start_time: '', end_time: '', paper_name: '', subject_name: '', post_name: '', set_series: '', language: 'English', answer_key_url: '', response_sheet_url: '', question_paper_url: '', objection_url: '', pdf_path: '', notes: '', is_published: '1', sort_order: this.releaseDraftItems.length + 1 });
                    this.markDirty();
                },
                duplicateReleaseDraftItem(index) {
                    const row = clone(this.releaseDraftItems[index] || {});
                    row.sort_order = this.releaseDraftItems.length + 1;
                    this.releaseDraftItems.splice(index + 1, 0, row);
                    this.markDirty();
                },
                removeReleaseDraftItem(index) {
                    if (this.releaseDraftItems.length === 1) return;
                    this.releaseDraftItems.splice(index, 1);
                    this.releaseDraftItems = this.releaseDraftItems.map((row, rowIndex) => ({ ...row, sort_order: rowIndex + 1 }));
                    this.markDirty();
                },
                copyReleaseFieldToAll(field, value) {
                    this.releaseDraftItems = this.releaseDraftItems.map((row) => ({ ...row, [field]: value }));
                    this.markDirty();
                },
                distributionTotal(key) {
                    return this.distributions[key].reduce((total, row) => total + Number(row.vacancy_count || row.total || 0), 0);
                },
                totalVacancies() {
                    const value = Number(document.querySelector('[name=\"total_vacancies\"]')?.value || 0);
                    return value;
                },
                breakdownDifference() {
                    return this.totalVacancies() - this.distributionTotal(this.activeDistribution);
                },
                schemaReadiness() {
                    if (this.selectedType !== 'job_vacancy') return 'Not applicable';
                    const hasTitle = this.title.trim().length > 0;
                    const hasDescription = this.shortDescription.trim().length > 0;
                    const hasSlug = this.slug.trim().length > 0;
                    const hasSource = document.querySelector('[name=\"official_source_url\"]')?.value?.trim().length > 0;
                    return hasTitle && hasDescription && hasSlug && hasSource ? 'Ready' : 'Missing required fields';
                },
                readinessPercent() {
                    const checks = [
                        this.title.trim().length > 0,
                        this.slug.trim().length > 0,
                        this.shortDescription.trim().length > 0,
                        !!document.querySelector('[name=\"official_source_url\"]')?.value,
                        !!document.querySelector('[name=\"primary_important_date\"]')?.value,
                        !!document.querySelector('[name=\"meta_title\"]')?.value,
                        !!document.querySelector('[name=\"meta_description\"]')?.value,
                        !!document.querySelector('[name=\"featured_image\"]')?.value,
                        this.previewReady(),
                    ];
                    const complete = checks.filter(Boolean).length;
                    return Math.round((complete / checks.length) * 100);
                },
                departmentsFor(org) {
                    return config.departments || [];
                },
                districtsFor(state) {
                    return config.districts?.[state] || [];
                }
            };
        };
    </script>
</x-layouts.jobs-admin>
