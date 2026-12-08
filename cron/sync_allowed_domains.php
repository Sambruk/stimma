<?php
/**
 * Synka vitlistade domäner från CRM:et (via vitlistan) – körs av Ofelia var 15:e minut.
 *
 *   php cron/sync_allowed_domains.php            synka
 *   php cron/sync_allowed_domains.php --force    tillåt att fler än VITLISTA_MAX_BORT_PER_SYNK
 *                                                CRM-domäner försvinner på en gång
 *
 * Ändringar loggas i logs-tabellen ("Vitlistan synkad: ..."). Vid fel lämnas listan orörd.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once __DIR__ . '/../include/config.php';
require_once __DIR__ . '/../include/database.php';
require_once __DIR__ . '/../include/functions.php';
require_once __DIR__ . '/../include/vitlista.php';

$force = in_array('--force', $argv, true);
$r = vitlistaSynkaCrm($force);
$tid = date('Y-m-d H:i:s');

if (!$r['ok']) {
    fwrite(STDERR, "[{$tid}] Vitlistan EJ synkad: {$r['fel']}\n");
    logActivity('system', "Vitlistan EJ synkad: {$r['fel']}", ['action' => 'domain_sync_failed']);
    exit(1);
}

if ($r['tillagda'] || $r['borttagna']) {
    $msg = 'Vitlistan synkad från CRM: +' . count($r['tillagda']) . ' / -' . count($r['borttagna'])
         . ($r['tillagda'] ? ' | tillagda: ' . implode(', ', $r['tillagda']) : '')
         . ($r['borttagna'] ? ' | borttagna: ' . implode(', ', $r['borttagna']) : '');
    logActivity('system', $msg, [
        'action' => 'domain_sync',
        'added' => $r['tillagda'],
        'removed' => $r['borttagna'],
    ]);
    echo "[{$tid}] {$msg}\n";
} else {
    echo "[{$tid}] Vitlistan oförändrad ({$r['crm']} CRM-domäner)\n";
}
