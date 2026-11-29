<?php

return [
    'layout.next' => 'Prochaine étape',
    'layout.colon' => ' : ',
    'layout.automatic' => 'Ce courriel a été envoyé automatiquement par Raven Url Shortener.',
    'report.field.link' => 'Lien',
    'report.field.reported' => 'Signalé le',
    'report.field.reviewed' => 'Examiné le',
    'report.field.decision' => 'Décision',
    'report.accepted.subject' => 'Signalement accepté : « %slug% » est désactivé',
    'report.accepted.status' => 'Lien désactivé',
    'report.accepted.heading' => 'Votre signalement a été accepté',
    'report.accepted.decision' => 'Désactivé',
    'report.accepted.body' => "Merci d'avoir signalé ce lien. Un administrateur a examiné votre signalement "
        . 'et a désactivé le lien : il ne mène plus à sa cible.',
    'report.accepted.next' => "Vous n'avez rien d'autre à faire.",
    'report.rejected.subject' => 'Signalement examiné : « %slug% » reste accessible',
    'report.rejected.status' => 'Lien maintenu',
    'report.rejected.heading' => 'Votre signalement a été examiné',
    'report.rejected.decision' => 'Maintenu en ligne',
    'report.rejected.body' => "Merci d'avoir signalé ce lien. Un administrateur a examiné votre signalement "
        . "et n'a trouvé aucune raison de désactiver le lien : il reste accessible.",
    'report.rejected.next' => 'Si vous avez de nouveaux éléments montrant que ce lien est malveillant, '
        . 'répondez à ce courriel en les détaillant.',
    'report.footer' => 'Vous recevez ce courriel car vous avez laissé votre adresse en signalant ce lien.',
    'summary.subject' => '{1} 1 signalement à examiner|]1,Inf[ %count% signalements à examiner',
    'summary.status' => 'En attente',
    'summary.field.list' => 'Lister les signalements',
    'summary.field.review' => 'Examiner un signalement',
    'summary.field.api' => "API d'administration",
    'summary.footer' => "Vous recevez ce résumé quotidien car cette adresse est le compte SMTP de l'API."
];
