'use strict';

const windowsContainer = document.getElementById('publicWindows');
const waitingList = document.getElementById('waitingList');
let fetching = false;
let waitingSignature = null;

function ticket(number) {
    return number === null || number === undefined || Number(number) === 0
        ? '-----' : '#' + String(number).padStart(4, '0');
}

function renderWindows(windows) {
    const ids = windows.map(window => String(window.counter_id));
    const cards = Array.from(windowsContainer.querySelectorAll('[data-window]'));
    if (cards.map(card => card.dataset.window).join(',') !== ids.join(',')) {
        windowsContainer.replaceChildren(...windows.map(window => {
            const card = document.getElementById('publicWindowTemplate').content.firstElementChild.cloneNode(true);
            card.dataset.window = String(window.counter_id);
            card.querySelector('h2').textContent = `Window ${window.counter_id}`;
            return card;
        }));
    }
    windows.forEach(window => {
        const card = windowsContainer.querySelector(`[data-window="${window.counter_id}"]`);
        card.querySelector('.window-ticket').textContent = ticket(window.now_serving);
        const badge = card.querySelector('.window-status');
        const serving = Number(window.now_serving) > 0;
        badge.textContent = serving ? 'Serving' : 'Available';
        badge.className = 'window-status ' + (serving ? 'serving' : 'available');
    });
    if (!windows.length) showEmpty(windowsContainer, 'No service windows available.');
}

function showEmpty(container, text) {
    const message = document.createElement('p');
    message.className = 'empty-message';
    message.textContent = text;
    container.replaceChildren(message);
}

function renderWaiting(numbers) {
    const signature = JSON.stringify(numbers);
    if (signature === waitingSignature) return;
    waitingSignature = signature;
    const scroll = waitingList.scrollTop;
    waitingList.replaceChildren(...numbers.map(number => {
        const item = document.createElement('p');
        item.className = 'waiting-ticket';
        item.textContent = ticket(number);
        return item;
    }));
    if (!numbers.length) showEmpty(waitingList, 'No customers waiting.');
    waitingList.scrollTop = scroll;
}

async function fetchDashboardData() {
    if (fetching) return;
    fetching = true;
    try {
        const response = await fetch('../api/api.php?action=get_dashboard_data', { cache: 'no-store' });
        const data = await response.json();
        if (!response.ok || !Array.isArray(data.windows) || !Array.isArray(data.next_in_line)) {
            throw new Error('Queue unavailable.');
        }
        renderWindows(data.windows);
        renderWaiting(data.next_in_line);
    } catch (_) {
        const cards = windowsContainer.querySelectorAll('[data-window]');
        cards.forEach(card => {
            card.querySelector('.window-ticket').textContent = '-----';
            const badge = card.querySelector('.window-status');
            badge.textContent = 'Unavailable';
            badge.className = 'window-status unavailable';
        });
        if (!cards.length) showEmpty(windowsContainer, 'Service windows unavailable. Reconnecting...');
        showEmpty(waitingList, 'Queue unavailable. Reconnecting...');
        waitingSignature = null;
    } finally {
        fetching = false;
    }
}

function updateClock() {
    const now = new Date();
    const date = now.toLocaleDateString('en-US', { timeZone: 'Asia/Bangkok', weekday: 'long', month: 'short', day: 'numeric', year: 'numeric' });
    const clock = document.getElementById('liveClock');
    clock.dateTime = now.toISOString();
    clock.textContent = date + ' ~ ' + now.toLocaleTimeString('en-US', { timeZone: 'Asia/Bangkok', hour12: true });
}

updateClock();
setInterval(updateClock, 1000);
fetchDashboardData();
setInterval(fetchDashboardData, 2000);
