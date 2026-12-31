<?php

use App\Models\Message;
use App\Models\User;
use App\Policies\MessagePolicy;

test('message changes are restricted to the author', function (int $viewer, bool $allowed) {
    $message = new Message;
    $message->user_id = 7;
    $user = new User;
    $user->id = $viewer;

    $policy = new MessagePolicy;
    expect($policy->update($user, $message))->toBe($allowed)
        ->and($policy->delete($user, $message))->toBe($allowed);
})->with([
    'owner' => [7, true],
    'another member' => [8, false],
]);
