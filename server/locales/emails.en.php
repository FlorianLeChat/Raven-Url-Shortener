<?php

return [
    'layout.automatic' => 'This email was sent automatically by Raven Url Shortener.',
    'layout.colon' => ': ',
    'layout.environment' => 'This email comes from the %environment% environment.',
    'layout.next' => 'Next step',
    'report.accepted.body' => 'Your report was right. An administrator reviewed it and disabled the link: '
        . 'it no longer leads to its target, so no one else will fall for it. The raven owes you one.',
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
    'summary.footer' => 'You receive this daily summary because this address is the SMTP account of the API.',
    'summary.status' => 'Pending',
    'summary.subject' => '{1} 1 report to review|]1,Inf[ %count% reports to review',
    'trust_summary.field.api' => 'Administrator API',
    'trust_summary.field.list' => 'List the trust requests',
    'trust_summary.field.review' => 'Review a trust request',
    'trust_summary.footer' => 'You receive this daily summary because this address is the SMTP account of the API.',
    'trust_summary.status' => 'Pending',
    'trust_summary.subject' => '{1} 1 trust request to review|]1,Inf[ %count% trust requests to review'
];
