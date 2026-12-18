<?php
// TikTok Pixel + Events API configuration.
// Hardcoded, same as WA_NOTIFY_PHONE/CALLMEBOT_APIKEY in mail-config.php. This file
// is blocked from public access by .htaccess, the same way mail-config.php is —
// never remove that block, since TIKTOK_ACCESS_TOKEN below is a secret.

define('TIKTOK_PIXEL_ID', 'DCF9NKRC77U3TBBAF1DG');

// Events API access token (System User / long-lived token from TikTok Events Manager > Settings).
// Leave this empty to turn off server-side Events API calls (not an error, just skipped).
define('TIKTOK_ACCESS_TOKEN', '3dc4beb1c19783eab43e8518eddcfeaecad248d0');

// Current stable Events API version.
define('TIKTOK_API_VERSION', 'v1.3');

// "Test Event Code" from Events Manager > Test Events, while verifying the
// integration. IMPORTANT: clear this back to '' before relying on real ad
// campaigns, otherwise every event routes to the Test Events tab instead of
// into live reporting/optimization data.
define('TIKTOK_TEST_EVENT_CODE', 'TEST58081');
