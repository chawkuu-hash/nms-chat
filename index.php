<?php
$nmsScheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$nmsHost = $_SERVER['HTTP_HOST'] ?? 'fgk.ije.mybluehost.me';
$nmsBaseHref = htmlspecialchars($nmsScheme . '://' . $nmsHost . '/image/nms/', ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <base href="<?= $nmsBaseHref ?>">
    <title>NMS — Social, Chat &amp; Call</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Myanmar:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/app.css?v=4">
</head>
<body>
    <!-- Toast Container -->
    <div id="toast-container" class="toast-container" aria-live="polite"></div>

    <!-- ==================== AUTH VIEW ==================== -->
    <div id="auth-view" class="auth-wrapper">
        <div class="auth-backdrop"></div>
        <div class="auth-card">
            <div class="brand">
                <div class="brand-mark">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                </div>
                <h1 class="brand-logo">NMS</h1>
                <p class="brand-sub">Connect, Share Stories, Chat &amp; Call</p>
            </div>

            <div class="auth-tabs" role="tablist">
                <button type="button" id="tab-login" class="tab-btn active" onclick="switchAuthTab('login')">Login</button>
                <button type="button" id="tab-register" class="tab-btn" onclick="switchAuthTab('register')">Sign Up</button>
            </div>

            <!-- Login Form: Phone no. & Password only -->
            <form id="login-form" class="auth-form" onsubmit="handleLogin(event)">
                <div class="field">
                    <label for="login-phone">Phone No.</label>
                    <div class="input-wrap">
                        <span class="input-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                        </span>
                        <input type="tel" id="login-phone" placeholder="09xxxxxxxxx" autocomplete="tel" required>
                    </div>
                </div>
                <div class="field">
                    <label for="login-password">Password</label>
                    <div class="input-wrap">
                        <span class="input-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        </span>
                        <input type="password" id="login-password" placeholder="Enter your password" autocomplete="current-password" required>
                        <button type="button" class="icon-toggle" onclick="togglePasswordVisibility('login-password', this)" aria-label="Toggle password">👁</button>
                    </div>
                </div>
                <button type="submit" id="btn-login-submit" class="btn primary lg full">Sign In</button>
            </form>

            <!-- Sign Up Form: User name, Phone no., Password only -->
            <form id="register-form" class="auth-form hidden" onsubmit="handleRegister(event)">
                <div class="field">
                    <label for="reg-username">User Name</label>
                    <div class="input-wrap">
                        <span class="input-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        </span>
                        <input type="text" id="reg-username" placeholder="Your display name" autocomplete="name" required>
                    </div>
                </div>
                <div class="field">
                    <label for="reg-phone">Phone No.</label>
                    <div class="input-wrap">
                        <span class="input-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                        </span>
                        <input type="tel" id="reg-phone" placeholder="09xxxxxxxxx" autocomplete="tel" required>
                    </div>
                </div>
                <div class="field">
                    <label for="reg-password">Password</label>
                    <div class="input-wrap">
                        <span class="input-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        </span>
                        <input type="password" id="reg-password" placeholder="At least 6 characters" autocomplete="new-password" required minlength="6">
                        <button type="button" class="icon-toggle" onclick="togglePasswordVisibility('reg-password', this)" aria-label="Toggle password">👁</button>
                    </div>
                </div>
                <button type="submit" id="btn-register-submit" class="btn primary lg full">Create Account</button>
            </form>

            <div id="auth-error" class="error-msg hidden"></div>
        </div>
    </div>

    <!-- ==================== MAIN APP SHELL ==================== -->
    <div id="app-view" class="app-shell hidden">
        <!-- Sticky Topbar -->
        <header class="topbar">
            <div class="topbar-inner">
                <div class="topbar-left">
                    <div class="brand-inline" onclick="switchTab('feed')">
                        <span class="brand-mark-sm">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                        </span>
                        <span class="logo-sm">NMS</span>
                    </div>
                    <nav class="nav-links" aria-label="Primary Navigation">
                        <button class="nav-btn active" data-tab="feed" onclick="switchTab('feed')">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                            <span>Feed</span>
                        </button>
                        <button class="nav-btn" data-tab="chat" onclick="switchTab('chat')">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                            <span>Chat</span>
                            <span id="chat-unread-badge" class="unread-badge hidden">0</span>
                        </button>
                        <button class="nav-btn" data-tab="friends" onclick="switchTab('friends')">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                            <span>Friends</span>
                            <span id="friends-req-badge" class="nav-dot hidden"></span>
                        </button>
                        <button class="nav-btn" data-tab="profile" onclick="openProfile(currentUser.id)">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            <span>Profile</span>
                        </button>
                        <button id="nav-admin-btn" class="nav-btn admin-nav-btn hidden" data-tab="admin" onclick="switchTab('admin')">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                            <span>Admin</span>
                        </button>
                    </nav>
                </div>

                <div class="topbar-right">
                    <button type="button" class="user-pill" onclick="openProfile(currentUser.id)">
                        <img id="top-avatar" src="" alt="" class="avatar-xs hidden">
                        <span id="top-username">User</span>
                        <span id="top-admin-tag" class="badge admin hidden">ADMIN</span>
                    </button>
                    <button type="button" class="btn ghost sm icon-text" onclick="handleLogout()" title="Logout">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                        <span class="hide-sm">Logout</span>
                    </button>
                </div>
            </div>
        </header>

        <main class="main-content">
            <!-- ==================== FEED & STORIES TAB ==================== -->
            <section id="tab-feed" class="tab-panel feed-container">
                <!-- Stories Strip -->
                <div class="card stories-card">
                    <div class="section-head">
                        <h3>Stories</h3>
                        <span class="muted xs">24h updates</span>
                    </div>
                    <div id="stories-list" class="stories-scroll"></div>
                </div>

                <!-- Post Composer -->
                <div class="card composer-card">
                    <div class="composer-top">
                        <img id="composer-avatar" src="" alt="" class="avatar-sm">
                        <textarea id="feed-post-text" rows="2" placeholder="What's on your mind? Share text, a photo, or both..."></textarea>
                    </div>
                    <div id="feed-img-preview-wrap" class="upload-preview hidden">
                        <img id="feed-img-preview" src="" alt="preview">
                        <button type="button" class="preview-remove" onclick="clearFilePreview('feed-post-image', 'feed-img-preview-wrap', 'feed-img-name')">✕</button>
                    </div>
                    <div class="composer-actions">
                        <label class="btn soft sm file-label">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                            <span>Photo</span>
                            <input type="file" id="feed-post-image" accept="image/*" hidden onchange="handleImagePreview(this, 'feed-img-preview', 'feed-img-preview-wrap', 'feed-img-name')">
                        </label>
                        <span id="feed-img-name" class="muted xs truncate"></span>
                        <button type="button" id="btn-feed-post" class="btn primary sm" onclick="createPost('feed')">Publish Post</button>
                    </div>
                </div>

                <!-- Feed Posts -->
                <div id="feed-posts" class="posts-list"></div>
            </section>

            <!-- ==================== CHAT TAB ==================== -->
            <section id="tab-chat" class="tab-panel hidden">
                <div id="chat-layout" class="chat-layout card">
                    <aside class="chat-sidebar">
                        <div class="chat-sidebar-head">
                            <h3>Messages</h3>
                            <button type="button" class="btn primary xs" onclick="openGroupModal()">+ Group</button>
                        </div>
                        <div class="chat-search-box">
                            <input type="search" id="chat-conv-search" placeholder="Search conversations..." oninput="filterConversations()">
                        </div>
                        <div id="conversations-list" class="conv-list"></div>
                    </aside>

                    <div class="chat-main">
                        <div id="chat-empty" class="chat-empty">
                            <div class="empty-icon">💬</div>
                            <h4>Select a conversation</h4>
                            <p class="muted sm">Choose a chat from the sidebar or start a new conversation from Friends.</p>
                        </div>

                        <div id="chat-active" class="chat-active hidden">
                            <div class="chat-header">
                                <div class="chat-header-left">
                                    <button type="button" class="btn ghost xs mobile-only" onclick="closeMobileChat()">←</button>
                                    <img id="chat-peer-avatar" src="" alt="" class="avatar-sm">
                                    <div class="chat-peer">
                                        <strong id="chat-title">Chat</strong>
                                        <span id="chat-subtitle" class="muted xs"></span>
                                    </div>
                                </div>
                                <div class="call-actions">
                                    <button type="button" class="btn soft sm icon-text" onclick="startCall('voice')" title="Voice Call">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                                        <span class="hide-sm">Voice</span>
                                    </button>
                                    <button type="button" class="btn primary sm icon-text" onclick="startCall('video')" title="Video Call">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>
                                        <span class="hide-sm">Video</span>
                                    </button>
                                </div>
                            </div>

                            <div id="messages-box" class="messages-box"></div>

                            <div id="chat-reply-bar" class="chat-reply-bar hidden">
                                <div class="reply-bar-info">
                                    <span class="xs" style="font-weight:700;color:var(--primary);" id="reply-bar-sender">Replying</span>
                                    <span class="xs muted truncate" id="reply-bar-preview"></span>
                                </div>
                                <button type="button" class="btn ghost xs" onclick="clearReplyTo()">✕</button>
                            </div>

                            <div id="chat-attach-bar" class="chat-attach-bar hidden">
                                <span id="chat-file-name" class="sm truncate"></span>
                                <button type="button" class="btn ghost xs" onclick="clearChatFile()">✕</button>
                            </div>

                            <div id="voice-rec-bar" class="voice-rec-bar hidden">
                                <div class="voice-rec-status">
                                    <span class="rec-dot"></span>
                                    <strong>Recording Voice Note</strong>
                                    <span id="voice-rec-timer" class="sm">00:00</span>
                                </div>
                                <div class="voice-rec-actions">
                                    <button type="button" class="btn ghost xs" onclick="cancelVoiceRecording()">Cancel</button>
                                    <button type="button" class="btn primary xs" onclick="stopAndSendVoice()">Send Voice ➤</button>
                                </div>
                            </div>

                            <form id="chat-input-form" class="chat-input-bar" onsubmit="sendMessage(event)">
                                <label class="btn soft sm icon-only file-label" title="Share Image, Video, or File">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
                                    <input type="file" id="chat-file" hidden onchange="handleChatFileSelect(this)">
                                </label>
                                <button type="button" class="btn soft sm icon-only" onclick="startVoiceRecording()" title="Record Voice Note">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>
                                </button>
                                <input type="text" id="chat-text" placeholder="Write a message..." autocomplete="off">
                                <button type="submit" id="btn-chat-send" class="btn primary sm">Send</button>
                            </form>
                        </div>
                    </div>
                </div>
            </section>

            <!-- ==================== FRIENDS TAB ==================== -->
            <section id="tab-friends" class="tab-panel feed-container hidden">
                <div class="card">
                    <div class="section-head">
                        <h3>Find Friends</h3>
                        <span class="muted xs">Search by name or phone</span>
                    </div>
                    <form class="search-row" onsubmit="event.preventDefault(); searchUsers();">
                        <input type="search" id="friend-search-q" placeholder="Enter username or phone number...">
                        <button type="submit" class="btn primary sm">Search</button>
                    </form>
                    <div id="search-results" class="user-list"></div>
                </div>

                <div class="card">
                    <div class="section-head">
                        <h3>Friend Requests</h3>
                        <span id="incoming-count" class="badge neutral">0</span>
                    </div>
                    <div id="incoming-requests" class="user-list"></div>
                </div>

                <div class="card">
                    <div class="section-head">
                        <h3>My Friends</h3>
                        <span id="friends-count" class="badge neutral">0</span>
                    </div>
                    <div id="friends-list" class="user-list"></div>
                </div>
            </section>

            <!-- ==================== PROFILE TAB ==================== -->
            <section id="tab-profile" class="tab-panel feed-container hidden">
                <div class="card profile-card">
                    <div class="profile-cover"></div>
                    <div class="profile-body">
                        <div class="profile-avatar-wrap">
                            <img id="profile-avatar" src="" alt="" class="avatar-xl">
                            <label id="avatar-upload-btn" class="avatar-edit-fab hidden" title="Change Profile Photo">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                                <input type="file" id="avatar-input" accept="image/*" hidden onchange="uploadAvatar(this)">
                            </label>
                        </div>
                        <div class="profile-info">
                            <div class="profile-title-row">
                                <h2 id="profile-name">User</h2>
                                <span id="profile-role-badge" class="badge admin hidden">ADMIN</span>
                            </div>
                            <p id="profile-phone" class="muted sm"></p>
                            <p id="profile-bio" class="profile-bio"></p>
                            <div class="profile-stats">
                                <div class="pstat"><strong id="profile-posts-count">0</strong><span>Posts</span></div>
                                <div class="pstat"><strong id="profile-friends-count">0</strong><span>Friends</span></div>
                            </div>
                            <div id="profile-actions" class="profile-actions"></div>
                        </div>
                    </div>
                </div>

                <div id="profile-composer" class="card composer-card hidden">
                    <div class="section-head">
                        <h3>Post to Your Profile</h3>
                    </div>
                    <textarea id="profile-post-text" rows="2" placeholder="Write text, attach a photo, or share both..."></textarea>
                    <div id="profile-img-preview-wrap" class="upload-preview hidden">
                        <img id="profile-img-preview" src="" alt="preview">
                        <button type="button" class="preview-remove" onclick="clearFilePreview('profile-post-image', 'profile-img-preview-wrap', 'profile-img-name')">✕</button>
                    </div>
                    <div class="composer-actions">
                        <label class="btn soft sm file-label">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                            <span>Photo</span>
                            <input type="file" id="profile-post-image" accept="image/*" hidden onchange="handleImagePreview(this, 'profile-img-preview', 'profile-img-preview-wrap', 'profile-img-name')">
                        </label>
                        <span id="profile-img-name" class="muted xs truncate"></span>
                        <button type="button" id="btn-profile-post" class="btn primary sm" onclick="createPost('profile')">Publish Post</button>
                    </div>
                </div>

                <div id="profile-posts" class="posts-list"></div>
            </section>

            <!-- ==================== ADMIN DASHBOARD TAB (Admin Only) ==================== -->
            <section id="tab-admin" class="tab-panel hidden">
                <div class="admin-banner card">
                    <div>
                        <div class="admin-eyebrow">MAIN CONTROL CENTER</div>
                        <h2>NMS Admin Dashboard</h2>
                        <p class="muted sm">Manage users, bans, kicks, groups, content moderation, calls &amp; audit logs</p>
                    </div>
                    <div class="admin-banner-actions">
                        <button type="button" class="btn primary sm" onclick="openModal('admin-create-user-modal')">+ Create User</button>
                        <button type="button" class="btn soft sm" onclick="loadAdminDashboard()">↻ Refresh</button>
                    </div>
                </div>

                <!-- KPI Stats Grid -->
                <div id="admin-stats" class="stats-grid"></div>

                <!-- Admin Sub-Navigation -->
                <div class="admin-subtabs" role="tablist">
                    <button type="button" class="subtab-btn active" data-subtab="users" onclick="switchAdminSubtab('users')">👥 Users</button>
                    <button type="button" class="subtab-btn" data-subtab="groups" onclick="switchAdminSubtab('groups')">💬 Groups &amp; Create</button>
                    <button type="button" class="subtab-btn" data-subtab="content" onclick="switchAdminSubtab('content')">📝 Posts &amp; Stories</button>
                    <button type="button" class="subtab-btn" data-subtab="activity" onclick="switchAdminSubtab('activity')">📞 Calls &amp; Logs</button>
                    <button type="button" class="subtab-btn" data-subtab="broadcast" onclick="switchAdminSubtab('broadcast')">📢 Broadcast</button>
                </div>

                <!-- Subtab: Users -->
                <div id="admin-sub-users" class="admin-subpanel">
                    <div class="card">
                        <div class="admin-toolbar">
                            <input type="search" id="admin-user-search" placeholder="Search users by name or phone..." oninput="debounceAdminLoad()">
                            <select id="admin-user-filter" onchange="loadAdminDashboard()">
                                <option value="all">All Users</option>
                                <option value="active">Active Only</option>
                                <option value="banned">Banned Only</option>
                                <option value="admin">Admins Only</option>
                            </select>
                        </div>
                        <div id="admin-users-list" class="admin-list"></div>
                    </div>
                </div>

                <!-- Subtab: Groups & Create Group -->
                <div id="admin-sub-groups" class="admin-subpanel hidden">
                    <div class="card">
                        <div class="section-head">
                            <h3>Create New Group</h3>
                            <div class="admin-banner-actions">
                                <button type="button" class="btn ghost xs" onclick="toggleAllAdminGroupUsers(true)">Select All</button>
                                <button type="button" class="btn ghost xs" onclick="toggleAllAdminGroupUsers(false)">Clear</button>
                            </div>
                        </div>
                        <div class="admin-form-grid">
                            <input type="text" id="admin-group-title" placeholder="Enter group name...">
                            <div id="admin-group-user-picks" class="group-members-list"></div>
                            <div>
                                <button type="button" class="btn primary sm" onclick="adminCreateGroup()">+ Create Group</button>
                            </div>
                        </div>
                    </div>
                    <div class="card">
                        <div class="section-head">
                            <h3>All Groups</h3>
                            <span id="admin-groups-count" class="badge neutral">0</span>
                        </div>
                        <div id="admin-groups-list" class="admin-list"></div>
                    </div>
                </div>

                <!-- Subtab: Posts & Stories Moderation -->
                <div id="admin-sub-content" class="admin-subpanel hidden">
                    <div class="card">
                        <div class="section-head"><h3>Recent Posts</h3></div>
                        <div id="admin-posts-list" class="admin-list"></div>
                    </div>
                    <div class="card">
                        <div class="section-head"><h3>Active Stories (24h)</h3></div>
                        <div id="admin-stories-list" class="admin-list"></div>
                    </div>
                </div>

                <!-- Subtab: Calls & Audit Logs -->
                <div id="admin-sub-activity" class="admin-subpanel hidden">
                    <div class="card">
                        <div class="section-head"><h3>Recent Voice &amp; Video Calls</h3></div>
                        <div id="admin-calls-list" class="admin-list"></div>
                    </div>
                    <div class="card">
                        <div class="section-head"><h3>Admin Action Logs</h3></div>
                        <div id="admin-logs-list" class="admin-list"></div>
                    </div>
                </div>

                <!-- Subtab: Broadcast -->
                <div id="admin-sub-broadcast" class="admin-subpanel hidden">
                    <div class="card">
                        <div class="section-head"><h3>Send Announcement / Broadcast</h3></div>
                        <div class="admin-form-grid">
                            <select id="admin-broadcast-mode">
                                <option value="groups">Send message to ALL Group Chats</option>
                                <option value="post">Publish as Admin Announcement Post</option>
                            </select>
                            <textarea id="admin-broadcast-text" rows="3" placeholder="Write announcement message..."></textarea>
                            <div>
                                <button type="button" class="btn primary sm" onclick="adminSendBroadcast()">📢 Send Broadcast</button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <!-- Mobile Bottom Navigation -->
        <nav class="mobile-bottom-nav" aria-label="Mobile Navigation">
            <button class="mnav-btn active" data-tab="feed" onclick="switchTab('feed')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>
                <span>Feed</span>
            </button>
            <button class="mnav-btn" data-tab="chat" onclick="switchTab('chat')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                <span>Chat</span>
                <span id="mchat-unread-badge" class="unread-badge m-badge hidden">0</span>
            </button>
            <button class="mnav-btn" data-tab="friends" onclick="switchTab('friends')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                <span>Friends</span>
            </button>
            <button class="mnav-btn" data-tab="profile" onclick="openProfile(currentUser.id)">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                <span>Profile</span>
            </button>
            <button id="mnav-admin-btn" class="mnav-btn admin-nav-btn hidden" data-tab="admin" onclick="switchTab('admin')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                <span>Admin</span>
            </button>
        </nav>
    </div>

    <!-- ==================== MODALS ==================== -->

    <!-- Story Upload Modal -->
    <div id="story-modal" class="modal hidden" onclick="backdropClose(event, 'story-modal')">
        <div class="modal-card">
            <div class="modal-head">
                <h3>Add Story (24h)</h3>
                <button type="button" class="btn ghost xs" onclick="closeModal('story-modal')">✕</button>
            </div>
            <div class="field">
                <label for="story-caption">Caption or Text Story</label>
                <input type="text" id="story-caption" placeholder="Say something...">
            </div>
            <label class="btn soft sm file-label full-center">
                📷 Choose Image or Video
                <input type="file" id="story-media" accept="image/*,video/*" hidden onchange="previewFileLabel(this, 'story-file-name')">
            </label>
            <span id="story-file-name" class="muted xs"></span>
            <button type="button" class="btn primary full" onclick="submitStory()">Publish Story</button>
        </div>
    </div>

    <!-- Story Viewer Modal -->
    <div id="story-viewer-modal" class="modal modal-dark hidden" onclick="backdropClose(event, 'story-viewer-modal')">
        <div class="modal-card story-viewer-card">
            <div class="story-progress"><div class="story-progress-fill"></div></div>
            <div class="modal-head">
                <div class="sv-user">
                    <img id="sv-avatar" src="" alt="" class="avatar-xs">
                    <div>
                        <strong id="sv-author">Story</strong>
                        <div id="sv-meta" class="xs" style="opacity:.75;"></div>
                    </div>
                </div>
                <button type="button" class="btn ghost xs" onclick="closeModal('story-viewer-modal')">✕</button>
            </div>
            <div id="sv-body" class="sv-body"></div>
            <p id="sv-caption" class="sv-caption"></p>
        </div>
    </div>

    <!-- Group Chat Modal -->
    <div id="group-modal" class="modal hidden" onclick="backdropClose(event, 'group-modal')">
        <div class="modal-card">
            <div class="modal-head">
                <h3>Create Group Chat</h3>
                <button type="button" class="btn ghost xs" onclick="closeModal('group-modal')">✕</button>
            </div>
            <input type="text" id="group-title" placeholder="Group name...">
            <div id="group-members-select" class="group-members-list"></div>
            <button type="button" class="btn primary full" onclick="createGroupChat()">Create Group</button>
        </div>
    </div>

    <!-- Edit Profile Modal -->
    <div id="edit-profile-modal" class="modal hidden" onclick="backdropClose(event, 'edit-profile-modal')">
        <div class="modal-card">
            <div class="modal-head">
                <h3>Edit Profile</h3>
                <button type="button" class="btn ghost xs" onclick="closeModal('edit-profile-modal')">✕</button>
            </div>
            <div class="field">
                <label for="ep-username">Display Name</label>
                <input type="text" id="ep-username" placeholder="Your name">
            </div>
            <div class="field">
                <label for="ep-bio">Bio</label>
                <textarea id="ep-bio" rows="3" placeholder="Tell people about yourself..."></textarea>
            </div>
            <button type="button" class="btn primary full" onclick="submitEditProfile()">Save Changes</button>
        </div>
    </div>

    <!-- Change Password Modal -->
    <div id="change-password-modal" class="modal hidden" onclick="backdropClose(event, 'change-password-modal')">
        <div class="modal-card">
            <div class="modal-head">
                <h3>Change Password</h3>
                <button type="button" class="btn ghost xs" onclick="closeModal('change-password-modal')">✕</button>
            </div>
            <div class="field">
                <label for="cp-current">Current Password</label>
                <input type="password" id="cp-current" placeholder="Current password">
            </div>
            <div class="field">
                <label for="cp-new">New Password</label>
                <input type="password" id="cp-new" placeholder="At least 6 characters">
            </div>
            <button type="button" class="btn primary full" onclick="submitChangePassword()">Update Password</button>
        </div>
    </div>

    <!-- Admin Create User Modal -->
    <div id="admin-create-user-modal" class="modal hidden" onclick="backdropClose(event, 'admin-create-user-modal')">
        <div class="modal-card">
            <div class="modal-head">
                <h3>Create User Account</h3>
                <button type="button" class="btn ghost xs" onclick="closeModal('admin-create-user-modal')">✕</button>
            </div>
            <div class="field">
                <label for="acu-username">User Name</label>
                <input type="text" id="acu-username" placeholder="Display name">
            </div>
            <div class="field">
                <label for="acu-phone">Phone No.</label>
                <input type="tel" id="acu-phone" placeholder="09xxxxxxxxx">
            </div>
            <div class="field">
                <label for="acu-password">Password</label>
                <input type="password" id="acu-password" placeholder="Min 6 characters">
            </div>
            <div class="field">
                <label for="acu-role">Role</label>
                <select id="acu-role">
                    <option value="user">Normal User</option>
                    <option value="admin">Admin</option>
                </select>
            </div>
            <button type="button" class="btn primary full" onclick="adminSubmitCreateUser()">Create User</button>
        </div>
    </div>

    <!-- Reusable Input / Confirm Dialog Modal -->
    <div id="dialog-modal" class="modal hidden" onclick="backdropClose(event, 'dialog-modal')">
        <div class="modal-card">
            <div class="modal-head">
                <h3 id="dialog-title">Confirm</h3>
                <button type="button" class="btn ghost xs" onclick="closeModal('dialog-modal')">✕</button>
            </div>
            <p id="dialog-message" class="sm muted" style="margin:0;"></p>
            <input type="text" id="dialog-input" class="hidden" placeholder="">
            <div class="modal-footer">
                <button type="button" class="btn ghost sm" onclick="closeModal('dialog-modal')">Cancel</button>
                <button type="button" id="dialog-confirm-btn" class="btn primary sm">Confirm</button>
            </div>
        </div>
    </div>

    <!-- Image Lightbox Modal -->
    <div id="lightbox-modal" class="modal modal-dark hidden" onclick="closeModal('lightbox-modal')">
        <img id="lightbox-img" src="" alt="Full view" class="lightbox-img">
    </div>

    <!-- Call Modal (WebRTC Voice / Video) -->
    <div id="call-modal" class="modal modal-dark hidden">
        <div class="modal-card call-card">
            <div class="modal-head">
                <div>
                    <strong id="call-status-title">Calling...</strong>
                    <div id="call-timer" class="xs" style="opacity:.75;">00:00</div>
                </div>
                <span id="call-type-badge" class="badge main">VOICE</span>
            </div>
            <div class="video-stage">
                <video id="remote-video" autoplay playsinline></video>
                <video id="local-video" autoplay playsinline muted></video>
            </div>
            <div id="call-controls" class="call-controls">
                <button type="button" id="btn-mute-mic" class="btn call-btn hidden" onclick="toggleMuteMic()" title="Mute / Unmute">🎙️</button>
                <button type="button" id="btn-toggle-cam" class="btn call-btn hidden" onclick="toggleCamera()" title="Camera On / Off">📷</button>
                <button type="button" id="btn-accept-call" class="btn success hidden" onclick="acceptIncomingCall()">Accept</button>
                <button type="button" id="btn-reject-call" class="btn danger hidden" onclick="rejectIncomingCall()">Decline</button>
                <button type="button" id="btn-end-call" class="btn danger" onclick="endActiveCall()">End Call</button>
            </div>
        </div>
    </div>

    <script src="assets/js/app.js?v=6"></script>
</body>
</html>
