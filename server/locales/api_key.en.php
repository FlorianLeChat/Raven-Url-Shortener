<?php

return [
    'already_attached' => 'This short link already has this management key.',
    'expired' => 'This management key has expired. Replace it with "POST /v1/link/{identifier}/api-key/rotate" before '
        . '%deadline%, or its links can no longer be managed.',
    'expired_for_good' => 'This management key has expired and can no longer be replaced, so its links can no '
        . 'longer be managed.',
    'full' => 'This management key already manages %limit% short links, the most this instance allows.',
    'invalid' => 'This key is not valid. Check it and try again.',
    'missing' => 'The key is missing. Send it in the "Authorization" HTTP header.',
    'none' => 'This short link has no management key.',
    'not_shared' => 'This management key manages this short link only. Replace it to get a new one.',
    'target_expired' => 'This management key has expired. Replace it before you attach a short link to it.',
    'target_invalid' => 'This management key is not valid. Check it and try again.'
];
