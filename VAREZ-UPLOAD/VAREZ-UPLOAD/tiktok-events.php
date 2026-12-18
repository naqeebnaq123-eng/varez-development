<?php
// Reusable TikTok Events API (server-side) service.
// Used by order.php (authoritative conversion events) and tiktok-track.php
// (top-of-funnel events mirrored from the browser pixel).
//
// Never throws: any failure here is logged and swallowed so it can never
// interrupt order processing or any other request.
require_once __DIR__ . '/tiktok-config.php';

// sha256 of a trimmed, lowercased value, as TikTok's Events API requires for PII fields.
function varez_tt_hash($v) {
    $v = trim(mb_strtolower((string)$v));
    return $v === '' ? null : hash('sha256', $v);
}

// Best-effort normalisation of a Pakistani number to E.164 (+92XXXXXXXXXX).
// Returns null rather than guessing when the input isn't a recognisable PK number,
// since a wrong guess would hurt match quality more than sending nothing.
function varez_tt_phone_e164($raw) {
    $d = preg_replace('/\D/', '', (string)$raw);
    if ($d === '') return null;
    if (strlen($d) === 11 && $d[0] === '0') return '+92' . substr($d, 1);
    if (strlen($d) === 12 && substr($d, 0, 2) === '92') return '+' . $d;
    if (strlen($d) === 10) return '+92' . $d;
    return null;
}

// IP, user agent, the TikTok-managed browser id (the _ttp cookie the pixel sets
// itself) and the ad-click id. ttclid is normally forwarded by the caller (it's a
// short-lived URL param the frontend has to capture at click time), but we also
// check the cookie/query string here in case a request reaches this file directly.
function varez_tt_context($ttclid = '') {
    return [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
        'ua' => $_SERVER['HTTP_USER_AGENT'] ?? null,
        'ttp' => $_COOKIE['_ttp'] ?? null,
        'ttclid' => $ttclid ?: ($_COOKIE['ttclid'] ?? $_GET['ttclid'] ?? null),
    ];
}

function varez_tt_log_error($eventName, $detail) {
    // Deliberately no customer data (name/phone/email/address) in this line.
    @error_log('[TikTok Events API] ' . $eventName . ': ' . $detail);
}

/**
 * Send one server-side event. Returns true/false; never throws.
 *
 * @param string $eventName   Standard TikTok event code, e.g. 'PlaceAnOrder'.
 * @param string $eventId     Same event_id used (or that will be used) on the browser pixel call, for dedup.
 * @param array  $contents    [['content_id'=>..,'content_name'=>..,'content_type'=>'product','price'=>..,'quantity'=>..], ...]
 * @param float  $value       Order/cart total.
 * @param string $currency    e.g. 'PKR'.
 * @param array  $identity    Optional ['email'=>plain, 'phone'=>plain, 'ttclid'=>from the page URL] — only pass when lawfully collected/consented.
 * @param string $sourceUrl   Page URL the event relates to (checkout / product page).
 */
function varez_tiktok_send($eventName, $eventId, array $contents, $value, $currency, array $identity = [], $sourceUrl = '') {
    try {
        if (TIKTOK_ACCESS_TOKEN === '') return false; // not configured yet — silent no-op, not an error

        $ctx = varez_tt_context($identity['ttclid'] ?? '');
        $user = [];
        if (!empty($identity['email'])) { $h = varez_tt_hash($identity['email']); if ($h) $user['email'] = $h; }
        if (!empty($identity['phone'])) {
            $e164 = varez_tt_phone_e164($identity['phone']);
            if ($e164) {
                $h = varez_tt_hash($e164);
                if ($h) { $user['phone'] = $h; $user['external_id'] = $h; } // stable per-customer id, same hash as phone
            }
        }
        if ($ctx['ip']) $user['ip'] = $ctx['ip'];
        if ($ctx['ua']) $user['user_agent'] = $ctx['ua'];
        if ($ctx['ttp']) $user['ttp'] = $ctx['ttp'];
        if ($ctx['ttclid']) $user['ttclid'] = $ctx['ttclid'];

        $data = [[
            'event' => $eventName,
            'event_id' => (string)$eventId,
            'event_time' => time(),
            'user' => $user,
            'properties' => [
                'contents' => array_map(function ($c) {
                    return [
                        'content_id' => (string)($c['content_id'] ?? ''),
                        'content_name' => (string)($c['content_name'] ?? ''),
                        'content_type' => 'product',
                        'price' => (float)($c['price'] ?? 0),
                        'quantity' => (int)($c['quantity'] ?? 1),
                    ];
                }, $contents),
                'value' => (float)$value,
                'currency' => (string)$currency,
            ],
            'page' => $sourceUrl ? ['url' => $sourceUrl] : new stdClass(),
        ]];

        $payload = [
            'event_source' => 'web',
            'event_source_id' => TIKTOK_PIXEL_ID,
            'data' => $data,
        ];
        if (TIKTOK_TEST_EVENT_CODE !== '') $payload['test_event_code'] = TIKTOK_TEST_EVENT_CODE;

        $url = 'https://business-api.tiktok.com/open_api/' . TIKTOK_API_VERSION . '/event/track/';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Access-Token: ' . TIKTOK_ACCESS_TOKEN,
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ]);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($resp === false || $code >= 400) {
            varez_tt_log_error($eventName, $err ?: ('HTTP ' . $code));
            return false;
        }
        return true;
    } catch (\Throwable $e) {
        varez_tt_log_error($eventName, $e->getMessage());
        return false;
    }
}
