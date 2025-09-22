# Real-Time Chat API

## Overview
Real-Time Chat API built with Laravel 9, PostgreSQL, and Google OAuth. Supports real-time messaging with WebSockets.

## Database
- **Users**: stores user info & OAuth data.  
- **Messages**: `content`, `user_id`, `created_at`, `deleted_at` (soft deletes).

## API Endpoints
- `GET /api/messages` → latest messages, paginated 10/page, filter by user.  
- `POST /api/messages` → send message (`content` required).  
- Google OAuth login/sign-in endpoints.

## Real-Time
- WebSockets via Laravel Echo + Pusher/WebSocket server.

## Security
- Middleware protects endpoints.  
- Policies restrict edit/delete to message owner.  
- Validate OAuth callback data.

## Testing
- Unit tests ≥ 80% coverage.

## Code Quality
- Documented code, conventional commits, design patterns, minimal dependencies.
