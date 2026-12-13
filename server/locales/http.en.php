<?php

return [
    'internal_server_error' => 'The server failed to handle your request. Try again later.',
    'invalid_api_key' => 'Access denied: the "X-RVN-Api-Key" HTTP header is missing or holds no valid key.',
    'invalid_origin' => 'Access denied: requests from this origin are not allowed.',
    'not_found' => 'The requested resource was not found.',
    'too_many_requests' => 'Too many requests from your IP address. The response headers say when to try again.',
    'unexpected_authorization' => 'This endpoint does not read the "Authorization" HTTP header. Remove it.',
    'unsupported_media_type' => 'Send the request body with the "Content-Type: application/json" HTTP header.'
];
