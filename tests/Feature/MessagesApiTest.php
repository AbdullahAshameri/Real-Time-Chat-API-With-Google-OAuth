<?php

use App\Events\MessageChanged;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Event;

test('a guest cannot read, write or subscribe to chat', function () {
    $message = User::factory()->create()->messages()->create(['content' => 'Private']);
    $this->getJson('/api/messages')->assertUnauthorized();
    $this->postJson('/api/messages', ['content' => 'Hi'])->assertUnauthorized();
    $this->putJson('/api/messages/'.$message->id)->assertUnauthorized();
    $this->deleteJson('/api/messages/'.$message->id)->assertUnauthorized();
    $this->postJson('/broadcasting/auth')->assertUnauthorized();
});

test('the sender comes from the authenticated user and only public fields are shared', function () {
    Event::fake([MessageChanged::class]);
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;
    $res = $this->withToken($token)->postJson('/api/messages', ['content' => '  صباح الخير  ']);
    $res->assertCreated()->assertJsonPath('data.content', 'صباح الخير')
        ->assertJsonPath('data.user_id', $user->id)
        ->assertJsonMissingPath('data.user.email');
    $message = Message::sole();
    expect($message->user->is($user))->toBeTrue();
    Event::assertDispatched(MessageChanged::class, function ($event) use ($res) {
        expect($event->broadcastAs())->toBe('MessageSent')
            ->and($event->broadcastOn()->name)->toBe('private-message')
            ->and(json_decode(json_encode($event->broadcastWith()['message']), true))->toEqual($res->json('data'));

        return true;
    });
});

test('all members can read the room, but only the owner may change a message', function () {
    Event::fake([MessageChanged::class]);
    [$author, $reader] = User::factory(2)->create();
    $message = $author->messages()->create(['content' => 'original']);
    $url = '/api/messages/'.$message->id;
    $this->actingAs($reader)->getJson('/api/messages')->assertJsonPath('data.0.content', 'original');
    $this->putJson($url, ['content' => 'changed'])->assertForbidden();
    $this->deleteJson($url)->assertForbidden();
    expect($message->refresh()->content)->toBe('original');
    Event::assertNotDispatched(MessageChanged::class);

    $this->actingAs($author)->putJson($url, ['content' => 'updated'])
        ->assertOk()->assertJsonPath('data.content', 'updated');
    Event::assertDispatched(MessageChanged::class, fn ($event) => $event->broadcastAs() === 'MessageUpdated'
        && $event->broadcastWith()['message']['content'] === 'updated');
    $this->deleteJson($url)->assertNoContent();
    $this->assertSoftDeleted($message);
    $this->getJson('/api/messages')->assertJsonCount(0, 'data');
    $this->putJson($url, ['content' => 'gone'])->assertNotFound();
    $this->deleteJson($url)->assertNotFound();
    Event::assertDispatched(MessageChanged::class, fn ($event) => $event->broadcastAs() === 'MessageDeleted'
        && $event->broadcastWith() === ['message' => ['id' => $message->id]]);
});

test('validation rejects empty, excessive and forged input before saving', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    foreach ([' ', str_repeat('x', 1001), ['invalid']] as $invalid) {
        $this->postJson('/api/messages', ['content' => $invalid])->assertUnprocessable()
            ->assertJsonValidationErrors('content');
    }
    $this->postJson('/api/messages', ['content' => 'Hi', 'user_id' => 999])->assertJsonValidationErrors('user_id');
    $this->getJson('/api/messages?user_id=-1&page=0')->assertJsonValidationErrors(['user_id', 'page']);
    $this->assertDatabaseCount('messages', 0);
    $message = $user->messages()->create(['content' => 'original']);
    $this->patchJson('/api/messages/'.$message->id, ['content' => ' '])->assertJsonValidationErrors('content');
    expect($message->fresh()->content)->toBe('original');
});

test('messages are newest first with a stable tie break and paginated per author', function () {
    [$a, $b] = User::factory(2)->create();
    $this->freezeTime();
    foreach (range(1, 12) as $i) {
        $a->messages()->create(['content' => "Post $i"]);
    }
    $b->messages()->create(['content' => 'Other']);
    $this->actingAs($a)->getJson('/api/messages')
        ->assertJsonPath('data.0.content', 'Other')->assertJsonPath('meta.total', 13);
    $page = $this->getJson('/api/messages?user_id='.$a->id)->assertOk()
        ->assertJsonPath('data.0.content', 'Post 12')->assertJsonCount(10, 'data')
        ->assertJsonPath('meta.total', 12)->assertJsonMissingPath('data.0.user.email');
    expect($page->json('links.next'))->toContain('user_id='.$a->id);
    $this->getJson($page->json('links.next'))->assertJsonCount(2, 'data')
        ->assertJsonPath('data.1.content', 'Post 1');
});

test('stateful web users can send and an offline broadcaster does not lose a message', function () {
    Event::listen(MessageChanged::class, fn () => throw new RuntimeException('Offline test server'));
    $user = User::factory()->create();
    $this->actingAs($user)->withHeader('Origin', 'http://127.0.0.1:8000')
        ->postJson('/api/messages', ['content' => 'Stored'])->assertCreated();
    expect(Message::sole()->content)->toBe('Stored');
});

test('authenticated subscribers receive a signature for the shared channel only', function () {
    config(['broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-room',
    ]);
    // The test suite boots with the null driver. Register the real channel on Reverb.
    require base_path('routes/channels.php');
    $token = User::factory()->create()->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson('/broadcasting/auth', [
        'socket_id' => '101.202', 'channel_name' => 'private-message',
    ])->assertOk()->assertJsonStructure(['auth']);
    $this->postJson('/broadcasting/auth', [
        'socket_id' => '101.202', 'channel_name' => 'private-other',
    ])->assertForbidden();
});

test('dashboard renders the room only after sign in', function () {
    $this->get('/dashboard')->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get('/dashboard')->assertOk()->assertSee('Shared room');
});

test('example messages only belong to newly seeded users', function () {
    $existing = User::factory()->create();
    $this->seed();
    $this->assertDatabaseCount('messages', 5);
    expect($existing->messages()->count())->toBe(0);
});

test('a set of authors limits the feed and cannot conflict with a single author', function () {
    [$a, $b, $c] = User::factory(3)->create();
    foreach ([$a, $b, $c] as $user) {
        $user->messages()->create(['content' => $user->name]);
    }
    $url = '/api/messages?user_ids[]='.$a->id.'&user_ids[]='.$c->id;
    $this->actingAs($b)->getJson($url)->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.user_id', $c->id)->assertJsonPath('data.1.user_id', $a->id);
    $this->getJson($url.'&user_id='.$b->id)->assertJsonValidationErrors('user_id');
    $this->getJson('/api/messages?user_ids[]=bad')->assertJsonValidationErrors('user_ids.0');
});
