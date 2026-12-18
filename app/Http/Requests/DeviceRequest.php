<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\Rule;

/**
 * Shared device rules: input validation + the security constraint that
 * monitoring targets must fall inside authorized network ranges
 * (config/monitoring.php), so arbitrary hosts cannot be scanned.
 */
abstract class DeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->isAdmin();
    }

    public function baseRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'ip_address' => [
                'required', 'ip', 'max:45',
                Rule::unique('devices')->where(
                    fn ($query) => $query->where('snmp_port', (int) $this->input('snmp_port', 161))
                ),
                $this->allowedNetworkRule(),
            ],
            'device_type' => ['required', 'in:router,switch,server,firewall,printer,other'],
            'location' => ['nullable', 'string', 'max:255'],
            'snmp_version' => ['required', 'integer', 'in:1,2,3'],
            'snmp_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'snmp_community' => ['required_if:snmp_version,1,2', 'nullable', 'string', 'max:255'],
            'snmp_v3_username' => ['required_if:snmp_version,3', 'nullable', 'string', 'max:255'],
            'snmp_v3_auth_protocol' => ['nullable', 'in:MD5,SHA,SHA256,SHA512'],
            'snmp_v3_auth_password' => ['required_with:snmp_v3_auth_protocol', 'nullable', 'string', 'max:255'],
            'snmp_v3_priv_protocol' => ['nullable', 'in:DES,AES128,AES192,AES256'],
            'snmp_v3_priv_password' => ['required_with:snmp_v3_priv_protocol', 'nullable', 'string', 'max:255'],
            'device_profile_id' => ['nullable', 'exists:device_profiles,id'],
            'monitoring_interval_seconds' => ['required', 'integer', 'in:30,60,300,600'],
            'is_monitoring_enabled' => ['boolean'],
            'is_simulated' => ['boolean'],
            'cpu_threshold' => ['required', 'integer', 'min:1', 'max:100'],
            'memory_threshold' => ['required', 'integer', 'min:1', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Validates that the submitted IP is inside one of the authorized
     * CIDR ranges from config("monitoring.allowed_networks").
     */
    protected function allowedNetworkRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $ip = @inet_pton((string) $value);

            if ($ip === false) {
                $fail('The IP address is not valid.');

                return;
            }

            foreach ((array) Config::get('monitoring.allowed_networks', []) as $range) {
                [$network, $bits] = array_pad(explode('/', $range), 2, null);
                $net = @inet_pton($network);

                if ($net === false) {
                    continue;
                }

                $bits = $bits === null ? strlen($net) * 8 : (int) $bits;

                if (strlen($net) !== strlen($ip) || $bits < 0 || $bits > strlen($net) * 8) {
                    continue;
                }

                // Compare the first $bits bytes with a zeroed remainder.
                $maskBytes = intdiv($bits, 8);
                $maskBits = $bits % 8;

                $mask = str_repeat(chr(0xFF), $maskBytes)
                    . ($maskBits ? chr((0xFF << (8 - $maskBits)) & 0xFF) : '')
                    . str_repeat(chr(0x00), strlen($net) - $maskBytes - ($maskBits ? 1 : 0));

                if ((($ip ^ $net) & $mask) === str_repeat(chr(0x00), strlen($net))) {
                    return;
                }
            }

            $fail('The IP address is outside the authorized monitoring networks.');
        };
    }
}
