<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InterfaceMetric extends Model
{
    use HasFactory;

    protected $fillable = [
        'network_interface_id', 'in_octets', 'out_octets',
        'in_rate_bps', 'out_rate_bps',
        'in_errors', 'out_errors', 'in_discards', 'out_discards', 'sampled_at',
    ];

    protected $casts = [
        'sampled_at' => 'datetime',
    ];

    public function networkInterface()
    {
        return $this->belongsTo(NetworkInterface::class);
    }
}
