<?php

return [
    'api_management_required' => 'Un webhook, un serveur MQTT ou une adresse de rappel nécessite la gestion par '
        . 'API : activez l\'option « apiManagement ».',
    'format_mismatch' => 'Cette adresse n\'est pas celle d\'un webhook %service%. '
        . 'Copiez celle que %service% vous donne.',
    'missing' => 'Ce lien court n\'a pas de webhook.',
    'mqtt_missing' => 'Ce lien court n\'a pas de serveur MQTT.',
    'mqtt_verification_failed' => 'Le serveur MQTT a refusé la connexion ou n\'a pas acquitté l\'évènement de '
        . 'vérification.',
    'rate_limited' => 'Le webhook ou le serveur MQTT de ce lien court a utilisé ses évènements ou son temps de '
        . 'livraison pour cette minute. Réessayez plus tard.',
    'service_verification_failed' => '%service% a refusé le message de test. Vérifiez l\'adresse du webhook.',
    'verification_failed' => 'Le webhook n\'a pas renvoyé le défi reçu dans la requête de vérification.',

    'event.link.visited' => 'Lien court visité',
    'event.link.max_visits_reached' => 'Limite de visites d\'un lien court atteinte',
    'event.link.updated' => 'Lien court modifié',
    'event.link.deleted' => 'Lien court supprimé',
    'event.link.expiring' => 'Lien court bientôt expiré',
    'event.link.expired' => 'Lien court expiré',
    'event.link.api_key_expiring' => 'Clé de gestion bientôt expirée',
    'event.link.api_key_expired' => 'Clé de gestion expirée',
    'event.link.trusted' => 'Confiance accordée à un lien court',
    'event.link.reported' => 'Lien court signalé',
    'event.link.report_reviewed' => 'Signalement d\'un lien court traité',
    'event.link.trust_requested' => 'Confiance demandée pour un lien court',
    'event.link.ping' => 'Test de connexion',

    'detail.link' => 'Lien court',
    'detail.target' => 'Adresse cible',
    'detail.visits' => 'Visites',
    'detail.action' => 'Effet sur le lien',
    'detail.fields' => 'Modifications',
    'detail.reason' => 'Raison',
    'detail.status' => 'Décision',
    'detail.slugs' => 'Liens de la clé',
    'detail.expiresAt' => 'Expiration',
    'detail.rotationDeadline' => 'Date limite pour remplacer la clé',

    'action.expire' => 'Il expire',
    'action.delete' => 'Il est supprimé',

    'reason.owner' => 'Supprimé par son propriétaire',
    'reason.admin' => 'Supprimé par l\'administrateur',
    'reason.cleanup' => 'Supprimé par le nettoyage automatique',
    'reason.max_visits' => 'Limite de visites atteinte',

    'status.accepted' => 'Signalement accepté, lien désactivé',
    'status.rejected' => 'Signalement rejeté, lien conservé',

    'changed.id' => 'identifiant',
    'changed.url' => 'adresse cible',
    'changed.slug' => 'segment d\'adresse',
    'changed.enabled' => 'état (activé ou désactivé)',
    'changed.trusted' => 'confiance',
    'changed.options.password' => 'mot de passe',
    'changed.options.expiresAt' => 'date d\'expiration',
    'changed.options.maxVisits' => 'limite de visites',
    'changed.options.maxVisitsAction' => 'action à la limite de visites',
    'changed.options.apiManagement' => 'gestion par clé',
    'changed.options.apiKey' => 'clé de gestion',
    'changed.options.reminder' => 'adresse de rappel',
    'changed.options.webhook' => 'webhook',
    'changed.options.mqtt' => 'serveur MQTT'
];
