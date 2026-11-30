<?php

namespace App\Models\Concerns;

use App\Enums\ServiceStatus;
use Illuminate\Support\Carbon;

// Garansi per baris servis (suku cadang aturan 38, jasa aturan 41). Berlaku sejak servis lunas
// sampai akhir hari "lunas + masa garansi". Butuh kolom warranty_days dan relasi service.
trait HasWarranty
{
    public function warrantyUntil(): ?Carbon
    {
        $paidAt = $this->service?->paid_at;

        return $this->warranty_days && $paidAt
            ? $paidAt->copy()->startOfDay()->addDays($this->warranty_days)->endOfDay()
            : null;
    }

    public function warrantyActive(): bool
    {
        return $this->warrantyUntil()?->isFuture() ?? false;
    }

    public function warrantyLabel(): string
    {
        if (! $this->warranty_days) {
            return 'Tanpa garansi';
        }

        // Servis batal, ditolak, atau kedaluwarsa tidak pernah lunas, jadi garansinya tidak berlaku.
        if ($this->service?->status?->isFinal() && $this->service->status !== ServiceStatus::Completed) {
            return '-';
        }

        $until = $this->warrantyUntil();

        return $this->warranty_days . ' hari ' . ($until
            ? '(s/d ' . $until->translatedFormat('j M Y') . ')'
            : '(berlaku setelah lunas)');
    }
}
