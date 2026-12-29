# NMS — Social, Chat, Voice/Video Call & Admin Platform

A lightweight, self-hosted **PHP + SQLite** social & messenger platform with a modern responsive **Web App** and a complete **JSON REST API** designed for **Flutter** mobile apps.

- **Live Deployment:** `https://fgk.ije.mybluehost.me/image/nms/`
- **API Documentation:** See [API_DOCS.md](./API_DOCS.md)

## Features

- **Authentication (Bearer Token)**
  - Sign Up: `username`, `phone`, `password`
  - Login: `phone`, `password`
  - Change Password & FCM token registration support for Flutter push notifications
- **User Profile, Posts & Stories**
  - Profile page view, profile photo upload, bio editor
  - Create posts with text only, photo only, or photo + text
  - Post Like / Unlike and Comment / Delete Comment
  - 24-hour Stories (image, video, or text) with view tracking
  - Friend search, send/accept/decline friend requests
- **Personal & Group Chat**
  - 1-on-1 direct messaging and group chats
  - Unread message count badges & Read Receipts (`✓` / `✓✓`)
  - Voice Messages (Audio Notes), Message Reply & Soft-Delete
  - Share images, videos, and files with automatic MIME validation
- **Voice & Video Calls**
  - WebRTC peer-to-peer audio/video calling with SQLite-backed HTTP signaling (STUN/TURN configurable in `config/config.php`)
- **Admin Dashboard (Admin Only)**
  - Default Main Admin: `nms` (`09968987800`)
  - Live KPI stats, user list with search/filter, Ban / Unban, Kick (force logout), Create User, Role management, Password Reset, Create Group (any users), Group member Kick/Add, Post & Story moderation, Call history, Broadcast announcements, and Audit Logs

## Quick Setup

1. Upload the project files to a PHP 8+ Apache server with `pdo_sqlite` enabled.
2. Ensure `storage/` and `uploads/` are writable by PHP.
3. Visit `/install.php` once to initialize `storage/nms.sqlite` (WAL mode enabled) and seed the default main admin account.
4. Direct HTTP access to `storage/*.sqlite`, `config/`, and `src/` is blocked via `.htaccess`.
