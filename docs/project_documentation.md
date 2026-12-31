# Real-Time Chat API implementation notes

## Scope and history

The previous default branch contained a README. The Laravel scaffold on [master](https://github.com/AbdullahAshameri/Real-Time-Chat-API-With-Google-OAuth/tree/6911f4634f987cb7b557d6b037c8ddc727d57290) already had users, password login, the messages migration and soft deletes. Its API exposed only the current user. This change brings the implementation and documentation together on `main` and retains both histories.

The original example used Laravel 9 and the old `websockets:serve` command. The implementation uses Laravel 12 and [Laravel Reverb](https://laravel.com/docs/12.x/reverb) with Echo. The [older WebSockets package](https://packagist.org/packages/beyondcode/laravel-websockets) is abandoned. Reverb runs locally with the Pusher protocol and needs no hosted Pusher account. See the [startup instructions](../README.md#local-setup) for the new environment settings.

## Requirements

| Requirement | Previous state | Implementation and reason |
| --- | --- | --- |
| PostgreSQL and initialization | Users, messages, timestamps and soft deletes existed. The default database was MySQL. | PostgreSQL is the default. An [additive migration](../database/migrations/2026_12_31_000001_add_google_identity_and_message_indexes.php) adds a unique, nullable Google subject plus indexes for the general and per-author feeds. Existing messages keep their IDs. Sample data belongs only to new demo users. |
| Read and send | No message endpoints | The [controller](../app/Http/Controllers/MessageController.php) validates filters and content, sorts by time then ID, paginates ten at a time and loads authors in bulk. Only the authenticated account supplies the sender ID. |
| Google OAuth | No provider flow or account mapping | [GoogleController](../app/Http/Controllers/Auth/GoogleController.php) handles the browser and API flows. [GoogleAccount](../app/Services/GoogleAccount.php) checks verified email and stable provider identity before looking up or provisioning a user. |
| Live delivery | No active broadcasts | [MessageChanged](../app/Events/MessageChanged.php) broadcasts create, update and delete events to authenticated clients. [Echo](../resources/js/chatRoom.js) refreshes the current filtered page after changes and reconnection. |
| Access control and validation | No message policies or channel rules | [Sanctum middleware](../routes/api.php) protects message routes. [MessagePolicy](../app/Policies/MessagePolicy.php) checks ownership for each change. [Channel authorization](../routes/channels.php) limits subscriptions to signed-in users. The [resource](../app/Http/Resources/MessageResource.php) limits author details to ID and name. |
| Unit coverage of 80% | No chat-specific tests or demonstrated threshold | The [unit suite](../tests/Unit) exercises PHP components directly. The [feature suite](../tests/Feature) covers routes, database behavior, authentication and JSON responses. Run the separate coverage commands in the [README](../README.md#tests). |
| Maintainability | Setup instructions described unavailable features | Controllers coordinate requests. A service handles Google identity, a policy owns authorization, and a resource defines shared output. The dashboard reuses Blade and Alpine. Composer and npm lock files pin dependencies. The completion commit uses the Conventional Commits `feat(chat)` scope. |

## Authentication and message flow

1. Browser login uses Socialite's session state check and exchanges the authorization code server-side. The callback regenerates the session after authentication. API clients present a Google ID token. Socialite checks the signature, issuer and configured audience. The controller also requires a future expiry.
2. Both flows require a verified email and a provider subject. A matching email alone cannot link a Google identity to an existing account. A successful API login returns a 24-hour Sanctum token. Web logout and bearer token revocation are separate.
3. The sender submits content. The API writes through the authenticated user's relationship and returns the saved message. A message edit or deletion first passes the owner policy. Soft-deleted rows disappear from the feed and route binding.
4. The server publishes the event to the shared private channel. Subscribers see a message resource or just the deleted ID. The dashboard renders text and reloads the relevant page. A broadcast error is reported without asking the client to repeat a successful write. There is no durable event replay. A fresh API read reconciles missed events.

## Verification

The following checks ran from a clean installation of the locked dependencies with PHP 8.4, PCOV and Node.js 24. Coverage measures executable PHP lines under the entire `app/` directory. It excludes Blade, JavaScript and third-party packages.

| Check | Result |
| --- | --- |
| Unit suite alone | 41 tests, 154 assertions, **86.3%** line coverage |
| Unit and feature suites on PostgreSQL 17 | 88 tests, 355 assertions, **98.5%** line coverage |
| Unit and feature suites on in-memory SQLite | 88 tests, 355 assertions, **98.5%** line coverage |
| Clean setup | Composer install and validation, npm clean install, Vite build, route and configuration caching, fresh PostgreSQL migrations and seeding passed |
| WebSocket delivery | Two separately signed-in clients received all three events from a local Reverb server. The delete payload contained only the ID. |
| Browser interaction | Two isolated Chromium contexts at desktop and mobile widths exercised registration, live Arabic text, author-only controls, filtering, editing and deletion. |

The two full-suite runs exercise the same cases on different database engines. The unit suite boots Laravel services where needed, calls individual components directly, substitutes external collaborators and blocks SQL queries. The feature suite uses real database tables. The [Google tests](../tests/Feature/GoogleLoginTest.php) use temporary signing keys and simulated provider responses. A live Google account and deployed redirect URI were not used.

### Reproduce the live check

1. Follow the [local setup](../README.md#local-setup) with Reverb enabled. Open a normal browser window and a private one. Register different accounts and confirm both display **Live**.
2. Send a message in the first window. Confirm it appears in the second window without a manual refresh. Only the author should see Edit and Delete.
3. Toggle **My messages only** in the second window. The first user's message should disappear. Clear the filter to see it again.
4. Edit and then delete the message in the first window. Both windows should reflect each change. Refresh to confirm the deletion persisted.
5. For a live Google check, configure the OAuth web client and sign in from a fresh session. Repeat with the same identity and confirm that the original account is reused. Keep all credentials outside the repository.
