'use strict';

const csrfToken = document.querySelector('main').dataset.csrf;
const windowSelect = document.getElementById('serviceWindow');
const message = document.getElementById('actionMessage');
let selectedWindow = 1;
try {
    const saved = Number(localStorage.getItem('smartQueueWindow'));
    if (Number.isSafeInteger(saved) && saved > 0) selectedWindow = saved;
} catch (_) { /* Storage may be disabled. */ }
let dashboard = null;
let busy = false;
let revision = 0;
let fetching = null;

function ticket(number) {
    return number === null || number === undefined || Number(number) === 0 ? '----' : '#' + String(number).padStart(4, '0');
}

function showMessage(text, error = false) {
    message.textContent = text;
    message.classList.toggle('error', error);
}

function rememberWindow(id) {
    selectedWindow = id;
    try { localStorage.setItem('smartQueueWindow', String(id)); } catch (_) { /* Selection still works without storage. */ }
}

function syncWindows() {
    if (!dashboard) return;
    const windows = dashboard.windows;
    if (!windows.some(window => window.counter_id === selectedWindow) && windows.length) {
        rememberWindow(windows[0].counter_id);
    }
    const ids = windows.map(window => String(window.counter_id));
    if (Array.from(windowSelect.options).map(option => option.value).join(',') !== ids.join(',')) {
        windowSelect.replaceChildren(...windows.map(window => new Option(`Window ${window.counter_id}`, String(window.counter_id))));
    }
    windowSelect.value = String(selectedWindow);
    const list = document.getElementById('windowStatuses');
    list.querySelector('[data-loading]')?.remove();
    list.querySelectorAll('[data-window]').forEach(card => {
        if (!ids.includes(card.dataset.window)) card.remove();
    });
    windows.forEach(window => {
        if (list.querySelector(`[data-window="${window.counter_id}"]`)) return;
        const card = document.getElementById('windowCardTemplate').content.firstElementChild.cloneNode(true);
        card.dataset.window = String(window.counter_id);
        card.querySelector('h3').textContent = `Window ${window.counter_id}`;
        card.querySelector('[data-remove]').addEventListener('click', () => {
            performAction('remove_window', window.counter_id);
        });
        list.appendChild(card);
    });
}

function render() {
    syncWindows();
    const current = dashboard?.windows.find(window => window.counter_id === selectedWindow);
    document.getElementById('adminNowServing').textContent = ticket(current?.now_serving);
    document.getElementById('callNextButton').disabled = busy || !current;
    document.getElementById('recallButton').disabled = busy || !current?.now_serving;
    document.getElementById('completeButton').disabled = busy || !current?.now_serving;
    windowSelect.disabled = busy || !dashboard?.windows.length;
    document.getElementById('addWindowButton').disabled = busy || !dashboard;
    document.querySelectorAll('[data-window]').forEach(card => {
        const id = Number(card.dataset.window);
        const window = dashboard?.windows.find(window => window.counter_id === id);
        const status = card.querySelector('[data-status]');
        status.textContent = !window ? 'Unavailable' : window.now_serving ? 'Occupied' : 'Available';
        status.className = 'status-badge ' + (!window ? 'unknown' : window.now_serving ? 'occupied' : 'available');
        card.querySelector('[data-serving]').textContent = 'Serving: ' + ticket(window?.now_serving);
        card.querySelector('[data-owner]').hidden = id !== selectedWindow;
        const removeButton = card.querySelector('[data-remove]');
        removeButton.disabled = busy || !window || id === 1 || Boolean(window.now_serving);
        removeButton.setAttribute('aria-label', `Remove Window ${id}`);
        removeButton.title = id === 1 ? 'Window 1 is required for the shared queue.'
            : window?.now_serving ? 'Complete the current service before removing this window.'
            : `Remove Window ${id}`;
    });
    document.getElementById('totalServed').textContent = dashboard?.total_served_today ?? '—';
    document.getElementById('adminQueueLength').textContent = dashboard?.next_in_line.length ?? '—';
    const seconds = dashboard?.average_wait_seconds;
    document.getElementById('averageWait').textContent = seconds === null || seconds === undefined
        ? '—' : `${Math.floor(seconds / 60)}m ${seconds % 60}s`;
}

function fetchAdminData() {
    if (fetching) return fetching;
    fetching = loadDashboard().finally(() => { fetching = null; });
    return fetching;
}

async function loadDashboard() {
    const requestRevision = ++revision;
    try {
        const response = await fetch('../api/api.php?action=get_dashboard_data', { cache: 'no-store' });
        const data = await response.json();
        if (requestRevision !== revision) return;
        if (!response.ok || !Array.isArray(data.windows) || typeof data.is_active !== 'boolean') {
            throw new Error(data.message || 'Queue unavailable. Retrying...');
        }
        const recovering = dashboard === null;
        dashboard = data;
        if (recovering) showMessage('');
        render();
    } catch (error) {
        if (requestRevision !== revision) return;
        dashboard = null;
        render();
        showMessage(error instanceof SyntaxError ? 'Unable to load queue data. Retrying...' : error.message, true);
    }
}

async function performAction(action, counterId = selectedWindow) {
    if (busy || !dashboard) return;
    if (action === 'remove_window') {
        const target = dashboard.windows.find(window => window.counter_id === counterId);
        if (!target || counterId === 1 || target.now_serving) return;
        if (!window.confirm(`Remove Window ${counterId}? Previous ticket records will be kept.`)) return;
    }
    busy = true;
    ++revision;
    render();
    showMessage('Saving...');
    try {
        const fields = new FormData();
        fields.append('action', action);
        fields.append('counter_id', String(counterId));
        fields.append('csrf', csrfToken);
        const response = await fetch('../api/api.php', { method: 'POST', body: fields });
        const result = await response.json();
        if (response.status === 401) {
            window.location.assign('../auth/login.php');
            return;
        }
        if (!response.ok || !['success', 'empty'].includes(result.status)) {
            throw new Error(result.message || 'Unable to update the queue.');
        }
        if (action === 'add_window') rememberWindow(result.counter_id);
        if (fetching) await fetching;
        await fetchAdminData();
        if (!dashboard) return;
        if (result.status === 'empty') showMessage(result.message);
        else if (action === 'call_next') showMessage(`${ticket(result.serving_number)} called to Window ${counterId}.`);
        else if (action === 'recall_current') showMessage(`${ticket(result.serving_number)} recalled to Window ${counterId}.`);
        else if (action === 'complete_service') showMessage(`Service completed at Window ${counterId}.`);
        else if (action === 'add_window') showMessage(`Window ${result.counter_id} added and selected.`);
        else if (action === 'remove_window') showMessage(`Window ${counterId} removed.`);
    } catch (error) {
        if (fetching) await fetching;
        await fetchAdminData();
        showMessage(error instanceof SyntaxError ? 'Unable to confirm the action. Check the current queue before trying again.' : error.message, true);
    } finally {
        busy = false;
        render();
    }
}

windowSelect.addEventListener('change', () => {
    rememberWindow(Number(windowSelect.value));
    showMessage('');
    render();
});
document.getElementById('callNextButton').addEventListener('click', () => performAction('call_next'));
document.getElementById('recallButton').addEventListener('click', () => performAction('recall_current'));
document.getElementById('completeButton').addEventListener('click', () => performAction('complete_service'));
document.getElementById('addWindowButton').addEventListener('click', () => performAction('add_window'));

function updateClock() {
    const now = new Date();
    const date = now.toLocaleDateString('en-US', { timeZone: 'Asia/Manila', weekday: 'long', month: 'short', day: 'numeric', year: 'numeric' });
    const clock = document.getElementById('liveClock');
    clock.dateTime = now.toISOString();
    clock.textContent = date + ' ~ ' + now.toLocaleTimeString('en-US', { timeZone: 'Asia/Manila', hour12: true });
}
updateClock();
setInterval(updateClock, 1000);
fetchAdminData();
setInterval(() => { if (!busy) fetchAdminData(); }, 2000);
