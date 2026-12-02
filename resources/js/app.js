const themeToggleButtons = document.querySelectorAll('[data-theme-toggle]');

const updateThemeControls = (theme) => {
    const isDark = theme === 'dark';

    document.documentElement.dataset.theme = isDark ? 'dark' : 'light';
    themeToggleButtons.forEach((toggle) => {
        if (!(toggle instanceof HTMLButtonElement)) {
            return;
        }

        const label = isDark ? 'Aktifkan mode terang' : 'Aktifkan mode malam';

        toggle.setAttribute('aria-label', label);
        toggle.setAttribute('title', label);

        const visibleLabel = toggle.querySelector('[data-theme-label]');

        if (visibleLabel) {
            visibleLabel.textContent = isDark ? 'Mode terang' : 'Mode malam';
        }
    });
};

updateThemeControls(document.documentElement.dataset.theme);

themeToggleButtons.forEach((toggle) => {
    if (!(toggle instanceof HTMLButtonElement)) {
        return;
    }

    toggle.addEventListener('click', () => {
        const nextTheme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';

        updateThemeControls(nextTheme);

        try {
            localStorage.setItem('nkm-finance-theme', nextTheme);
        } catch (error) {
            console.error('Preferensi tema tidak dapat disimpan ke penyimpanan browser.', error);
        }
    });
});

const appSplash = document.querySelector('[data-app-splash]');

if (appSplash instanceof HTMLDivElement) {
    const splashStorageKey = 'nkm-finance-splash-shown';
    let shouldShowSplash = true;

    try {
        shouldShowSplash = sessionStorage.getItem(splashStorageKey) !== 'true';

        if (shouldShowSplash) {
            sessionStorage.setItem(splashStorageKey, 'true');
        }
    } catch (error) {
        console.warn('Penyimpanan sesi browser tidak tersedia; splash dapat muncul kembali di halaman lain.', error);
    }

    if (shouldShowSplash) {
        appSplash.hidden = false;
        const pageContent = Array.from(document.body.children).filter((element) => element !== appSplash);

        pageContent.forEach((element) => {
            if (element instanceof HTMLElement) {
                element.inert = true;
            }
        });

        appSplash.addEventListener('animationend', (event) => {
            if (event.animationName === 'app-splash-exit') {
                appSplash.hidden = true;
                pageContent.forEach((element) => {
                    if (element instanceof HTMLElement) {
                        element.inert = false;
                    }
                });
            }
        });
    }
}

document.querySelectorAll('[data-password-toggle]').forEach((toggle) => {
    if (!(toggle instanceof HTMLButtonElement)) {
        return;
    }

    const inputId = toggle.getAttribute('aria-controls');
    const passwordInput = inputId ? document.getElementById(inputId) : null;

    if (!(passwordInput instanceof HTMLInputElement)) {
        return;
    }

    toggle.addEventListener('click', () => {
        const isVisible = passwordInput.type === 'text';

        passwordInput.type = isVisible ? 'password' : 'text';
        toggle.setAttribute('aria-pressed', String(!isVisible));
        toggle.setAttribute('aria-label', isVisible ? 'Tampilkan kata sandi' : 'Sembunyikan kata sandi');
    });
});

document.querySelectorAll('[data-worklog-duration]').forEach((form) => {
    const startField = form.querySelector('#start_time');
    const endField = form.querySelector('#end_time');
    const preview = form.querySelector('#duration-preview');

    if (!startField || !endField || !preview) {
        return;
    }

    const updateDuration = () => {
        if (!startField.value || !endField.value) {
            preview.textContent = 'Isi jam mulai dan selesai untuk melihat perkiraan durasi.';
            return;
        }

        const [startHour, startMinute] = startField.value.split(':').map(Number);
        const [endHour, endMinute] = endField.value.split(':').map(Number);
        const start = startHour * 60 + startMinute;
        let end = endHour * 60 + endMinute;

        if (start === end) {
            preview.textContent = 'Jam mulai dan selesai tidak boleh sama.';
            return;
        }

        const endsNextDay = end < start;

        if (endsNextDay) {
            end += 24 * 60;
        }

        const duration = end - start;
        const hours = Math.floor(duration / 60);
        const minutes = duration % 60;
        const durationText = `${hours} jam${minutes > 0 ? ` ${minutes} menit` : ''}`;

        preview.textContent = `Perkiraan durasi: ${durationText}${endsNextDay ? ' · selesai esok hari' : ''}. Tanggal laporan mengikuti tanggal mulai.`;
    };

    startField.addEventListener('input', updateDuration);
    endField.addEventListener('input', updateDuration);
    updateDuration();
});

document.querySelectorAll('[data-hour-meter-select]').forEach((equipmentSelect) => {
    const form = equipmentSelect.closest('form');
    const meterFields = form?.querySelector('[data-meter-fields]');

    if (!meterFields) {
        return;
    }

    const updateMeterFields = () => {
        const selectedOption = equipmentSelect.selectedOptions[0];
        const usesHourMeter = selectedOption?.dataset.usesHourMeter === '1';

        meterFields.hidden = !usesHourMeter;
        meterFields.querySelectorAll('input').forEach((input) => {
            input.disabled = !usesHourMeter;
        });
    };

    equipmentSelect.addEventListener('change', updateMeterFields);
    updateMeterFields();
});

document.querySelectorAll('form[data-meter-settings]').forEach((form) => {
    const meterToggle = form.querySelector('[data-meter-toggle]');
    const intervalField = form.querySelector('[data-meter-interval]');

    if (!meterToggle || !intervalField) {
        return;
    }

    const updateIntervalField = () => {
        intervalField.hidden = !meterToggle.checked;
        intervalField.querySelectorAll('input').forEach((input) => {
            input.disabled = !meterToggle.checked;
        });
    };

    meterToggle.addEventListener('change', updateIntervalField);
    updateIntervalField();
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    const submitter = event.submitter;

    if (!(form instanceof HTMLFormElement) || form.method === 'get' || !(submitter instanceof HTMLButtonElement)) {
        return;
    }

    if (form.dataset.submitting === 'true') {
        event.preventDefault();
        return;
    }

    form.dataset.submitting = 'true';
    submitter.dataset.originalContent = submitter.innerHTML;
    submitter.setAttribute('aria-busy', 'true');
    submitter.textContent = submitter.dataset.loadingLabel || 'Memproses...';
});

window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-submitting="true"]').forEach((form) => {
        form.removeAttribute('data-submitting');
        form.querySelectorAll('button[aria-busy="true"]').forEach((button) => {
            button.removeAttribute('aria-busy');
            button.innerHTML = button.dataset.originalContent || button.innerHTML;
            delete button.dataset.originalContent;
        });
    });
});

const unreadNotificationCount = document.querySelector('[data-unread-notification-count]');

if (unreadNotificationCount) {
    const refreshUnreadNotificationCount = async () => {
        if (document.visibilityState === 'hidden') {
            return;
        }

        const response = await fetch(unreadNotificationCount.dataset.countUrl, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error(`Notifikasi gagal diperbarui (HTTP ${response.status}).`);
        }

        const payload = await response.json();

        if (!Number.isSafeInteger(payload.count) || payload.count < 0) {
            throw new Error('Jumlah notifikasi yang diterima tidak valid.');
        }

        unreadNotificationCount.textContent = payload.count > 99 ? '99+' : String(payload.count);
        unreadNotificationCount.hidden = payload.count === 0;
        unreadNotificationCount.setAttribute('aria-label', `${payload.count} notifikasi belum dibaca`);
        unreadNotificationCount.closest('a')?.setAttribute(
            'aria-label',
            `Notifikasi, ${payload.count} belum dibaca`,
        );
    };

    const refreshWithErrorLogging = () => {
        refreshUnreadNotificationCount().catch((error) => {
            console.error('Gagal memperbarui jumlah notifikasi:', error);
        });
    };

    window.setInterval(refreshWithErrorLogging, 60_000);
    document.addEventListener('visibilitychange', refreshWithErrorLogging);
}

const mobileMenuToggle = document.querySelector('[data-mobile-menu-toggle]');
const mobileMenuBackdrop = document.querySelector('[data-mobile-menu-close]');
const primaryNavigation = document.querySelector('#primary-navigation');

if (mobileMenuToggle && mobileMenuBackdrop && primaryNavigation) {
    const closeMobileMenu = (restoreFocus = false) => {
        document.body.classList.remove('mobile-menu-open');
        mobileMenuToggle.setAttribute('aria-expanded', 'false');
        mobileMenuToggle.setAttribute('aria-label', 'Buka menu');

        if (restoreFocus) {
            mobileMenuToggle.focus();
        }
    };

    mobileMenuToggle.addEventListener('click', () => {
        const isOpen = document.body.classList.contains('mobile-menu-open');

        if (isOpen) {
            closeMobileMenu(true);
            return;
        }

        document.body.classList.add('mobile-menu-open');
        mobileMenuToggle.setAttribute('aria-expanded', 'true');
        mobileMenuToggle.setAttribute('aria-label', 'Tutup menu');
        primaryNavigation.querySelector('a')?.focus();
    });

    mobileMenuBackdrop.addEventListener('click', () => {
        closeMobileMenu(true);
    });

    primaryNavigation.addEventListener('click', (event) => {
        if (event.target instanceof Element && event.target.closest('a')) {
            closeMobileMenu();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && document.body.classList.contains('mobile-menu-open')) {
            closeMobileMenu(true);
        }
    });

    window.addEventListener('resize', () => {
        if (window.innerWidth > 720) {
            closeMobileMenu();
        }
    });
}
