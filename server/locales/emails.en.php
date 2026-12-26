<?php

return [
    'api_key_reminder.body' => 'This management key expires soon. To keep managing every link above, replace it '
        . 'before that date from the management page. The new key is shown once, to you only. After the expiration, '
        . 'you can still replace the current key until the deadline above. After that, it is lost for good.',
    'api_key_reminder.field.expires' => 'Expires on',
    'api_key_reminder.field.link' => 'Link',
    'api_key_reminder.field.links' => 'Links',
    'api_key_reminder.field.rotation_deadline' => 'Deadline to replace it',
    'api_key_reminder.footer' => 'You receive this email because you asked to be reminded before this '
        . 'management key expires. Remove the address from the management page to stop these reminders.',
    'api_key_reminder.heading' => 'Your management key expires soon',
    'api_key_reminder.next' => 'Open the link with the current key and choose "New management key".',
    'api_key_reminder.open' => 'Open the management page',
    'api_key_reminder.status' => 'Expires soon',
    'api_key_reminder.subject' => '{1} The management key of "%slug%" expires soon'
        . '|]1,Inf[ The management key of %count% links expires soon',
    'layout.automatic' => 'This email was sent automatically by Raven Url Shortener.',
    'layout.colon' => ': ',
    'layout.environment' => 'This email comes from the %environment% environment.',
    'layout.next' => 'Next step',
    'reminder_confirmation.body' => 'Someone asked for this address to be reminded before the management key of each '
        . 'link above expires. Confirm it to receive the reminders, a week before the expiration and again the day '
        . 'before. They never include a key or the address a link leads to.',
    'reminder_confirmation.confirm' => 'Confirm the address',
    'reminder_confirmation.field.link' => 'Link',
    'reminder_confirmation.field.links' => 'Links',
    'reminder_confirmation.footer' => 'You receive this email because this address was given for the reminders '
        . 'of these links.',
    'reminder_confirmation.heading' => 'Confirm your reminder email',
    'reminder_confirmation.next' => 'If you did not ask for it, ignore this email: the address is erased '
        . 'after %days% days without confirmation.',
    'reminder_confirmation.status' => 'To confirm',
    'reminder_confirmation.subject' => '{1} Confirm the reminders of "%slug%"'
        . '|]1,Inf[ Confirm the reminders of %count% links',
    'report.accepted.body' => 'Your report was right. An administrator reviewed it and disabled the link: '
        . 'it no longer leads to its target.',
    'report.accepted.decision' => 'Disabled',
    'report.accepted.heading' => 'Well spotted, thank you!',
    'report.accepted.next' => 'Nothing else to do. If another link ever looks wrong to you, report it the same way.',
    'report.accepted.status' => 'Link disabled',
    'report.accepted.subject' => 'Well spotted: "%slug%" is disabled',
    'report.field.decision' => 'Decision',
    'report.field.link' => 'Link',
    'report.field.reported' => 'Reported on',
    'report.field.reviewed' => 'Reviewed on',
    'report.footer' => 'You receive this email because you left your address when reporting this link.',
    'report.rejected.body' => 'Thank you for reporting this link. An administrator reviewed your report '
        . 'and found no reason to disable the link: it stays available.',
    'report.rejected.decision' => 'Kept online',
    'report.rejected.heading' => 'Your report has been reviewed',
    'report.rejected.next' => 'If you have new evidence that this link is harmful, '
        . 'reply to this email with the details.',
    'report.rejected.status' => 'Link kept online',
    'report.rejected.subject' => 'Report reviewed: "%slug%" stays available',
    'summary.field.api' => 'Administrator API',
    'summary.field.list' => 'List the reports',
    'summary.field.review' => 'Review a report',
    'summary.field.suspected' => 'Links suspected by Google Safe Browsing',
    'summary.footer' => 'You receive this daily summary because this address is the SMTP account of the API.',
    'summary.status' => 'Pending',
    'summary.subject' => '{1} 1 report to review|]1,Inf[ %count% reports to review',
    'test_email.body' => 'The mail server saved in the settings of the instance accepted this email. '
        . 'Raven Url Shortener can send its emails through it.',
    'test_email.field.sent' => 'Sent on',
    'test_email.footer' => 'You receive this email because the administrator of the instance sent a test to this '
        . 'address.',
    'test_email.heading' => 'The mail server works',
    'test_email.status' => 'Test received',
    'test_email.subject' => 'Test of the mail server',
    'trust_summary.field.api' => 'Administrator API',
    'trust_summary.field.list' => 'List the trust requests',
    'trust_summary.field.review' => 'Review a trust request',
    'trust_summary.footer' => 'You receive this daily summary because this address is the SMTP account of the API.',
    'trust_summary.status' => 'Pending',
    'trust_summary.subject' => '{1} 1 trust request to review|]1,Inf[ %count% trust requests to review'
];
