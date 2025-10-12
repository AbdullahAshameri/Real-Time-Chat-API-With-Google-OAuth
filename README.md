# Real-Time-Chat-API-With-Google-OAuth

**What is it?**

The **Real-Time Chat API** is a full-featured instant messaging application built with **Laravel 9**, **PostgreSQL**, **Google OAuth**, and **WebSockets**. It enables users to sign in with Google, exchange real-time messages, edit or delete their own messages, and stay synced across multiple clients via WebSockets broadcasting.

---

## Features

* Google Login (OAuth)
* Real-time message sending/receiving
* Edit/Delete messages (owner only)
* Filtering + pagination
* WebSocket broadcasting (Echo + Laravel WebSockets)

---

## Technologies Used

* **Backend**: Laravel 9, Sanctum, Socialite, WebSockets
* **Database**: PostgreSQL
* **Frontend**: Blade, JavaScript, TailwindCSS
* **Security**: JWT, Policies, Soft Deletes

---

## Installation & Setup

```bash
git clone <repo>
cd real-time-chat
composer install && npm install
cp .env.example .env   # Configure DB + Google OAuth
php artisan key:generate
php artisan migrate --seed
npm run dev
php artisan websockets:serve
php artisan serve
```

---

## API Endpoints

```bash
POST /api/oauth/google    # Google login
GET  /api/messages        # Fetch messages
POST /api/messages        # Send a message
PUT  /api/messages/{id}   # Edit (owner only)
DELETE /api/messages/{id} # Delete (owner only)
```

---

## WebSockets

* **Channel**: `message`
* **Event**: `MessageSent`

```js
Echo.channel('message').listen('MessageSent', (data) => {
    addMessageToUI(data);
});
```

---

## Database Tables

* **users**: Contains user info + Google OAuth data
* **messages**: Stores messages + `user_id` + soft deletes

---

## 🧪 Tests

```bash
vendor/bin/pest                # Run all tests
vendor/bin/pest --filter=MessagesApiTest  # Run specific test
```
