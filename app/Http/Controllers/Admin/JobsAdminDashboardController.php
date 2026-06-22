<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\JobRecruitment;
use App\Support\Jobs\JobsAdminSidebar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class JobsAdminDashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $toneMap = [
            'purple' => ['bg' => '#F3E8FF', 'text' => '#6D28D9'],
            'lavender' => ['bg' => '#F3E8FF', 'text' => '#7C3AED'],
            'green' => ['bg' => '#DCFCE7', 'text' => '#16A34A'],
            'orange' => ['bg' => '#FFEDD5', 'text' => '#F97316'],
            'blue' => ['bg' => '#DBEAFE', 'text' => '#2563EB'],
            'gray' => ['bg' => '#F1F5F9', 'text' => '#64748B'],
            'red' => ['bg' => '#FEE2E2', 'text' => '#EF4444'],
        ];
        $badgeMap = [
            'Job Vacancy' => ['bg' => '#F3E8FF', 'text' => '#7C3AED'],
            'Result' => ['bg' => '#DCFCE7', 'text' => '#16A34A'],
            'Admit Card' => ['bg' => '#DBEAFE', 'text' => '#2563EB'],
            'Answer Key' => ['bg' => '#FFEDD5', 'text' => '#F97316'],
        ];

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'type' => (string) $request->query('type', ''),
            'state' => (string) $request->query('state', ''),
            'department' => (string) $request->query('department', ''),
            'publish_status' => (string) $request->query('publish_status', ''),
            'verification' => (string) $request->query('verification', ''),
            'date_range' => (string) $request->query('date_range', ''),
        ];

        $stats = [
            ['label' => 'Total Updates', 'value' => '248', 'meta' => 'All time', 'icon' => 'file-text', 'tone' => 'purple'],
            ['label' => 'Published', 'value' => '156', 'meta' => '62.9%', 'icon' => 'shield-check', 'tone' => 'green'],
            ['label' => 'Drafts', 'value' => '18', 'meta' => '7.3%', 'icon' => 'file-pen', 'tone' => 'orange'],
            ['label' => 'Job Vacancies', 'value' => '86', 'meta' => '34.7%', 'icon' => 'briefcase', 'tone' => 'lavender'],
            ['label' => 'Results', 'value' => '62', 'meta' => '25.0%', 'icon' => 'trophy', 'tone' => 'green'],
            ['label' => 'Admit Cards', 'value' => '48', 'meta' => '19.4%', 'icon' => 'badge', 'tone' => 'blue'],
            ['label' => 'Answer Keys', 'value' => '39', 'meta' => '15.7%', 'icon' => 'key', 'tone' => 'orange'],
            ['label' => 'Needs Review', 'value' => '12', 'meta' => '4.8%', 'icon' => 'shield-alert', 'tone' => 'purple'],
        ];
        $stats = array_map(fn (array $stat): array => $stat + [
            'tone_colors' => $toneMap[$stat['tone']] ?? $toneMap['purple'],
        ], $stats);

        $sidebarItems = JobsAdminSidebar::items();

        $quickCreate = [
            ['label' => 'Job Vacancy', 'tone' => 'purple', 'icon' => 'briefcase', 'href' => route('jobs.admin.create', ['type' => 'job_vacancy'])],
            ['label' => 'Result', 'tone' => 'green', 'icon' => 'trophy', 'href' => route('jobs.admin.create', ['type' => 'result'])],
            ['label' => 'Admit Card', 'tone' => 'blue', 'icon' => 'badge', 'href' => route('jobs.admin.create', ['type' => 'admit_card'])],
            ['label' => 'Answer Key', 'tone' => 'orange', 'icon' => 'key', 'href' => route('jobs.admin.create', ['type' => 'answer_key'])],
        ];
        $quickCreate = array_map(fn (array $item): array => $item + [
            'tone_colors' => $toneMap[$item['tone']] ?? $toneMap['purple'],
        ], $quickCreate);

        $rows = [
            [
                'id' => 'JOB-2026-0058',
                'title' => 'HSSC CET Group D Recruitment 2026',
                'organization' => 'Haryana Staff Selection Commission',
                'type' => 'Job Vacancy',
                'location' => 'Haryana',
                'important_date' => '12 Jul 2026',
                'important_tone' => 'red',
                'status' => 'Open',
                'status_tone' => 'green',
                'publish' => 'Published',
                'publish_tone' => 'green',
                'verification' => 'Verified',
                'verification_tone' => 'green',
                'views' => '12,536',
                'updated_date' => '12 Jun 2026',
                'updated_time' => '10:24 AM',
            ],
            [
                'id' => 'ADMIT-2026-0056',
                'title' => 'Haryana Police Constable Admit Card',
                'organization' => 'Haryana Police Department',
                'type' => 'Admit Card',
                'location' => 'Haryana',
                'important_date' => '20 Jun 2026',
                'important_tone' => 'red',
                'status' => 'Upcoming',
                'status_tone' => 'blue',
                'publish' => 'Published',
                'publish_tone' => 'green',
                'verification' => 'Verified',
                'verification_tone' => 'green',
                'views' => '8,742',
                'updated_date' => '11 Jun 2026',
                'updated_time' => '04:15 PM',
            ],
            [
                'id' => 'ANS-2026-0055',
                'title' => 'CET Answer Key 2026',
                'organization' => 'Haryana Staff Selection Commission',
                'type' => 'Answer Key',
                'location' => 'Haryana',
                'important_date' => '07 Jun 2026',
                'important_tone' => 'red',
                'status' => 'Released',
                'status_tone' => 'green',
                'publish' => 'Published',
                'publish_tone' => 'green',
                'verification' => 'Needs Review',
                'verification_tone' => 'orange',
                'views' => '25,361',
                'updated_date' => '10 Jun 2026',
                'updated_time' => '09:40 AM',
            ],
            [
                'id' => 'RES-2024-0201',
                'title' => 'HSSC Group C Result 2024',
                'organization' => 'Haryana Staff Selection Commission',
                'type' => 'Result',
                'location' => 'Haryana',
                'important_date' => '08 Jun 2026',
                'important_tone' => 'red',
                'status' => 'Released',
                'status_tone' => 'green',
                'publish' => 'Published',
                'publish_tone' => 'green',
                'verification' => 'Verified',
                'verification_tone' => 'green',
                'views' => '18,903',
                'updated_date' => '09 Jun 2026',
                'updated_time' => '02:30 PM',
            ],
            [
                'id' => 'JOB-2026-0103',
                'title' => 'SSC CGL Recruitment 2026',
                'organization' => 'Staff Selection Commission',
                'type' => 'Job Vacancy',
                'location' => 'All India',
                'important_date' => '30 Jun 2026',
                'important_tone' => 'red',
                'status' => 'Open',
                'status_tone' => 'green',
                'publish' => 'Published',
                'publish_tone' => 'green',
                'verification' => 'Verified',
                'verification_tone' => 'green',
                'views' => '15,674',
                'updated_date' => '08 Jun 2026',
                'updated_time' => '11:05 AM',
            ],
            [
                'id' => 'ADMIT-2026-0081',
                'title' => 'NTPC Graduate Level Admit Card',
                'organization' => 'RRB / Railway Recruitment Board',
                'type' => 'Admit Card',
                'location' => 'All India',
                'important_date' => '15 Jun 2026',
                'important_tone' => 'red',
                'status' => 'Upcoming',
                'status_tone' => 'blue',
                'publish' => 'Published',
                'publish_tone' => 'green',
                'verification' => 'Verified',
                'verification_tone' => 'green',
                'views' => '11,872',
                'updated_date' => '07 Jun 2026',
                'updated_time' => '03:50 PM',
            ],
            [
                'id' => 'ANS-2026-0060',
                'title' => 'IBPS PO Prelims Answer Key',
                'organization' => 'Institute of Banking Personnel Selection',
                'type' => 'Answer Key',
                'location' => 'All India',
                'important_date' => '05 Jun 2026',
                'important_tone' => 'red',
                'status' => 'Released',
                'status_tone' => 'green',
                'publish' => 'Published',
                'publish_tone' => 'green',
                'verification' => 'Verified',
                'verification_tone' => 'green',
                'views' => '22,118',
                'updated_date' => '06 Jun 2026',
                'updated_time' => '09:12 AM',
            ],
            [
                'id' => 'JOB-2026-0118',
                'title' => 'Haryana Clerk / Group C Vacancy',
                'organization' => 'Various Haryana Departments',
                'type' => 'Job Vacancy',
                'location' => 'Haryana',
                'important_date' => '20 Jun 2026',
                'important_tone' => 'red',
                'status' => 'Closing Soon',
                'status_tone' => 'orange',
                'publish' => 'Published',
                'publish_tone' => 'green',
                'verification' => 'Verified',
                'verification_tone' => 'green',
                'views' => '9,204',
                'updated_date' => '06 Jun 2026',
                'updated_time' => '09:12 AM',
            ],
            [
                'id' => 'RES-2024-0180',
                'title' => 'HPSC ADO Result 2024',
                'organization' => 'Haryana Public Service Commission',
                'type' => 'Result',
                'location' => 'Haryana',
                'important_date' => '01 Jun 2026',
                'important_tone' => 'red',
                'status' => 'Released',
                'status_tone' => 'green',
                'publish' => 'Published',
                'publish_tone' => 'green',
                'verification' => 'Verified',
                'verification_tone' => 'green',
                'views' => '6,542',
                'updated_date' => '04 Jun 2026',
                'updated_time' => '10:30 AM',
            ],
            [
                'id' => 'JOB-2026-0105',
                'title' => 'Banking Associate Recruitment 2026',
                'organization' => 'Indian Banks Association',
                'type' => 'Job Vacancy',
                'location' => 'All India',
                'important_date' => '28 Jun 2026',
                'important_tone' => 'red',
                'status' => 'Draft',
                'status_tone' => 'gray',
                'publish' => 'Draft',
                'publish_tone' => 'gray',
                'verification' => 'Pending',
                'verification_tone' => 'gray',
                'views' => '—',
                'updated_date' => '03 Jun 2026',
                'updated_time' => '02:10 PM',
            ],
        ];

        if (! Schema::hasTable('job_recruitments')) {
            $dbRows = [];
        } else {
        $dbRows = JobRecruitment::query()
            ->with('latestUpdate')
            ->orderByDesc(DB::raw('COALESCE(latest_public_update_at, published_at, created_at)'))
            ->get()
            ->map(function (JobRecruitment $recruitment): array {
                $type = ucwords(str_replace('_', ' ', $recruitment->current_stage ?: 'job_vacancy'));

                return [
                    'id' => $recruitment->public_id,
                    'title' => $recruitment->title,
                    'organization' => $recruitment->organization_name ?: 'Unassigned',
                    'type' => match ($recruitment->current_stage) {
                        'result', 'scorecard', 'cutoff', 'merit_list', 'waiting_list', 'final_selection' => 'Result',
                        'admit_card' => 'Admit Card',
                        'answer_key', 'revised_answer_key', 'final_answer_key' => 'Answer Key',
                        default => 'Job Vacancy',
                    },
                    'location' => $recruitment->state_name ?: ($recruitment->scope ?: 'All India'),
                    'important_date' => optional($recruitment->latestUpdate?->effective_date ?? $recruitment->published_at)->format('d M Y') ?: '—',
                    'important_tone' => 'red',
                    'status' => $recruitment->overall_status ?: $type,
                    'status_tone' => $recruitment->publish_status === 'Draft' ? 'gray' : 'green',
                    'publish' => $recruitment->publish_status,
                    'publish_tone' => $recruitment->publish_status === 'Published' ? 'green' : ($recruitment->publish_status === 'Draft' ? 'gray' : 'orange'),
                    'verification' => $recruitment->verification_status,
                    'verification_tone' => match ($recruitment->verification_status) {
                        'Verified' => 'green',
                        'Needs Review' => 'orange',
                        default => 'gray',
                    },
                    'views' => '—',
                    'updated_date' => optional($recruitment->updated_at)->format('d M Y'),
                    'updated_time' => optional($recruitment->updated_at)->format('h:i A'),
                    'edit_url' => route('jobs.admin.edit', $recruitment),
                    'preview_url' => route('jobs.show', $recruitment->slug),
                ];
            })
            ->all();
        }

        if ($dbRows !== []) {
            $rows = $dbRows;
        }

        $rows = array_map(function (array $row) use ($badgeMap, $toneMap): array {
            return $row + [
                'type_tone' => $badgeMap[$row['type']] ?? $toneMap['gray'],
                'status_tone_colors' => $toneMap[$row['status_tone']] ?? $toneMap['gray'],
                'publish_tone_colors' => $toneMap[$row['publish_tone']] ?? $toneMap['gray'],
                'verification_tone_colors' => $toneMap[$row['verification_tone']] ?? $toneMap['gray'],
                'verification_icon' => $row['verification_tone'] === 'green'
                    ? 'check-circle'
                    : ($row['verification_tone'] === 'orange' ? 'alert-circle' : 'clock'),
                'edit_url' => $row['edit_url'] ?? route('jobs.admin.create'),
                'preview_url' => $row['preview_url'] ?? '#',
            ];
        }, $rows);

        return view('jobs.admin.dashboard', [
            'filters' => $filters,
            'stats' => $stats,
            'sidebarItems' => $sidebarItems,
            'quickCreate' => $quickCreate,
            'rows' => $rows,
            'lifecycleTablesReady' => Schema::hasTable('job_recruitments'),
            'filterOptions' => [
                'types' => ['All Types', 'Job Vacancy', 'Result', 'Admit Card', 'Answer Key'],
                'states' => ['All States', 'Haryana', 'All India', 'Punjab', 'Rajasthan'],
                'departments' => ['All Departments', 'HSSC', 'Haryana Police', 'SSC', 'Railway Board', 'IBPS'],
                'publish_statuses' => ['All Statuses', 'Published', 'Draft'],
                'verification' => ['All', 'Verified', 'Needs Review', 'Pending'],
            ],
        ]);
    }
}
