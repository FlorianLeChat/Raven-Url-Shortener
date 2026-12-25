<?php

return [
    'already_attached' => 'Ce lien court a déjà cette clé de gestion.',
    'expired' => 'Cette clé de gestion a expiré. '
        . 'Remplacez-la avec « POST /v1/link/{identifier}/api-key/rotate » avant le %deadline%, '
        . 'sans quoi ses liens ne pourront plus être gérés.',
    'expired_for_good' => 'Cette clé de gestion a expiré et ne peut plus être remplacée : ses liens ne peuvent plus '
        . 'être gérés.',
    'full' => 'Cette clé de gestion gère déjà %limit% liens courts, le maximum autorisé par cette instance.',
    'invalid' => 'Cette clé n\'est pas valide. Vérifiez-la et réessayez.',
    'missing' => 'La clé est manquante. Envoyez-la dans l\'en-tête HTTP « Authorization ».',
    'none' => 'Ce lien court n\'a pas de clé de gestion.',
    'not_shared' => 'Cette clé de gestion ne gère que ce lien court. Remplacez-la pour en obtenir une nouvelle.',
    'target_expired' => 'Cette clé de gestion a expiré. Remplacez-la avant d\'y rattacher un lien court.',
    'target_invalid' => 'Cette clé de gestion n\'est pas valide. Vérifiez-la et réessayez.'
];
