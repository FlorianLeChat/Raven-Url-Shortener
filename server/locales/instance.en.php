<?php

return [
    'already_initialized' => 'This instance is already set up: an administrator key is active.',
    'expiration_disabled' => 'The administrator has turned off the expiration of the short links on this instance: '
        . 'leave the "expiresAt" field out or empty.',
    'expiration_too_far' => 'The expiration date must fall within the next %days% days.',
    'invalid_setup_token' => 'The setup token is wrong or expired. Ask the server for a new one with "php bin/console '
        . 'app:setup-token".',
    'link_creation_disabled' => 'The administrator has turned off the creation of short links on this instance. '
        . 'Try again later.',
    'mail_server_failed' => 'The mail server did not accept the email. Check its host, its port, the encryption and '
        . 'the account credentials.',
    'mail_server_not_configured' => 'No mail server is turned on for this instance. Save the mail server settings '
        . 'first, then send the test again.',
    'mcp_disabled' => 'The administrator has closed this instance to AI assistants.',
    'mqtt_disabled' => 'The administrator has turned off the MQTT brokers on this instance: remove the "mqttUrl" '
        . 'option.',
    'password_required_again' => 'Type the password again: the server or the account changed.',
    'safe_browsing_key_refused' => 'Google refuses this key. Check it, and that the Safe Browsing API is turned on in '
        . 'its project.',
    'safe_browsing_key_required' => 'Enter the Google API key to turn this check on.',
    'webhooks_disabled' => 'The administrator has turned off the webhooks on this instance: remove the "webhookUrl" '
        . 'option.',
    'website_address_missing' => 'The administrator has not set the address of the website, so this short link has no '
        . 'address to draw.'
];
