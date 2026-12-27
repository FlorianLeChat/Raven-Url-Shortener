<?php

return [
    'already_initialized' => 'Cette instance est déjà installée : une clé d\'administrateur est active.',
    'expiration_disabled' => 'L\'administrateur a désactivé l\'expiration des liens courts sur cette instance : laissez '
        . 'le champ « expiresAt » vide ou retirez-le.',
    'expiration_too_far' => 'La date d\'expiration doit tomber dans les %days% prochains jours.',
    'invalid_setup_token' => 'Le jeton d\'installation est erroné ou expiré. Créez-en un nouveau sur le serveur avec '
        . '« php bin/console app:setup-token ».',
    'link_creation_disabled' => 'L\'administrateur a désactivé la création de liens courts sur cette instance. '
        . 'Réessayez plus tard.',
    'mail_server_failed' => 'Le serveur de courriel n\'a pas accepté le message. Vérifiez son hôte, son port, le '
        . 'chiffrement et les identifiants du compte.',
    'mail_server_not_configured' => 'Aucun serveur de courriel n\'est activé sur cette instance. Enregistrez '
        . 'd\'abord ses réglages, puis relancez le test.',
    'mcp_disabled' => 'L\'administrateur a fermé cette instance aux assistants IA.',
    'mqtt_disabled' => 'L\'administrateur a désactivé les serveurs MQTT sur cette instance : retirez l\'option '
        . '« mqttUrl ».',
    'password_required_again' => 'Saisissez à nouveau le mot de passe : le serveur ou le compte a changé.',
    'safe_browsing_key_refused' => 'Google refuse cette clé. Vérifiez-la et assurez-vous que l\'API Safe Browsing est '
        . 'activée dans son projet.',
    'safe_browsing_key_required' => 'Saisissez la clé d\'API Google pour activer cette vérification.',
    'webhooks_disabled' => 'L\'administrateur a désactivé les webhooks sur cette instance : retirez l\'option '
        . '« webhookUrl ».',
    'website_address_missing' => 'L\'administrateur n\'a pas défini l\'adresse du site : ce lien court n\'a '
        . 'pas d\'adresse à dessiner.'
];
