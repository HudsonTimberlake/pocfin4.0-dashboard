import Alpine from '@alpinejs/csp';

// Alpine's CSP build: no eval, so every component lives here, not in the markup.
Alpine.data('toggle', () => ({
    open: false,
    flip() { this.open = ! this.open; },
    shut() { this.open = false; },
}));

// D8 grant panel: which action is picked.
Alpine.data('grant', () => ({
    action: 'months',
    pick(event) { this.action = event.target.value; },
    get isMonths() { return this.action === 'months'; },
    get isUntil() { return this.action === 'until'; },
}));

window.Alpine = Alpine;
Alpine.start();

// The sign-in form tells the API the visitor's time zone, which decides "today".
document.querySelectorAll('input[name="timezone"]').forEach((input) => {
    input.value = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
});

document.querySelectorAll('[data-print]').forEach((button) => button.addEventListener('click', () => window.print()));

document.querySelectorAll('[data-copy]').forEach((button) => button.addEventListener('click', async () => {
    try {
        await navigator.clipboard.writeText(button.dataset.copy);
        const label = button.querySelector('[data-label]') ?? button;
        const before = label.textContent;
        label.textContent = 'Copied';
        setTimeout(() => { label.textContent = before; }, 1600);
    } catch {
        // Clipboard blocked: the text is on the page to copy by hand.
    }
}));

document.querySelectorAll('[data-reveal]').forEach((button) => button.addEventListener('click', () => {
    const input = document.getElementById(button.dataset.reveal);
    input.type = input.type === 'password' ? 'text' : 'password';
    button.setAttribute('aria-pressed', String(input.type === 'text'));
}));

// The idle lock: after the page's minutes without use, lock it (the server checks again on the next request).
const lockForm = document.getElementById('lock-form');

if (lockForm) {
    const minutes = Number(document.body.dataset.idleMinutes || 15);
    let timer;
    const reset = () => {
        clearTimeout(timer);
        timer = setTimeout(() => lockForm.submit(), minutes * 60 * 1000);
    };
    ['mousemove', 'keydown', 'pointerdown', 'scroll', 'touchstart'].forEach((e) => window.addEventListener(e, reset, { passive: true }));
    reset();
}

// While the next page is on its way: a thin progress bar, the page dimmed and a repeat click on the
// same link or form ignored, so people don't click again and again. Cleared when the page shows
// again (back button) and after 20 seconds in case the answer was a download that stays on this page.
const bar = document.createElement('div');
bar.id = 'nav-progress';
bar.setAttribute('aria-hidden', 'true');
document.body.append(bar);

let pending = null;
let clearTimer;

const startLoading = (key) => {
    pending = key;
    document.body.classList.add('is-loading');
    document.getElementById('main')?.setAttribute('aria-busy', 'true');
    clearTimeout(clearTimer);
    clearTimer = setTimeout(stopLoading, 20000);
};

function stopLoading() {
    pending = null;
    document.body.classList.remove('is-loading');
    document.getElementById('main')?.removeAttribute('aria-busy');
}

window.addEventListener('pageshow', stopLoading);

document.addEventListener('click', (event) => {
    const link = event.target.closest?.('a[href]');

    if (! link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (link.target === '_blank' || link.hasAttribute('download') || link.dataset.noLoading !== undefined) return;

    const url = new URL(link.href, location.href);

    if (url.origin !== location.origin || (url.pathname === location.pathname && url.search === location.search && url.hash)) return;

    if (pending === url.href) {
        event.preventDefault();

        return;
    }

    startLoading(url.href);
});

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (event.defaultPrevented || form.target === '_blank' || form.dataset.noLoading !== undefined) return;

    const key = `${form.method}:${form.action}`;

    if (pending === key) {
        event.preventDefault();

        return;
    }

    startLoading(key);
});

// Installable as a desktop app from the sign-in page too: a worker that caches nothing (public/sw.js).
if ('serviceWorker' in navigator && window.isSecureContext) {
    navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {});
}

// A5 Habits: picking an app version shows it straight away.
document.querySelectorAll('select[data-autosubmit]').forEach((select) => select.addEventListener('change', () => select.form.submit()));

// A5 Habits weeks chart: hover (or arrow keys) shows each month's share for that week.
document.querySelectorAll('[data-habits-chart]').forEach((box) => {
    const lines = JSON.parse(box.dataset.lines || '[]');
    const svg = box.querySelector('svg');
    const guide = svg.querySelector('[data-guide]');
    const dots = [...svg.querySelectorAll('[data-dot]')];
    const tip = box.querySelector('[data-tip]');
    const x = (w) => 60 + (w - 1) * 60;
    const y = (p) => 230 - p * 2;
    let week = null;

    const show = (w) => {
        week = Math.min(12, Math.max(1, w));
        guide.setAttribute('x1', x(week)); guide.setAttribute('x2', x(week));
        guide.classList.remove('invisible');
        tip.replaceChildren();
        const head = document.createElement('div');
        head.className = 'mb-1 text-white/70';
        head.textContent = `Week ${week}`;
        tip.append(head);
        lines.forEach((line, i) => {
            const v = line.points[week];
            const has = v !== undefined && v !== null;
            dots[i].classList.toggle('invisible', ! has);
            if (has) { dots[i].setAttribute('cx', x(week)); dots[i].setAttribute('cy', y(v)); }
            const row = document.createElement('div');
            row.className = 'flex items-center gap-2';
            const dot = document.createElement('span');
            dot.className = `size-2.5 rounded-full ${line.dot}`;
            const name = document.createElement('span');
            name.className = 'flex-1';
            name.textContent = line.label;
            const val = document.createElement('span');
            val.className = 'tabular-nums';
            val.textContent = has ? `${v}%` : 'not yet';
            row.append(dot, name, val);
            tip.append(row);
        });
        // Place the tip beside the guide, flipping to the left past the middle.
        const scale = svg.getBoundingClientRect().width / 760;
        const left = x(week) * scale;
        tip.style.left = week > 6 ? `${left - tip.offsetWidth - 12}px` : `${left + 12}px`;
        tip.classList.remove('invisible');
    };
    const hide = () => {
        week = null;
        guide.classList.add('invisible');
        dots.forEach((d) => d.classList.add('invisible'));
        tip.classList.add('invisible');
    };

    svg.addEventListener('pointermove', (e) => {
        const r = svg.getBoundingClientRect();
        show(Math.round(((e.clientX - r.left) / r.width * 760 - 60) / 60) + 1);
    });
    svg.addEventListener('pointerleave', hide);
    svg.addEventListener('blur', hide);
    svg.addEventListener('focus', () => show(week ?? 1));
    svg.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
            e.preventDefault();
            show((week ?? 1) + (e.key === 'ArrowRight' ? 1 : -1));
        } else if (e.key === 'Escape') { hide(); }
    });
});
