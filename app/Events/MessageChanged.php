<?php

namespace App\Events;

use App\Http\Resources\MessageResource;
use App\Models\Message;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class MessageChanged implements ShouldBroadcastNow
{
    public function __construct(
        private readonly string $event,
        private readonly Message $message,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('message');
    }

    public function broadcastAs(): string
    {
        return $this->event;
    }

    public function broadcastWith(): array
    {
        // Never send the deleted text or a complete user record over the socket.
        return ['message' => $this->message->trashed()
            ? ['id' => $this->message->id]
            : (new MessageResource($this->message))->resolve(),
        ];
    }
}
