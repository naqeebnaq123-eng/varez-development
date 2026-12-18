<?php
require __DIR__ . '/mail-config.php';
$d = varez_in();
$name   = clean($d['name'] ?? '', 80);
$email  = clean($d['email'] ?? '', 120);
$phone  = clean($d['phone'] ?? '', 20);
$msg    = clean($d['message'] ?? '', 1500);
$rating = (int)($d['rating'] ?? 0);
$pick   = clean($d['perfume'] ?? 'general', 40);

if ($name === '' || $msg === '' || $rating < 1 || $rating > 5) { echo json_encode(['ok'=>false, 'error'=>'missing']); exit; }
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $email = '';

// simple spam guard: max 5 reviews per hour from one connection
$ip = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
$recent = array_filter(varez_read('reviews.json'), fn($r) => ($r['ip'] ?? '') === $ip && strtotime($r['date']) > time() - 3600);
if (count($recent) >= 5) { echo json_encode(['ok'=>false, 'error'=>'too_many']); exit; }

// phone is optional; if it matches an order the review shows "Verified buyer"
$bought = $phone !== '' ? varez_purchases($phone) : [];
$verified = !empty($bought['ids']);

$general = false;
if ($pick === 'general' || !isset($VAREZ_PRODUCTS[$pick])) {
    $general = true;
    $keys = array_keys($VAREZ_PRODUCTS);
    $pick = $keys[array_rand($keys)];          // general feedback goes to a random perfume
}

// public name: first name + last initial
$parts = preg_split('/\s+/', $name);
$shown = $parts[0] . (count($parts) > 1 ? ' ' . mb_strtoupper(mb_substr(end($parts), 0, 1)) . '.' : '');
$key = varez_phone($phone);

varez_update('reviews.json', function ($all) use ($pick, $shown, $rating, $msg, $key, $general, $verified, $ip) {
    // one review per customer per perfume: a new one replaces the old one
    if (!$general && $key !== '') $all = array_values(array_filter($all, fn($r) => !($r['phoneKey'] === $key && $r['product'] === $pick && empty($r['general']))));
    $all[] = ['id'=>bin2hex(random_bytes(6)), 'product'=>$pick, 'name'=>$shown, 'rating'=>$rating, 'message'=>$msg,
              'date'=>date('c'), 'phoneKey'=>$key, 'general'=>$general, 'verified'=>$verified, 'ip'=>$ip];
    return $all;
});

$body = "New feedback from the VAREZ website\n\n"
      . "Name: $name\nPhone: " . ($phone ?: '-') . ($verified ? " (has ordered)" : "") . "\nEmail: " . ($email ?: '-') . "\n"
      . "Perfume: " . $VAREZ_PRODUCTS[$pick] . ($general ? " (general feedback, shown on this perfume)" : "") . "\n"
      . "Rating: " . str_repeat('★', $rating) . " ($rating/5)\n\nMessage:\n$msg\n";
varez_send(VAREZ_TO, "VAREZ Feedback from $name", $body, $email);
echo json_encode(['ok' => true, 'product' => $pick]);
