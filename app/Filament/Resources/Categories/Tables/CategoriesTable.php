<?php

namespace App\Filament\Resources\Categories\Tables;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;

class CategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                // Nomor urut baris, ikut halaman (halaman 2 mulai dari 11, dst).
                TextColumn::make('no')->label('No')
                    ->rowIndex()
                    ->width('4rem')
                    ->alignment(Alignment::Center),
                TextColumn::make('name')->label('Nama Kategori')
                    ->searchable()
                    ->sortable()
                    ->weight('medium')
                    ->width('16rem'),
                // Deskripsi mengisi sisa lebar dan turun baris, tidak terpotong di tengah kata.
                TextColumn::make('description')->label('Deskripsi')
                    ->searchable()
                    ->wrap()
                    ->limit(120)
                    ->placeholder('-'),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalHeading('Ubah Kategori')
                    ->modalSubmitActionLabel('Simpan')
                    ->modalCancelActionLabel('Batal')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->modalWidth(Width::Large)
                    ->modalFooterActionsAlignment(Alignment::End),
                DeleteAction::make(),
            ]);
    }
}
