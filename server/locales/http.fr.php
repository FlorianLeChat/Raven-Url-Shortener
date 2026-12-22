<?php

return [
    'internal_server_error' => 'Le serveur n\'a pas pu traiter votre requête. Réessayez plus tard.',
    'invalid_api_key' => 'Accès refusé : l\'en-tête HTTP « X-RVN-Api-Key » est absent ou ne contient aucune clé '
        . 'valide.',
    'invalid_origin' => 'Accès refusé : les requêtes venant de cette origine ne sont pas autorisées.',
    'not_found' => 'La ressource demandée est introuvable.',
    'too_many_requests_minutes' => 'Trop de requêtes depuis votre réseau. Réessayez dans %count% minutes.',
    'too_many_requests_seconds' => '{1} Trop de requêtes depuis votre réseau. Réessayez dans 1 seconde.'
        . '|]1,Inf[ Trop de requêtes depuis votre réseau. Réessayez dans %count% secondes.',
    'unexpected_authorization' => 'Cette route ne lit pas l\'en-tête HTTP « Authorization ». Retirez-le.',
    'unsupported_media_type' => 'Envoyez le corps de la requête avec l\'en-tête HTTP '
        . '« Content-Type: application/json ».'
];
