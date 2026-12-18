<?php

return [
    'api_management_required' => 'Un webhook, un serveur MQTT ou un courriel de rappel nécessite la gestion par '
        . 'API : activez l\'option « apiManagement ».',
    'missing' => 'Ce lien court n\'a pas de webhook.',
    'mqtt_missing' => 'Ce lien court n\'a pas de serveur MQTT.',
    'mqtt_verification_failed' => 'Le serveur MQTT a refusé la connexion ou n\'a pas acquitté l\'évènement de '
        . 'vérification.',
    'rate_limited' => 'Le webhook ou le serveur MQTT de ce lien court a reçu son nombre maximal d\'évènements pour '
        . 'cette minute. Réessayez plus tard.',
    'verification_failed' => 'Le webhook n\'a pas répondu à la requête de vérification avec son défi.'
];
