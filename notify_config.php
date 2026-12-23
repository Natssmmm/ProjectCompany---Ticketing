<?php
// notify_config.php  -- DO NOT commit to GitHub (add it to .gitignore)
// Fill in the values from Meta (WhatsApp Cloud API) and the Viber Admin Panel.

// --- WhatsApp Cloud API (developers.facebook.com) ---
define('WA_ENABLED',    false);                 // set to true once you have a token
define('WA_PHONE_ID',   'YOUR_PHONE_NUMBER_ID');
define('WA_TOKEN',      'YOUR_PERMANENT_ACCESS_TOKEN');
define('WA_API_VERSION','v21.0');
// If you have an approved template (needed for alerts you send first),
// put its name here. It must have only one body variable: {{1}}
define('WA_TEMPLATE',   '');                    // hal. 'it_asset_alert'
define('WA_TEMPLATE_LANG', 'en');

// --- Viber Bot (partners.viber.com) ---
define('VIBER_ENABLED', false);                 // set to true once you have a token
define('VIBER_TOKEN',   'YOUR_VIBER_AUTH_TOKEN');
define('VIBER_SENDER',  'IT Asset Alerts');     // name of the bot shown to users

// Public HTTPS URL of the webhook (ngrok while developing)
define('VIBER_WEBHOOK_URL', 'https://xxxx.ngrok-free.app/viber_webhook.php');
