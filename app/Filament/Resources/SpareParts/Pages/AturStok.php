<?php

namespace App\Filament\Resources\SpareParts\Pages;

use App\Enums\StockMovementType;
use App\Enums\StockReason;
use App\Filament\Resources\Services\ServiceResource;
use App\Filament\Resources\SpareParts\Actions\StockActions;
use App\Filament\Resources\SpareParts\SparePartResource;
use App\Filament\Resources\SpareParts\Widgets\StokBarangKpi;
use App\Support\Qty;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Halaman Atur Stok satu suku cadang (aturan 44), dibuka dari tombol "Atur Stok" di tabel dan di
 * halaman ubah. Bukan menu sidebar. Isinya kartu ringkasan, riwayat stok, dan tombol Ubah Stok
 * (modal yang sama seperti sebelumnya). Halaman ubah suku cadang hanya berisi data barang.
 */
class AturStok extends ManageRelatedRecords
{
    protected static string $resource = SparePartResource::class;

    protected static string $relationship = 'stockMovements';

    protected static ?string $title = 'Atur Stok';

    protected static ?string $breadcrumb = 'Atur Stok';

    public function getTitle(): string
    {
        return 'Atur Stok · ' . $this->getRecord()->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            StockActions::change()
                ->record($this->getRecord())
                ->color('primary')
                ->after(function () {
                    $this->getRecord()->refresh();
                    $this->dispatch('stok-berubah');
                }),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [StokBarangKpi::class];
    }

    public function table(Table $table): Table
    {
        $unit = fn() => $this->getRecord()->unit;

        return $table
            ->heading('Riwayat Stok')
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Tanggal')
                    ->dateTime('j M Y, H.i'),
                TextColumn::make('type')->label('Jenis')
                    ->badge()
                    ->formatStateUsing(fn($state) => $state instanceof StockMovementType ? $state->label() : $state),
                TextColumn::make('reason')->label('Alasan')
                    ->formatStateUsing(fn($state) => $state instanceof StockReason ? $state->label() : '-')
                    ->placeholder('-'),
                TextColumn::make('quantity_change')->label('Jumlah')
                    ->alignEnd()
                    ->formatStateUsing(fn($state) => ($state > 0 ? '+' : '') . Qty::format($state, $unit()))
                    ->color(fn($state) => $state < 0 ? 'danger' : 'success'),
                TextColumn::make('stock_after')->label('Stok setelah')
                    ->formatStateUsing(fn($state) => Qty::format($state, $unit()))
                    ->alignEnd(),
                // Pemakaian servis: kode booking dan nama pelanggan, bisa diklik ke servisnya (aturan 43).
                TextColumn::make('note')->label('Catatan')
                    ->state(fn($record) => $record->service
                        ? 'Servis kode ' . $record->service->booking_code . ' · ' . $record->service->customer_name
                        : $record->note)
                    ->url(fn($record) => $record->service
                        ? ServiceResource::getUrl('view', ['record' => $record->service])
                        : null)
                    ->color(fn($record) => $record->service ? 'info' : null)
                    ->placeholder('-')
                    ->wrap(),
                TextColumn::make('user.name')->label('Oleh')
                    ->placeholder('-'),
            ])
            ->emptyStateHeading('Belum ada riwayat stok')
            ->paginated([10, 25, 50]);
    }
}
