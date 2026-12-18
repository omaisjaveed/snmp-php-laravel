<?php

namespace Database\Seeders;

use App\Models\Device;
use App\Models\DeviceProfile;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // Default admin account (change the password after first login)
        User::updateOrCreate(
            ['email' => 'admin@example.com'],
            [
                'name' => 'Administrator',
                'password' => Hash::make('admin123'),
                'role' => 'admin',
            ]
        );

        /*
         * Device profiles define vendor-specific CPU/memory OIDs.
         *
         * CPU entry:  {oid, label, scale?, inverse?, multi_value?}
         * Memory entry: {oid, label, role: total|used|free|avail, unit?: bytes|kb|mb}
         */

        // Matches the SNMP simulator's Linux agent and any real net-snmp host.
        $linux = DeviceProfile::firstOrNew(['name' => 'Linux (net-snmp / HOST-RESOURCES)']);
        $linux->fill([
            'name' => 'Linux Server (net-snmp / UCD-SNMP)',
            'vendor' => 'Linux',
            'is_default' => true,
            'cpu_oids' => [
                ['oid' => '1.3.6.1.4.1.2021.11.11.0', 'label' => 'CPU idle (ssCpuIdle)', 'inverse' => true, 'scale' => 1],
            ],
            'memory_oids' => [
                ['oid' => '1.3.6.1.4.1.2021.4.5.0', 'label' => 'Total RAM (memTotalReal)', 'role' => 'total', 'unit' => 'kb'],
                ['oid' => '1.3.6.1.4.1.2021.4.6.0', 'label' => 'Available RAM (memAvailReal)', 'role' => 'avail', 'unit' => 'kb'],
            ],
            'notes' => 'Standard UCD-SNMP-MIB shipped with net-snmp agents (ssCpuIdle, memTotalReal, memAvailReal).',
        ])->save();

        DeviceProfile::updateOrCreate(
            ['name' => 'Cisco IOS (CPU/MEM)'],
            [
                'vendor' => 'Cisco',
                'is_default' => false,
                'cpu_oids' => [
                    // Modern IOS/IOS-XE: CISCO-PROCESS-MIB cpmCPUTotal5minRev (table, instance 1)
                    ['oid' => '1.3.6.1.4.1.9.9.109.1.1.1.1.7.1', 'label' => 'CPU 5min avg', 'scale' => 1],
                    // Fallback for older IOS: 1.3.6.1.4.1.9.2.1.58 (avgLoad5min)
                    ['oid' => '1.3.6.1.4.1.9.2.1.58.0', 'label' => 'CPU 5s avg (old IOS)', 'scale' => 1],
                ],
                'memory_oids' => [
                    ['oid' => '1.3.6.1.4.1.9.9.48.1.1.1.5.1', 'label' => 'Memory Pool Used', 'role' => 'used', 'unit' => 'bytes'],
                    ['oid' => '1.3.6.1.4.1.9.9.48.1.1.1.6.1', 'label' => 'Memory Pool Free', 'role' => 'free', 'unit' => 'bytes'],
                ],
                'notes' => 'CISCO-PROCESS-MIB (new) with old-IOS fallback; CISCO-MEMORY-POOL-MIB for memory.',
            ]
        );

        DeviceProfile::updateOrCreate(
            ['name' => 'Windows Server (HOST-RESOURCES)'],
            [
                'vendor' => 'Microsoft',
                'is_default' => false,
                'cpu_oids' => [
                    ['oid' => '1.3.6.1.2.1.25.3.3.1.2', 'label' => 'Processor Load', 'multi_value' => true, 'scale' => 1],
                ],
                'memory_oids' => [
                    ['oid' => '1.3.6.1.2.1.25.2.3.1.5.6', 'label' => 'Physical Memory Size', 'role' => 'total'],
                    ['oid' => '1.3.6.1.2.1.25.2.3.1.6.6', 'label' => 'Physical Memory Used', 'role' => 'used'],
                ],
                'notes' => 'Windows hrStorage table index for physical memory may vary (commonly .6).',
            ]
        );

        $this->seedSimulatorDevices();
    }

    /**
     * Idempotently register the three SNMP simulator devices so monitoring
     * can be demonstrated out of the box (requires snmp-simulator running).
     */
    protected function seedSimulatorDevices(): void
    {
        $ciscoProfile = DeviceProfile::where('name', 'Cisco IOS (CPU/MEM)')->first();
        $linuxProfile = DeviceProfile::where('name', 'Linux Server (net-snmp / UCD-SNMP)')->first();

        Device::updateOrCreate(
            ['ip_address' => '127.0.0.1', 'snmp_port' => 10161],
            [
                'name' => 'Core Router 01',
                'device_type' => 'router',
                'location' => 'Server Room, Rack A1',
                'snmp_version' => 2,
                'snmp_community' => 'simpublic',
                'device_profile_id' => $ciscoProfile?->id,
                'monitoring_interval_seconds' => 60,
                'is_monitoring_enabled' => true,
                'is_simulated' => true,
                'description' => 'Simulated core router (SNMP simulator, port 10161).',
            ]
        );

        Device::updateOrCreate(
            ['ip_address' => '127.0.0.1', 'snmp_port' => 10261],
            [
                'name' => 'Access Switch 02',
                'device_type' => 'switch',
                'location' => 'Floor 2, Comms Cupboard',
                'snmp_version' => 2,
                'snmp_community' => 'simpublic',
                'device_profile_id' => $ciscoProfile?->id,
                'monitoring_interval_seconds' => 60,
                'is_monitoring_enabled' => true,
                'is_simulated' => true,
                'description' => 'Simulated access switch (SNMP simulator, port 10261).',
            ]
        );

        Device::updateOrCreate(
            ['ip_address' => '127.0.0.1', 'snmp_port' => 10361],
            [
                'name' => 'Office Server 03',
                'device_type' => 'server',
                'location' => 'Server Room, Rack B2',
                'snmp_version' => 3,
                'snmp_v3_username' => 'simuser',
                'snmp_v3_auth_protocol' => 'sha',
                'snmp_v3_auth_password' => 'authpass123',
                'snmp_v3_priv_protocol' => 'aes',
                'snmp_v3_priv_password' => 'privpass123',
                'device_profile_id' => $linuxProfile?->id,
                'monitoring_interval_seconds' => 60,
                'is_monitoring_enabled' => true,
                'is_simulated' => true,
                'description' => 'Simulated Linux server (SNMPv3 authPriv, port 10361).',
            ]
        );
    }
}
