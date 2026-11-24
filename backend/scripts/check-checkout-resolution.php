<?php
require __DIR__.'/../app/Services/CheckoutResolution.php';
use App\Services\CheckoutResolution as R;
function verify(bool $ok, string $name): void {
    if (!$ok) throw new RuntimeException($name);
    echo "PASS: $name\n";
}
$a = 'f0cc6a44-1273-4ae3-8caa-d92ac815b20a';
$b = '1a2b3c4d-1234-4567-89ab-123456789abc';
verify(R::validEpoch($a), 'valid generation');
verify(R::matchesEpoch($a, $a), 'same generation');
verify(!R::matchesEpoch($a, $b), 'rotated generation');
foreach ([null, '', [], 42, strtoupper($a), $a."\n", 'f0cc6a44-1273-1ae3-8caa-d92ac815b20a', 'f0cc6a44-1273-4ae3-7caa-d92ac815b20a'] as $i => $bad) {
    verify(!R::validEpoch($bad) && !R::matchesEpoch($bad, $bad), 'reject malformed generation '.$i);
}
$m = R::marker(10, 20, strtoupper($a));
verify($m === ['request_key'=>$a,'store_id'=>10,'user_id'=>20,'outcome'=>'abandoned'], 'canonical scoped marker');
verify(R::isAbandoned($m), 'marker recognized');
verify(!R::isAbandoned(['payment_status'=>'paid']), 'paid receipt is not abandoned');
verify(!R::isAbandoned([]), 'missing outcome is not abandoned');
verify(strlen(R::hash()) === 64 && ctype_xdigit(R::hash()), 'stable marker hash shape');
