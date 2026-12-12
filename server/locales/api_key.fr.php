<?php

return [
    'expired' => 'La clé API a expiré. Remplacez-la par « POST /v1/link/{identifier}/api-key/rotate » avant le '
        . '%deadline%, sans quoi le lien ne pourra plus être géré.',
    'expired_for_good' => 'La clé API a expiré il y a plus de 30 jours : le lien ne peut plus être géré.',
    'invalid' => 'La clé API fournie est invalide. Veuillez la vérifier et réessayer.',
    'missing' => 'La clé API est manquante. Veuillez la fournir dans l\'en-tête HTTP « Authorization ».',
    'none' => 'Le lien raccourci spécifié n\'a pas de clé API.'
];
