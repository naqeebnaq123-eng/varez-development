<?php
// Server-side mirror for top-of-funnel TikTok events fired by the browser pixel
// (ViewContent, AddToCart, InitiateCheckout). Order-level events (PlaceAnOrder,
// AddPaymentInfo) are sent only from order.php, which is the one place that can
// confirm an order was actually created — this endpoint never creates or touches
// an order, so it can't be used to fabricate a fake conversion.
require __DIR__ . '/mail-config.php';
require __DIR__ . '/tiktok-events.php';

$d = varez_in();

$ALLOWED = ['ViewContent', 'AddToCart', 'InitiateCheckout'];
$event = in_array($d['event'] ?? '', $ALLOWED, true) ? $d['event'] : null;
$eventId = clean($d['event_id'] ?? '', 80);
if (!$event || $eventId === '') { echo json_encode(['ok' => false]); exit; }

// Prices and names are looked up server-side, same as order.php, so the amounts
// reported to TikTok can't be altered from the browser.
$PRICES = ['oud-majeste' => ['Oud Majesté', 3369], 'celeste' => ['Céleste', 3099], 'rosee-elixir' => ['Rosée Élixir', 2899], 'rosee-eclat' => ['Rosée Éclat', 2799], 'ocean-bleu' => ['Océan Bleu', 2699]];

$contents = [];
$value = 0;
foreach (($d['contents'] ?? []) as $c) {
    $id = $c['id'] ?? '';
    if (!isset($PRICES[$id])) continue;
    $q = max(1, min(20, (int)($c['quantity'] ?? 1)));
    [$name, $price] = $PRICES[$id];
    $contents[] = ['content_id' => $id, 'content_name' => $name, 'price' => $price, 'quantity' => $q];
    $value += $price * $q;
}
if (!$contents) { echo json_encode(['ok' => false]); exit; }

$identity = ['ttclid' => clean($d['ttclid'] ?? '', 100)];
$ok = varez_tiktok_send($event, $eventId, $contents, $value, 'PKR', $identity, clean($d['page'] ?? '', 200));
echo json_encode(['ok' => $ok]);
