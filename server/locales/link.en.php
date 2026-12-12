<?php

return [
    'disabled' => 'The specified shortcut link has been disabled by its owner or by an administrator.',
    'disabled_after_review' => 'The specified shortcut link was disabled by an administrator after a review of a report. It cannot be enabled again.',
    'expired' => 'The specified shortcut link has expired.',
    'max_visits_reached' => 'The specified shortcut link has reached its maximum number of visits.',
    'password.invalid' => 'The password you provided for the shortcut link is invalid. Please check it and try again.',
    'password.missing' => 'The specified shortcut link is protected by a password. Please provide it in the "Authorization" HTTP header.',
    'password.too_many_attempts' => 'Too many wrong passwords were sent for the specified shortcut link. Please try again later.',
    'password.unexpected' => 'The specified shortcut link is not protected by a password. Please remove the "Authorization" HTTP header.',
    'reported' => 'The specified shortcut link has been reported by one or more users. This link must be verified by an administrator before it can be reached again.',
    'self_referencing_url' => 'The specified URL leads to the URL shortener itself. A shortcut link cannot point to the shortener or to one of its own links.',
    'unknown_field' => 'This field cannot be updated on its own. Use one of: url, slug, password, expiresAt, '
        . 'maxVisits, reminderEmail.',
    'unreachable_url' => 'The specified URL is unreachable.'
];
