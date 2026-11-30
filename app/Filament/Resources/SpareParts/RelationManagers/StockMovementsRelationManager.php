<?php

namespace App\Filament\Resources\SpareParts\RelationManagers;

use App\Enums\StockMovementType;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StockMovementsRelationManager extends RelationManager
{
    protected static string $relationship = 'stockMovements';

    protected static ?string $title = 'Riwayat stok';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Tanggal')
                    ->dateTime('j M Y, H.i'),
                TextColumn::make('type')->label('Jenis')
                    ->badge()
                    ->formatStateUsing(fn($state) => $state instanceof StockMovementType ? $state->label() : $state),
                TextColumn::make('reason')->label('Alasan')
                    ->formatStateUsing(fn($state) => $state instanceof \App\Enums\StockReason ? $state->label() : '-'),
                TextColumn::make('quantity_change')->label('Jumlah')
                    ->alignEnd()
                    ->formatStateUsing(fn($state) => ($state > 0 ? '+' : '') . \App\Support\Qty::format($state, $this->getOwnerRecord()->unit))
                    ->color(fn($state) => $state < 0 ? 'danger' : 'success'),
                TextColumn::make('stock_after')->label('Stok setelah')
                    ->formatStateUsing(fn($state) => \App\Support\Qty::format($state, $this->getOwnerRecord()->unit))
                    ->alignEnd(),
                // Pemakaian servis: tampil kode booking dan nama pelanggan, bisa diklik ke servisnya.
                // Riwayat lama bercatatan "Servis #id" ikut tampil dengan kode booking (aturan 43).
                TextColumn::make('note')->label('Catatan')
                    ->state(fn($record) => $record->service
                        ? 'Servis kode ' . $record->service->booking_code . ' · ' . $record->service->customer_name
                        : $record->note)
                    ->url(fn($record) => $record->service
                        ? \App\Filament\Resources\Services\ServiceResource::getUrl('view', ['record' => $record->service])
                        : null)
                    ->color(fn($record) => $record->service ? 'info' : null)
                    ->placeholder('-')
                    ->wrap(),
                TextColumn::make('user.name')->label('Oleh')
                    ->placeholder('-'),
            ])
            ->paginated([10, 25]);
    }
}