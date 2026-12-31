<?php

namespace App\Http\Controllers;

use App\Events\MessageChanged;
use App\Http\Resources\MessageResource;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class MessageController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $idRules = ['integer', 'min:1', 'max:9223372036854775807'];
        $filters = $request->validate([
            'user_id' => ['sometimes', 'prohibits:user_ids', ...$idRules],
            'user_ids' => ['sometimes', 'array', 'list', 'min:1', 'max:50'],
            'user_ids.*' => ['distinct', ...$idRules],
            'page' => ['sometimes', 'integer', 'min:1', 'max:2147483647'],
        ]);

        $authors = $filters['user_ids'] ?? (array) ($filters['user_id'] ?? []);
        $messages = Message::with('user:id,name')
            ->when($authors, fn ($query) => $query->whereIn('user_id', $authors))
            ->latest()->orderByDesc('id')
            ->paginate(10)
            ->appends($request->only('user_id', 'user_ids'));

        return MessageResource::collection($messages);
    }

    public function store(Request $request): MessageResource
    {
        $data = $this->validatedContent($request);
        $message = $request->user()->messages()->create($data);
        $message->setRelation('user', $request->user());
        $this->publish('MessageSent', $message);

        return new MessageResource($message);
    }

    public function update(Request $request, Message $message): MessageResource
    {
        $this->authorize('update', $message);
        $message->update($this->validatedContent($request));
        $message->setRelation('user', $request->user());
        $this->publish('MessageUpdated', $message);

        return new MessageResource($message);
    }

    public function destroy(Message $message): Response
    {
        $this->authorize('delete', $message);
        $message->delete();
        $this->publish('MessageDeleted', $message);

        return response()->noContent();
    }

    private function validatedContent(Request $request): array
    {
        return $request->validate([
            'content' => ['required', 'string', 'max:1000'],
            'user_id' => ['prohibited'],
        ]);
    }

    private function publish(string $event, Message $message): void
    {
        // A socket outage must not turn a successful database write into a retry.
        rescue(fn () => event(new MessageChanged($event, $message)));
    }
}
