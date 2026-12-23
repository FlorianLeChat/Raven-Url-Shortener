<?php

return [
    'api_key_reminder.body' => "Cette clé de gestion expire bientôt. Remplacez-la depuis la page de gestion "
        . "avant cette date pour continuer à gérer les liens ci-dessus : la nouvelle clé n'est affichée qu'une fois, "
        . "à vous uniquement. Après l'expiration, la clé actuelle peut encore être remplacée jusqu'à la date "
        . 'limite ci-dessous ; ensuite, elle est perdue pour de bon.',
    'api_key_reminder.field.expires' => 'Expire le',
    'api_key_reminder.field.link' => 'Lien',
    'api_key_reminder.field.links' => 'Liens',
    'api_key_reminder.field.rotation_deadline' => 'Dernière chance de la remplacer',
    'api_key_reminder.footer' => "Vous recevez ce courriel parce que vous avez demandé un rappel avant l'expiration "
        . 'de cette clé de gestion. Retirez l\'adresse depuis la page de gestion '
        . 'pour ne plus recevoir ces rappels.',
    'api_key_reminder.heading' => 'Votre clé de gestion expire bientôt',
    'api_key_reminder.next' => 'Ouvrez le lien avec la clé actuelle et choisissez « Nouvelle clé de gestion ».',
    'api_key_reminder.open' => 'Ouvrir la page de gestion',
    'api_key_reminder.status' => 'Expire bientôt',
    'api_key_reminder.subject' => '{1} La clé de gestion de « %slug% » expire bientôt'
        . '|]1,Inf[ La clé de gestion de %count% liens expire bientôt',
    'layout.automatic' => 'Ce courriel a été envoyé automatiquement par Raven Url Shortener.',
    'layout.colon' => ' : ',
    'layout.environment' => "Ce courriel provient de l'environnement %environment%.",
    'layout.next' => 'Prochaine étape',
    'reminder_confirmation.body' => "Quelqu'un a demandé que cette adresse reçoive un rappel avant l'expiration "
        . 'de la clé de gestion de chaque lien ci-dessus. Confirmez-la pour recevoir les rappels, une semaine '
        . "avant l'expiration puis la veille. Ils ne contiennent jamais de clé ni l'adresse vers laquelle mène "
        . 'un lien.',
    'reminder_confirmation.confirm' => "Confirmer l'adresse",
    'reminder_confirmation.field.link' => 'Lien',
    'reminder_confirmation.field.links' => 'Liens',
    'reminder_confirmation.footer' => 'Vous recevez ce courriel parce que cette adresse a été indiquée pour les '
        . 'rappels de ces liens.',
    'reminder_confirmation.heading' => 'Confirmez votre courriel de rappel',
    'reminder_confirmation.next' => "Si vous n'êtes pas à l'origine de cette demande, ignorez ce courriel : "
        . "l'adresse est effacée après %days% jours sans confirmation.",
    'reminder_confirmation.status' => 'À confirmer',
    'reminder_confirmation.subject' => '{1} Confirmez les rappels de « %slug% »'
        . '|]1,Inf[ Confirmez les rappels de %count% liens',
    'report.accepted.body' => "Votre signalement était fondé. Un administrateur l'a examiné et a désactivé le lien : "
        . 'il ne mène plus à sa cible.',
    'report.accepted.decision' => 'Désactivé',
    'report.accepted.heading' => 'Bien vu, merci !',
    'report.accepted.next' => "Vous n'avez rien d'autre à faire. Si un autre lien vous semble louche, "
        . 'signalez-le de la même façon.',
    'report.accepted.status' => 'Lien désactivé',
    'report.accepted.subject' => 'Bien vu : « %slug% » est désactivé',
    'report.field.decision' => 'Décision',
    'report.field.link' => 'Lien',
    'report.field.reported' => 'Signalé le',
    'report.field.reviewed' => 'Examiné le',
    'report.footer' => 'Vous recevez ce courriel car vous avez laissé votre adresse en signalant ce lien.',
    'report.rejected.body' => "Merci d'avoir signalé ce lien. Un administrateur a examiné votre signalement "
        . "et n'a trouvé aucune raison de désactiver le lien : il reste accessible.",
    'report.rejected.decision' => 'Maintenu en ligne',
    'report.rejected.heading' => 'Votre signalement a été examiné',
    'report.rejected.next' => 'Si vous avez de nouveaux éléments montrant que ce lien est malveillant, '
        . 'répondez à ce courriel en les détaillant.',
    'report.rejected.status' => 'Lien maintenu',
    'report.rejected.subject' => 'Signalement examiné : « %slug% » reste accessible',
    'summary.field.api' => "API d'administration",
    'summary.field.list' => 'Lister les signalements',
    'summary.field.review' => 'Examiner un signalement',
    'summary.field.suspected' => 'Liens soupçonnés par Google Safe Browsing',
    'summary.footer' => "Vous recevez ce résumé quotidien car cette adresse est le compte SMTP de l'API.",
    'summary.status' => 'En attente',
    'summary.subject' => '{1} 1 signalement à examiner|]1,Inf[ %count% signalements à examiner',
    'test_email.body' => "Le serveur de messagerie enregistré dans les réglages de l'instance a accepté ce courriel. "
        . "Raven Url Shortener peut l'utiliser pour envoyer ses courriels.",
    'test_email.field.sent' => 'Envoyé le',
    'test_email.footer' => "Vous recevez ce courriel car l'administrateur de l'instance a envoyé un test à cette "
        . 'adresse.',
    'test_email.heading' => 'Le serveur de messagerie fonctionne',
    'test_email.status' => 'Test reçu',
    'test_email.subject' => 'Test du serveur de messagerie',
    'trust_summary.field.api' => "API d'administration",
    'trust_summary.field.list' => 'Lister les demandes de confiance',
    'trust_summary.field.review' => 'Examiner une demande de confiance',
    'trust_summary.footer' => "Vous recevez ce résumé quotidien car cette adresse est le compte SMTP de l'API.",
    'trust_summary.status' => 'En attente',
    'trust_summary.subject' => '{1} 1 demande de confiance à examiner'
        . '|]1,Inf[ %count% demandes de confiance à examiner'
];
