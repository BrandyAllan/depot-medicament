<?php

define('APP_NAME', 'Dépôt Santé');
define('DB_PATH', __DIR__ . '/../database/depot.sqlite');
define('APP_ENV', getenv('APP_ENV') ?: 'production');

define(
    'APP_BASE_URL',
    rtrim(getenv('APP_BASE_URL') ?: 'http://localhost:8000', '/')
);

define(
    'PASSWORD_RESET_MAIL_MODE',
    getenv('PASSWORD_RESET_MAIL_MODE') ?: 'simulated'
);

define(
    'PASSWORD_RESET_MAIL_FROM',
    getenv('PASSWORD_RESET_MAIL_FROM') ?: 'noreply@depot-sante.local'
);

define(
    'EMAIL_VERIFICATION_MAIL_MODE',
    getenv('EMAIL_VERIFICATION_MAIL_MODE') ?: 'simulated'
);