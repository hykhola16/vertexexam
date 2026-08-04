<?php

namespace App\Jobs;

use App\Services\RegistrationVerificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class DeliverRegistrationOtp implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 35;

    public int $uniqueFor = 300;

    public function __construct(
        public readonly int $verificationId,
        public readonly string $deliveryAttemptToken,
    ) {
        $this->onQueue('otp');
    }

    public function uniqueId(): string
    {
        return sprintf('registration-otp:%d:%s', $this->verificationId, $this->deliveryAttemptToken);
    }

    public function handle(RegistrationVerificationService $registrationVerificationService): void
    {
        $registrationVerificationService->deliverQueuedOtp(
            $this->verificationId,
            $this->deliveryAttemptToken,
        );
    }

    public function backoff(): array
    {
        return [5, 20, 60];
    }
}
