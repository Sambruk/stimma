<?php
$key = openssl_pkey_get_private(stream_get_contents(STDIN));
$sub = $argv[1]; $extra = json_decode($argv[2] ?? '{}', true);
$b64 = fn($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
$h = $b64(json_encode(['alg'=>'ES256','typ'=>'JWT','kid'=>'STIMMA2']));
$p = $b64(json_encode(array_merge(['sub'=>$sub,'iat'=>time(),'exp'=>time()+300], $extra)));
openssl_sign("$h.$p", $der, $key, OPENSSL_ALGO_SHA256);
// DER -> r||s (64 byte)
$o = 3; $rl = ord($der[$o]); $r = substr($der, $o+1, $rl); $o += 1+$rl+1; $sl = ord($der[$o]); $s = substr($der, $o+1, $sl);
$fix = fn($x) => str_pad(ltrim($x, "\0"), 32, "\0", STR_PAD_LEFT);
echo "$h.$p." . $b64($fix($r) . $fix($s));
