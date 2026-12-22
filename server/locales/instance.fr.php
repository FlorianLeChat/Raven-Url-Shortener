<?php

return [
    'already_initialized' => 'Cette instance est déjà initialisée : une clé d\'administrateur est active.',
    'invalid_setup_token' => 'Le jeton d\'initialisation est erroné ou expiré. Demandez-en un nouveau au serveur avec '
        . '« php bin/console app:setup-token ».',
    'link_creation_disabled' => 'L\'administrateur a désactivé la création de liens courts sur cette instance. '
        . 'Réessayez plus tard.',
    'mail_server_failed' => 'Le serveur de messagerie n\'a pas accepté le courriel. Vérifiez son hôte, son port, le '
        . 'chiffrement et les identifiants du compte.',
    'mail_server_not_configured' => 'Aucun serveur de messagerie n\'est activé sur cette instance. Enregistrez '
        . 'd\'abord ses réglages, puis relancez le test.',
    'mqtt_disabled' => 'L\'administrateur a désactivé les serveurs MQTT sur cette instance : retirez l\'option '
        . '« mqttUrl ».',
    'password_required_again' => 'Saisissez à nouveau le mot de passe : le serveur ou le compte a changé.',
    'webhooks_disabled' => 'L\'administrateur a désactivé les webhooks sur cette instance : retirez l\'option '
        . '« webhookUrl ».'
];
