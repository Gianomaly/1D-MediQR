<?php
// Copy this file to config.php and enter your hosting database details.
// Never commit config.php or share its password or API keys.

return [
    'host' => 'sql303.infinityfree.com',
    'name' => 'if0_43481334_mediqr',
    'user' => 'if0_43481334',
    'pass' => 'YOUR_MYSQL_PASSWORD',

    // Brevo transactional email settings.
    // Add the real API key only to config.php on your hosting account.
    'brevo_sender_email' => 'mediqrhosp@gmail.com',
    'brevo_api_key' => 'ADD_YOUR_BREVO_API_KEY_IN_HOSTING_CONFIG_ONLY',

    // Replace this with a long random secret before using setup_admin.php.
    // Remove setup_admin.php from the server immediately after creating your first admin.
    'setup_key' => 'REPLACE_WITH_A_LONG_RANDOM_SECRET',
];
