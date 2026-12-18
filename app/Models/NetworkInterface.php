<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NetworkInterface extends Model
{
    use HasFactory;

    protected $table = 'network_interfaces';

    protected $fillable = [
        'device_id', 'if_index', 'name', 'description', 'mac_address',
        'speed_bps', 'oper_status', 'admin_status', 'is_monitored', 'last_change_at',
    ];

    protected $casts = [
        'is_monitored' => 'boolean',
        'last_change_at' => 'datetime',
    ];

    public function device()
    {
        return $this->belongsTo(Device::class);
    }

    public function metrics()
    {
        return $this->hasMany(InterfaceMetric::class);
    }

    public function latestMetric()
    {
        return $this->hasOne(InterfaceMetric::class)->latestOfMany('sampled_at');
    }
}
