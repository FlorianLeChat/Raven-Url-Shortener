<?php

return [
    'internal_server_error' => 'Le serveur n\'a pas pu traiter votre requête. Réessayez plus tard.',
    'invalid_api_key' => 'Accès refusé : l\'en-tête HTTP « X-RVN-Api-Key » est absent ou ne contient aucune clé '
        . 'valide.',
    'invalid_origin' => 'Accès refusé : les requêtes venant de cette origine ne sont pas autorisées.',
    'not_found' => 'La ressource demandée est introuvable.',
    'too_many_requests' => 'Trop de requêtes depuis votre adresse IP. Les en-têtes de la réponse indiquent quand '
        . 'réessayer.',
    'unexpected_authorization' => 'Cette route ne lit pas l\'en-tête HTTP « Authorization ». Retirez-le.',
    'unsupported_media_type' => 'Envoyez le corps de la requête avec l\'en-tête HTTP '
        . '« Content-Type: application/json ».'
];
