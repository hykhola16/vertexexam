<style>
    .jobs-analytics-page { display: grid; gap: 16px; }
    .jobs-analytics-card { background: #fff; border: 1px solid #ECEFFA; border-radius: 20px; box-shadow: 0 10px 30px rgba(31,41,55,.04); }
    .jobs-analytics-header { padding: 22px 24px; display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap; align-items: flex-start; }
    .jobs-analytics-eyebrow { margin: 0 0 6px; font-size: 11px; letter-spacing: 1.8px; font-weight: 800; text-transform: uppercase; color: #7C3AED; }
    .jobs-analytics-title { margin: 0 0 8px; font-size: 30px; line-height: 1.12; font-weight: 800; color: #0F172A; }
    .jobs-analytics-sub { margin: 0; font-size: 13px; line-height: 1.7; color: #64748B; max-width: 760px; }
    .jobs-analytics-actions { display: flex; gap: 10px; flex-wrap: wrap; }
    .jobs-analytics-btn, .jobs-analytics-btn--primary, .jobs-analytics-btn--danger { min-height: 42px; padding: 0 16px; border-radius: 13px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid #E6EBF5; background: #fff; color: #0F172A; font-size: 13px; font-weight: 700; }
    .jobs-analytics-btn--primary { border: 0; color: #fff; background: linear-gradient(135deg, #5B21B6 0%, #7C3AED 100%); box-shadow: 0 14px 24px rgba(91,33,182,.20); }
    .jobs-analytics-btn--danger { border-color: #FECACA; color: #B91C1C; background: #FEF2F2; }
    .jobs-analytics-alert { padding: 14px 16px; border-radius: 16px; background: #F8FAFC; border: 1px solid #E5EAF5; color: #475569; font-size: 12px; line-height: 1.65; }
    .jobs-analytics-banner { display: flex; justify-content: space-between; gap: 14px; align-items: flex-start; padding: 16px 18px; border-radius: 18px; border: 1px solid #FECACA; background: linear-gradient(135deg, #FFF7ED 0%, #FEF2F2 100%); }
    .jobs-analytics-banner__title { margin: 0 0 4px; font-size: 15px; font-weight: 800; color: #991B1B; }
    .jobs-analytics-banner__copy { margin: 0; font-size: 12.5px; color: #7F1D1D; line-height: 1.7; }
    .jobs-analytics-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; }
    .jobs-analytics-stat { padding: 18px; }
    .jobs-analytics-stat__label { margin: 0 0 8px; font-size: 11px; font-weight: 800; letter-spacing: 1.4px; text-transform: uppercase; color: #7C8DB5; }
    .jobs-analytics-stat__value { margin: 0 0 4px; font-size: 28px; font-weight: 900; color: #0F172A; }
    .jobs-analytics-stat__meta { margin: 0; font-size: 12px; color: #64748B; line-height: 1.6; }
    .jobs-analytics-panels { display: grid; grid-template-columns: minmax(0, 1.45fr) minmax(320px, .95fr); gap: 16px; }
    .jobs-analytics-panel { padding: 18px; }
    .jobs-analytics-panel__title { margin: 0 0 6px; font-size: 18px; font-weight: 800; color: #0F172A; }
    .jobs-analytics-panel__sub { margin: 0 0 16px; font-size: 12px; color: #64748B; line-height: 1.6; }
    .jobs-analytics-list { display: grid; gap: 10px; }
    .jobs-analytics-list__item { border: 1px solid #EEF2F7; border-radius: 16px; padding: 13px 14px; background: #FBFCFF; display: flex; justify-content: space-between; gap: 10px; align-items: flex-start; }
    .jobs-analytics-list__label { margin: 0; font-size: 12.5px; font-weight: 700; color: #0F172A; }
    .jobs-analytics-list__meta { margin: 4px 0 0; font-size: 11.5px; color: #64748B; line-height: 1.6; }
    .jobs-analytics-tablewrap { overflow-x: auto; }
    .jobs-analytics-table { width: 100%; border-collapse: collapse; min-width: 980px; }
    .jobs-analytics-table th, .jobs-analytics-table td { padding: 14px 16px; border-bottom: 1px solid #EEF2F7; text-align: left; vertical-align: top; font-size: 12.5px; }
    .jobs-analytics-table th { font-size: 11px; letter-spacing: 1.35px; text-transform: uppercase; color: #7C8DB5; font-weight: 800; white-space: nowrap; }
    .jobs-analytics-table__title { margin: 0 0 5px; font-size: 14px; font-weight: 800; color: #0F172A; }
    .jobs-analytics-table__meta { margin: 0; font-size: 12px; color: #64748B; line-height: 1.6; }
    .jobs-analytics-chip { display: inline-flex; align-items: center; justify-content: center; padding: 6px 10px; border-radius: 999px; font-size: 10.5px; font-weight: 800; white-space: nowrap; }
    .jobs-analytics-tone--green { background: #DCFCE7; color: #15803D; }
    .jobs-analytics-tone--orange { background: #FFEDD5; color: #C2410C; }
    .jobs-analytics-tone--purple { background: #F3E8FF; color: #6D28D9; }
    .jobs-analytics-tone--blue { background: #DBEAFE; color: #1D4ED8; }
    .jobs-analytics-tone--red { background: #FEE2E2; color: #B91C1C; }
    .jobs-analytics-tone--slate { background: #F1F5F9; color: #475569; }
    .jobs-analytics-toolbar { padding: 18px; display: grid; gap: 14px; }
    .jobs-analytics-filters { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; }
    .jobs-analytics-field label { display: block; margin-bottom: 6px; font-size: 11px; font-weight: 700; color: #7C8DB5; text-transform: uppercase; letter-spacing: 1.2px; }
    .jobs-analytics-field input, .jobs-analytics-field select { width: 100%; min-height: 42px; border: 1px solid #E2E8F0; border-radius: 13px; padding: 0 14px; background: #fff; color: #0F172A; }
    .jobs-analytics-table-actions { display: flex; gap: 8px; flex-wrap: wrap; }
    .jobs-analytics-link { color: #5B21B6; font-weight: 700; }
    .jobs-analytics-empty { padding: 22px; text-align: center; color: #64748B; font-size: 13px; }
    .jobs-analytics-two-up { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
    .jobs-analytics-kv { display: grid; gap: 10px; }
    .jobs-analytics-kv__row { display: flex; justify-content: space-between; gap: 14px; border: 1px solid #EEF2F7; background: #FBFCFF; border-radius: 14px; padding: 12px 14px; }
    .jobs-analytics-kv__key { font-size: 12px; color: #64748B; }
    .jobs-analytics-kv__value { font-size: 12.5px; font-weight: 700; color: #0F172A; text-align: right; overflow-wrap: anywhere; }
    .jobs-analytics-pagination { padding: 16px 18px; }
    @media (max-width: 1280px) { .jobs-analytics-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .jobs-analytics-filters { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (max-width: 1024px) { .jobs-analytics-panels, .jobs-analytics-two-up { grid-template-columns: 1fr; } }
    @media (max-width: 640px) { .jobs-analytics-header, .jobs-analytics-panel, .jobs-analytics-toolbar, .jobs-analytics-stat { padding: 16px; } .jobs-analytics-title { font-size: 24px; } .jobs-analytics-grid, .jobs-analytics-filters { grid-template-columns: 1fr; } .jobs-analytics-actions { width: 100%; } .jobs-analytics-btn, .jobs-analytics-btn--primary, .jobs-analytics-btn--danger { width: 100%; } .jobs-analytics-table { min-width: 760px; } }
</style>
