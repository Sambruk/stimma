<?php
/**
 * Stimma - Lär dig i små steg
 * Copyright (C) 2025 Christian Alfredsson
 *
 * This program is free software; licensed under GPL v2.
 * See LICENSE and LICENSE-AND-TRADEMARK.md for details.
 *
 * The name "Stimma" is a trademark and subject to restrictions.
 */

require_once '../include/config.php';
require_once '../include/database.php';
require_once '../include/functions.php';
require_once '../include/auth.php';
require_once '../include/vitlista.php';

// Kontrollera att användaren är inloggad och är admin
require_once 'include/auth_check.php';

// Kontrollera att användaren är super_admin
$currentUser = queryOne("SELECT role FROM " . DB_DATABASE . ".users WHERE email = ?", [$_SESSION['user_email']]);
if (!$currentUser || $currentUser['role'] !== 'super_admin') {
    $_SESSION['message'] = 'Du har inte behörighet att komma åt denna sida. Endast superadministratörer kan hantera vitlistade domäner.';
    $_SESSION['message_type'] = 'danger';
    header('Location: index.php');
    exit;
}

// Sökväg till domänfilen
$domainsFile = __DIR__ . '/../allowed_domains.txt';

// Sätt sidtitel
$page_title = 'Vitlistade domäner';

// Hantera formulärinlämning
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validera CSRF-token
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $_SESSION['message'] = 'Ogiltig säkerhetstoken. Försök igen.';
        $_SESSION['message_type'] = 'danger';
        header('Location: domains.php');
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        // Lägg till ny domän
        $newDomain = trim(strtolower($_POST['domain'] ?? ''));

        // Validera domänformat
        if (empty($newDomain)) {
            $_SESSION['message'] = 'Domännamn kan inte vara tomt.';
            $_SESSION['message_type'] = 'danger';
        } elseif (!preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $newDomain)) {
            $_SESSION['message'] = 'Ogiltigt domänformat. Ange en giltig domän (t.ex. example.se).';
            $_SESSION['message_type'] = 'danger';
        } else {
            // Manuella domäner sparas i allowed_domains_manual.txt; CRM-domäner kommer via synken
            $kallor = vitlistaKallor();

            if (!empty($kallor[$newDomain]['manuell'])) {
                $_SESSION['message'] = 'Domänen finns redan bland de manuellt tillagda.';
                $_SESSION['message_type'] = 'warning';
            } elseif (!empty($kallor[$newDomain]['crm'])) {
                $_SESSION['message'] = "Domänen {$newDomain} kommer redan från CRM:et och behöver inte läggas till. Den tas bort automatiskt om medlemskapet upphör.";
                $_SESSION['message_type'] = 'info';
            } elseif (vitlistaManuellLaggTill($newDomain)) {
                $_SESSION['message'] = "Domänen {$newDomain} har lagts till (manuellt).";
                $_SESSION['message_type'] = 'success';

                // Logga aktiviteten
                logActivity($_SESSION['user_email'], "Lade till domän: {$newDomain}", [
                    'action' => 'domain_add',
                    'domain' => $newDomain,
                    'source' => 'manual'
                ]);
            } else {
                $_SESSION['message'] = 'Kunde inte spara domänlistan. Kontrollera filrättigheter.';
                $_SESSION['message_type'] = 'danger';
            }
        }
    } elseif ($action === 'update_pub') {
        // Uppdatera PUB-avtalsstatus
        $domainToUpdate = trim($_POST['domain'] ?? '');
        $hasPub = isset($_POST['has_pub']) && $_POST['has_pub'] === '1';
        $pubDate = !empty($_POST['pub_date']) ? $_POST['pub_date'] : null;
        $pubNotes = trim($_POST['pub_notes'] ?? '');

        if (!empty($domainToUpdate)) {
            if (updatePubAgreement($domainToUpdate, $hasPub, $pubDate, $pubNotes)) {
                $status = $hasPub ? 'aktiverat' : 'inaktiverat';
                $_SESSION['message'] = "PUB-avtal för {$domainToUpdate} har {$status}.";
                $_SESSION['message_type'] = 'success';

                logActivity($_SESSION['user_email'], "Uppdaterade PUB-avtal för domän: {$domainToUpdate} ({$status})", [
                    'action' => 'pub_agreement_update',
                    'domain' => $domainToUpdate,
                    'has_pub' => $hasPub
                ]);
            } else {
                $_SESSION['message'] = 'Kunde inte uppdatera PUB-avtalsstatus.';
                $_SESSION['message_type'] = 'danger';
            }
        }
    } elseif ($action === 'save_logo' || $action === 'remove_logo') {
        // Logga per domän — går före organisationens logga (se resolveDomainLogo())
        $logoDomain = strtolower(trim($_POST['domain'] ?? ''));
        $existing = $logoDomain !== '' ? queryOne(
            "SELECT id, logo_url, logo_alt FROM " . DB_DATABASE . ".domain_settings WHERE domain = ?",
            [$logoDomain]
        ) : null;
        $oldFile = $existing['logo_url'] ?? null;

        if (!in_array($logoDomain, getDomainsList($domainsFile), true)) {
            $_SESSION['message'] = 'Domänen finns inte i listan.';
            $_SESSION['message_type'] = 'danger';
        } elseif ($action === 'remove_logo') {
            if ($oldFile) {
                execute(
                    "UPDATE " . DB_DATABASE . ".domain_settings SET logo_url = NULL, logo_alt = NULL WHERE domain = ?",
                    [$logoDomain]
                );
                $oldPath = __DIR__ . '/../upload/org_icons/' . basename($oldFile);
                if (is_file($oldPath)) @unlink($oldPath);
                logActivity($_SESSION['user_email'], "Tog bort logga för domän: {$logoDomain}", [
                    'action' => 'domain_logo_remove',
                    'domain' => $logoDomain
                ]);
            }
            $_SESSION['message'] = "Loggan för {$logoDomain} är borttagen. Domänen visar nu organisationens logga, om den har en.";
            $_SESSION['message_type'] = 'success';
        } else {
            $logoAlt = trim($_POST['logo_alt'] ?? '');
            $hasFile = isset($_FILES['logo']) && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

            if (mb_strlen($logoAlt) > 255) {
                $_SESSION['message'] = 'Loggans namn är för långt (max 255 tecken).';
                $_SESSION['message_type'] = 'danger';
            } elseif (!$hasFile && !$oldFile) {
                $_SESSION['message'] = 'Välj en bildfil att ladda upp.';
                $_SESSION['message_type'] = 'danger';
            } else {
                $newFile = $oldFile;
                $error = null;
                if ($hasFile) {
                    $result = storeLogoUpload($_FILES['logo']);
                    $error = $result['error'];
                    $newFile = $result['filename'];
                }

                if ($error) {
                    $_SESSION['message'] = $error;
                    $_SESSION['message_type'] = 'danger';
                } else {
                    $altValue = $logoAlt !== '' ? $logoAlt : null;
                    if ($existing) {
                        execute(
                            "UPDATE " . DB_DATABASE . ".domain_settings SET logo_url = ?, logo_alt = ? WHERE domain = ?",
                            [$newFile, $altValue, $logoDomain]
                        );
                    } else {
                        execute(
                            "INSERT INTO " . DB_DATABASE . ".domain_settings (domain, logo_url, logo_alt) VALUES (?, ?, ?)",
                            [$logoDomain, $newFile, $altValue]
                        );
                    }
                    if ($hasFile && $oldFile && $oldFile !== $newFile) {
                        $oldPath = __DIR__ . '/../upload/org_icons/' . basename($oldFile);
                        if (is_file($oldPath)) @unlink($oldPath);
                    }
                    logActivity($_SESSION['user_email'], "Uppdaterade logga för domän: {$logoDomain}", [
                        'action' => 'domain_logo_update',
                        'domain' => $logoDomain,
                        'filename' => $newFile
                    ]);
                    $_SESSION['message'] = "Loggan för {$logoDomain} är sparad.";
                    $_SESSION['message_type'] = 'success';
                }
            }
        }
    } elseif ($action === 'delete') {
        // Ta bort domän
        $domainToDelete = trim($_POST['domain'] ?? '');

        if (!empty($domainToDelete)) {
            $kallor = vitlistaKallor();
            $kalla = $kallor[strtolower($domainToDelete)] ?? ['crm' => false, 'manuell' => false];

            if (!$kalla['manuell'] && $kalla['crm']) {
                $_SESSION['message'] = "Domänen {$domainToDelete} kommer från CRM:et och kan inte tas bort här. Den försvinner automatiskt när organisationen inte längre har status Medlem i CRM:et.";
                $_SESSION['message_type'] = 'warning';
            } elseif (!$kalla['manuell']) {
                $_SESSION['message'] = 'Domänen hittades inte i listan.';
                $_SESSION['message_type'] = 'warning';
            } elseif (vitlistaManuellTaBort($domainToDelete)) {
                $_SESSION['message'] = $kalla['crm']
                    ? "Den manuella posten för {$domainToDelete} har tagits bort. Domänen är fortfarande vitlistad via CRM:et."
                    : "Domänen {$domainToDelete} har tagits bort.";
                $_SESSION['message_type'] = 'success';

                // Logga aktiviteten
                logActivity($_SESSION['user_email'], "Tog bort domän: {$domainToDelete}", [
                    'action' => 'domain_delete',
                    'domain' => $domainToDelete,
                    'source' => 'manual'
                ]);
            } else {
                $_SESSION['message'] = 'Kunde inte spara domänlistan. Kontrollera filrättigheter.';
                $_SESSION['message_type'] = 'danger';
            }
        }
    }

    header('Location: domains.php');
    exit;
}

/**
 * Läs domänlistan från fil
 */
function getDomainsList($file) {
    if (!file_exists($file)) {
        return [];
    }

    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $domains = [];

    foreach ($lines as $line) {
        $line = trim($line);
        if (!empty($line) && $line[0] !== '#') {
            $domains[] = $line;
        }
    }

    return array_unique($domains);
}

// Hämta aktuell domänlista
$domains = getDomainsList($domainsFile);
sort($domains);
$kallor = vitlistaKallor();
$antalCrm = count(array_filter($kallor, fn($k) => $k['crm']));
$antalManuella = count(array_filter($kallor, fn($k) => $k['manuell']));

// Hämta filter från GET-parameter
$showOnlyWithUsers = isset($_GET['filter']) && $_GET['filter'] === 'with_users';

// Hämta användarstatistik per domän
function getUserStatsByDomain() {
    $stats = [];

    // Hämta alla användare grupperat per domän
    $result = query("
        SELECT
            LOWER(SUBSTRING_INDEX(email, '@', -1)) as domain,
            COUNT(*) as total,
            SUM(CASE WHEN is_admin = 1 OR role IN ('admin', 'super_admin') THEN 1 ELSE 0 END) as admins,
            SUM(CASE WHEN is_editor = 1 AND is_admin = 0 AND role NOT IN ('admin', 'super_admin') THEN 1 ELSE 0 END) as editors,
            SUM(CASE WHEN is_admin = 0 AND is_editor = 0 AND (role IS NULL OR role NOT IN ('admin', 'super_admin')) THEN 1 ELSE 0 END) as regular_users
        FROM " . DB_DATABASE . ".users
        GROUP BY LOWER(SUBSTRING_INDEX(email, '@', -1))
        ORDER BY total DESC
    ", []);

    foreach ($result as $row) {
        $stats[$row['domain']] = [
            'total' => (int)$row['total'],
            'admins' => (int)$row['admins'],
            'editors' => (int)$row['editors'],
            'regular_users' => (int)$row['regular_users']
        ];
    }

    return $stats;
}

$userStats = getUserStatsByDomain();

// Hämta PUB-avtalsstatus för alla domäner
$pubSettings = [];
$allPubSettings = getAllDomainSettings();
foreach ($allPubSettings as $setting) {
    $pubSettings[$setting['domain']] = $setting;
}

// Hämta org-tillhörighet per domän (för Organisation-kolumnen i listan)
$domainOrgMap = [];
$allOrgDomains = query(
    "SELECT od.domain, od.organization_id, o.name AS org_name
     FROM " . DB_DATABASE . ".organization_domains od
     JOIN " . DB_DATABASE . ".organizations o ON od.organization_id = o.id"
);
foreach (($allOrgDomains ?: []) as $row) {
    $domainOrgMap[$row['domain']] = [
        'id' => (int)$row['organization_id'],
        'name' => $row['org_name'],
    ];
}

// Hämta signeringsartefakter för alla domäner med PUB-avtal
$pubArtifacts = [];
$allArtifacts = query("SELECT * FROM " . DB_DATABASE . ".pub_agreement_artifacts ORDER BY signed_at DESC");
foreach ($allArtifacts as $artifact) {
    // Spara bara den senaste artefakten per domän
    if (!isset($pubArtifacts[$artifact['domain']])) {
        $pubArtifacts[$artifact['domain']] = $artifact;
    }
}

// Filtrera domäner om filter är aktivt
$filteredDomains = $domains;
if ($showOnlyWithUsers) {
    $filteredDomains = array_filter($domains, function($domain) use ($userStats) {
        return isset($userStats[$domain]) && $userStats[$domain]['total'] > 0;
    });
}

// Sortera domäner efter antal användare (flest först)
usort($filteredDomains, function($a, $b) use ($userStats) {
    $countA = isset($userStats[$a]) ? $userStats[$a]['total'] : 0;
    $countB = isset($userStats[$b]) ? $userStats[$b]['total'] : 0;
    if ($countB !== $countA) {
        return $countB - $countA; // Flest användare först
    }
    return strcmp($a, $b); // Alfabetiskt vid lika antal
});

// Räkna domäner med användare
$domainsWithUsers = count(array_filter($domains, function($domain) use ($userStats) {
    return isset($userStats[$domain]) && $userStats[$domain]['total'] > 0;
}));

// Inkludera header
require_once 'include/header.php';
?>

<div class="row mb-4">
    <div class="col-12">
        <div class="card shadow mb-4">
            <div class="card-header py-3 bg-primary text-white">
                <h6 class="m-0 font-weight-bold">
                    <i class="bi bi-globe me-2"></i>Vitlistade domäner
                </h6>
            </div>
            <div class="card-body">
                <div class="alert alert-info">
                    <i class="bi bi-info-circle me-2"></i>
                    <strong>Information:</strong> Endast användare med e-postadresser från dessa domäner kan registrera sig och logga in på plattformen (admins och deltagare i publika kurser undantas). Listan gäller även Årshjulet.
                    <ul class="mb-0 mt-2">
                        <li><span class="badge bg-primary">CRM</span> <?= $antalCrm ?> domäner hämtas automatiskt från medlemsregistret var 15:e minut. De läggs till när en organisation får status Medlem och tas bort när den inte längre är medlem – ändra i CRM:et, inte här.</li>
                        <li><span class="badge bg-secondary">Manuell</span> <?= $antalManuella ?> domäner har lagts till här för hand (t.ex. skoldomäner och bolag). De tas bara bort för hand.</li>
                    </ul>
                </div>

                <!-- Lägg till ny domän -->
                <div class="card mb-4">
                    <div class="card-header bg-success text-white">
                        <h6 class="m-0"><i class="bi bi-plus-circle me-2"></i>Lägg till domän manuellt</h6>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="domains.php" class="row g-3 align-items-end">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="add">
                            <div class="col-md-8">
                                <label for="domain" class="form-label">Domännamn</label>
                                <input type="text" class="form-control" id="domain" name="domain"
                                       placeholder="example.se" pattern="[a-zA-Z0-9][a-zA-Z0-9\-\.]*[a-zA-Z0-9]" required>
                                <div class="form-text">Ange domännamnet utan @ eller e-postadress (t.ex. kommun.se)</div>
                            </div>
                            <div class="col-md-4">
                                <button type="submit" class="btn btn-success w-100">
                                    <i class="bi bi-plus-lg me-2"></i>Lägg till
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Lista över domäner -->
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h6 class="m-0">
                            <i class="bi bi-list-ul me-2"></i>Registrerade domäner
                            <span class="badge bg-secondary ms-2"><?= count($filteredDomains) ?> av <?= count($domains) ?></span>
                        </h6>
                        <!-- Filter -->
                        <div class="btn-group" role="group">
                            <a href="domains.php" class="btn btn-sm <?= !$showOnlyWithUsers ? 'btn-primary' : 'btn-outline-primary' ?>">
                                <i class="bi bi-list me-1"></i>Alla (<?= count($domains) ?>)
                            </a>
                            <a href="domains.php?filter=with_users" class="btn btn-sm <?= $showOnlyWithUsers ? 'btn-primary' : 'btn-outline-primary' ?>">
                                <i class="bi bi-people me-1"></i>Med användare (<?= $domainsWithUsers ?>)
                            </a>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (empty($filteredDomains)): ?>
                            <div class="alert alert-warning mb-0">
                                <i class="bi bi-exclamation-triangle me-2"></i>
                                <?php if ($showOnlyWithUsers): ?>
                                    Inga domäner med registrerade användare hittades.
                                    <a href="domains.php" class="alert-link">Visa alla domäner</a>
                                <?php else: ?>
                                    Inga domäner är vitlistade. Lägg till minst en domän för att tillåta användare att registrera sig.
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="mb-3">
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                                    <input type="text" class="form-control" id="domainSearch" placeholder="Sök domän..." autocomplete="off">
                                </div>
                                <div id="domainSearchInfo" class="form-text d-none"></div>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Domän</th>
                                            <th style="width: 200px;">Organisation</th>
                                            <th class="text-center" style="width: 130px;">Logga</th>
                                            <th class="text-center" style="width: 100px;" title="PUB-avtal tecknat">
                                                <i class="bi bi-file-earmark-check text-success"></i> PUB
                                            </th>
                                            <th class="text-center" style="width: 80px;" title="Administratörer">
                                                <i class="bi bi-shield-fill text-danger"></i> Admin
                                            </th>
                                            <th class="text-center" style="width: 80px;" title="Redaktörer">
                                                <i class="bi bi-pencil-fill text-warning"></i> Red.
                                            </th>
                                            <th class="text-center" style="width: 80px;" title="Användare">
                                                <i class="bi bi-person-fill text-info"></i> Anv.
                                            </th>
                                            <th class="text-center" style="width: 80px;" title="Totalt antal användare">
                                                <i class="bi bi-people-fill text-primary"></i> Totalt
                                            </th>
                                            <th class="text-end" style="width: 120px;">Åtgärd</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($filteredDomains as $domain):
                                            $stats = $userStats[$domain] ?? ['total' => 0, 'admins' => 0, 'editors' => 0, 'regular_users' => 0];
                                            $pubInfo = $pubSettings[$domain] ?? ['has_pub_agreement' => 0, 'pub_agreement_date' => null];
                                            $hasPub = $pubInfo['has_pub_agreement'] == 1;
                                        ?>
                                            <tr>
                                                <td>
                                                    <i class="bi bi-globe2 text-primary me-2"></i>
                                                    <strong><?= htmlspecialchars($domain) ?></strong>
                                                    <?php if (!empty($kallor[$domain]['crm'])): ?>
                                                        <span class="badge bg-primary ms-1" title="Från medlemsregistret (CRM) – tas bort automatiskt när medlemskapet upphör">CRM</span>
                                                    <?php endif; ?>
                                                    <?php if (!empty($kallor[$domain]['manuell'])): ?>
                                                        <span class="badge bg-secondary ms-1" title="Tillagd för hand – tas bara bort för hand">Manuell</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if (isset($domainOrgMap[$domain])): ?>
                                                        <a href="organizations.php" class="text-decoration-none">
                                                            <i class="bi bi-diagram-3 me-1 text-primary"></i>
                                                            <?= htmlspecialchars($domainOrgMap[$domain]['name']) ?>
                                                        </a>
                                                    <?php else: ?>
                                                        <span class="text-muted">—</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-center">
                                                    <?php
                                                    $effectiveLogo = resolveDomainLogo($domain);
                                                    $ownLogo = $pubSettings[$domain]['logo_url'] ?? null;
                                                    if (!$effectiveLogo) {
                                                        $logoSourceText = 'Ingen logga. Stimmas logga visas.';
                                                    } elseif ($effectiveLogo['source'] === 'domain') {
                                                        $logoSourceText = 'Domänens egen logga.';
                                                    } elseif ($effectiveLogo['source'] === 'parent') {
                                                        $logoSourceText = 'Ärvs från ' . $effectiveLogo['from'] . '.';
                                                    } else {
                                                        $logoSourceText = 'Ärvs från organisationen ' . $effectiveLogo['from'] . '.';
                                                    }
                                                    ?>
                                                    <button type="button" class="btn btn-link p-0 domain-logo-btn text-decoration-none"
                                                            data-bs-toggle="modal" data-bs-target="#domainLogoModal"
                                                            data-domain="<?= htmlspecialchars($domain) ?>"
                                                            data-own="<?= $ownLogo ? '1' : '0' ?>"
                                                            data-alt="<?= htmlspecialchars($pubSettings[$domain]['logo_alt'] ?? '') ?>"
                                                            data-url="<?= $effectiveLogo ? '../upload/org_icons/' . htmlspecialchars($effectiveLogo['url']) : '' ?>"
                                                            data-source="<?= htmlspecialchars($logoSourceText) ?>"
                                                            title="<?= htmlspecialchars($logoSourceText) ?> Klicka för att ändra."
                                                            aria-label="Logga för <?= htmlspecialchars($domain) ?>: <?= htmlspecialchars($logoSourceText) ?> Ändra">
                                                        <?php if ($effectiveLogo): ?>
                                                            <img src="../upload/org_icons/<?= htmlspecialchars($effectiveLogo['url']) ?>" alt=""
                                                                 style="max-height: 28px; max-width: 90px; object-fit: contain;<?= $ownLogo ? '' : ' opacity: .45;' ?>">
                                                            <?php if (!$ownLogo): ?><small class="d-block text-muted">ärvd</small><?php endif; ?>
                                                        <?php else: ?>
                                                            <span class="btn btn-outline-secondary btn-sm"><i class="bi bi-image"></i> Lägg till</span>
                                                        <?php endif; ?>
                                                    </button>
                                                </td>
                                                <td class="text-center">
                                                    <?php
                                                    $artifact = $pubArtifacts[$domain] ?? null;
                                                    if ($hasPub && $artifact):
                                                        // Digitalt tecknat avtal - klickbar knapp som öppnar modal
                                                        $modalId = 'pubModal_' . preg_replace('/[^a-zA-Z0-9]/', '_', $domain);
                                                    ?>
                                                        <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#<?= $modalId ?>"
                                                                title="Visa PUB-avtal för <?= htmlspecialchars($domain) ?> (tecknat <?= htmlspecialchars($artifact['signed_at']) ?>)">
                                                            <i class="bi bi-check-circle-fill"></i>
                                                        </button>
                                                    <?php elseif ($artifact && isPubArtifactInvalidated($artifact)): ?>
                                                        <!-- Tecknat avtal som superadmin ogiltigförklarat. Domänen saknar
                                                             giltigt PUB-avtal, men historiken ska synas här, inte döljas. -->
                                                        <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#<?= 'pubModal_' . preg_replace('/[^a-zA-Z0-9]/', '_', $domain) ?>"
                                                                title="PUB-avtalet ogiltigförklarat <?= htmlspecialchars(date('Y-m-d', strtotime($artifact['invalidated_at']))) ?> – klicka för att läsa motiveringen">
                                                            <i class="bi bi-x-circle-fill"></i>
                                                        </button>
                                                    <?php elseif ($hasPub): ?>
                                                        <!-- Manuellt markerat PUB-avtal (ingen digital artefakt) -->
                                                        <form method="POST" action="domains.php<?= $showOnlyWithUsers ? '?filter=with_users' : '' ?>" class="d-inline">
                                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                            <input type="hidden" name="action" value="update_pub">
                                                            <input type="hidden" name="domain" value="<?= htmlspecialchars($domain) ?>">
                                                            <input type="hidden" name="has_pub" value="0">
                                                            <button type="submit" class="btn btn-sm btn-success"
                                                                    title="PUB-avtal manuellt markerat<?= $pubInfo['pub_agreement_date'] ? ' (' . $pubInfo['pub_agreement_date'] . ')' : '' ?> – klicka för att avmarkera">
                                                                <i class="bi bi-check-circle-fill"></i>
                                                            </button>
                                                        </form>
                                                    <?php else: ?>
                                                        <!-- Inget PUB-avtal -->
                                                        <form method="POST" action="domains.php<?= $showOnlyWithUsers ? '?filter=with_users' : '' ?>" class="d-inline">
                                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                            <input type="hidden" name="action" value="update_pub">
                                                            <input type="hidden" name="domain" value="<?= htmlspecialchars($domain) ?>">
                                                            <input type="hidden" name="has_pub" value="1">
                                                            <input type="hidden" name="pub_date" value="<?= date('Y-m-d') ?>">
                                                            <input type="hidden" name="pub_notes" value="Manuellt markerat av superadmin">
                                                            <button type="submit" class="btn btn-sm btn-outline-secondary"
                                                                    title="Inget PUB-avtal – klicka för att markera manuellt">
                                                                <i class="bi bi-x-circle"></i>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-center">
                                                    <?php if ($stats['admins'] > 0): ?>
                                                        <span class="badge bg-danger"><?= $stats['admins'] ?></span>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-center">
                                                    <?php if ($stats['editors'] > 0): ?>
                                                        <span class="badge bg-warning text-dark"><?= $stats['editors'] ?></span>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-center">
                                                    <?php if ($stats['regular_users'] > 0): ?>
                                                        <span class="badge bg-info"><?= $stats['regular_users'] ?></span>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-center">
                                                    <?php if ($stats['total'] > 0): ?>
                                                        <span class="badge bg-primary"><?= $stats['total'] ?></span>
                                                    <?php else: ?>
                                                        <span class="text-muted">0</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-end">
                                                    <?php if (!empty($kallor[$domain]['manuell'])): ?>
                                                    <form method="POST" action="domains.php<?= $showOnlyWithUsers ? '?filter=with_users' : '' ?>" class="d-inline"
                                                          onsubmit="return confirm(<?= htmlspecialchars(json_encode(
                                                              !empty($kallor[$domain]['crm'])
                                                                  ? "Ta bort den manuella posten för {$domain}? Domänen är fortfarande vitlistad via CRM:et så länge organisationen är medlem."
                                                                  : "Är du säker på att du vill ta bort domänen {$domain}?"
                                                                    . ($stats['total'] > 0 ? " Det finns {$stats['total']} registrerade användare från denna domän." : '')
                                                                    . " Nya användare kan inte registrera sig och befintliga användare kan inte logga in igen (admins och publika kursdeltagare undantas). Domänen försvinner även från Årshjulet.",
                                                              JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>);">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="domain" value="<?= htmlspecialchars($domain) ?>">
                                                        <button type="submit" class="btn btn-outline-danger btn-sm">
                                                            <i class="bi bi-trash"></i> Ta bort
                                                        </button>
                                                    </form>
                                                    <?php else: ?>
                                                        <span class="text-muted small" title="Tas bort automatiskt när organisationen inte längre är medlem i CRM:et">Styrs av CRM</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                    <?php
                                    // Beräkna totalsummor
                                    $totalAdmins = 0;
                                    $totalEditors = 0;
                                    $totalRegularUsers = 0;
                                    $totalUsers = 0;
                                    $totalPub = 0;
                                    foreach ($filteredDomains as $domain) {
                                        $stats = $userStats[$domain] ?? ['total' => 0, 'admins' => 0, 'editors' => 0, 'regular_users' => 0];
                                        $totalAdmins += $stats['admins'];
                                        $totalEditors += $stats['editors'];
                                        $totalRegularUsers += $stats['regular_users'];
                                        $totalUsers += $stats['total'];
                                        if (isset($pubSettings[$domain]) && $pubSettings[$domain]['has_pub_agreement'] == 1) {
                                            $totalPub++;
                                        }
                                    }
                                    ?>
                                    <tfoot class="table-light">
                                        <tr class="fw-bold">
                                            <td>Summa (<?= count($filteredDomains) ?> domäner)</td>
                                            <td></td>
                                            <td></td>
                                            <td class="text-center"><?= $totalPub ?></td>
                                            <td class="text-center"><?= $totalAdmins ?></td>
                                            <td class="text-center"><?= $totalEditors ?></td>
                                            <td class="text-center"><?= $totalRegularUsers ?></td>
                                            <td class="text-center"><?= $totalUsers ?></td>
                                            <td></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var input = document.getElementById('domainSearch');
    var info = document.getElementById('domainSearchInfo');
    if (!input) return;

    var table = input.closest('.card-body').querySelector('table');
    var rows = table.querySelectorAll('tbody tr');

    input.addEventListener('input', function() {
        var term = this.value.toLowerCase().trim();
        var visible = 0;

        rows.forEach(function(row) {
            var domain = row.querySelector('td:first-child').textContent.toLowerCase();
            var match = !term || domain.indexOf(term) !== -1;
            row.style.display = match ? '' : 'none';
            if (match) visible++;
        });

        if (term) {
            info.textContent = 'Visar ' + visible + ' av ' + rows.length + ' domäner';
            info.classList.remove('d-none');
        } else {
            info.classList.add('d-none');
        }
    });
});
</script>

<!-- Gemensam modal för domänens logga. Fylls från knappens data-attribut. -->
<div class="modal fade" id="domainLogoModal" tabindex="-1" aria-labelledby="domainLogoModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="domainLogoModalLabel">
                    <i class="bi bi-image me-2"></i>Logga för <span data-logo-field="domain"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Stäng"></button>
            </div>
            <form method="POST" action="domains.php<?= $showOnlyWithUsers ? '?filter=with_users' : '' ?>" enctype="multipart/form-data">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="save_logo">
                    <input type="hidden" name="domain" value="">

                    <p class="mb-1"><strong>Visas idag:</strong></p>
                    <div class="border rounded p-3 mb-2 text-center bg-light" data-logo-field="preview-wrap">
                        <img src="" alt="" data-logo-field="preview" style="max-height: 80px; max-width: 100%; object-fit: contain;">
                    </div>
                    <p class="small text-muted mb-3" data-logo-field="source"></p>

                    <div class="mb-3">
                        <label for="domainLogoFile" class="form-label" data-logo-field="file-label">Ladda upp egen logga</label>
                        <input type="file" class="form-control" id="domainLogoFile" name="logo"
                               accept=".png,.jpg,.jpeg,.svg,.webp,image/png,image/jpeg,image/svg+xml,image/webp"
                               aria-describedby="domainLogoFileHelp">
                        <div id="domainLogoFileHelp" class="form-text">
                            PNG, JPG, SVG eller WebP, max 2 MB. Visas som högst 48 px hög i sidhuvudet
                            och på utbildningsbevisen. Liggande format med genomskinlig bakgrund blir bäst.
                        </div>
                    </div>
                    <div class="mb-1">
                        <label for="domainLogoAlt" class="form-label">Loggans namn</label>
                        <input type="text" class="form-control" id="domainLogoAlt" name="logo_alt" maxlength="255"
                               placeholder="t.ex. Vimmerby kommun" aria-describedby="domainLogoAltHelp">
                        <div id="domainLogoAltHelp" class="form-text">
                            Läses upp av skärmläsare. Lämnas det tomt används domännamnet.
                        </div>
                    </div>
                    <p class="small text-muted mt-3 mb-0">
                        Domänens logga går före organisationens. Underdomäner utan egen logga ärver den
                        (utb.vimmerby.se får vimmerby.se:s logga).
                    </p>
                </div>
                <div class="modal-footer">
                    <button type="submit" form="domainLogoRemoveForm" class="btn btn-outline-danger btn-sm me-auto" data-logo-field="remove">
                        <i class="bi bi-trash me-1"></i>Ta bort domänens logga
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Avbryt</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Spara</button>
                </div>
            </form>
            <form method="POST" action="domains.php<?= $showOnlyWithUsers ? '?filter=with_users' : '' ?>" id="domainLogoRemoveForm"
                  onsubmit="return confirm('Ta bort domänens egen logga? Domänen visar då organisationens logga, om den har en.');">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="remove_logo">
                <input type="hidden" name="domain" value="">
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var modal = document.getElementById('domainLogoModal');
    if (!modal) return;
    var field = function(name) { return modal.querySelector('[data-logo-field="' + name + '"]'); };

    modal.addEventListener('show.bs.modal', function(event) {
        var btn = event.relatedTarget;
        if (!btn) return;
        var domain = btn.dataset.domain;
        var hasOwn = btn.dataset.own === '1';

        modal.querySelectorAll('input[name="domain"]').forEach(function(input) { input.value = domain; });
        field('domain').textContent = domain;
        field('source').textContent = btn.dataset.source;
        field('preview-wrap').hidden = !btn.dataset.url;
        field('preview').src = btn.dataset.url || '';
        field('preview').alt = btn.dataset.url ? 'Nuvarande logga för ' + domain : '';
        field('remove').hidden = !hasOwn;
        field('file-label').textContent = hasOwn ? 'Byt logga (lämna tomt för att bara ändra namnet)' : 'Ladda upp egen logga';
        document.getElementById('domainLogoFile').value = '';
        document.getElementById('domainLogoFile').required = !hasOwn;
        document.getElementById('domainLogoAlt').value = btn.dataset.alt || '';
    });
});
</script>

<!-- Modaler för PUB-avtalsdetaljer -->
<?php foreach ($filteredDomains as $domain):
    $artifact = $pubArtifacts[$domain] ?? null;
    if (!$artifact) continue;
    $modalId = 'pubModal_' . preg_replace('/[^a-zA-Z0-9]/', '_', $domain);
?>
<div class="modal fade" id="<?= $modalId ?>" tabindex="-1" aria-labelledby="<?= $modalId ?>Label" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header <?= isPubArtifactInvalidated($artifact) ? 'bg-danger' : 'bg-success' ?> text-white">
                <h5 class="modal-title" id="<?= $modalId ?>Label">
                    <i class="bi bi-file-earmark-<?= isPubArtifactInvalidated($artifact) ? 'x' : 'check' ?> me-2"></i>PUB-avtal – <?= htmlspecialchars($domain) ?>
                    <?php if (isPubArtifactInvalidated($artifact)): ?><span class="badge bg-light text-danger ms-2">Ogiltigt</span><?php endif; ?>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Stäng"></button>
            </div>
            <div class="modal-body">
                <?php if (isPubArtifactInvalidated($artifact)): ?>
                <div class="alert alert-danger">
                    <h6 class="alert-heading"><i class="bi bi-x-circle me-2"></i>Avtalet är ogiltigförklarat</h6>
                    <p class="mb-1">
                        <strong>Tidpunkt:</strong> <?= htmlspecialchars(date('Y-m-d H:i', strtotime($artifact['invalidated_at']))) ?><br>
                        <strong>Av:</strong> <?= htmlspecialchars($artifact['invalidated_by_email'] ?: 'okänd') ?>
                    </p>
                    <p class="mb-0"><strong>Kommentar:</strong> <?= nl2br(htmlspecialchars($artifact['invalidation_comment'] ?? '')) ?></p>
                    <hr>
                    <p class="mb-0 small">Ogiltigförklaring och ångra sköts på sidan <strong>PUB-avtal &amp; Bilagor</strong>.</p>
                </div>
                <?php endif; ?>
                <!-- Avtalsinformation -->
                <div class="row mb-3">
                    <div class="col-12">
                        <h6 class="text-muted text-uppercase small fw-bold mb-3">
                            <i class="bi bi-info-circle me-1"></i>Avtalsinformation
                        </h6>
                    </div>
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Avtals-ID:</strong></p>
                        <p class="text-muted"><code><?= htmlspecialchars($artifact['agreement_id']) ?></code></p>
                    </div>
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Version:</strong></p>
                        <p class="text-muted"><?= htmlspecialchars($artifact['version']) ?></p>
                    </div>
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Organisation:</strong></p>
                        <p class="text-muted"><?= htmlspecialchars($artifact['org_name']) ?></p>
                    </div>
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Organisationsnummer:</strong></p>
                        <p class="text-muted"><?= htmlspecialchars($artifact['org_number']) ?></p>
                    </div>
                </div>

                <hr>

                <!-- Undertecknare -->
                <div class="row mb-3">
                    <div class="col-12">
                        <h6 class="text-muted text-uppercase small fw-bold mb-3">
                            <i class="bi bi-person-check me-1"></i>Undertecknare
                        </h6>
                    </div>
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Namn:</strong></p>
                        <p class="text-muted"><?= htmlspecialchars($artifact['user_name']) ?></p>
                    </div>
                    <?php if (!empty($artifact['user_title'])): ?>
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Titel:</strong></p>
                        <p class="text-muted"><?= htmlspecialchars($artifact['user_title']) ?></p>
                    </div>
                    <?php endif; ?>
                    <div class="col-md-6">
                        <p class="mb-1"><strong>E-post:</strong></p>
                        <p class="text-muted"><?= htmlspecialchars($artifact['user_email']) ?></p>
                    </div>
                    <?php if (!empty($artifact['user_phone'])): ?>
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Telefon:</strong></p>
                        <p class="text-muted"><?= htmlspecialchars($artifact['user_phone']) ?></p>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($artifact['agreement_email'])): ?>
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Avtalskopia skickad till:</strong></p>
                        <p class="text-muted"><?= htmlspecialchars($artifact['agreement_email']) ?></p>
                    </div>
                    <?php endif; ?>
                </div>

                <hr>

                <!-- Signeringsdetaljer -->
                <div class="row mb-3">
                    <div class="col-12">
                        <h6 class="text-muted text-uppercase small fw-bold mb-3">
                            <i class="bi bi-clock-history me-1"></i>Signeringsdetaljer
                        </h6>
                    </div>
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Signerat:</strong></p>
                        <p class="text-muted"><?= date('Y-m-d H:i:s', strtotime($artifact['signed_at'])) ?></p>
                    </div>
                    <div class="col-md-6">
                        <p class="mb-1"><strong>IP-adress:</strong></p>
                        <p class="text-muted"><code><?= htmlspecialchars($artifact['ip_address']) ?></code></p>
                    </div>
                    <?php if (!empty($artifact['pdf_hash'])): ?>
                    <div class="col-md-12">
                        <p class="mb-1"><strong>PDF SHA-256:</strong></p>
                        <p class="text-muted"><code style="font-size: 0.8em;"><?= htmlspecialchars($artifact['pdf_hash']) ?></code></p>
                    </div>
                    <?php endif; ?>
                </div>

                <?php if (!empty($artifact['certification_text'])): ?>
                <hr>
                <div class="row">
                    <div class="col-12">
                        <h6 class="text-muted text-uppercase small fw-bold mb-3">
                            <i class="bi bi-patch-check me-1"></i>Intygande
                        </h6>
                        <div class="alert alert-light border">
                            <em><?= htmlspecialchars($artifact['certification_text']) ?></em>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer d-flex justify-content-between">
                <form method="POST" action="domains.php<?= $showOnlyWithUsers ? '?filter=with_users' : '' ?>" class="d-inline"
                      onsubmit="return confirm('Är du säker på att du vill avmarkera PUB-avtalet för <?= htmlspecialchars($domain) ?>? Signeringsartefakten sparas kvar i databasen.');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="update_pub">
                    <input type="hidden" name="domain" value="<?= htmlspecialchars($domain) ?>">
                    <input type="hidden" name="has_pub" value="0">
                    <button type="submit" class="btn btn-outline-danger btn-sm">
                        <i class="bi bi-x-circle me-1"></i>Avmarkera PUB-avtal
                    </button>
                </form>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Stäng</button>
            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>

<?php
// Inkludera footer
require_once 'include/footer.php';
?>
