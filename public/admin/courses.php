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

// Include centralized authentication and authorization check
require_once 'include/auth_check.php';

// Sätt sidtitel
$page_title = 'Kurshantering';

// Hämta användarens e-post och domän
$userEmail = $_SESSION['user_email'];
$userDomain = substr(strrchr($userEmail, "@"), 1);

// Hämta användarens rättigheter
$user = queryOne("SELECT id, is_admin, is_editor, role FROM " . DB_DATABASE . ".users WHERE email = ?", [$userEmail]);
$isAdmin = $user && $user['is_admin'] == 1;
$userId = $user['id'] ?? 0;

// SCORM-importen är avstängd i gränssnittet (2026-09-04). Knappen och modalen
// renderas inte för någon; koden ligger kvar tills funktionen utvärderats.
$scormImportAllowed = false;

// Scope: huvuddomän-admins ser alla orgens domäner; sub-domän-admins bara
// sin egen. En kurs är synlig om dess organization_domain finns i scope
// ELLER om den explicit delats med en scope-domän via course_shared_domains.
$scopeDomains = getEffectiveOrgScopeDomains($userEmail);
$courseDomClause = buildDomainInClause($scopeDomains, 'c.organization_domain');
$sharedDomClause = buildDomainInClause($scopeDomains, 'csd.domain');
$visibilityFragment = "(
    {$courseDomClause['fragment']}
    OR EXISTS (
        SELECT 1 FROM " . DB_DATABASE . ".course_shared_domains csd
        WHERE csd.course_id = c.id AND {$sharedDomClause['fragment']}
    )
)";
$visibilityParams = array_merge($courseDomClause['params'], $sharedDomClause['params']);

// Kurser där användaren uttryckligen lagts till som redaktör syns alltid, även
// när kursen tillhör en annan organisation (kursredaktörer över
// organisationsgränser, 2026-10-07).
$assignedEditorFragment = "EXISTS (
    SELECT 1 FROM " . DB_DATABASE . ".course_editors ace
    WHERE ace.course_id = c.id AND ace.email = ?
)";

// Hämta kurser baserat på användarens behörighet
if ($isAdmin) {
    // Administratörer ser kurser i sitt scope (sub-domän: egen domän,
    // huvuddomän: hela orgen) plus delade kurser
    $courses = queryAll("
        SELECT c.*, COUNT(l.id) as lesson_count
        FROM " . DB_DATABASE . ".courses c
        LEFT JOIN " . DB_DATABASE . ".lessons l ON c.id = l.course_id
        WHERE ($visibilityFragment OR $assignedEditorFragment)
        GROUP BY c.id
        ORDER BY c.id ASC
    ", array_merge($visibilityParams, [$userEmail]));
} else {
    // Redaktörer ser kurser de skapat (author_id) ELLER tilldelats redaktörskap för
    $courses = queryAll("
        SELECT DISTINCT c.*, COUNT(l.id) as lesson_count
        FROM " . DB_DATABASE . ".courses c
        LEFT JOIN " . DB_DATABASE . ".lessons l ON c.id = l.course_id
        LEFT JOIN " . DB_DATABASE . ".course_editors ce ON c.id = ce.course_id
        WHERE ($visibilityFragment AND (c.author_id = ? OR ce.email = ?))
           OR $assignedEditorFragment
        GROUP BY c.id
        ORDER BY c.id ASC
    ", array_merge($visibilityParams, [$userId, $userEmail, $userEmail]));
}

// Kurser från en annan organisation där användaren bara är redaktör: markeras
// i listan och får inte kopieras, exporteras eller raderas härifrån. Samma
// regel som isExternalCourseEditor(), men beräknad en gång för hela listan.
$myScopeDomains = getOrgScopeDomains($userEmail);
$myEditorCourseIds = array_map('intval', array_column(
    query("SELECT course_id FROM " . DB_DATABASE . ".course_editors WHERE email = ?", [$userEmail]) ?: [],
    'course_id'
));
$iAmSuperAdmin = ($user['role'] ?? '') === 'super_admin';
$isExternalRow = function (array $c) use ($myScopeDomains, $myEditorCourseIds, $iAmSuperAdmin) {
    return !$iAmSuperAdmin
        && !in_array($c['organization_domain'] ?? '', $myScopeDomains, true)
        && in_array((int)$c['id'], $myEditorCourseIds, true);
};

// Hämta organisationstaggar per kurs
$courseOrgTagsMap = [];
if (!empty($courses)) {
    $allCourseIds = array_column($courses, 'id');
    $placeholders = implode(',', array_fill(0, count($allCourseIds), '?'));
    $allCourseOrgTags = query(
        "SELECT course_id, tag FROM " . DB_DATABASE . ".course_org_tags WHERE course_id IN ($placeholders) ORDER BY tag",
        $allCourseIds
    );
    foreach ($allCourseOrgTags as $cot) {
        $courseOrgTagsMap[$cot['course_id']][] = $cot['tag'];
    }
}

// Lärvägar per kurs — används i raderingsbekräftelsen så att admin ser att
// kursen ingår i ett större upplägg innan den tas bort. En query för hela
// listan (inget N+1).
$courseLearningPathsMap = [];
if (!empty($courses)) {
    $lpCourseIds = array_column($courses, 'id');
    $lpPlaceholders = implode(',', array_fill(0, count($lpCourseIds), '?'));
    $lpRows = query(
        "SELECT lpc.course_id, lp.title
           FROM " . DB_DATABASE . ".learning_path_courses lpc
           JOIN " . DB_DATABASE . ".learning_paths lp ON lp.id = lpc.learning_path_id
          WHERE lpc.course_id IN ($lpPlaceholders)
          ORDER BY lp.title",
        $lpCourseIds
    );
    foreach ($lpRows ?: [] as $lpRow) {
        $courseLearningPathsMap[$lpRow['course_id']][] = $lpRow['title'];
    }
}

// Underlag till filtret ovanför tabellen (2026-10-03): de taggar och
// organisationer som faktiskt förekommer bland kurserna i listan.
$filterTags = [];
foreach ($courseOrgTagsMap as $taggar) {
    foreach ($taggar as $tagg) $filterTags[$tagg] = true;
}
$filterTags = array_keys($filterTags);
natcasesort($filterTags);
$orgTagCounts = [];
foreach ($courseOrgTagsMap as $taggar) {
    foreach (array_unique($taggar) as $tagg) $orgTagCounts[$tagg] = ($orgTagCounts[$tagg] ?? 0) + 1;
}

// Fristående taggar (Admin → Taggar, kopplas under kursens fliken Tilldelning):
// tags + course_tags. Filtret erbjuder organisationens taggar som i tags.php,
// plus taggar från andra organisationer som sitter på kurser i listan.
$courseFreeTagsMap = [];
$filterFreeTags = [];
if (!empty($courses)) {
    $ftIds = array_column($courses, 'id');
    $ftPh = implode(',', array_fill(0, count($ftIds), '?'));
    foreach (query(
        "SELECT ct.course_id, t.id, t.name FROM " . DB_DATABASE . ".course_tags ct
           JOIN " . DB_DATABASE . ".tags t ON t.id = ct.tag_id
          WHERE ct.course_id IN ($ftPh) ORDER BY t.name",
        $ftIds
    ) ?: [] as $ft) {
        $courseFreeTagsMap[$ft['course_id']][] = ['id' => (int)$ft['id'], 'name' => $ft['name']];
        $filterFreeTags[(int)$ft['id']] = ['name' => $ft['name'], 'antal' => ($filterFreeTags[(int)$ft['id']]['antal'] ?? 0) + 1];
    }
}
$scopeTagClause = buildDomainInClause($scopeDomains, 'organization_domain');
foreach (query(
    "SELECT id, name FROM " . DB_DATABASE . ".tags WHERE {$scopeTagClause['fragment']}",
    $scopeTagClause['params']
) ?: [] as $st) {
    if (!isset($filterFreeTags[(int)$st['id']])) $filterFreeTags[(int)$st['id']] = ['name' => $st['name'], 'antal' => 0];
}
uasort($filterFreeTags, fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
$filterDomains = array_values(array_unique(array_filter(array_column($courses ?: [], 'organization_domain'))));
sort($filterDomains);

// Hämta max antal lektioner från AI-inställningar
$maxLessonSetting = queryOne("SELECT setting_value FROM " . DB_DATABASE . ".ai_settings WHERE setting_key = 'max_lesson_count'");
$maxLessonCount = (int)($maxLessonSetting['setting_value'] ?? 20);
if ($maxLessonCount < 1) $maxLessonCount = 20;

// Inkludera header
require_once 'include/header.php';
?>

<div class="card shadow mb-4">
    <div class="card-header py-3 d-flex justify-content-between align-items-center">
        <h6 class="m-0 font-weight-bold text-muted">Kurser</h6>
        <div class="d-flex gap-2 align-items-center">
            <!-- AI Progress Indicator -->
            <div id="aiProgressIndicator" class="d-none align-items-center me-2">
                <div class="spinner-border spinner-border-sm text-success me-2" role="status">
                    <span class="visually-hidden">Genererar...</span>
                </div>
                <span class="text-muted me-2" id="aiProgressText" style="min-width: 350px; font-size: 0.9rem;">AI genererar kurs...</span>
                <div class="progress" style="width: 150px; height: 10px;">
                    <div class="progress-bar bg-success progress-bar-striped progress-bar-animated" id="aiProgressBarSmall" style="width: 0%"></div>
                </div>
            </div>
            <?php /* Kursredaktör utan egen roll redigerar bara tilldelade kurser och skapar inga nya. */ ?>
            <?php if (!$isCourseEditorOnly): ?>
            <button type="button" class="btn btn-sm btn-success" id="aiGenerateBtn" data-bs-toggle="modal" data-bs-target="#aiGenerateModal">
                <i class="bi bi-robot"></i> AI Generera kurs
            </button>
            <button type="button" class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#pptxImportModal">
                <i class="bi bi-file-earmark-ppt"></i> Importera PowerPoint
            </button>
            <?php if ($scormImportAllowed): ?>
            <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#scormImportModal">
                <i class="bi bi-box-seam"></i> Importera SCORM
            </button>
            <?php endif; ?>
            <a href="import.php" class="btn btn-sm btn-secondary">
                <i class="bi bi-upload"></i> Importera kurs
            </a>
            <?php if ($isAdmin || ($user['role'] ?? '') === 'super_admin'): ?>
            <a href="copy_course.php#baskurser" class="btn btn-sm text-white" style="background-color: #3F7A11;">
                <i class="bi bi-award"></i> Sambruks baskurser
            </a>
            <?php endif; ?>
            <a href="edit_course.php" class="btn btn-sm btn-primary">
                <i class="bi bi-plus-lg"></i> Ny kurs
            </a>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-body">
        <!-- Filter och sortering (2026-10-03). Allt sker i webbläsaren — listan
             innehåller redan alla kurser användaren får se. Valen speglas i
             adressen så att en filtrerad vy går att ladda om och dela. -->
        <div id="courseFilter" class="border rounded p-3 mb-3 bg-light">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label for="cfSok" class="form-label small mb-1">Sök</label>
                    <input type="search" id="cfSok" class="form-control form-control-sm" placeholder="Titel eller ID">
                </div>
                <div class="col-6 col-md-2">
                    <label for="cfStatus" class="form-label small mb-1">Status</label>
                    <select id="cfStatus" class="form-select form-select-sm">
                        <option value="">Alla</option>
                        <option value="active">Bara aktiva</option>
                        <option value="inactive">Bara inaktiva</option>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label for="cfEgenskap" class="form-label small mb-1">Visa</label>
                    <select id="cfEgenskap" class="form-select form-select-sm">
                        <option value="">Alla kurser</option>
                        <option value="public">Publika</option>
                        <option value="global">Globala</option>
                        <option value="shared">Delade med andra domäner</option>
                        <option value="sequential">Stegvisa</option>
                        <option value="copied">Kopierade från annan organisation</option>
                        <option value="inpath">Ingår i en lärväg</option>
                        <option value="nolessons">Utan lektioner</option>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label for="cfSortering" class="form-label small mb-1">Sortera</label>
                    <select id="cfSortering" class="form-select form-select-sm">
                        <option value="id">ID, stigande</option>
                        <option value="id-desc">ID, fallande</option>
                        <option value="title">Namn A–Ö</option>
                        <option value="title-desc">Namn Ö–A</option>
                        <option value="updated">Senast ändrad först</option>
                        <option value="lessons">Flest lektioner först</option>
                        <option value="startpage">Startsidans ordning (dra för att ändra)</option>
                    </select>
                </div>
                <?php if (count($filterDomains) > 1): ?>
                <div class="col-6 col-md-4">
                    <label for="cfDoman" class="form-label small mb-1">Organisation</label>
                    <select id="cfDoman" class="form-select form-select-sm">
                        <option value="">Alla organisationer</option>
                        <?php foreach ($filterDomains as $dom): ?>
                        <option value="<?= htmlspecialchars($dom) ?>"><?= htmlspecialchars($dom) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="col-12 col-md-6">
                    <span class="form-label small mb-1 d-block">Taggar <span class="text-muted">(någon av de valda)</span></span>
                    <div id="cfFriaTaggar" class="d-flex flex-wrap gap-1" role="group" aria-label="Filtrera på taggar">
                        <?php foreach ($filterFreeTags as $ftId => $ft): ?>
                        <button type="button" class="btn btn-sm btn-outline-dark" data-tag="<?= (int)$ftId ?>" aria-pressed="false"><i class="bi bi-tag me-1"></i><?= htmlspecialchars($ft['name']) ?> <span class="opacity-75">(<?= (int)$ft['antal'] ?>)</span></button>
                        <?php endforeach; ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-tag="__ingen__" aria-pressed="false">Utan tagg</button>
                    </div>
                </div>
                <div class="col-12 col-md-6">
                    <span class="form-label small mb-1 d-block">Organisationstaggar <span class="text-muted">(någon av de valda)</span></span>
                    <div id="cfTaggar" class="d-flex flex-wrap gap-1" role="group" aria-label="Filtrera på organisationstaggar">
                        <?php foreach ($filterTags as $tagg): ?>
                        <button type="button" class="btn btn-sm btn-outline-success" data-tag="<?= htmlspecialchars($tagg) ?>" aria-pressed="false"><?= htmlspecialchars($tagg) ?> <span class="opacity-75">(<?= (int)($orgTagCounts[$tagg] ?? 0) ?>)</span></button>
                        <?php endforeach; ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-tag="__ingen__" aria-pressed="false">Utan organisationstagg</button>
                    </div>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-3 mt-2 small">
                <span id="cfAntal" aria-live="polite"></span>
                <button type="button" id="cfRensa" class="btn btn-link btn-sm p-0">Rensa filter</button>
                <span id="cfDragInfo" class="text-muted"></span>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th style="width: 50px;"></th>
                        <th style="width: 60px;">ID</th>
                        <th>Titel</th>
                        <th>Status</th>
                        <th>Antal lektioner</th>
                        <th style="width: 120px;">Åtgärder</th>
                    </tr>
                </thead>
                <tbody id="sortable-courses">
                    <?php foreach ($courses as $course): 
                        $lessons = query("SELECT * FROM " . DB_DATABASE . ".lessons WHERE course_id = ? ORDER BY sort_order, title", [$course['id']]);
                        $lessonCount = count($lessons);
                        $courseSharedDoms = getCourseSharedDomains($course['id']);
                        $origDomainF = $course['original_organization_domain'] ?? null;
                        $externalRow = $isExternalRow($course);
                    ?>
                    <tr data-id="<?= $course['id'] ?>"
                        data-title="<?= htmlspecialchars(mb_strtolower($course['title'] ?? '')) ?>"
                        data-status="<?= $course['status'] === 'active' ? 'active' : 'inactive' ?>"
                        data-domain="<?= htmlspecialchars($course['organization_domain'] ?? '') ?>"
                        data-tags="<?= htmlspecialchars(json_encode($courseOrgTagsMap[$course['id']] ?? [], JSON_UNESCAPED_UNICODE)) ?>"
                        data-ftags="<?= htmlspecialchars(json_encode(array_map('strval', array_column($courseFreeTagsMap[$course['id']] ?? [], 'id')))) ?>"
                        data-public="<?= !empty($course['is_public']) ? 1 : 0 ?>"
                        data-global="<?= !empty($course['is_global']) ? 1 : 0 ?>"
                        data-shared="<?= !empty($courseSharedDoms) ? 1 : 0 ?>"
                        data-sequential="<?= !empty($course['sequential_mode']) ? 1 : 0 ?>"
                        data-copied="<?= ($origDomainF && $origDomainF !== $course['organization_domain']) ? 1 : 0 ?>"
                        data-inpath="<?= !empty($courseLearningPathsMap[$course['id']]) ? 1 : 0 ?>"
                        data-lessons="<?= (int)$lessonCount ?>"
                        data-sort="<?= (int)($course['sort_order'] ?? 0) ?>"
                        data-updated="<?= htmlspecialchars((string)($course['updated_at'] ?? '')) ?>">
                        <td>
                            <i class="bi bi-grip-vertical grip-handle text-muted"></i>
                        </td>
                        <td><span class="text-muted"><?= $course['id'] ?></span></td>
                        <td>
                            <div class="d-flex align-items-center flex-wrap gap-1">
                                <a href="lessons.php?course_id=<?= $course['id'] ?>" class="text-decoration-none">
                                    <?= htmlspecialchars($course['title']) ?>
                                </a>
                                <?php if ($externalRow): ?>
                                <span class="badge bg-info text-dark" style="font-size: 0.7rem;"
                                      title="Kursen tillhör <?= htmlspecialchars($course['organization_domain'] ?? '') ?>. Du är redaktör och kan ändra innehållet.">
                                    <i class="bi bi-person-badge me-1"></i>Redaktör · <?= htmlspecialchars($course['organization_domain'] ?? '') ?>
                                </span>
                                <?php endif; ?>
                                <?php if (!empty($course['sequential_mode'])): ?>
                                <span class="badge bg-warning text-dark" style="font-size: 0.7rem;"
                                      title="Lektioner låses upp stegvis med tidsintervall">
                                    <i class="bi bi-list-ol me-1"></i>Stegvis
                                </span>
                                <?php endif; ?>
                                <?php if (!empty($course['sequential_mode']) && ($course['enrollment_type'] ?? '') === 'rolling'): ?>
                                <span class="badge bg-secondary" style="font-size: 0.7rem;"
                                      title="Varje deltagare startar från individuellt datum (rolling enrollment)">
                                    <i class="bi bi-calendar-event me-1"></i>Dynamiskt startdatum
                                </span>
                                <?php endif; ?>
                                <?php foreach ($courseFreeTagsMap[$course['id']] ?? [] as $freeTag): ?>
                                <span class="badge bg-light text-dark border" style="font-size: 0.7rem;" title="Tagg">
                                    <i class="bi bi-tag me-1"></i><?= htmlspecialchars($freeTag['name']) ?>
                                </span>
                                <?php endforeach; ?>
                                <?php if (!empty($courseOrgTagsMap[$course['id']])): ?>
                                    <?php foreach ($courseOrgTagsMap[$course['id']] as $orgTag): ?>
                                    <span class="badge bg-success" style="font-size: 0.7rem;" title="Organisationstagg"><?= htmlspecialchars($orgTag) ?></span>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                <?php
                                $origDomain = $course['original_organization_domain'] ?? null;
                                if ($origDomain && $origDomain !== $course['organization_domain']):
                                    $origLabel = getOriginalOrganizationLabel($origDomain);
                                ?>
                                <span class="badge bg-info text-dark" style="font-size: 0.7rem;"
                                      title="Permanent etikett — kursen kopierades ursprungligen från denna organisation">
                                    <i class="bi bi-diagram-3 me-1"></i>Ursprung: <?= htmlspecialchars($origLabel) ?>
                                </span>
                                <?php endif; ?>
                                <?php if (!empty($course['is_public'])): ?>
                                <a href="public_participants.php?course_id=<?= (int)$course['id'] ?>" class="badge bg-primary text-decoration-none"
                                   style="font-size: 0.7rem;" title="Hantera publika deltagare">
                                    <i class="bi bi-globe me-1"></i>Publik
                                </a>
                                <?php endif; ?>
                                <?php if (!empty($course['is_global'])): ?>
                                <span class="badge bg-info" style="font-size: 0.7rem;"
                                      title="Global kurs — synlig för alla organisationer (satt av superadmin)">
                                    <i class="bi bi-globe2 me-1"></i>Global
                                </span>
                                <?php endif; ?>
                                <?php if (!empty($courseSharedDoms)): ?>
                                <span class="badge bg-warning text-dark" style="font-size: 0.7rem;"
                                      title="Kursen delas endast med: <?= htmlspecialchars(implode(', ', $courseSharedDoms)) ?>">
                                    <i class="bi bi-share me-1"></i>Delad: <?= count($courseSharedDoms) ?> domän<?= count($courseSharedDoms) === 1 ? '' : 'er' ?>
                                </span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <span class="badge bg-<?= $course['status'] === 'active' ? 'success' : 'secondary' ?>">
                                <?= $course['status'] === 'active' ? 'Aktiv' : 'Inaktiv' ?>
                            </span>
                        </td>
                        <td><?= $lessonCount ?></td>
                        <td>
                            <div class="d-flex gap-2">
                                <a href="lessons.php?course_id=<?= $course['id'] ?>" class="btn btn-sm btn-outline-primary" title="Hantera lektioner">
                                    <i class="bi bi-list-ul"></i>
                                </a>
                                <a href="edit_course.php?id=<?= $course['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Redigera">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <button type="button" class="btn btn-sm btn-outline-secondary copy-course-link" title="Kopiera direktlänk till kursens landningssida"
                                        data-course-id="<?= (int)$course['id'] ?>">
                                    <i class="bi bi-link-45deg"></i>
                                </button>
                                <?php if (!$externalRow): ?>
                                <button type="button" class="btn btn-sm btn-outline-success" title="Kopiera kursen till min organisation"
                                        onclick="copyCourseInOrg(<?= (int)$course['id'] ?>, <?= htmlspecialchars(json_encode($course['title']), ENT_QUOTES) ?>)">
                                    <i class="bi bi-files"></i>
                                </button>
                                <a href="export.php?id=<?= $course['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Exportera kurs">
                                    <i class="bi bi-box-arrow-up"></i>
                                </a>
                                <button type="button" onclick="deleteCourse(<?= (int)$course['id'] ?>, <?= htmlspecialchars(json_encode($courseLearningPathsMap[$course['id']] ?? []), ENT_QUOTES) ?>)"
                                   class="btn btn-sm btn-outline-danger" title="Radera kurs">
                                    <i class="bi bi-trash"></i>
                                </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- AI Generate Course Modal -->
<div class="modal fade" id="aiGenerateModal" tabindex="-1" aria-labelledby="aiGenerateModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="aiGenerateModalLabel">
                    <i class="bi bi-robot me-2"></i>AI Generera kurs
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Stäng"></button>
            </div>
            <form id="aiGenerateForm">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="create_job">

                <!-- STEP 1: Basic settings -->
                <div id="aiStep1">
                    <div class="modal-body">
                        <!-- Step indicator -->
                        <div class="d-flex align-items-center mb-3">
                            <span class="badge bg-success me-2">Steg 1</span>
                            <small class="text-muted">Grundinställningar</small>
                        </div>

                        <!-- Rå kursidé — användaren beskriver fritt, AI formulerar -->
                        <div class="card mb-3 border-success">
                            <div class="card-body">
                                <label for="raw_idea" class="form-label fw-semibold mb-2">
                                    <i class="bi bi-lightbulb-fill text-warning me-1"></i>
                                    Beskriv din kursidé
                                </label>
                                <div class="form-text mb-2">
                                    Vilken kurs vill du utveckla? Beskriv med dina egna ord — du behöver inte tänka på att formulera dig väl. Din text används bara för att skapa en beskrivning för kursen och ligga till grund för AI-genereringen.
                                </div>
                                <textarea class="form-control" id="raw_idea" rows="8"
                                          placeholder="T.ex: Jag vill lära våra nyanställda om GDPR — framför allt vad de får och inte får göra med kunduppgifter, med några konkreta exempel från vår bransch..."></textarea>
                                <div class="d-flex gap-2 align-items-center mt-2">
                                    <button type="button" class="btn btn-success btn-sm" id="draftDescriptionBtn">
                                        <i class="bi bi-magic me-1"></i>Skapa förslag på namn och beskrivning
                                    </button>
                                    <span id="draftDescriptionStatus" class="small text-muted"></span>
                                </div>
                            </div>
                        </div>

                        <!-- Kursnamn (fylls i av AI-förslag eller manuellt) -->
                        <div class="mb-3">
                            <label for="course_name" class="form-label">Kursnamn <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="course_name" name="course_name" required maxlength="255"
                                   placeholder="Fyll i manuellt eller tryck på knappen ovan">
                        </div>

                        <!-- Beskrivning -->
                        <div class="mb-3">
                            <label for="course_description" class="form-label">Beskrivning av kursen <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="course_description" name="course_description" rows="4" required
                                      placeholder="Fyll i manuellt eller tryck på knappen ovan"></textarea>
                            <div class="form-text">Redigera fritt — AI använder den här beskrivningen som grund för genereringen.</div>
                        </div>

                        <div class="row">
                            <!-- Antal lektioner -->
                            <div class="col-md-4 mb-3">
                                <label for="lesson_count" class="form-label">Antal lektioner <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" id="lesson_count" name="lesson_count"
                                       min="1" max="<?= $maxLessonCount ?>" value="5" required>
                                <div class="form-text">Minst 1, max <?= $maxLessonCount ?> lektioner.</div>
                            </div>

                            <!-- Svårighetsnivå -->
                            <div class="col-md-4 mb-3">
                                <label for="difficulty_level" class="form-label">Svårighetsnivå</label>
                                <select class="form-select" id="difficulty_level" name="difficulty_level">
                                    <option value="beginner">Nybörjare</option>
                                    <option value="intermediate">Mellannivå</option>
                                    <option value="advanced">Avancerad</option>
                                </select>
                            </div>

                            <!-- Textlängd -->
                            <div class="col-md-4 mb-3">
                                <label for="text_length" class="form-label">Textlängd per lektion</label>
                                <select class="form-select" id="text_length" name="text_length">
                                    <option value="short">Kort (~5-8 meningar)</option>
                                    <option value="medium" selected>Mellan (~12-18 meningar)</option>
                                    <option value="long">Lång (~25-35 meningar)</option>
                                </select>
                            </div>
                        </div>

                        <hr>
                        <h6 class="text-muted mb-3"><i class="bi bi-sliders me-1"></i> Kursinställningar</h6>

                        <div class="row">
                            <!-- Tonalitet -->
                            <div class="col-md-6 mb-3">
                                <label for="tone" class="form-label">Tonalitet</label>
                                <select class="form-select" id="tone" name="tone">
                                    <option value="pedagogical" selected>Pedagogisk</option>
                                    <option value="formal">Formell</option>
                                    <option value="casual">Avslappnad</option>
                                    <option value="inspiring">Inspirerande</option>
                                </select>
                            </div>

                            <!-- Språkstil -->
                            <div class="col-md-6 mb-3">
                                <label for="language_style" class="form-label">Språkstil</label>
                                <select class="form-select" id="language_style" name="language_style">
                                    <option value="formal" selected>Formell</option>
                                    <option value="informal">Informell</option>
                                    <option value="academic">Akademisk</option>
                                    <option value="conversational">Vardaglig</option>
                                </select>
                            </div>
                        </div>

                        <div class="row">
                            <!-- Målgrupp -->
                            <div class="col-md-8 mb-3">
                                <label for="target_audience" class="form-label">Målgrupp</label>
                                <input type="text" class="form-control" id="target_audience" name="target_audience"
                                       placeholder="T.ex. nyanställda inom vården">
                                <div class="form-text">Valfritt. Hjälper AI att anpassa innehållet.</div>
                            </div>

                            <!-- Färgtema -->
                            <div class="col-md-4 mb-3">
                                <label for="color_theme" class="form-label">Färgtema för bilder</label>
                                <div class="d-flex align-items-center gap-2">
                                    <input type="color" class="form-control form-control-color" id="color_theme" name="color_theme" value="#007bff">
                                    <small class="text-muted">Bildernas palette</small>
                                </div>
                            </div>
                        </div>

                        <hr>

                        <!-- Checkboxar -->
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="include_quiz" name="include_quiz" value="1">
                                    <label class="form-check-label" for="include_quiz">
                                        <strong>Quiz per lektion</strong>
                                    </label>
                                </div>
                            </div>
                            <div class="col-md-4 mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="include_ai_tutor" name="include_ai_tutor" value="1">
                                    <label class="form-check-label" for="include_ai_tutor">
                                        <strong>AI-handledare</strong>
                                    </label>
                                </div>
                            </div>
                            <div class="col-md-4 mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="generate_images" name="generate_images" value="1" checked>
                                    <label class="form-check-label" for="generate_images">
                                        <strong>Generera bilder</strong>
                                    </label>
                                    <div class="form-text">Kurs + lektioner + diplom</div>
                                </div>
                            </div>
                        </div>

                        <!-- Info -->
                        <div class="alert alert-info mb-0">
                            <i class="bi bi-info-circle me-2"></i>
                            Kursen skapas som inaktiv så du kan granska den innan publicering.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Avbryt</button>
                        <button type="button" class="btn btn-success" id="submitStep1Btn" onclick="submitStep1()">
                            <i class="bi bi-arrow-right me-2"></i>Nästa - Låt AI ställa frågor
                        </button>
                    </div>
                </div>

                <!-- STEP 2: AI Questions -->
                <div id="aiStep2" style="display: none;">
                    <div class="modal-body">
                        <!-- Step indicator -->
                        <div class="d-flex align-items-center mb-3">
                            <span class="badge bg-secondary me-2">Steg 1</span>
                            <span class="badge bg-success me-2">Steg 2</span>
                            <small class="text-muted">AI-frågor</small>
                        </div>

                        <div class="alert alert-success">
                            <i class="bi bi-robot me-2"></i>
                            <strong>AI har analyserat din kursbeskrivning</strong> och har några frågor som hjälper till att skapa en bättre kurs.
                            Svaren är valfria men rekommenderade.
                        </div>

                        <div id="aiQuestionsContainer">
                            <!-- Dynamic questions will be inserted here -->
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" onclick="goBackToStep1()">
                            <i class="bi bi-arrow-left me-2"></i>Tillbaka
                        </button>
                        <button type="button" class="btn btn-outline-secondary" onclick="skipQuestionsAndGenerate()">
                            Hoppa över
                        </button>
                        <button type="button" class="btn btn-success" id="submitStep2Btn" onclick="submitStep2()">
                            <i class="bi bi-robot me-2"></i>Starta generering
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- PPTX Import Modal -->
<div class="modal fade" id="pptxImportModal" tabindex="-1" aria-labelledby="pptxImportLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="pptxImportLabel">
                    <i class="bi bi-file-earmark-ppt me-1 text-info"></i>Importera PowerPoint till kurs
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Stäng"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info small mb-3">
                    <strong><i class="bi bi-info-circle me-1"></i>Så fungerar PowerPoint-importen</strong>
                    <hr class="my-2">
                    <div class="row g-2">
                        <div class="col-md-6">
                            <strong class="text-success"><i class="bi bi-check-circle me-1"></i>Det här följer med</strong>
                            <ul class="mb-0 ps-3">
                                <li>Slide-titel → lektionstitel</li>
                                <li>Slide-text + talar-notes → AI-utvecklat lektionsinnehåll</li>
                                <li>Inbäddade PNG/JPG/GIF/WebP-bilder → första bilden per slide blir lektionens hero-bild</li>
                                <li>1 slide = 1 lektion, ordning bevarad</li>
                                <li>Quizfrågor + AI-tutor + videolänkar (om valt nedan)</li>
                            </ul>
                        </div>
                        <div class="col-md-6">
                            <strong class="text-warning"><i class="bi bi-exclamation-triangle me-1"></i>Det här fungerar sämre</strong>
                            <ul class="mb-0 ps-3">
                                <li><strong>Former, diagram, SmartArt, dekorerade textrutor</strong> — texten extraheras men visuell layout försvinner (kräver LibreOffice headless som inte finns på servern)</li>
                                <li><strong>Tabeller</strong> blir radvis text — visuell struktur förloras</li>
                                <li><strong>Animations &amp; transitioner</strong> — ignoreras</li>
                                <li><strong>Max 25 slides</strong>, max <strong>50 MB</strong> filstorlek</li>
                            </ul>
                        </div>
                    </div>
                    <hr class="my-2">
                    <div class="text-muted">
                        <i class="bi bi-shield-check me-1"></i>Den genererade kursen skapas <strong>inaktiv</strong>
                        — du kan granska och justera innan publicering. Genereringen sker i bakgrunden
                        (typiskt 1-3 minuter beroende på antal slides).
                    </div>
                </div>
                <form id="pptxImportForm">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">

                    <div class="mb-3">
                        <label for="pptxFile" class="form-label fw-semibold">PowerPoint-fil</label>
                        <input type="file" class="form-control" id="pptxFile" name="pptx_file" accept=".pptx,application/vnd.openxmlformats-officedocument.presentationml.presentation" required>
                        <div class="form-text">Max 50 MB.</div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="pptxTone" class="form-label">Ton</label>
                            <select class="form-select" id="pptxTone" name="tone">
                                <option value="pedagogical" selected>Pedagogisk</option>
                                <option value="formal">Formell</option>
                                <option value="casual">Avslappnad</option>
                                <option value="inspiring">Inspirerande</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="pptxTextLength" class="form-label">Textlängd per lektion</label>
                            <select class="form-select" id="pptxTextLength" name="text_length">
                                <option value="short">Kort</option>
                                <option value="medium" selected>Medium</option>
                                <option value="long">Lång</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="pptxDifficulty" class="form-label">Svårighetsgrad</label>
                            <select class="form-select" id="pptxDifficulty" name="difficulty_level">
                                <option value="beginner" selected>Nybörjare</option>
                                <option value="intermediate">Mellan</option>
                                <option value="advanced">Avancerad</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="pptxLanguageStyle" class="form-label">Språkstil</label>
                            <select class="form-select" id="pptxLanguageStyle" name="language_style">
                                <option value="formal" selected>Formell</option>
                                <option value="informal">Informell</option>
                                <option value="academic">Akademisk</option>
                                <option value="conversational">Vardaglig</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" name="include_quiz" id="pptxIncludeQuiz" value="1" checked>
                        <label class="form-check-label" for="pptxIncludeQuiz">Inkludera quizfrågor per lektion</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="include_ai_tutor" id="pptxIncludeTutor" value="1">
                        <label class="form-check-label" for="pptxIncludeTutor">Aktivera AI-tutor på lektionerna</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="include_video_links" id="pptxIncludeVideo" value="1">
                        <label class="form-check-label" for="pptxIncludeVideo">Sök efter relevanta YouTube-länkar</label>
                    </div>

                    <div id="pptxStatus" class="mt-3" style="display:none;"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Avbryt</button>
                <button type="button" class="btn btn-info" id="pptxImportBtn">
                    <i class="bi bi-cloud-upload me-1"></i>Ladda upp och bearbeta
                </button>
            </div>
        </div>
    </div>
</div>

<?php if ($scormImportAllowed): ?>
<!-- SCORM Import Modal -->
<div class="modal fade" id="scormImportModal" tabindex="-1" aria-labelledby="scormImportLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="scormImportLabel">
                    <i class="bi bi-box-seam me-1 text-warning"></i>Importera SCORM-paket till kurs
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Stäng"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning small mb-3">
                    <strong><i class="bi bi-info-circle me-1"></i>Så fungerar SCORM-importen</strong>
                    <hr class="my-2">
                    <p class="mb-2">
                        Paketet <strong>spelas inte upp</strong> i Stimma. Vi läser paketets innehåll och bygger
                        vanliga Stimma-lektioner av det: originalets text, bilder och filmer kopieras in.
                        Paketets egen HTML och JavaScript körs aldrig.
                    </p>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <strong class="text-success"><i class="bi bi-check-circle me-1"></i>Det här följer med</strong>
                            <ul class="mb-0 ps-3">
                                <li>Kurstitel och avsnittsstruktur</li>
                                <li><strong>Originaltexten</strong> — oförändrad, avsnitt för avsnitt</li>
                                <li><strong>Alla bilder</strong> i respektive lektion</li>
                                <li><strong>Alla filmer</strong> kopieras in och spelas i lektionen</li>
                                <li>Frågor och svarsalternativ följer med som text</li>
                            </ul>
                        </div>
                        <div class="col-md-6">
                            <strong class="text-danger"><i class="bi bi-exclamation-triangle me-1"></i>Det här följer INTE med</strong>
                            <ul class="mb-0 ps-3">
                                <li><strong>Paketets provlogik och poängsättning</strong> — frågorna följer med som text, men rättas inte automatiskt</li>
                                <li><strong>Interaktioner, animationer och grafisk design</strong></li>
                                <li><strong>Text som ligger som bild</strong> (vanligt i iSpring/Captivate) — kan inte läsas</li>
                                <li>Max <strong>100 MB</strong> filstorlek</li>
                            </ul>
                        </div>
                    </div>
                    <hr class="my-2">
                    <div class="text-muted">
                        <i class="bi bi-shield-check me-1"></i>Kontrollera att ni har rätt att använda materialet —
                        köpta paket är ofta licensierade för uppspelning, inte för kopiering till eget material.
                        Kursen skapas <strong>inaktiv</strong> så att du kan granska den först.
                    </div>
                </div>
                <form id="scormImportForm">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">

                    <div class="mb-3">
                        <label for="scormFile" class="form-label fw-semibold">SCORM-paket (.zip)</label>
                        <input type="file" class="form-control" id="scormFile" name="scorm_file" accept=".zip,application/zip" required>
                        <div class="form-text">Max 100 MB. SCORM 1.2 och SCORM 2004 stöds.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Hur ska innehållet hanteras?</label>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="import_mode" id="scormModeCopy" value="copy" checked>
                            <label class="form-check-label" for="scormModeCopy">
                                <strong>Kopiera innehållet</strong> — originalets text, alla bilder och alla filmer följer med oförändrade.
                                Ingen AI inblandad, ingen tokenförbrukning, klart på några sekunder.
                            </label>
                        </div>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="radio" name="import_mode" id="scormModeAi" value="ai">
                            <label class="form-check-label" for="scormModeAi">
                                <strong>Låt AI skriva om innehållet</strong> — texten återförfattas till Stimmas lektionsformat
                                med nya quizfrågor. Tar 1–3 minuter och förbrukar tokens.
                            </label>
                        </div>
                    </div>

                    <div id="scormAiOptions" class="d-none">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="scormTone" class="form-label">Ton</label>
                            <select class="form-select" id="scormTone" name="tone">
                                <option value="pedagogical" selected>Pedagogisk</option>
                                <option value="formal">Formell</option>
                                <option value="casual">Avslappnad</option>
                                <option value="inspiring">Inspirerande</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="scormTextLength" class="form-label">Textlängd per lektion</label>
                            <select class="form-select" id="scormTextLength" name="text_length">
                                <option value="short">Kort</option>
                                <option value="medium" selected>Medium</option>
                                <option value="long">Lång</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="scormDifficulty" class="form-label">Svårighetsgrad</label>
                            <select class="form-select" id="scormDifficulty" name="difficulty_level">
                                <option value="beginner" selected>Nybörjare</option>
                                <option value="intermediate">Mellan</option>
                                <option value="advanced">Avancerad</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="scormLanguageStyle" class="form-label">Språkstil</label>
                            <select class="form-select" id="scormLanguageStyle" name="language_style">
                                <option value="formal" selected>Formell</option>
                                <option value="informal">Informell</option>
                                <option value="academic">Akademisk</option>
                                <option value="conversational">Vardaglig</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" name="include_quiz" id="scormIncludeQuiz" value="1" checked>
                        <label class="form-check-label" for="scormIncludeQuiz">Inkludera quizfrågor per lektion</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="include_ai_tutor" id="scormIncludeTutor" value="1">
                        <label class="form-check-label" for="scormIncludeTutor">Aktivera AI-tutor på lektionerna</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="include_video_links" id="scormIncludeVideo" value="1">
                        <label class="form-check-label" for="scormIncludeVideo">Sök efter relevanta YouTube-länkar</label>
                    </div>
                    </div><!-- /#scormAiOptions -->

                    <div id="scormStatus" class="mt-3" style="display:none;"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Avbryt</button>
                <button type="button" class="btn btn-warning" id="scormImportBtn">
                    <i class="bi bi-cloud-upload me-1"></i>Ladda upp och bearbeta
                </button>
            </div>
        </div>
    </div>
</div>

<?php endif; ?>

<!-- AI Job Status Modal -->
<div class="modal fade" id="aiStatusModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-robot me-2"></i>AI-generering pågår
                </h5>
            </div>
            <div class="modal-body text-center">
                <div class="spinner-border text-success mb-3" role="status" id="aiSpinner">
                    <span class="visually-hidden">Laddar...</span>
                </div>
                <div class="progress mb-3" style="height: 25px;">
                    <div class="progress-bar progress-bar-striped progress-bar-animated bg-success"
                         role="progressbar" style="width: 0%" id="aiProgressBar"></div>
                </div>
                <p id="aiStatusMessage" class="mb-0">Startar...</p>
            </div>
            <div class="modal-footer" id="aiStatusFooter" style="display: none;">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Stäng</button>
                <a href="#" class="btn btn-primary" id="aiViewCourseBtn">Visa kurs</a>
            </div>
        </div>
    </div>
</div>

<?php
// Definiera extra JavaScript
$extra_scripts = '<script>
    // CSRF_TOKEN is already defined in header.php
    let currentJobId = null;
    let statusCheckInterval = null;
    const MAX_LESSON_COUNT = ' . $maxLessonCount . ';

    // Check localStorage for active job on page load
    (function checkSavedJob() {
        var savedJobId = localStorage.getItem("stimma_ai_job_id");
        if (savedJobId) {
            currentJobId = parseInt(savedJobId);
            showProgressIndicator();
            checkJobStatus();
            statusCheckInterval = setInterval(checkJobStatus, 2000);
        }
    })();

    function showProgressIndicator() {
        var indicator = document.getElementById("aiProgressIndicator");
        var btn = document.getElementById("aiGenerateBtn");
        if (indicator) {
            indicator.classList.remove("d-none");
            indicator.classList.add("d-flex");
        }
        if (btn) {
            btn.disabled = true;
        }
    }

    function hideProgressIndicator() {
        var indicator = document.getElementById("aiProgressIndicator");
        var btn = document.getElementById("aiGenerateBtn");
        if (indicator) {
            indicator.classList.add("d-none");
            indicator.classList.remove("d-flex");
        }
        if (btn) {
            btn.disabled = false;
        }
    }

    function updateProgressIndicator(percent, message) {
        var progressBar = document.getElementById("aiProgressBarSmall");
        var progressText = document.getElementById("aiProgressText");
        if (progressBar) {
            progressBar.style.width = percent + "%";
        }
        if (progressText && message) {
            // Visa hela meddelandet - ingen begränsning
            progressText.textContent = message;
        }
    }

    function startBackgroundProcess() {
        fetch("ajax/trigger_ai_processor.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: "csrf_token=" + encodeURIComponent(CSRF_TOKEN)
        }).catch(err => console.log("Background process triggered"));
    }

    function checkJobStatus() {
        if (!currentJobId) return;

        fetch("ajax/ai_generate_course.php?action=get_status&job_id=" + currentJobId)
        .then(response => response.json())
        .then(data => {
            if (data.success && data.job) {
                const job = data.job;
                updateProgressIndicator(job.progress_percent, job.progress_message);

                if (job.status === "completed") {
                    clearInterval(statusCheckInterval);
                    localStorage.removeItem("stimma_ai_job_id");
                    hideProgressIndicator();
                    alert("Kursen \\"" + job.course_name + "\\" har skapats!");
                    window.location.reload();
                } else if (job.status === "failed") {
                    clearInterval(statusCheckInterval);
                    localStorage.removeItem("stimma_ai_job_id");
                    hideProgressIndicator();
                    alert("Ett fel uppstod: " + (job.error_message || "Okänt fel"));
                }
            } else if (!data.success) {
                // Job not found, clear localStorage
                clearInterval(statusCheckInterval);
                localStorage.removeItem("stimma_ai_job_id");
                hideProgressIndicator();
            }
        })
        .catch(error => {
            console.error("Error checking status:", error);
        });
    }

    // "Skapa förslag"-knappen: skickar fri idétext → AI returnerar
    // kursnamn + beskrivning som fyller fälten.
    document.addEventListener("click", function(ev) {
        var btn = ev.target.closest("#draftDescriptionBtn");
        if (!btn) return;
        var rawIdea = document.getElementById("raw_idea").value.trim();
        var status = document.getElementById("draftDescriptionStatus");
        if (rawIdea.length < 10) {
            status.innerHTML = "<span class=\"text-danger\"><i class=\"bi bi-exclamation-circle me-1\"></i>Skriv minst 10 tecken först.</span>";
            return;
        }
        var originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = "<span class=\"spinner-border spinner-border-sm me-1\"></span>AI funderar...";
        status.innerHTML = "";

        var fd = new FormData();
        fd.append("csrf_token", CSRF_TOKEN);
        fd.append("action", "draft_description");
        fd.append("raw_idea", rawIdea);

        fetch("ajax/ai_generate_course.php", { method: "POST", body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    document.getElementById("course_name").value = data.name || "";
                    document.getElementById("course_description").value = data.description || "";
                    status.innerHTML = "<span class=\"text-success\"><i class=\"bi bi-check-circle-fill me-1\"></i>Förslag skapat — justera gärna texterna.</span>";
                } else {
                    status.innerHTML = "<span class=\"text-danger\"><i class=\"bi bi-exclamation-circle me-1\"></i>" + (data.message || "Något gick fel.") + "</span>";
                }
            })
            .catch(function() {
                status.innerHTML = "<span class=\"text-danger\"><i class=\"bi bi-exclamation-circle me-1\"></i>Nätverksfel.</span>";
            })
            .finally(function() {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
            });
    });

    // Store AI questions for step 2
    var aiGeneratedQuestions = [];

    // Step 1: Send course info to AI for follow-up questions
    function submitStep1() {
        var form = document.getElementById("aiGenerateForm");
        var submitBtn = document.getElementById("submitStep1Btn");

        var courseName = form.querySelector("[name=course_name]").value.trim();
        var courseDesc = form.querySelector("[name=course_description]").value.trim();
        var lessonCount = parseInt(form.querySelector("[name=lesson_count]").value) || 0;

        if (!courseName) {
            alert("Ange ett kursnamn");
            return;
        }
        if (!courseDesc) {
            alert("Ange en kursbeskrivning");
            return;
        }
        if (lessonCount < 1 || lessonCount > MAX_LESSON_COUNT) {
            alert("Antal lektioner måste vara mellan 1 och " + MAX_LESSON_COUNT + ".");
            return;
        }

        submitBtn.disabled = true;
        submitBtn.innerHTML = \'<span class="spinner-border spinner-border-sm me-2"></span>AI analyserar...\';

        var formData = new FormData();
        formData.append("action", "ask_questions");
        formData.append("csrf_token", form.querySelector("[name=csrf_token]").value);
        formData.append("course_name", courseName);
        formData.append("course_description", courseDesc);
        formData.append("tone", form.querySelector("[name=tone]").value);
        formData.append("target_audience", form.querySelector("[name=target_audience]").value);
        formData.append("difficulty_level", form.querySelector("[name=difficulty_level]").value);

        fetch("ajax/ai_generate_course.php", {
            method: "POST",
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            submitBtn.disabled = false;
            submitBtn.innerHTML = \'<i class="bi bi-arrow-right me-2"></i>Nästa - Låt AI ställa frågor\';

            if (data.success && data.questions) {
                aiGeneratedQuestions = data.questions;
                renderAiQuestions(data.questions);
                document.getElementById("aiStep1").style.display = "none";
                document.getElementById("aiStep2").style.display = "block";
            } else {
                alert(data.message || "Kunde inte generera frågor. Försöker starta generering direkt.");
                // Fallback: start generation directly
                startGeneration();
            }
        })
        .catch(error => {
            console.error("Error:", error);
            submitBtn.disabled = false;
            submitBtn.innerHTML = \'<i class="bi bi-arrow-right me-2"></i>Nästa - Låt AI ställa frågor\';
            alert("Ett fel uppstod. Försöker starta generering direkt.");
            startGeneration();
        });
    }

    function renderAiQuestions(questions) {
        var container = document.getElementById("aiQuestionsContainer");
        container.innerHTML = "";
        questions.forEach(function(q, index) {
            var div = document.createElement("div");
            div.className = "mb-3";
            var label = document.createElement("label");
            label.className = "form-label";
            label.setAttribute("for", "ai_q_" + index);
            label.textContent = q.question;
            var input = document.createElement("input");
            input.type = "text";
            input.className = "form-control";
            input.id = "ai_q_" + index;
            input.name = "ai_answer_" + index;
            input.placeholder = q.placeholder || "";
            div.appendChild(label);
            div.appendChild(input);
            container.appendChild(div);
        });
    }

    function goBackToStep1() {
        document.getElementById("aiStep2").style.display = "none";
        document.getElementById("aiStep1").style.display = "block";
    }

    function skipQuestionsAndGenerate() {
        startGeneration();
    }

    // Step 2: Collect answers and start generation
    function submitStep2() {
        startGeneration();
    }

    function startGeneration() {
        var form = document.getElementById("aiGenerateForm");
        var submitBtn = document.getElementById("submitStep2Btn");
        var step1Btn = document.getElementById("submitStep1Btn");

        // Disable all submit buttons
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = \'<span class="spinner-border spinner-border-sm me-2"></span>Startar...\';
        }
        if (step1Btn) {
            step1Btn.disabled = true;
        }

        var formData = new FormData(form);
        formData.set("action", "create_job");

        // Collect AI questions and answers
        if (aiGeneratedQuestions.length > 0) {
            var questionsJson = JSON.stringify(aiGeneratedQuestions);
            formData.append("ai_questions", questionsJson);

            var answers = [];
            aiGeneratedQuestions.forEach(function(q, index) {
                var input = document.getElementById("ai_q_" + index);
                answers.push({
                    question: q.question,
                    answer: input ? input.value.trim() : ""
                });
            });
            formData.append("ai_answers", JSON.stringify(answers));
        }

        fetch("ajax/ai_generate_course.php", {
            method: "POST",
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                currentJobId = data.job_id;
                localStorage.setItem("stimma_ai_job_id", data.job_id);

                var modalEl = document.getElementById("aiGenerateModal");
                var modal = bootstrap.Modal.getInstance(modalEl);
                if (modal) modal.hide();

                showProgressIndicator();
                startBackgroundProcess();
                checkJobStatus();
                statusCheckInterval = setInterval(checkJobStatus, 2000);
            } else {
                alert(data.message || "Ett fel uppstod");
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = \'<i class="bi bi-robot me-2"></i>Starta generering\';
                }
                if (step1Btn) {
                    step1Btn.disabled = false;
                }
            }
        })
        .catch(error => {
            console.error("Error:", error);
            alert("Ett fel uppstod vid start av generering: " + error);
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = \'<i class="bi bi-robot me-2"></i>Starta generering\';
            }
            if (step1Btn) {
                step1Btn.disabled = false;
            }
        });
    }

    $(document).ready(function() {
        // Reset generate form when modal is closed
        $("#aiGenerateModal").on("hidden.bs.modal", function() {
            $("#aiGenerateForm")[0].reset();
            // Reset to step 1
            document.getElementById("aiStep1").style.display = "block";
            document.getElementById("aiStep2").style.display = "none";
            document.getElementById("aiQuestionsContainer").innerHTML = "";
            aiGeneratedQuestions = [];
            var step1Btn = document.getElementById("submitStep1Btn");
            if (step1Btn) {
                step1Btn.disabled = false;
                step1Btn.innerHTML = \'<i class="bi bi-arrow-right me-2"></i>Nästa - Låt AI ställa frågor\';
            }
            var step2Btn = document.getElementById("submitStep2Btn");
            if (step2Btn) {
                step2Btn.disabled = false;
                step2Btn.innerHTML = \'<i class="bi bi-robot me-2"></i>Starta generering\';
            }
            // Re-check the generate_images checkbox after reset
            document.getElementById("generate_images").checked = true;
        });

        // Hantera expandering av lektionslistan
        $(".expand-button").click(function() {
            const courseId = $(this).data("course-id");
            const lessonContainer = $("#lessons-" + courseId);
            const icon = $(this).find("i");

            if (lessonContainer.is(":visible")) {
                lessonContainer.hide();
                icon.removeClass("bi-chevron-down").addClass("bi-chevron-right");
            } else {
                lessonContainer.show();
                icon.removeClass("bi-chevron-right").addClass("bi-chevron-down");
            }
        });

        // Sorterbar funktionalitet för kurser
        $("#sortable-courses").sortable({
            items: "tr:not(.lesson-container)",
            handle: ".grip-handle",
            axis: "y",
            helper: function(e, tr) {
                var $originals = tr.children();
                var $helper = tr.clone();
                $helper.children().each(function(index) {
                    $(this).width($originals.eq(index).width());
                });
                return $helper;
            },
            update: function(event, ui) {
                // Samla in den nya ordningen
                const courseIds = [];
                $("#sortable-courses tr:not(.lesson-container)").each(function(index) {
                    const id = $(this).data("id");
                    if (id) { // Kontrollera att vi bara inkluderar kurser med ID
                        courseIds.push({
                            id: id,
                            order: index
                        });
                    }
                });

                // Skicka den nya ordningen till servern
                $.ajax({
                    url: "update_course_order.php",
                    method: "POST",
                    headers: {
                        "X-CSRF-Token": CSRF_TOKEN
                    },
                    data: {
                        courses: JSON.stringify(courseIds)
                    },
                    success: function(response) {
                        console.log("Kursordning uppdaterad");
                    },
                    error: function(error) {
                        console.error("Fel vid uppdatering av kursordning", error);
                    }
                });
            }
        });
    });
</script>';

echo '<script>
function deleteCourse(id, learningPaths) {
    var msg = "Är du säker på att du vill radera denna kurs? Alla lektioner i kursen kommer också att raderas.";
    if (learningPaths && learningPaths.length) {
        msg += "\n\nKursen ingår i " + learningPaths.length + " lärväg" + (learningPaths.length > 1 ? "ar" : "") + ":\n"
             + learningPaths.map(function(t) { return "• " + t; }).join("\n")
             + "\n\nLärvägarna finns kvar men blir ett steg kortare.";
    }
    if (!confirm(msg)) return;
    var form = document.createElement("form");
    form.method = "POST";
    form.action = "delete_course.php";
    var idInput = document.createElement("input");
    idInput.type = "hidden"; idInput.name = "id"; idInput.value = id;
    var csrfInput = document.createElement("input");
    csrfInput.type = "hidden"; csrfInput.name = "csrf_token"; csrfInput.value = CSRF_TOKEN;
    form.appendChild(idInput);
    form.appendChild(csrfInput);
    document.body.appendChild(form);
    form.submit();
}

// Kopiera kursen till den egna organisationen
function copyCourseInOrg(id, title) {
    if (!confirm("Vill du kopiera \"" + title + "\" till din organisation? En ny kopia skapas som inaktiv så du kan justera innan publicering.")) return;
    var form = document.createElement("form");
    form.method = "POST";
    form.action = "copy_course.php";
    var actionInput = document.createElement("input");
    actionInput.type = "hidden"; actionInput.name = "action"; actionInput.value = "copy_course";
    var idInput = document.createElement("input");
    idInput.type = "hidden"; idInput.name = "course_id"; idInput.value = id;
    var csrfInput = document.createElement("input");
    csrfInput.type = "hidden"; csrfInput.name = "csrf_token"; csrfInput.value = CSRF_TOKEN;
    form.appendChild(actionInput);
    form.appendChild(idInput);
    form.appendChild(csrfInput);
    document.body.appendChild(form);
    form.submit();
}

// Kopiera direktlänk till en kurs landningssida
document.addEventListener("click", function(ev) {
    var btn = ev.target.closest(".copy-course-link");
    if (!btn) return;
    var id = btn.dataset.courseId;
    var url = window.location.protocol + "//" + window.location.host + "/course.php?id=" + id;
    if (navigator.clipboard) {
        navigator.clipboard.writeText(url).then(function() {
            var original = btn.innerHTML;
            btn.innerHTML = "<i class=\"bi bi-check\"></i>";
            btn.classList.add("btn-success");
            btn.classList.remove("btn-outline-secondary");
            setTimeout(function() {
                btn.innerHTML = original;
                btn.classList.remove("btn-success");
                btn.classList.add("btn-outline-secondary");
            }, 1500);
        }).catch(function() { prompt("Kopiera länken:", url); });
    } else {
        prompt("Kopiera länken:", url);
    }
});

// PPTX-import: skicka filen till import_pptx.php och starta sedan samma
// jobb-polling som AI-kursgenereringen använder.
document.getElementById("pptxImportBtn") && document.getElementById("pptxImportBtn").addEventListener("click", function() {
    var fileInput = document.getElementById("pptxFile");
    var status = document.getElementById("pptxStatus");
    var btn = this;
    if (!fileInput.files || fileInput.files.length === 0) {
        status.style.display = "block";
        status.className = "mt-3 alert alert-warning";
        status.textContent = "Välj en .pptx-fil först.";
        return;
    }
    var fd = new FormData(document.getElementById("pptxImportForm"));
    btn.disabled = true;
    btn.innerHTML = "<span class=\"spinner-border spinner-border-sm me-1\"></span>Bearbetar...";
    status.style.display = "block";
    status.className = "mt-3 alert alert-info";
    status.textContent = "Laddar upp och extraherar slides...";

    fetch("ajax/import_pptx.php", { method: "POST", body: fd })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data && data.success) {
                status.className = "mt-3 alert alert-success";
                var msg = "Importerar " + data.slide_count + " slides";
                if (data.image_count) msg += " (" + data.image_count + " bilder)";
                if (data.capped) msg += " — cap till 25";
                msg += ". AI-jobb startat.";
                status.textContent = msg;
                currentJobId = data.job_id;
                try { localStorage.setItem("stimma_ai_job_id", data.job_id); } catch (e) {}
                setTimeout(function() {
                    var modalEl = document.getElementById("pptxImportModal");
                    var m = bootstrap.Modal.getInstance(modalEl);
                    if (m) m.hide();
                    if (typeof showProgressIndicator === "function") showProgressIndicator();
                    if (typeof startBackgroundProcess === "function") startBackgroundProcess();
                    if (typeof checkJobStatus === "function") {
                        checkJobStatus();
                        if (typeof statusCheckInterval !== "undefined" && statusCheckInterval) clearInterval(statusCheckInterval);
                        window.statusCheckInterval = setInterval(checkJobStatus, 2000);
                    }
                    btn.disabled = false;
                    btn.innerHTML = "<i class=\"bi bi-cloud-upload me-1\"></i>Ladda upp och bearbeta";
                }, 800);
            } else {
                status.className = "mt-3 alert alert-danger";
                status.textContent = (data && data.error) ? data.error : "Okänt fel.";
                btn.disabled = false;
                btn.innerHTML = "<i class=\"bi bi-cloud-upload me-1\"></i>Ladda upp och bearbeta";
            }
        })
        .catch(function() {
            status.className = "mt-3 alert alert-danger";
            status.textContent = "Nätverksfel.";
            btn.disabled = false;
            btn.innerHTML = "<i class=\"bi bi-cloud-upload me-1\"></i>Ladda upp och bearbeta";
        });
});

// SCORM-import (bara superadmin — knapp och modal renderas inte för andra)
// SCORM-import: AI-inställningarna gäller bara i AI-läget
["scormModeCopy", "scormModeAi"].forEach(function(id) {
    var el = document.getElementById(id);
    if (!el) return;
    el.addEventListener("change", function() {
        var opts = document.getElementById("scormAiOptions");
        if (opts) opts.classList.toggle("d-none", document.getElementById("scormModeCopy").checked);
    });
});

// SCORM-import: samma flöde som PPTX-importen — ladda upp paketet, starta
// jobbet och lämna över till den vanliga jobb-pollingen.
document.getElementById("scormImportBtn") && document.getElementById("scormImportBtn").addEventListener("click", function() {
    var fileInput = document.getElementById("scormFile");
    var status = document.getElementById("scormStatus");
    var btn = this;
    var resetBtn = function() {
        btn.disabled = false;
        btn.innerHTML = "<i class=\"bi bi-cloud-upload me-1\"></i>Ladda upp och bearbeta";
    };
    if (!fileInput.files || fileInput.files.length === 0) {
        status.style.display = "block";
        status.className = "mt-3 alert alert-warning";
        status.textContent = "Välj en .zip-fil först.";
        return;
    }
    var fd = new FormData(document.getElementById("scormImportForm"));
    btn.disabled = true;
    btn.innerHTML = "<span class=\"spinner-border spinner-border-sm me-1\"></span>Bearbetar...";
    status.style.display = "block";
    status.className = "mt-3 alert alert-info";
    status.textContent = "Laddar upp och läser paketet (stora paket kan ta en stund)...";

    fetch("ajax/import_scorm.php", { method: "POST", body: fd })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data && data.success && data.mode === "copy") {
                status.className = "mt-3 alert alert-success";
                status.textContent = "\"" + data.course_name + "\" skapad: " + data.lesson_count
                    + " lektioner, " + data.image_count + " bilder, " + data.video_count
                    + " filmer. Öppnar kursen...";
                setTimeout(function() { window.location.href = data.edit_url; }, 1200);
                return;
            }
            if (data && data.success) {
                status.className = "mt-3 alert alert-success";
                var msg = "\"" + data.course_name + "\" — " + data.sco_count + " avsnitt";
                if (data.split_mode) msg += " (delas upp i " + data.lesson_count + " lektioner)";
                if (data.image_count) msg += ", " + data.image_count + " bilder";
                if (data.video_count) msg += ", " + data.video_count + " videor";
                if (data.capped) msg += " — cap till 25 avsnitt";
                msg += ". AI-jobb startat.";
                status.textContent = msg;
                currentJobId = data.job_id;
                try { localStorage.setItem("stimma_ai_job_id", data.job_id); } catch (e) {}
                setTimeout(function() {
                    var modalEl = document.getElementById("scormImportModal");
                    var m = bootstrap.Modal.getInstance(modalEl);
                    if (m) m.hide();
                    if (typeof showProgressIndicator === "function") showProgressIndicator();
                    if (typeof startBackgroundProcess === "function") startBackgroundProcess();
                    if (typeof checkJobStatus === "function") {
                        checkJobStatus();
                        if (typeof statusCheckInterval !== "undefined" && statusCheckInterval) clearInterval(statusCheckInterval);
                        window.statusCheckInterval = setInterval(checkJobStatus, 2000);
                    }
                    resetBtn();
                }, 1500);
            } else {
                status.className = "mt-3 alert alert-danger";
                status.textContent = (data && data.error) ? data.error : "Okänt fel.";
                resetBtn();
            }
        })
        .catch(function() {
            status.className = "mt-3 alert alert-danger";
            status.textContent = "Nätverksfel (eller så avvisade servern filen som för stor).";
            resetBtn();
        });
});
</script>';

// Filter och sortering av kurslistan (2026-10-03). Läggs efter sortable-
// initieringen i $extra_scripts så att dra-och-släpp kan slås av och på.
$extra_scripts .= <<<'JS'
<script>
$(function () {
    var tbody = document.getElementById('sortable-courses');
    if (!tbody) return;
    var rader = Array.prototype.slice.call(tbody.querySelectorAll('tr[data-id]'));
    var el = {
        sok: document.getElementById('cfSok'),
        status: document.getElementById('cfStatus'),
        egenskap: document.getElementById('cfEgenskap'),
        sortering: document.getElementById('cfSortering'),
        doman: document.getElementById('cfDoman'),
        taggar: document.getElementById('cfTaggar'),
        friaTaggar: document.getElementById('cfFriaTaggar'),
        antal: document.getElementById('cfAntal'),
        rensa: document.getElementById('cfRensa'),
        draginfo: document.getElementById('cfDragInfo')
    };
    var namnOrdning = new Intl.Collator('sv', { sensitivity: 'base', numeric: true });

    // Två taggrupper: organisationstaggar (data-tags, ?tagg=) och fristående
    // taggar (data-ftags, ?kurstagg=). Inom en grupp räcker en träff.
    var grupper = [
        { ruta: el.taggar, attr: 'tags', param: 'tagg' },
        { ruta: el.friaTaggar, attr: 'ftags', param: 'kurstagg' }
    ].filter(function (g) { return g.ruta; });

    function valda(g) {
        return Array.prototype.slice.call(g.ruta.querySelectorAll('button[aria-pressed="true"]'))
            .map(function (b) { return b.dataset.tag; });
    }
    function valdaTaggar() {
        return grupper.reduce(function (acc, g) { return acc.concat(valda(g)); }, []);
    }

    function lasFranAdress() {
        var q = new URLSearchParams(window.location.search);
        el.sok.value = q.get('sok') || '';
        el.status.value = q.get('status') || '';
        el.egenskap.value = q.get('visa') || '';
        el.sortering.value = q.get('sortera') || 'id';
        if (!el.sortering.value) el.sortering.value = 'id';
        if (el.doman) el.doman.value = q.get('org') || '';
        grupper.forEach(function (g) {
            var t = q.getAll(g.param);
            g.ruta.querySelectorAll('button').forEach(function (b) {
                var vald = t.indexOf(b.dataset.tag) !== -1;
                b.setAttribute('aria-pressed', vald ? 'true' : 'false');
                b.classList.toggle('active', vald);
            });
        });
    }

    function skrivTillAdress() {
        var q = new URLSearchParams();
        if (el.sok.value.trim()) q.set('sok', el.sok.value.trim());
        if (el.status.value) q.set('status', el.status.value);
        if (el.egenskap.value) q.set('visa', el.egenskap.value);
        if (el.sortering.value && el.sortering.value !== 'id') q.set('sortera', el.sortering.value);
        if (el.doman && el.doman.value) q.set('org', el.doman.value);
        grupper.forEach(function (g) { valda(g).forEach(function (t) { q.append(g.param, t); }); });
        var qs = q.toString();
        history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : ''));
    }

    function matchar(tr) {
        var d = tr.dataset;
        var sok = el.sok.value.trim().toLowerCase();
        if (sok && d.title.indexOf(sok) === -1 && d.id !== sok.replace(/^#/, '')) return false;
        if (el.status.value && d.status !== el.status.value) return false;
        if (el.doman && el.doman.value && d.domain !== el.doman.value) return false;
        switch (el.egenskap.value) {
            case 'public': if (d.public !== '1') return false; break;
            case 'global': if (d.global !== '1') return false; break;
            case 'shared': if (d.shared !== '1') return false; break;
            case 'sequential': if (d.sequential !== '1') return false; break;
            case 'copied': if (d.copied !== '1') return false; break;
            case 'inpath': if (d.inpath !== '1') return false; break;
            case 'nolessons': if (d.lessons !== '0') return false; break;
        }
        for (var i = 0; i < grupper.length; i++) {
            var vg = valda(grupper[i]);
            if (!vg.length) continue;
            var kursens = [];
            try { kursens = JSON.parse(d[grupper[i].attr] || '[]'); } catch (e) {}
            var traff = vg.some(function (t) {
                return t === '__ingen__' ? kursens.length === 0 : kursens.indexOf(t) !== -1;
            });
            if (!traff) return false;
        }
        return true;
    }

    function jamfor(a, b) {
        var x = a.dataset, y = b.dataset, idDiff = (+x.id) - (+y.id);
        switch (el.sortering.value) {
            case 'id-desc': return -idDiff;
            case 'title': return namnOrdning.compare(x.title, y.title) || idDiff;
            case 'title-desc': return namnOrdning.compare(y.title, x.title) || idDiff;
            case 'updated': return (y.updated || '').localeCompare(x.updated || '') || -idDiff;
            case 'lessons': return ((+y.lessons) - (+x.lessons)) || idDiff;
            case 'startpage': return ((+x.sort) - (+y.sort)) || idDiff;
            default: return idDiff;
        }
    }

    function filterAktivt() {
        return !!(el.sok.value.trim() || el.status.value || el.egenskap.value ||
                  (el.doman && el.doman.value) || valdaTaggar().length);
    }

    function uppdatera() {
        var synliga = 0;
        rader.slice().sort(jamfor).forEach(function (tr) {
            tbody.appendChild(tr);
            var visa = matchar(tr);
            tr.style.display = visa ? '' : 'none';
            if (visa) synliga++;
        });
        el.antal.textContent = 'Visar ' + synliga + ' av ' + rader.length + ' kurser';
        el.rensa.style.display = (filterAktivt() || el.sortering.value !== 'id') ? '' : 'none';

        // Dra-och-släpp sparar den ordning som syns som startsidans ordning.
        // Det stämmer bara när alla kurser visas i startsidans ordning.
        var kanDra = el.sortering.value === 'startpage' && !filterAktivt();
        try { $('#sortable-courses').sortable('option', 'disabled', !kanDra); } catch (e) {}
        tbody.querySelectorAll('.grip-handle').forEach(function (g) { g.style.visibility = kanDra ? '' : 'hidden'; });
        el.draginfo.textContent = kanDra
            ? 'Dra i handtagen för att ändra ordningen på startsidan.'
            : (el.sortering.value === 'startpage' ? 'Rensa filtren för att kunna ändra ordningen.' : '');
        skrivTillAdress();
    }

    grupper.forEach(function (g) {
        g.ruta.addEventListener('click', function (e) {
            var b = e.target.closest('button[data-tag]');
            if (!b) return;
            var vald = b.getAttribute('aria-pressed') !== 'true';
            b.setAttribute('aria-pressed', vald ? 'true' : 'false');
            b.classList.toggle('active', vald);
            uppdatera();
        });
    });
    [el.status, el.egenskap, el.sortering, el.doman].forEach(function (s) {
        if (s) s.addEventListener('change', uppdatera);
    });
    el.sok.addEventListener('input', uppdatera);
    el.rensa.addEventListener('click', function () {
        history.replaceState(null, '', window.location.pathname);
        lasFranAdress();
        uppdatera();
    });

    // Efter en dragning: håll data-sort i takt med den nya ordningen.
    $('#sortable-courses').on('sortupdate', function () {
        Array.prototype.slice.call(tbody.querySelectorAll('tr[data-id]')).forEach(function (tr, i) {
            tr.dataset.sort = i;
        });
    });

    lasFranAdress();
    uppdatera();
});
</script>
JS;

// Inkludera footer
require_once 'include/footer.php';
