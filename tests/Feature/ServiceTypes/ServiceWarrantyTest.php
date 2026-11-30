<?php

use App\Actions\MarkServicePaid;
use App\Enums\ServiceStatus;
use App\Filament\Resources\Services\Pages\EditService;
use App\Models\Service;
use App\Models\ServiceType;
use App\Models\SparePart;
use App\Support\WarrantySummary;
use Livewire\Livewire;

// Garansi jasa (30 Nov 2026, aturan 41). Kode modul: GRJ.
// Master Jasa = garansi acuan; baris jasa di servis = garansi sebenarnya, bisa diubah per kasus.

it('GRJ-001: memilih jasa di form servis mengisi garansi dari garansi acuan, dan bisa dikosongkan', function () {
    $this->actingAs(\App\Models\User::factory()->owner()->create());
    $gulung = ServiceType::factory()->create(['name' => 'Gulung ulang', 'default_price' => 350000, 'warranty_days' => 30]);
    $s = Service::factory()->create(['status' => ServiceStatus::InProgress]);

    $lw = Livewire::test(EditService::class, ['record' => $s->getRouteKey()])
        ->set('data.items', ['baru' => []])
        ->set('data.items.baru.service_type_id', $gulung->id)
        ->assertSet('data.items.baru.warranty_days', 30);

    $lw->set('data.items.baru.warranty_days', null)->call('save')->assertHasNoFormErrors();

    expect($s->items()->first()->warranty_days)->toBeNull();
});

it('GRJ-002: garansi jasa berlaku sejak lunas, mengubah master tidak mengubah servis lama', function () {
    $this->travelTo('2026-11-30 10:00:00');
    $jenis = ServiceType::factory()->create(['warranty_days' => 30]);
    $s = Service::factory()->create(['status' => ServiceStatus::Completed]);
    $item = $s->items()->create(['service_type_id' => $jenis->id, 'name' => 'Gulung ulang', 'price' => 350000, 'warranty_days' => 30]);

    expect($item->warrantyLabel())->toBe('30 hari (berlaku setelah lunas)');

    app(MarkServicePaid::class)->handle($s);
    $jenis->update(['warranty_days' => 90]);

    expect($item->fresh()->warrantyLabel())->toBe('30 hari (s/d 30 Des 2026)');
});

it('GRJ-003: invoice memuat garansi jasa, ketentuan muncul walau hanya jasa yang bergaransi', function () {
    $s = Service::factory()->create(['status' => ServiceStatus::Completed]);
    $s->items()->create(['service_type_id' => ServiceType::factory()->create()->id, 'name' => 'Gulung ulang', 'price' => 350000, 'warranty_days' => 30]);
    $s->items()->create(['service_type_id' => ServiceType::factory()->create()->id, 'name' => 'Tambal kabel', 'price' => 20000]);
    $s->load(['items', 'serviceParts.sparePart']);

    expect(view('invoices.service', ['service' => $s, 'invoiceNumber' => $s->invoiceNumber()])->render())
        ->toContain('30 hari (berlaku setelah lunas)')
        ->toContain('Tanpa garansi')
        ->toContain('Ketentuan Garansi')
        ->toContain('perbaikan ulang tanpa biaya');
});

it('GRJ-004: modal Selesaikan servis menampilkan daftar garansi jasa dan suku cadang, tanpa daftar kalau tidak ada garansi', function () {
    $bendix = SparePart::factory()->create(['name' => 'Bendix 12V', 'warranty_days' => 30]);

    $html = (string) WarrantySummary::html([
        'items' => [['name' => 'Tambal kabel', 'warranty_days' => 30]],
        'serviceParts' => [['spare_part_id' => $bendix->id, 'quantity' => 1]],
    ]);

    expect($html)->toContain('Garansi yang tertulis di invoice')->toContain('Tambal kabel')->toContain('Bendix 12V')->toContain('30 hari');

    expect((string) WarrantySummary::html(['items' => [['name' => 'Cek', 'warranty_days' => null]]]))
        ->toBe(WarrantySummary::INTRO);
});

it('GRJ-005: halaman layanan menampilkan garansi hingga X hari hanya kalau garansi acuan diisi', function () {
    $ada = ServiceType::factory()->create(['warranty_days' => 30]);
    $tanpa = ServiceType::factory()->create(['warranty_days' => null]);

    $this->get('/layanan/' . $ada->slug)->assertSee('Garansi hingga 30 hari')->assertSee('ditentukan saat servis');
    $this->get('/layanan/' . $tanpa->slug)->assertDontSee('Garansi hingga');
});
