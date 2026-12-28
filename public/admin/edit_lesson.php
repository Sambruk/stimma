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
$page_title = isset($_GET['id']) ? 'Redigera lektion' : 'Skapa ny lektion';

// Om ID finns, hämta lektionsinformation
if (isset($_GET['id'])) {
    $lesson = queryOne("SELECT * FROM " . DB_DATABASE . ".lessons WHERE id = ?", [$_GET['id']]);
    // Ärende 770: samma svar för lektion som inte finns och lektion man saknar rätt till
    if (!$lesson || !canEditLesson((int)$lesson['id'])) {
        denyCourseAccess(false, 'Lektionen');
    }
}
// ?course_id= (ny lektion i kurs) får bara gälla en kurs användaren får ändra
if (!empty($_GET['course_id']) && !canEditCourse((int)$_GET['course_id'])) {
    denyCourseAccess();
}

// Hämta kurser för dropdown — scope:as per behörighet:
//   - Admin: alla kurser i den egna organisationens samtliga domäner
//   - Redaktör: bara kurser man själv är författare till ELLER tilldelats som
//     redaktör för (via course_editors)
//   - Båda: plus kurser i andra organisationer där man tilldelats som redaktör
$userDomain = substr(strrchr($_SESSION['user_email'], "@"), 1);
$lessonOrgScope = getOrgScopeDomains($_SESSION['user_email']);
$lessonCourseClause = buildDomainInClause($lessonOrgScope, 'c.organization_domain');
if ($isAdmin) {
    $courses = queryAll(
        "SELECT c.* FROM " . DB_DATABASE . ".courses c
         WHERE {$lessonCourseClause['fragment']}
            OR EXISTS (SELECT 1 FROM " . DB_DATABASE . ".course_editors ace
                        WHERE ace.course_id = c.id AND ace.email = ?)
         ORDER BY c.sort_order ASC",
        array_merge($lessonCourseClause['params'], [$_SESSION['user_email']])
    );
} else {
    $courses = queryAll(
        "SELECT DISTINCT c.* FROM " . DB_DATABASE . ".courses c
         LEFT JOIN " . DB_DATABASE . ".course_editors ce ON ce.course_id = c.id
         WHERE ({$lessonCourseClause['fragment']} AND (c.author_id = ? OR ce.email = ?))
            OR ce.email = ?
         ORDER BY c.sort_order ASC",
        array_merge($lessonCourseClause['params'], [$_SESSION['user_id'], $_SESSION['user_email'], $_SESSION['user_email']])
    );
}

// Får användaren skriva lektioner i kursen? Admin i kursens organisation,
// kursens författare eller tilldelad redaktör – den sista även när kursen
// tillhör en annan organisation (kursredaktörer över organisationsgränser).
$kanSkrivaLektioner = function (int $kursId) use ($lessonOrgScope) {
    $kurs = queryOne(
        "SELECT id, organization_domain, author_id FROM " . DB_DATABASE . ".courses WHERE id = ?",
        [$kursId]
    );
    if (!$kurs) return false;
    if (userCanModifyCourse($kurs)) return true;
    return in_array($kurs['organization_domain'], $lessonOrgScope, true)
        && (int)$kurs['author_id'] === (int)$_SESSION['user_id'];
};

// Hantera formulär
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validera CSRF-token
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $_SESSION['message'] = 'Ogiltig säkerhetstoken. Försök igen.';
        $_SESSION['message_type'] = 'danger';
        header('Location: courses.php');
        exit;
    }

    $title = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)($_POST['title'] ?? ''))); // inga radbrytningar (granskning 2026-12-28, fynd 11)
    $course_id = (int)($_POST['course_id'] ?? 0);

    // Ärende 770: pröva behörigheten INNAN något görs (förr raderades gamla bild-,
    // video- och ljudfiler före kontrollen, och course_id=0 hoppade över den helt).
    // Lektionen måste ligga i en kurs, och användaren måste få ändra både kursen den
    // ligger i nu och kursen den ska ligga i.
    if ($course_id <= 0 || !canEditCourse($course_id)
        || (isset($lesson) && !canEditCourse((int)$lesson['course_id']))) {
        denyCourseAccess();
    }
    $status = isset($_POST['status']) && $_POST['status'] === 'active' ? 'active' : 'inactive';
    
    // Hantera innehåll från editorn
    $content = $_POST['content'] ?? '';
    $ai_instruction = $_POST['ai_instruction'] ?? '';
    $ai_prompt = $_POST['ai_prompt'] ?? '';
    $ai_chat_enabled = !empty($_POST['ai_chat_enabled']) ? 1 : 0;
    $quiz_pass_mode = ($_POST['quiz_pass_mode'] ?? '') === 'any_result' ? 'any_result' : 'require_all_correct';
    $quiz_question = $_POST['quiz_question'] ?? '';
    $background_color = trim($_POST['background_color'] ?? '');
    
    // Hantera vanliga textfält
    $quiz_type = $_POST['quiz_type'] ?? 'single_choice';
    $quiz_answer1 = trim($_POST['quiz_answer1'] ?? '');
    $quiz_answer2 = trim($_POST['quiz_answer2'] ?? '');
    $quiz_answer3 = trim($_POST['quiz_answer3'] ?? '');
    $quiz_answer4 = trim($_POST['quiz_answer4'] ?? '');
    $quiz_answer5 = trim($_POST['quiz_answer5'] ?? '');
    $quiz_correct_answer = (int)($_POST['quiz_correct_answer'] ?? 0);
    $quiz_correct_answers = trim($_POST['quiz_correct_answers'] ?? '');

    // Typ: lektion (default) eller informationssida
    $lesson_type = ($_POST['lesson_type'] ?? 'lesson') === 'info_page' ? 'info_page' : 'lesson';
    // belongs_to_lesson_id: endast meningsfullt för infosidor. Tomt/0 = NULL (fristående).
    $belongs_to_raw = trim($_POST['belongs_to_lesson_id'] ?? '');
    $belongs_to_lesson_id = ($lesson_type === 'info_page' && $belongs_to_raw !== '' && (int)$belongs_to_raw > 0)
        ? (int)$belongs_to_raw : null;
    // Infosidan får bara höra till en lektion i samma kurs
    if ($belongs_to_lesson_id !== null && !queryOne(
            "SELECT 1 FROM " . DB_DATABASE . ".lessons WHERE id = ? AND course_id = ?",
            [$belongs_to_lesson_id, $course_id])) {
        $belongs_to_lesson_id = null;
    }
    
    // Hantera bilduppladdning
    // SECURITY FIX: Enhanced file upload validation
    $image_url = $_POST['image_url'] ?? ''; // Behåll befintlig bild om ingen ny laddas upp

    // Säkerhetsgranskning 2026-12-28 (fynd 1): image_url från formuläret
    // godtas bara som oförändrat, tomt eller ett säkert namn på en fil som
    // finns i upload/ (t.ex. en AI-genererad bild). Förr gick ".htaccess"
    // att spara och sedan radera med ett tomt värde.
    $nuvarandeBild = $lesson['image_url'] ?? '';
    if (!is_string($image_url)) $image_url = '';
    if ($image_url !== '' && $image_url !== $nuvarandeBild) {
        $image_url = sakertBildnamn($image_url) ?? '';
        if ($image_url !== '' && !is_file(ROOT_PATH . '/public/upload/' . $image_url)) {
            $image_url = $nuvarandeBild;
        }
    }

    // Om användaren har tryckt "Ta bort bild" (image_url kommer in som tom
    // sträng men det finns en tidigare bild i DB): radera filen från disk,
    // om ingen annan lektion/kurs delar den.
    if (isset($_GET['id']) && $image_url === '' && !empty($nuvarandeBild)) {
        raderaUppladdadBild($nuvarandeBild);
    }

    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif'];
        $maxSize = 5 * 1024 * 1024; // 5MB
        $maxWidth = 1920;
        $maxHeight = 1080;

        $file = $_FILES['image'];
        // SECURITY FIX: Get extension from actual filename, not user-supplied
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        // Validera MIME-typ
        if (!in_array($file['type'], $allowedTypes)) {
            $error = 'Endast JPG, PNG och GIF bilder är tillåtna.';
        }
        // SECURITY FIX: Validate file extension
        elseif (!in_array($extension, $allowedExtensions)) {
            $error = 'Ogiltig filändelse. Endast JPG, PNG och GIF är tillåtna.';
        }
        // Validera storlek
        elseif ($file['size'] > $maxSize) {
            $error = 'Bilden får inte vara större än 5MB.';
        }
        else {
            // SECURITY FIX: Validate that file is actually an image using getimagesize
            $imageInfo = getimagesize($file['tmp_name']);
            if ($imageInfo === false) {
                $error = 'Filen är inte en giltig bild.';
            }
            // SECURITY FIX: Validate image dimensions
            elseif ($imageInfo[0] > $maxWidth || $imageInfo[1] > $maxHeight) {
                $error = "Bilden är för stor. Max dimensioner är {$maxWidth}x{$maxHeight} pixlar.";
            }
            else {
                // Sökväg till upload-mappen
                $uploadDir = __DIR__ . '/../upload/';

                // SECURITY FIX: Generate cryptographically secure random filename
                // Do NOT include any part of the original filename
                $fileName = bin2hex(random_bytes(16)) . '.' . $extension;
                $targetPath = $uploadDir . $fileName;

                if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                    // SECURITY FIX: Set restrictive file permissions
                    chmod($targetPath, 0644);
                    $image_url = $fileName;

                    // Ta bort gammal bild om den finns
                    if (!empty($lesson['image_url']) && $lesson['image_url'] !== $fileName) {
                        raderaUppladdadBild($lesson['image_url']);
                    }
                } else {
                    $error = 'Kunde inte ladda upp bilden.';
                }
            }
        }
    }
    
    // Hantera video (YouTube eller lokal uppladdning)
    $video_type_input = $_POST['video_type'] ?? '';
    $video_filename = $_POST['video_filename'] ?? '';
    $video_url_input = $_POST['video_url'] ?? '';
    $video_url = null;
    $video_type = null;

    // Vilken video som sparas avgörs av vad som är ifyllt, inte av vilken flik
    // som råkar vara vald. video_type sätts bara när man klickar på en flik, och
    // YouTube-fliken är förvald utan att sätta den: en inklistrad länk sparades
    // inte, och ett klick på fel flik kastade den andra videon (en uppladdad fil
    // raderades från disken). Fliken avgör bara när både länk och fil finns.
    // Att ta bort görs uttryckligen: "Ta bort video" tömmer filnamnet, och en
    // YouTube-länk tas bort genom att tömma fältet.
    $video_url_input = trim($video_url_input);
    $hasLocal = $video_filename !== '';
    $hasYoutube = $video_url_input !== '';

    if ($hasLocal && ($video_type_input === 'local' || !$hasYoutube)) {
        $video_url = basename($video_filename); // Prevent path traversal
        // Säkerhetsgranskning 2026-12-28: bara ett rent videonamn som finns på disk
        // (annars gick andra lektioners videor att peka ut och sedan radera).
        if ($video_url !== ($lesson['video_url'] ?? null)
            && (sakertMedienamn($video_url, 'video') === null || !is_file(ROOT_PATH . '/public/upload/videos/' . $video_url))) {
            $video_url = $lesson['video_url'] ?? null;
        }
        $video_type = $video_url ? 'local' : null;
    } elseif ($hasYoutube) {
        $video_url = $video_url_input;
        $video_type = 'youtube';
    }

    // Placering av videon i lektionen: 'top' (före innehållet) eller 'bottom' (efter, default)
    $video_position = ($_POST['video_position'] ?? 'bottom') === 'top' ? 'top' : 'bottom';

    // Om vi byter från local till annat: radera gammal videofil
    if (isset($lesson) && ($lesson['video_type'] ?? '') === 'local' && !empty($lesson['video_url'])) {
        if ($video_type !== 'local' || $video_url !== $lesson['video_url']) {
            raderaLektionsmedia($lesson['video_url'], 'video');
        }
    }

    // Hantera ljud (uppladdad fil). Tomt värde = inget ljud / ta bort.
    $audio_filename = $_POST['audio_filename'] ?? '';
    $audio_url = !empty($audio_filename) ? sakertMedienamn(basename($audio_filename), 'audio') : null;
    if ($audio_url !== null && $audio_url !== ($lesson['audio_url'] ?? null) && !is_file(ROOT_PATH . '/public/upload/audio/' . $audio_url)) {
        $audio_url = $lesson['audio_url'] ?? null;
    }

    // Om ljud ändras eller tas bort, radera gammal fil
    if (isset($lesson) && !empty($lesson['audio_url']) && $audio_url !== $lesson['audio_url']) {
        raderaLektionsmedia($lesson['audio_url'], 'audio');
    }

    if (empty($title)) {
        $error = 'Titel är obligatoriskt.';
    } elseif ($course_id > 0) {
        // Säkerhetsnät: validera att användaren har rätt att skriva till kursen.
        // Både kursen lektionen ska ligga i och – vid redigering – kursen den
        // ligger i nu. Tidigare kontrollerades bara målkursen, så en redaktör
        // kunde skriva över (och flytta) en lektion i en annan organisations
        // kurs genom att ange sin egen kurs i formuläret (rättat 2026-10-07).
        if (!$kanSkrivaLektioner($course_id)) {
            $error = 'Du har inte behörighet att skapa/redigera lektioner i den valda kursen.';
        } elseif (isset($_GET['id']) && !$kanSkrivaLektioner((int)($lesson['course_id'] ?? 0))) {
            $error = 'Du har inte behörighet att ändra den här lektionen.';
        }
    }

    if (empty($error) && !empty($title)) {
        if (isset($_GET['id'])) {
            // Uppdatera befintlig lektion (quiz hanteras separat via edit_quiz.php)
            execute("UPDATE " . DB_DATABASE . ".lessons SET
                    title = ?,
                    content = ?,
                    background_color = ?,
                    course_id = ?,
                    lesson_type = ?,
                    belongs_to_lesson_id = ?,
                    image_url = ?,
                    video_url = ?,
                    video_type = ?,
                    video_position = ?,
                    audio_url = ?,
                    status = ?,
                    ai_instruction = ?,
                    ai_prompt = ?,
                    ai_chat_enabled = ?,
                    quiz_pass_mode = ?,
                    updated_at = NOW()
                    WHERE id = ?",
                    [$title, $content, $background_color ?: null, $course_id, $lesson_type, $belongs_to_lesson_id,
                     $image_url, $video_url, $video_type, $video_position, $audio_url, $status,
                     $ai_instruction, $ai_prompt, $ai_chat_enabled, $quiz_pass_mode, $_GET['id']]);
            
            // Logga ändringen
            logActivity($_SESSION['user_email'], "Uppdaterade lektionen '" . $title . "' (ID: " . $_GET['id'] . ")");
            
            $_SESSION['message'] = 'Lektionen har uppdaterats.';
        } else {
            // Hitta högsta sort_order för denna kurs
            $maxOrder = queryOne("SELECT MAX(sort_order) as max_order FROM " . DB_DATABASE . ".lessons WHERE course_id = ?", [$course_id])['max_order'] ?? 0;
            
            // Hämta användarens ID
            $author = queryOne("SELECT id FROM " . DB_DATABASE . ".users WHERE email = ?", [$_SESSION['user_email']]);
            $authorId = $author ? $author['id'] : null;
            
            // Skapa ny lektion (quiz hanteras separat via edit_quiz.php efter att lektionen är sparad)
            execute("INSERT INTO " . DB_DATABASE . ".lessons
                    (title, content, background_color, course_id, lesson_type, belongs_to_lesson_id,
                     image_url, video_url, video_type, video_position, audio_url, status,
                     ai_instruction, ai_prompt, ai_chat_enabled, quiz_pass_mode, sort_order, author_id, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
                    [$title, $content, $background_color ?: null, $course_id, $lesson_type, $belongs_to_lesson_id,
                     $image_url, $video_url, $video_type, $video_position, $audio_url, $status,
                     $ai_instruction, $ai_prompt, $ai_chat_enabled, $quiz_pass_mode, $maxOrder + 1, $authorId]);
            
            $newId = getDb()->lastInsertId();
            logActivity($_SESSION['user_email'], "Skapade ny lektion '" . $title . "' (ID: " . $newId . ")");
            
            $_SESSION['message'] = 'Lektionen har skapats.';
        }
        
        $_SESSION['message_type'] = 'success';
        header('Location: lessons.php?course_id=' . $course_id);
        exit;
    }
}

// Inkludera header
require_once 'include/header.php';

$title = '';
$content = '';
$status = 'active';
$id = null;
$courseId = null;
$imageUrl = '';
$videoUrl = '';
$videoType = '';
$videoPosition = 'bottom';
$audioUrl = '';
$aiInstruction = '';
$aiPrompt = '';
$aiChatEnabled = 0;
$quizQuestion = '';
$quizType = 'single_choice';
$quizAnswer1 = '';
$quizAnswer2 = '';
$quizAnswer3 = '';
$quizAnswer4 = '';
$quizAnswer5 = '';
$quizCorrectAnswer = 0;
$quizCorrectAnswers = '';
$backgroundColor = '';
$lessonType = 'lesson';
$belongsToLessonId = null;

// Kontrollera om vi redigerar en befintlig lektion eller skapar en ny
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $id = (int)$_GET['id'];
    $lesson = queryOne("SELECT * FROM " . DB_DATABASE . ".lessons WHERE id = ?", [$id]);
    
    if ($lesson) {
        $title = $lesson['title'] ?? '';
        $content = $lesson['content'] ?? '';
        $status = $lesson['status'] ?? 'active';
        $courseId = $lesson['course_id'] ?? null;
        $imageUrl = $lesson['image_url'] ?? '';
        $videoUrl = $lesson['video_url'] ?? '';
        $videoType = $lesson['video_type'] ?? '';
        $videoPosition = ($lesson['video_position'] ?? 'bottom') === 'top' ? 'top' : 'bottom';
        $audioUrl = $lesson['audio_url'] ?? '';
        $aiInstruction = $lesson['ai_instruction'] ?? '';
        $aiPrompt = $lesson['ai_prompt'] ?? '';
        $aiChatEnabled = !empty($lesson['ai_chat_enabled']) ? 1 : 0;
        $quizQuestion = $lesson['quiz_question'] ?? '';
        $quizType = $lesson['quiz_type'] ?? 'single_choice';
        $quizAnswer1 = $lesson['quiz_answer1'] ?? '';
        $quizAnswer2 = $lesson['quiz_answer2'] ?? '';
        $quizAnswer3 = $lesson['quiz_answer3'] ?? '';
        $quizAnswer4 = $lesson['quiz_answer4'] ?? '';
        $quizAnswer5 = $lesson['quiz_answer5'] ?? '';
        $quizCorrectAnswer = (int)($lesson['quiz_correct_answer'] ?? 0);
        $quizCorrectAnswers = $lesson['quiz_correct_answers'] ?? '';
        $backgroundColor = $lesson['background_color'] ?? '';
        $lessonType = $lesson['lesson_type'] ?? 'lesson';
        $belongsToLessonId = isset($lesson['belongs_to_lesson_id']) ? (int)$lesson['belongs_to_lesson_id'] : null;
    } else {
        $_SESSION['message'] = "Lektionen kunde inte hittas.";
        $_SESSION['message_type'] = "danger";
        header('Location: courses.php');
        exit;
    }
} elseif (isset($_GET['course_id']) && is_numeric($_GET['course_id'])) {
    // Ny lektion för en specifik kurs
    $courseId = (int)$_GET['course_id'];
    
    // Kontrollera att kursen finns
    $course = queryOne("SELECT * FROM " . DB_DATABASE . ".courses WHERE id = ?", [$courseId]);
    if (!$course) {
        $_SESSION['message'] = "Kursen kunde inte hittas.";
        $_SESSION['message_type'] = "danger";
        header('Location: courses.php');
        exit;
    }
} else {
    $_SESSION['message'] = "Ingen kurs vald.";
    $_SESSION['message_type'] = "danger";
    header('Location: courses.php');
    exit;
}

// Hämta kurser för dropdown (samma scope-regler som vid första anropet ovan)
if ($isAdmin) {
    $courses = queryAll(
        "SELECT c.* FROM " . DB_DATABASE . ".courses c
         WHERE {$lessonCourseClause['fragment']}
            OR EXISTS (SELECT 1 FROM " . DB_DATABASE . ".course_editors ace
                        WHERE ace.course_id = c.id AND ace.email = ?)
         ORDER BY c.sort_order ASC",
        array_merge($lessonCourseClause['params'], [$_SESSION['user_email']])
    );
} else {
    $courses = queryAll(
        "SELECT DISTINCT c.* FROM " . DB_DATABASE . ".courses c
         LEFT JOIN " . DB_DATABASE . ".course_editors ce ON ce.course_id = c.id
         WHERE ({$lessonCourseClause['fragment']} AND (c.author_id = ? OR ce.email = ?))
            OR ce.email = ?
         ORDER BY c.sort_order ASC",
        array_merge($lessonCourseClause['params'], [$_SESSION['user_id'], $_SESSION['user_email'], $_SESSION['user_email']])
    );
}
?>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-muted"><?= $id ? 'Redigera lektion' : 'Skapa ny lektion' ?></h6>
                </div>
                <div class="card-body">
                    <?php if (isset($_SESSION['message'])): ?>
                        <div class="alert alert-<?= htmlspecialchars($_SESSION['message_type']) ?>">
                            <?= htmlspecialchars($_SESSION['message']) ?>
                        </div>
                        <?php unset($_SESSION['message'], $_SESSION['message_type']); ?>
                    <?php endif; ?>
                    
                    <form method="post" action="" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                        <div class="row">
                            <div class="col-md-8 mb-3">
                                <div class="form-floating">
                                    <input type="text" class="form-control" id="title" name="title" 
                                           value="<?= htmlspecialchars($title ?? '') ?>" required>
                                    <label for="title">Titel</label>
                                </div>
                            </div>
                            
                            <div class="col-md-4 mb-3">
                                <div class="form-floating">
                                    <select class="form-select" id="course_id" name="course_id" required>
                                        <?php foreach ($courses as $course): ?>
                                            <option value="<?= $course['id'] ?>"
                                                    <?= $courseId == $course['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($course['title']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <label for="course_id">Kurs</label>
                                </div>
                            </div>
                        </div>

                        <?php
                        // Hämta lektioner i samma kurs som kandidater för "Tillhör"-dropdown.
                        // Utelämna sig själv (en infosida kan inte tillhöra sig själv).
                        $parentCandidates = [];
                        if ($courseId) {
                            $parentCandidates = query(
                                "SELECT id, title FROM " . DB_DATABASE . ".lessons
                                 WHERE course_id = ? AND lesson_type = 'lesson'
                                   AND (? IS NULL OR id != ?)
                                 ORDER BY sort_order ASC, title ASC",
                                [$courseId, $id, $id]
                            );
                        }
                        ?>
                        <div class="row mb-3 align-items-start">
                            <div class="col-md-4">
                                <label class="form-label fw-normal d-block">Typ</label>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="lesson_type" id="lesson_type_lesson"
                                           value="lesson" <?= $lessonType !== 'info_page' ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="lesson_type_lesson">
                                        <i class="bi bi-journal-text me-1 text-primary"></i>Lektion
                                    </label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="lesson_type" id="lesson_type_info"
                                           value="info_page" <?= $lessonType === 'info_page' ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="lesson_type_info">
                                        <i class="bi bi-info-circle me-1 text-info"></i>Informationssida
                                    </label>
                                </div>
                                <small class="text-muted">Infosidor räknas inte som lektioner, kräver inget quiz, och får en "Fortsätt"-knapp.</small>
                            </div>
                            <div class="col-md-8" id="belongsToCol" style="display: <?= $lessonType === 'info_page' ? 'block' : 'none' ?>;">
                                <label for="belongs_to_lesson_id" class="form-label fw-normal">Tillhör lektion</label>
                                <select class="form-select" id="belongs_to_lesson_id" name="belongs_to_lesson_id">
                                    <option value="" <?= empty($belongsToLessonId) ? 'selected' : '' ?>>— Fristående (t.ex. kursens välkomstsida) —</option>
                                    <?php foreach ($parentCandidates as $pc): ?>
                                    <option value="<?= (int)$pc['id'] ?>" <?= ((int)$belongsToLessonId === (int)$pc['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($pc['title']) ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">Om sidan tillhör en lektion låses den upp samtidigt som den lektionen i stegvisa kurser.</small>
                            </div>
                        </div>

                        <script>
                        (function(){
                            var IS_EDITING = <?= $id ? 'true' : 'false' ?>;
                            function applyLessonType(val) {
                                var isInfo = (val === 'info_page');
                                // Tillhör-dropdown: bara relevant för infosidor
                                var col = document.getElementById('belongsToCol');
                                if (col) col.style.display = isInfo ? 'block' : 'none';
                                // AI-rutor + quiz-frågor: dölj helt för infosidor
                                document.querySelectorAll('.lesson-only-field').forEach(function(el){
                                    el.style.display = isInfo ? 'none' : '';
                                });
                                // Submit-knappen: ändra label
                                var btn = document.getElementById('saveLessonBtn');
                                if (btn) {
                                    if (IS_EDITING) {
                                        btn.textContent = btn.getAttribute('data-label-save');
                                    } else {
                                        btn.textContent = isInfo
                                            ? btn.getAttribute('data-label-create-info')
                                            : btn.getAttribute('data-label-create-lesson');
                                    }
                                }
                            }
                            document.querySelectorAll('input[name="lesson_type"]').forEach(function(r){
                                r.addEventListener('change', function(){ applyLessonType(this.value); });
                            });
                            // Kör en gång vid laddning för att synka knapp-label
                            var checked = document.querySelector('input[name="lesson_type"]:checked');
                            if (checked) applyLessonType(checked.value);
                        })();
                        </script>

                        <div class="mb-3">
                            <label for="content" class="form-label fw-normal">Innehåll</label>
                            <?php require_once 'include/editor.php'; renderEditor($content ?? '', 'content', 'contentEditor'); ?>
                            <div class="form-text">
                                <i class="bi bi-image me-1"></i>
                                Bilder som infogas i innehållet: <strong>max 5 MB</strong>, format <strong>JPG, PNG, GIF</strong>. Dra och släpp direkt i editorn, eller klicka på bildknappen i verktygsraden.
                            </div>

                            <!-- Sidbrytningshjälp: live-statistik per sida + auto-förslag -->
                            <div class="border rounded p-2 mt-2 bg-light small" id="pagebreakHelper">
                                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                    <div>
                                        <i class="bi bi-layout-text-window me-1 text-primary"></i>
                                        <strong>Sidor:</strong>
                                        <span id="pagebreakHelperStats" class="text-muted">Beräknar...</span>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-primary" id="pagebreakSuggestBtn"
                                                title="Lägger in en sidbrytning före varje h3-rubrik (om sådan saknas)">
                                            <i class="bi bi-magic me-1"></i>Föreslå sidbrytningar
                                        </button>
                                    </div>
                                </div>
                                <div class="text-muted small mt-1">
                                    Rikta dig mot <strong>80–180 ord per sida</strong> så slipper läsaren scrolla.
                                    Lägg in en sidbrytning via verktygsraden där rubriker/avsnitt naturligt börjar.
                                </div>
                            </div>
                        </div>

                        <script>
                        // Sidbrytningshjälp för contentEditor — körs när TinyMCE är initierad.
                        (function() {
                            function pagebreakStatsHtml() {
                                var ed = (typeof tinymce !== 'undefined') ? tinymce.get('contentEditor') : null;
                                if (!ed) return '';
                                var content = ed.getContent() || '';
                                var pages = content.split(/<!--\s*pagebreak\s*-->/i);
                                var parts = pages.map(function(html, i) {
                                    var tmp = document.createElement('div');
                                    tmp.innerHTML = html;
                                    var text = (tmp.textContent || '').replace(/\s+/g, ' ').trim();
                                    var words = text === '' ? 0 : text.split(/\s+/).length;
                                    var cls = 'text-success';
                                    if (words > 250) cls = 'text-danger';
                                    else if (words > 180 || (words > 0 && words < 30)) cls = 'text-warning';
                                    return '<span class="' + cls + '">Sida ' + (i + 1) + ': ' + words + ' ord</span>';
                                });
                                if (parts.length === 1) {
                                    return parts[0] + ' <span class="text-muted">— ingen sidbrytning ännu</span>';
                                }
                                return parts.join(' · ') + ' <span class="text-muted">(totalt ' + pages.length + ' sidor)</span>';
                            }

                            function refresh() {
                                var el = document.getElementById('pagebreakHelperStats');
                                if (el) el.innerHTML = pagebreakStatsHtml();
                            }

                            function suggest() {
                                var ed = tinymce.get('contentEditor');
                                if (!ed) return;
                                var content = ed.getContent() || '';
                                if (/<!--\s*pagebreak\s*-->/i.test(content)) {
                                    if (!confirm('Lektionen har redan sidbrytningar. Vill du ändå lägga till nya före h3-rubriker som saknar dem?')) return;
                                }
                                // Lägg pagebreak före varje h3 utom första
                                var skippedFirst = false;
                                var modified = content.replace(/(<!--\s*pagebreak\s*-->\s*)?(<h3\b)/gi, function(m, existing, tag) {
                                    if (!skippedFirst) { skippedFirst = true; return m; }
                                    if (existing) return m; // sidbrytning finns redan precis före — rör ej
                                    return '<!-- pagebreak -->' + tag;
                                });
                                if (modified !== content) {
                                    ed.setContent(modified);
                                    ed.undoManager.add();
                                    refresh();
                                } else {
                                    alert('Inga h3-rubriker att bryta vid (eller alla har redan en sidbrytning).');
                                }
                            }

                            function waitForEditor() {
                                if (typeof tinymce === 'undefined' || !tinymce.get('contentEditor')) {
                                    setTimeout(waitForEditor, 250);
                                    return;
                                }
                                var ed = tinymce.get('contentEditor');
                                refresh();
                                ed.on('change keyup undo redo SetContent', refresh);
                                var btn = document.getElementById('pagebreakSuggestBtn');
                                if (btn) btn.addEventListener('click', suggest);
                            }
                            waitForEditor();
                        })();
                        </script>

                        <div class="mb-3">
                            <label for="background_color" class="form-label fw-normal">Bakgrundsfärg för lektionen</label>
                            <div class="d-flex align-items-center gap-2">
                                <input type="color" class="form-control form-control-color" id="bg_color_picker"
                                       value="<?= htmlspecialchars($backgroundColor ?: '#ffffff') ?>"
                                       onchange="document.getElementById('background_color').value = this.value">
                                <input type="text" class="form-control" id="background_color" name="background_color"
                                       value="<?= htmlspecialchars($backgroundColor ?? '') ?>"
                                       placeholder="T.ex. #f5f5dc eller lämna tomt för standard"
                                       style="max-width: 200px;"
                                       onchange="if(this.value) document.getElementById('bg_color_picker').value = this.value">
                                <button type="button" class="btn btn-sm btn-outline-secondary"
                                        onclick="document.getElementById('background_color').value=''; document.getElementById('bg_color_picker').value='#ffffff';"
                                        title="Återställ till standard">
                                    <i class="bi bi-x-lg"></i> Rensa
                                </button>
                            </div>
                            <small class="text-muted">Lämna tomt för standardbakgrund (vit).</small>
                        </div>

                        <div class="mb-3">
                            <label for="image" class="form-label fw-normal">Bild</label>
                            <div id="current-image-container" class="mb-2" <?= empty($imageUrl) ? 'style="display:none;"' : '' ?>>
                                <p class="text-muted">Nuvarande bild:</p>
                                <img id="current-image" src="<?= !empty($imageUrl) ? '../upload/' . htmlspecialchars($imageUrl) : '' ?>" alt="Lektionsbild" class="img-thumbnail" style="max-width: 200px;">
                                <input type="hidden" name="image_url" id="image_url" value="<?= htmlspecialchars($imageUrl) ?>">
                                <div class="form-text" id="image-path">Sökväg: <?= htmlspecialchars($imageUrl) ?></div>
                                <div class="mt-2">
                                    <button type="button" class="btn btn-sm btn-outline-danger" id="remove-image-btn" onclick="removeLessonImage()">
                                        <i class="bi bi-trash me-1"></i>Ta bort bild
                                    </button>
                                    <span class="form-text ms-2">Tas bort när du sparar lektionen.</span>
                                </div>
                            </div>
                            <?php if (!empty($imageUrl)): ?>
                                <p class="text-muted">Ladda upp ny bild för att ersätta den nuvarande:</p>
                            <?php endif; ?>
                            <div class="alert alert-info py-2 mb-2 small">
                                <i class="bi bi-info-circle me-1"></i>
                                <strong>Max 5 MB.</strong> Tillåtna format: <strong>JPG, PNG, GIF</strong>. Rekommenderad storlek: ca <strong>1200 × 630 px</strong> för fin visning i kurskatalogen.
                            </div>
                            <div class="d-flex gap-2 align-items-start">
                                <div class="flex-grow-1">
                                    <input type="file" class="form-control" id="image" name="image" accept="image/jpeg,image/png,image/gif">
                                </div>
                                <?php if ($id): ?>
                                <button type="button" id="generate-ai-image-btn" class="btn btn-outline-primary" title="Generera AI-bild">
                                    <i class="bi bi-stars"></i> Generera AI-bild
                                </button>
                                <?php
                                require_once __DIR__ . '/../../include/ai_image_helper.php';
                                require_once __DIR__ . '/../../include/ai_quota.php';
                                $lektionsbildKostnad = aiImageCostLabel(aiImageEstimatedCostCents(
                                    getModelForFeature('image', 'gpt-image-1-mini'),
                                    aiImageSizeFor('lektion'), aiImageQualityFor('lektion')
                                ));
                                ?>
                                <?php
                                // Stilen bestäms på kursen och ärvs hit. Visa vilken det blir, och
                                // uppdatera texten om användaren byter kurs i väljaren ovan.
                                $bildStilNamn = aiImageStyles();
                                $kursStilKarta = [];
                                foreach ($courses as $kursRad) {
                                    $nyckel = aiImageStyleKey($kursRad['image_style'] ?? '');
                                    $kursStilKarta[(int)$kursRad['id']] = $bildStilNamn[$nyckel]['namn'];
                                }
                                $aktuellStil = $kursStilKarta[(int)$courseId] ?? $bildStilNamn['illustration']['namn'];
                                ?>
                                <div class="mt-2">
                                    <label for="image_wish" class="form-label small mb-1">Vad ska bilden visa? <span class="text-muted fw-normal">(valfritt)</span></label>
                                    <input type="text" class="form-control form-control-sm" id="image_wish" maxlength="300"
                                           placeholder="T.ex. två kollegor som går igenom en checklista vid en whiteboard">
                                    <div class="form-text small">Lämnar du fältet tomt utgår bilden från lektionens titel. Texten sparas inte.</div>
                                </div>
                                <?php if ($lektionsbildKostnad): ?>
                                <div class="form-text small mt-1">
                                    Kostar ungefär <strong><?= htmlspecialchars($lektionsbildKostnad) ?></strong> och drar mot AI-kvoten.
                                    Bilden skapas i kursens stil: <strong id="kursets-bildstil"><?= htmlspecialchars($aktuellStil) ?></strong>
                                    (ändras under kursens inställningar).
                                </div>
                                <script>
                                // Kursens bildstil per kurs-id, för att texten ska stämma när man byter kurs.
                                window.STIMMA_KURSSTILAR = <?= json_encode($kursStilKarta, JSON_UNESCAPED_UNICODE) ?>;
                                document.addEventListener('DOMContentLoaded', function () {
                                    var valjare = document.getElementById('course_id');
                                    var etikett = document.getElementById('kursets-bildstil');
                                    if (!valjare || !etikett) return;
                                    valjare.addEventListener('change', function () {
                                        var namn = window.STIMMA_KURSSTILAR[this.value];
                                        if (namn) etikett.textContent = namn;
                                    });
                                });
                                </script>
                                <?php endif; ?>
                                <?php endif; ?>
                            </div>
                            <div id="ai-image-status" class="mt-2" style="display: none;">
                                <div class="spinner-border spinner-border-sm text-primary" role="status">
                                    <span class="visually-hidden">Genererar...</span>
                                </div>
                                <span class="ms-2 text-muted">Genererar AI-bild, detta kan ta någon minut...</span>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-normal">Video</label>
                            <input type="hidden" name="video_type" id="video_type_field" value="<?= htmlspecialchars($videoType) ?>">
                            <input type="hidden" name="video_filename" id="video_filename_field" value="<?= $videoType === 'local' ? htmlspecialchars($videoUrl) : '' ?>">

                            <style>
                                #videoTabs .nav-link { color: #495057 !important; background: none; border-left: none; }
                                #videoTabs .nav-link:hover { color: #007bff !important; background: none; border-left: none; }
                                #videoTabs .nav-link.active { color: #212529 !important; background-color: #fff !important; border-left: none; border-bottom-color: #fff !important; }
                            </style>
                            <ul class="nav nav-tabs" id="videoTabs" role="tablist">
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link <?= $videoType !== 'local' ? 'active' : '' ?>" id="youtube-tab" data-bs-toggle="tab" data-bs-target="#youtube-pane" type="button" role="tab" onclick="switchVideoTab('youtube')"><i class="bi bi-youtube me-1"></i> YouTube</button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link <?= $videoType === 'local' ? 'active' : '' ?>" id="upload-tab" data-bs-toggle="tab" data-bs-target="#upload-pane" type="button" role="tab" onclick="switchVideoTab('local')"><i class="bi bi-upload me-1"></i> Ladda upp video</button>
                                </li>
                            </ul>
                            <div class="tab-content border border-top-0 rounded-bottom p-3" id="videoTabContent">
                                <!-- YouTube tab -->
                                <div class="tab-pane fade <?= $videoType !== 'local' ? 'show active' : '' ?>" id="youtube-pane" role="tabpanel">
                                    <div class="form-floating">
                                        <input type="url" class="form-control" id="video_url" name="video_url"
                                               value="<?= $videoType !== 'local' ? htmlspecialchars($videoUrl ?? '') : '' ?>">
                                        <label for="video_url">YouTube-länk</label>
                                    </div>
                                    <div class="form-text">Klistra in en YouTube-länk (t.ex. https://www.youtube.com/watch?v=...) eller en embed-länk</div>
                                </div>
                                <!-- Upload tab -->
                                <div class="tab-pane fade <?= $videoType === 'local' ? 'show active' : '' ?>" id="upload-pane" role="tabpanel">
                                    <?php if ($videoType === 'local' && !empty($videoUrl)): ?>
                                    <div id="video-preview-container" class="mb-3">
                                        <p class="text-muted mb-1">Nuvarande video:</p>
                                        <video controls preload="metadata" style="max-width: 400px; max-height: 240px;" class="rounded border">
                                            <source src="../upload/videos/<?= htmlspecialchars(basename($videoUrl)) ?>" type="video/<?= pathinfo($videoUrl, PATHINFO_EXTENSION) === 'webm' ? 'webm' : 'mp4' ?>">
                                        </video>
                                        <div class="mt-2">
                                            <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeLocalVideo()">
                                                <i class="bi bi-trash"></i> Ta bort video
                                            </button>
                                        </div>
                                    </div>
                                    <?php else: ?>
                                    <div id="video-preview-container" class="mb-3" style="display:none;">
                                        <p class="text-muted mb-1">Uppladdad video:</p>
                                        <video id="video-preview" controls preload="metadata" style="max-width: 400px; max-height: 240px;" class="rounded border"></video>
                                        <div class="mt-2">
                                            <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeLocalVideo()">
                                                <i class="bi bi-trash"></i> Ta bort video
                                            </button>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                    <input type="file" class="form-control" id="video_file_input" accept="video/mp4,video/webm">
                                    <div class="form-text">Max 100 MB. Tillåtna format: MP4, WebM</div>
                                    <div id="video-upload-progress" class="mt-2" style="display:none;">
                                        <div class="progress" style="height: 20px;">
                                            <div id="video-progress-bar" class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 0%">0%</div>
                                        </div>
                                        <small id="video-upload-status" class="text-muted mt-1 d-block"></small>
                                    </div>
                                </div>
                            </div>

                            <!-- Placering av videon i lektionen -->
                            <div class="mt-3">
                                <label class="form-label fw-normal d-block mb-2">Var ska videon visas i lektionen?</label>
                                <div class="alert alert-info py-2 px-3 small mb-2">
                                    <i class="bi bi-info-circle me-1"></i>
                                    Vill du placera videon exakt? Sätt markören i lektionstexten där du vill ha den och klicka
                                    <strong>Video här</strong> i verktygsfältet (infogar <code>[video]</code>). Videon visas då på den platsen.
                                    Annars används valet nedan.
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="video_position" id="video_position_bottom" value="bottom" <?= $videoPosition !== 'top' ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="video_position_bottom">
                                        Sist i lektionen <span class="text-muted">(efter innehållet, före ev. quiz)</span>
                                    </label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="video_position" id="video_position_top" value="top" <?= $videoPosition === 'top' ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="video_position_top">
                                        Först i lektionen <span class="text-muted">(efter rubriken, före innehållet)</span>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Ljud (tillgänglighet: inläst version, ljudinnehåll) -->
                        <div class="mb-3">
                            <label class="form-label fw-normal">
                                <i class="bi bi-volume-up me-1"></i>Ljud
                                <span class="form-text fw-normal">Ett ljudklipp kan spelas upp inline i lektionen. Bra för tillgänglighet (inläst text) eller pedagogiskt ljudmaterial.</span>
                            </label>
                            <input type="hidden" name="audio_filename" id="audio_filename_field" value="<?= htmlspecialchars($audioUrl ?? '') ?>">
                            <div class="border rounded p-3">
                                <div id="audio-preview-container" class="mb-3" <?= empty($audioUrl) ? 'style="display:none;"' : '' ?>>
                                    <p class="text-muted mb-1 small">Nuvarande ljudfil:</p>
                                    <audio id="audio-preview" controls preload="metadata" style="width: 100%; max-width: 400px;"
                                           <?php if (!empty($audioUrl)): ?>src="../upload/audio/<?= htmlspecialchars(basename($audioUrl)) ?>"<?php endif; ?>>
                                        Din webbläsare stödjer inte uppspelning av ljud.
                                    </audio>
                                    <div class="mt-2">
                                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeLocalAudio()">
                                            <i class="bi bi-trash me-1"></i>Ta bort ljud
                                        </button>
                                    </div>
                                </div>
                                <input type="file" class="form-control" id="audio_file_input" accept="audio/mpeg,audio/mp3,audio/ogg,audio/wav,audio/mp4,audio/x-m4a">
                                <div class="form-text">Max 50 MB. Tillåtna format: MP3, OGG, WAV, M4A</div>
                                <div id="audio-upload-progress" class="mt-2" style="display:none;">
                                    <div class="progress" style="height: 20px;">
                                        <div id="audio-progress-bar" class="progress-bar progress-bar-striped progress-bar-animated bg-success" role="progressbar" style="width: 0%">0%</div>
                                    </div>
                                    <small id="audio-upload-status" class="text-muted mt-1 d-block"></small>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3 lesson-only-field"<?= $lessonType === 'info_page' ? ' style="display:none;"' : '' ?>>
                            <div class="form-check form-switch border rounded p-3 ps-5 mb-3 bg-light">
                                <input class="form-check-input" type="checkbox" role="switch" id="ai_chat_enabled" name="ai_chat_enabled" value="1" <?= $aiChatEnabled ? 'checked' : '' ?>>
                                <label class="form-check-label fw-bold" for="ai_chat_enabled">
                                    <i class="bi bi-robot me-1"></i>Aktivera AI-chat för denna lektion
                                </label>
                                <div class="form-text small">
                                    När påslaget visas AI-chatten för eleven (med fälten nedan som styrning).
                                    Avstängd som default — slå på medvetet för lektioner där en AI-handledare ger värde.
                                </div>
                            </div>
                            <label for="ai_instruction" class="form-label fw-normal">AI Instruktion<br><span class="form-text fw-normal">Instruktioner som visas för användaren i AI-chatten.</span></label>
                            <?php require_once 'include/editor.php'; renderEditor($aiInstruction ?? '', 'ai_instruction', 'aiInstructionEditor'); ?>

                        </div>

                        <div class="mb-3 lesson-only-field"<?= $lessonType === 'info_page' ? ' style="display:none;"' : '' ?>>
                            <label for="ai_prompt" class="form-label fw-normal">AI Prompt<br><span class="form-text fw-normal">Prompt som skickas till AI:n för att styra svaren. (Be gärna ett AI om hjälp)</span></label>

                            <?php require_once 'include/editor.php'; renderEditor($aiPrompt ?? '', 'ai_prompt', 'aiPromptEditor'); ?>

                        </div>

                        <!-- Quizfrågor: hanteras i dedikerad vy -->
                        <?php
                        $questionCount = 0;
                        $currentQuizPassMode = 'require_all_correct';
                        if ($id) {
                            $questionCount = (int)(queryOne("SELECT COUNT(*) AS c FROM " . DB_DATABASE . ".quiz_questions WHERE lesson_id = ?", [$id])['c'] ?? 0);
                            $lpm = queryOne("SELECT quiz_pass_mode FROM " . DB_DATABASE . ".lessons WHERE id = ?", [$id]);
                            if ($lpm && !empty($lpm['quiz_pass_mode'])) {
                                $currentQuizPassMode = $lpm['quiz_pass_mode'];
                            }
                        }
                        ?>
                        <div class="mb-3 p-3 border rounded bg-light lesson-only-field"<?= $lessonType === 'info_page' ? ' style="display:none;"' : '' ?>>
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <div>
                                    <strong><i class="bi bi-patch-question me-1 text-primary"></i>Quizfrågor</strong>
                                    <?php if ($id): ?>
                                        <span class="badge bg-secondary ms-2"><?= $questionCount ?> <?= $questionCount === 1 ? 'fråga' : 'frågor' ?></span>
                                    <?php endif; ?>
                                    <div class="text-muted small mt-1">
                                        Varje lektion kan ha flera frågor av olika typer (enkelval, flerval, sant/falskt, lucktext, bildval, ordna, matcha par, kategorisera, siffersvar, hotspot, kort text).
                                    </div>
                                </div>
                                <?php if ($id): ?>
                                <a href="edit_quiz.php?lesson_id=<?= (int)$id ?>" class="btn btn-primary">
                                    <i class="bi bi-list-check me-1"></i>Hantera frågor
                                </a>
                                <?php else: ?>
                                <span class="text-muted small"><i class="bi bi-info-circle me-1"></i>Spara lektionen först, sedan kan du lägga till frågor.</span>
                                <?php endif; ?>
                            </div>

                            <hr class="my-3">
                            <label class="form-label fw-semibold mb-2"><i class="bi bi-signpost-2 me-1 text-primary"></i>Hur ska deltagaren komma vidare?</label>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="quiz_pass_mode" id="pass_strict" value="require_all_correct" <?= $currentQuizPassMode === 'require_all_correct' ? 'checked' : '' ?>>
                                <label class="form-check-label" for="pass_strict">
                                    <strong>Kräv alla rätt</strong>
                                    <div class="small text-muted">Deltagaren måste svara rätt på samtliga frågor innan lektionen markeras som klar. Fel svar kan göras om.</div>
                                </label>
                            </div>
                            <div class="form-check mt-2">
                                <input class="form-check-input" type="radio" name="quiz_pass_mode" id="pass_any" value="any_result" <?= $currentQuizPassMode === 'any_result' ? 'checked' : '' ?>>
                                <label class="form-check-label" for="pass_any">
                                    <strong>Spara svar och fortsätt oavsett resultat</strong>
                                    <div class="small text-muted">Deltagaren ser rätt/fel på varje fråga men kan gå vidare till nästa lektion oberoende av resultatet. Lämpligt för enkäter eller reflektionsfrågor.</div>
                                </label>
                            </div>
                        </div>

                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" id="status" name="status" 
                                   value="active" <?= $status === 'active' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="status">Aktiv</label>
                        </div>

                        <div class="mt-4 d-flex justify-content-between">
                            <?php
                            $createLabel = $lessonType === 'info_page' ? 'Skapa sida' : 'Skapa lektion';
                            ?>
                            <button type="submit" class="btn btn-primary" id="saveLessonBtn"
                                    data-label-create-lesson="Skapa lektion"
                                    data-label-create-info="Skapa sida"
                                    data-label-save="Spara ändringar">
                                <?= $id ? 'Spara ändringar' : $createLabel ?>
                            </button>
                            <a href="lessons.php" class="btn btn-secondary">Avbryt</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
// Inkludera footer
require_once 'include/footer.php';
?>



<script>
document.addEventListener('DOMContentLoaded', function() {
    const imageInput = document.getElementById('image');
    if (imageInput) {
        imageInput.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (!file) return;

            // Validera filtyp
            const allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
            if (!allowedTypes.includes(file.type)) {
                alert('Endast JPG, PNG och GIF bilder är tillåtna.');
                e.target.value = '';
                return;
            }

            // Validera filstorlek (5MB)
            const maxSize = 5 * 1024 * 1024;
            if (file.size > maxSize) {
                alert('Bilden får inte vara större än 5MB.');
                e.target.value = '';
                return;
            }

            // Validera bilddimensioner
            const img = new Image();
            img.onload = function() {
                const maxWidth = 1920;
                const maxHeight = 1080;
                if (this.width > maxWidth || this.height > maxHeight) {
                    alert('Bilden är för stor. Max dimensioner är ' + maxWidth + 'x' + maxHeight + ' pixlar.');
                    e.target.value = '';
                }
            };
            img.src = URL.createObjectURL(file);
        });
    }

    // AI Image Generation
    const generateAiImageBtn = document.getElementById('generate-ai-image-btn');
    if (generateAiImageBtn) {
        generateAiImageBtn.addEventListener('click', function() {
            const lessonId = <?= $id ? $id : 0 ?>;
            const lessonTitle = document.getElementById('title').value.trim();
            const courseSelect = document.getElementById('course_id');
            const courseName = courseSelect.options[courseSelect.selectedIndex].text;
            const csrfToken = '<?= htmlspecialchars($_SESSION['csrf_token']) ?>';

            if (!lessonTitle) {
                alert('Ange en titel för lektionen först.');
                return;
            }

            if (lessonId <= 0) {
                alert('Spara lektionen först innan du genererar en AI-bild.');
                return;
            }

            // Show loading status
            const statusDiv = document.getElementById('ai-image-status');
            statusDiv.style.display = 'block';
            generateAiImageBtn.disabled = true;

            // Make AJAX call
            const formData = new FormData();
            formData.append('lesson_id', lessonId);
            formData.append('lesson_title', lessonTitle);
            formData.append('course_name', courseName);
            formData.append('image_wish', document.getElementById('image_wish')?.value.trim() || '');
            formData.append('csrf_token', csrfToken);

            fetch('ajax/generate_lesson_image.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.text())
            .then(text => {
                statusDiv.style.display = 'none';
                generateAiImageBtn.disabled = false;

                let data;
                try {
                    data = JSON.parse(text);
                } catch (e) {
                    console.error('Invalid JSON response:', text);
                    alert('Serverfel: ' + text.substring(0, 200));
                    return;
                }

                if (data.success) {
                    // Update image preview
                    const imageContainer = document.getElementById('current-image-container');
                    const currentImage = document.getElementById('current-image');
                    const imageUrlInput = document.getElementById('image_url');
                    const imagePath = document.getElementById('image-path');

                    currentImage.src = '../upload/' + data.image_url;
                    imageUrlInput.value = data.image_url;
                    imagePath.textContent = 'Sökväg: ' + data.image_url;
                    imageContainer.style.display = 'block';

                    alert('Bild genererad!');
                } else {
                    alert('Fel: ' + (data.message || 'Kunde inte generera bild.'));
                }
            })
            .catch(error => {
                statusDiv.style.display = 'none';
                generateAiImageBtn.disabled = false;
                console.error('Fetch error:', error);
                alert('Kontakten med servern bröts innan svaret kom fram. Bilden hinner ofta bli klar ändå — ladda om sidan och kontrollera innan du försöker igen, annars genereras en bild i onödan.');
            });
        });
    }
});

// Quiz hanteras nu i dedikerad sida edit_quiz.php — gammal UI-kod borttagen.

// Ta bort lektionsbild — tömmer det dolda fältet så servern raderar filen
// och rensar image_url i DB vid nästa spara.
function removeLessonImage() {
    if (!confirm('Ta bort lektionsbilden? Den raderas när du sparar lektionen.')) return;
    var hidden = document.getElementById('image_url');
    var container = document.getElementById('current-image-container');
    var fileInput = document.getElementById('image');
    if (hidden) hidden.value = '';
    if (container) container.style.display = 'none';
    if (fileInput) fileInput.value = '';
}

// Video tab switching
function switchVideoTab(type) {
    document.getElementById('video_type_field').value = type;
}

// Video file upload with progress
document.getElementById('video_file_input').addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (!file) return;

    // Validate type
    const allowedTypes = ['video/mp4', 'video/webm'];
    if (!allowedTypes.includes(file.type)) {
        alert('Endast MP4 och WebM-videor är tillåtna.');
        e.target.value = '';
        return;
    }

    // Validate size (100MB)
    const maxSize = 100 * 1024 * 1024;
    if (file.size > maxSize) {
        alert('Filen är för stor. Max storlek är 100 MB.');
        e.target.value = '';
        return;
    }

    // Show progress bar
    const progressContainer = document.getElementById('video-upload-progress');
    const progressBar = document.getElementById('video-progress-bar');
    const statusText = document.getElementById('video-upload-status');
    progressContainer.style.display = 'block';
    progressBar.style.width = '0%';
    progressBar.textContent = '0%';
    statusText.textContent = 'Laddar upp...';

    const formData = new FormData();
    formData.append('video', file);
    formData.append('csrf_token', '<?= htmlspecialchars($_SESSION['csrf_token']) ?>');

    const xhr = new XMLHttpRequest();
    xhr.open('POST', 'upload_video.php', true);

    xhr.upload.addEventListener('progress', function(evt) {
        if (evt.lengthComputable) {
            const pct = Math.round((evt.loaded / evt.total) * 100);
            progressBar.style.width = pct + '%';
            progressBar.textContent = pct + '%';
            statusText.textContent = 'Laddar upp... ' + (evt.loaded / 1024 / 1024).toFixed(1) + ' / ' + (evt.total / 1024 / 1024).toFixed(1) + ' MB';
        }
    });

    xhr.onload = function() {
        if (xhr.status === 200) {
            try {
                const data = JSON.parse(xhr.responseText);
                if (data.success) {

                    progressBar.classList.remove('progress-bar-animated', 'progress-bar-striped');
                    progressBar.classList.add('bg-success');
                    progressBar.style.width = '100%';
                    progressBar.textContent = 'Klar!';
                    statusText.textContent = '';

                    // Set hidden fields
                    document.getElementById('video_type_field').value = 'local';
                    document.getElementById('video_filename_field').value = data.url;

                    // Show preview
                    const previewContainer = document.getElementById('video-preview-container');
                    const previewVideo = document.getElementById('video-preview');
                    if (previewVideo) {
                        const ext = data.url.split('.').pop();
                        previewVideo.innerHTML = '';
                        const source = document.createElement('source');
                        source.src = '../upload/videos/' + data.url;
                        source.type = ext === 'webm' ? 'video/webm' : 'video/mp4';
                        previewVideo.appendChild(source);
                        previewVideo.load();
                    }
                    previewContainer.style.display = 'block';
                } else {
                    progressBar.classList.add('bg-danger');
                    statusText.textContent = 'Fel: ' + (data.error || 'Okänt fel');
                }
            } catch (err) {
                progressBar.classList.add('bg-danger');
                console.error('Upload response:', xhr.responseText);
                statusText.textContent = 'Fel: ' + xhr.responseText.substring(0, 200);
            }
        } else {
            progressBar.classList.add('bg-danger');
            statusText.textContent = 'Uppladdningen misslyckades (HTTP ' + xhr.status + ')';
        }
    };

    xhr.onerror = function() {
        progressBar.classList.add('bg-danger');
        statusText.textContent = 'Nätverksfel vid uppladdning.';
    };

    xhr.send(formData);
});

// Remove local video
function removeLocalVideo() {
    document.getElementById('video_type_field').value = '';
    document.getElementById('video_filename_field').value = '';
    document.getElementById('video-preview-container').style.display = 'none';
    document.getElementById('video_file_input').value = '';

    // Reset progress
    const progressContainer = document.getElementById('video-upload-progress');
    const progressBar = document.getElementById('video-progress-bar');
    progressContainer.style.display = 'none';
    progressBar.className = 'progress-bar progress-bar-striped progress-bar-animated';
    progressBar.style.width = '0%';
    progressBar.textContent = '0%';
}

// Audio upload (same pattern as video)
document.getElementById('audio_file_input').addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (!file) return;

    const progressContainer = document.getElementById('audio-upload-progress');
    const progressBar = document.getElementById('audio-progress-bar');
    const statusText = document.getElementById('audio-upload-status');

    progressContainer.style.display = 'block';
    progressBar.className = 'progress-bar progress-bar-striped progress-bar-animated bg-success';
    progressBar.style.width = '0%';
    progressBar.textContent = '0%';
    statusText.textContent = 'Laddar upp...';

    const formData = new FormData();
    formData.append('audio', file);
    formData.append('csrf_token', CSRF_TOKEN);

    const xhr = new XMLHttpRequest();
    xhr.open('POST', 'upload_audio.php', true);

    xhr.upload.onprogress = function(ev) {
        if (ev.lengthComputable) {
            const pct = Math.round((ev.loaded / ev.total) * 100);
            progressBar.style.width = pct + '%';
            progressBar.textContent = pct + '%';
        }
    };

    xhr.onload = function() {
        if (xhr.status === 200) {
            try {
                const data = JSON.parse(xhr.responseText);
                if (data.success) {
                    progressBar.classList.remove('progress-bar-animated', 'progress-bar-striped');
                    progressBar.style.width = '100%';
                    progressBar.textContent = 'Klar!';
                    statusText.textContent = '';

                    document.getElementById('audio_filename_field').value = data.url;

                    const previewContainer = document.getElementById('audio-preview-container');
                    const previewAudio = document.getElementById('audio-preview');
                    if (previewAudio) {
                        previewAudio.src = '../upload/audio/' + data.url;
                        previewAudio.load();
                    }
                    previewContainer.style.display = 'block';
                } else {
                    progressBar.classList.remove('bg-success');
                    progressBar.classList.add('bg-danger');
                    statusText.textContent = 'Fel: ' + (data.error || 'Okänt fel');
                }
            } catch (err) {
                progressBar.classList.remove('bg-success');
                progressBar.classList.add('bg-danger');
                statusText.textContent = 'Fel: ' + xhr.responseText.substring(0, 200);
            }
        } else {
            progressBar.classList.remove('bg-success');
            progressBar.classList.add('bg-danger');
            statusText.textContent = 'Uppladdningen misslyckades (HTTP ' + xhr.status + ')';
        }
    };

    xhr.onerror = function() {
        progressBar.classList.remove('bg-success');
        progressBar.classList.add('bg-danger');
        statusText.textContent = 'Nätverksfel vid uppladdning.';
    };

    xhr.send(formData);
});

function removeLocalAudio() {
    document.getElementById('audio_filename_field').value = '';
    document.getElementById('audio-preview-container').style.display = 'none';
    document.getElementById('audio_file_input').value = '';
    const audioEl = document.getElementById('audio-preview');
    if (audioEl) { audioEl.pause(); audioEl.removeAttribute('src'); audioEl.load(); }

    const progressContainer = document.getElementById('audio-upload-progress');
    const progressBar = document.getElementById('audio-progress-bar');
    progressContainer.style.display = 'none';
    progressBar.className = 'progress-bar progress-bar-striped progress-bar-animated bg-success';
    progressBar.style.width = '0%';
    progressBar.textContent = '0%';
}
</script>
