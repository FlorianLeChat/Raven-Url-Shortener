<?php

return [
    'api_management_required' => 'A webhook, an MQTT broker or a reminder email requires API management: '
        . 'enable the "apiManagement" option.',
    'missing' => 'This short link has no webhook.',
    'mqtt_missing' => 'This short link has no MQTT broker.',
    'mqtt_verification_failed' => 'The MQTT broker refused the connection or did not acknowledge the verification '
        . 'event.',
    'rate_limited' => 'The webhook or MQTT broker of this short link has received its maximum number of events for '
        . 'this minute. Try again later.',
    'verification_failed' => 'The webhook did not answer the verification request with its challenge.'
];
