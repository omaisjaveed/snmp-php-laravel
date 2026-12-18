<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Device extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'ip_address',
        'device_type',
        'location',
        'snmp_version',
        'snmp_port',
        'snmp_community',
        'snmp_v3_username',
        'snmp_v3_auth_protocol',
        'snmp_v3_auth_password',
        'snmp_v3_priv_protocol',
        'snmp_v3_priv_password',
        'device_profile_id',
        'monitoring_interval_seconds',
        'is_monitoring_enabled',
        'cpu_threshold',
        'memory_threshold',
        'is_simulated',
        'description',
    ];

    /**
     * Credentials are encrypted at rest and hidden from any array/JSON output.
     */
    protected $hidden = [
        'snmp_community',
        'snmp_v3_auth_password',
        'snmp_v3_priv_password',
    ];

    protected $casts = [
        'snmp_community' => 'encrypted',
        'snmp_v3_auth_password' => 'encrypted',
        'snmp_v3_priv_password' => 'encrypted',
        'snmp_version' => 'integer',
        'snmp_port' => 'integer',
        'monitoring_interval_seconds' => 'integer',
        'is_monitoring_enabled' => 'boolean',
        'is_simulated' => 'boolean',
        'cpu_threshold' => 'integer',
        'memory_threshold' => 'integer',
        'device_profile_id' => 'integer',
        'last_polled_at' => 'datetime',
    ];

    public function profile()
    {
        return $this->belongsTo(DeviceProfile::class, 'device_profile_id');
    }

    public function monitoringRecords()
    {
        return $this->hasMany(MonitoringRecord::class);
    }

    public function networkInterfaces()
    {
        return $this->hasMany(NetworkInterface::class);
    }

    public function alerts()
    {
        return $this->hasMany(Alert::class);
    }

    public function latestRecord()
    {
        return $this->hasOne(MonitoringRecord::class)->latestOfMany('polled_at');
    }

    public function activeAlerts()
    {
        return $this->hasMany(Alert::class)->whereIn('state', ['active', 'acknowledged']);
    }

    public function scopeEnabled($query)
    {
        return $query->where('is_monitoring_enabled', true);
    }
}
