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

// Kontrollera att användaren är inloggad och är admin/editor
require_once 'include/auth_check.php';

// Hämta användarens information
$currentUser = queryOne("SELECT * FROM " . DB_DATABASE . ".users WHERE email = ?", [$_SESSION['user_email']]);
$userDomain = substr(strrchr($currentUser['email'], "@"), 1);
$isAdmin = $currentUser['is_admin'] == 1;
$isEditor = $currentUser['is_editor'] == 1;

// Kontrollera behörighet
if (!$isAdmin && !$isEditor) {
    $_SESSION['message'] = 'Du har inte behörighet att kopiera kurser.';
    $_SESSION['message_type'] = 'danger';
    header('Location: courses.php');
    exit;
}

// Sätt sidtitel
$page_title = 'Kopiera kurs';

/**
 * Infoga en rad med de kolumner som finns i $row. Kolumnnamnen kommer från
 * databasens egen SELECT *, aldrig från användaren. Returnerar nytt id eller 0.
 */
function copyCourseInsertRow(string $table, array $row): int {
    $cols = array_keys($row);
    return (int)execute(
        "INSERT INTO " . DB_DATABASE . ".`{$table}` (`" . implode('`, `', $cols) . "`) VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ")",
        array_values($row)
    );
}

/**
 * Kopiera en kurs med alla dess lektioner till den egna organisationen
 */
function copyCourse($sourceCourseId, $targetDomain, $newAuthorId, $orgScopeDomains = null) {
    // Hämta källkursen
    $sourceCourse = queryOne("SELECT * FROM " . DB_DATABASE . ".courses WHERE id = ?", [$sourceCourseId]);

    if (!$sourceCourse) {
        return ['success' => false, 'message' => 'Kursen kunde inte hittas.'];
    }

    // Skapa ny kurs med kopierad data
    $newTitle = $sourceCourse['title'] . ' (kopia)';

    // Kontrollera om en kurs med samma namn redan finns någonstans i orgens
    // samtliga domäner (annars kan vi få dubbletter mellan grupperade domäner)
    $scope = !empty($orgScopeDomains) ? $orgScopeDomains : [$targetDomain];
    $dupClause = buildDomainInClause($scope, 'organization_domain');
    $existingCourse = queryOne(
        "SELECT id FROM " . DB_DATABASE . ".courses WHERE title = ? AND {$dupClause['fragment']}",
        array_merge([$newTitle], $dupClause['params'])
    );

    if ($existingCourse) {
        $newTitle = $sourceCourse['title'] . ' (kopia ' . date('Y-m-d H:i') . ')';
    }

    // Bevara ursprungsorganisationen. Om källan redan är en kopia har den
    // ett original_organization_domain satt — det ska följa med vidare. Annars
    // är källans egen organisation den ursprungliga.
    $originalOrgDomain = !empty($sourceCourse['original_organization_domain'])
        ? $sourceCourse['original_organization_domain']
        : $sourceCourse['organization_domain'];

    // Infoga ny kurs
    $result = execute(
        "INSERT INTO " . DB_DATABASE . ".courses
        (category_id, title, description, completion_content, difficulty_level, duration_minutes, prerequisites, tags,
         image_url, image_style, allow_quiz_retry, status, sort_order, featured, author_id, organization_domain, original_organization_domain, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'inactive', ?, 0, ?, ?, ?, NOW())",
        [
            $sourceCourse['category_id'],
            $newTitle,
            $sourceCourse['description'],
            $sourceCourse['completion_content'] ?? null,
            $sourceCourse['difficulty_level'],
            $sourceCourse['duration_minutes'],
            $sourceCourse['prerequisites'],
            $sourceCourse['tags'],
            $sourceCourse['image_url'],
            $sourceCourse['image_style'] ?? null,
            $sourceCourse['allow_quiz_retry'] ?? 1,
            $sourceCourse['sort_order'],
            $newAuthorId,
            $targetDomain,
            $originalOrgDomain
        ]
    );

    if (!$result) {
        return ['success' => false, 'message' => 'Kunde inte skapa kurskopian.'];
    }

    // Hämta det nya kurs-ID:t
    $newCourseId = queryOne("SELECT LAST_INSERT_ID() as id")['id'];

    // Obs: kopian ärver medvetet INTE källkursens lärvägsmedlemskap. En kopia
    // görs oftast till en annan organisation, och då ska den inte dyka upp som
    // ett steg i originalorganisationens lärväg. Lägg in kopian manuellt via
    // admin/edit_learning_path.php om den ska ingå i en lärväg.

    // Kopiera alla lektioner
    $sourceLessons = query(
        "SELECT * FROM " . DB_DATABASE . ".lessons WHERE course_id = ? ORDER BY sort_order ASC",
        [$sourceCourseId]
    );

    $lessonsCopied = 0;
    $lessonIdMap = [];
    foreach ($sourceLessons as $lesson) {
        // Copy local video file with new random name if applicable
        $videoUrl = $lesson['video_url'];
        $videoType = $lesson['video_type'] ?? null;
        if ($videoType === 'local' && !empty($videoUrl)) {
            $srcVideoPath = realpath(__DIR__ . '/../upload/videos/') . '/' . basename($videoUrl);
            if (file_exists($srcVideoPath)) {
                $ext = strtolower(pathinfo($videoUrl, PATHINFO_EXTENSION));
                $newVideoFilename = bin2hex(random_bytes(16)) . '.' . $ext;
                $destVideoPath = __DIR__ . '/../upload/videos/' . $newVideoFilename;
                if (copy($srcVideoPath, $destVideoPath)) {
                    chmod($destVideoPath, 0644);
                    $videoUrl = $newVideoFilename;
                }
            }
        }

        // Copy audio file with new random name if applicable
        $audioUrl = $lesson['audio_url'] ?? null;
        if (!empty($audioUrl)) {
            $srcAudioPath = realpath(__DIR__ . '/../upload/audio/') . '/' . basename($audioUrl);
            if (file_exists($srcAudioPath)) {
                $ext = strtolower(pathinfo($audioUrl, PATHINFO_EXTENSION));
                $newAudioFilename = bin2hex(random_bytes(16)) . '.' . $ext;
                $destAudioPath = __DIR__ . '/../upload/audio/' . $newAudioFilename;
                if (copy($srcAudioPath, $destAudioPath)) {
                    chmod($destAudioPath, 0644);
                    $audioUrl = $newAudioFilename;
                }
            }
        }

        // Alla kolumner följer med (lektionstyp, videoposition, quiztyp, svar 4–5,
        // bildalternativ, AI-chatt m.m.) — bara id, kurs, författare och tider sätts om.
        $row = $lesson;
        unset($row['id'], $row['created_at'], $row['updated_at']);
        $row['course_id'] = $newCourseId;
        $row['author_id'] = $newAuthorId;
        $row['video_url'] = $videoUrl;
        $row['audio_url'] = $audioUrl;
        $newLessonId = copyCourseInsertRow('lessons', $row);

        if ($newLessonId) {
            $lessonsCopied++;
            $lessonIdMap[(int)$lesson['id']] = $newLessonId;

            // Quizfrågorna (nya formatet) hör till lektionen
            foreach (query("SELECT * FROM " . DB_DATABASE . ".quiz_questions WHERE lesson_id = ? ORDER BY sort_order, id", [$lesson['id']]) as $q) {
                unset($q['id'], $q['created_at'], $q['updated_at']);
                $q['lesson_id'] = $newLessonId;
                copyCourseInsertRow('quiz_questions', $q);
            }
        }
    }

    // Infosidor pekar på den lektion de hör till — peka om till kopiorna
    foreach ($sourceLessons as $lesson) {
        $belongs = (int)($lesson['belongs_to_lesson_id'] ?? 0);
        if ($belongs && isset($lessonIdMap[(int)$lesson['id']])) {
            execute(
                "UPDATE " . DB_DATABASE . ".lessons SET belongs_to_lesson_id = ? WHERE id = ?",
                [$lessonIdMap[$belongs] ?? null, $lessonIdMap[(int)$lesson['id']]]
            );
        }
    }

    // Resurser på kurs- och lektionsnivå
    foreach (query("SELECT * FROM " . DB_DATABASE . ".resources WHERE course_id = ?", [$sourceCourseId]) as $r) {
        if (!empty($r['lesson_id']) && !isset($lessonIdMap[(int)$r['lesson_id']])) continue;
        unset($r['id'], $r['created_at'], $r['updated_at']);
        $r['course_id'] = $newCourseId;
        $r['lesson_id'] = !empty($r['lesson_id']) ? $lessonIdMap[(int)$r['lesson_id']] : null;
        $r['author_id'] = $newAuthorId;
        copyCourseInsertRow('resources', $r);
    }

    // Lägg till användaren som redaktör på den nya kursen (om inte admin)
    $copierUser = queryOne("SELECT is_admin, email FROM " . DB_DATABASE . ".users WHERE id = ?", [$newAuthorId]);
    if ($copierUser && $copierUser['is_admin'] != 1) {
        execute(
            "INSERT INTO " . DB_DATABASE . ".course_editors (course_id, email, created_by)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE created_by = created_by",
            [$newCourseId, $copierUser['email'], $newAuthorId]
        );
    }

    return [
        'success' => true,
        'message' => "Kursen '{$sourceCourse['title']}' har kopierats med {$lessonsCopied} lektioner.",
        'new_course_id' => $newCourseId
    ];
}

// Hantera kopieringsförfrågan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'copy_course') {
    // Validera CSRF-token
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $_SESSION['message'] = 'Ogiltig säkerhetstoken. Försök igen.';
        $_SESSION['message_type'] = 'danger';
        header('Location: copy_course.php');
        exit;
    }

    $sourceCourseId = (int)($_POST['course_id'] ?? 0);

    if ($sourceCourseId > 0) {
        $orgScopeDomains = getOrgScopeDomains($_SESSION['user_email']);

        // Server-side skydd: inaktiva kurser får bara kopieras från egen org.
        $sourceCheck = queryOne(
            "SELECT organization_domain, status FROM " . DB_DATABASE . ".courses WHERE id = ?",
            [$sourceCourseId]
        );
        if ($sourceCheck
            && $sourceCheck['status'] !== 'active'
            && !in_array($sourceCheck['organization_domain'], $orgScopeDomains, true)
        ) {
            $_SESSION['message'] = 'Inaktiva kurser från andra organisationer kan inte kopieras.';
            $_SESSION['message_type'] = 'danger';
            header('Location: copy_course.php');
            exit;
        }

        $result = copyCourse($sourceCourseId, $userDomain, $currentUser['id'], $orgScopeDomains);

        $_SESSION['message'] = $result['message'];
        $_SESSION['message_type'] = $result['success'] ? 'success' : 'danger';

        if ($result['success']) {
            // Logga aktiviteten
            logActivity($_SESSION['user_email'], 'Kopierade kurs', [
                'action' => 'course_copied',
                'source_course_id' => $sourceCourseId,
                'new_course_id' => $result['new_course_id'],
                'target_domain' => $userDomain
            ]);

            header('Location: edit_course.php?id=' . $result['new_course_id']);
            exit;
        }
    } else {
        $_SESSION['message'] = 'Ingen kurs vald.';
        $_SESSION['message_type'] = 'danger';
    }

    header('Location: copy_course.php');
    exit;
}

/*
 * Sambruks baskurser (2026-12-14): kurser som Sambruk taggat "Baskurs" (taggen
 * ägs av sambruk.se, samma definition som insyns-API:ts baskurs-flagga). Bara
 * publicerade kurser – opublicerade baskurser är under granskning. Endast admin.
 */
$canCopyBaskurser = $isAdmin || ($currentUser['role'] ?? '') === 'super_admin';

function fetchBaskurser(array $onlyIds = []): array {
    $sql = "SELECT c.id, c.title, c.description, c.difficulty_level, c.duration_minutes, c.updated_at,
                   (SELECT COUNT(*) FROM " . DB_DATABASE . ".lessons l WHERE l.course_id = c.id) AS lesson_count
              FROM " . DB_DATABASE . ".courses c
             WHERE c.status = 'active'
               AND c.organization_domain = 'sambruk.se'
               AND EXISTS (SELECT 1 FROM " . DB_DATABASE . ".course_tags ct
                             JOIN " . DB_DATABASE . ".tags t ON t.id = ct.tag_id
                            WHERE ct.course_id = c.id AND t.name = 'Baskurs' AND t.organization_domain = 'sambruk.se')";
    $params = [];
    if ($onlyIds) {
        $sql .= " AND c.id IN (" . implode(',', array_fill(0, count($onlyIds), '?')) . ")";
        $params = $onlyIds;
    }
    return query($sql . " ORDER BY c.title ASC", $params);
}

/**
 * Befintliga kopior av baskurserna inom organisationens domäner:
 * [källkurs-id => ['id' => kopians id, 'title' => …, 'status' => …]].
 * Källa 1: loggposten "Kopierade kurs" (source_course_id → new_course_id), om
 * kopian finns kvar i orgen. Källa 2 (äldre kopior): kurs i orgen med
 * ursprung sambruk.se och titeln "<baskursens titel> (kopia…".
 */
function findBaskursCopies(array $baskurser, array $scope): array {
    if (!$baskurser || !$scope) return [];
    $copies = [];
    $inScope = buildDomainInClause($scope, 'n.organization_domain');
    $logged = query(
        "SELECT x.src, n.id, n.title, n.status FROM (
             SELECT CAST(SUBSTRING(REGEXP_SUBSTR(message, '\"source_course_id\":[0-9]+'), 20) AS UNSIGNED) AS src,
                    CAST(SUBSTRING(REGEXP_SUBSTR(message, '\"new_course_id\":[0-9]+'), 17) AS UNSIGNED) AS nid
               FROM " . DB_DATABASE . ".logs
              WHERE message LIKE 'Kopierade kurs | Kontext:%'
         ) x
         JOIN " . DB_DATABASE . ".courses n ON n.id = x.nid
        WHERE {$inScope['fragment']}
        ORDER BY n.id DESC",
        $inScope['params']
    );
    foreach ($logged as $r) {
        if (!isset($copies[(int)$r['src']])) $copies[(int)$r['src']] = $r;
    }
    $own = query(
        "SELECT n.id, n.title, n.status FROM " . DB_DATABASE . ".courses n
          WHERE n.original_organization_domain = 'sambruk.se' AND {$inScope['fragment']}
          ORDER BY n.id DESC",
        $inScope['params']
    );
    foreach ($baskurser as $b) {
        $bid = (int)$b['id'];
        if (isset($copies[$bid])) continue;
        foreach ($own as $n) {
            if (strpos($n['title'], $b['title'] . ' (kopia') === 0) { $copies[$bid] = $n; break; }
        }
    }
    return $copies;
}

// Kopiera flera baskurser i ett svep
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'copy_baskurser') {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $_SESSION['message'] = 'Ogiltig säkerhetstoken. Försök igen.';
        $_SESSION['message_type'] = 'danger';
        header('Location: copy_course.php#baskurser');
        exit;
    }
    if (!$canCopyBaskurser) {
        $_SESSION['message'] = 'Bara administratörer kan kopiera Sambruks baskurser i ett svep.';
        $_SESSION['message_type'] = 'danger';
        header('Location: copy_course.php');
        exit;
    }

    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['course_ids'] ?? [])))));
    // Servern avgör vad som är en baskurs – inte formuläret
    $valid = $ids ? fetchBaskurser(array_slice($ids, 0, 100)) : [];
    if (!$valid) {
        $_SESSION['message'] = 'Ingen baskurs vald.';
        $_SESSION['message_type'] = 'warning';
        header('Location: copy_course.php#baskurser');
        exit;
    }

    @set_time_limit(600);
    $orgScopeDomains = getOrgScopeDomains($_SESSION['user_email']);
    $ok = [];
    $failed = [];
    foreach ($valid as $b) {
        $result = copyCourse((int)$b['id'], $userDomain, $currentUser['id'], $orgScopeDomains);
        if ($result['success']) {
            $ok[] = $b['title'];
            // Samma loggpost som enskild kopiering (insyns-API:t och "redan kopierad" läser den)
            logActivity($_SESSION['user_email'], 'Kopierade kurs', [
                'action' => 'course_copied',
                'source_course_id' => (int)$b['id'],
                'new_course_id' => (int)$result['new_course_id'],
                'target_domain' => $userDomain,
                'via' => 'baskurser'
            ]);
        } else {
            $failed[] = $b['title'];
        }
    }

    $msg = count($ok) === 1
        ? "1 baskurs kopierades: {$ok[0]}."
        : count($ok) . ' baskurser kopierades.';
    $msg .= ' Kopiorna är inaktiva – granska och publicera dem under Kurser.';
    if ($failed) {
        $msg .= ' Kunde inte kopieras: ' . implode(', ', $failed) . '.';
    }
    $_SESSION['message'] = $msg;
    $_SESSION['message_type'] = $failed ? 'warning' : 'success';
    header('Location: copy_course.php#baskurser');
    exit;
}

$baskurser = [];
$baskursCopies = [];
$isSambrukUser = false;
if ($canCopyBaskurser) {
    $baskurser = fetchBaskurser();
    $scopeForCopies = getOrgScopeDomains($_SESSION['user_email']);
    $isSambrukUser = in_array('sambruk.se', $scopeForCopies, true) || $userDomain === 'sambruk.se';
    if (!$isSambrukUser) {
        $baskursCopies = findBaskursCopies($baskurser, $scopeForCopies ?: [$userDomain]);
    }
}

// Hämta filter
$filterDomain = $_GET['domain'] ?? '';
$filterSearch = $_GET['search'] ?? '';

// Hämta alla unika domäner
$domains = query("SELECT DISTINCT organization_domain FROM " . DB_DATABASE . ".courses
                  WHERE organization_domain IS NOT NULL AND organization_domain != ''
                  ORDER BY organization_domain ASC");

// Visa endast aktiva kurser i listan — även för egen organisation.
$sql = "SELECT c.*, u.email as author_email,
        (SELECT COUNT(*) FROM " . DB_DATABASE . ".lessons l WHERE l.course_id = c.id) as lesson_count
        FROM " . DB_DATABASE . ".courses c
        LEFT JOIN " . DB_DATABASE . ".users u ON c.author_id = u.id
        WHERE c.status = 'active'";
$params = [];

if ($filterDomain) {
    $sql .= " AND c.organization_domain = ?";
    $params[] = $filterDomain;
}

if ($filterSearch) {
    $sql .= " AND (c.title LIKE ? OR c.description LIKE ?)";
    $params[] = '%' . $filterSearch . '%';
    $params[] = '%' . $filterSearch . '%';
}

$sql .= " ORDER BY c.organization_domain ASC, c.title ASC";

$courses = query($sql, $params);

// Gruppera kurser per organisation
$coursesByDomain = [];
foreach ($courses as $course) {
    $domain = $course['organization_domain'] ?: 'Okänd organisation';
    if (!isset($coursesByDomain[$domain])) {
        $coursesByDomain[$domain] = [];
    }
    $coursesByDomain[$domain][] = $course;
}

// Inkludera header
require_once 'include/header.php';
?>

<div class="row mb-4">
    <div class="col-12">
        <div class="card shadow mb-4">
            <div class="card-header py-3 bg-primary text-white">
                <h6 class="m-0 font-weight-bold">
                    <i class="bi bi-copy me-2"></i>Kopiera kurs till din organisation
                </h6>
            </div>
            <div class="card-body">
                <div class="alert alert-info">
                    <i class="bi bi-info-circle me-2"></i>
                    <strong>Information:</strong> Här kan du kopiera kurser från andra organisationer till din egen organisation (<?= htmlspecialchars($userDomain) ?>).
                    Kopian skapas som inaktiv så du kan granska och anpassa innehållet innan du publicerar den.
                </div>

                <!-- Filter -->
                <form method="GET" class="row g-3 mb-4">
                    <div class="col-md-4">
                        <label for="domain" class="form-label">Filtrera på organisation</label>
                        <select name="domain" id="domain" class="form-select">
                            <option value="">Alla organisationer</option>
                            <?php foreach ($domains as $d): ?>
                            <option value="<?= htmlspecialchars($d['organization_domain']) ?>"
                                <?= $filterDomain === $d['organization_domain'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($d['organization_domain']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label for="search" class="form-label">Sök kurs</label>
                        <input type="text" name="search" id="search" class="form-control"
                               placeholder="Sök på titel eller beskrivning..."
                               value="<?= htmlspecialchars($filterSearch) ?>">
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <button type="submit" class="btn btn-secondary w-100">
                            <i class="bi bi-search me-2"></i>Filtrera
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php if ($canCopyBaskurser && $baskurser): ?>
<!-- Sambruks baskurser -->
<?php
    $notCopied = array_filter($baskurser, fn($b) => !isset($baskursCopies[(int)$b['id']]));
?>
<div class="row mb-4" id="baskurser">
    <div class="col-12">
        <div class="card shadow border-success">
            <div class="card-header py-3 text-white" style="background-color: #3F7A11;">
                <h2 class="h6 m-0 font-weight-bold">
                    <i class="bi bi-award me-2" aria-hidden="true"></i>Sambruks baskurser
                    <span class="badge bg-light text-dark ms-2"><?= count($baskurser) ?> kurser</span>
                    <?php if (!$isSambrukUser): ?>
                    <span class="badge bg-light text-dark ms-1"><?= count($baskurser) - count($notCopied) ?> redan kopierade</span>
                    <?php endif; ?>
                </h2>
            </div>
            <div class="card-body">
                <?php if ($isSambrukUser): ?>
                <p class="mb-0 text-muted">
                    Det här är de publicerade kurser som Sambruk har taggat <strong>Baskurs</strong>. Andra organisationers
                    administratörer ser listan här och kan kopiera kurserna till sin organisation. Kurser med taggen som inte är
                    publicerade visas inte.
                </p>
                <?php else: ?>
                <p>
                    Baskurserna är Sambruks färdiga grundkurser. Markera dem du vill ha och kopiera dem till
                    <?= htmlspecialchars($userDomain) ?> i ett svep. Kopiorna blir inaktiva, så du kan granska och anpassa dem innan du publicerar.
                    Senare ändringar i Sambruks original följer inte med till kopian.
                </p>
                <form method="POST" id="baskursForm"
                      onsubmit="var n=this.querySelectorAll('input[name=&quot;course_ids[]&quot;]:checked').length; if(!n){alert('Markera minst en kurs.');return false;} return confirm('Vill du kopiera ' + n + (n===1?' baskurs':' baskurser') + ' till din organisation? Det kan ta en liten stund.');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="copy_baskurser">
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="baskursMarkeraEjKopierade" <?= $notCopied ? '' : 'disabled' ?>>
                            Markera alla som inte är kopierade (<?= count($notCopied) ?>)
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="baskursAvmarkera">Avmarkera alla</button>
                        <button type="submit" class="btn btn-sm btn-success ms-auto">
                            <i class="bi bi-copy me-1" aria-hidden="true"></i>Kopiera markerade (<span id="baskursAntal">0</span>)
                        </button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <caption class="visually-hidden">Sambruks baskurser</caption>
                            <thead>
                                <tr>
                                    <th scope="col" style="width: 2.5rem;"><span class="visually-hidden">Välj</span></th>
                                    <th scope="col">Kurs</th>
                                    <th scope="col">Lektioner</th>
                                    <th scope="col">Senast ändrad hos Sambruk</th>
                                    <th scope="col">I din organisation</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($baskurser as $b): $bid = (int)$b['id']; $copy = $baskursCopies[$bid] ?? null; ?>
                                <tr>
                                    <td>
                                        <input class="form-check-input baskurs-val" type="checkbox" name="course_ids[]" value="<?= $bid ?>"
                                               id="baskurs-<?= $bid ?>" data-kopierad="<?= $copy ? '1' : '0' ?>">
                                    </td>
                                    <td>
                                        <label for="baskurs-<?= $bid ?>" class="fw-semibold mb-0"><?= htmlspecialchars($b['title']) ?></label>
                                        <?php if (!empty($b['description'])): ?>
                                        <div class="small text-muted">
                                            <?= htmlspecialchars(mb_substr(strip_tags($b['description']), 0, 140)) ?><?= mb_strlen(strip_tags($b['description'])) > 140 ? '…' : '' ?>
                                        </div>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge bg-info"><?= (int)$b['lesson_count'] ?></span></td>
                                    <td class="small"><?= htmlspecialchars(substr((string)$b['updated_at'], 0, 10)) ?></td>
                                    <td>
                                        <?php if ($copy): ?>
                                        <a href="edit_course.php?id=<?= (int)$copy['id'] ?>" class="small">
                                            <i class="bi bi-check-circle-fill text-success me-1" aria-hidden="true"></i>Kopierad
                                            (<?= $copy['status'] === 'active' ? 'publicerad' : 'inaktiv' ?>)
                                        </a>
                                        <?php else: ?>
                                        <span class="small text-muted">Inte kopierad</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </form>
                <script>
                (function () {
                    var boxes = document.querySelectorAll('#baskursForm .baskurs-val');
                    var antal = document.getElementById('baskursAntal');
                    function rakna() {
                        antal.textContent = document.querySelectorAll('#baskursForm .baskurs-val:checked').length;
                    }
                    boxes.forEach(function (b) { b.addEventListener('change', rakna); });
                    document.getElementById('baskursMarkeraEjKopierade').addEventListener('click', function () {
                        boxes.forEach(function (b) { b.checked = b.dataset.kopierad === '0'; });
                        rakna();
                    });
                    document.getElementById('baskursAvmarkera').addEventListener('click', function () {
                        boxes.forEach(function (b) { b.checked = false; });
                        rakna();
                    });
                    rakna();
                })();
                </script>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Kurslista per organisation -->
<?php foreach ($coursesByDomain as $domain => $domainCourses): ?>
<div class="row mb-4">
    <div class="col-12">
        <div class="card shadow">
            <div class="card-header py-3 <?= $domain === $userDomain ? 'bg-success text-white' : '' ?>">
                <h6 class="m-0 font-weight-bold">
                    <i class="bi bi-building me-2"></i><?= htmlspecialchars($domain) ?>
                    <?php if ($domain === $userDomain): ?>
                    <span class="badge bg-light text-success ms-2">Din organisation</span>
                    <?php endif; ?>
                    <span class="badge bg-secondary ms-2"><?= count($domainCourses) ?> kurser</span>
                </h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Titel</th>
                                <th>Beskrivning</th>
                                <th>Lektioner</th>
                                <th>Nivå</th>
                                <th>Status</th>
                                <th>Åtgärd</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($domainCourses as $course): ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($course['title']) ?></strong>
                                </td>
                                <td>
                                    <small class="text-muted">
                                        <?= htmlspecialchars(mb_substr($course['description'] ?? '', 0, 100)) ?>
                                        <?= mb_strlen($course['description'] ?? '') > 100 ? '...' : '' ?>
                                    </small>
                                </td>
                                <td>
                                    <span class="badge bg-info"><?= $course['lesson_count'] ?></span>
                                </td>
                                <td>
                                    <?php
                                    $levelBadge = [
                                        'beginner' => 'success',
                                        'intermediate' => 'warning',
                                        'advanced' => 'danger'
                                    ];
                                    $levelText = [
                                        'beginner' => 'Nybörjare',
                                        'intermediate' => 'Mellan',
                                        'advanced' => 'Avancerad'
                                    ];
                                    ?>
                                    <span class="badge bg-<?= $levelBadge[$course['difficulty_level']] ?? 'secondary' ?>">
                                        <?= $levelText[$course['difficulty_level']] ?? $course['difficulty_level'] ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-<?= $course['status'] === 'active' ? 'success' : 'secondary' ?>">
                                        <?= $course['status'] === 'active' ? 'Aktiv' : 'Inaktiv' ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($domain !== $userDomain): ?>
                                    <form method="POST" style="display: inline;"
                                          onsubmit="return confirm('Vill du kopiera kursen \'<?= htmlspecialchars(addslashes($course['title'])) ?>\' till din organisation?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="action" value="copy_course">
                                        <input type="hidden" name="course_id" value="<?= $course['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-primary">
                                            <i class="bi bi-copy me-1"></i>Kopiera
                                        </button>
                                    </form>
                                    <?php else: ?>
                                    <a href="edit_course.php?id=<?= $course['id'] ?>" class="btn btn-sm btn-outline-secondary">
                                        <i class="bi bi-pencil me-1"></i>Redigera
                                    </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>

<?php if (empty($coursesByDomain)): ?>
<div class="row">
    <div class="col-12">
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle me-2"></i>
            Inga kurser hittades med de valda filtren.
        </div>
    </div>
</div>
<?php endif; ?>

<?php
// Inkludera footer
require_once 'include/footer.php';
?>
