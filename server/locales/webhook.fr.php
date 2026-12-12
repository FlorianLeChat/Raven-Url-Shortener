<?php

return [
    'api_management_required' => 'Un webhook, un courtier MQTT ou un courriel de rappel nécessite la gestion par API : '
        . 'activez l\'option « apiManagement ».',
    'missing' => 'Le lien raccourci spécifié n\'a pas de webhook.',
    'mqtt_missing' => 'Le lien raccourci spécifié n\'a pas de courtier MQTT.',
    'mqtt_verification_failed' => 'Le courtier MQTT a refusé la connexion ou n\'a pas acquitté l\'événement de vérification.',
    'rate_limited' => 'Le webhook ou le courtier MQTT du lien raccourci spécifié a reçu son nombre maximal d\'événements pour cette minute. Veuillez réessayer plus tard.',
    'verification_failed' => 'Le webhook n\'a pas répondu à la requête de vérification avec son défi.'
];
