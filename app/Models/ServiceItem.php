<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceItem extends Model
{
    use Concerns\HasWarranty;

    protected $fillable = [
        'service_id',
        'service_type_id',
        'name',
        'price',
        'warranty_days',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'warranty_days' => 'integer',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function serviceType(): BelongsTo
    {
        // Jasa yang sudah diarsipkan tetap bisa dibaca dari nota lama.
        return $this->belongsTo(ServiceType::class)->withTrashed();
    }
}