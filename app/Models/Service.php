<?php

namespace App\Models;

use App\Enums\ServiceStatus;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Enums\BookingType;
use App\Models\WorkshopSetting;
use App\Actions\CreateBooking;
use Illuminate\Validation\ValidationException;
use App\Enums\StockMovementType;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Service extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'source',
        'customer_name',
        'customer_phone',
        'complaint',
        'scheduled_at',
        'status',
        'cancel_reason',
        'booking_type',
        'latitude',
        'longitude',
        'address_note',
        'distance_km',
        'fuel_price',
        'transport_fee',
        'mechanic_names',
    ];

    protected $attributes = [
        'source' => 'online',
    ];

    protected $casts = [
        'source' => \App\Enums\ServiceSource::class,
        'status' => ServiceStatus::class,
        'booking_type' => BookingType::class,
        'latitude' => 'float',
        'longitude' => 'float',
        'scheduled_at' => 'datetime',
        'stock_deducted_at' => 'datetime',
        'distance_km' => 'float',
        'fuel_price' => 'integer',
        'transport_fee' => 'integer',
        'paid_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(ServiceItem::class);
    }

    public function whatsappMessages(): HasMany
    {
        return $this->hasMany(WhatsappMessage::class)->latest();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function booted(): void
    {
        // Setiap servis dapat kode booking 6 angka yang unik (termasuk yang sudah diarsip).
        static::creating(function (Service $service) {
            $service->booking_code ??= self::newBookingCode();
        });

        // WA otomatis ke pelanggan saat status berubah (aturan 27). Dikirim setelah halaman selesai
        // dimuat (jasa dan part sudah tersimpan, admin tidak menunggu). Di console dan tes langsung.
        static::updated(function (Service $service) {
            if (! $service->wasChanged('status') || ! in_array($service->status, \App\Actions\NotifyCustomerWhatsApp::EVENTS, true)) {
                return;
            }

            $kirim = fn() => app(\App\Actions\NotifyCustomerWhatsApp::class)->handle($service);

            app()->runningInConsole() ? $kirim() : app()->terminating($kirim);
        });

        static::saving(function (Service $service) {
            if ($service->booking_type !== BookingType::HomeService) {
                $service->fuel_price = null;
                $service->transport_fee = 0;

                return;
            }

            // Sudah dihitung dan jarak tidak berubah: kunci angka lama.
            if ($service->fuel_price !== null && !$service->isDirty('distance_km')) {
                return;
            }

            $fuelPrice = WorkshopSetting::first()?->fuel_price;

            if ($service->distance_km === null || $fuelPrice === null) {
                $service->fuel_price = null;
                $service->transport_fee = 0;

                return;
            }

            $service->fuel_price = (int) $fuelPrice;
            $service->transport_fee = self::transportFee((float) $service->distance_km, (int) $fuelPrice);
        });
    }

    // Booking online: data yang ditulis pelanggan (termasuk jadwal) tidak boleh diubah admin.
    // Pelanggan yang mau ganti jadwal membatalkan booking lalu booking ulang.
    public function isCustomerDataLocked(): bool
    {
        return $this->source === \App\Enums\ServiceSource::Online;
    }

    public static function newBookingCode(): string
    {
        do {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (self::withTrashed()->where('booking_code', $code)->exists());

        return $code;
    }

    public static function transportFee(float $km, int $fuelPrice): int
    {
        $liters = $km * config('transport.trip_multiplier') / config('transport.km_per_liter');
        $step = config('transport.round_up_to');

        return (int) (ceil(round($liters * $fuelPrice / $step, 6)) * $step);
    }

    public function serviceParts(): HasMany
    {
        return $this->hasMany(ServicePart::class);
    }

    protected function laborTotal(): Attribute
    {
        return Attribute::get(fn() => (float) $this->items->sum('price'));
    }

    protected function partsTotal(): Attribute
    {
        return Attribute::get(fn() => (float) $this->serviceParts->sum('subtotal'));
    }

    protected function grandTotal(): Attribute
    {
        return Attribute::get(fn() => $this->labor_total + $this->parts_total + (float) $this->transport_fee);
    }

    public function syncStock(): void
    {
        if ($this->stock_deducted_at) {
            return;
        }

        DB::transaction(function () {

            $fresh = self::lockForUpdate()->find($this->id);

            if ($fresh->stock_deducted_at) {
                return;
            }
            foreach ($this->serviceParts()->get() as $servicePart) {
                $sparePart = SparePart::lockForUpdate()->findOrFail($servicePart->spare_part_id);

                if ($sparePart->stock < $servicePart->quantity) {
                    throw new \RuntimeException("Stok {$sparePart->name} kurang. Sisa {$sparePart->stock}.");
                }

                $sparePart->addStock(
                    -$servicePart->quantity,
                    StockMovementType::Usage,
                    "Dipakai di servis kode {$this->booking_code}",
                    $this->id,
                );
            }

            $this->forceFill(['stock_deducted_at' => now()])->save();
        });
    }

    // Alasan servis belum boleh dikerjakan, atau null kalau boleh (aturan 11).
    // Gabungan dua cek di bawah; dipakai untuk logika dan tes.
    public static function startBlockerMessage(?self $record, mixed $scheduledAt): ?string
    {
        return self::runningServiceMessage($record) ?? self::aheadServiceMessage($record, $scheduledAt);
    }

    // Penghalang: hanya satu servis Dikerjakan dalam satu waktu (satu montir).
    public static function runningServiceMessage(?self $record): ?string
    {
        $running = self::query()
            ->where('status', ServiceStatus::InProgress->value)
            ->when($record, fn($q) => $q->whereKeyNot($record->id))
            ->exists();

        return $running ? 'Masih ada servis yang sedang dikerjakan.' : null;
    }

    // Peringatan (bukan penghalang, sejak 20 Nov 2026): ada servis Dikonfirmasi yang jadwalnya
    // lebih dulu. Admin boleh melewatinya, misalnya pelanggan itu belum datang.
    // $record null berarti servis baru: dianggap paling akhir dibuat.
    public static function aheadServiceMessage(?self $record, mixed $scheduledAt): ?string
    {
        $scheduledAt = Carbon::parse($scheduledAt)->startOfMinute();

        $ahead = self::query()
            ->where('status', ServiceStatus::Confirmed->value)
            ->when($record, fn($q) => $q->whereKeyNot($record->id))
            ->where(function ($q) use ($scheduledAt, $record) {
                $q->where('scheduled_at', '<', $scheduledAt);

                // Jam sama: yang dibuat lebih dulu antre lebih dulu.
                $q->orWhere(function ($q) use ($scheduledAt, $record) {
                    $q->where('scheduled_at', $scheduledAt);

                    if ($record) {
                        $q->where(fn($q) => $q
                            ->where('created_at', '<', $record->created_at)
                            ->orWhere(fn($q) => $q
                                ->where('created_at', $record->created_at)
                                ->where('id', '<', $record->id)));
                    }
                });
            })
            ->orderBy('scheduled_at')->orderBy('created_at')->orderBy('id')
            ->first();

        return $ahead
            ? "Servis atas nama {$ahead->customer_name} lebih dulu antre."
            : null;
    }

    // Status yang ikut nomor antrean: yang sudah pasti datang atau sudah dilayani.
    // Menunggu belum pasti; Batal, Ditolak, Kedaluwarsa tidak dihitung.
    public const QUEUE_STATUSES = [ServiceStatus::Confirmed, ServiceStatus::InProgress, ServiceStatus::Completed];

    /**
     * Nomor antrean hari itu (aturan 22): urutan jam booking, lalu waktu dibuat, lalu id.
     * Servis Selesai tetap dihitung, jadi nomor tidak berubah saat antrean di depan selesai.
     * Hanya untuk servis yang jadwalnya hari ini; selain itu null.
     *
     * @return array{number: int, current: ?int, ahead: int}|null
     */
    public function queueInfo(): ?array
    {
        if (!$this->scheduled_at?->isToday() || !in_array($this->status, self::QUEUE_STATUSES, true)) {
            return null;
        }

        $day = self::query()
            ->whereDate('scheduled_at', $this->scheduled_at->toDateString())
            ->whereIn('status', array_map(fn($s) => $s->value, self::QUEUE_STATUSES))
            ->orderBy('scheduled_at')->orderBy('created_at')->orderBy('id')
            ->get(['id', 'status']);

        $number = null;
        $current = null;
        $ahead = 0;

        foreach ($day->values() as $i => $s) {
            if ($s->status === ServiceStatus::InProgress) {
                $current = $i + 1;
            }

            if ($s->id === $this->id) {
                $number = $i + 1;
            } elseif ($number === null && in_array($s->status, [ServiceStatus::Confirmed, ServiceStatus::InProgress], true)) {
                $ahead++;
            }
        }

        return $number === null ? null : ['number' => $number, 'current' => $current, 'ahead' => $ahead];
    }

    public function invoiceNumber(): string
    {
        return 'INV-'
            . $this->scheduled_at->format('Ymd')
            . '-'
            . str_pad($this->id, 4, '0', STR_PAD_LEFT);
    }

    public function invoicePdf(): string
    {
        $this->load(['items', 'serviceParts.sparePart']);

        return Pdf::loadView('invoices.service', [
            'service' => $this,
            'invoiceNumber' => $this->invoiceNumber(),
        ])->setPaper('a4')->output();
    }

    public static function withDistance(array $data): array
    {
        $type = $data['booking_type'] ?? null;
        $type = $type instanceof BookingType ? $type : BookingType::tryFrom((string) $type);

        if ($type !== BookingType::HomeService || blank($data['latitude'] ?? null) || blank($data['longitude'] ?? null)) {
            return array_merge($data, [
                'distance_km' => null,
            ]);
        }

        $action = app(CreateBooking::class);
        $result = $action->measureDistance((float) $data['latitude'], (float) $data['longitude']);

        // Data bengkel belum diisi: simpan tanpa jarak, sama seperti booking pelanggan.
        if ($result === null) {
            return $data;
        }

        if ($message = $action->rangeError($result)) {
            throw ValidationException::withMessages(['data.latitude' => $message]);
        }

        return array_merge($data, [
            'distance_km' => $result->airKm,
        ]);
    }
}