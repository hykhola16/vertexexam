<?php

namespace Tests\Unit\Monitoring;

use App\Services\Monitoring\SystemMetricService;
use Tests\TestCase;

class SystemMetricServiceTest extends TestCase
{
    public function test_cpu_metrics_use_proc_stat_delta_and_expose_load_average(): void
    {
        $service = new class extends SystemMetricService
        {
            protected array $samples = [
                ['idle' => 9750, 'total' => 10000],
                ['idle' => 10725, 'total' => 11000],
            ];

            protected function isLinux(): bool
            {
                return true;
            }

            protected function readProcStatSnapshot(): ?array
            {
                return array_shift($this->samples);
            }

            protected function pauseForCpuSample(): void
            {
            }

            protected function loadAverageOneMinute(): ?float
            {
                return 0.42;
            }
        };

        $metrics = $service->collect(now());

        $this->assertSame(2.5, $metrics['current_cpu']);
        $this->assertSame(2.5, $metrics['cpu_usage']);
        $this->assertSame(0.42, $metrics['load_average_1min']);
    }
}
