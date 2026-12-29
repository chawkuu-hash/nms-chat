# NMS Flutter REST API Documentation

- **Base URL:** `https://fgk.ije.mybluehost.me/image/nms/api`
- **Media Base URL:** `https://fgk.ije.mybluehost.me/image/nms/` (prepend to `avatar_url`, `image_url`, `media_url`, `file_url`)
- **Authentication Header:** `Authorization: Bearer <token>`
- **Response Envelope:**
  ```json
  {
    "ok": true,
    "data": { ... },
    "error": null
  }
  ```

---

## 1. Auth
### Register (`POST /auth/register`)
**Required fields (3):** `username`, `phone`, `password` (optional: `device_name`, `fcm_token`)
```json
{
  "username": "Aung Aung",
  "phone": "09123456789",
  "password": "secret123"
}
```
Response (`201`): `{ "ok": true, "data": { "token": "...", "user": { "id": 1, "username": "Aung Aung", "phone": "09123456789", "avatar_url": null, "bio": "" } } }`

### Login (`POST /auth/login`)
**Required fields (2):** `phone`, `password` (optional: `device_name`, `fcm_token`)
```json
{
  "phone": "09123456789",
  "password": "secret123"
}
```

### Me (`GET /auth/me`)
### Logout (`POST /auth/logout`)
### Update FCM Token (`POST /auth/fcm`) — `{ "fcm_token": "..." }`
### Change Password (`POST /auth/change-password`) — `{ "current_password": "...", "new_password": "..." }`

---

## 7. Admin Dashboard (Admin Only — `is_admin === true`)
Default Main Admin: `nms` / `09968987800` (protected from ban/kick/demote/delete).
All endpoints below return `403 Forbidden` for non-admin accounts.

- `GET /admin/overview?q={search}&filter={all|active|banned|admin}` — Full dashboard payload (`stats`, `users`, `all_active_users`, `groups`, `recent_posts`, `recent_stories`, `recent_calls`, `logs`)
- `POST /admin/users` — Create user directly `{ "username": "...", "phone": "...", "password": "...", "role": "user"|"admin" }`
- `POST /admin/users/{id}/ban` — Ban user & revoke all sessions `{ "reason": "..." }`
- `POST /admin/users/{id}/unban` — Unban user
- `POST /admin/users/{id}/kick` — Force logout user from all devices
- `POST /admin/users/{id}/role` — Promote/demote `{ "role": "admin"|"user" }`
- `POST /admin/users/{id}/reset-password` — Reset user password `{ "new_password": "..." }`
- `DELETE /admin/users/{id}` — Permanently delete user
- `GET /admin/groups` — List all groups with members
- `POST /admin/groups` — Create group with any users `{ "title": "...", "member_ids": [2, 3] }`
- `POST /admin/groups/{id}/members` — Add or kick group member `{ "action": "add"|"kick", "user_id": 5 }`
- `DELETE /admin/groups/{id}` — Delete group
- `DELETE /admin/posts/{id}` — Delete any post
- `DELETE /admin/stories/{id}` — Delete any story
- `POST /admin/broadcast` — Broadcast announcement `{ "mode": "groups"|"post", "content": "..." }`

---

## 2. Profile & Friends
- `GET /users/profile?id={user_id}` — Profile details, `post_count`, `friend_count`, `friendship_status`
- `POST /users/profile` — `{ "username": "...", "bio": "..." }`
- `POST /users/avatar` — `multipart/form-data` with field `avatar`
- `GET /users/search?q={query}` — Search by username or phone
- `GET /friends` — Returns `friends`, `incoming_requests`, `outgoing_requests`
- `POST /friends/request` — `{ "target_user_id": 2 }` or `{ "phone": "09..." }`
- `POST /friends/respond` — `{ "user_id": 2, "action": "accept" | "reject" }`
- `DELETE /friends/{user_id}` — Unfriend

---

## 3. Profile Posts, Likes & Comments
- `GET /posts?scope=feed|profile&user_id={id}&limit=30&offset=0` — Includes `like_count`, `liked_by_me`, `comment_count`
- `POST /posts` — `multipart/form-data` or JSON:
  - Text only: `content`
  - Image only: `image` (file)
  - Image + Text: both `content` and `image`
- `DELETE /posts/{id}` — Delete own post (or any post for admin)
- `POST /posts/{id}/like` — Toggle like/unlike -> returns `{ "post_id", "liked": true|false, "like_count" }`
- `GET /posts/{id}/comments` — List comments for a post
- `POST /posts/{id}/comments` — Add comment `{ "content": "..." }` -> returns `{ "comment", "comment_count" }`
- `DELETE /posts/{id}/comments/{comment_id}` — Delete comment (author, post owner, or admin)

---

## 4. Stories (24-Hour Expiry)
- `GET /stories` — Active stories from self & friends
- `POST /stories` — `multipart/form-data`: `media` (image or video) and/or `caption` (text)
- `POST /stories/{id}/view` — Mark story as viewed

---

## 5. Personal & Group Chat (Unread Badges, Read Receipts, Voice Notes, Reply & Delete)
- `GET /conversations` — Returns `{ "conversations": [...], "total_unread": 3 }`; each conversation includes `unread_count`, `my_last_read_id`, `peer_last_read_id`, `members`, `peer`, `last_message`
- `POST /conversations/direct` — `{ "user_id": 2 }`
- `POST /conversations/group` — `{ "title": "My Group", "member_ids": [2, 3] }`
- `POST /conversations/{id}/members` — `{ "action": "add" | "remove", "user_id": 4 }`
- `POST /conversations/{id}/read` — Mark messages as read (`{ "message_id": 42 }`, optional — defaults to latest message); returns `total_unread`
- `GET /conversations/{id}/messages?after_id=0&limit=50&mark_read=1` — Returns `messages` (each with `reply_to`, `duration_sec`, `is_deleted`), `peer_last_read_id`, `deleted_ids`, and `total_unread`
- `POST /conversations/{id}/messages` — `multipart/form-data`:
  - `content` (text)
  - `file` (optional image, video, audio voice note, or any file; server sets `message_type`: `image`, `video`, `audio`, `file`, or `text`)
  - `message_type` (optional hint, set `"audio"` when uploading recorded voice notes)
  - `duration_sec` (optional integer seconds for voice notes)
  - `reply_to_id` (optional message ID to reply to)
- `DELETE /conversations/{id}/messages/{message_id}` — Soft-delete a message (sender or admin)

---

## 6. Voice & Video Call (WebRTC + HTTP Signaling for `flutter_webrtc`)
- `GET /calls/config` — Returns `ice_servers` (STUN/TURN)
- `POST /calls/start` — `{ "conversation_id": 1, "call_type": "voice" | "video" }`
- `GET /calls/incoming` — Poll every 2–3s for incoming `ringing` calls
- `GET /calls/{id}` — Poll call status (`ringing`, `active`, `ended`, `rejected`, `missed`)
- `POST /calls/{id}/signal` — `{ "signal_type": "offer" | "answer" | "ice", "payload": { ... } }`
- `GET /calls/{id}/signals?after_id=0` — Poll peer SDP/ICE signals every 1s during call setup
- `POST /calls/{id}/status` — `{ "status": "active" | "rejected" | "ended" }`
