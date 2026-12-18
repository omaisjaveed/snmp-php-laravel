<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Alert extends Model
{
    use HasFactory;

    protected $fillable = [
        'device_id', 'network_interface_id', 'type', 'severity', 'state',
        'occurrence_count', 'message', 'first_triggered_at', 'last_triggered_at',
        'acknowledged_at', 'resolved_at',
    ];

    protected $casts = [
        'first_triggered_at' => 'datetime',
        'last_triggered_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function device()
    {
        return $this->belongsTo(Device::class);
    }

    public function networkInterface()
    {
        return $this->belongsTo(NetworkInterface::class);
    }

    public function scopeActive($query)
    {
        return $query->where('state', 'active');
    }

    public function scopeUnacknowledged($query)
    {
        return $query->where('state', 'active');
    }
}
