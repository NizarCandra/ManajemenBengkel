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
    const form = input.closest('form');
    const updatePickupMode = () => {
        const pickupSelected = form?.querySelector('[data-pickup-choice][value="pickup"]')?.checked;
        form?.querySelector('[data-pickup-fields]')?.classList.toggle('hidden', !pickupSelected);
        const pickupTime = form?.querySelector('[data-pickup-time]');
        if (pickupTime) pickupTime.required = Boolean(pickupSelected);
    };

    input.addEventListener('change', updatePickupMode);
    updatePickupMode();
});

all('[data-pickup-mode]').forEach((input) => {
    const form = input.closest('form');
    const pickupTime = form?.querySelector('[data-pickup-time]');
    if (!pickupTime) return;

    const updatePickupRequirement = () => {
        pickupTime.required = input.value === 'pickup';
    };

    input.addEventListener('change', updatePickupRequirement);
    updatePickupRequirement();
});

all('[data-pickup-time]').forEach((pickupSelect) => {
    const form = pickupSelect.closest('form');
    const serviceDate = form?.querySelector('[data-service-date], [name="date"], [name="service_date"]');
    const serviceTime = form?.querySelector('[data-service-slot], [name="time"], [name="service_time"]');
    const pickupHelp = form?.querySelector('[data-pickup-time-help]');

    if (!serviceDate || !serviceTime) return;

    const updatePickupTimes = () => {
        const previousValue = pickupSelect.value || pickupSelect.dataset.oldTime || '';
        const serviceTimeValue = serviceTime.value.slice(0, 5);
        const serviceTimeParts = serviceTimeValue.split(':').map(Number);
        const serviceMinutes = serviceTimeParts.length === 2
            && serviceTimeParts.every(Number.isFinite)
            ? serviceTimeParts[0] * 60 + serviceTimeParts[1]
            : NaN;

        pickupSelect.replaceChildren();

        const placeholder = document.createElement('option');
        placeholder.value = '';

        if (!serviceDate.value || !Number.isFinite(serviceMinutes)) {
            placeholder.textContent = 'Pilih jam servis terlebih dahulu';
            pickupSelect.append(placeholder);
            pickupSelect.disabled = true;
            if (pickupHelp) pickupHelp.textContent = 'Jadwal jemput minimal 2 jam sebelum servis.';
            return;
        }

        const latestPickupMinutes = serviceMinutes - 120;
        const now = new Date();
        const today = [
            now.getFullYear(),
            String(now.getMonth() + 1).padStart(2, '0'),
            String(now.getDate()).padStart(2, '0'),
        ].join('-');
        const earliestPickupMinutes = serviceDate.value === today
            ? Math.ceil((now.getHours() * 60 + now.getMinutes()) / 30) * 30
            : 0;
        const firstSlot = Math.ceil(earliestPickupMinutes / 30) * 30;
        const lastSlot = Math.floor(latestPickupMinutes / 30) * 30;

        if (firstSlot > lastSlot) {
            placeholder.textContent = 'Tidak ada jam jemput yang memenuhi jeda 2 jam';
            pickupSelect.append(placeholder);
            pickupSelect.disabled = true;
            if (pickupHelp) pickupHelp.textContent = 'Pilih jadwal servis yang memberi waktu jemput minimal 2 jam sebelumnya.';
            return;
        }

        placeholder.textContent = 'Pilih jam jemput';
        pickupSelect.append(placeholder);

        for (let minutes = firstSlot; minutes <= lastSlot; minutes += 30) {
            const hour = String(Math.floor(minutes / 60)).padStart(2, '0');
            const minute = String(minutes % 60).padStart(2, '0');
            const value = `${hour}:${minute}`;
            const option = document.createElement('option');
            option.value = value;
            option.textContent = `${value} WIB`;
            pickupSelect.append(option);
        }

        pickupSelect.disabled = false;
        pickupSelect.value = [...pickupSelect.options].some((option) => option.value === previousValue)
            ? previousValue
            : '';
        pickupSelect.dataset.oldTime = '';
        if (pickupHelp) {
            pickupHelp.textContent = `Pilih jam jemput paling lambat ${String(Math.floor(latestPickupMinutes / 60)).padStart(2, '0')}:${String(latestPickupMinutes % 60).padStart(2, '0')} WIB (minimal 2 jam sebelum servis).`;
        }
    };

    serviceDate.addEventListener('change', updatePickupTimes);
    serviceTime.addEventListener('change', updatePickupTimes);
    updatePickupTimes();
});

all('[data-booking-slots]').forEach((form) => {
    const dateInput = form.querySelector('[data-service-date]');
    const timeSelect = form.querySelector('[data-service-slot]');
    const slotHelp = form.querySelector('[data-slot-help]');
    const errorBox = form.querySelector('[data-booking-error]');
    let activeRequest;

    if (!dateInput || !timeSelect) return;

    const loadSlots = async () => {
        activeRequest?.abort();

        if (!dateInput.value) {
            timeSelect.replaceChildren(new Option('Pilih tanggal terlebih dahulu', ''));
            timeSelect.disabled = true;
            slotHelp.textContent = 'Pilih tanggal untuk melihat jam booking.';
            return;
        }

        activeRequest = new AbortController();
        timeSelect.replaceChildren(new Option('Memuat jam tersedia...', ''));
        timeSelect.disabled = true;
        slotHelp.textContent = 'Sedang memeriksa jadwal servis...';
        errorBox.textContent = '';
        errorBox.classList.add('hidden');

        try {
            const url = new URL(timeSelect.dataset.slotUrl, window.location.origin);
            url.searchParams.set('date', dateInput.value);
            const response = await fetch(url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: activeRequest.signal,
            });

            if (!response.ok) throw new Error('Gagal mengambil jadwal servis.');

            const result = await response.json();
            const slots = result.slots || [];
            timeSelect.replaceChildren(new Option('Pilih jam booking', ''));
            let availableCount = 0;

            slots.forEach((slot) => {
                const option = new Option(slot.label || `${slot.value} WIB`, slot.value);
                if (!slot.available) {
                    option.disabled = true;
                    option.textContent += slot.notice_met ? ' (Penuh)' : ' (Belum bisa dipesan)';
                } else {
                    availableCount += 1;
                }
                timeSelect.append(option);
            });

            if (availableCount === 0) {
                timeSelect.replaceChildren(new Option('Tidak ada jam tersedia', ''));
                timeSelect.disabled = true;
                slotHelp.textContent = 'Silakan pilih tanggal servis lainnya.';
                return;
            }

            const oldTime = timeSelect.dataset.oldTime || '';
            if (slots.some((slot) => slot.value === oldTime && slot.available)) {
                timeSelect.value = oldTime;
            }
            timeSelect.dataset.oldTime = '';
            timeSelect.disabled = false;
            slotHelp.textContent = 'Pilih salah satu jam booking yang tersedia.';
            timeSelect.dispatchEvent(new Event('change', { bubbles: true }));
        } catch (error) {
            if (error.name === 'AbortError') return;

            timeSelect.replaceChildren(new Option('Gagal memuat jam tersedia', ''));
            timeSelect.disabled = true;
            slotHelp.textContent = 'Terjadi kesalahan saat mengambil jadwal.';
            errorBox.textContent = error.message || 'Terjadi kesalahan saat memuat jadwal.';
            errorBox.classList.remove('hidden');
            console.error('Booking slots error:', error);
        }
    };

    dateInput.addEventListener('change', loadSlots);
    if (dateInput.value) loadSlots();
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
