<?php

return [
    'disabled' => 'Ce lien court a été désactivé par son propriétaire ou par un administrateur.',
    'disabled_after_review' => 'Un administrateur a désactivé ce lien court après l\'examen d\'un signalement. '
        . 'Seul un administrateur peut le réactiver ou le supprimer.',
    'expired' => 'Ce lien court a expiré.',
    'max_visits_reached' => 'Ce lien court a atteint sa limite de visites.',
    'password.invalid' => 'Mot de passe incorrect pour ce lien court. Vérifiez-le et réessayez.',
    'password.missing' => 'Ce lien court est protégé par un mot de passe. Envoyez-le dans l\'en-tête HTTP '
        . '« Authorization ».',
    'password.too_many_attempts' => 'Trop de mots de passe incorrects pour ce lien court. Réessayez plus tard.',
    'password.unexpected' => 'Ce lien court n\'a pas de mot de passe. Retirez l\'en-tête HTTP « Authorization ».',
    'reported' => 'Ce lien court a été signalé et attend l\'examen d\'un administrateur. Il reste inaccessible '
        . 'jusque-là.',
    'self_referencing_url' => 'Cette URL ramène au raccourcisseur. Un lien court ne peut pas pointer vers le '
        . 'raccourcisseur ni vers l\'un de ses propres liens.',
    'unknown_field' => 'Ce champ ne peut pas être modifié seul. Utilisez l\'un de ceux-ci : url, slug, password, '
        . 'expiresAt, maxVisits, reminderEmail.',
    'unreachable_url' => 'Cette URL est injoignable.'
];
