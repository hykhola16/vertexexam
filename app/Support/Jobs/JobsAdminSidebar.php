<?php

namespace App\Support\Jobs;

class JobsAdminSidebar
{
    public static function items(): array
    {
        return [
            ['label' => 'Dashboard', 'key' => 'dashboard', 'href' => route('jobs.admin.dashboard')],
            ['label' => 'Job Posts', 'key' => 'job-posts', 'href' => route('jobs.admin.job-posts.index')],
            ['label' => 'Categories', 'key' => 'categories', 'href' => route('jobs.admin.categories.index')],
            ['label' => 'Organizations / Departments', 'key' => 'organizations', 'href' => route('jobs.admin.organizations.index')],
            ['label' => 'Locations', 'key' => 'locations', 'href' => route('jobs.admin.locations.index')],
            ['label' => 'Job Types', 'key' => 'job-types', 'href' => route('jobs.admin.job-types.index')],
            ['label' => 'Results', 'key' => 'results', 'href' => route('jobs.admin.results.index')],
            ['label' => 'Admit Cards', 'key' => 'admit-cards', 'href' => route('jobs.admin.admit-cards.index')],
            ['label' => 'Answer Keys', 'key' => 'answer-keys', 'href' => route('jobs.admin.answer-keys.index')],
            ['label' => 'Featured Updates', 'key' => 'featured-updates', 'href' => route('jobs.admin.featured-updates.index')],
            ['label' => 'Campaigns', 'key' => 'notifications', 'href' => route('jobs.admin.notifications.index')],
            ['label' => 'Analytics', 'key' => 'notifications-analytics', 'href' => route('jobs.admin.notifications.analytics')],
            ['label' => 'Delivery Health', 'key' => 'notifications-deliveries', 'href' => route('jobs.admin.notifications.analytics.deliveries')],
            ['label' => 'Retries', 'key' => 'notifications-retries', 'href' => route('jobs.admin.notifications.analytics.retries')],
            ['label' => 'Devices', 'key' => 'notifications-devices', 'href' => route('jobs.admin.notifications.analytics.devices')],
            ['label' => 'Preferences', 'key' => 'notifications-preferences', 'href' => route('jobs.admin.notifications.analytics.preferences')],
            ['label' => 'Provider Health', 'key' => 'notifications-providers', 'href' => route('jobs.admin.notifications.analytics.providers')],
            ['label' => 'Operational Alerts', 'key' => 'notifications-alerts', 'href' => route('jobs.admin.notifications.analytics.alerts')],
            ['label' => 'SEO / Slugs', 'key' => 'seo-slugs', 'href' => route('jobs.admin.seo-slugs.index')],
            ['label' => 'Settings', 'key' => 'settings', 'href' => route('jobs.admin.settings.index')],
            ['label' => 'System Health', 'key' => 'system-health', 'href' => route('jobs.admin.system-health.index')],
        ];
    }
}
