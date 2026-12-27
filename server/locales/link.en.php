<?php

return [
    'disabled' => 'This short link was disabled by its owner or by an administrator.',
    'disabled_by_admin' => 'An administrator disabled this short link. Only an '
        . 'administrator can enable or delete it.',
    'expired' => 'This short link has expired.',
    'frozen' => 'This short link was reported. You can change or delete it once an administrator has reviewed the report.',
    'max_visits_reached' => 'This short link has reached its visit limit.',
    'password.invalid' => 'Wrong password for this short link. Check it and try again.',
    'password.missing' => 'This short link is protected by a password. Send it in the "Authorization" HTTP header.',
    'password.too_many_attempts' => 'Too many wrong passwords for this short link. Try again later.',
    'password.too_many_checks' => 'Too many passwords sent in a short time. Try again in a minute.',
    'password.unexpected' => 'This short link has no password. Remove the "Authorization" HTTP header.',
    'preview_refused' => 'This short link has a password or a visit limit: open it to see where it leads.',
    'reported' => 'This short link was reported and is waiting for an administrator to review it. '
        . 'It cannot be reached until then.',
    'self_referencing_url' => 'This URL leads back to the shortener. A short link cannot point to the shortener or '
        . 'to one of its own links.',
    'threat_check_unavailable' => 'This URL cannot be checked for threats right now. Try again later.',
    'too_many_client_links_to_site' => 'Your network has already created %max% short links to this site in the last 24 '
        . 'hours. Try again later, or ask an administrator for an access key that lifts this limit.',
    'too_many_destination_checks' => 'Your network has sent too many webhooks or MQTT brokers to check today. '
        . 'Try again later.',
    'too_many_email_checks' => 'Your network has sent too many email addresses to check today. Try again later.',
    'too_many_links' => 'Your network has already created or changed short links %max% times in '
        . 'the last 24 hours. Try again later, or ask an administrator for an access key that lifts this limit.',
    'too_many_links_to_site' => 'This site has already received %max% new short links in the last 24 hours. '
        . 'Try again later, or ask an administrator for an access key that lifts this limit.',
    'too_many_threat_checks' => 'Your network has sent too many addresses to check today. Try again later.',
    'too_many_url_checks' => 'Your network has sent too many addresses to check today. Try again later.',
    'unknown_field' => 'This field cannot be updated on its own. Use one of: url, slug, password, expiresAt, '
        . 'maxVisits, reminderEmail.',
    'unreachable_url' => 'This URL could not be reached or answered with an error. Check it, or ask an '
        . 'administrator for an access key that lifts this check.',
    'unsafe_url.MALWARE' => 'This URL may be dangerous: Google Safe Browsing suspects it of spreading malware.',
    'unsafe_url.POTENTIALLY_HARMFUL_APPLICATION' => 'This URL may be dangerous: Google Safe Browsing suspects it of '
        . 'spreading potentially harmful applications.',
    'unsafe_url.SOCIAL_ENGINEERING' => 'This URL may be dangerous: Google Safe Browsing suspects it of phishing.',
    'unsafe_url.UNWANTED_SOFTWARE' => 'This URL may be dangerous: Google Safe Browsing suspects it of spreading '
        . 'unwanted software.'
];
