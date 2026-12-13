@extends('layouts.app')

@section('title', 'IDonation - Donasi Baru')

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h3 mb-3">Formulir Donasi</h1>

                    <div id="form-alert" class="alert d-none" role="alert"></div>

                    <form id="donation-form" novalidate>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="donor_name" class="form-label">Nama</label>
                                <input type="text"
                                       class="form-control"
                                       id="donor_name"
                                       name="donor_name"
                                       maxlength="100"
                                       autocomplete="name"
                                       required>
                                <div class="invalid-feedback">Nama wajib diisi (maksimal 100 karakter).</div>
                            </div>

                            <div class="col-md-6">
                                <label for="donor_email" class="form-label">E-Mail</label>
                                <input type="email"
                                       class="form-control"
                                       id="donor_email"
                                       name="donor_email"
                                       maxlength="150"
                                       autocomplete="email"
                                       required>
                                <div class="invalid-feedback">Masukkan alamat email yang valid.</div>
                            </div>

                            <div class="col-12">
                                <label for="donation_type" class="form-label">Jenis Donasi</label>
                                <select class="form-select" id="donation_type" name="donation_type" required>
                                    @foreach ($types as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                <div class="invalid-feedback">Pilih jenis donasi.</div>
                            </div>

                            <div class="col-md-6">
                                <label for="amount" class="form-label">Jumlah (Rp)</label>
                                <input type="number"
                                       class="form-control"
                                       id="amount"
                                       name="amount"
                                       min="1000"
                                       max="1000000000"
                                       step="1000"
                                       value="50000"
                                       inputmode="numeric"
                                       required>
                                <div class="invalid-feedback">Jumlah minimal Rp 1.000.</div>
                            </div>

                            <div class="col-md-6">
                                <label for="note" class="form-label">Catatan (Opsional)</label>
                                <textarea class="form-control"
                                          id="note"
                                          name="note"
                                          rows="3"
                                          maxlength="255"></textarea>
                                <div class="invalid-feedback">Catatan maksimal 255 karakter.</div>
                            </div>
                        </div>

                        <button type="submit"
                                id="submit-button"
                                class="btn btn-primary mt-4">
                            Lanjut ke Pembayaran
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    @if (config('services.midtrans.client_key'))
        <script src="{{ config('services.midtrans.is_production')
            ? 'https://app.midtrans.com/snap/snap.js'
            : 'https://app.sandbox.midtrans.com/snap/snap.js' }}"
                data-client-key="{{ config('services.midtrans.client_key') }}"></script>
    @endif

    <script>
        const form = document.getElementById('donation-form');
        const submitButton = document.getElementById('submit-button');
        const alertBox = document.getElementById('form-alert');
        const redirectUrl = @json(route('donation.index'));

        const showAlert = (type, message) => {
            alertBox.className = `alert alert-${type}`;
            alertBox.textContent = message;
        };

        const hideAlert = () => {
            alertBox.className = 'alert d-none';
            alertBox.textContent = '';
        };

        const setLoading = (isLoading) => {
            submitButton.disabled = isLoading;
            submitButton.textContent = isLoading ? 'Memproses...' : 'Lanjut ke Pembayaran';
        };

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            hideAlert();

            if (! form.checkValidity()) {
                form.classList.add('was-validated');
                return;
            }

            if (typeof snap === 'undefined') {
                showAlert('danger', 'Midtrans belum dikonfigurasi. Hubungi pengelola situs.');
                return;
            }

            setLoading(true);

            try {
                const response = await fetch('/api/donation', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        donor_name: form.donor_name.value.trim(),
                        donor_email: form.donor_email.value.trim(),
                        donation_type: form.donation_type.value,
                        amount: Number(form.amount.value),
                        note: form.note.value.trim() || null,
                    }),
                });

                const data = await response.json().catch(() => ({}));

                if (! response.ok) {
                    if (response.status === 422 && data.errors) {
                        showAlert('danger', Object.values(data.errors).flat().join(' '));
                    } else {
                        showAlert('danger', data.message || 'Terjadi kesalahan. Silakan coba lagi.');
                    }

                    setLoading(false);
                    return;
                }

                snap.pay(data.snap_token, {
                    onSuccess: () => {
                        window.location.href = `${redirectUrl}?paid=1`;
                    },
                    onPending: () => {
                        window.location.href = `${redirectUrl}?paid=1`;
                    },
                    onError: (result) => {
                        showAlert('danger', 'Pembayaran gagal: ' + (result.status_message || 'kesalahan tidak diketahui'));
                        setLoading(false);
                    },
                    onClose: () => setLoading(false),
                });
            } catch (error) {
                showAlert('danger', error.message || 'Terjadi kesalahan. Silakan coba lagi.');
                setLoading(false);
            }
        });
    </script>
@endpush
