<?php
/**
 * SMTP configuration from environment variables.
 * Configure these in Vercel Project Settings > Environment Variables.
 * Email is disabled by default until MAIL_ENABLED is explicitly set to "true".
 */
$mailEnabled = strtolower(getenv('MAIL_ENABLED') ?: 'false') === 'true';
if (!defined('MAIL_ENABLED')) define('MAIL_ENABLED', $mailEnabled);
if (!defined('MAIL_HOST')) define('MAIL_HOST', getenv('MAIL_HOST') ?: 'smtp.gmail.com');
if (!defined('MAIL_PORT')) define('MAIL_PORT', (int) (getenv('MAIL_PORT') ?: '587'));
if (!defined('MAIL_USERNAME')) define('MAIL_USERNAME', getenv('MAIL_USERNAME') ?: '');
if (!defined('MAIL_PASSWORD')) define('MAIL_PASSWORD', getenv('MAIL_PASSWORD') ?: '');
if (!defined('MAIL_FROM_ADDRESS')) define('MAIL_FROM_ADDRESS', getenv('MAIL_FROM_ADDRESS') ?: MAIL_USERNAME);
if (!defined('MAIL_FROM_NAME')) define('MAIL_FROM_NAME', SITE_NAME);
