<?php

use App\Events\MessageChanged;
use App\Http\Controllers\MessageController;
use App\Http\Resources\MessageResource;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Tests\UnitTestCase;

uses(UnitTestCase::class);

beforeEach(function () {
    $this->author = new User(['name' => 'Nora', 'email' => 'nora@example.org']);
    $this->author->id = 7;
    $this->message = new Message(['content' => 'Hello']);
    $this->message->id = 18;
    $this->message->user_id = 7;
    $this->message->setRelation('user', $this->author);
});

test('both sides of the message relationship use the same author key', function () {
    $messages = $this->author->messages();
    $author = $this->message->user();
    expect($messages->getRelated())->toBeInstanceOf(Message::class)
        ->and($author->getRelated())->toBeInstanceOf(User::class)
        ->and($messages->getForeignKeyName())->toBe('user_id')
        ->and($author->getForeignKeyName())->toBe('user_id');
});

test('the private event matches the API resource and omits account details', function () {
    $event = new MessageChanged('MessageSent', $this->message);
    $payload = $event->broadcastWith()['message'];
    expect($event->broadcastOn()->name)->toBe('private-message')
        ->and($event->broadcastAs())->toBe('MessageSent')
        ->and($payload)->toBe((new MessageResource($this->message))->resolve())
        ->and($payload['user'])->toBe(['id' => 7, 'name' => 'Nora'])
        ->and($payload['content'])->toBe('Hello');
});

test('a deletion notice carries only the id even if the body is still in memory', function () {
    $this->message->deleted_at = now();
    $event = new MessageChanged('MessageDeleted', $this->message);
    expect($event->broadcastWith())->toBe(['message' => ['id' => 18]]);
});

test('invalid input is rejected before resolving the author', function (array $body) {
    (new MessageController)->store($this->form($body));
})->with([
    'blank' => [['content' => ' ']],
    'too long' => [['content' => str_repeat('x', 1001)]],
    'author override' => [['content' => 'Hi', 'user_id' => 8]],
])->throws(ValidationException::class);

test('the controller persists only validated content through the sender', function () {
    Event::fake([MessageChanged::class]);
    $relation = Mockery::mock(HasMany::class);
    $relation->expects('create')->with(['content' => 'Hello'])->andReturn($this->message);
    $author = Mockery::mock(User::class)->makePartial();
    $author->expects('messages')->andReturn($relation);
    $request = $this->form(['content' => 'Hello', 'id' => 99], $author);

    $result = (new MessageController)->store($request);
    expect($result->resource->user)->toBe($author);
    Event::assertDispatched(MessageChanged::class, fn ($event) => $event->broadcastAs() === 'MessageSent');
});

test('each mutation authorizes the target and publishes the corresponding event', function () {
    Event::fake([MessageChanged::class]);
    $message = Mockery::mock(Message::class)->makePartial();
    Gate::expects('authorize')->with('update', $message);
    Gate::expects('authorize')->with('delete', $message);
    $message->expects('update')->with(['content' => 'Edited'])->andReturnTrue();
    $message->expects('delete')->andReturnTrue();
    $controller = new MessageController;
    $request = $this->form(['content' => 'Edited'], $this->author);
    expect($controller->update($request, $message)->resource)->toBe($message)
        ->and($controller->destroy($message)->getStatusCode())->toBe(204);
    foreach (['MessageUpdated', 'MessageDeleted'] as $name) {
        Event::assertDispatched(MessageChanged::class, fn ($event) => $event->broadcastAs() === $name);
    }
});

test('invalid pagination never reaches a query', function () {
    (new MessageController)->index($this->form(['page' => 0]));
})->throws(ValidationException::class);

test('the list rejects ambiguous author filters before a database call', function () {
    (new MessageController)->index($this->form(['user_id' => 3, 'user_ids' => [4]]));
})->throws(ValidationException::class);
