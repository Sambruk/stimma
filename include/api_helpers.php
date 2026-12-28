<?php
/**
 * Stimma - API-hjälpfunktioner
 *
 * Funktioner för REST API-autentisering, validering och svar.
 * Används av api/sync_users.php.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';

/**
 * Skicka JSON API-svar med HTTP-statuskod
 *
 * @param int $httpCode HTTP-statuskod
 * @param array $data Svarsdata
 */
function apiResponse($httpCode, $data) {
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Autentisera API-nyckel via Bearer-token
 *
 * Läser Authorization-header, hashar token med SHA-256 och slår upp i api_keys.
 * Uppdaterar last_used_at vid lyckad autentisering.
 *
 * @return array API-nyckelrad vid lyckad autentisering, annars avslutas med 401
 */
function authenticateApiKey() {
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';

    if (empty($authHeader) || !preg_match('/^Bearer\s+(stm_.+)$/i', $authHeader, $matches)) {
        apiResponse(401, [
            'success' => false,
            'error' => 'Ogiltig eller saknad API-nyckel. Använd Authorization: Bearer stm_...'
        ]);
    }

    $token = $matches[1];
    $hash = hash('sha256', $token);

    $apiKey = queryOne(
        "SELECT * FROM " . DB_DATABASE . ".api_keys WHERE api_key_hash = ? AND is_active = 1",
        [$hash]
    );

    if (!$apiKey) {
        apiResponse(401, [
            'success' => false,
            'error' => 'Ogiltig eller inaktiverad API-nyckel.'
        ]);
    }

    // Uppdatera last_used_at
    execute(
        "UPDATE " . DB_DATABASE . ".api_keys SET last_used_at = NOW() WHERE id = ?",
        [$apiKey['id']]
    );

    return $apiKey;
}

/**
 * Kontrollera rate limit för API-nyckel
 *
 * Max 10 förfrågningar per timme per API-nyckel.
 *
 * @param int $apiKeyId API-nyckelns ID
 */
function checkRateLimit($apiKeyId) {
    $count = queryOne(
        "SELECT COUNT(*) as cnt FROM " . DB_DATABASE . ".sync_log
         WHERE api_key_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)",
        [$apiKeyId]
    );

    if ($count && (int)$count['cnt'] >= 10) {
        apiResponse(429, [
            'success' => false,
            'error' => 'Rate limit överskriden. Max 10 förfrågningar per timme.'
        ]);
    }
}

/**
 * Avgör om en API-nyckels domän täcker en e-postdomän
 *
 * En nyckel utfärdas alltid för organisationens primärdomän (t.ex. sater.se)
 * och gäller då även alla underdomäner (edu.sater.se, utb.sater.se, ...).
 *
 * Matchningen är antingen exakt, eller ett suffix som föregås av punkt. Punkten
 * är nödvändig: utan den skulle nyckeln för sater.se även täcka storsater.se,
 * som är en helt annan organisation.
 *
 * @param string $keyDomain Domänen som API-nyckeln är utfärdad för
 * @param string $emailDomain Domändelen av en e-postadress
 * @return bool
 */
function domainCoversEmailDomain($keyDomain, $emailDomain) {
    $keyDomain = strtolower(trim((string)$keyDomain));
    $emailDomain = strtolower(trim((string)$emailDomain));

    if ($keyDomain === '' || $emailDomain === '') {
        return false;
    }

    if ($emailDomain === $keyDomain) {
        return true;
    }

    $suffix = '.' . $keyDomain;
    if (substr($emailDomain, -strlen($suffix)) !== $suffix) {
        return false;
    }

    // Underdomänen (eller en mellanliggande domän) kan vara registrerad på en
    // annan organisation, t.ex. skola.region.se med egen org under region.se.
    // Då täcker nyckeln den inte (säkerhetsgranskning 2026-12-28, fynd 5).
    try {
        $nyckelOrg = queryOne("SELECT organization_id FROM " . DB_DATABASE . ".organization_domains WHERE domain = ?", [$keyDomain]);
        $nyckelOrgId = $nyckelOrg ? (int)$nyckelOrg['organization_id'] : null;
        $d = $emailDomain;
        while ($d !== $keyDomain && $d !== '') {
            $rad = queryOne("SELECT organization_id FROM " . DB_DATABASE . ".organization_domains WHERE domain = ?", [$d]);
            if ($rad && (int)$rad['organization_id'] !== $nyckelOrgId) {
                return false;
            }
            $pos = strpos($d, '.');
            $d = $pos === false ? '' : substr($d, $pos + 1);
        }
    } catch (Throwable $e) {
        return false; // osäkert läge → neka
    }
    return true;
}

/**
 * Validera användararray för synk
 *
 * Kontrollerar att varje användare har giltig e-post som matchar domänen,
 * giltig roll, och att det inte finns dubbletter.
 *
 * Poster märkta med "delete": true är begäran om radering. För dem krävs bara
 * e-postadressen — källsystemet har sällan namnet kvar för någon som redan
 * lämnat organisationen, och att kräva det hade gjort flaggan oanvändbar i just
 * det läge den finns för. Domänkontrollen gäller däremot fullt ut.
 *
 * @param array $users Användararray från request body
 * @param string $domain Domänen som API-nyckeln tillhör
 * @return array ['valid' => bool, 'errors' => [...]]
 */
function validateSyncUsers($users, $domain) {
    $errors = [];
    $seenEmails = [];

    foreach ($users as $i => $user) {
        $idx = $i + 1;

        // Kontrollera obligatoriska fält
        if (empty($user['email'])) {
            $errors[] = "Användare #{$idx}: e-post saknas.";
            continue;
        }

        $email = strtolower(trim($user['email']));

        // Validera e-postformat
        if (!arGiltigEpost($email)) {
            $errors[] = "Användare #{$idx}: ogiltig e-postadress '{$email}'.";
            continue;
        }

        // Kontrollera domänmatch (nyckelns domän täcker även underdomäner)
        $emailDomain = substr(strrchr($email, '@'), 1);
        if (!domainCoversEmailDomain($domain, $emailDomain)) {
            $errors[] = "Användare #{$idx}: e-post '{$email}' tillhör varken '{$domain}' eller någon underdomän till '{$domain}'.";
            continue;
        }

        // Kontrollera dubbletter
        if (isset($seenEmails[$email])) {
            $errors[] = "Användare #{$idx}: dubblettadress '{$email}'.";
            continue;
        }
        $seenEmails[$email] = true;

        // Raderingsposter: e-posten räcker, resten av fälten ignoreras.
        if (isUserSyncDeleteRequest($user)) {
            continue;
        }

        // Validera namn
        if (empty($user['name'])) {
            $errors[] = "Användare #{$idx} ({$email}): namn saknas.";
        }

        // Validera roll. normalizeSyncRole() avgör vad som är giltigt, så att
        // valideringen och synken inte kan ha olika uppfattning om saken.
        if (!empty($user['role']) && normalizeSyncRole($user['role']) === null) {
            $errors[] = "Användare #{$idx} ({$email}): ogiltig roll '{$user['role']}'. Tillåtna: användare, redaktör, admin.";
        }
    }

    return [
        'valid' => empty($errors),
        'errors' => $errors
    ];
}
