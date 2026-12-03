@props(['name', 'id', 'label', 'hint'])

<div class="field field-full live-camera-capture" data-live-camera-capture>
    <label id="{{ $id }}-label">{{ $label }} <span class="required">*</span></label>
    <p class="form-hint">{{ $hint }}</p>
    <div class="camera-preview">
        <video data-camera-video aria-labelledby="{{ $id }}-label" autoplay playsinline hidden></video>
        <img data-camera-image alt="Pratinjau {{ $label }}" hidden>
    </div>
    <input id="{{ $id }}" name="{{ $name }}" type="file" accept="image/jpeg,image/png,image/webp" data-camera-file hidden>
    <div class="action-row">
        <button class="button button-secondary button-small" type="button" data-camera-upload aria-controls="{{ $id }}">Upload foto dari perangkat</button>
        <button class="button button-secondary button-small" type="button" data-camera-start>Gunakan kamera langsung</button>
        <button class="button button-primary button-small" type="button" data-camera-capture hidden disabled>Ambil foto</button>
        <button class="button button-quiet button-small" type="button" data-camera-retake hidden>Ambil ulang</button>
    </div>
    <p class="form-hint" data-camera-feedback aria-live="polite">Pilih file foto atau gunakan kamera.</p>
    <div class="alert alert-error" data-camera-error role="alert" hidden></div>
    @error($name)
        <small class="field-error">{{ $message }}</small>
    @enderror
    <noscript>
        <p class="alert alert-error">Aktifkan JavaScript agar kamera dan pilihan upload foto dapat digunakan.</p>
    </noscript>
</div>
