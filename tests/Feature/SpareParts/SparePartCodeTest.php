<?php

use App\Filament\Resources\SpareParts\Pages\CreateSparePart;
use App\Models\SparePart;
use Livewire\Livewire;

// Kode suku cadang otomatis (30 Nov 2026, aturan 42). Kode modul: KOD.

it('KOD-001: kode dikosongkan, terisi otomatis SP-nomor berikutnya', function () {
    $this->actingAs(\App\Models\User::factory()->owner()->create());
    SparePart::factory()->create(['code' => 'SP-025']);
    SparePart::factory()->create(['code' => '6203']);

    Livewire::test(CreateSparePart::class)
        ->fillForm(['code' => null, 'name' => 'Socket Relay', 'price' => 15000, 'unit' => 'pcs', 'stock' => 3, 'min_stock' => 1])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(SparePart::where('name', 'Socket Relay')->value('code'))->toBe('SP-026');
});

it('KOD-002: kode diisi manual dipakai apa adanya, kode dobel ditolak', function () {
    $this->actingAs(\App\Models\User::factory()->owner()->create());
    $isi = ['name' => 'Bearing 6202 ZZ', 'price' => 25000, 'unit' => 'pcs', 'stock' => 3, 'min_stock' => 1];

    Livewire::test(CreateSparePart::class)->fillForm($isi + ['code' => '6202ZZ'])->call('create')->assertHasNoFormErrors();
    Livewire::test(CreateSparePart::class)->fillForm($isi + ['code' => '6202ZZ'])->call('create')->assertHasFormErrors(['code']);

    expect(SparePart::where('code', '6202ZZ')->count())->toBe(1);
});

it('KOD-003: kode suku cadang yang diarsip sudah dibebaskan, jadi nomornya dipakai lagi', function () {
    SparePart::factory()->create(['code' => 'SP-001']);
    SparePart::factory()->create(['code' => 'SP-002'])->delete();

    expect(SparePart::nextCode())->toBe('SP-002')
        ->and(SparePart::factory()->create(['code' => ''])->code)->toBe('SP-002');
});
