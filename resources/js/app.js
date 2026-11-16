import './bootstrap';

const all = (selector) => document.querySelectorAll(selector);
const themeKey = 'bengkel-theme';

function applyTheme(theme) {
    document.documentElement.dataset.theme = theme;

    const button = document.querySelector('[data-theme-toggle]');
    if (button) {
        button.textContent = theme === 'dark' ? 'Tema terang' : 'Tema gelap';
    }

    localStorage.setItem(themeKey, theme);
}

applyTheme(localStorage.getItem(themeKey) || 'light');

document.querySelector('[data-theme-toggle]')?.addEventListener('click', () => {
    const nextTheme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    applyTheme(nextTheme);
});

const navigation = document.getElementById('ops-navigation');
const navigationToggle = document.querySelector('[data-nav-toggle]');
const navigationClose = document.querySelector('[data-nav-close]');

function setNavigation(open) {
    if (!navigation || !navigationToggle) return;

    navigation.classList.toggle('is-open', open);
    document.body.classList.toggle('nav-open', open);
    navigationToggle.setAttribute('aria-expanded', String(open));
}

navigationToggle?.addEventListener('click', () => {
    setNavigation(!navigation?.classList.contains('is-open'));
});

navigationClose?.addEventListener('click', () => setNavigation(false));

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') setNavigation(false);
});

window.addEventListener('resize', () => {
    if (window.innerWidth > 799) setNavigation(false);
});

all('[data-dialog]').forEach((button) => {
    button.addEventListener('click', () => {
        document.getElementById(button.dataset.dialog)?.showModal();
    });
});

all('[data-action]').forEach((button) => {
    button.addEventListener('click', () => {
        const form = document.getElementById('quick-action');
        const action = document.getElementById('quick-action-value');

        if (!form || !action) return;

        action.value = button.dataset.action;
        form.submit();
    });
});

all('[data-pickup-choice]').forEach((input) => {
    input.addEventListener('change', () => {
        const pickupSelected = document.querySelector('[data-pickup-choice][value="pickup"]')?.checked;
        document.querySelector('[data-pickup-fields]')?.classList.toggle('hidden', !pickupSelected);
    });
});

all('[data-print]').forEach((button) => {
    button.addEventListener('click', () => window.print());
});

function initDeviceClock() {
    const heading = document.querySelector('.ops-header p');
    if (!heading) return;

    const clock = document.createElement('time');
    clock.className = 'ops-live-clock';
    heading.append(clock);

    const update = () => {
        const now = new Date();
        clock.dateTime = now.toISOString();
        clock.textContent = new Intl.DateTimeFormat('id-ID', {
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: false,
        }).format(now);
    };

    update();
    window.setInterval(update, 1000);
}

initDeviceClock();

function initLoginAccess() {
    const page = document.querySelector('.login-page');
    const access = new URLSearchParams(window.location.search).get('akses');
    if (!page || !['customer', 'staff'].includes(access)) return;

    const staff = access === 'staff';
    const title = staff ? 'Masuk petugas' : 'Masuk customer';
    const subtitle = staff
        ? 'Untuk Manager, Kasir, dan Mekanik yang terdaftar.'
        : 'Masuk untuk booking, tracking, dan melihat invoice.';
    const form = page.querySelector('form');

    page.querySelector('.login-kicker')?.replaceChildren(staff ? 'AKSES PETUGAS' : 'AKSES CUSTOMER');
    page.querySelector('.login-form h2')?.replaceChildren(title);
    page.querySelector('.login-subtitle')?.replaceChildren(subtitle);
    page.querySelector('.login-submit')?.replaceChildren(title);

    if (form && !form.querySelector('input[name="access"]')) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'access';
        input.value = access;
        form.prepend(input);
    }
}

initLoginAccess();

// Tautan dan teks autentikasi dibuat netral tanpa mengubah role default di server.
document.querySelector('.login-options a[href="#"]')?.setAttribute('href', '/forgot-password');
document.querySelector('.login-help a')?.replaceChildren('Buat akun');
document.querySelector('.register-quote span')?.replaceChildren('AKUN BARU');
document.querySelector('.register-form h2')?.replaceChildren('Daftar akun');
document.querySelector('.register-submit')?.replaceChildren('Buat akun');
