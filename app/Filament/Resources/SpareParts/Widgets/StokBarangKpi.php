<?php

namespace App\Filament\Resources\SpareParts\Widgets;

use App\Enums\StockMovementType;
use App\Models\SparePart;
use App\Support\Qty;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

/**
 * Kartu ringkasan di halaman Atur Stok satu suku cadang (aturan 44): stok sekarang, status
 * terhadap stok minimal, barang masuk dan dipakai servis 30 hari terakhir.
 * Masuk/keluar mengikuti Laporan Stok: masuk = stok awal + barang masuk, keluar = dipakai servis.
 */
class StokBarangKpi extends StatsOverviewWidget
{
    public ?Model $record = null;

    protected ?string $pollingInterval = null;

    protected static bool $isDiscovered = false;

    public const DAYS = 30;

    public function getColumns(): int
    {
        return 4;
    }

    // Modal Ubah Stok memancarkan event ini, jadi kartu ikut berubah tanpa muat ulang halaman.
    #[On('stok-berubah')]
    public function refreshCards(): void
    {
        $this->record?->refresh();
    }

    /** @return list<array{key: string, label: string, value: string, description: string}> */
    public static function cards(SparePart $part): array
    {
        $since = now()->subDays(self::DAYS);
        $moves = $part->stockMovements()->where('created_at', '>=', $since);

        $in = (float) (clone $moves)->whereIn('type', [StockMovementType::Opening->value, StockMovementType::Purchase->value])->sum('quantity_change');
        $out = abs((float) (clone $moves)->where('type', StockMovementType::Usage->value)->sum('quantity_change'));

        [$status, $key] = match (true) {
            $part->stock <= 0 => ['Habis', 'unpaid'],
            $part->stock <= $part->min_stock => ['Menipis', 'low'],
            default => ['Aman', 'completed'],
        };

        return [
            ['key' => 'revenue', 'label' => 'Stok sekarang', 'value' => Qty::format($part->stock, $part->unit), 'description' => $part->storage_location ? 'Lokasi ' . $part->storage_location : ''],
            ['key' => $key, 'label' => 'Status', 'value' => $status, 'description' => 'Stok minimal ' . Qty::format($part->min_stock, $part->unit)],
            ['key' => 'bookings', 'label' => 'Masuk ' . self::DAYS . ' hari', 'value' => '+' . Qty::format($in, $part->unit), 'description' => 'Stok awal dan barang masuk'],
            ['key' => 'completed', 'label' => 'Dipakai ' . self::DAYS . ' hari', 'value' => Qty::format($out, $part->unit), 'description' => 'Dipakai servis'],
        ];
    }

    protected function getStats(): array
    {
        if (! $this->record instanceof SparePart) {
            return [];
        }

        return collect(self::cards($this->record))
            ->map(fn(array $c) => Stat::make($c['label'], $c['value'])
                ->description($c['description'] ?: null)
                ->extraAttributes(['class' => 'kpi-stat kpi-' . $c['key']]))
            ->all();
    }
}
