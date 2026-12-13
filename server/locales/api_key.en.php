<?php

return [
    'expired' => 'This API key has expired. Rotate it with "POST /v1/link/{identifier}/api-key/rotate" before '
        . '%deadline%, or the link can no longer be managed.',
    'expired_for_good' => 'This API key expired more than 30 days ago, so the link can no longer be managed.',
    'invalid' => 'This API key is not valid. Check it and try again.',
    'missing' => 'The API key is missing. Send it in the "Authorization" HTTP header.',
    'none' => 'This short link has no API key.'
];
