# Real-Time Chat API

One shared chat room built with Laravel 12, PostgreSQL, Sanctum, Socialite and Laravel Reverb. Signed-in members can read the latest messages, filter by author and send messages. Only the author can edit or delete a message. The included Blade and Alpine dashboard consumes the same JSON API as external clients.

[API endpoints](#api-endpoints) · [WebSockets](#websockets) · [Tests](#tests) · [Requirements and implementation notes](docs/project_documentation.md)

## Local setup

Use PHP 8.3 or 8.4 with the Laravel extensions and `pdo_pgsql`, Composer 2, PostgreSQL and Node.js 22.12+ with npm. The default tests also use `pdo_sqlite`. Use a PostgreSQL role with permission to create tables in the development database.

```bash
git clone https://github.com/AbdullahAshameri/Real-Time-Chat-API-With-Google-OAuth.git
cd Real-Time-Chat-API-With-Google-OAuth
cp .env.example .env
composer install
php artisan key:generate
createdb chat
```

Set `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` in your local `.env`. Keep `DB_CONNECTION=pgsql`. Skip `createdb` if you already created the database. Leave `APP_URL=http://127.0.0.1:8000` for the local configuration.

### Enable live updates

Generate two independent local values. Copy the first line into `REVERB_APP_KEY` and the second into `REVERB_APP_SECRET` in `.env`. Set `BROADCAST_CONNECTION=reverb`. Keep the example's local host, port 8080 and app ID. Only the public key belongs in the JavaScript build.

```bash
php -r 'echo bin2hex(random_bytes(16)), PHP_EOL, bin2hex(random_bytes(32)), PHP_EOL;'
```

For a quick HTTP-only demo, leave the original broadcast setting in place. The dashboard refreshes every 15 seconds when it has no live subscription.

### Enable Google sign-in

Configure a Google OAuth web client with the authorized redirect URI `http://127.0.0.1:8000/auth/google/callback`. Set `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` in `.env`. The example derives `GOOGLE_REDIRECT_URI` from `APP_URL`. Keep server secrets out of Git and all `VITE_*` values.

Without Google credentials, use **Create account** and sign in by email and password. Google routes return 503 until configured.

### Run

```bash
php artisan config:clear
php artisan migrate
npm ci
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

In a second terminal, start the WebSocket server when using Reverb.

```bash
php artisan reverb:start
```

Open [the application](http://127.0.0.1:8000) and enter the room. Open a private window to try another account. The **Live** indicator appears after the private subscription succeeds. Rebuild the frontend after changing any Vite settings and restart long-running processes after changing server settings.

Optional local sample data is available through `php artisan db:seed`. Each run adds five demonstration users with random passwords and one message each. Register a separate account to interact with them.

## API endpoints

Send `Accept: application/json` and use JSON bodies. Browser requests use a same-origin session and CSRF protection. For another client, exchange a Google ID token for a Sanctum bearer token and send it as `Authorization: Bearer <access_token>`.

| Method and path | Access | Contract |
| --- | --- | --- |
| `GET /auth/google` | Guest browser | Start the Google authorization flow |
| `GET /auth/google/callback` | Guest browser | Verify the OAuth response, establish the session and open the dashboard |
| `POST /api/oauth/google` | Google ID token | Accept `{"id_token":"<Google ID token>"}` and return `access_token`, `token_type`, `expires_at` and `user` |
| `GET /api/user` | Member | Read the current account |
| `GET /api/messages` | Member | Latest first, ten per page, with `data`, `links` and `meta` |
| `POST /api/messages` | Member | Send `{"content":"Hello"}` and receive the new message with HTTP 201 |
| `PUT` or `PATCH /api/messages/{id}` | Author | Replace the content and receive the updated message |
| `DELETE /api/messages/{id}` | Author | Soft-delete a message and return 204 |
| `POST /broadcasting/auth` | Member | Authorize the private subscription when using Reverb |
| `DELETE /api/token` | Bearer token | Revoke the current API token and return 204 |

A Google ID token is a signed JWT. The API issues a separate, revocable Sanctum credential valid for 24 hours. An existing account with the same email is never linked to a new Google identity automatically.

Filter the feed by one author with `?user_id=7&page=2` or several with `?user_ids[]=7&user_ids[]=12`. Choose one filter form per request. A list accepts up to 50 distinct positive IDs. Newer timestamps come first, with descending message IDs breaking ties.

Message content must be a nonblank string of up to 1,000 characters. The server assigns the author. A missing login returns 401, an unauthorized change returns 403, a missing or deleted message returns 404, and invalid input returns 422.

Example with a valid Sanctum credential in the local shell variable `TOKEN`.

```bash
curl -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -H 'Content-Type: application/json' -d '{"content":"Hello from the API"}' \
  http://127.0.0.1:8000/api/messages

curl -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  'http://127.0.0.1:8000/api/messages?page=1'
```

## WebSockets

All authenticated members share one private channel. There are no direct messages or separate rooms. The dashboard uses [Laravel Echo](resources/js/chatRoom.js) with the Reverb broadcaster. With a configured Echo instance, use the leading dot for the custom event names.

```js
const room = echo.private('message');
room.listen('.MessageSent', ({ message }) => console.log('sent', message));
room.listen('.MessageUpdated', ({ message }) => console.log('updated', message));
room.listen('.MessageDeleted', ({ message }) => console.log('deleted', message.id));
```

Sent and updated events contain the same fields as the message resource. A deletion contains only the ID. Broadcasts run synchronously, so no queue worker is required. The database is the source of truth. If broadcasting fails, a saved message remains available through the API.

## Tests

Use a local application key and clear cached configuration. Pest uses in-memory SQLite by default. Install PCOV to measure PHP line coverage.

```bash
php artisan config:clear
vendor/bin/pest
php -d pcov.enabled=1 vendor/bin/pest --testsuite=Unit --coverage --min=80
php -d pcov.enabled=1 vendor/bin/pest --coverage --min=80
```

To test PostgreSQL, create a **disposable test database**. The feature suite rebuilds its schema. Use the same local role as above and ensure `DATABASE_URL` is unset. Never point tests at a database containing data you need.

```bash
createdb chat_test
DB_CONNECTION=pgsql DB_DATABASE=chat_test vendor/bin/pest
```

The [verification notes](docs/project_documentation.md#verification) distinguish the unit threshold from combined coverage, the two-client checks and the remaining Google provider check.
