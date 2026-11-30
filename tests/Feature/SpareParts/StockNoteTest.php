<?php

use App\Enums\ServiceStatus;
use App\Filament\Resources\SpareParts\Pages\EditSparePart;
use App\Filament\Resources\SpareParts\RelationManagers\StockMovementsRelationManager;
use App\Models\Service;
use App\Models\SparePart;
use Livewire\Livewire;

// Catatan riwayat stok pemakaian servis memakai kode booking, bukan id (30 Nov 2026, aturan 43). Kode modul: CTS.

it('CTS-001: stok terpotong servis, catatan memuat kode booking dan riwayat menampilkan kode serta nama pelanggan', function () {
    $this->actingAs(\App\Models\User::factory()->owner()->create());
    $part = SparePart::factory()->create(['stock' => 5]);
    $s = Service::factory()->create(['status' => ServiceStatus::InProgress, 'customer_name' => 'Pak Agus']);
    $s->serviceParts()->create(['spare_part_id' => $part->id, 'quantity' => 1]);

    $s->syncStock();

    expect($part->stockMovements()->latest('id')->value('note'))->toBe("Dipakai di servis kode {$s->booking_code}");

    Livewire::test(StockMovementsRelationManager::class, ['ownerRecord' => $part, 'pageClass' => EditSparePart::class])
        ->assertSee("Servis kode {$s->booking_code} · Pak Agus")
        ->assertDontSee("Servis #{$s->id}");
});
