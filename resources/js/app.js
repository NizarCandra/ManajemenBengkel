import './bootstrap';

const all = (selector) => document.querySelectorAll(selector);
const themeKey = 'bengkel-theme';

function applyTheme(theme) {
    document.documentElement.dataset.theme = theme;
    const button = document.querySelector('[data-theme-toggle]');
    if (button) button.textContent = theme === 'dark' ? '☀ Tema terang' : '☾ Tema gelap';
    localStorage.setItem(themeKey, theme);
}

applyTheme(localStorage.getItem(themeKey) || 'light');
document.querySelector('[data-theme-toggle]')?.addEventListener('click', () => {
    applyTheme(document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark');
});

all('[data-dialog]').forEach((button) => button.addEventListener('click', () => {
    document.getElementById(button.dataset.dialog)?.showModal();
}));

all('[data-action]').forEach((button) => button.addEventListener('click', () => {
    const form = document.getElementById('quick-action');
    const action = document.getElementById('quick-action-value');
    if (form && action) {
        action.value = button.dataset.action;
        form.submit();
    }
}));

all('[data-pickup-choice]').forEach((input) => input.addEventListener('change', () => {
    const selected = document.querySelector('[data-pickup-choice][value="pickup"]')?.checked;
    document.querySelector('[data-pickup-fields]')?.classList.toggle('hidden', !selected);
}));

all('[data-print]').forEach((button) => button.addEventListener('click', () => window.print()));

function initDeviceClock() {
    const heading = document.querySelector('.ops-header p');
    if (!heading) return;
    const clock = document.createElement('time');
    clock.className = 'ops-live-clock';
    heading.append(clock);
    const update = () => {
        clock.dateTime = new Date().toISOString();
        clock.textContent = new Intl.DateTimeFormat('id-ID', {
            hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false,
        }).format(new Date());
    };
    update();
    window.setInterval(update, 1000);
}

initDeviceClock();

// Halaman masuk/daftar memakai bahasa netral; peran customer tetap ditetapkan server.
if (['/login', '/register'].includes(window.location.pathname)) {
    const replacements = new Map([
        ['PELANGGAN BARU', 'AKUN BARU'],
        ['Daftar sebagai pelanggan', 'Buat akun'],
        ['Buat akun pelanggan', 'Buat akun'],
    ]);
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    const nodes = [];
    while (walker.nextNode()) nodes.push(walker.currentNode);
    nodes.forEach((node) => {
        const replacement = replacements.get(node.nodeValue.trim());
        if (replacement) node.nodeValue = node.nodeValue.replace(node.nodeValue.trim(), replacement);
    });
}

document.querySelector('.login-options a[href="#"]')?.setAttribute('href', '/forgot-password');
