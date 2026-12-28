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

// Kontrollera om användaren är inloggad
if (!isLoggedIn()) {
    redirect('../index.php');
    exit;
}

// Hämta aktuell användares information
$currentUser = queryOne("SELECT id, email, role, is_admin, is_editor, is_viewer FROM " . DB_DATABASE . ".users WHERE id = ?", [$_SESSION['user_id']]);
$currentUserDomain = substr(strrchr($currentUser['email'], "@"), 1);
$isSuperAdmin = $currentUser['role'] === 'super_admin';
$isCurrentUserAdmin = $currentUser['is_admin'] == 1;
// Läsbehörig får se användarlistan inom sitt domänscope men inte ändra något.
// $canManageUsers grindar varje skrivande åtgärd och varje knapp nedan.
$isViewer = $currentUser['is_viewer'] == 1;
$canManageUsers = $isSuperAdmin || $isCurrentUserAdmin;

// Scope: huvuddomän-admins får hantera användare på alla orgens domäner;
// sub-domän-admins bara sin egen domän. Begränsar både listning och
// behörighetscheckar för actions nedan.
$adminScopeDomains = getEffectiveOrgScopeDomains($currentUser['email']);

// Valfritt filter på den inloggades egna org-taggar — samma kontroll som på
// statistiksidorna, så att en chef kan begränsa listan till sin avdelning.
$orgTagFilter = getOrgTagFilter($currentUser['id']);
$availableOrgTags = $orgTagFilter['available'];
$selectedOrgTags = $orgTagFilter['selected'];
$orgTagFilterQs = buildOrgTagFilterQuery($selectedOrgTags);
$orgTagClauseUsers = buildOrgTagFilterClause($selectedOrgTags, 'u.id');

// Kontrollera att användaren har behörighet att se användarsidan
if (!$canManageUsers && !$isViewer) {
    $_SESSION['message'] = 'Du har inte behörighet att hantera användare.';
    $_SESSION['message_type'] = 'danger';
    header('Location: index.php');
    exit;
}

// Alla skrivande åtgärder kräver hanteringsrätt. Grinden ligger här, före
// varje enskild action-hanterare, så att en läsbehörig inte kan nå dem genom
// att posta formulärdata direkt — knapparna döljs i vyn, men det är inte skyddet.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$canManageUsers) {
    $_SESSION['message'] = 'Din behörighet är läsande. Du kan inte ändra användare.';
    $_SESSION['message_type'] = 'danger';
    header('Location: users.php');
    exit;
}

// Alla ändringar kräver giltig CSRF-token. Rollväxlingarna (toggle_admin/editor/viewer)
// saknade kontrollen, så en annan webbplats kunde ändra roller via en inloggad admin
// (ärende 770, 2026-10-13). Formulären skickar redan med token.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !validateCsrfToken($_POST['csrf_token'] ?? '')) {
    $_SESSION['message'] = 'Ogiltig säkerhetstoken. Försök igen.';
    $_SESSION['message_type'] = 'danger';
    header('Location: users.php');
    exit;
}

// En vanlig administratör får aldrig ändra eller radera en superadministratör.
// Knappen döljs i listan, men handlarna nedan kontrollerade bara domänen
// (säkerhetsgranskning 2026-12-28, fynd 6). Gäller alla åtgärder med user_id.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isSuperAdmin && isset($_POST['user_id'])) {
    $malRoll = queryOne("SELECT role FROM " . DB_DATABASE . ".users WHERE id = ?", [(int)$_POST['user_id']]);
    if (($malRoll['role'] ?? '') === 'super_admin') {
        $_SESSION['message'] = 'Du kan inte ändra eller radera en superadministratör.';
        $_SESSION['message_type'] = 'danger';
        header('Location: users.php');
        exit;
    }
}

// Sidtitel sätts senare efter domänfilter har hanterats

// Hantera radering av användare (SECURITY FIX: Changed from GET to POST with CSRF validation)
if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['action']) && $_POST['action'] === 'delete_user' &&
    isset($_POST['user_id'])) {

    // Validera CSRF-token
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $_SESSION['message'] = 'Ogiltig säkerhetstoken. Försök igen.';
        $_SESSION['message_type'] = 'danger';
        header('Location: users.php');
        exit;
    }

    $userId = (int)$_POST['user_id'];

    // Förhindra att användaren raderar sig själv
    if ($userId === (int)$_SESSION['user_id']) {
        $_SESSION['message'] = 'Du kan inte radera ditt eget konto.';
        $_SESSION['message_type'] = 'danger';
        header('Location: users.php');
        exit;
    }

    // Hämta användarens e-postadress innan radering
    $targetUser = queryOne("SELECT email FROM " . DB_DATABASE . ".users WHERE id = ?", [$userId]);
    $userEmail = $targetUser['email'] ?? 'Okänd e-post';
    $targetUserDomain = $targetUser ? substr(strrchr($targetUser['email'], "@"), 1) : '';

    // Kontrollera behörighet: Superadmin kan radera alla, Admin kan radera inom sin domän
    if (!$isSuperAdmin && !in_array($targetUserDomain, $adminScopeDomains, true)) {
        $_SESSION['message'] = "Du kan endast radera användare i din egen organisation.";
        $_SESSION['message_type'] = "danger";
        header('Location: users.php');
        exit;
    }

    // Raderingen görs av deleteUserCompletely() i include/functions.php — samma
    // funktion som synk-API:ets "delete"-flagga använder. Tidigare fanns logiken
    // bara här, och den hann missa quiz_answers.
    $deleteResult = deleteUserCompletely($userId);

    if ($deleteResult['success']) {
        logActivity($_SESSION['user_email'], "Raderade användare med ID: " . $userId . " (E-post: " . $userEmail . ")");

        $_SESSION['message'] = "Användaren och tillhörande framsteg har raderats.";
        $_SESSION['message_type'] = "success";
    } else {
        $_SESSION['message'] = "Ett fel uppstod vid radering av användaren.";
        $_SESSION['message_type'] = "danger";
    }

    // Omdirigera för att undvika omladdningsproblem
    header('Location: users.php');
    exit;
}

// Hantera ändring av admin-status
if (isset($_POST['action']) && $_POST['action'] === 'toggle_admin' && isset($_POST['user_id'])) {
    $userId = (int)$_POST['user_id'];
    $isAdmin = (int)$_POST['is_admin'];

    // Hämta målutbytarens domän för att kontrollera behörighet
    $targetUser = queryOne("SELECT email FROM " . DB_DATABASE . ".users WHERE id = ?", [$userId]);
    $targetUserDomain = $targetUser ? substr(strrchr($targetUser['email'], "@"), 1) : '';

    // Kontrollera behörighet: Superadmin kan ändra alla, Admin kan ändra inom sin domän
    if (!$isSuperAdmin && !in_array($targetUserDomain, $adminScopeDomains, true)) {
        $_SESSION['message'] = "Du kan endast ändra admin-status för användare i din egen organisation.";
        $_SESSION['message_type'] = "danger";
        header('Location: users.php');
        exit;
    }

    try {
        execute("UPDATE " . DB_DATABASE . ".users SET is_admin = ? WHERE id = ?", [$isAdmin, $userId]);

        // Logga ändringen
        logActivity($_SESSION['user_email'], "Ändrade admin-status för användare med ID: " . $userId . " till " . ($isAdmin ? "admin" : "icke-admin"));

        // Skicka e-postnotifikation till användaren
        $notificationSent = sendPermissionChangeNotification(
            $targetUser['email'],
            'admin',
            (bool)$isAdmin,
            $_SESSION['user_email']
        );

        if ($notificationSent) {
            $_SESSION['message'] = "Användarens admin-status har uppdaterats och en notifikation har skickats.";
        } else {
            $_SESSION['message'] = "Användarens admin-status har uppdaterats, men e-postnotifikationen kunde inte skickas.";
        }
        $_SESSION['message_type'] = "success";
    } catch (Exception $e) {
        $_SESSION['message'] = "Ett fel uppstod vid uppdatering av admin-status: " . $e->getMessage();
        $_SESSION['message_type'] = "danger";
    }

    // Omdirigera för att undvika omladdningsproblem
    header('Location: users.php');
    exit;
}

// Hantera ändring av redaktör-status
if (isset($_POST['action']) && $_POST['action'] === 'toggle_editor' && isset($_POST['user_id'])) {
    $userId = (int)$_POST['user_id'];
    $isEditor = (int)$_POST['is_editor'];

    // Hämta målutbytarens domän för att kontrollera behörighet
    $targetUser = queryOne("SELECT email FROM " . DB_DATABASE . ".users WHERE id = ?", [$userId]);
    $targetUserDomain = $targetUser ? substr(strrchr($targetUser['email'], "@"), 1) : '';

    // Kontrollera behörighet: Superadmin kan ändra alla, Admin kan ändra inom sin domän
    if (!$isSuperAdmin && !in_array($targetUserDomain, $adminScopeDomains, true)) {
        $_SESSION['message'] = "Du kan endast ändra redaktör-status för användare i din egen organisation.";
        $_SESSION['message_type'] = "danger";
        header('Location: users.php');
        exit;
    }

    try {
        execute("UPDATE " . DB_DATABASE . ".users SET is_editor = ? WHERE id = ?", [$isEditor, $userId]);

        // Logga ändringen
        logActivity($_SESSION['user_email'], "Ändrade redaktör-status för användare med ID: " . $userId . " till " . ($isEditor ? "redaktör" : "icke-redaktör"));

        // Skicka e-postnotifikation till användaren
        $notificationSent = sendPermissionChangeNotification(
            $targetUser['email'],
            'editor',
            (bool)$isEditor,
            $_SESSION['user_email']
        );

        if ($notificationSent) {
            $_SESSION['message'] = "Användarens redaktör-status har uppdaterats och en notifikation har skickats.";
        } else {
            $_SESSION['message'] = "Användarens redaktör-status har uppdaterats, men e-postnotifikationen kunde inte skickas.";
        }
        $_SESSION['message_type'] = "success";
    } catch (Exception $e) {
        $_SESSION['message'] = "Ett fel uppstod vid uppdatering av redaktör-status: " . $e->getMessage();
        $_SESSION['message_type'] = "danger";
    }

    // Omdirigera för att undvika omladdningsproblem
    header('Location: users.php');
    exit;
}

// Hantera ändring av läsbehörig-status
if (isset($_POST['action']) && $_POST['action'] === 'toggle_viewer' && isset($_POST['user_id'])) {
    $userId = (int)$_POST['user_id'];
    $newIsViewer = (int)$_POST['is_viewer'];

    $targetUser = queryOne("SELECT email FROM " . DB_DATABASE . ".users WHERE id = ?", [$userId]);
    $targetUserDomain = $targetUser ? substr(strrchr($targetUser['email'], "@"), 1) : '';

    // Samma domängräns som för admin- och redaktörsrollen: superadmin kan ändra
    // alla, en admin bara inom sin organisations domäner.
    if (!$isSuperAdmin && !in_array($targetUserDomain, $adminScopeDomains, true)) {
        $_SESSION['message'] = "Du kan endast ändra läsbehörighet för användare i din egen organisation.";
        $_SESSION['message_type'] = "danger";
        header('Location: users.php');
        exit;
    }

    try {
        execute("UPDATE " . DB_DATABASE . ".users SET is_viewer = ? WHERE id = ?", [$newIsViewer, $userId]);

        logActivity($_SESSION['user_email'], "Ändrade läsbehörig-status för användare med ID: " . $userId . " till " . ($newIsViewer ? "läsbehörig" : "icke-läsbehörig"));

        $notificationSent = sendPermissionChangeNotification(
            $targetUser['email'],
            'viewer',
            (bool)$newIsViewer,
            $_SESSION['user_email']
        );

        $_SESSION['message'] = $notificationSent
            ? "Användarens läsbehörighet har uppdaterats och en notifikation har skickats."
            : "Användarens läsbehörighet har uppdaterats, men e-postnotifikationen kunde inte skickas.";
        $_SESSION['message_type'] = "success";
    } catch (Exception $e) {
        $_SESSION['message'] = "Ett fel uppstod vid uppdatering av läsbehörighet: " . $e->getMessage();
        $_SESSION['message_type'] = "danger";
    }

    header('Location: users.php');
    exit;
}

// Hantera organisationstaggar på en befintlig användare.
// Taggar kunde tidigare bara sättas via en synk. En admin som ville rätta
// avdelningen för EN person fick köra om hela organisationens synk, vilket är
// både omständligt och riskabelt — en synk rör alla konton, inte ett.
if (isset($_POST['action']) && $_POST['action'] === 'set_org_tags' && isset($_POST['user_id'])) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $_SESSION['message'] = 'Ogiltig CSRF-token. Försök igen.';
        $_SESSION['message_type'] = 'danger';
        header('Location: users.php');
        exit;
    }

    $userId = (int)$_POST['user_id'];
    $targetUser = queryOne("SELECT email FROM " . DB_DATABASE . ".users WHERE id = ?", [$userId]);
    $targetUserDomain = $targetUser ? substr(strrchr($targetUser['email'], "@"), 1) : '';

    // Samma domängräns som för rolländringar: en admin råder bara över sin
    // organisations domäner.
    if (!$targetUser || (!$isSuperAdmin && !in_array($targetUserDomain, $adminScopeDomains, true))) {
        $_SESSION['message'] = 'Du kan endast ändra org-taggar för användare i din egen organisation.';
        $_SESSION['message_type'] = 'danger';
        header('Location: users.php');
        exit;
    }

    try {
        $utfall = setUserOrgTags($userId, $_POST['org_tags'] ?? '');
        logActivity($_SESSION['user_email'], 'Ändrade org-taggar för ' . $targetUser['email'] . ': '
            . (empty($utfall['taggar']) ? '(inga)' : implode(', ', $utfall['taggar'])));

        $_SESSION['message'] = empty($utfall['taggar'])
            ? 'Org-taggarna för ' . htmlspecialchars($targetUser['email']) . ' har tagits bort.'
            : 'Org-taggarna för ' . htmlspecialchars($targetUser['email']) . ' är nu: '
              . htmlspecialchars(implode(', ', $utfall['taggar'])) . '.';
        $_SESSION['message_type'] = 'success';
    } catch (Exception $e) {
        $_SESSION['message'] = 'Ett fel uppstod vid uppdatering av org-taggar: ' . $e->getMessage();
        $_SESSION['message_type'] = 'danger';
    }

    header('Location: users.php' . ($orgTagFilterQs ? '?' . ltrim($orgTagFilterQs, '&') : ''));
    exit;
}

// Hantera skapande av ny användare
if (isset($_POST['action']) && $_POST['action'] === 'create_user') {
    $inputValue = trim($_POST['email'] ?? '');

    // För icke-superadmins: bygg e-postadressen från användarnamn + domän.
    // När adminens domän tillhör en organisation med flera domäner får adminen
    // välja vilken av orgens domäner användaren ska skapas på (POST-fält "domain").
    if (!$isSuperAdmin) {
        // Bestäm vilken domän användaren ska skapas på
        $chosenDomain = trim($_POST['domain'] ?? '');
        if ($chosenDomain === '') {
            $chosenDomain = $currentUserDomain;
        }

        // Validera att vald domän tillhör adminens org-scope (eller är adminens egen)
        if (!in_array($chosenDomain, $adminScopeDomains, true)) {
            $error = 'Du har inte behörighet att skapa användare på domänen ' . htmlspecialchars($chosenDomain) . '.';
        } elseif (strpos($inputValue, '@') !== false) {
            $error = 'Ange endast användarnamnet utan @-tecken. Domänen väljs separat.';
        } elseif (empty($inputValue)) {
            $error = 'Ange ett användarnamn.';
        } elseif (!preg_match('/^[a-zA-Z0-9._-]+$/', $inputValue)) {
            $error = 'Användarnamnet får endast innehålla bokstäver, siffror, punkt, bindestreck och understreck.';
        } else {
            $email = $inputValue . '@' . $chosenDomain;
        }
    } else {
        // Superadmin kan ange full e-postadress
        $email = $inputValue;
        if (!arGiltigEpost($email)) {
            $error = 'Ange en giltig e-postadress.';
        }
    }

    // Om ingen error, fortsätt med att skapa användaren
    if (!isset($error) && isset($email)) {
        // Kontrollera om användaren redan finns
        $existingUser = queryOne("SELECT * FROM " . DB_DATABASE . ".users WHERE email = ?", [$email]);

        if ($existingUser) {
            $error = 'En användare med e-postadressen ' . htmlspecialchars($email) . ' finns redan.';
        } else {
            // Skapa användaren automatiskt med endast de kolumner som finns i tabellen
            $newUserId = execute("INSERT INTO " . DB_DATABASE . ".users (email, created_at)
                     VALUES (?, NOW())",
                     [$email]);

            // Org-taggar direkt vid skapandet. Tolkas med samma funktion som
            // synken använder, så "Kommun/Förvaltning/Avdelning" betyder samma
            // sak oavsett om kontot kom in via adminvyn eller via API:et.
            $newOrgTags = trim($_POST['org_tags'] ?? '');
            if ($newUserId && $newOrgTags !== '') {
                setUserOrgTags((int)$newUserId, $newOrgTags);
            }

            // Säkerställ att domänen/orgen har en AI-kvotrad så den syns i UI:t
            require_once '../include/ai_quota.php';
            $newScope = getAiScopeForEmail($email);
            ensureAiQuotaRow($newScope['organization_id'], $newScope['domain']);

            // Logga skapandet av användaren
            logActivity($_SESSION['user_email'], "Skapade ny användare: " . $email);

            $_SESSION['message'] = 'Användaren ' . htmlspecialchars($email) . ' har skapats.';
            $_SESSION['message_type'] = 'success';
            header('Location: users.php');
            exit;
        }
    }
}

// För superadmin: hämta alla unika domäner och hantera domänfilter
$availableDomains = [];
$selectedDomain = '';

if ($isSuperAdmin) {
    // Hämta alla unika domäner från användare
    $domainResults = queryAll("
        SELECT DISTINCT SUBSTRING_INDEX(email, '@', -1) as domain
        FROM " . DB_DATABASE . ".users
        ORDER BY domain ASC
    ");
    $availableDomains = array_column($domainResults, 'domain');

    // Kontrollera om en domän är vald via GET-parameter
    if (isset($_GET['domain']) && $_GET['domain'] !== '') {
        $selectedDomain = $_GET['domain'];
        // Validera att domänen finns
        if (!in_array($selectedDomain, $availableDomains)) {
            $selectedDomain = '';
        }
    }
}

// Bestäm vilken domän som ska användas för filtrering.
// För superadmin styrs scopet av den valda domänen i dropdownen (per-domän, oförändrat).
// För vanlig admin används orgens samtliga domäner (gruppering via organization_domains).
if ($isSuperAdmin) {
    $filterDomains = !empty($selectedDomain) ? [$selectedDomain] : [];
} else {
    $filterDomains = $adminScopeDomains;
}

// Hämta det totala antalet lektioner för organisationen
if ($isSuperAdmin && empty($selectedDomain)) {
    $totalLessonsInSystem = queryOne("SELECT COUNT(*) as count FROM " . DB_DATABASE . ".lessons")['count'] ?? 0;
} else {
    $lessonCourseClause = buildDomainInClause($filterDomains, 'c.organization_domain');
    $totalLessonsInSystem = queryOne(
        "SELECT COUNT(*) as count FROM " . DB_DATABASE . ".lessons l
         JOIN " . DB_DATABASE . ".courses c ON l.course_id = c.id
         WHERE {$lessonCourseClause['fragment']}",
        $lessonCourseClause['params']
    )['count'] ?? 0;
}

// Synk-filter
$syncFilter = $_GET['sync'] ?? '';

// Bygg WHERE-villkor för synk-filter
$syncWhere = '';
$syncParams = [];
if ($syncFilter === 'synced') {
    $syncWhere = ' AND u.is_synced = 1';
} elseif ($syncFilter === 'inactive') {
    $syncWhere = ' AND u.is_synced = 1 AND u.sync_status = \'inactive\'';
}

// Hämta användare med statistik - filtrera på organisation om inte superadmin
if ($isSuperAdmin && empty($selectedDomain)) {
    // Superadmin utan filter: visa alla, sortera på domän sedan e-post
    $users = queryAll("
        SELECT u.*,
               COUNT(p.id) as completed_lessons,
               SUBSTRING_INDEX(u.email, '@', -1) as user_domain,
               (SELECT GROUP_CONCAT(uot.tag ORDER BY uot.tag SEPARATOR ', ')
                FROM " . DB_DATABASE . ".user_org_tags uot WHERE uot.user_id = u.id) as org_tags
        FROM " . DB_DATABASE . ".users u
        LEFT JOIN " . DB_DATABASE . ".progress p ON u.id = p.user_id AND p.status = 'completed'
        WHERE {$orgTagClauseUsers['fragment']} $syncWhere
        GROUP BY u.id
        ORDER BY user_domain ASC, u.email ASC
    ", $orgTagClauseUsers['params']);
} elseif ($isSuperAdmin && !empty($selectedDomain)) {
    // Superadmin med domänfilter
    $users = queryAll("
        SELECT u.*,
               COUNT(p.id) as completed_lessons,
               SUBSTRING_INDEX(u.email, '@', -1) as user_domain,
               (SELECT GROUP_CONCAT(uot.tag ORDER BY uot.tag SEPARATOR ', ')
                FROM " . DB_DATABASE . ".user_org_tags uot WHERE uot.user_id = u.id) as org_tags
        FROM " . DB_DATABASE . ".users u
        LEFT JOIN " . DB_DATABASE . ".progress p ON u.id = p.user_id AND p.status = 'completed'
        WHERE u.email LIKE ? AND {$orgTagClauseUsers['fragment']} $syncWhere
        GROUP BY u.id
        ORDER BY user_domain ASC, u.email ASC
    ", array_merge(['%@' . $selectedDomain], $orgTagClauseUsers['params']));
} else {
    // Vanlig admin: filtrera på alla domäner i orgen, sortera på domän + e-post
    $userEmailClause = combineSqlClauses(
        buildEmailDomainInClause($filterDomains, 'u.email'),
        $orgTagClauseUsers
    );
    $users = queryAll("
        SELECT u.*,
               COUNT(p.id) as completed_lessons,
               SUBSTRING_INDEX(u.email, '@', -1) as user_domain,
               (SELECT GROUP_CONCAT(uot.tag ORDER BY uot.tag SEPARATOR ', ')
                FROM " . DB_DATABASE . ".user_org_tags uot WHERE uot.user_id = u.id) as org_tags
        FROM " . DB_DATABASE . ".users u
        LEFT JOIN " . DB_DATABASE . ".progress p ON u.id = p.user_id AND p.status = 'completed'
        WHERE {$userEmailClause['fragment']} $syncWhere
        GROUP BY u.id
        ORDER BY user_domain ASC, u.email ASC
    ", $userEmailClause['params']);
}

// Sätt sidtitel baserat på vald domän
if ($isSuperAdmin) {
    if (!empty($selectedDomain)) {
        $page_title = 'Användarhantering - ' . $selectedDomain;
    } else {
        $page_title = 'Användarhantering (alla organisationer)';
    }
} else {
    $page_title = 'Användarhantering - ' . $currentUserDomain;
}

// Inkludera header
require_once 'include/header.php';
?>

<div class="container-fluid">
    <?php if (isset($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= $error ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Stäng"></button>
    </div>
    <?php endif; ?>
    <div class="row">
        <div class="col-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <h6 class="m-0 font-weight-bold text-muted me-3">Användare <span class="badge bg-secondary"><?= count($users) ?></span></h6>
                        <?php if ($canManageUsers): ?>
                        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addUserModal">
                            + Användare
                        </button>
                        <?php endif; ?>
                        <a href="export_users.php?<?= $isSuperAdmin && !empty($selectedDomain) ? 'domain=' . urlencode($selectedDomain) : '' ?><?= !empty($syncFilter) ? ($isSuperAdmin && !empty($selectedDomain) ? '&' : '') . 'sync=' . urlencode($syncFilter) : '' ?><?= $orgTagFilterQs ?>"
                           class="btn btn-outline-success btn-sm">
                            <i class="bi bi-download me-1"></i>Exportera CSV
                        </a>
                    </div>
                    <div class="d-flex align-items-center gap-3 flex-wrap">
                        <?php if ($isSuperAdmin && count($availableDomains) > 0): ?>
                        <div class="d-flex align-items-center">
                            <label for="domainFilter" class="me-2 text-muted small text-nowrap">Domän:</label>
                            <select id="domainFilter" class="form-select form-select-sm" style="width: 200px;" onchange="filterByDomain(this.value)">
                                <option value="">Alla domäner (<?= count($availableDomains) ?>)</option>
                                <?php foreach ($availableDomains as $domain): ?>
                                <option value="<?= htmlspecialchars($domain) ?>" <?= $selectedDomain === $domain ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($domain) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        <div class="d-flex align-items-center">
                            <label for="syncFilter" class="me-2 text-muted small text-nowrap">Synk:</label>
                            <select id="syncFilter" class="form-select form-select-sm" style="width: 170px;" onchange="filterBySync(this.value)">
                                <option value="" <?= $syncFilter === '' ? 'selected' : '' ?>>Alla användare</option>
                                <option value="synced" <?= $syncFilter === 'synced' ? 'selected' : '' ?>>Synkade</option>
                                <option value="inactive" <?= $syncFilter === 'inactive' ? 'selected' : '' ?>>Inaktiva i synk</option>
                            </select>
                        </div>
                        <?php if (!empty($availableOrgTags)): ?>
                        <form method="GET" class="mb-0">
                            <?php if ($isSuperAdmin && !empty($selectedDomain)): ?>
                            <input type="hidden" name="domain" value="<?= htmlspecialchars($selectedDomain) ?>">
                            <?php endif; ?>
                            <?php if (!empty($syncFilter)): ?>
                            <input type="hidden" name="sync" value="<?= htmlspecialchars($syncFilter) ?>">
                            <?php endif; ?>
                            <div class="dropdown">
                                <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" title="Filtrera på din organisationstillhörighet">
                                    <i class="bi bi-diagram-3 me-1"></i><?= empty($selectedOrgTags) ? 'Hela domänen' : (count($selectedOrgTags) . ' valda') ?>
                                </button>
                                <div class="dropdown-menu dropdown-menu-end p-2" style="min-width: 260px; max-height: 320px; overflow:auto;">
                                    <div class="small text-muted px-1 mb-1">Visa endast användare i din organisationsdel:</div>
                                    <?php foreach ($availableOrgTags as $t): ?>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="org_tags[]" value="<?= htmlspecialchars($t) ?>" id="utagf_<?= md5($t) ?>" <?= in_array($t, $selectedOrgTags, true) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="utagf_<?= md5($t) ?>"><?= htmlspecialchars($t) ?></label>
                                    </div>
                                    <?php endforeach; ?>
                                    <div class="d-flex gap-2 mt-2 border-top pt-2">
                                        <button type="submit" class="btn btn-primary btn-sm flex-fill">Tillämpa</button>
                                        <a href="users.php" class="btn btn-outline-secondary btn-sm">Rensa</a>
                                    </div>
                                </div>
                            </div>
                        </form>
                        <?php endif; ?>
                        <div class="input-group" style="width: 250px;">
                            <span class="input-group-text bg-light border-0">
                                <i class="bi bi-search"></i>
                            </span>
                            <input type="text" id="emailFilter" class="form-control bg-light border-0 small" placeholder="Filtrera e-post..." aria-label="Sök">
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>E-post</th>
                                    <th>Verifierad</th>
                                    <th>Roll</th>
                                    <th>Org-taggar</th>
                                    <th>Admin</th>
                                    <th>Redaktör</th>
                                    <th>Läsbehörig</th>
                                    <th>Framsteg</th>
                                    <th>Åtgärder</th>
                                </tr>
                            </thead>
                            <tbody id="userTableBody">
                                <?php if (count($users) > 0): ?>
                                    <?php foreach ($users as $user): ?>
                                        <tr class="user-row" data-email="<?= htmlspecialchars(strtolower($user['email'])) ?>" data-id="<?= $user['id'] ?>">
                                            <td>
                                                <?= htmlspecialchars($user['email']) ?>
                                                <?php if (!empty($user['is_synced'])): ?>
                                                    <i class="bi bi-arrow-repeat text-primary ms-1" title="Synkad användare"></i>
                                                    <?php if (($user['sync_status'] ?? 'active') === 'active'): ?>
                                                        <span class="badge bg-success ms-1" style="font-size: 0.65em;">Aktiv i synk</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-warning text-dark ms-1" style="font-size: 0.65em;">Ej i senaste synk</span>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($user['verified_at']): ?>
                                                    <span class="badge bg-success">Ja</span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning">Nej</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php
                                                $roleLabels = [
                                                    'super_admin' => ['text' => 'Superadmin', 'class' => 'bg-danger'],
                                                    'admin' => ['text' => 'Admin', 'class' => 'bg-primary'],
                                                    'teacher' => ['text' => 'Redaktör', 'class' => 'bg-info'],
                                                    'student' => ['text' => 'Användare', 'class' => 'bg-secondary'] // lagrat värde, visas som Användare
                                                ];
                                                $role = $user['role'] ?? 'student';
                                                $roleInfo = $roleLabels[$role] ?? $roleLabels['student'];
                                                ?>
                                                <span class="badge <?= $roleInfo['class'] ?>"><?= $roleInfo['text'] ?></span>
                                            </td>
                                            <td>
                                                <?php if (!empty($user['org_tags'])):
                                                    $tags = explode(', ', $user['org_tags']);
                                                    foreach ($tags as $tag): ?>
                                                    <span class="badge bg-light text-dark border me-1 mb-1" style="font-size: 0.75em;"><?= htmlspecialchars($tag) ?></span>
                                                    <?php endforeach;
                                                else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                                <?php if ($canManageUsers && ($isSuperAdmin || in_array($user['user_domain'], $adminScopeDomains, true))): ?>
                                                <button type="button" class="btn btn-link btn-sm p-0 ms-1 align-baseline org-tag-edit"
                                                        style="font-size: 0.8em;"
                                                        data-id="<?= (int)$user['id'] ?>"
                                                        data-email="<?= htmlspecialchars($user['email']) ?>"
                                                        data-tags="<?= htmlspecialchars(str_replace(', ', '/', $user['org_tags'] ?? '')) ?>"
                                                        title="Ändra org-taggar">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php
                                                // Visa admin-knapp endast om:
                                                // - Superadmin kan ändra alla (förutom andra superadmins)
                                                // - Admin kan ändra användare i sin organisation (förutom superadmins)
                                                $targetIsSuperAdmin = ($user['role'] ?? '') === 'super_admin';
                                                $canToggleAdmin = $isSuperAdmin || ($isCurrentUserAdmin && !$targetIsSuperAdmin);
                                                ?>
                                                <?php if ($canToggleAdmin): ?>
                                                <form method="post" class="d-inline" onsubmit="return confirm('Är du säker på att du vill ändra admin-status för denna användare?');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="action" value="toggle_admin">
                                                    <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                                    <input type="hidden" name="is_admin" value="<?= $user['is_admin'] ? '0' : '1' ?>">
                                                    <button type="submit" class="btn btn-sm <?= $user['is_admin'] ? 'btn-success' : 'btn-secondary' ?>">
                                                        <i class="bi <?= $user['is_admin'] ? 'bi-check-circle-fill' : 'bi-circle' ?>"></i>
                                                        <?= $user['is_admin'] ? 'Admin' : 'Ej admin' ?>
                                                    </button>
                                                </form>
                                                <?php else: ?>
                                                <span class="badge <?= $user['is_admin'] ? 'bg-success' : 'bg-secondary' ?>">
                                                    <?= $user['is_admin'] ? 'Admin' : 'Ej admin' ?>
                                                </span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($canToggleAdmin): ?>
                                                <form method="post" class="d-inline" onsubmit="return confirm('Är du säker på att du vill ändra redaktör-status för denna användare?');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="action" value="toggle_editor">
                                                    <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                                    <input type="hidden" name="is_editor" value="<?= $user['is_editor'] ? '0' : '1' ?>">
                                                    <button type="submit" class="btn btn-sm <?= $user['is_editor'] ? 'btn-success' : 'btn-secondary' ?>">
                                                        <i class="bi <?= $user['is_editor'] ? 'bi-check-circle-fill' : 'bi-circle' ?>"></i>
                                                        <?= $user['is_editor'] ? 'Redaktör' : 'Ej redaktör' ?>
                                                    </button>
                                                </form>
                                                <?php else: ?>
                                                <span class="badge <?= $user['is_editor'] ? 'bg-success' : 'bg-secondary' ?>">
                                                    <?= $user['is_editor'] ? 'Redaktör' : 'Ej redaktör' ?>
                                                </span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($canToggleAdmin): ?>
                                                <form method="post" class="d-inline" onsubmit="return confirm('Är du säker på att du vill ändra läsbehörighet för denna användare?');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="action" value="toggle_viewer">
                                                    <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                                    <input type="hidden" name="is_viewer" value="<?= $user['is_viewer'] ? '0' : '1' ?>">
                                                    <button type="submit" class="btn btn-sm <?= $user['is_viewer'] ? 'btn-success' : 'btn-secondary' ?>"
                                                            title="Läsbehörig ser statistik, diplom och användare i sin organisation, men kan inte ändra något">
                                                        <i class="bi <?= $user['is_viewer'] ? 'bi-check-circle-fill' : 'bi-circle' ?>"></i>
                                                        <?= $user['is_viewer'] ? 'Läsbehörig' : 'Ej läsbehörig' ?>
                                                    </button>
                                                </form>
                                                <?php else: ?>
                                                <span class="badge <?= $user['is_viewer'] ? 'bg-success' : 'bg-secondary' ?>">
                                                    <?= $user['is_viewer'] ? 'Läsbehörig' : 'Ej läsbehörig' ?>
                                                </span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php
                                                $completedLessons = $user['completed_lessons'] ?? 0;
                                                $progressPercent = $totalLessonsInSystem > 0 ? round(($completedLessons / $totalLessonsInSystem) * 100) : 0;
                                                ?>
                                                <div class="progress" style="height: 20px;">
                                                    <div class="progress-bar bg-success" role="progressbar" 
                                                         style="width: <?= $progressPercent ?>%;"
                                                         aria-valuenow="<?= $progressPercent ?>" 
                                                         aria-valuemin="0" 
                                                         aria-valuemax="100">
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <?php if ($isSuperAdmin && !$targetIsSuperAdmin && $user['id'] !== $currentUser['id']): ?>
                                                <form method="post" action="impersonate.php" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-primary"
                                                            title="Visa sidan som den här användaren ser den">
                                                        <i class="bi bi-eye"></i>
                                                        <span class="d-none d-lg-inline">Visa som</span>
                                                    </button>
                                                </form>
                                                <?php endif; ?>
                                                <?php if ($canToggleAdmin && $user['id'] !== $currentUser['id']): ?>
                                                <button type="button" class="btn btn-sm btn-danger delete-user"
                                                        data-id="<?= $user['id'] ?>"
                                                        data-email="<?= htmlspecialchars($user['email']) ?>">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="9" class="text-center">Inga användare hittades</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal för att lägga till användare. Renderas inte alls för läsbehöriga:
     serverns POST-grind stoppar dem ändå, men ett dolt formulär i DOM:en är
     bara förvirrande. -->
<?php if ($canManageUsers): ?>
<div class="modal fade" id="addUserModal" tabindex="-1" aria-labelledby="addUserModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="addUserModalLabel">Lägg till ny användare</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Stäng"></button>
            </div>
            <form method="post" action="">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                <div class="modal-body">
                    <input type="hidden" name="action" value="create_user">
                    <?php if ($isSuperAdmin): ?>
                    <div class="mb-3">
                        <label for="email" class="form-label">E-postadress</label>
                        <input type="email" class="form-control" id="email" name="email" placeholder="namn@domän.se" required>
                        <div class="form-text">Som superadmin kan du skapa användare för alla organisationer.</div>
                    </div>
                    <?php elseif (count($adminScopeDomains) > 1): ?>
                    <!-- Admin för en organisation med flera domäner: välj domän -->
                    <div class="mb-3">
                        <label for="email" class="form-label">Användarnamn</label>
                        <div class="input-group">
                            <input type="text" class="form-control" id="email" name="email" placeholder="fornamn.efternamn" required pattern="[a-zA-Z0-9._-]+">
                            <span class="input-group-text">@</span>
                            <select class="form-select" name="domain" id="create_user_domain" required style="max-width: 220px;">
                                <?php foreach ($adminScopeDomains as $scopeDomain): ?>
                                <option value="<?= htmlspecialchars($scopeDomain) ?>" <?= $scopeDomain === $currentUserDomain ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($scopeDomain) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-text">
                            Din organisation har flera domäner. Välj på vilken domän användaren ska skapas.
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="mb-3">
                        <label for="email" class="form-label">Användarnamn</label>
                        <div class="input-group">
                            <input type="text" class="form-control" id="email" name="email" placeholder="fornamn.efternamn" required pattern="[a-zA-Z0-9._-]+">
                            <span class="input-group-text">@<?= htmlspecialchars($currentUserDomain) ?></span>
                        </div>
                        <div class="form-text">
                            Ange endast användarnamnet (delen före @). Domänen <strong><?= htmlspecialchars($currentUserDomain) ?></strong> läggs till automatiskt.
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="mb-3">
                        <label for="create_org_tags" class="form-label">Org-taggar <span class="text-muted fw-normal">(valfritt)</span></label>
                        <input type="text" class="form-control" id="create_org_tags" name="org_tags"
                               placeholder="Kommun/Förvaltning/Avdelning" autocomplete="off">
                        <div class="form-text">
                            Separera nivåerna med snedstreck. Varje nivå blir en egen tagg, och taggarna
                            kan användas för att filtrera statistik och användarlistor.
                            <strong>Obs:</strong> en synk som innehåller fältet <code>organization</code>
                            skriver om taggarna för de användare den omfattar.
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Avbryt</button>
                    <button type="submit" class="btn btn-primary">Skapa användare</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canManageUsers): ?>
<!-- Ändra org-taggar på en befintlig användare. Fältet är samma
     snedstrecksform som synken använder, så en admin som sett API-exemplet
     känner igen sig. -->
<div class="modal fade" id="orgTagModal" tabindex="-1" aria-labelledby="orgTagModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="orgTagModalLabel">Org-taggar</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Stäng"></button>
            </div>
            <form method="post" action="">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="set_org_tags">
                <input type="hidden" name="user_id" id="orgTagUserId" value="">
                <div class="modal-body">
                    <p class="mb-3">Användare: <strong id="orgTagUserEmail"></strong></p>
                    <div class="mb-3">
                        <label for="orgTagInput" class="form-label">Taggar</label>
                        <input type="text" class="form-control" id="orgTagInput" name="org_tags"
                               placeholder="Kommun/Förvaltning/Avdelning" autocomplete="off">
                        <div class="form-text">
                            Separera nivåerna med snedstreck. Varje nivå blir en egen tagg.
                            Töm fältet för att ta bort alla taggar.
                        </div>
                    </div>
                    <div class="alert alert-warning py-2 mb-0" style="font-size: 0.9em;">
                        En synk som innehåller fältet <code>organization</code> skriver om taggarna
                        för de användare den omfattar. Saknas fältet i synken lämnas taggarna orörda.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Avbryt</button>
                    <button type="submit" class="btn btn-primary">Spara taggar</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php
// Hämta CSRF-token för användning i JavaScript
$csrfToken = htmlspecialchars($_SESSION['csrf_token']);
?>
<script>
    // Funktion för att filtrera på synk-status
    function filterBySync(sync) {
        const url = new URL(window.location.href);
        if (sync) {
            url.searchParams.set('sync', sync);
        } else {
            url.searchParams.delete('sync');
        }
        window.location.href = url.toString();
    }

    // Funktion för att filtrera på domän (laddar om sidan med GET-parameter)
    function filterByDomain(domain) {
        const url = new URL(window.location.href);
        if (domain) {
            url.searchParams.set('domain', domain);
        } else {
            url.searchParams.delete('domain');
        }
        window.location.href = url.toString();
    }

    document.addEventListener("DOMContentLoaded", function() {
        // Email filtering functionality
        const emailFilter = document.getElementById("emailFilter");
        const userRows = document.querySelectorAll(".user-row");
        const noResultsRow = document.createElement("tr");
        const userTableBody = document.getElementById("userTableBody");

        noResultsRow.innerHTML = "<td colspan=\"8\" class=\"text-center\">Inga användare matchar filtret</td>";
        noResultsRow.classList.add("no-results");
        noResultsRow.style.display = "none";
        userTableBody.appendChild(noResultsRow);

        emailFilter.addEventListener("keyup", function() {
            const searchTerm = emailFilter.value.toLowerCase().trim();
            let visibleCount = 0;

            userRows.forEach(row => {
                const email = row.getAttribute("data-email");

                if (email.includes(searchTerm)) {
                    row.style.display = "";
                    visibleCount++;
                } else {
                    row.style.display = "none";
                }
            });

            // Show or hide the "no results" message
            if (visibleCount === 0 && userRows.length > 0) {
                noResultsRow.style.display = "";
            } else {
                noResultsRow.style.display = "none";
            }
        });

        // Org-taggar: fyll modalen med användarens nuvarande taggar. Värdet i
        // data-tags är redan omvandlat till snedstrecksform serverside.
        const orgTagModalEl = document.getElementById("orgTagModal");
        if (orgTagModalEl) {
            document.querySelectorAll(".org-tag-edit").forEach(button => {
                button.addEventListener("click", function() {
                    document.getElementById("orgTagUserId").value = this.getAttribute("data-id");
                    document.getElementById("orgTagUserEmail").textContent = this.getAttribute("data-email");
                    document.getElementById("orgTagInput").value = this.getAttribute("data-tags") || "";
                    new bootstrap.Modal(orgTagModalEl).show();
                });
            });
        }

        // Delete user functionality (SECURITY FIX: Use POST with CSRF token)
        const deleteButtons = document.querySelectorAll(".delete-user");
        const csrfToken = "<?= $csrfToken ?>";
        deleteButtons.forEach(button => {
            button.addEventListener("click", function() {
                const userId = this.getAttribute("data-id");
                const userEmail = this.getAttribute("data-email");

                if (confirm("Är du säker på att du vill radera användaren " + userEmail + "? Detta kan inte ångras.")) {
                    // Create and submit a POST form with CSRF token
                    const form = document.createElement("form");
                    form.method = "POST";
                    form.action = "users.php";
                    form.innerHTML = `
                        <input type="hidden" name="action" value="delete_user">
                        <input type="hidden" name="user_id" value="${userId}">
                        <input type="hidden" name="csrf_token" value="${csrfToken}">
                    `;
                    document.body.appendChild(form);
                    form.submit();
                }
            });
        });
    });
</script>
<?php

// Inkludera footer
require_once 'include/footer.php';
