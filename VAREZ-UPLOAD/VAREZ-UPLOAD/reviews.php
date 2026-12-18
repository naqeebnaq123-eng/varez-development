<?php
// Public list of reviews (no phone numbers or emails)
require __DIR__ . '/mail-config.php';
header('Content-Type: application/json');
header('Cache-Control: no-cache');
$out = [];
foreach (array_reverse(varez_read('reviews.json')) as $r) {
    $out[] = ['product'=>$r['product'], 'name'=>$r['name'], 'rating'=>(int)$r['rating'], 'message'=>$r['message'], 'date'=>substr($r['date'], 0, 10), 'verified'=>!empty($r['verified'])];
}
echo json_encode($out, JSON_UNESCAPED_UNICODE);
