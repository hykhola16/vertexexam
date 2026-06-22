<?php

namespace Tests\Feature\Jobs;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class JobsAlertRouteHardeningTest extends TestCase
{
    public function test_public_jobs_alert_routes_use_named_rate_limiters(): void
    {
        $manageRoute = Route::getRoutes()->match(Request::create('/jobs/alerts/manage', 'GET'));
        $preferencesRoute = Route::getRoutes()->match(Request::create('/jobs/alerts/preferences', 'GET'));
        $registerRoute = Route::getRoutes()->match(Request::create('/jobs/alerts/devices/register', 'POST'));
        $clickRoute = Route::getRoutes()->match(Request::create('/jobs/alerts/click/DELIVERY123', 'GET'));

        $this->assertContains('throttle:jobs-alerts-manage', $manageRoute->gatherMiddleware());
        $this->assertContains('throttle:jobs-alerts-public-read', $preferencesRoute->gatherMiddleware());
        $this->assertContains('throttle:jobs-alerts-public-write', $registerRoute->gatherMiddleware());
        $this->assertContains('throttle:jobs-alerts-click', $clickRoute->gatherMiddleware());
    }

    public function test_mobile_jobs_alert_api_routes_use_named_rate_limiters(): void
    {
        $optionsRoute = Route::getRoutes()->match(Request::create('/api/jobs/alerts/options', 'GET'));
        $registerRoute = Route::getRoutes()->match(Request::create('/api/jobs/alerts/devices/register', 'POST'));
        $showRoute = Route::getRoutes()->match(Request::create('/api/jobs/alerts/devices/JAD-1234567890', 'GET'));
        $pauseRoute = Route::getRoutes()->match(Request::create('/api/jobs/alerts/devices/JAD-1234567890/pause', 'POST'));

        $this->assertContains('throttle:jobs-alerts-api-read', $optionsRoute->gatherMiddleware());
        $this->assertContains('throttle:jobs-alerts-api-write', $registerRoute->gatherMiddleware());
        $this->assertContains('throttle:jobs-alerts-api-read', $showRoute->gatherMiddleware());
        $this->assertContains('throttle:jobs-alerts-api-write', $pauseRoute->gatherMiddleware());
    }
}
