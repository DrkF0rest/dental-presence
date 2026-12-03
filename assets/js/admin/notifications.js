const STORAGE_KEY = 'dental-presence.admin.notifications.v1';
const MAX_NOTIFICATIONS = 3;
const TOAST_DURATION = 5_000;

let notifications = [];
let storageKey = STORAGE_KEY;
let notificationCenter;
let notificationButton;
let notificationPopover;
let notificationList;
let notificationEmpty;
let unreadBadge;
let toastRegion;
const confirmationResolvers = new Map();

function makeId() {
    return globalThis.crypto?.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(36).slice(2)}`;
}

function persistNotifications() {
    try {
        localStorage.setItem(storageKey, JSON.stringify(notifications.slice(0, MAX_NOTIFICATIONS)));
    } catch (error) {
        console.error('Notifikasi tidak dapat disimpan:', error);
    }
}

function loadNotifications() {
    try {
        const stored = JSON.parse(localStorage.getItem(storageKey) || '[]');
        notifications = Array.isArray(stored) ? stored.slice(0, MAX_NOTIFICATIONS) : [];
    } catch {
        notifications = [];
    }
    notifications.forEach(item => {
        if (item.confirmPending) {
            item.confirmPending = false;
            item.outcome = 'Konfirmasi kedaluwarsa saat halaman dimuat ulang.';
            item.message += ' Jalankan kembali tindakan jika masih diperlukan.';
        }
    });
    persistNotifications();
}

function setPopoverOpen(open) {
    notificationPopover.hidden = !open;
    notificationButton.setAttribute('aria-expanded', String(open));
}

function formatTime(timestamp) {
    return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(timestamp));
}

function settleConfirmation(id, accepted) {
    const item = notifications.find(notification => notification.id === id);
    if (!item || !item.confirmPending) return;
    item.confirmPending = false;
    item.read = true;
    item.outcome = accepted ? 'Dikonfirmasi' : 'Dibatalkan';
    removeToast(id);
    persistNotifications();
    renderNotifications();
    resolveConfirmation(id, accepted);
}

function removeToast(id) {
    [...toastRegion.querySelectorAll('.notification-toast')]
        .filter(toast => toast.dataset.notificationId === id)
        .forEach(toast => toast.remove());
}

function resolveConfirmation(id, accepted) {
    const resolve = confirmationResolvers.get(id);
    confirmationResolvers.delete(id);
    resolve?.(accepted);
}

function renderNotifications() {
    notificationList.replaceChildren();
    notificationEmpty.hidden = notifications.length > 0;
    notifications.forEach(item => {
        const card = document.createElement('article');
        card.className = `notification-item notification-${item.type}${item.read ? ' is-read' : ' is-unread'}`;
        card.setAttribute('role', 'listitem');

        const heading = document.createElement('div');
        heading.className = 'notification-item-heading';
        const title = document.createElement('h4');
        title.textContent = item.title;
        const timestamp = document.createElement('time');
        timestamp.dateTime = new Date(item.createdAt).toISOString();
        timestamp.textContent = formatTime(item.createdAt);
        heading.append(title, timestamp);

        const message = document.createElement('p');
        message.textContent = item.message;
        card.append(heading, message);

        if (item.outcome) {
            const outcome = document.createElement('small');
            outcome.className = 'notification-outcome';
            outcome.textContent = item.outcome;
            card.append(outcome);
        }

        if (item.confirmPending) {
            const confirmActions = document.createElement('div');
            confirmActions.className = 'notification-confirm-actions';
            const confirm = document.createElement('button');
            confirm.type = 'button';
            confirm.className = 'notification-confirm-button';
            confirm.dataset.notificationId = item.id;
            confirm.textContent = item.confirmLabel || 'Konfirmasi';
            confirm.addEventListener('click', () => settleConfirmation(item.id, true));
            const cancel = document.createElement('button');
            cancel.type = 'button';
            cancel.className = 'notification-cancel-button';
            cancel.textContent = 'Batal';
            cancel.addEventListener('click', () => settleConfirmation(item.id, false));
            confirmActions.append(confirm, cancel);
            card.append(confirmActions);
        }

        notificationList.append(card);
    });

    const unreadCount = notifications.filter(item => !item.read).length;
    unreadBadge.hidden = unreadCount === 0;
    unreadBadge.textContent = unreadCount > 99 ? '99+' : String(unreadCount);
    notificationButton.setAttribute('aria-label', unreadCount ? `Notifikasi, ${unreadCount} belum dibaca` : 'Notifikasi');
}

function showToast(item) {
    const toast = document.createElement('article');
    toast.className = `notification-toast notification-${item.type}`;
    toast.dataset.notificationId = item.id;
    toast.setAttribute('role', 'status');
    const title = document.createElement('strong');
    title.textContent = item.title;
    const message = document.createElement('p');
    message.textContent = item.message;
    const actions = document.createElement('div');
    actions.className = 'notification-toast-actions';
    if (item.confirmPending) {
        const confirm = document.createElement('button');
        confirm.type = 'button';
        confirm.className = 'notification-toast-confirm';
        confirm.textContent = item.confirmLabel || 'Konfirmasi';
        confirm.addEventListener('click', () => settleConfirmation(item.id, true));
        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'notification-toast-cancel';
        cancel.textContent = 'Batal';
        cancel.addEventListener('click', () => settleConfirmation(item.id, false));
        actions.append(confirm, cancel);
    } else {
        const close = document.createElement('button');
        close.type = 'button';
        close.setAttribute('aria-label', 'Tutup notifikasi sementara');
        close.innerHTML = '<i class="fa-solid fa-xmark" aria-hidden="true"></i>';
        close.addEventListener('click', () => toast.remove());
        actions.append(close);
    }
    const cooldown = document.createElement('div');
    cooldown.className = 'notification-cooldown';
    cooldown.setAttribute('aria-hidden', 'true');
    const progress = document.createElement('span');
    cooldown.append(progress);
    toast.style.setProperty('--notification-duration', `${TOAST_DURATION}ms`);
    toast.append(title, message, actions, cooldown);
    toastRegion.prepend(toast);
    while (toastRegion.children.length > 4) toastRegion.lastElementChild.remove();
    window.setTimeout(() => {
        toast.classList.add('is-expiring');
        window.setTimeout(() => toast.remove(), 250);
    }, TOAST_DURATION);
}

function addNotification({ title, message, type = 'info', confirmPending = false, confirmLabel = 'Konfirmasi' }) {
    const item = {
        id: makeId(),
        title: String(title),
        message: String(message),
        type,
        createdAt: Date.now(),
        read: false,
        confirmPending,
        confirmLabel
    };
    notifications.unshift(item);
    const expired = notifications.splice(MAX_NOTIFICATIONS);
    expired.forEach(oldItem => {
        removeToast(oldItem.id);
        if (oldItem.confirmPending) {
            oldItem.confirmPending = false;
            oldItem.outcome = 'Konfirmasi dibatalkan karena notifikasi sudah kedaluwarsa.';
            resolveConfirmation(oldItem.id, false);
        }
    });
    persistNotifications();
    renderNotifications();
    showToast(item);
    return item;
}

export function notify(title, message, type = 'info') {
    return addNotification({ title, message, type });
}

export function requestConfirmation(title, message, confirmLabel = 'Konfirmasi') {
    return new Promise(resolve => {
        const item = addNotification({ title, message, type: 'warning', confirmPending: true, confirmLabel });
        confirmationResolvers.set(item.id, resolve);
        setPopoverOpen(true);
        [...notificationList.querySelectorAll('.notification-confirm-button')]
            .find(button => button.dataset.notificationId === item.id)
            ?.focus();
    });
}

export function initNotifications() {
    notificationCenter = document.getElementById('notificationCenter');
    if (!notificationCenter) return;
    const userId = document.getElementById('app-layout')?.dataset.userId || 'admin';
    const userRole = document.getElementById('app-layout')?.dataset.userRole || 'Admin';
    storageKey = `${STORAGE_KEY}.${userRole}.${userId}`;
    notificationButton = document.getElementById('notifBtn');
    notificationPopover = document.getElementById('notificationPopover');
    notificationList = document.getElementById('notificationList');
    notificationEmpty = document.getElementById('notificationEmpty');
    unreadBadge = document.getElementById('notificationUnreadBadge');
    toastRegion = document.getElementById('notificationToasts');
    loadNotifications();
    renderNotifications();

    notificationButton.addEventListener('click', () => setPopoverOpen(notificationPopover.hidden));
    document.getElementById('notificationClose').addEventListener('click', () => {
        setPopoverOpen(false);
        notificationButton.focus();
    });
    document.getElementById('notificationMarkAllRead').addEventListener('click', () => {
        notifications.forEach(item => {
            removeToast(item.id);
            if (item.confirmPending) {
                item.confirmPending = false;
                resolveConfirmation(item.id, false);
            }
        });
        notifications = [];
        notificationEmpty.textContent = 'Semua notifikasi sudah dibaca.';
        persistNotifications();
        renderNotifications();
    });
    document.addEventListener('click', event => {
        if (!notificationCenter.contains(event.target)) setPopoverOpen(false);
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !notificationPopover.hidden) {
            setPopoverOpen(false);
            notificationButton.focus();
        }
    });
}