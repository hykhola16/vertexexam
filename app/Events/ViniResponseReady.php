<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ViniResponseReady implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public int $userId,
        public string $sessionId,
        public string $requestId,
        public array $data,
    ) {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('vini.chat.'.$this->userId.'.'.$this->sessionId)];
    }

    public function broadcastAs(): string
    {
        return 'vini_response';
    }

    public function broadcastWith(): array
    {
        return [
            'type' => 'vini_response',
            'user_id' => $this->userId,
            'request_id' => $this->requestId,
            'session_id' => $this->sessionId,
            'data' => $this->data,
        ];
    }
}
