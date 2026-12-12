<?php

return [
    'api_management_required' => 'A webhook, an MQTT broker or a reminder email requires API management: '
        . 'enable the "apiManagement" option.',
    'missing' => 'The specified shortcut link has no webhook.',
    'mqtt_missing' => 'The specified shortcut link has no MQTT broker.',
    'mqtt_verification_failed' => 'The MQTT broker refused the connection or did not acknowledge the verification event.',
    'rate_limited' => 'The webhook or MQTT broker of the specified shortcut link has received its maximum number of events for this minute. Please try again later.',
    'verification_failed' => 'The webhook did not answer the verification request with its challenge.'
];
