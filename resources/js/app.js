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

applyTheme('light');

document.querySelector('[data-theme-toggle]')?.addEventListener('click', () => {
    // Keep theme on light only
    applyTheme('light');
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

// Numeric fields intentionally use text inputs so their visual style stays
// consistent, but letters and symbols are removed immediately.
all('input[inputmode="numeric"]').forEach((input) => {
    input.addEventListener('input', () => {
        input.value = input.value.replace(/\D/g, '');
    });
});

function initServiceSlots(form) {
    const dateInput = form.querySelector('[name="date"]');
    const slotSelect = form.querySelector('[data-service-slot]');
    const help = form.querySelector('[data-slot-help]');
    if (!dateInput || !slotSelect || !slotSelect.dataset.slotUrl) return;

    const setMessage = (message) => { if (help) help.textContent = message; };
    const loadSlots = async () => {
        if (!dateInput.value) {
            slotSelect.innerHTML = '<option value="">Pilih tanggal terlebih dahulu</option>';
            slotSelect.disabled = true;
            setMessage('Pilih tanggal untuk melihat slot 1 jam yang tersedia.');
            return;
        }

        const selected = slotSelect.value;
        slotSelect.disabled = true;
        slotSelect.innerHTML = '<option value="">Memuat slot…</option>';
        setMessage('Memeriksa slot dan waktu booking...');
        try {
            const response = await fetch(`${slotSelect.dataset.slotUrl}?date=${encodeURIComponent(dateInput.value)}`, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Slot tidak tersedia');
            const payload = await response.json();
            const options = payload.slots.map((slot) => {
                const option = document.createElement('option');
                option.value = slot.value;
                option.textContent = slot.available
                    ? `${slot.label} · tersedia`
                    : (slot.notice_met ? `${slot.label} · sudah terisi` : `${slot.label} · belum bisa dipesan`);
                option.disabled = !slot.available;
                option.selected = slot.value === selected && slot.available;
                return option;
            });
            slotSelect.replaceChildren(new Option('Pilih jam servis', ''), ...options);
            slotSelect.disabled = false;
            setMessage('Satu slot = 1 jam dan hanya 1 booking online. Slot Dzuhur dan Ashar ditutup; booking minimal 2 jam sebelum jadwal.');
        } catch {
            slotSelect.innerHTML = '<option value="">Slot belum dapat dimuat</option>';
            setMessage('Coba pilih tanggal lagi atau muat ulang halaman.');
        }
    };

    dateInput.addEventListener('change', loadSlots);
    if (dateInput.value) loadSlots();
}

all('[data-print]').forEach((button) => {
    button.addEventListener('click', () => window.print());
});

function showBookingError(form, message) {
    const errorBox = form.querySelector('[data-booking-error]');
    if (!errorBox) return;

    errorBox.textContent = message;
    errorBox.classList.remove('hidden');
}

function clearBookingError(form) {
    const errorBox = form.querySelector('[data-booking-error]');
    if (!errorBox) return;

    errorBox.textContent = '';
    errorBox.classList.add('hidden');
}

function validateBookingForm(form) {
    const date = form.querySelector('[name="date"]');
    const time = form.querySelector('[name="time"]');
    const complaint = form.querySelector('[name="complaint"]');
    const pickupRadio = form.querySelector('[name="pickup"]:checked');
    const pickupTime = form.querySelector('[name="pickup_time"]');
    const pickupAddress = form.querySelector('[name="address"]');

    if (!date || !date.value) {
        showBookingError(form, 'The date field is required.');
        date?.focus();
        return false;
    }

    if (!time || !time.value) {
        showBookingError(form, 'The time field is required.');
        time?.focus();
        return false;
    }

    if (!complaint || complaint.value.trim().length < 5) {
        showBookingError(form, 'Please write a clearer complaint so the workshop can understand the issue.');
        complaint?.focus();
        return false;
    }

    if (pickupRadio && pickupRadio.value === 'pickup' && (!pickupTime || !pickupTime.value)) {
        showBookingError(form, 'Pickup time is required when you choose antar jemput.');
        pickupTime?.focus();
        return false;
    }

    if (pickupRadio && pickupRadio.value === 'pickup' && (!pickupAddress || !pickupAddress.value.trim())) {
        showBookingError(form, 'Pickup address is required when you choose antar jemput.');
        pickupAddress?.focus();
        return false;
    }

    clearBookingError(form);
    return true;
}

document.querySelectorAll('.booking-form').forEach((form) => {
    form.noValidate = true;
    initServiceSlots(form);

    form.addEventListener('invalid', (event) => {
        event.preventDefault();
        event.stopPropagation();

        const target = event.target;
        if (target instanceof HTMLElement) {
            target.setCustomValidity('');
        }

        validateBookingForm(form);
    }, true);

    form.addEventListener('submit', (event) => {
        if (!validateBookingForm(form)) {
            event.preventDefault();
        }
    });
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

function initLiveWorkspace() {
    const liveUrl = window.__BENGKEL_APP__?.liveUrl;
    const heading = document.querySelector('.ops-header p');
    if (!liveUrl || !heading) return;

    const liveStatus = document.createElement('span');
    liveStatus.className = 'ops-live-status';
    liveStatus.setAttribute('role', 'status');
    liveStatus.textContent = 'Live';
    heading.append(liveStatus);

    let currentVersion = window.__BENGKEL_APP__?.liveVersion ?? null;
    let hasUnsavedChanges = false;
    let refreshPending = false;

    document.addEventListener('input', (event) => {
        if (event.target instanceof HTMLElement && event.target.closest('#ops-content form')) {
            hasUnsavedChanges = true;
        }
    });
    document.addEventListener('change', (event) => {
        if (event.target instanceof HTMLElement && event.target.closest('#ops-content form')) {
            hasUnsavedChanges = true;
        }
    });
    document.addEventListener('submit', (event) => {
        if (event.target instanceof HTMLFormElement && event.target.closest('#ops-content')) {
            hasUnsavedChanges = false;
        }
    });

    const showRefreshAction = () => {
        if (document.querySelector('[data-live-refresh]')) return;
        const notice = document.createElement('div');
        notice.className = 'ops-alert success ops-live-notice';
        notice.dataset.liveRefresh = 'true';
        notice.innerHTML = '<span>Ada pembaruan dari role lain.</span> <button type="button">Muat ulang data</button>';
        notice.querySelector('button')?.addEventListener('click', () => window.location.reload());
        document.querySelector('#ops-content')?.prepend(notice);
    };

    const checkForUpdates = async () => {
        if (document.hidden) return;
        try {
            const response = await fetch(liveUrl, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            if (response.status === 401) {
                liveStatus.textContent = 'Sesi berakhir';
                return;
            }
            if (!response.ok) throw new Error('Live check failed');

            const payload = await response.json();
            liveStatus.textContent = 'Live';
            if (currentVersion === payload.version || refreshPending) return;

            refreshPending = true;
            if (hasUnsavedChanges) {
                showRefreshAction();
                return;
            }
            window.location.reload();
        } catch {
            liveStatus.textContent = 'Menyambung…';
        }
    };

    checkForUpdates();
    window.setInterval(checkForUpdates, 10000);
}

initLiveWorkspace();

// Tautan dan teks autentikasi dibuat netral tanpa mengubah role default di server.
document.querySelector('.login-options a[href="#"]')?.setAttribute('href', '/forgot-password');
document.querySelector('.login-help a')?.replaceChildren('Buat akun');
const loginHelp = document.querySelector('.login-help');
if (loginHelp) {
    const guestBookingLink = document.createElement('a');
    guestBookingLink.href = '/booking';
    guestBookingLink.textContent = 'Booking servis tanpa akun';
    loginHelp.append(document.createElement('br'), guestBookingLink);
}
document.querySelector('.register-quote span')?.replaceChildren('AKUN BARU');
document.querySelector('.register-form h2')?.replaceChildren('Daftar akun');
document.querySelector('.register-submit')?.replaceChildren('Buat akun');
