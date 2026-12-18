<?php

return [
    'already_initialized' => 'Cette instance est déjà initialisée : une clé d\'administrateur est active.',
    'invalid_setup_token' => 'Le jeton d\'initialisation est erroné ou expiré. Demandez-en un nouveau au serveur avec '
        . '« php bin/console app:setup-token ».',
    'link_creation_disabled' => 'L\'administrateur a désactivé la création de liens courts sur cette instance. '
        . 'Réessayez plus tard.',
    'mqtt_disabled' => 'L\'administrateur a désactivé les serveurs MQTT sur cette instance : retirez l\'option '
        . '« mqttUrl ».',
    'webhooks_disabled' => 'L\'administrateur a désactivé les webhooks sur cette instance : retirez l\'option '
        . '« webhookUrl ».'
];
