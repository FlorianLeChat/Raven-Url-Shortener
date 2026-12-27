<?php

return [
    'disabled' => 'Ce lien court a été désactivé par son propriétaire ou par un administrateur.',
    'disabled_by_admin' => 'Un administrateur a désactivé ce lien court. '
        . 'Seul un administrateur peut le réactiver ou le supprimer.',
    'expired' => 'Ce lien court a expiré.',
    'frozen' => 'Ce lien court a été signalé. Vous pourrez le modifier ou le supprimer quand un administrateur aura '
        . 'examiné le signalement.',
    'max_visits_reached' => 'Ce lien court a atteint sa limite de visites.',
    'password.invalid' => 'Mot de passe incorrect pour ce lien court. Vérifiez-le et réessayez.',
    'password.missing' => 'Ce lien court est protégé par un mot de passe. Envoyez-le dans l\'en-tête HTTP '
        . '« Authorization ».',
    'password.too_many_attempts' => 'Trop de mots de passe incorrects pour ce lien court. Réessayez plus tard.',
    'password.too_many_checks' => 'Trop de mots de passe envoyés en peu de temps. Réessayez dans une minute.',
    'password.unexpected' => 'Ce lien court n\'a pas de mot de passe. Retirez l\'en-tête HTTP « Authorization ».',
    'preview_refused' => 'Ce lien court a un mot de passe ou une limite de visites : ouvrez-le pour voir où il mène.',
    'reported' => 'Ce lien court a été signalé et attend l\'examen d\'un administrateur. Il reste inaccessible '
        . 'jusque-là.',
    'self_referencing_url' => 'Cette URL ramène au raccourcisseur. Un lien court ne peut pas pointer vers le '
        . 'raccourcisseur ni vers l\'un de ses propres liens.',
    'threat_check_unavailable' => 'La sécurité de cette URL ne peut pas être vérifiée pour le moment. Réessayez plus '
        . 'tard.',
    'too_many_client_links_to_site' => 'Votre réseau a déjà créé %max% liens courts vers ce site ces dernières 24 '
        . 'heures. Réessayez plus tard ou demandez à un administrateur une clé d\'accès qui lève cette limite.',
    'too_many_destination_checks' => 'Votre réseau a envoyé trop de webhooks ou de serveurs MQTT à vérifier '
        . 'aujourd\'hui. Réessayez plus tard.',
    'too_many_email_checks' => 'Votre réseau a envoyé trop d\'adresses électroniques à vérifier aujourd\'hui. '
        . 'Réessayez plus tard.',
    'too_many_links' => 'Votre réseau a déjà créé ou modifié des liens courts %max% fois ces '
        . 'dernières 24 heures. Réessayez plus tard ou demandez à un administrateur une clé '
        . 'd\'accès qui lève cette limite.',
    'too_many_links_to_site' => 'Ce site a déjà reçu %max% nouveaux liens courts ces dernières 24 heures. '
        . 'Réessayez plus tard ou demandez à un administrateur une clé d\'accès qui lève cette limite.',
    'too_many_threat_checks' => 'Votre réseau a envoyé trop d\'adresses à vérifier aujourd\'hui. Réessayez plus tard.',
    'too_many_url_checks' => 'Votre réseau a envoyé trop d\'adresses à vérifier aujourd\'hui. Réessayez plus tard.',
    'unknown_field' => 'Ce champ ne peut pas être modifié seul. Utilisez l\'un de ceux-ci : url, slug, password, '
        . 'expiresAt, maxVisits, reminderEmail.',
    'unreachable_url' => 'Cette URL est injoignable ou répond par une erreur. Vérifiez-la ou demandez à un '
        . 'administrateur une clé d\'accès qui lève cette vérification.',
    'unsafe_url.MALWARE' => 'Cette URL est peut-être dangereuse : Google Safe Browsing la soupçonne de diffuser un '
        . 'logiciel malveillant.',
    'unsafe_url.POTENTIALLY_HARMFUL_APPLICATION' => 'Cette URL est peut-être dangereuse : Google Safe Browsing la '
        . 'soupçonne de diffuser une application potentiellement dangereuse.',
    'unsafe_url.SOCIAL_ENGINEERING' => 'Cette URL est peut-être dangereuse : Google Safe Browsing la soupçonne '
        . 'd\'hameçonnage.',
    'unsafe_url.UNWANTED_SOFTWARE' => 'Cette URL est peut-être dangereuse : Google Safe Browsing la soupçonne de '
        . 'diffuser un logiciel indésirable.'
];
