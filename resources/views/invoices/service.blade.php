<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoiceNumber }}</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 12px;
            color: #222;
        }

        h1 {
            font-size: 20px;
            margin: 0;
        }

        .muted {
            color: #666;
        }

        .header {
            width: 100%;
            margin-bottom: 20px;
            border-bottom: 2px solid #222;
            padding-bottom: 10px;
        }

        .info {
            width: 100%;
            margin-bottom: 20px;
        }

        .info td {
            vertical-align: top;
            padding: 2px 0;
        }

        table.list {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }

        table.list th,
        table.list td {
            border: 1px solid #ccc;
            padding: 6px 8px;
        }

        table.list th {
            background: #f0f0f0;
            text-align: left;
        }

        .right {
            text-align: right;
        }

        .center {
            text-align: center;
        }

        h3 {
            margin: 16px 0 6px;
            font-size: 13px;
        }

        .total td {
            font-weight: bold;
        }

        .grand {
            font-size: 14px;
        }

        .terms {
            font-size: 10px;
            color: #444;
            border: 1px solid #ccc;
            padding: 8px 10px;
            margin-bottom: 16px;
        }

        .terms ol {
            margin: 4px 0 0;
            padding-left: 16px;
        }
    </style>
</head>

<body>
    @php
        // Logo disisipkan sebagai data URI supaya DomPDF tidak perlu mengambil file lewat URL.
        $logo = 'data:image/png;base64,' . base64_encode(file_get_contents(public_path('images/logo-dinamo.png')));
    @endphp

    <table class="header" width="100%">
        <tr>
            <td style="vertical-align: middle;">
                <img src="{{ $logo }}" alt="Dinamo, Bengkel Cak Budi" style="height: 44px;">
                <div class="muted" style="margin-top: 6px;">Nguling, Pasuruan, Jawa Timur &middot; +62 888-2509-745</div>
            </td>
            <td class="right" style="vertical-align: middle;">
                <h1>INVOICE</h1>
                <div class="muted">{{ $invoiceNumber }}</div>
                <div class="muted">Kode booking {{ $service->booking_code }}</div>
            </td>
        </tr>
    </table>

    <table class="info">
        <tr>
            <td width="18%">Pelanggan</td>
            <td width="32%">: {{ $service->customer_name }}</td>
            <td width="18%">Tanggal</td>
            <td>: {{ $service->scheduled_at->translatedFormat('j F Y, H.i') }}</td>
        </tr>
        <tr>
            <td>No. HP</td>
            <td>: {{ $service->customer_phone }}</td>
            <td>Status</td>
            <td>: Selesai</td>
        </tr>
        {{-- Keluhan sebaris dengan Pembayaran, supaya tidak ada baris kosong di kolom kiri. --}}
        <tr>
            <td>Keluhan</td>
            <td style="padding-right: 12px;">: {{ $service->complaint }}</td>
            <td>Pembayaran</td>
            <td>: {{ $service->paid_at ? 'Lunas, ' . $service->paid_at->translatedFormat('j F Y, H.i') : 'Belum Lunas' }}</td>
        </tr>
    </table>

    <h3>Jasa</h3>
    <table class="list">
        <thead>
            <tr>
                <th>Jasa</th>
                <th class="right" width="18%">Harga</th>
                <th width="22%">Garansi</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($service->items as $item)
                <tr>
                    <td>{{ $item->name }}</td>
                    <td class="right">Rp {{ number_format($item->price, 0, ',', '.') }}</td>
                    <td>{{ $item->warrantyLabel() }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="3" class="center muted">Tidak ada jasa</td>
                </tr>
            @endforelse
            <tr class="total">
                <td class="right">Total Jasa</td>
                <td class="right">Rp {{ number_format($service->labor_total, 0, ',', '.') }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>

    <h3>Suku Cadang</h3>
    <table class="list">
        <thead>
            <tr>
                <th>Part</th>
                <th class="center" width="10%">Qty</th>
                <th class="right" width="16%">Harga</th>
                <th class="right" width="18%">Subtotal</th>
                <th width="22%">Garansi</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($service->serviceParts as $part)
                <tr>
                    <td>{{ $part->sparePart->name }}</td>
                    <td class="center">{{ \App\Support\Qty::format($part->quantity, $part->sparePart->unit) }}</td>
                    <td class="right">Rp {{ number_format($part->unit_price, 0, ',', '.') }}</td>
                    <td class="right">Rp {{ number_format($part->subtotal, 0, ',', '.') }}</td>
                    <td>{{ $part->warrantyLabel() }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="center muted">Tidak ada suku cadang</td>
                </tr>
            @endforelse
            <tr class="total">
                <td colspan="3" class="right">Total Suku Cadang</td>
                <td class="right">Rp {{ number_format($service->parts_total, 0, ',', '.') }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>

    @if ((float) $service->transport_fee > 0)
        <h3>Transport</h3>
        <table class="list">
            <tbody>
                <tr>
                    <td>
                        Transport (BBM)
                        @if ($service->distance_km)
                            <span class="muted">· jarak {{ number_format($service->distance_km, 1, ',', '.') }} km,
                                pulang-pergi</span>
                        @endif
                    </td>
                    <td class="right" width="25%">Rp {{ number_format($service->transport_fee, 0, ',', '.') }}</td>
                </tr>
            </tbody>
        </table>
    @endif

    <table class="list">
        <tr class="total grand">
            <td class="right">TOTAL BAYAR</td>
            <td class="right" width="25%">Rp {{ number_format($service->grand_total, 0, ',', '.') }}</td>
        </tr>
    </table>

    {{-- Ketentuan garansi (aturan 38, 41): hanya kalau ada jasa atau suku cadang bergaransi. --}}
    @if ($service->serviceParts->contains(fn ($p) => $p->warranty_days) || $service->items->contains(fn ($i) => $i->warranty_days))
        <div class="terms">
            <strong>Ketentuan Garansi</strong>
            <ol>
                <li>Garansi berlaku sejak servis selesai dan lunas, sesuai masa garansi tiap jasa dan barang di atas.</li>
                <li>Garansi hanya untuk jasa dan suku cadang yang tertulis bergaransi.</li>
                <li>Garansi jasa berupa perbaikan ulang tanpa biaya untuk kerusakan yang sama.</li>
                <li>Garansi tidak berlaku jika barang rusak karena salah pemakaian, korsleting kelistrikan kendaraan, terkena air, benturan, atau terbakar, atau sudah dibongkar atau diperbaiki pihak lain.</li>
                <li>Klaim garansi: bawa barang dan invoice ini (atau sebutkan kode booking) ke bengkel.</li>
                <li>Klaim diputuskan setelah barang diperiksa. Garansi berupa perbaikan atau penggantian barang, bukan pengembalian uang.</li>
            </ol>
        </div>
    @endif

    <p class="muted center">Terima kasih telah mempercayakan dinamo Anda kepada kami.</p>
</body>

</html>