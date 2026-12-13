@extends('layouts.app')

@section('title', 'IDonation - Daftar Donasi')

@section('content')
    <div class="p-4 p-md-5 mb-4 bg-white rounded-3 shadow-sm">
        <h1 class="display-6 fw-bold">IDonation</h1>
        <p class="lead mb-0">Platform donasi untuk saudara kita yang membutuhkan.</p>
        <a href="{{ route('donation.create') }}" class="btn btn-primary mt-3">Donasi Sekarang</a>
    </div>

    @if (request()->boolean('paid'))
        <div class="alert alert-info">
            Terima kasih! Status donasi akan diperbarui otomatis setelah notifikasi Midtrans diterima.
        </div>
    @endif

    <div class="card shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold">Donasi Terbaru</span>
            <span class="text-muted small">{{ $donations->total() }} donasi</span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>ID</th>
                        <th>Donatur</th>
                        <th>Jenis</th>
                        <th class="text-end">Nominal</th>
                        <th>Status</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($donations as $donation)
                        <tr>
                            <td><code>#{{ $donation->id }}</code></td>
                            <td>
                                <div class="fw-semibold">{{ $donation->donor_name }}</div>
                                @if ($donation->note)
                                    <div class="text-muted small">{{ $donation->note }}</div>
                                @endif
                            </td>
                            <td>{{ $donation->typeLabel() }}</td>
                            <td class="text-end">Rp {{ number_format($donation->amount, 0, ',', '.') }}</td>
                            <td>
                                <span class="badge {{ $donation->statusBadgeClass() }}">
                                    {{ $donation->statusLabel() }}
                                </span>
                            </td>
                            <td class="text-end">
                                @if ($donation->isPending())
                                    <button type="button"
                                            class="btn btn-sm btn-success"
                                            data-donation-id="{{ $donation->id }}">
                                        Bayar
                                    </button>
                                @else
                                    <span class="text-muted small">&mdash;</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-5">
                                Belum ada donasi. Jadilah yang pertama!
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($donations->hasPages())
            <div class="card-footer bg-white">
                {{ $donations->links() }}
            </div>
        @endif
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
        document.querySelectorAll('[data-donation-id]').forEach((button) => {
            button.addEventListener('click', async () => {
                if (typeof snap === 'undefined') {
                    window.alert('Midtrans belum dikonfigurasi. Isi MIDTRANS_CLIENT_KEY terlebih dahulu.');
                    return;
                }

                const originalText = button.textContent;
                button.disabled = true;
                button.textContent = 'Memproses...';

                const resetButton = () => {
                    button.disabled = false;
                    button.textContent = originalText;
                };

                try {
                    const response = await fetch(`/api/donation/${button.dataset.donationId}/snap-token`, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                        },
                    });

                    const data = await response.json().catch(() => ({}));

                    if (!response.ok) {
                        throw new Error(data.message || 'Gagal memuat token pembayaran.');
                    }

                    snap.pay(data.snap_token, {
                        onSuccess: () => window.location.reload(),
                        onPending: () => window.location.reload(),
                        onError: (result) => {
                            window.alert('Pembayaran gagal: ' + (result.status_message || 'kesalahan tidak diketahui'));
                            resetButton();
                        },
                        onClose: () => resetButton(),
                    });
                } catch (error) {
                    window.alert(error.message || 'Terjadi kesalahan. Silakan coba lagi.');
                    resetButton();
                }
            });
        });
    </script>
@endpush
