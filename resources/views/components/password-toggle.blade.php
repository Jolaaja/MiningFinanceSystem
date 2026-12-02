@props(['target'])

<button
    class="password-toggle"
    type="button"
    data-password-toggle
    aria-controls="{{ $target }}"
    aria-label="Tampilkan kata sandi"
    aria-pressed="false"
>
    <svg viewBox="0 0 24 24" aria-hidden="true">
        <path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"/>
        <circle cx="12" cy="12" r="2.5"/>
        <path class="password-toggle__slash" d="m3.5 3.5 17 17"/>
    </svg>
</button>
