<?php

namespace App\Filament\Resources\SpareParts\Schemas;

use App\Enums\StockUnit;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Support\RawJs;
use Filament\Actions\Action;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;

class SparePartForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'lg' => 3])
                    ->columnSpanFull()
                    ->schema([
                        // Kolom kiri: lebar 2/3
                        Group::make()
                            ->columnSpan(['lg' => 2])
                            ->schema([
                                Section::make('Informasi Suku Cadang')
                                    ->columns(2)
                                    ->schema([
                                        // Kode internal (SKU). Kosong = otomatis SP-nomor berikutnya (aturan 42).
                                        TextInput::make('code')->label('Kode')
                                            ->placeholder('Otomatis kalau dikosongkan')
                                            ->maxLength(255)
                                            ->unique(ignoreRecord: true)
                                            ->trim(),
                                        TextInput::make('name')->label('Nama')
                                            ->required()
                                            ->maxLength(255),
                                        Select::make('category_id')->label('Kategori')
                                            ->relationship('category', 'name')
                                            ->searchable()
                                            ->preload()
                                            ->createOptionForm([
                                                TextInput::make('name')->label('Nama Kategori')
                                                    ->required()
                                                    ->trim()
                                                    ->maxLength(255)
                                                    ->unique('categories', 'name'),
                                                Textarea::make('description')->label('Deskripsi')
                                                    ->rows(3),
                                            ])
                                            ->createOptionAction(fn(Action $action) => $action
                                                ->modalHeading('Tambah Kategori')
                                                ->modalSubmitActionLabel('Simpan')
                                                ->modalCancelActionLabel('Batal')
                                                ->stickyModalHeader()
                                                ->stickyModalFooter()
                                                ->modalWidth(Width::Large)
                                                ->modalFooterActionsAlignment(Alignment::End)),
                                        TextInput::make('storage_location')->label('Lokasi')
                                            ->maxLength(255)
                                            ->placeholder('Contoh: Rak A1'),
                                    ]),

                                Section::make('Stok & Harga')
                                    ->columns(2)
                                    ->schema([
                                        TextInput::make('price')->label('Harga')
                                            ->required()
                                            ->numeric()
                                            ->mask(RawJs::make("\$money(\$input, ',', '.', 0)"))
                                            ->stripCharacters('.')
                                            ->minValue(0)
                                            ->maxValue(9999999999)
                                            ->prefix('Rp'),
                                        // Garansi (aturan 38): disalin ke servis saat suku cadang dipakai.
                                        TextInput::make('warranty_days')->label('Garansi')
                                            ->integer()
                                            ->minValue(0)
                                            ->maxValue(3650)
                                            ->suffix('hari')
                                            ->placeholder('30'),
                                        // Satuan (aturan 33): kg/meter/liter boleh desimal, pcs/set/pasang bulat.
                                        Select::make('unit')->label('Satuan')
                                            ->columnSpanFull()
                                            ->options(StockUnit::options())
                                            ->default(StockUnit::Pcs->value)
                                            ->required()
                                            ->native(false)
                                            ->live(),
                                        TextInput::make('stock')->label('Stok')
                                            ->required()
                                            ->numeric()
                                            ->step(fn(Get $get) => self::decimal($get) ? 0.01 : 1)
                                            ->integer(fn(Get $get) => ! self::decimal($get))
                                            ->suffix(fn(Get $get) => $get('unit'))
                                            ->minValue(0)
                                            ->maxValue(999999)
                                            ->default(0)
                                            ->disabled(fn(string $operation) => $operation === 'edit')
                                            ->dehydrated(fn(string $operation) => $operation === 'create')
                                            ->helperText(fn(string $operation) => $operation === 'edit'
                                                ? 'Ubah lewat tombol Ubah Stok.'
                                                : 'Stok awal. Setelah disimpan, ubah lewat tombol Ubah Stok.'),
                                        TextInput::make('min_stock')->label('Stok Minimal')
                                            ->required()
                                            ->numeric()
                                            ->step(fn(Get $get) => self::decimal($get) ? 0.01 : 1)
                                            ->integer(fn(Get $get) => ! self::decimal($get))
                                            ->suffix(fn(Get $get) => $get('unit'))
                                            ->minValue(0)
                                            ->maxValue(999999)
                                            ->default(1),
                                    ]),
                            ]),

                        // Kolom kanan: lebar 1/3
                        Section::make('Foto Suku Cadang')
                            ->columnSpan(['lg' => 1])
                            ->schema([
                                FileUpload::make('photo')
                                    ->hiddenLabel()
                                    ->image()
                                    ->acceptedFileTypes(['image/jpeg', 'image/png'])
                                    ->disk('public')
                                    ->directory('spare-parts')
                                    ->visibility('public')
                                    ->imageEditor()
                                    ->imagePreviewHeight('200')
                                    ->maxSize(2048)
                                    ->helperText('JPG atau PNG, maksimal 2 MB.'),
                            ]),
                    ]),
            ]);
    }

    private static function decimal(Get $get): bool
    {
        return StockUnit::tryFrom((string) $get('unit'))?->allowsDecimal() ?? false;
    }
}
