<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Authorized Monitoring Targets
    |--------------------------------------------------------------------------
    |
    | Devices may only be registered with IP addresses inside these CIDR
    | ranges. This prevents the monitoring system from being pointed at
    | arbitrary internet hosts. Loopback is allowed for the bundled SNMP
    | simulator during development/testing.
    |
    */

    'allowed_networks' => [
        '127.0.0.0/8',
        '::1/128',
        '10.0.0.0/8',
        '172.16.0.0/12',
        '192.168.0.0/16',
    ],
];
