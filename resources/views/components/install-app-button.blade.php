<button {{ $attributes->merge(['class' => 'button button-secondary button-small install-app-button']) }} type="button" data-pwa-install aria-haspopup="dialog" aria-controls="pwa-install-dialog">
    <span>Install aplikasi</span>
</button>

<dialog class="pwa-install-dialog" id="pwa-install-dialog" data-pwa-install-dialog aria-labelledby="pwa-install-heading">
    <div class="pwa-install-dialog__content">
        <div>
            <p class="eyebrow">AKSES CEPAT</p>
            <h2 id="pwa-install-heading">Pasang NKM Finance</h2>
        </div>
        <p>Pasang NKM Finance di perangkat agar lebih mudah dibuka. Jika dialog instalasi tidak muncul, gunakan menu browser:</p>
        <ul>
            <li>Android atau komputer: pilih <strong>Install aplikasi</strong> atau <strong>Tambahkan ke layar utama</strong> dari menu browser.</li>
            <li>iPhone atau iPad: ketuk <strong>Bagikan</strong>, lalu pilih <strong>Tambahkan ke Layar Utama</strong>.</li>
        </ul>
        <div class="pwa-install-dialog__actions">
            <button class="button button-secondary button-small" type="button" data-pwa-install-close>Tutup</button>
        </div>
    </div>
</dialog>
