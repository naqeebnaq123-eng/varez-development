<?php
// Where orders and feedback are delivered
define('VAREZ_TO', 'info@varez.online');
// Sender address. Must be a mailbox on your domain (create it in Hostinger > Emails)
define('VAREZ_FROM', 'info@varez.online');

// ===== AUTOMATIC WHATSAPP ORDER ALERTS (free, via CallMeBot) =====
// 1. Get your free API key: https://www.callmebot.com/blog/free-api-whatsapp-messages/
// 2. Paste the key below. Leave it empty to turn WhatsApp alerts off.
define('WA_NOTIFY_PHONE', '923334324976');   // number that receives order alerts
define('CALLMEBOT_APIKEY', '');              // e.g. '1234567'

function varez_whatsapp($text) {
    if (CALLMEBOT_APIKEY === '') return false;
    $url = 'https://api.callmebot.com/whatsapp.php?phone=' . WA_NOTIFY_PHONE
         . '&text=' . rawurlencode($text) . '&apikey=' . rawurlencode(CALLMEBOT_APIKEY);
    if (function_exists('curl_init')) {
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8]);
        $r = curl_exec($c); $code = curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c);
        return $r !== false && $code < 400;
    }
    return @file_get_contents($url) !== false;
}

function varez_send($to, $subject, $body, $replyTo = '') {
    $headers  = "From: VAREZ <" . VAREZ_FROM . ">\r\n";
    if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $headers .= "Reply-To: $replyTo\r\n";
    $headers .= "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n";
    $subject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    return @mail($to, $subject, $body, $headers, '-f' . VAREZ_FROM);
}
function varez_in() {
    header('Content-Type: application/json');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['ok'=>false]); exit; }
    $d = json_decode(file_get_contents('php://input'), true);
    if (!is_array($d) || !empty($d['website'])) { echo json_encode(['ok'=>false]); exit; }
    return $d;
}
function clean($s, $max = 500) {
    $s = trim(str_replace(["\r", "\0"], '', (string)$s));
    return mb_substr($s, 0, $max);
}

// ===== Order and review storage (saved in /data, which is blocked from public access) =====
define('VAREZ_DATA', __DIR__ . '/data');
$VAREZ_PRODUCTS = ['oud-majeste'=>'Oud Majesté','celeste'=>'Céleste','rosee-elixir'=>'Rosée Élixir','rosee-eclat'=>'Rosée Éclat','ocean-bleu'=>'Océan Bleu'];

function varez_file($name) {
    if (!is_dir(VAREZ_DATA)) { @mkdir(VAREZ_DATA, 0755, true); }
    $ht = VAREZ_DATA . '/.htaccess';
    if (!file_exists($ht)) { @file_put_contents($ht, "Require all denied\nDeny from all\n"); }
    return VAREZ_DATA . '/' . $name;
}
function varez_read($name) {
    $f = varez_file($name);
    if (!file_exists($f)) return [];
    $d = json_decode((string)@file_get_contents($f), true);
    return is_array($d) ? $d : [];
}
// read, change and save a data file safely (one writer at a time)
function varez_update($name, callable $fn) {
    $f = varez_file($name);
    $h = @fopen($f, 'c+'); if (!$h) return false;
    flock($h, LOCK_EX);
    $raw = stream_get_contents($h);
    $data = json_decode($raw ?: '[]', true); if (!is_array($data)) $data = [];
    $data = $fn($data);
    ftruncate($h, 0); rewind($h);
    fwrite($h, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    fflush($h); flock($h, LOCK_UN); fclose($h);
    return true;
}
// 0333-4324976, +92 333 4324976 and 923334324976 all become 3334324976
function varez_phone($p) {
    $d = preg_replace('/\D/', '', (string)$p);
    return strlen($d) >= 10 ? substr($d, -10) : '';
}
// all perfumes bought with this phone number
function varez_purchases($phone) {
    $key = varez_phone($phone); if ($key === '') return [];
    $ids = []; $name = '';
    foreach (varez_read('orders.json') as $o) {
        if (($o['phoneKey'] ?? '') !== $key) continue;
        foreach ($o['items'] as $id) $ids[$id] = true;
        $name = $o['name'];
    }
    return ['ids' => array_keys($ids), 'name' => $name];
}
