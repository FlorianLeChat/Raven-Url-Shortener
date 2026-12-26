<?php

return [
    'api_management_required' => 'A webhook, an MQTT broker or a reminder address requires API management: '
        . 'enable the "apiManagement" option.',
    'format_mismatch' => 'This is not the address of a %service% webhook. Copy the one %service% gives you.',
    'missing' => 'This short link has no webhook.',
    'mqtt_missing' => 'This short link has no MQTT broker.',
    'mqtt_verification_failed' => 'The MQTT broker refused the connection or did not acknowledge the verification '
        . 'event.',
    'rate_limited' => 'The webhook or MQTT broker of this short link has received its maximum number of events for '
        . 'this minute. Try again later.',
    'service_verification_failed' => '%service% refused the test message. Check the address of the webhook.',
    'verification_failed' => 'The webhook did not answer the verification request with its challenge.',

    'event.link.visited' => 'Short link visited',
    'event.link.max_visits_reached' => 'Visit limit of a short link reached',
    'event.link.updated' => 'Short link updated',
    'event.link.deleted' => 'Short link deleted',
    'event.link.expiring' => 'Short link about to expire',
    'event.link.expired' => 'Short link expired',
    'event.link.api_key_expiring' => 'Management key about to expire',
    'event.link.api_key_expired' => 'Management key expired',
    'event.link.trusted' => 'Short link marked as trusted',
    'event.link.reported' => 'Short link reported',
    'event.link.report_reviewed' => 'Report of a short link reviewed',
    'event.link.trust_requested' => 'Trust requested for a short link',
    'event.link.ping' => 'Connection test',

    'detail.link' => 'Short link',
    'detail.target' => 'Target address',
    'detail.visits' => 'Visits',
    'detail.action' => 'What happens to the link',
    'detail.fields' => 'Changes',
    'detail.reason' => 'Reason',
    'detail.status' => 'Decision',
    'detail.slugs' => 'Links of the key',
    'detail.expiresAt' => 'Expiration',
    'detail.rotationDeadline' => 'Deadline to replace the key',

    'action.expire' => 'It expires',
    'action.delete' => 'It is deleted',

    'reason.owner' => 'Deleted by its owner',
    'reason.admin' => 'Deleted by the administrator',
    'reason.cleanup' => 'Deleted by the automatic cleanup',
    'reason.max_visits' => 'Visit limit reached',

    'status.accepted' => 'Report accepted, link disabled',
    'status.rejected' => 'Report rejected, link kept',

    'changed.id' => 'identifier',
    'changed.url' => 'target address',
    'changed.slug' => 'ending',
    'changed.enabled' => 'state (enabled or disabled)',
    'changed.trusted' => 'trust',
    'changed.options.password' => 'password',
    'changed.options.expiresAt' => 'expiration date',
    'changed.options.maxVisits' => 'visit limit',
    'changed.options.maxVisitsAction' => 'action at the visit limit',
    'changed.options.apiManagement' => 'management through a key',
    'changed.options.apiKey' => 'management key',
    'changed.options.reminder' => 'reminder email',
    'changed.options.webhook' => 'webhook',
    'changed.options.mqtt' => 'MQTT broker'
];
