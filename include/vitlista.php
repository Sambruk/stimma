<?php
/**
 * Vitlistade domäner – två källor, en fil (2026-11-24).
 *
 *   allowed_domains_crm.txt     Medlemsdomäner från CRM:et via vitlistan (/api/domains).
 *                               Skrivs ENBART av cron/sync_allowed_domains.php. Läggs till och
 *                               tas bort automatiskt när medlemsstatus ändras i CRM:et.
 *   allowed_domains_manual.txt  Domäner som lagts till för hand i Admin → Domäner
 *                               (skoldomäner, bolag, partner …). Tas bara bort för hand.
 *   allowed_domains.txt         Sammanslagningen. Det är den som isDomainAllowed() läser –
 *                               och Årshjulet, som har filen bind-monterad (read-only).
 *
 * VIKTIGT: allowed_domains.txt måste skrivas om PÅ PLATS (samma inode). Årshjulets
 * bind-montering av en enskild fil följer inoden – byts filen ut via rename() ser
 * Årshjulet den gamla versionen tills containern startas om.
 */

if (!defined('VITLISTA_DIR')) define('VITLISTA_DIR', dirname(__DIR__)); // testerna pekar om katalogen
define('VITLISTA_ALL', VITLISTA_DIR . '/allowed_domains.txt');
define('VITLISTA_CRM', VITLISTA_DIR . '/allowed_domains_crm.txt');
define('VITLISTA_MANUAL', VITLISTA_DIR . '/allowed_domains_manual.txt');
define('VITLISTA_URL', getenv('VITLISTAN_URL') ?: 'http://172.17.0.1:13099');

// Skydd mot att en trasig CRM-hämtning stänger ute alla:
define('VITLISTA_MIN_CRM', 100);          // färre CRM-domäner än så = fel, inte verklighet
define('VITLISTA_MAX_BORT_PER_SYNK', 10); // fler bortfall på en gång kräver --force

/** Läs en domänfil: en domän per rad, # = kommentar. */
function vitlistaLas(string $fil): array {
    if (!is_file($fil)) return [];
    $ut = [];
    foreach (file($fil, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $rad) {
        $rad = strtolower(trim($rad));
        if ($rad === '' || $rad[0] === '#') continue;
        $ut[$rad] = true;
    }
    $ut = array_keys($ut);
    sort($ut);
    return $ut;
}

/** Giltigt domännamn (samma regel som formuläret i Admin → Domäner). */
function vitlistaGiltigDoman(string $d): bool {
    return (bool)preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $d);
}

/**
 * Skriv en domänfil på plats (behåller inoden). Skriver bara om innehållet ändrats,
 * så att Årshjulet inte läser om filen i onödan. Returnerar false vid skrivfel.
 */
function vitlistaSkriv(string $fil, array $domaner, string $rubrik): bool {
    $domaner = array_values(array_unique(array_filter(array_map('strtolower', $domaner))));
    sort($domaner);
    if (is_file($fil) && vitlistaLas($fil) === $domaner) return true;

    $innehall = "# {$rubrik}\n# En domän per rad. Rader som börjar med # ignoreras.\n"
              . "# Uppdaterad: " . date('Y-m-d H:i:s') . "\n\n"
              . implode("\n", $domaner) . "\n";

    $ny = !is_file($fil);
    // 'c' = öppna utan att trunkera → lås → trunkera → skriv. Samma inode.
    $fh = @fopen($fil, 'c');
    if (!$fh) return false;
    $ok = flock($fh, LOCK_EX) && ftruncate($fh, 0) && rewind($fh)
        && fwrite($fh, $innehall) === strlen($innehall) && fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    // Cron kör som root; webben (www-data) måste kunna skriva samma filer.
    // chown lyckas bara för root, för www-data är det en ofarlig no-op.
    if ($ny) @chown($fil, 'www-data');
    return $ok;
}

/** Bygg om allowed_domains.txt = CRM ∪ manuella. Returnerar ['ok', 'tillagda', 'borttagna']. */
function vitlistaByggOm(): array {
    $fore = vitlistaLas(VITLISTA_ALL);
    $alla = array_values(array_unique(array_merge(vitlistaLas(VITLISTA_CRM), vitlistaLas(VITLISTA_MANUAL))));
    sort($alla);
    $ok = vitlistaSkriv(VITLISTA_ALL, $alla, 'Vitlistade domäner för Stimma (genererad: CRM + manuella – redigera inte för hand)');
    $GLOBALS['allowedDomainsCache'] = null; // isDomainAllowed() läser om
    return [
        'ok' => $ok,
        'tillagda' => array_values(array_diff($alla, $fore)),
        'borttagna' => array_values(array_diff($fore, $alla)),
    ];
}

/** Källa per domän: ['crm' => bool, 'manuell' => bool]. */
function vitlistaKallor(): array {
    $crm = array_flip(vitlistaLas(VITLISTA_CRM));
    $man = array_flip(vitlistaLas(VITLISTA_MANUAL));
    $k = [];
    foreach (array_keys($crm + $man) as $d) {
        $k[$d] = ['crm' => isset($crm[$d]), 'manuell' => isset($man[$d])];
    }
    ksort($k);
    return $k;
}

/** Lägg till / ta bort manuell domän och bygg om. */
function vitlistaManuellLaggTill(string $doman): bool {
    $m = vitlistaLas(VITLISTA_MANUAL);
    $m[] = strtolower($doman);
    return vitlistaSkriv(VITLISTA_MANUAL, $m, 'Manuellt vitlistade domäner (Admin → Domäner)') && vitlistaByggOm()['ok'];
}
function vitlistaManuellTaBort(string $doman): bool {
    $m = array_diff(vitlistaLas(VITLISTA_MANUAL), [strtolower($doman)]);
    return vitlistaSkriv(VITLISTA_MANUAL, $m, 'Manuellt vitlistade domäner (Admin → Domäner)') && vitlistaByggOm()['ok'];
}

/**
 * Hämta medlemsdomänerna från vitlistan och uppdatera CRM-filen + sammanslagningen.
 * Vid fel eller misstänkt resultat lämnas filerna orörda (senast kända goda lista gäller).
 *
 * @return array ['ok' => bool, 'fel' => ?string, 'crm' => int, 'tillagda' => [], 'borttagna' => []]
 */
function vitlistaSynkaCrm(bool $force = false): array {
    $ctx = stream_context_create(['http' => ['timeout' => 20, 'ignore_errors' => true]]);
    $svar = @file_get_contents(VITLISTA_URL . '/api/domains', false, $ctx);
    $status = 0;
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) $status = (int)$m[1];
    }
    if ($svar === false || $status !== 200) {
        return ['ok' => false, 'fel' => "vitlistan svarade inte (HTTP {$status})"];
    }
    $data = json_decode($svar, true);
    if (!is_array($data['domains'] ?? null)) {
        return ['ok' => false, 'fel' => 'oväntat svar från vitlistan'];
    }
    $nya = [];
    foreach ($data['domains'] as $d) {
        $d = strtolower(trim((string)$d));
        if (vitlistaGiltigDoman($d)) $nya[$d] = true;
    }
    $nya = array_keys($nya);
    sort($nya);

    if (count($nya) < VITLISTA_MIN_CRM) {
        return ['ok' => false, 'fel' => 'bara ' . count($nya) . ' domäner från CRM (minst ' . VITLISTA_MIN_CRM . ' krävs) – listan lämnas orörd'];
    }
    $gamla = vitlistaLas(VITLISTA_CRM);
    $bort = array_values(array_diff($gamla, $nya));
    if ($gamla && count($bort) > VITLISTA_MAX_BORT_PER_SYNK && !$force) {
        return ['ok' => false, 'fel' => count($bort) . ' CRM-domäner skulle försvinna på en gång (max ' . VITLISTA_MAX_BORT_PER_SYNK
            . ') – kör med --force om det stämmer: ' . implode(', ', $bort)];
    }

    if (!vitlistaSkriv(VITLISTA_CRM, $nya, 'Medlemsdomäner från CRM via vitlistan (skrivs av cron/sync_allowed_domains.php)')) {
        return ['ok' => false, 'fel' => 'kunde inte skriva ' . basename(VITLISTA_CRM)];
    }
    $r = vitlistaByggOm();
    if (!$r['ok']) return ['ok' => false, 'fel' => 'kunde inte skriva ' . basename(VITLISTA_ALL)];
    return ['ok' => true, 'fel' => null, 'crm' => count($nya), 'tillagda' => $r['tillagda'], 'borttagna' => $r['borttagna']];
}
