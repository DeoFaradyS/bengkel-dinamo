<?php

namespace App\Support;

use App\Models\ServicePart;
use App\Models\SparePart;
use Illuminate\Support\HtmlString;

/**
 * Isi modal "Selesaikan servis?" (aturan 41): daftar garansi jasa dan suku cadang dari isian form,
 * supaya pemilik sempat mengoreksi garansi yang salah sebelum servis terkunci.
 * Tanpa garansi sama sekali: hanya kalimat bawaan.
 */
final class WarrantySummary
{
    public const INTRO = 'Stok suku cadang akan dikurangi dan servis tidak bisa diubah lagi.';

    /** @return array<int, array{name: string, days: ?int}> */
    public static function rows(array $data): array
    {
        $rows = [];

        foreach ($data['items'] ?? [] as $item) {
            if (filled($item['name'] ?? null)) {
                $rows[] = ['name' => $item['name'], 'days' => ((int) ($item['warranty_days'] ?? 0)) ?: null];
            }
        }

        foreach ($data['serviceParts'] ?? [] as $key => $part) {
            if (blank($part['spare_part_id'] ?? null)) {
                continue;
            }

            // Baris lama memakai salinan garansinya; baris baru mengikuti master suku cadang.
            $id = str_starts_with((string) $key, 'record-') ? (int) substr((string) $key, 7) : null;
            $saved = $id ? ServicePart::find($id) : null;
            $master = SparePart::withTrashed()->find($part['spare_part_id']);
            $days = $saved && (int) $saved->spare_part_id === (int) $part['spare_part_id']
                ? $saved->warranty_days
                : $master?->warranty_days;

            $rows[] = ['name' => (string) $master?->name, 'days' => $days ?: null];
        }

        return $rows;
    }

    public static function html(array $data): HtmlString|string
    {
        $rows = self::rows($data);

        if (! collect($rows)->contains(fn ($r) => $r['days'])) {
            return self::INTRO;
        }

        $list = collect($rows)->map(fn ($r) => '<li style="display:flex;justify-content:space-between;gap:1rem"><span>' . e($r['name'])
            . '</span><span style="white-space:nowrap;font-weight:600">' . ($r['days'] ? $r['days'] . ' hari' : 'Tanpa garansi') . '</span></li>')->implode('');

        return new HtmlString(e(self::INTRO)
            . '<div style="margin-top:.75rem;text-align:left"><p style="font-weight:600">Garansi yang tertulis di invoice:</p>'
            . '<ul style="margin-top:.25rem;display:flex;flex-direction:column;gap:.125rem">' . $list . '</ul>'
            . '<p style="margin-top:.5rem">Kalau ada yang salah, klik Batal lalu ubah di baris jasa.</p></div>');
    }
}
