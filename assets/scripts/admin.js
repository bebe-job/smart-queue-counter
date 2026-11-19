'use strict';

const csrfToken = document.querySelector('main').dataset.csrf;
const windowSelect = document.getElementById('serviceWindow');
const message = document.getElementById('actionMessage');
let selectedWindow = 1;
try { selectedWindow = Number(localStorage.getItem('smartQueueWindow')) === 2 ? 2 : 1; } catch (_) { /* Storage may be disabled. */ }
windowSelect.value = String(selectedWindow);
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

function render() {
    const current = dashboard?.windows.find(window => window.counter_id === selectedWindow);
    document.getElementById('adminNowServing').textContent = ticket(current?.now_serving);
    document.getElementById('callNextButton').disabled = busy || !current;
    document.getElementById('recallButton').disabled = busy || !current?.now_serving;
    document.getElementById('completeButton').disabled = busy || !current?.now_serving;
    windowSelect.disabled = busy;
    document.querySelectorAll('[data-window]').forEach(card => {
        const id = Number(card.dataset.window);
        const window = dashboard?.windows.find(window => window.counter_id === id);
        const status = card.querySelector('[data-status]');
        status.textContent = !window ? 'Unavailable' : window.now_serving ? 'Occupied' : 'Available';
        status.className = 'status-badge ' + (!window ? 'unknown' : window.now_serving ? 'occupied' : 'available');
        card.querySelector('[data-serving]').textContent = 'Serving: ' + ticket(window?.now_serving);
        card.querySelector('[data-owner]').hidden = id !== selectedWindow;
    });
    const pause = document.getElementById('pauseQueueButton');
    pause.disabled = busy || !dashboard;
    pause.textContent = dashboard ? (dashboard.is_active ? 'Pause ticket requests' : 'Resume ticket requests') : 'Queue unavailable';
    document.getElementById('queueStatusLabel').textContent = dashboard
        ? (dashboard.is_active ? 'Accepting customers at both windows.' : 'Ticket requests paused. Waiting customers can still be served.')
        : 'Unable to connect to the queue.';
    document.getElementById('adminIrStatus').textContent = dashboard?.ir_status || 'Unavailable';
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

async function performAction(action) {
    if (busy || !dashboard) return;
    busy = true;
    ++revision;
    const counterId = selectedWindow;
    const wasActive = dashboard.is_active;
    render();
    showMessage('Saving...');
    try {
        const fields = new FormData();
        fields.append('action', action);
        fields.append('counter_id', String(counterId));
        fields.append('csrf', csrfToken);
        if (action === 'set_queue_status') fields.append('is_active', wasActive ? '0' : '1');
        const response = await fetch('../api/api.php', { method: 'POST', body: fields });
        const result = await response.json();
        if (response.status === 401) {
            window.location.assign('../auth/login.php');
            return;
        }
        if (!response.ok || !['success', 'empty'].includes(result.status)) {
            throw new Error(result.message || 'Unable to update the queue.');
        }
        if (fetching) await fetching;
        await fetchAdminData();
        if (!dashboard) return;
        if (result.status === 'empty') showMessage(result.message);
        else if (action === 'call_next') showMessage(`${ticket(result.serving_number)} called to Window ${counterId}.`);
        else if (action === 'recall_current') showMessage(`${ticket(result.serving_number)} recalled to Window ${counterId}.`);
        else if (action === 'complete_service') showMessage(`Service completed at Window ${counterId}.`);
        else showMessage(result.is_active ? 'Ticket requests resumed.' : 'Ticket requests paused.');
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
    selectedWindow = Number(windowSelect.value);
    try { localStorage.setItem('smartQueueWindow', String(selectedWindow)); } catch (_) { /* Selection still works without storage. */ }
    showMessage('');
    render();
});
document.getElementById('callNextButton').addEventListener('click', () => performAction('call_next'));
document.getElementById('recallButton').addEventListener('click', () => performAction('recall_current'));
document.getElementById('completeButton').addEventListener('click', () => performAction('complete_service'));
document.getElementById('pauseQueueButton').addEventListener('click', () => performAction('set_queue_status'));

function updateClock() {
    const now = new Date();
    const date = now.toLocaleDateString('en-US', { timeZone: 'Asia/Bangkok', weekday: 'long', month: 'short', day: 'numeric', year: 'numeric' });
    const clock = document.getElementById('liveClock');
    clock.dateTime = now.toISOString();
    clock.textContent = date + ' ~ ' + now.toLocaleTimeString('en-US', { timeZone: 'Asia/Bangkok', hour12: true });
}
updateClock();
setInterval(updateClock, 1000);
fetchAdminData();
setInterval(() => { if (!busy) fetchAdminData(); }, 2000);
