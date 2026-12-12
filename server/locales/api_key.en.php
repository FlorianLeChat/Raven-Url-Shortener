<?php

return [
    'expired' => 'The API key has expired. Rotate it through "POST /v1/link/{identifier}/api-key/rotate" before '
        . '%deadline%, or the link can no longer be managed.',
    'expired_for_good' => 'The API key expired more than 30 days ago: the link can no longer be managed.',
    'invalid' => 'The provided API key is invalid. Please check it and try again.',
    'missing' => 'The API key is missing. Please provide it in the "Authorization" HTTP header.',
    'none' => 'The specified shortcut link has no API key.'
];
