@php
    $toneMap = [
        'purple' => ['bg' => '#F3E8FF', 'text' => '#6D28D9'],
        'lavender' => ['bg' => '#F3E8FF', 'text' => '#7C3AED'],
        'green' => ['bg' => '#DCFCE7', 'text' => '#16A34A'],
        'orange' => ['bg' => '#FFEDD5', 'text' => '#F97316'],
        'blue' => ['bg' => '#DBEAFE', 'text' => '#2563EB'],
        'gray' => ['bg' => '#F1F5F9', 'text' => '#64748B'],
    ];
    $badgeMap = [
        'Job Vacancy' => ['bg' => '#F3E8FF', 'text' => '#7C3AED'],
        'Result' => ['bg' => '#DCFCE7', 'text' => '#16A34A'],
        'Admit Card' => ['bg' => '#DBEAFE', 'text' => '#2563EB'],
        'Answer Key' => ['bg' => '#FFEDD5', 'text' => '#F97316'],
    ];
    $statusBadgeMap = [
        'green' => ['bg' => '#DCFCE7', 'text' => '#16A34A'],
        'blue' => ['bg' => '#DBEAFE', 'text' => '#2563EB'],
        'orange' => ['bg' => '#FFEDD5', 'text' => '#F97316'],
        'gray' => ['bg' => '#F1F5F9', 'text' => '#64748B'],
        'red' => ['bg' => '#FEE2E2', 'text' => '#EF4444'],
    ];
    $icon = static function (string $name): string {
        return match ($name) {
            'file-text' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H7a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/><path d="M10 9H8"/></svg>',
            'shield-check' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 5 6v5.6c0 4.1 2.7 7.9 7 9.4 4.3-1.5 7-5.3 7-9.4V6l-7-3Z"/><path d="m9 12 2 2 4-4"/></svg>',
            'file-pen' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/><path d="M15 5l4 4"/></svg>',
            'briefcase' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M8 6V4.8A1.8 1.8 0 0 1 9.8 3h4.4A1.8 1.8 0 0 1 16 4.8V6"/><rect x="3" y="6" width="18" height="14" rx="2.4"/><path d="M3 11.5h18"/><path d="M10 11.5v2h4v-2"/></svg>',
            'trophy' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M8 21h8"/><path d="M12 17v4"/><path d="M7 4h10v5a5 5 0 0 1-10 0Z"/><path d="M5 6H3v2a4 4 0 0 0 4 4h1"/><path d="M19 6h2v2a4 4 0 0 1-4 4h-1"/></svg>',
            'badge' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M7 7a5 5 0 1 1 10 0v10l-5-2-5 2Z"/><circle cx="12" cy="7" r="3"/></svg>',
            'key' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="7.5" cy="15.5" r="4.5"/><path d="m21 2-9.6 9.6"/><path d="M16 5h4v4"/><path d="M18 7l2 2"/></svg>',
            'shield-alert' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 5 6v5.6c0 4.1 2.7 7.9 7 9.4 4.3-1.5 7-5.3 7-9.4V6l-7-3Z"/><path d="M12 8v4"/><path d="M12 16h.01"/></svg>',
            'sun' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3.75V2m0 20v-1.75M5.81 5.81 4.57 4.57m14.86 14.86-1.24-1.24M3.75 12H2m20 0h-1.75M5.81 18.19l-1.24 1.24m14.86-14.86-1.24 1.24M12 16.25A4.25 4.25 0 1 0 12 7.75a4.25 4.25 0 0 0 0 8.5Z"/></svg>',
            'external-link' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 5h5v5"/><path d="M10 14 19 5"/><path d="M19 14v4a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h4"/></svg>',
            'plus' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"><path d="M12 5v14"/><path d="M5 12h14"/></svg>',
            'search' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>',
            'calendar' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2.4"/><path d="M8 3v4"/><path d="M16 3v4"/><path d="M3 10h18"/></svg>',
            'filter' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16"/><path d="M7 12h10"/><path d="M10 18h4"/></svg>',
            'reset' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 3v6h6"/></svg>',
            'eye' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M2.06 12C3.67 8.55 7.43 6 12 6s8.33 2.55 9.94 6c-1.61 3.45-5.37 6-9.94 6s-8.33-2.55-9.94-6Z"/><circle cx="12" cy="12" r="2.5"/></svg>',
            'edit' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>',
            'copy' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>',
            'sparkles' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 1.8 4.8L18.6 9l-4.8 1.2L12 15l-1.8-4.8L5.4 9l4.8-1.2L12 3Z"/><path d="m18.5 15.5.7 1.8 1.8.7-1.8.7-.7 1.8-.7-1.8-1.8-.7 1.8-.7.7-1.8Z"/></svg>',
            'trash' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>',
            'check-circle' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m9 12 2 2 4-4"/></svg>',
            'alert-circle' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v4"/><path d="M12 16h.01"/></svg>',
            'clock' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
            default => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><circle cx="12" cy="12" r="8"/></svg>',
        };
    };
@endphp

<x-layouts.jobs-admin title="Jobs Admin Dashboard" :sidebar-items="$sidebarItems">
    <style>
        .jobs-admin-dashboard { display: grid; gap: 16px; }
        .jobs-admin-header {
            background: #FFFFFF;
            border: 1px solid #ECEFFA;
            border-radius: 24px;
            padding: 22px 24px;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 20px;
            flex-wrap: wrap;
            box-shadow: 0 10px 30px rgba(31, 41, 55, 0.04);
        }
        .jobs-admin-header__eyebrow {
            margin: 0 0 6px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1.8px;
            color: #7C3AED;
            text-transform: uppercase;
        }
        .jobs-admin-header__title {
            margin: 0 0 8px;
            font-size: 28px;
            font-weight: 700;
            line-height: 1.15;
            color: #0F172A;
        }
        .jobs-admin-header__subtitle {
            margin: 0;
            max-width: 620px;
            font-size: 14px;
            line-height: 1.6;
            color: #64748B;
        }
        .jobs-admin-header__actions {
            display: flex;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
        }
        .jobs-admin-theme-pill,
        .jobs-admin-header-btn,
        .jobs-admin-primary-btn {
            height: 44px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            white-space: nowrap;
        }
        .jobs-admin-theme-pill {
            width: 116px;
            border: 1px solid #E8EAF4;
            background: #FFFFFF;
            font-size: 13px;
            font-weight: 600;
            color: #0F172A;
        }
        .jobs-admin-theme-pill__state {
            padding: 4px 8px;
            border-radius: 999px;
            background: #F3E8FF;
            color: #6D28D9;
            font-size: 10px;
            font-weight: 700;
        }
        .jobs-admin-header-btn {
            padding: 0 18px;
            border: 1px solid #E8EAF4;
            background: #FFFFFF;
            font-size: 13px;
            font-weight: 600;
            color: #0F172A;
        }
        .jobs-admin-primary-btn {
            padding: 0 20px;
            border: 0;
            background: linear-gradient(135deg, #F97316 0%, #FB923C 100%);
            color: #FFFFFF;
            font-size: 13px;
            font-weight: 700;
            box-shadow: 0 12px 24px rgba(249,115,22,0.26);
        }
        .jobs-admin-header__actions svg,
        .jobs-admin-filter-btn svg,
        .jobs-admin-reset-btn svg,
        .jobs-admin-table-action svg,
        .jobs-admin-verification svg {
            width: 14px;
            height: 14px;
            flex-shrink: 0;
        }

        .jobs-admin-stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }
        .jobs-admin-stat {
            min-height: 126px;
            padding: 18px 18px 16px;
            display: flex;
            align-items: flex-start;
            gap: 14px;
        }
        .jobs-admin-stat__icon {
            width: 48px;
            height: 48px;
            border-radius: 16px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .jobs-admin-stat__icon svg {
            width: 22px;
            height: 22px;
        }
        .jobs-admin-stat__label {
            margin: 0 0 8px;
            font-size: 12px;
            font-weight: 700;
            color: #7C8DB5;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        .jobs-admin-stat__value {
            margin: 0 0 6px;
            font-size: 20px;
            font-weight: 700;
            line-height: 1.2;
            color: #0F172A;
        }
        .jobs-admin-stat__meta {
            margin: 0;
            font-size: 12px;
            font-weight: 500;
            color: #64748B;
        }

        .jobs-admin-tools {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 300px;
            gap: 16px;
        }
        .jobs-admin-filters,
        .jobs-admin-quickcreate,
        .jobs-admin-tablecard {
            background: #FFFFFF;
            border: 1px solid #ECEFFA;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(31, 41, 55, 0.04);
        }
        .jobs-admin-filters {
            min-height: 180px;
            padding: 18px;
            display: grid;
            grid-template-columns: 1fr 1px 140px;
            gap: 18px;
            align-items: stretch;
        }
        .jobs-admin-filters__divider {
            width: 1px;
            background: #EEF2F8;
            border-radius: 999px;
        }
        .jobs-admin-search {
            position: relative;
        }
        .jobs-admin-search__icon {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #94A3B8;
        }
        .jobs-admin-search__icon svg {
            width: 16px;
            height: 16px;
        }
        .jobs-admin-input,
        .jobs-admin-select {
            width: 100%;
            height: 44px;
            border-radius: 12px;
            border: 1px solid #E5EAF5;
            background: #FFFFFF;
            padding: 0 12px;
            font-size: 13px;
            color: #334155;
        }
        .jobs-admin-input {
            padding-left: 40px;
        }
        .jobs-admin-field-grid {
            margin-top: 14px;
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
        }
        .jobs-admin-field__label {
            display: block;
            margin-bottom: 6px;
            font-size: 11px;
            font-weight: 600;
            color: #64748B;
        }
        .jobs-admin-field--date {
            position: relative;
        }
        .jobs-admin-field--date .jobs-admin-select {
            padding-left: 38px;
        }
        .jobs-admin-field--date .jobs-admin-field__icon {
            position: absolute;
            left: 12px;
            bottom: 13px;
            color: #94A3B8;
        }
        .jobs-admin-field--date .jobs-admin-field__icon svg {
            width: 16px;
            height: 16px;
        }
        .jobs-admin-filters__actions {
            display: flex;
            flex-direction: column;
            justify-content: center;
            gap: 12px;
            align-items: stretch;
        }
        .jobs-admin-filter-btn {
            height: 44px;
            border-radius: 12px;
            border: 0;
            background: linear-gradient(135deg, #4F1FD6 0%, #6D28D9 100%);
            color: #FFFFFF;
            font-size: 13px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .jobs-admin-reset-btn {
            height: 40px;
            border-radius: 12px;
            border: 1px solid #E5EAF5;
            background: #FFFFFF;
            color: #475569;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .jobs-admin-quickcreate {
            min-height: 180px;
            padding: 18px;
        }
        .jobs-admin-section-title {
            margin: 0 0 16px;
            font-size: 14px;
            font-weight: 700;
            color: #0F172A;
        }
        .jobs-admin-quickcreate__grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }
        .jobs-admin-quickcreate__tile {
            min-height: 68px;
            border-radius: 16px;
            border: 1px solid #E8EDF6;
            background: #FFFFFF;
            padding: 14px 12px;
            display: flex;
            align-items: center;
            gap: 10px;
            transition: all .2s ease;
        }
        .jobs-admin-quickcreate__tile:hover {
            background: #FAF8FF;
            border-color: #D8CCFF;
        }
        .jobs-admin-quickcreate__icon {
            width: 38px;
            height: 38px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .jobs-admin-quickcreate__icon svg {
            width: 18px;
            height: 18px;
        }
        .jobs-admin-quickcreate__label {
            font-size: 13px;
            font-weight: 600;
            line-height: 1.3;
            color: #0F172A;
        }

        .jobs-admin-tablecard {
            border-radius: 22px;
            overflow: hidden;
        }
        .jobs-admin-tablewrap {
            width: 100%;
            overflow-x: auto;
        }
        .jobs-admin-table {
            width: 100%;
            min-width: 1280px;
            border-collapse: separate;
            border-spacing: 0;
        }
        .jobs-admin-table thead th {
            padding: 14px 16px;
            font-size: 11px;
            font-weight: 700;
            color: #7C8DB5;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            text-align: left;
            white-space: nowrap;
            border-bottom: 1px solid #EDF1F8;
            background: #FFFFFF;
        }
        .jobs-admin-table tbody tr {
            background: #FFFFFF;
            transition: background .2s ease;
        }
        .jobs-admin-table tbody tr:hover {
            background: #FCFCFF;
        }
        .jobs-admin-table tbody td {
            padding: 14px 16px;
            vertical-align: middle;
            font-size: 13px;
            color: #334155;
            border-top: 1px solid #F1F4FA;
        }
        .jobs-admin-table__id {
            font-size: 12px;
            font-weight: 600;
            color: #64748B;
            white-space: nowrap;
        }
        .jobs-admin-table__title {
            font-size: 14px;
            font-weight: 600;
            line-height: 1.35;
            color: #0F172A;
            margin: 0;
        }
        .jobs-admin-table__org {
            margin: 2px 0 0;
            font-size: 12px;
            color: #64748B;
        }
        .jobs-admin-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 5px 10px;
            border-radius: 999px;
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }
        .jobs-admin-date--red {
            color: #EF4444;
            font-weight: 600;
        }
        .jobs-admin-verification {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }
        .jobs-admin-updated {
            font-size: 12px;
            line-height: 1.45;
            color: #475569;
        }
        .jobs-admin-table__actions {
            display: flex;
            align-items: center;
            gap: 8px;
            white-space: nowrap;
        }
        .jobs-admin-table-action {
            width: 30px;
            height: 30px;
            border-radius: 10px;
            border: 1px solid #E8EDF6;
            background: #FFFFFF;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all .2s ease;
        }
        .jobs-admin-table-action--preview:hover { background: #EFF6FF; color: #2563EB; }
        .jobs-admin-table-action--edit:hover { background: #F5F3FF; color: #6D28D9; }
        .jobs-admin-table-action--copy:hover { background: #F8FAFC; color: #475569; }
        .jobs-admin-table-action--publish:hover { background: #F3E8FF; color: #7C3AED; }
        .jobs-admin-table-action--delete:hover { background: #FEF2F2; color: #EF4444; }

        .jobs-admin-tablefooter {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            padding: 14px 18px;
            border-top: 1px solid #EEF2F8;
            background: #FFFFFF;
            flex-wrap: wrap;
        }
        .jobs-admin-tablefooter__meta {
            font-size: 13px;
            color: #64748B;
        }
        .jobs-admin-pagination {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .jobs-admin-pagination__btn,
        .jobs-admin-pagination__select {
            height: 34px;
            border-radius: 10px;
            border: 1px solid #E7EBF5;
            background: #FFFFFF;
            font-size: 13px;
            font-weight: 600;
            color: #475569;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .jobs-admin-pagination__btn {
            min-width: 34px;
            padding: 0 10px;
        }
        .jobs-admin-pagination__btn--active {
            background: #5B21B6;
            border-color: #5B21B6;
            color: #FFFFFF;
        }
        .jobs-admin-pagination__select {
            margin-left: 12px;
            padding: 0 12px;
        }

        .jobs-admin-mobile-list {
            display: none;
            padding: 0 14px 14px;
        }
        .jobs-admin-mobile-card {
            padding: 14px;
            border-radius: 18px;
            border: 1px solid #ECEFFA;
            background: #FFFFFF;
            display: grid;
            gap: 12px;
        }
        .jobs-admin-mobile-card__top {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            align-items: start;
        }
        .jobs-admin-mobile-card__title {
            margin: 0;
            font-size: 14px;
            font-weight: 600;
            color: #0F172A;
            line-height: 1.35;
        }
        .jobs-admin-mobile-card__org {
            margin: 3px 0 0;
            font-size: 12px;
            color: #64748B;
        }
        .jobs-admin-mobile-card__meta {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }
        .jobs-admin-mobile-card__meta-label {
            font-size: 10px;
            font-weight: 700;
            color: #7C8DB5;
            text-transform: uppercase;
            letter-spacing: .4px;
        }
        .jobs-admin-mobile-card__meta-value {
            margin-top: 4px;
            font-size: 12px;
            color: #334155;
            font-weight: 600;
        }
        .jobs-admin-mobile-card__actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        @media (max-width: 1199px) {
            .jobs-admin-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .jobs-admin-tools {
                grid-template-columns: 1fr;
            }
            .jobs-admin-filters {
                grid-template-columns: 1fr;
            }
            .jobs-admin-filters__divider {
                display: none;
            }
            .jobs-admin-filters__actions {
                flex-direction: row;
                justify-content: flex-start;
            }
        }

        @media (max-width: 991px) {
            .jobs-admin-header {
                padding: 18px;
            }
            .jobs-admin-header__title {
                font-size: 24px;
            }
            .jobs-admin-field-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 767px) {
            .jobs-admin-header {
                padding: 16px;
            }
            .jobs-admin-header__title {
                font-size: 22px;
            }
            .jobs-admin-stats {
                grid-template-columns: 1fr;
            }
            .jobs-admin-field-grid,
            .jobs-admin-quickcreate__grid {
                grid-template-columns: 1fr 1fr;
            }
            .jobs-admin-tablewrap {
                display: none;
            }
            .jobs-admin-mobile-list {
                display: grid;
                gap: 12px;
            }
        }

        @media (max-width: 576px) {
            .jobs-admin-dashboard {
                gap: 14px;
            }
            .jobs-admin-header__actions {
                gap: 10px;
            }
            .jobs-admin-theme-pill,
            .jobs-admin-header-btn,
            .jobs-admin-primary-btn {
                width: 100%;
            }
            .jobs-admin-field-grid,
            .jobs-admin-quickcreate__grid,
            .jobs-admin-mobile-card__meta {
                grid-template-columns: 1fr;
            }
            .jobs-admin-filters,
            .jobs-admin-quickcreate {
                padding: 16px;
            }
        }
    </style>

    <div class="jobs-admin-dashboard">
        <section class="jobs-admin-header">
            <div>
                <p class="jobs-admin-header__eyebrow">Jobs Management</p>
                <h1 class="jobs-admin-header__title">Jobs Admin Dashboard</h1>
                <p class="jobs-admin-header__subtitle">Manage job posts, updates, results, admit cards, and answer keys.</p>
            </div>

            <div class="jobs-admin-header__actions">
                <button type="button" data-theme-toggle class="jobs-admin-theme-pill">
                    <span class="jobs-admin-theme-pill__state" data-theme-toggle-state>Light</span>
                    <span data-theme-toggle-label>theme</span>
                </button>
                <a href="{{ route('student.app') }}" class="jobs-admin-header-btn">
                    <span>Open Student App</span>
                    {!! $icon('external-link') !!}
                </a>
                <a href="{{ route('jobs.admin.create') }}" class="jobs-admin-primary-btn">
                    {!! $icon('plus') !!}
                    <span>Create New Update</span>
                </a>
            </div>
        </section>

        <section class="jobs-admin-stats">
            @foreach ($stats as $stat)
                <article class="jobs-admin-card jobs-admin-stat">
                    <span class="jobs-admin-stat__icon" style="background: {{ $stat['tone_colors']['bg'] }}; color: {{ $stat['tone_colors']['text'] }};">
                        {!! $icon($stat['icon']) !!}
                    </span>
                    <div>
                        <p class="jobs-admin-stat__label">{{ $stat['label'] }}</p>
                        <p class="jobs-admin-stat__value">{{ $stat['value'] }}</p>
                        <p class="jobs-admin-stat__meta">{{ $stat['meta'] }}</p>
                    </div>
                </article>
            @endforeach
        </section>

        <section class="jobs-admin-tools">
            <form method="GET" action="{{ route('jobs.admin.dashboard') }}" class="jobs-admin-filters">
                <div>
                    <div class="jobs-admin-search">
                        <span class="jobs-admin-search__icon">{!! $icon('search') !!}</span>
                        <input type="text" name="search" class="jobs-admin-input" value="{{ $filters['search'] }}" placeholder="Search title, organization, exam, keyword">
                    </div>

                    <div class="jobs-admin-field-grid">
                        <label class="jobs-admin-field">
                            <span class="jobs-admin-field__label">Update Type</span>
                            <select name="type" class="jobs-admin-select">
                                @foreach ($filterOptions['types'] as $option)
                                    <option value="{{ $option }}" @selected(($filters['type'] ?: 'All Types') === $option)>{{ $option }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="jobs-admin-field">
                            <span class="jobs-admin-field__label">State</span>
                            <select name="state" class="jobs-admin-select">
                                @foreach ($filterOptions['states'] as $option)
                                    <option value="{{ $option }}" @selected(($filters['state'] ?: 'All States') === $option)>{{ $option }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="jobs-admin-field">
                            <span class="jobs-admin-field__label">Department</span>
                            <select name="department" class="jobs-admin-select">
                                @foreach ($filterOptions['departments'] as $option)
                                    <option value="{{ $option }}" @selected(($filters['department'] ?: 'All Departments') === $option)>{{ $option }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="jobs-admin-field">
                            <span class="jobs-admin-field__label">Publish Status</span>
                            <select name="publish_status" class="jobs-admin-select">
                                @foreach ($filterOptions['publish_statuses'] as $option)
                                    <option value="{{ $option }}" @selected(($filters['publish_status'] ?: 'All Statuses') === $option)>{{ $option }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="jobs-admin-field">
                            <span class="jobs-admin-field__label">Verification</span>
                            <select name="verification" class="jobs-admin-select">
                                @foreach ($filterOptions['verification'] as $option)
                                    <option value="{{ $option }}" @selected(($filters['verification'] ?: 'All') === $option)>{{ $option }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="jobs-admin-field jobs-admin-field--date">
                            <span class="jobs-admin-field__label">Date Range</span>
                            <span class="jobs-admin-field__icon">{!! $icon('calendar') !!}</span>
                            <input type="text" name="date_range" class="jobs-admin-select" value="{{ $filters['date_range'] }}" placeholder="Select date range">
                        </label>
                    </div>
                </div>

                <div class="jobs-admin-filters__divider"></div>

                <div class="jobs-admin-filters__actions">
                    <button type="submit" class="jobs-admin-filter-btn">
                        {!! $icon('filter') !!}
                        <span>Apply Filters</span>
                    </button>
                    <a href="{{ route('jobs.admin.dashboard') }}" class="jobs-admin-reset-btn">
                        {!! $icon('reset') !!}
                        <span>Reset</span>
                    </a>
                </div>
            </form>

            <section class="jobs-admin-quickcreate">
                <h2 class="jobs-admin-section-title">Quick Create</h2>
                <div class="jobs-admin-quickcreate__grid">
                    @foreach ($quickCreate as $item)
                        <a href="{{ $item['href'] }}" class="jobs-admin-quickcreate__tile">
                            <span class="jobs-admin-quickcreate__icon" style="background: {{ $item['tone_colors']['bg'] }}; color: {{ $item['tone_colors']['text'] }};">
                                {!! $icon($item['icon']) !!}
                            </span>
                            <span class="jobs-admin-quickcreate__label">{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
        </section>

        <section class="jobs-admin-tablecard">
            <div class="jobs-admin-tablewrap">
                <table class="jobs-admin-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Update</th>
                            <th>Type</th>
                            <th>Location</th>
                            <th>Important Date</th>
                            <th>Status</th>
                            <th>Publish</th>
                            <th>Verification</th>
                            <th>Views</th>
                            <th>Updated</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (($rows ?? []) as $jobRow)
                            <tr>
                                <td><span class="jobs-admin-table__id">{{ $jobRow['id'] }}</span></td>
                                <td>
                                    <p class="jobs-admin-table__title">{{ $jobRow['title'] }}</p>
                                    <p class="jobs-admin-table__org">{{ $jobRow['organization'] }}</p>
                                </td>
                                <td><span class="jobs-admin-pill" style="background: {{ $jobRow['type_tone']['bg'] }}; color: {{ $jobRow['type_tone']['text'] }};">{{ $jobRow['type'] }}</span></td>
                                <td>{{ $jobRow['location'] }}</td>
                                <td class="{{ $jobRow['important_tone'] === 'red' ? 'jobs-admin-date--red' : '' }}">{{ $jobRow['important_date'] }}</td>
                                <td><span class="jobs-admin-pill" style="background: {{ $jobRow['status_tone_colors']['bg'] }}; color: {{ $jobRow['status_tone_colors']['text'] }};">{{ $jobRow['status'] }}</span></td>
                                <td><span class="jobs-admin-pill" style="background: {{ $jobRow['publish_tone_colors']['bg'] }}; color: {{ $jobRow['publish_tone_colors']['text'] }};">{{ $jobRow['publish'] }}</span></td>
                                <td>
                                    <span class="jobs-admin-verification" style="color: {{ $jobRow['verification_tone_colors']['text'] }};">
                                        {!! $icon($jobRow['verification_icon']) !!}
                                        <span>{{ $jobRow['verification'] }}</span>
                                    </span>
                                </td>
                                <td>{{ $jobRow['views'] }}</td>
                                <td><div class="jobs-admin-updated">{{ $jobRow['updated_date'] }}<br>{{ $jobRow['updated_time'] }}</div></td>
                                <td>
                                    <div class="jobs-admin-table__actions">
                                        <a href="{{ $jobRow['preview_url'] }}" class="jobs-admin-table-action jobs-admin-table-action--preview" title="Preview">{!! $icon('eye') !!}</a>
                                        <a href="{{ $jobRow['edit_url'] }}" class="jobs-admin-table-action jobs-admin-table-action--edit" title="Edit">{!! $icon('edit') !!}</a>
                                        <button type="button" class="jobs-admin-table-action jobs-admin-table-action--copy" title="Duplicate">{!! $icon('copy') !!}</button>
                                        <button type="button" class="jobs-admin-table-action jobs-admin-table-action--publish" title="Publish / Feature">{!! $icon('sparkles') !!}</button>
                                        <button type="button" class="jobs-admin-table-action jobs-admin-table-action--delete" title="Delete">{!! $icon('trash') !!}</button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="jobs-admin-mobile-list">
                @foreach (($rows ?? []) as $jobRow)
                    <article class="jobs-admin-mobile-card">
                        <div class="jobs-admin-mobile-card__top">
                            <div>
                                <p class="jobs-admin-table__id">{{ $jobRow['id'] }}</p>
                                <h3 class="jobs-admin-mobile-card__title">{{ $jobRow['title'] }}</h3>
                                <p class="jobs-admin-mobile-card__org">{{ $jobRow['organization'] }}</p>
                            </div>
                            <span class="jobs-admin-pill" style="background: {{ $jobRow['type_tone']['bg'] }}; color: {{ $jobRow['type_tone']['text'] }};">{{ $jobRow['type'] }}</span>
                        </div>

                        <div class="jobs-admin-mobile-card__meta">
                            <div>
                                <div class="jobs-admin-mobile-card__meta-label">Location</div>
                                <div class="jobs-admin-mobile-card__meta-value">{{ $jobRow['location'] }}</div>
                            </div>
                            <div>
                                <div class="jobs-admin-mobile-card__meta-label">Important Date</div>
                                <div class="jobs-admin-mobile-card__meta-value {{ $jobRow['important_tone'] === 'red' ? 'jobs-admin-date--red' : '' }}">{{ $jobRow['important_date'] }}</div>
                            </div>
                            <div>
                                <div class="jobs-admin-mobile-card__meta-label">Status</div>
                                <div class="jobs-admin-mobile-card__meta-value"><span class="jobs-admin-pill" style="background: {{ $jobRow['status_tone_colors']['bg'] }}; color: {{ $jobRow['status_tone_colors']['text'] }};">{{ $jobRow['status'] }}</span></div>
                            </div>
                            <div>
                                <div class="jobs-admin-mobile-card__meta-label">Publish</div>
                                <div class="jobs-admin-mobile-card__meta-value"><span class="jobs-admin-pill" style="background: {{ $jobRow['publish_tone_colors']['bg'] }}; color: {{ $jobRow['publish_tone_colors']['text'] }};">{{ $jobRow['publish'] }}</span></div>
                            </div>
                        </div>

                        <div class="jobs-admin-mobile-card__actions">
                            <a href="{{ $jobRow['preview_url'] }}" class="jobs-admin-table-action jobs-admin-table-action--preview" title="Preview">{!! $icon('eye') !!}</a>
                            <a href="{{ $jobRow['edit_url'] }}" class="jobs-admin-table-action jobs-admin-table-action--edit" title="Edit">{!! $icon('edit') !!}</a>
                            <button type="button" class="jobs-admin-table-action jobs-admin-table-action--copy" title="Duplicate">{!! $icon('copy') !!}</button>
                            <button type="button" class="jobs-admin-table-action jobs-admin-table-action--publish" title="Publish / Feature">{!! $icon('sparkles') !!}</button>
                            <button type="button" class="jobs-admin-table-action jobs-admin-table-action--delete" title="Delete">{!! $icon('trash') !!}</button>
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="jobs-admin-tablefooter">
                <div class="jobs-admin-tablefooter__meta">Showing 1 to 10 of 248 updates</div>
                <div class="jobs-admin-pagination">
                    <span class="jobs-admin-pagination__btn">&#8249;</span>
                    <span class="jobs-admin-pagination__btn jobs-admin-pagination__btn--active">1</span>
                    <span class="jobs-admin-pagination__btn">2</span>
                    <span class="jobs-admin-pagination__btn">3</span>
                    <span class="jobs-admin-pagination__btn">4</span>
                    <span class="jobs-admin-pagination__btn">5</span>
                    <span class="jobs-admin-pagination__btn">…</span>
                    <span class="jobs-admin-pagination__btn">25</span>
                    <span class="jobs-admin-pagination__btn">&#8250;</span>
                    <span class="jobs-admin-pagination__select">10 / page</span>
                </div>
            </div>
        </section>
    </div>
</x-layouts.jobs-admin>
