<?php

return [
    'expired' => 'Cette clé de gestion a expiré. '
        . 'Remplacez-la avec « POST /v1/link/{identifier}/api-key/rotate » avant le %deadline%, '
        . 'sans quoi le lien ne pourra plus être géré.',
    'expired_for_good' => 'Cette clé de gestion a expiré il y a plus de 30 jours : le lien ne peut plus être géré.',
    'invalid' => 'Cette clé n\'est pas valide. Vérifiez-la et réessayez.',
    'missing' => 'La clé est manquante. Envoyez-la dans l\'en-tête HTTP « Authorization ».',
    'none' => 'Ce lien court n\'a pas de clé de gestion.'
];
