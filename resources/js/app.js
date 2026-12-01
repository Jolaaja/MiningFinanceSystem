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
