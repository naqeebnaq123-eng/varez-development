<?php
require __DIR__ . '/mail-config.php';
require __DIR__ . '/tiktok-events.php';
$d = varez_in();
// Prices are checked on the server so totals cannot be changed in the browser
$PRICES = ['oud-majeste'=>['Oud Majesté',3369],'celeste'=>['Céleste',3099],'rosee-elixir'=>['Rosée Élixir',2899],'rosee-eclat'=>['Rosée Éclat',2799],'ocean-bleu'=>['Océan Bleu',2699]];
$SHIPPING = 200;
$lines = []; $sub = 0; $count = 0; $ttContents = [];
foreach (($d['items'] ?? []) as $it) {
    $id = $it['id'] ?? ''; $q = (int)($it['qty'] ?? 0);
    if (!isset($PRICES[$id]) || $q < 1 || $q > 20) continue;
    [$n, $p] = $PRICES[$id];
    $sub += $p * $q; $count += $q;
    $lines[] = sprintf("%s x %d = Rs. %s", $n, $q, number_format($p * $q));
    $ttContents[] = ['content_id' => $id, 'content_name' => $n, 'price' => $p, 'quantity' => $q];
}
$name = clean($d['name'] ?? '', 80); $phone = clean($d['phone'] ?? '', 20);
$city = clean($d['city'] ?? '', 60); $addr = clean($d['address'] ?? '', 400);
if (!$lines || $name === '' || $phone === '' || $addr === '') { echo json_encode(['ok'=>false]); exit; }
$pay = in_array($d['payment'] ?? '', ['Cash on Delivery','JazzCash','Meezan Bank Transfer']) ? $d['payment'] : 'Cash on Delivery';
$total = $sub + $SHIPPING;
$id = preg_replace('/[^A-Z0-9]/', '', strtoupper($d['id'] ?? '')) ?: ('VZ' . time());
$email = clean($d['email'] ?? '', 120);
$itemIds = [];
foreach (($d['items'] ?? []) as $it) { if (isset($PRICES[$it['id'] ?? ''])) $itemIds[] = $it['id']; }
varez_update('orders.json', function ($all) use ($id, $name, $phone, $email, $city, $addr, $itemIds, $lines, $total, $pay, $d) {
    $all[] = ['id'=>$id, 'date'=>date('c'), 'name'=>$name, 'phone'=>$phone, 'phoneKey'=>varez_phone($phone), 'email'=>$email,
              'city'=>$city, 'address'=>$addr, 'items'=>array_values(array_unique($itemIds)), 'lines'=>$lines, 'total'=>$total,
              'payment'=>$pay, 'transaction'=>clean($d['transaction'] ?? '', 60), 'note'=>clean($d['note'] ?? '', 300)];
    return $all;
});
// The order now exists: fire the TikTok Events API conversion event(s) with the
// same event_id the browser pixel used for this order, for deduplication. This
// never blocks or fails the order — varez_tiktok_send() catches its own errors.
// CompletePayment is fired alongside PlaceAnOrder for every order, COD included:
// TikTok's own guidance for COD/cash businesses is to treat "order placed" as the
// Purchase signal, since there is no separate payment-gateway step to wait for
// (true for COD, and equally true for JazzCash/Meezan here, which are a
// self-reported transaction ID with no verification step in this codebase).
$ttIdentity = ['email' => $email, 'phone' => $phone, 'ttclid' => clean($d['ttclid'] ?? '', 100)];
varez_tiktok_send('PlaceAnOrder', 'order_' . $id, $ttContents, $total, 'PKR', $ttIdentity);
varez_tiktok_send('CompletePayment', 'complete_' . $id, $ttContents, $total, 'PKR', $ttIdentity);
if ($pay !== 'Cash on Delivery' && clean($d['transaction'] ?? '', 60) !== '') {
    varez_tiktok_send('AddPaymentInfo', 'pay_' . $id, $ttContents, $total, 'PKR', $ttIdentity);
}
$body = "New order $id\n" . date('d M Y, h:i A') . "\n\n"
      . implode("\n", $lines) . "\n\n"
      . "Subtotal: Rs. " . number_format($sub) . "\nDelivery: Rs. " . number_format($SHIPPING) . "\nTOTAL: Rs. " . number_format($total) . "\n"
      . ($count >= 2 ? "SECRET GIFT: Include in package\n" : "")
      . "\nPayment: $pay" . ($pay !== 'Cash on Delivery' ? " | Transaction ID: " . clean($d['transaction'] ?? '', 60) : '') . "\n\n"
      . "Name: $name\nPhone: $phone\nEmail: " . ($email ?: '-') . "\nCity: $city\nAddress: $addr\n"
      . "Note: " . (clean($d['note'] ?? '', 300) ?: '-') . "\n";
$wa = "*New VAREZ Order $id*\n\n"
    . "Customer: $name\nPhone: $phone\n\n"
    . implode("\n", $lines) . "\n\n"
    . "Subtotal: Rs. " . number_format($sub) . "\nDelivery: Rs. " . number_format($SHIPPING) . "\n*Total: Rs. " . number_format($total) . "*\n"
    . "Payment: $pay" . ($pay !== 'Cash on Delivery' ? " (Txn: " . clean($d['transaction'] ?? '', 60) . ")" : '') . "\n"
    . ($count >= 2 ? "Secret gift: include in package\n" : "")
    . "\nCity: $city\nAddress: $addr";
$waOk = varez_whatsapp($wa);
$mailOk = varez_send(VAREZ_TO, "New Order $id | Rs. " . number_format($total) . " | $name", $body, $email);
$ok = $mailOk || $waOk;
if ($mailOk && filter_var($email, FILTER_VALIDATE_EMAIL)) {
    varez_send($email, "Your VAREZ order $id", "Dear $name,\n\nThank you for your order. We will call you on $phone to confirm.\n\n" . implode("\n", $lines) . "\n\nSubtotal: Rs. " . number_format($sub) . "\nDelivery: Rs. " . number_format($SHIPPING) . "\nTotal: Rs. " . number_format($total) . "\nPayment: $pay\n" . ($count >= 2 ? "\nA secret gift is included with your order.\n" : "") . "\nVAREZ\nFeel the Fragrance");
}
echo json_encode(['ok' => $ok, 'id' => $id, 'whatsapp' => $waOk]);
