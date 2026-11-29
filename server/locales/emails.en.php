<?php

return [
    'layout.next' => 'Next step',
    'layout.colon' => ': ',
    'layout.automatic' => 'This email was sent automatically by Raven Url Shortener.',
    'report.field.link' => 'Link',
    'report.field.reported' => 'Reported on',
    'report.field.reviewed' => 'Reviewed on',
    'report.field.decision' => 'Decision',
    'report.accepted.subject' => 'Report accepted: "%slug%" is disabled',
    'report.accepted.status' => 'Link disabled',
    'report.accepted.heading' => 'Your report has been accepted',
    'report.accepted.decision' => 'Disabled',
    'report.accepted.body' => 'Thank you for reporting this link. An administrator reviewed your report '
        . 'and disabled the link: it no longer leads to its target.',
    'report.accepted.next' => 'There is nothing else to do on your part.',
    'report.rejected.subject' => 'Report reviewed: "%slug%" stays available',
    'report.rejected.status' => 'Link kept online',
    'report.rejected.heading' => 'Your report has been reviewed',
    'report.rejected.decision' => 'Kept online',
    'report.rejected.body' => 'Thank you for reporting this link. An administrator reviewed your report '
        . 'and found no reason to disable the link: it stays available.',
    'report.rejected.next' => 'If you have new evidence that this link is harmful, '
        . 'reply to this email with the details.',
    'report.footer' => 'You receive this email because you left your address when reporting this link.',
    'summary.subject' => '{1} 1 report to review|]1,Inf[ %count% reports to review',
    'summary.status' => 'Pending',
    'summary.field.list' => 'List the reports',
    'summary.field.review' => 'Review a report',
    'summary.field.api' => 'Administrator API',
    'summary.footer' => 'You receive this daily summary because this address is the SMTP account of the API.'
];
