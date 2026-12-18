<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DeviceProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'vendor', 'model', 'cpu_oids', 'memory_oids', 'is_default', 'notes',
    ];

    protected $casts = [
        'cpu_oids' => 'array',
        'memory_oids' => 'array',
        'is_default' => 'boolean',
    ];

    public function devices()
    {
        return $this->hasMany(Device::class);
    }
}
