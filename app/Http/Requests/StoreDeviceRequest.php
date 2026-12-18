<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class StoreDeviceRequest extends DeviceRequest
{
    public function rules(): array
    {
        return $this->baseRules();
    }

    public function messages(): array
    {
        return [
            'snmp_community.required_if' => 'Community string is required for SNMPv1/v2c devices.',
            'snmp_v3_username.required_if' => 'SNMPv3 username is required for SNMPv3 devices.',
            'ip_address.unique' => 'A device with this IP address is already registered.',
        ];
    }
}
