<?php

use App\Enums\StockMovementType;
use App\Enums\StockReason;
use App\Filament\Resources\SpareParts\Pages\AturStok;
use App\Filament\Resources\SpareParts\Pages\EditSparePart;
use App\Filament\Resources\SpareParts\Pages\ListSpareParts;
use App\Filament\Resources\SpareParts\SparePartResource;
use App\Filament\Resources\SpareParts\Widgets\StokBarangKpi;
use App\Models\SparePart;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

// Halaman Atur Stok per suku cadang (7 Des 2026, aturan 44). Kode modul: AST.

beforeEach(fn () => $this->actingAs(\App\Models\User::factory()->owner()->create()));

it('AST-001: tombol Atur Stok di tabel dan di halaman ubah membuka halaman Atur Stok barang itu', function () {
    $part = SparePart::factory()->create();
    $url = SparePartResource::getUrl('stock', ['record' => $part]);

    Livewire::test(ListSpareParts::class)->assertActionHasUrl(TestAction::make('aturStok')->table($part), $url);
    Livewire::test(EditSparePart::class, ['record' => $part->getRouteKey()])->assertActionHasUrl('aturStok', $url);

    $this->get($url)->assertOk()->assertSee('Atur Stok')->assertSee($part->name)->assertSee('Riwayat Stok');
});

it('AST-002: halaman ubah suku cadang tidak lagi berisi riwayat stok dan modal Ubah Stok', function () {
    $part = SparePart::factory()->create();

    Livewire::test(EditSparePart::class, ['record' => $part->getRouteKey()])
        ->assertActionDoesNotExist('changeStock')
        ->assertDontSee('Riwayat Stok');
});

it('AST-003: kartu menampilkan stok, status terhadap stok minimal, masuk dan dipakai 30 hari terakhir', function () {
    $part = SparePart::factory()->create(['stock' => 0, 'min_stock' => 3, 'unit' => 'pcs']);
    $this->travel(-40)->days();
    $part->addStock(100, StockMovementType::Purchase, null, null, StockReason::Supplier); // di luar 30 hari
    $this->travelBack();
    $part->addStock(10, StockMovementType::Purchase, null, null, StockReason::Supplier);
    $part->addStock(-4, StockMovementType::Usage);
    $part->addStock(-1, StockMovementType::Correction, null, null, StockReason::Damaged); // koreksi tidak dihitung

    $kartu = collect(StokBarangKpi::cards($part->fresh()))->pluck('value', 'label');

    expect($kartu['Stok sekarang'])->toBe('105 pcs')
        ->and($kartu['Status'])->toBe('Aman')
        ->and($kartu['Masuk 30 hari'])->toBe('+10 pcs')
        ->and($kartu['Dipakai 30 hari'])->toBe('4 pcs');
});

it('AST-004: status Menipis saat stok sama dengan atau di bawah minimal, Habis saat 0', function (float $stok, string $status) {
    $part = SparePart::factory()->create(['stock' => $stok, 'min_stock' => 3]);

    expect(collect(StokBarangKpi::cards($part))->firstWhere('label', 'Status')['value'])->toBe($status);
})->with([
    'di atas minimal' => [4, 'Aman'],
    'sama dengan minimal' => [3, 'Menipis'],
    'habis' => [0, 'Habis'],
]);

it('AST-005: Ubah Stok di halaman Atur Stok mengubah stok dan riwayat langsung tampil', function () {
    $part = SparePart::factory()->create(['stock' => 10]);

    Livewire::test(AturStok::class, ['record' => $part->getRouteKey()])
        ->callAction('changeStock', data: ['direction' => 'in', 'reason' => 'supplier', 'quantity' => 5, 'note' => 'Toko Sumber Jaya'])
        ->assertHasNoActionErrors()
        ->assertDispatched('stok-berubah')
        ->assertSee('Barang masuk');

    expect($part->fresh()->stock)->toBe(15);
});
