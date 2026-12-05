@extends('layouts.app')

@section('title', 'Pengguna')
@section('heading', 'Kelola pengguna')

@section('content')
    <div class="page-intro">
        <p class="muted">Keuangan dapat membuat akun dan mengatur aksesnya. Nama/email hanya dapat diubah jika akun belum memiliki riwayat; untuk personel pengganti, nonaktifkan akun lama lalu buat akun baru agar riwayat tetap akurat. Akun dengan riwayat tidak dapat dihapus.</p>
    </div>

    <section class="panel form-panel account-create-panel" aria-labelledby="create-user-heading">
        <div class="panel-heading">
            <div>
                <h3 id="create-user-heading">Buat akun baru</h3>
                <p class="muted">Kata sandi minimal 12 karakter. Berikan kepada pengguna melalui cara yang aman.</p>
            </div>
        </div>
        <form method="POST" action="{{ route('users.store') }}" class="form-stack">
            @csrf
            <div class="form-grid">
                <div class="field">
                    <label for="name">Nama lengkap <span class="required">*</span></label>
                    <input id="name" name="name" value="{{ old('name') }}" autocomplete="name" maxlength="255" required>
                </div>
                <div class="field">
                    <label for="email">Email untuk masuk <span class="required">*</span></label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" maxlength="255" required>
                </div>
                <div class="field">
                    <label for="role">Peran <span class="required">*</span></label>
                    <select id="role" name="role" required>
                        @foreach ($roles as $value => $label)
                            <option value="{{ $value }}" @selected(old('role', 'operator') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="password">Kata sandi sementara <span class="required">*</span></label>
                    <div class="password-field">
                        <input id="password" name="password" type="password" class="password-input" autocomplete="new-password" minlength="12" required>
                        <x-password-toggle target="password" />
                    </div>
                </div>
                <div class="field">
                    <label for="password_confirmation">Ulangi kata sandi <span class="required">*</span></label>
                    <div class="password-field">
                        <input id="password_confirmation" name="password_confirmation" type="password" class="password-input" autocomplete="new-password" minlength="12" required>
                        <x-password-toggle target="password_confirmation" />
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <button class="button button-primary" type="submit">Buat akun</button>
            </div>
        </form>
    </section>

    <section aria-labelledby="user-list-heading">
        <div class="section-heading">
            <div>
                <h2 id="user-list-heading">Akun terdaftar</h2>
                <p class="muted">{{ $users->total() }} akun · akun nonaktif tidak dapat masuk</p>
            </div>
        </div>

        @forelse ($users as $managedUser)
            <article class="panel user-record">
                <div class="user-record-heading">
                    <div class="avatar" aria-hidden="true">{{ strtoupper(substr($managedUser->name, 0, 1)) }}</div>
                    <div class="user-record-identity">
                        <h3>{{ $managedUser->name }}</h3>
                        <p>{{ $managedUser->email }}</p>
                        @if ($managedUser->role === 'operator')
                            <a class="text-link" href="{{ route('operator-history.show', $managedUser) }}">Lihat riwayat transaksi</a>
                        @endif
                    </div>
                    <span class="badge {{ $managedUser->is_active ? 'badge-approved' : 'badge-rejected' }}">
                        {{ $managedUser->is_active ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </div>

                <form method="POST" action="{{ route('users.update', $managedUser) }}" class="user-update-form">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="_managed_user_id" value="{{ $managedUser->id }}">
                    @php($isSubmittedUser = (int) old('_managed_user_id') === $managedUser->id)
                    <div class="field">
                        <label for="name-{{ $managedUser->id }}">Nama pengguna</label>
                        <input id="name-{{ $managedUser->id }}" name="name" value="{{ $isSubmittedUser ? old('name', $managedUser->name) : $managedUser->name }}" autocomplete="name" maxlength="255" required>
                    </div>
                    <div class="field">
                        <label for="email-{{ $managedUser->id }}">Email login</label>
                        <input id="email-{{ $managedUser->id }}" name="email" type="email" value="{{ $isSubmittedUser ? old('email', $managedUser->email) : $managedUser->email }}" autocomplete="email" maxlength="255" required>
                    </div>
                    <div class="field">
                        <label for="role-{{ $managedUser->id }}">Peran</label>
                        <select id="role-{{ $managedUser->id }}" name="role">
                            @foreach ($roles as $value => $label)
                                <option value="{{ $value }}" @selected($managedUser->role === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <span class="field-label">Status akun</span>
                        <label class="checkbox-label">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" @checked($managedUser->is_active)>
                            Akun aktif
                        </label>
                    </div>
                    <div class="field">
                        <label for="password-{{ $managedUser->id }}">Atur kata sandi baru <span class="optional">(opsional)</span></label>
                        <div class="password-field">
                            <input id="password-{{ $managedUser->id }}" name="password" type="password" class="password-input" autocomplete="new-password" minlength="12" placeholder="Kosongkan jika tidak diubah">
                            <x-password-toggle target="password-{{ $managedUser->id }}" />
                        </div>
                    </div>
                    <div class="field">
                        <label for="password-confirmation-{{ $managedUser->id }}">Ulangi kata sandi baru</label>
                        <div class="password-field">
                            <input id="password-confirmation-{{ $managedUser->id }}" name="password_confirmation" type="password" class="password-input" autocomplete="new-password" minlength="12">
                            <x-password-toggle target="password-confirmation-{{ $managedUser->id }}" />
                        </div>
                    </div>
                    <div class="user-update-action">
                        <button class="button button-secondary" type="submit">Simpan perubahan</button>
                    </div>
                </form>

                @if ($managedUser->id !== auth()->id())
                    <div class="user-delete-action">
                        <form method="POST" action="{{ route('users.destroy', $managedUser) }}" onsubmit="return confirm('Yakin menghapus akun ini? Akun dengan riwayat keuangan atau operasional tidak dapat dihapus.')">
                            @csrf
                            @method('DELETE')
                            <button class="button button-danger" type="submit">Hapus akun</button>
                        </form>
                    </div>
                @endif

                @if ($managedUser->id === auth()->id())
                    <p class="form-hint">Akun yang sedang digunakan tidak dapat dihapus, dinonaktifkan, atau diturunkan perannya.</p>
                @endif
            </article>
        @empty
            <div class="panel empty-state">
                <strong>Belum ada akun pengguna</strong>
                <p>Buat akun pertama untuk tim operasional atau keuangan.</p>
            </div>
        @endforelse

        <div class="pagination-wrap">{{ $users->links() }}</div>
    </section>
@endsection
