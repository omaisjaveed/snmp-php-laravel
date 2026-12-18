<?php

namespace App\Http\Requests;

class UpdateDeviceRequest extends DeviceRequest
{
    public function rules(): array
    {
        $deviceId = $this->route('device')->id;

        return collect($this->baseRules())->map(function ($rules, $field) use ($deviceId) {
            if ($field === 'ip_address') {
                // Make unique() ignore the device being updated.
                return collect($rules)->map(function ($rule) use ($deviceId) {
                    if (is_object($rule) && method_exists($rule, 'ignore')) {
                        return $rule->ignore($deviceId);
                    }

                    return $rule;
                })->all();
            }

            return $rules;
        })->all();
    }

    public function messages(): array
    {
        return [
            'ip_address.unique' => 'A device with this IP address is already registered.',
        ];
    }
}
