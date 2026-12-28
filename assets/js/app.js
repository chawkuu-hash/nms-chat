const API_BASE = 'api';
let authToken = localStorage.getItem('nms_token') || '';
let currentUser = null;
let activeConvId = null;
let lastMsgId = 0;
let chatPollTimer = null;
let incomingCallTimer = null;
let conversationsCache = [];
let viewingProfileId = null;

// WebRTC state
let pc = null;
let localStream = null;
let activeCall = null;
let lastSignalId = 0;
let callSignalTimer = null;
let callTimerInterval = null;
let callSeconds = 0;
let micMuted = false;
let camOff = false;

const DEFAULT_AVATAR = 'data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80"><rect width="80" height="80" fill="%23dbeafe"/><text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" fill="%232563eb" font-size="30" font-weight="700" font-family="sans-serif">N</text></svg>';

/* ==================== CORE HELPERS ==================== */
async function api(path, options = {}) {
    const headers = options.headers || {};
    if (authToken) headers['Authorization'] = `Bearer ${authToken}`;
    if (options.body && !(options.body instanceof FormData) && !headers['Content-Type']) {
        headers['Content-Type'] = 'application/json';
    }
    const res = await fetch(`${API_BASE}${path}`, { ...options, headers });
    const json = await res.json();
    if (!json.ok) throw new Error(json.error || 'Request failed');
    return json.data;
}

function esc(str) {
    const d = document.createElement('div');
    d.textContent = str ?? '';
    return d.innerHTML;
}

function showToast(message, type = 'info') {
    const container = document.getElementById('toast-container');
    if (!container) return;
    const el = document.createElement('div');
    el.className = `toast ${type}`;
    const icon = type === 'success' ? '✓' : (type === 'error' ? '✕' : (type === 'warn' ? '!' : '•'));
    el.innerHTML = `<span>${icon}</span><span>${esc(message)}</span>`;
    container.appendChild(el);
    setTimeout(() => {
        el.style.opacity = '0';
        el.style.transform = 'translateY(-6px)';
        el.style.transition = 'all 0.2s ease';
        setTimeout(() => el.remove(), 220);
    }, 3200);
}

function openModal(id) {
    document.getElementById(id)?.classList.remove('hidden');
}

function closeModal(id) {
    document.getElementById(id)?.classList.add('hidden');
}

function backdropClose(e, id) {
    if (e.target.id === id) closeModal(id);
}

function openLightbox(src) {
    document.getElementById('lightbox-img').src = src;
    openModal('lightbox-modal');
}

let dialogResolver = null;
function openDialog({ title, message = '', confirmText = 'Confirm', danger = false, input = false, inputPlaceholder = '', inputDefault = '', inputType = 'text' }) {
    return new Promise((resolve) => {
        dialogResolver = resolve;
        document.getElementById('dialog-title').textContent = title;
        document.getElementById('dialog-message').textContent = message;
        const inp = document.getElementById('dialog-input');
        inp.type = inputType;
        inp.value = inputDefault;
        inp.placeholder = inputPlaceholder;
        inp.classList.toggle('hidden', !input);

        const btn = document.getElementById('dialog-confirm-btn');
        btn.textContent = confirmText;
        btn.className = `btn ${danger ? 'danger' : 'primary'} sm`;
        btn.onclick = () => {
            const val = input ? inp.value : true;
            closeModal('dialog-modal');
            if (dialogResolver) {
                const r = dialogResolver;
                dialogResolver = null;
                r(val);
            }
        };
        openModal('dialog-modal');
        if (input) setTimeout(() => inp.focus(), 60);
    });
}

// Cancel dialog if closed via cancel/backdrop
const _origCloseModal = closeModal;
closeModal = function (id) {
    _origCloseModal(id);
    if (id === 'dialog-modal' && dialogResolver) {
        const r = dialogResolver;
        dialogResolver = null;
        r(null);
    }
};

function timeAgo(isoStr) {
    if (!isoStr) return '';
    const d = new Date(isoStr.replace(' ', 'T') + 'Z');
    if (isNaN(d.getTime())) return isoStr;
    const diff = Math.floor((Date.now() - d.getTime()) / 1000);
    if (diff < 60) return 'Just now';
    if (diff < 3600) return `${Math.floor(diff / 60)}m ago`;
    if (diff < 86400) return `${Math.floor(diff / 3600)}h ago`;
    if (diff < 604800) return `${Math.floor(diff / 86400)}d ago`;
    return d.toLocaleDateString();
}

function formatBytes(bytes) {
    if (!bytes) return '0 B';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1048576) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / 1048576).toFixed(2)} MB`;
}

function previewFileLabel(input, targetId) {
    const el = document.getElementById(targetId);
    if (el) el.textContent = input.files[0] ? input.files[0].name : '';
}

function handleImagePreview(input, imgId, wrapId, nameId) {
    const file = input.files[0];
    const wrap = document.getElementById(wrapId);
    const nameEl = document.getElementById(nameId);
    if (!file) {
        wrap.classList.add('hidden');
        if (nameEl) nameEl.textContent = '';
        return;
    }
    if (nameEl) nameEl.textContent = file.name;
    const reader = new FileReader();
    reader.onload = (e) => {
        document.getElementById(imgId).src = e.target.result;
        wrap.classList.remove('hidden');
    };
    reader.readAsDataURL(file);
}

function clearFilePreview(inputId, wrapId, nameId) {
    const inp = document.getElementById(inputId);
    if (inp) inp.value = '';
    document.getElementById(wrapId)?.classList.add('hidden');
    const nameEl = document.getElementById(nameId);
    if (nameEl) nameEl.textContent = '';
}

function togglePasswordVisibility(inputId, btn) {
    const inp = document.getElementById(inputId);
    if (!inp) return;
    inp.type = inp.type === 'password' ? 'text' : 'password';
    btn.style.opacity = inp.type === 'text' ? '1' : '0.6';
}

/* ==================== AUTH ==================== */
function switchAuthTab(tab) {
    document.getElementById('tab-login').classList.toggle('active', tab === 'login');
    document.getElementById('tab-register').classList.toggle('active', tab === 'register');
    document.getElementById('login-form').classList.toggle('hidden', tab !== 'login');
    document.getElementById('register-form').classList.toggle('hidden', tab !== 'register');
    document.getElementById('auth-error').classList.add('hidden');
}

function showAuthError(msg) {
    const el = document.getElementById('auth-error');
    el.textContent = msg;
    el.classList.remove('hidden');
}

async function handleLogin(e) {
    e.preventDefault();
    const btn = document.getElementById('btn-login-submit');
    btn.disabled = true;
    btn.textContent = 'Signing in...';
    try {
        const data = await api('/auth/login', {
            method: 'POST',
            body: JSON.stringify({
                phone: document.getElementById('login-phone').value,
                password: document.getElementById('login-password').value,
            }),
        });
        setSession(data.token, data.user);
        showToast(`Welcome back, ${data.user.username}!`, 'success');
    } catch (err) {
        showAuthError(err.message);
    } finally {
        btn.disabled = false;
        btn.textContent = 'Sign In';
    }
}

async function handleRegister(e) {
    e.preventDefault();
    const btn = document.getElementById('btn-register-submit');
    btn.disabled = true;
    btn.textContent = 'Creating account...';
    try {
        const data = await api('/auth/register', {
            method: 'POST',
            body: JSON.stringify({
                username: document.getElementById('reg-username').value,
                phone: document.getElementById('reg-phone').value,
                password: document.getElementById('reg-password').value,
            }),
        });
        setSession(data.token, data.user);
        showToast(`Account created! Welcome, ${data.user.username}`, 'success');
    } catch (err) {
        showAuthError(err.message);
    } finally {
        btn.disabled = false;
        btn.textContent = 'Create Account';
    }
}

async function handleLogout() {
    try { await api('/auth/logout', { method: 'POST' }); } catch (_) {}
    localStorage.removeItem('nms_token');
    authToken = '';
    currentUser = null;
    activeConvId = null;
    clearInterval(chatPollTimer);
    clearInterval(incomingCallTimer);
    document.getElementById('nav-admin-btn')?.classList.add('hidden');
    document.getElementById('mnav-admin-btn')?.classList.add('hidden');
    document.getElementById('app-view').classList.add('hidden');
    document.getElementById('auth-view').classList.remove('hidden');
    showToast('Signed out', 'info');
}

function setSession(token, user) {
    authToken = token;
    localStorage.setItem('nms_token', token);
    currentUser = user;
    document.getElementById('auth-view').classList.add('hidden');
    document.getElementById('app-view').classList.remove('hidden');
    updateTopUser();

    // Show Admin Dashboard buttons ONLY for Admin accounts
    const isAdmin = !!currentUser.is_admin;
    document.getElementById('nav-admin-btn')?.classList.toggle('hidden', !isAdmin);
    document.getElementById('mnav-admin-btn')?.classList.toggle('hidden', !isAdmin);

    switchTab(isAdmin ? 'admin' : 'feed');
    refreshFriendRequestDot();
    startIncomingCallPoller();
}

function updateTopUser() {
    document.getElementById('top-username').textContent = currentUser.username;
    document.getElementById('top-admin-tag')?.classList.toggle('hidden', !currentUser.is_admin);
    const av = document.getElementById('top-avatar');
    av.src = currentUser.avatar_url || DEFAULT_AVATAR;
    av.classList.remove('hidden');
    const compAv = document.getElementById('composer-avatar');
    if (compAv) compAv.src = currentUser.avatar_url || DEFAULT_AVATAR;
}

function switchTab(tab) {
    if (tab === 'admin' && (!currentUser || !currentUser.is_admin)) {
        tab = 'feed';
    }
    document.querySelectorAll('.nav-btn, .mnav-btn').forEach(b => b.classList.toggle('active', b.dataset.tab === tab));
    document.querySelectorAll('.tab-panel').forEach(p => p.classList.add('hidden'));
    document.getElementById(`tab-${tab}`)?.classList.remove('hidden');

    if (tab === 'feed') {
        loadStories();
        loadFeedPosts();
    } else if (tab === 'chat') {
        loadConversations();
    } else if (tab === 'friends') {
        loadFriends();
    } else if (tab === 'admin') {
        loadAdminDashboard();
    }
}

async function refreshFriendRequestDot() {
    try {
        const data = await api('/friends');
        const hasPending = (data.incoming_requests || []).length > 0;
        document.getElementById('friends-req-badge')?.classList.toggle('hidden', !hasPending);
    } catch (_) {}
}

/* ==================== STORIES ==================== */
async function loadStories() {
    const data = await api('/stories');
    const box = document.getElementById('stories-list');
    const addHtml = `
        <div class="story-item" onclick="openModal('story-modal')">
            <div class="story-ring add-ring">+</div>
            <span class="story-name">Add Story</span>
        </div>
    `;
    const itemsHtml = data.stories.map(s => `
        <div class="story-item" onclick='viewStory(${JSON.stringify(s).replace(/'/g, "&#39;")})'>
            <div class="story-ring ${s.viewed_by_me ? 'viewed' : ''}">
                <img src="${esc(s.avatar_url || DEFAULT_AVATAR)}" alt="${esc(s.username)}">
            </div>
            <span class="story-name">${esc(s.username)}</span>
        </div>
    `).join('');
    box.innerHTML = addHtml + itemsHtml;
}

async function submitStory() {
    const fd = new FormData();
    fd.append('caption', document.getElementById('story-caption').value);
    const f = document.getElementById('story-media').files[0];
    if (f) fd.append('media', f);
    try {
        await api('/stories', { method: 'POST', body: fd });
        document.getElementById('story-caption').value = '';
        document.getElementById('story-media').value = '';
        document.getElementById('story-file-name').textContent = '';
        closeModal('story-modal');
        showToast('Story published!', 'success');
        loadStories();
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function viewStory(s) {
    document.getElementById('sv-author').textContent = s.username;
    document.getElementById('sv-avatar').src = s.avatar_url || DEFAULT_AVATAR;
    document.getElementById('sv-caption').textContent = s.caption || '';
    document.getElementById('sv-meta').textContent = `${timeAgo(s.created_at)} • ${s.view_count} views`;
    const body = document.getElementById('sv-body');
    if (s.media_type === 'image' && s.media_url) {
        body.innerHTML = `<img src="${esc(s.media_url)}" alt="story">`;
    } else if (s.media_type === 'video' && s.media_url) {
        body.innerHTML = `<video src="${esc(s.media_url)}" controls autoplay></video>`;
    } else {
        body.innerHTML = `<div style="padding:48px 18px;text-align:center;font-size:1.15rem;font-weight:600;background:linear-gradient(135deg,#2563eb,#7c3aed);border-radius:12px;">${esc(s.caption)}</div>`;
        document.getElementById('sv-caption').textContent = '';
    }
    openModal('story-viewer-modal');
    await api(`/stories/${s.id}/view`, { method: 'POST' });
    loadStories();
}

/* ==================== POSTS ==================== */
function renderPosts(posts, containerId) {
    const box = document.getElementById(containerId);
    if (!posts.length) {
        box.innerHTML = '<div class="card empty-state">No posts yet. Share your first update above!</div>';
        return;
    }
    box.innerHTML = posts.map(p => {
        const canDelete = currentUser && (p.user_id === currentUser.id || currentUser.is_admin);
        return `
        <article class="card post-card">
            <div class="post-head">
                <div class="post-head-left" onclick="openProfile(${p.user_id})">
                    <img src="${esc(p.avatar_url || DEFAULT_AVATAR)}" class="avatar-sm" alt="">
                    <div>
                        <div class="post-author">${esc(p.username)}</div>
                        <div class="muted xs">${esc(timeAgo(p.created_at))}</div>
                    </div>
                </div>
                ${canDelete ? `<button type="button" class="btn ghost xs" onclick="deletePost(${p.id}, '${containerId}')" title="Delete post">🗑</button>` : ''}
            </div>
            ${p.content ? `<div class="post-content">${esc(p.content)}</div>` : ''}
            ${p.image_url ? `<img src="${esc(p.image_url)}" class="post-img" alt="post" onclick="openLightbox('${esc(p.image_url)}')">` : ''}
        </article>
    `;
    }).join('');
}

async function loadFeedPosts() {
    const data = await api('/posts?scope=feed');
    renderPosts(data.posts, 'feed-posts');
}

async function createPost(source) {
    const textEl = document.getElementById(`${source}-post-text`);
    const fileEl = document.getElementById(`${source}-post-image`);
    const btn = document.getElementById(`btn-${source}-post`);
    const fd = new FormData();
    fd.append('content', textEl.value);
    if (fileEl.files[0]) fd.append('image', fileEl.files[0]);

    if (btn) { btn.disabled = true; btn.textContent = 'Posting...'; }
    try {
        await api('/posts', { method: 'POST', body: fd });
        textEl.value = '';
        clearFilePreview(`${source}-post-image`, `${source}-img-preview-wrap`, `${source}-img-name`);
        showToast('Post published!', 'success');
        if (source === 'feed') loadFeedPosts();
        else openProfile(currentUser.id);
    } catch (err) {
        showToast(err.message, 'error');
    } finally {
        if (btn) { btn.disabled = false; btn.textContent = 'Publish Post'; }
    }
}

async function deletePost(postId, containerId) {
    const ok = await openDialog({
        title: 'Delete Post',
        message: 'Are you sure you want to permanently delete this post?',
        confirmText: 'Delete',
        danger: true,
    });
    if (!ok) return;
    try {
        await api(`/posts/${postId}`, { method: 'DELETE' });
        showToast('Post deleted', 'info');
        if (containerId === 'feed-posts') loadFeedPosts();
        else openProfile(viewingProfileId || currentUser.id);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

/* ==================== PROFILE ==================== */
async function openProfile(userId) {
    viewingProfileId = userId;
    switchTab('profile');
    const data = await api(`/users/profile?id=${userId}`);
    const u = data.user;
    document.getElementById('profile-name').textContent = u.username;
    document.getElementById('profile-role-badge')?.classList.toggle('hidden', !u.is_admin);
    document.getElementById('profile-phone').textContent = u.phone;
    document.getElementById('profile-bio').textContent = u.bio || 'No bio added yet.';
    document.getElementById('profile-avatar').src = u.avatar_url || DEFAULT_AVATAR;
    document.getElementById('profile-posts-count').textContent = data.post_count;
    document.getElementById('profile-friends-count').textContent = data.friend_count;

    const isSelf = u.id === currentUser.id;
    document.getElementById('avatar-upload-btn').classList.toggle('hidden', !isSelf);
    document.getElementById('profile-composer').classList.toggle('hidden', !isSelf);

    const actions = document.getElementById('profile-actions');
    if (isSelf) {
        actions.innerHTML = `
            <button type="button" class="btn soft sm" onclick="openEditProfileModal()">Edit Profile</button>
            <button type="button" class="btn ghost sm" onclick="openModal('change-password-modal')">Change Password</button>
        `;
    } else {
        let friendBtn = '';
        if (data.friendship_status === 'none') {
            friendBtn = `<button type="button" class="btn primary sm" onclick="sendFriendRequest(${u.id}, true)">+ Add Friend</button>`;
        } else if (data.friendship_status === 'pending_sent') {
            friendBtn = `<button type="button" class="btn ghost sm" disabled>Request Sent</button>`;
        } else if (data.friendship_status === 'pending_received') {
            friendBtn = `<button type="button" class="btn success sm" onclick="respondFriend(${u.id}, 'accept', true)">Accept Friend</button>`;
        } else if (data.friendship_status === 'accepted') {
            friendBtn = `<span class="badge online">✓ Friends</span>`;
        }
        actions.innerHTML = `${friendBtn} <button type="button" class="btn soft sm" onclick="openDirectChat(${u.id})">💬 Message</button>`;
    }

    const postsData = await api(`/posts?scope=profile&user_id=${userId}`);
    renderPosts(postsData.posts, 'profile-posts');
}

async function uploadAvatar(input) {
    if (!input.files[0]) return;
    const fd = new FormData();
    fd.append('avatar', input.files[0]);
    try {
        const data = await api('/users/avatar', { method: 'POST', body: fd });
        currentUser = data.user;
        updateTopUser();
        showToast('Profile photo updated!', 'success');
        openProfile(currentUser.id);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function openEditProfileModal() {
    document.getElementById('ep-username').value = currentUser.username || '';
    document.getElementById('ep-bio').value = currentUser.bio || '';
    openModal('edit-profile-modal');
}

async function submitEditProfile() {
    const username = document.getElementById('ep-username').value.trim();
    const bio = document.getElementById('ep-bio').value.trim();
    try {
        const data = await api('/users/profile', { method: 'POST', body: JSON.stringify({ username, bio }) });
        currentUser = data.user;
        updateTopUser();
        closeModal('edit-profile-modal');
        showToast('Profile updated!', 'success');
        openProfile(currentUser.id);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function submitChangePassword() {
    const current_password = document.getElementById('cp-current').value;
    const new_password = document.getElementById('cp-new').value;
    try {
        await api('/auth/change-password', {
            method: 'POST',
            body: JSON.stringify({ current_password, new_password }),
        });
        document.getElementById('cp-current').value = '';
        document.getElementById('cp-new').value = '';
        closeModal('change-password-modal');
        showToast('Password updated successfully!', 'success');
    } catch (err) {
        showToast(err.message, 'error');
    }
}

/* ==================== FRIENDS ==================== */
async function searchUsers() {
    const q = document.getElementById('friend-search-q').value.trim();
    const data = await api(`/users/search?q=${encodeURIComponent(q)}`);
    const box = document.getElementById('search-results');
    box.innerHTML = data.users.map(u => `
        <div class="user-row">
            <div class="user-row-left" onclick="openProfile(${u.id})">
                <img src="${esc(u.avatar_url || DEFAULT_AVATAR)}" class="avatar-sm" alt="">
                <div><strong>${esc(u.username)}</strong><div class="muted xs">${esc(u.phone)}</div></div>
            </div>
            <div class="user-row-actions">
                ${u.friendship_status === 'none'
                    ? `<button type="button" class="btn primary xs" onclick="sendFriendRequest(${u.id})">+ Add Friend</button>`
                    : `<span class="badge neutral">${esc(u.friendship_status.replace('_', ' '))}</span>`}
                <button type="button" class="btn soft xs" onclick="openDirectChat(${u.id})">Chat</button>
            </div>
        </div>
    `).join('') || '<div class="empty-state">No matching users found.</div>';
}

async function loadFriends() {
    const data = await api('/friends');
    document.getElementById('incoming-count').textContent = data.incoming_requests.length;
    document.getElementById('friends-count').textContent = data.friends.length;
    document.getElementById('friends-req-badge')?.classList.toggle('hidden', data.incoming_requests.length === 0);

    document.getElementById('incoming-requests').innerHTML = data.incoming_requests.map(u => `
        <div class="user-row">
            <div class="user-row-left" onclick="openProfile(${u.id})">
                <img src="${esc(u.avatar_url || DEFAULT_AVATAR)}" class="avatar-sm" alt="">
                <div><strong>${esc(u.username)}</strong><div class="muted xs">${esc(u.phone)}</div></div>
            </div>
            <div class="user-row-actions">
                <button type="button" class="btn success xs" onclick="respondFriend(${u.id}, 'accept')">Accept</button>
                <button type="button" class="btn ghost xs" onclick="respondFriend(${u.id}, 'reject')">Decline</button>
            </div>
        </div>
    `).join('') || '<div class="empty-state">No pending friend requests.</div>';

    document.getElementById('friends-list').innerHTML = data.friends.map(u => `
        <div class="user-row">
            <div class="user-row-left" onclick="openProfile(${u.id})">
                <img src="${esc(u.avatar_url || DEFAULT_AVATAR)}" class="avatar-sm" alt="">
                <div><strong>${esc(u.username)}</strong><div class="muted xs">${esc(u.phone)}</div></div>
            </div>
            <div class="user-row-actions">
                <button type="button" class="btn soft xs" onclick="openDirectChat(${u.id})">Message</button>
                <button type="button" class="btn ghost xs" onclick="openProfile(${u.id})">Profile</button>
            </div>
        </div>
    `).join('') || '<div class="empty-state">No friends yet. Search by name or phone above!</div>';
}

async function sendFriendRequest(targetId, refreshProfile = false) {
    try {
        await api('/friends/request', { method: 'POST', body: JSON.stringify({ target_user_id: targetId }) });
        showToast('Friend request sent!', 'success');
        if (refreshProfile) openProfile(targetId);
        else { searchUsers(); loadFriends(); }
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function respondFriend(userId, action, refreshProfile = false) {
    try {
        await api('/friends/respond', { method: 'POST', body: JSON.stringify({ user_id: userId, action }) });
        showToast(action === 'accept' ? 'Friend request accepted!' : 'Request declined', 'info');
        if (refreshProfile) openProfile(userId);
        else loadFriends();
    } catch (err) {
        showToast(err.message, 'error');
    }
}

/* ==================== CHAT ==================== */
async function loadConversations() {
    const data = await api('/conversations');
    conversationsCache = data.conversations || [];
    renderConversations(conversationsCache);
}

function filterConversations() {
    const q = (document.getElementById('chat-conv-search')?.value || '').trim().toLowerCase();
    const list = q ? conversationsCache.filter(c => (c.title || '').toLowerCase().includes(q)) : conversationsCache;
    renderConversations(list);
}

function renderConversations(list) {
    const box = document.getElementById('conversations-list');
    box.innerHTML = list.map(c => {
        const preview = c.last_message
            ? (c.last_message.content || `[${c.last_message.message_type}]`)
            : (c.type === 'group' ? `${c.members.length} members` : 'Start chatting');
        const avatar = c.avatar_url || DEFAULT_AVATAR;
        return `
        <div class="conv-item ${c.id === activeConvId ? 'active' : ''}" onclick="selectConversation(${c.id}, '${esc(c.title).replace(/'/g, "\\'")}', '${esc(c.type)}', '${esc(avatar).replace(/'/g, "\\'")}')">
            <img src="${esc(avatar)}" class="avatar-sm" alt="">
            <div class="conv-info">
                <div class="conv-title-row">
                    <span class="conv-name">${esc(c.title)}</span>
                    ${c.type === 'group' ? '<span class="badge neutral">Group</span>' : ''}
                </div>
                <div class="conv-preview">${esc(preview)}</div>
            </div>
        </div>
    `;
    }).join('') || '<div class="empty-state">No conversations yet.</div>';
}

async function openDirectChat(userId) {
    const data = await api('/conversations/direct', { method: 'POST', body: JSON.stringify({ user_id: userId }) });
    switchTab('chat');
    await loadConversations();
    const c = data.conversation;
    selectConversation(c.id, c.title, c.type, c.avatar_url || DEFAULT_AVATAR);
}

async function openGroupModal() {
    const data = await api('/friends');
    document.getElementById('group-members-select').innerHTML = data.friends.map(f => `
        <label><input type="checkbox" value="${f.id}"> ${esc(f.username)} (${esc(f.phone)})</label>
    `).join('') || '<span class="muted sm">Add friends first to create a group.</span>';
    openModal('group-modal');
}

async function createGroupChat() {
    const title = document.getElementById('group-title').value.trim();
    const memberIds = Array.from(document.querySelectorAll('#group-members-select input:checked')).map(i => Number(i.value));
    if (!title) return showToast('Group name is required', 'warn');
    try {
        const data = await api('/conversations/group', {
            method: 'POST',
            body: JSON.stringify({ title, member_ids: memberIds }),
        });
        closeModal('group-modal');
        document.getElementById('group-title').value = '';
        showToast(`Group "${title}" created!`, 'success');
        await loadConversations();
        selectConversation(data.conversation.id, data.conversation.title, 'group', DEFAULT_AVATAR);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function selectConversation(convId, title, type, avatarUrl = DEFAULT_AVATAR) {
    activeConvId = convId;
    lastMsgId = 0;
    document.getElementById('chat-layout')?.classList.add('mobile-chat-open');
    document.getElementById('chat-empty').classList.add('hidden');
    document.getElementById('chat-active').classList.remove('hidden');
    document.getElementById('chat-title').textContent = title;
    document.getElementById('chat-subtitle').textContent = type === 'group' ? 'Group Chat' : 'Direct Message';
    document.getElementById('chat-peer-avatar').src = avatarUrl || DEFAULT_AVATAR;
    document.getElementById('messages-box').innerHTML = '';
    renderConversations(conversationsCache);
    await fetchMessages();
    clearInterval(chatPollTimer);
    chatPollTimer = setInterval(fetchMessages, 2500);
}

function closeMobileChat() {
    document.getElementById('chat-layout')?.classList.remove('mobile-chat-open');
}

function handleChatFileSelect(input) {
    const f = input.files[0];
    const bar = document.getElementById('chat-attach-bar');
    if (!f) {
        bar.classList.add('hidden');
        return;
    }
    document.getElementById('chat-file-name').textContent = `📎 ${f.name} (${formatBytes(f.size)})`;
    bar.classList.remove('hidden');
}

function clearChatFile() {
    document.getElementById('chat-file').value = '';
    document.getElementById('chat-attach-bar').classList.add('hidden');
}

async function fetchMessages() {
    if (!activeConvId) return;
    const data = await api(`/conversations/${activeConvId}/messages?after_id=${lastMsgId}`);
    if (!data.messages.length) return;
    const box = document.getElementById('messages-box');
    data.messages.forEach(m => {
        if (m.id > lastMsgId) lastMsgId = m.id;
        const mine = m.sender_id === currentUser.id;
        let mediaHtml = '';
        if (m.message_type === 'image' && m.file_url) {
            mediaHtml = `<img src="${esc(m.file_url)}" alt="image" onclick="openLightbox('${esc(m.file_url)}')">`;
        } else if (m.message_type === 'video' && m.file_url) {
            mediaHtml = `<video src="${esc(m.file_url)}" controls></video>`;
        } else if (m.message_type === 'file' && m.file_url) {
            const sizeStr = m.file_size ? ` (${formatBytes(m.file_size)})` : '';
            mediaHtml = `<a class="file-chip" href="${esc(m.file_url)}" target="_blank" download>📎 ${esc(m.file_name || 'Download file')}${sizeStr}</a>`;
        }
        const row = document.createElement('div');
        row.className = `msg-row ${mine ? 'mine' : ''}`;
        row.innerHTML = `
            ${!mine ? `<div class="msg-sender">${esc(m.sender_name)}</div>` : ''}
            <div class="msg-bubble">
                ${m.content ? `<div>${esc(m.content)}</div>` : ''}
                ${mediaHtml}
            </div>
            <div class="msg-time">${esc(timeAgo(m.created_at))}</div>
        `;
        box.appendChild(row);
    });
    box.scrollTop = box.scrollHeight;
}

async function sendMessage(e) {
    e.preventDefault();
    if (!activeConvId) return;
    const textEl = document.getElementById('chat-text');
    const fileEl = document.getElementById('chat-file');
    if (!textEl.value.trim() && !fileEl.files[0]) return;

    const btn = document.getElementById('btn-chat-send');
    btn.disabled = true;
    const fd = new FormData();
    fd.append('content', textEl.value);
    if (fileEl.files[0]) fd.append('file', fileEl.files[0]);
    try {
        await api(`/conversations/${activeConvId}/messages`, { method: 'POST', body: fd });
        textEl.value = '';
        clearChatFile();
        await fetchMessages();
    } catch (err) {
        showToast(err.message, 'error');
    } finally {
        btn.disabled = false;
    }
}

/* ==================== WEBRTC VOICE & VIDEO CALLS ==================== */
function startIncomingCallPoller() {
    clearInterval(incomingCallTimer);
    incomingCallTimer = setInterval(async () => {
        if (activeCall) return;
        try {
            const data = await api('/calls/incoming');
            if (data.calls.length > 0) {
                showIncomingCall(data.calls[0]);
            }
        } catch (_) {}
    }, 2500);
}

function startCallTimer() {
    clearInterval(callTimerInterval);
    callSeconds = 0;
    document.getElementById('call-timer').textContent = '00:00';
    callTimerInterval = setInterval(() => {
        callSeconds++;
        const m = String(Math.floor(callSeconds / 60)).padStart(2, '0');
        const s = String(callSeconds % 60).padStart(2, '0');
        document.getElementById('call-timer').textContent = `${m}:${s}`;
    }, 1000);
}

function toggleMuteMic() {
    if (!localStream) return;
    micMuted = !micMuted;
    localStream.getAudioTracks().forEach(t => { t.enabled = !micMuted; });
    const btn = document.getElementById('btn-mute-mic');
    btn.classList.toggle('muted-on', micMuted);
    btn.textContent = micMuted ? '🔇' : '🎙️';
}

function toggleCamera() {
    if (!localStream) return;
    camOff = !camOff;
    localStream.getVideoTracks().forEach(t => { t.enabled = !camOff; });
    const btn = document.getElementById('btn-toggle-cam');
    btn.classList.toggle('muted-on', camOff);
    btn.textContent = camOff ? '🚫' : '📷';
}

async function setupPeerConnection(iceServers, callType) {
    micMuted = false;
    camOff = false;
    localStream = await navigator.mediaDevices.getUserMedia({
        audio: true,
        video: callType === 'video',
    });
    document.getElementById('local-video').srcObject = localStream;
    document.getElementById('btn-mute-mic').classList.remove('hidden', 'muted-on');
    document.getElementById('btn-mute-mic').textContent = '🎙️';
    document.getElementById('btn-toggle-cam').classList.toggle('hidden', callType !== 'video');
    document.getElementById('btn-toggle-cam').classList.remove('muted-on');
    document.getElementById('btn-toggle-cam').textContent = '📷';

    pc = new RTCPeerConnection({ iceServers });
    localStream.getTracks().forEach(track => pc.addTrack(track, localStream));

    pc.ontrack = (event) => {
        document.getElementById('remote-video').srcObject = event.streams[0];
    };

    pc.onicecandidate = async (event) => {
        if (event.candidate && activeCall) {
            await api(`/calls/${activeCall.id}/signal`, {
                method: 'POST',
                body: JSON.stringify({ signal_type: 'ice', payload: event.candidate }),
            });
        }
    };
}

async function startCall(callType) {
    if (!activeConvId) return;
    try {
        const data = await api('/calls/start', {
            method: 'POST',
            body: JSON.stringify({ conversation_id: activeConvId, call_type: callType }),
        });
        activeCall = data.call;
        lastSignalId = 0;

        document.getElementById('call-status-title').textContent = 'Calling...';
        document.getElementById('call-timer').textContent = 'Ringing';
        document.getElementById('call-type-badge').textContent = callType.toUpperCase();
        document.getElementById('btn-accept-call').classList.add('hidden');
        document.getElementById('btn-reject-call').classList.add('hidden');
        openModal('call-modal');

        await setupPeerConnection(data.ice_servers, callType);
        const offer = await pc.createOffer();
        await pc.setLocalDescription(offer);
        await api(`/calls/${activeCall.id}/signal`, {
            method: 'POST',
            body: JSON.stringify({ signal_type: 'offer', payload: offer }),
        });

        startSignalPoller();
    } catch (err) {
        showToast('Call failed: ' + err.message, 'error');
        cleanupCall();
    }
}

function showIncomingCall(call) {
    activeCall = call;
    lastSignalId = 0;
    document.getElementById('call-status-title').textContent = `Incoming ${call.call_type} call from ${call.caller_name}`;
    document.getElementById('call-timer').textContent = 'Incoming...';
    document.getElementById('call-type-badge').textContent = call.call_type.toUpperCase();
    document.getElementById('btn-accept-call').classList.remove('hidden');
    document.getElementById('btn-reject-call').classList.remove('hidden');
    document.getElementById('btn-mute-mic').classList.add('hidden');
    document.getElementById('btn-toggle-cam').classList.add('hidden');
    openModal('call-modal');
}

async function acceptIncomingCall() {
    if (!activeCall) return;
    document.getElementById('btn-accept-call').classList.add('hidden');
    document.getElementById('btn-reject-call').classList.add('hidden');
    document.getElementById('call-status-title').textContent = 'Connected';
    startCallTimer();

    const cfg = await api('/calls/config');
    await setupPeerConnection(cfg.ice_servers, activeCall.call_type);
    await api(`/calls/${activeCall.id}/status`, { method: 'POST', body: JSON.stringify({ status: 'active' }) });
    startSignalPoller();
}

async function rejectIncomingCall() {
    if (!activeCall) return;
    await api(`/calls/${activeCall.id}/status`, { method: 'POST', body: JSON.stringify({ status: 'rejected' }) });
    cleanupCall();
}

async function endActiveCall() {
    if (activeCall) {
        try {
            await api(`/calls/${activeCall.id}/status`, { method: 'POST', body: JSON.stringify({ status: 'ended' }) });
        } catch (_) {}
    }
    cleanupCall();
}

function startSignalPoller() {
    clearInterval(callSignalTimer);
    callSignalTimer = setInterval(async () => {
        if (!activeCall) return;
        try {
            const statusData = await api(`/calls/${activeCall.id}`);
            if (['ended', 'rejected', 'missed'].includes(statusData.call.status)) {
                showToast(`Call ${statusData.call.status}`, 'info');
                cleanupCall();
                return;
            }
            if (statusData.call.status === 'active' && !callTimerInterval) {
                document.getElementById('call-status-title').textContent = 'In Call';
                startCallTimer();
            }

            const sigData = await api(`/calls/${activeCall.id}/signals?after_id=${lastSignalId}`);
            for (const sig of sigData.signals) {
                if (sig.id > lastSignalId) lastSignalId = sig.id;
                if (sig.signal_type === 'offer') {
                    await pc.setRemoteDescription(new RTCSessionDescription(sig.payload));
                    const answer = await pc.createAnswer();
                    await pc.setLocalDescription(answer);
                    await api(`/calls/${activeCall.id}/signal`, {
                        method: 'POST',
                        body: JSON.stringify({ signal_type: 'answer', payload: answer }),
                    });
                } else if (sig.signal_type === 'answer') {
                    await pc.setRemoteDescription(new RTCSessionDescription(sig.payload));
                } else if (sig.signal_type === 'ice') {
                    await pc.addIceCandidate(new RTCIceCandidate(sig.payload));
                }
            }
        } catch (_) {}
    }, 1000);
}

function cleanupCall() {
    clearInterval(callSignalTimer);
    clearInterval(callTimerInterval);
    callTimerInterval = null;
    if (pc) { pc.close(); pc = null; }
    if (localStream) { localStream.getTracks().forEach(t => t.stop()); localStream = null; }
    document.getElementById('local-video').srcObject = null;
    document.getElementById('remote-video').srcObject = null;
    closeModal('call-modal');
    activeCall = null;
}

/* ==================== ADMIN DASHBOARD (Admin Only) ==================== */
let adminDataCache = null;
let adminSearchDebounce = null;

function switchAdminSubtab(sub) {
    document.querySelectorAll('.subtab-btn').forEach(b => b.classList.toggle('active', b.dataset.subtab === sub));
    document.querySelectorAll('.admin-subpanel').forEach(p => p.classList.add('hidden'));
    document.getElementById(`admin-sub-${sub}`)?.classList.remove('hidden');
}

function debounceAdminLoad() {
    clearTimeout(adminSearchDebounce);
    adminSearchDebounce = setTimeout(loadAdminDashboard, 250);
}

function toggleAllAdminGroupUsers(checked) {
    document.querySelectorAll('#admin-group-user-picks input[type="checkbox"]').forEach(cb => { cb.checked = checked; });
}

async function loadAdminDashboard() {
    if (!currentUser || !currentUser.is_admin) return;
    const q = document.getElementById('admin-user-search')?.value.trim() || '';
    const filter = document.getElementById('admin-user-filter')?.value || 'all';
    try {
        const data = await api(`/admin/overview?q=${encodeURIComponent(q)}&filter=${encodeURIComponent(filter)}`);
        adminDataCache = data;
        renderAdminStats(data.stats);
        renderAdminUsers(data.users);
        renderAdminGroups(data.groups, data.all_active_users || data.users);
        renderAdminContent(data.recent_posts, data.recent_stories);
        renderAdminActivity(data.recent_calls, data.logs);
    } catch (err) {
        showToast('Admin load error: ' + err.message, 'error');
    }
}

function renderAdminStats(s) {
    const items = [
        { label: 'Total Users', val: s.total_users, cls: 'accent' },
        { label: 'Online (5m)', val: s.online_users, cls: 'ok-text' },
        { label: 'Banned Users', val: s.banned_users, cls: 'danger-text' },
        { label: 'Active Sessions', val: s.active_sessions, cls: '' },
        { label: 'Group Chats', val: s.groups, cls: '' },
        { label: 'Direct Chats', val: s.direct_chats, cls: '' },
        { label: 'Messages', val: s.messages, cls: '' },
        { label: 'Posts', val: s.posts, cls: '' },
        { label: 'Active Stories', val: s.active_stories, cls: '' },
        { label: 'Calls', val: s.calls, cls: '' },
        { label: 'Admins', val: s.admin_users, cls: '' },
        { label: 'SQLite DB Size', val: formatBytes(s.db_size_bytes), cls: '' },
    ];
    document.getElementById('admin-stats').innerHTML = items.map(it => `
        <div class="stat-box">
            <div class="stat-val ${it.cls}">${esc(String(it.val))}</div>
            <div class="stat-label">${esc(it.label)}</div>
        </div>
    `).join('');
}

function renderAdminUsers(users) {
    const box = document.getElementById('admin-users-list');
    if (!users.length) {
        box.innerHTML = '<div class="empty-state">No users match your filter.</div>';
        return;
    }
    box.innerHTML = users.map(u => {
        const isProtected = u.is_main_admin || u.id === currentUser.id;
        const safeName = esc(u.username).replace(/'/g, "\\'");
        return `
        <div class="admin-item ${u.is_banned ? 'banned' : ''}">
            <div class="admin-item-top">
                <div class="user-row-left" onclick="openProfile(${u.id})">
                    <img src="${esc(u.avatar_url || DEFAULT_AVATAR)}" class="avatar-sm" alt="">
                    <div>
                        <strong>${esc(u.username)}</strong>
                        ${u.is_main_admin ? '<span class="badge main">MAIN ADMIN</span>' : (u.is_admin ? '<span class="badge admin">ADMIN</span>' : '')}
                        ${u.is_banned ? '<span class="badge banned">BANNED</span>' : (u.is_online ? '<span class="badge online">ONLINE</span>' : '<span class="badge offline">OFFLINE</span>')}
                        <div class="muted xs">${esc(u.phone)} • ID #${u.id}</div>
                    </div>
                </div>
                <div class="admin-actions">
                    ${!isProtected ? `<button type="button" class="btn warn xs" onclick="adminKickUser(${u.id}, '${safeName}')" title="Force logout all devices">Kick</button>` : ''}
                    ${!isProtected ? (u.is_banned
                        ? `<button type="button" class="btn success xs" onclick="adminUnbanUser(${u.id})">Unban</button>`
                        : `<button type="button" class="btn danger xs" onclick="adminBanUser(${u.id}, '${safeName}')">Ban</button>`
                    ) : ''}
                    ${!isProtected ? `<button type="button" class="btn ghost xs" onclick="adminToggleRole(${u.id}, '${u.is_admin ? 'user' : 'admin'}')">${u.is_admin ? 'Demote' : 'Make Admin'}</button>` : ''}
                    ${(!u.is_main_admin || u.id === currentUser.id) ? `<button type="button" class="btn ghost xs" onclick="adminResetPassword(${u.id}, '${safeName}')">Reset PW</button>` : ''}
                    ${u.id !== currentUser.id ? `<button type="button" class="btn soft xs" onclick="openDirectChat(${u.id})">Chat</button>` : ''}
                    ${!isProtected ? `<button type="button" class="btn danger-soft xs" onclick="adminDeleteUser(${u.id}, '${safeName}')">Delete</button>` : ''}
                </div>
            </div>
            <div class="admin-item-meta">
                <span>Posts: <strong>${u.post_count}</strong></span>
                <span>Friends: <strong>${u.friend_count}</strong></span>
                <span>Sessions: <strong>${u.session_count}</strong></span>
                <span>Last seen: ${esc(u.last_seen_at ? timeAgo(u.last_seen_at) : 'Never')}</span>
                <span>Joined: ${esc(u.created_at || '')}</span>
                ${u.is_banned && u.ban_reason ? `<span style="color:#b91c1c;">Ban Reason: <strong>${esc(u.ban_reason)}</strong></span>` : ''}
            </div>
        </div>`;
    }).join('');
}

function renderAdminGroups(groups, users) {
    const pickBox = document.getElementById('admin-group-user-picks');
    const selectable = users.filter(u => u.id !== currentUser.id && !u.is_banned);
    pickBox.innerHTML = selectable.map(u => `
        <label><input type="checkbox" value="${u.id}"> ${esc(u.username)} (${esc(u.phone)}) ${u.is_admin ? '[Admin]' : ''}</label>
    `).join('') || '<span class="muted sm">No other active users available.</span>';

    document.getElementById('admin-groups-count').textContent = groups.length;
    const box = document.getElementById('admin-groups-list');
    if (!groups.length) {
        box.innerHTML = '<div class="empty-state">No groups created yet.</div>';
        return;
    }

    box.innerHTML = groups.map(g => {
        const memberIds = new Set(g.members.map(m => m.id));
        const nonMembers = users.filter(u => !memberIds.has(u.id) && !u.is_banned);
        const safeTitle = esc(g.title).replace(/'/g, "\\'");
        const memberChips = g.members.map(m => {
            const safeM = esc(m.username).replace(/'/g, "\\'");
            return `
            <span class="member-chip">
                ${esc(m.username)} (${esc(m.phone)})
                ${m.id !== currentUser.id ? `<button type="button" title="Kick from group" onclick="adminKickFromGroup(${g.id}, ${m.id}, '${safeM}')">✕</button>` : ''}
            </span>
        `;
        }).join('');

        return `
        <div class="admin-item">
            <div class="admin-item-top">
                <div>
                    <strong>${esc(g.title)}</strong> <span class="muted xs">#${g.id}</span>
                    <div class="muted xs">Creator: ${esc(g.creator_name || 'Unknown')} • ${g.member_count} members • ${g.message_count} messages</div>
                </div>
                <div class="admin-actions">
                    <button type="button" class="btn soft xs" onclick="adminOpenGroupChat(${g.id}, '${safeTitle}')">Open Chat</button>
                    <button type="button" class="btn danger-soft xs" onclick="adminDeleteGroup(${g.id}, '${safeTitle}')">Delete Group</button>
                </div>
            </div>
            <div class="member-chips">${memberChips}</div>
            ${nonMembers.length ? `
            <div class="group-add-row">
                <select id="admin-add-mem-${g.id}">
                    ${nonMembers.map(u => `<option value="${u.id}">${esc(u.username)} (${esc(u.phone)})</option>`).join('')}
                </select>
                <button type="button" class="btn soft xs" onclick="adminAddMemberToGroup(${g.id})">+ Add Member</button>
            </div>` : ''}
        </div>`;
    }).join('');
}

function renderAdminContent(posts, stories) {
    document.getElementById('admin-posts-list').innerHTML = posts.map(p => `
        <div class="admin-item">
            <div class="admin-item-top">
                <div>
                    <strong>${esc(p.username)}</strong> <span class="muted xs">(${esc(p.phone)}) • ${esc(timeAgo(p.created_at))}</span>
                </div>
                <button type="button" class="btn danger-soft xs" onclick="adminDeletePost(${p.id})">Delete Post</button>
            </div>
            ${p.content ? `<div class="sm">${esc(p.content)}</div>` : ''}
            ${p.image_url ? `<div><button type="button" class="btn ghost xs" onclick="openLightbox('${esc(p.image_url)}')">🖼️ View Image</button></div>` : ''}
        </div>
    `).join('') || '<div class="empty-state">No posts.</div>';

    document.getElementById('admin-stories-list').innerHTML = stories.map(s => `
        <div class="admin-item">
            <div class="admin-item-top">
                <div>
                    <strong>${esc(s.username)}</strong> <span class="muted xs">(${esc(s.media_type)}) • ${s.view_count} views • Expires ${esc(s.expires_at)}</span>
                </div>
                <button type="button" class="btn danger-soft xs" onclick="adminDeleteStory(${s.id})">Delete Story</button>
            </div>
            ${s.caption ? `<div class="sm">${esc(s.caption)}</div>` : ''}
            ${s.media_url ? `<a href="${esc(s.media_url)}" target="_blank" class="xs">📎 View Story Media</a>` : ''}
        </div>
    `).join('') || '<div class="empty-state">No active stories.</div>';
}

function renderAdminActivity(calls, logs) {
    document.getElementById('admin-calls-list').innerHTML = calls.map(c => `
        <div class="admin-item">
            <div class="admin-item-top">
                <div>
                    <strong>${c.call_type === 'video' ? '📹' : '📞'} ${esc(c.caller_name)}</strong>
                    <span class="muted xs">(${esc(c.caller_phone)}) • ${esc(c.conv_type === 'group' ? (c.conv_title || 'Group') : 'Direct Chat')}</span>
                </div>
                <span class="badge ${c.status === 'active' ? 'online' : 'offline'}">${esc(c.status.toUpperCase())}</span>
            </div>
            <div class="admin-item-meta">
                <span>Started: ${esc(c.started_at)}</span>
                <span>Ended: ${esc(c.ended_at || '—')}</span>
            </div>
        </div>
    `).join('') || '<div class="empty-state">No calls recorded yet.</div>';

    document.getElementById('admin-logs-list').innerHTML = logs.map(l => `
        <div class="admin-item">
            <div class="admin-item-top">
                <div><strong>${esc(l.admin_name)}</strong> • <span class="badge admin">${esc(l.action)}</span></div>
                <span class="muted xs">${esc(timeAgo(l.created_at))}</span>
            </div>
            <div class="sm">${esc(l.details)}</div>
        </div>
    `).join('') || '<div class="empty-state">No admin actions logged yet.</div>';
}

async function adminSubmitCreateUser() {
    const username = document.getElementById('acu-username').value.trim();
    const phone = document.getElementById('acu-phone').value.trim();
    const password = document.getElementById('acu-password').value;
    const role = document.getElementById('acu-role').value;
    try {
        await api('/admin/users', { method: 'POST', body: JSON.stringify({ username, phone, password, role }) });
        document.getElementById('acu-username').value = '';
        document.getElementById('acu-phone').value = '';
        document.getElementById('acu-password').value = '';
        closeModal('admin-create-user-modal');
        showToast(`User "${username}" created!`, 'success');
        loadAdminDashboard();
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function adminBanUser(userId, name) {
    const reason = await openDialog({
        title: `Ban ${name}`,
        message: 'This will block login and immediately revoke all active sessions.',
        confirmText: 'Ban User',
        danger: true,
        input: true,
        inputPlaceholder: 'Enter ban reason...',
        inputDefault: 'Violation of rules',
    });
    if (reason === null) return;
    try {
        await api(`/admin/users/${userId}/ban`, { method: 'POST', body: JSON.stringify({ reason }) });
        showToast(`${name} has been banned`, 'warn');
        loadAdminDashboard();
    } catch (err) { showToast(err.message, 'error'); }
}

async function adminUnbanUser(userId) {
    try {
        await api(`/admin/users/${userId}/unban`, { method: 'POST' });
        showToast('User unbanned', 'success');
        loadAdminDashboard();
    } catch (err) { showToast(err.message, 'error'); }
}

async function adminKickUser(userId, name) {
    const ok = await openDialog({
        title: `Kick ${name}`,
        message: `Force logout ${name} from all active Web & Flutter devices?`,
        confirmText: 'Kick User',
        danger: true,
    });
    if (!ok) return;
    try {
        const res = await api(`/admin/users/${userId}/kick`, { method: 'POST' });
        showToast(`${name} kicked (${res.sessions_revoked} session(s) revoked)`, 'warn');
        loadAdminDashboard();
    } catch (err) { showToast(err.message, 'error'); }
}

async function adminToggleRole(userId, newRole) {
    const ok = await openDialog({
        title: 'Change User Role',
        message: `Set this user's role to ${newRole.toUpperCase()}?`,
        confirmText: 'Update Role',
    });
    if (!ok) return;
    try {
        await api(`/admin/users/${userId}/role`, { method: 'POST', body: JSON.stringify({ role: newRole }) });
        showToast(`Role updated to ${newRole.toUpperCase()}`, 'success');
        loadAdminDashboard();
    } catch (err) { showToast(err.message, 'error'); }
}

async function adminResetPassword(userId, name) {
    const new_password = await openDialog({
        title: `Reset Password — ${name}`,
        message: 'Enter a new password (min 6 characters). All active sessions will be signed out.',
        confirmText: 'Reset Password',
        input: true,
        inputType: 'password',
        inputPlaceholder: 'New password...',
    });
    if (!new_password) return;
    try {
        await api(`/admin/users/${userId}/reset-password`, { method: 'POST', body: JSON.stringify({ new_password }) });
        showToast(`Password reset for ${name}`, 'success');
        loadAdminDashboard();
    } catch (err) { showToast(err.message, 'error'); }
}

async function adminDeleteUser(userId, name) {
    const ok = await openDialog({
        title: `Delete ${name}`,
        message: `PERMANENTLY delete ${name} and all their posts, stories, and messages? This cannot be undone.`,
        confirmText: 'Delete Permanently',
        danger: true,
    });
    if (!ok) return;
    try {
        await api(`/admin/users/${userId}`, { method: 'DELETE' });
        showToast(`${name} deleted`, 'info');
        loadAdminDashboard();
    } catch (err) { showToast(err.message, 'error'); }
}

async function adminCreateGroup() {
    const title = document.getElementById('admin-group-title').value.trim();
    const member_ids = Array.from(document.querySelectorAll('#admin-group-user-picks input:checked')).map(i => Number(i.value));
    if (!title) return showToast('Group name is required', 'warn');
    try {
        await api('/admin/groups', { method: 'POST', body: JSON.stringify({ title, member_ids }) });
        document.getElementById('admin-group-title').value = '';
        showToast(`Group "${title}" created!`, 'success');
        loadAdminDashboard();
    } catch (err) { showToast(err.message, 'error'); }
}

async function adminAddMemberToGroup(groupId) {
    const sel = document.getElementById(`admin-add-mem-${groupId}`);
    if (!sel || !sel.value) return;
    try {
        await api(`/admin/groups/${groupId}/members`, {
            method: 'POST',
            body: JSON.stringify({ action: 'add', user_id: Number(sel.value) }),
        });
        showToast('Member added to group', 'success');
        loadAdminDashboard();
    } catch (err) { showToast(err.message, 'error'); }
}

async function adminKickFromGroup(groupId, userId, name) {
    const ok = await openDialog({
        title: 'Kick From Group',
        message: `Remove ${name} from this group chat?`,
        confirmText: 'Kick',
        danger: true,
    });
    if (!ok) return;
    try {
        await api(`/admin/groups/${groupId}/members`, {
            method: 'POST',
            body: JSON.stringify({ action: 'kick', user_id: userId }),
        });
        showToast(`${name} kicked from group`, 'warn');
        loadAdminDashboard();
    } catch (err) { showToast(err.message, 'error'); }
}

async function adminOpenGroupChat(groupId, title) {
    const grp = (adminDataCache?.groups || []).find(g => g.id === groupId);
    if (grp && !grp.members.some(m => m.id === currentUser.id)) {
        await api(`/admin/groups/${groupId}/members`, {
            method: 'POST',
            body: JSON.stringify({ action: 'add', user_id: currentUser.id }),
        });
    }
    switchTab('chat');
    await loadConversations();
    selectConversation(groupId, title, 'group', DEFAULT_AVATAR);
}

async function adminDeleteGroup(groupId, title) {
    const ok = await openDialog({
        title: 'Delete Group',
        message: `Delete group "${title}" and all its messages?`,
        confirmText: 'Delete Group',
        danger: true,
    });
    if (!ok) return;
    try {
        await api(`/admin/groups/${groupId}`, { method: 'DELETE' });
        showToast(`Group "${title}" deleted`, 'info');
        loadAdminDashboard();
    } catch (err) { showToast(err.message, 'error'); }
}

async function adminDeletePost(postId) {
    const ok = await openDialog({ title: 'Delete Post', message: 'Delete this post permanently?', confirmText: 'Delete', danger: true });
    if (!ok) return;
    try {
        await api(`/admin/posts/${postId}`, { method: 'DELETE' });
        showToast('Post deleted', 'info');
        loadAdminDashboard();
    } catch (err) { showToast(err.message, 'error'); }
}

async function adminDeleteStory(storyId) {
    const ok = await openDialog({ title: 'Delete Story', message: 'Delete this story permanently?', confirmText: 'Delete', danger: true });
    if (!ok) return;
    try {
        await api(`/admin/stories/${storyId}`, { method: 'DELETE' });
        showToast('Story deleted', 'info');
        loadAdminDashboard();
    } catch (err) { showToast(err.message, 'error'); }
}

async function adminSendBroadcast() {
    const mode = document.getElementById('admin-broadcast-mode').value;
    const content = document.getElementById('admin-broadcast-text').value.trim();
    if (!content) return showToast('Announcement message is required', 'warn');
    try {
        const res = await api('/admin/broadcast', { method: 'POST', body: JSON.stringify({ mode, content }) });
        document.getElementById('admin-broadcast-text').value = '';
        showToast(`Broadcast sent to ${res.sent} target(s)!`, 'success');
        loadAdminDashboard();
    } catch (err) { showToast(err.message, 'error'); }
}

/* ==================== BOOT ==================== */
(async function init() {
    if (!authToken) return;
    try {
        const data = await api('/auth/me');
        setSession(authToken, data.user);
    } catch (_) {
        localStorage.removeItem('nms_token');
        authToken = '';
    }
})();
