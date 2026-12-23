<?php

return [
    'disabled' => 'This short link was disabled by its owner or by an administrator.',
    'disabled_after_review' => 'An administrator disabled this short link after reviewing a report. Only an '
        . 'administrator can enable or delete it.',
    'expired' => 'This short link has expired.',
    'max_visits_reached' => 'This short link has reached its visit limit.',
    'password.invalid' => 'Wrong password for this short link. Check it and try again.',
    'password.missing' => 'This short link is protected by a password. Send it in the "Authorization" HTTP header.',
    'password.too_many_attempts' => 'Too many wrong passwords for this short link. Try again later.',
    'password.unexpected' => 'This short link has no password. Remove the "Authorization" HTTP header.',
    'reported' => 'This short link was reported and is waiting for an administrator to review it. '
        . 'It cannot be reached until then.',
    'self_referencing_url' => 'This URL leads back to the shortener. A short link cannot point to the shortener or '
        . 'to one of its own links.',
    'threat_check_unavailable' => 'This URL cannot be checked for threats right now. Try again later.',
    'too_many_threat_checks' => 'Your network has sent too many addresses to check today. Try again later.',
    'unknown_field' => 'This field cannot be updated on its own. Use one of: url, slug, password, expiresAt, '
        . 'maxVisits, reminderEmail.',
    'unreachable_url' => 'This URL could not be reached.',
    'unsafe_url.MALWARE' => 'This URL may be dangerous: Google Safe Browsing suspects it of spreading malware.',
    'unsafe_url.POTENTIALLY_HARMFUL_APPLICATION' => 'This URL may be dangerous: Google Safe Browsing suspects it of '
        . 'spreading potentially harmful applications.',
    'unsafe_url.SOCIAL_ENGINEERING' => 'This URL may be dangerous: Google Safe Browsing suspects it of phishing.',
    'unsafe_url.UNWANTED_SOFTWARE' => 'This URL may be dangerous: Google Safe Browsing suspects it of spreading '
        . 'unwanted software.'
];
