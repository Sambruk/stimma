<?php
/**
 * Stimma - Publik kursregistrering
 *
 * Anonym landningssida för externa deltagare. Admin genererar en unik länk per
 * publik kurs och delar den. Användaren registrerar sig med e-post + namn, får
 * en inloggningskod i sin inkorg, och när koden godkänns skapas public_course_access
 * automatiskt (completeLogin i auth.php). Användaren får access_mode='public_only' om de
 * inte redan finns i users-tabellen.
 *
 * URL-mönster: /public_register.php?course_id=X&token=HEX
 */

require_once 'include/config.php';
require_once 'include/database.php';
require_once 'include/functions.php';
require_once 'include/auth.php';
require_once 'include/mail.php';

$courseId = isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0;
$token = $_GET['token'] ?? '';

// Validera kurs + token innan vi renderar något — fel länk = 404-liknande svar
$course = validatePublicRegistrationToken($courseId, $token);
if (!$course) {
    http_response_code(404);
    $page_title = 'Registreringslänken är inte giltig';
    ?>
    <!DOCTYPE html>
    <html lang="sv"><head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($page_title) ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    </head><body>
    <div class="container py-5">
        <div class="row justify-content-center"><div class="col-12 col-md-6">
            <div class="alert alert-warning">
                <h4><i class="bi bi-exclamation-triangle-fill me-2"></i>Länken är inte giltig</h4>
                <p class="mb-0">Den här registreringslänken finns inte eller har gått ut. Kontakta kursens administratör för en ny länk.</p>
            </div>
        </div></div>
    </div>
    </body></html>
    <?php
    exit;
}

$error = null;
$success = null;

// Kursens organisation är personuppgiftsansvarig för de externa deltagarna och
// Sambruk biträde enligt organisationens PUB-avtal. Utan avtal tas inga nya
// anmälningar emot (t.ex. om avtalet har ogiltigförklarats), 2026-12-08.
$ansvarig = publicCourseController($course);
$tarEmot = $ansvarig['har_pub'];

// Hastighetsbegränsning per IP + e-post (enkel sessionsbaserad — räcker mot
// snabb abuse, bot-trafik får inloggningskoden som gatekeeper ändå).
function publicRegisterRateLimit($email) {
    $key = 'pub_reg_' . md5(strtolower($email) . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
    $now = time();
    $window = 300; // 5 min
    $max = 3;      // 3 försök per 5 min
    if (!isset($_SESSION[$key])) {
        $_SESSION[$key] = ['count' => 0, 'reset_at' => $now + $window];
    }
    if ($_SESSION[$key]['reset_at'] < $now) {
        $_SESSION[$key] = ['count' => 0, 'reset_at' => $now + $window];
    }
    $_SESSION[$key]['count']++;
    return $_SESSION[$key]['count'] <= $max;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $error = 'Ogiltig säkerhetstoken. Försök igen.';
    } else {
        $email = trim(strtolower($_POST['email'] ?? ''));
        $name = trim($_POST['name'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Ange en giltig e-postadress.';
        } elseif ($name === '' || mb_strlen($name) < 2) {
            $error = 'Ange ditt namn.';
        } elseif (mb_strlen($name) > 150) {
            $error = 'Namnet är för långt (max 150 tecken).';
        } elseif (!$tarEmot) {
            $error = 'Kursen tar inte emot nya anmälningar just nu.';
        } elseif (empty($_POST['info_kvitterad'])) {
            $error = 'Bekräfta att du har tagit del av informationen om hur dina uppgifter hanteras.';
        } elseif (!publicRegisterRateLimit($email)) {
            $error = 'För många försök. Vänta några minuter och försök igen.';
        } else {
            // Skapa användaren om hen är ny — access_mode = public_only. Befintliga
            // användare rörs inte (deras access_mode behålls).
            $existing = queryOne(
                "SELECT id, access_mode, role, is_admin FROM " . DB_DATABASE . ".users WHERE email = ? LIMIT 1",
                [$email]
            );
            // Vanligt konto från en domän som inte längre är vitlistad (organisationen har lämnat
            // Sambruk): registrering på en publik kurs ger bara publik åtkomst – annars blir det
            // en väg runt inloggningsspärren i index.php (2026-11-24). Admins rörs inte.
            if ($existing && ($existing['access_mode'] ?? 'domain') !== 'public_only'
                && empty($existing['is_admin']) && !in_array($existing['role'] ?? '', ['admin', 'super_admin'], true)
                && !isDomainAllowed(substr(strrchr($email, '@'), 1))) {
                execute("UPDATE " . DB_DATABASE . ".users SET access_mode = 'public_only', updated_at = updated_at WHERE id = ?", [$existing['id']]);
                logActivity($email, "access_mode nedgraderad: domain → public_only (domänen inte vitlistad, publik registrering)");
                $existing['access_mode'] = 'public_only';
            }
            if (!$existing) {
                execute(
                    "INSERT INTO " . DB_DATABASE . ".users (email, name, access_mode, created_at) VALUES (?, ?, 'public_only', NOW())",
                    [$email, $name]
                );
            } elseif (empty($existing['access_mode'])) {
                // Gamla rader utan värde — sätt default
                execute("UPDATE " . DB_DATABASE . ".users SET access_mode = 'domain' WHERE id = ?", [$existing['id']]);
            } else if ($existing['access_mode'] === 'public_only') {
                // Uppdatera namnet om det skiljer sig (låter deltagare korrigera sitt namn)
                execute("UPDATE " . DB_DATABASE . ".users SET name = ? WHERE id = ? AND (name IS NULL OR name = '')", [$name, $existing['id']]);
            }

            // Redan inloggad med samma e-postadress (session eller kom-ihåg-mig):
            // ge kursen direkt. Annars skickades en kod som aldrig behövde anges,
            // och anmälan blev liggande oinlöst (ärende kurs 139, 2026-12-22).
            $inloggad = null;
            if (isLoggedIn()) {
                $inloggad = strtolower((string)($_SESSION['user_email'] ?? ''));
            } elseif ($ihagkommen = validateRememberToken()) {
                createLoginSession($ihagkommen);
                $inloggad = strtolower((string)$ihagkommen['email']);
            }
            if ($inloggad !== null && $inloggad === $email) {
                $uid = (int)queryOne("SELECT id FROM " . DB_DATABASE . ".users WHERE email = ? LIMIT 1", [$email])['id'];
                grantPublicCourseAccess($uid, (int)$course['id']);
                logActivity($email, 'Publik anmälan till kurs ' . (int)$course['id']
                    . ': informationen om personuppgifter kvitterad (ansvarig: ' . $ansvarig['namn'] . ')');
                logActivity($email, 'Publik anmälan till kurs ' . (int)$course['id'] . ' inlöst direkt (redan inloggad)');
                if (!empty($course['sequential_mode'])) {
                    $forsta = queryOne("SELECT id FROM " . DB_DATABASE . ".lessons WHERE course_id = ? ORDER BY sort_order ASC LIMIT 1", [(int)$course['id']]);
                    if ($forsta) redirect('lesson.php?id=' . (int)$forsta['id']);
                }
                redirect('index.php');
                exit;
            }

            // Skicka inloggningskod (2026-10-16). Registreringen kopplas till
            // kodbegärans request_id och fullföljs när koden godkänns
            // (completeLogin i auth.php). Koden skrivs in på inloggningssidan.
            $skickad = sendLoginCode($email);
            if ($skickad['ok']) {
                logActivity($email, 'Publik anmälan till kurs ' . (int)$course['id']
                    . ': informationen om personuppgifter kvitterad (ansvarig: ' . $ansvarig['namn'] . ')');
                $expiryMin = (int)getenv('AUTH_TOKEN_EXPIRY_MINUTES') ?: 15;
                execute(
                    "INSERT INTO " . DB_DATABASE . ".public_registration_intents
                     (verification_token, email, course_id, name, expires_at)
                     VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))
                     ON DUPLICATE KEY UPDATE email = VALUES(email), course_id = VALUES(course_id), name = VALUES(name), expires_at = VALUES(expires_at)",
                    [$skickad['request_id'], $email, $course['id'], $name, $expiryMin]
                );
                // Samma svar oavsett om e-posten redan fanns — undviker e-post-enumeration.
                redirect('index.php');
                exit;
            } else {
                $error = 'Det gick inte att skicka e-postmeddelandet just nu. Försök igen.';
            }
        }
    }
}

$page_title = 'Registrera dig för ' . $course['title'];
?>
<!DOCTYPE html>
<html lang="sv">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($page_title) ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="include/css/style.css" rel="stylesheet">
</head>
<body>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-12 col-md-7 col-lg-5">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <div class="text-center mb-4">
                        <img src="images/stimma-logo-transparent.png" height="80" alt="Stimma">
                    </div>
                    <h1 class="h4 text-center mb-3">Registrera dig för kursen</h1>
                    <h2 class="h5 text-primary text-center mb-4"><?= htmlspecialchars($course['title']) ?></h2>

                    <?php if (!empty($course['description'])): ?>
                    <p class="text-muted small"><?= nl2br(htmlspecialchars($course['description'])) ?></p>
                    <hr>
                    <?php endif; ?>

                    <?php if ($success): ?>
                        <div class="alert alert-success">
                            <i class="bi bi-envelope-paper-fill me-2"></i>
                            <strong>Kod på väg!</strong>
                            <p class="mb-0 mt-2"><?= htmlspecialchars($success) ?></p>
                        </div>
                    <?php else: ?>
                        <?php if ($error): ?>
                            <div class="alert alert-danger">
                                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                                <?= htmlspecialchars($error) ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!$tarEmot): ?>
                        <div class="alert alert-warning">
                            <i class="bi bi-pause-circle me-2" aria-hidden="true"></i>
                            Kursen tar inte emot nya anmälningar just nu. Kontakta den som delade länken med dig.
                        </div>
                        <?php else: ?>
                        <p class="small text-muted">
                            Fyll i dina uppgifter så skickar vi en kod till din e-post.
                            När du har skrivit in koden kopplas du till kursen och kan börja studera direkt.
                            Du får endast tillgång till den här kursen.
                        </p>

                        <form method="post" action="public_register.php?course_id=<?= (int)$course['id'] ?>&token=<?= htmlspecialchars($token) ?>">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                            <div class="form-floating mb-3">
                                <input type="email" class="form-control" id="email" name="email" placeholder="namn@exempel.se" required maxlength="150"
                                       value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                                <label for="email">E-postadress</label>
                            </div>
                            <div class="form-floating mb-3">
                                <input type="text" class="form-control" id="name" name="name" placeholder="Ditt namn" required maxlength="150"
                                       value="<?= htmlspecialchars($_POST['name'] ?? '') ?>">
                                <label for="name">Ditt namn</label>
                            </div>
                            <details class="border rounded p-2 mb-3 small" id="personuppgifter">
                                <summary class="fw-semibold">Så hanteras dina personuppgifter</summary>
                                <div class="mt-2">
                                    <?php if ($ansvarig['sambruk_egen']): ?>
                                    <p class="mb-2">
                                        <strong>Sambruk</strong> erbjuder kursen, driver Stimma och är personuppgiftsansvarig för dina uppgifter.
                                    </p>
                                    <?php else: ?>
                                    <p class="mb-2">
                                        <strong><?= htmlspecialchars($ansvarig['namn']) ?></strong> erbjuder kursen och är
                                        personuppgiftsansvarig för dina uppgifter. Sambruk driver Stimma och behandlar uppgifterna
                                        för <?= htmlspecialchars($ansvarig['namn_gen']) ?> räkning enligt ett personuppgiftsbiträdesavtal.
                                    </p>
                                    <?php endif; ?>
                                    <p class="mb-1">Det här sparas:</p>
                                    <ul class="mb-2">
                                        <li>din e-postadress och ditt namn</li>
                                        <li>vilka lektioner du har gått igenom och dina svar på kunskapsfrågorna</li>
                                        <li>frågor du ställer till kursens AI-stöd, om kursen har ett sådant</li>
                                        <li>inloggningar och andra händelser, för säkerhet och felsökning</li>
                                    </ul>
                                    <p class="mb-2">
                                        Uppgifterna används för att du ska kunna gå kursen, få påminnelser om den och för
                                        <?= htmlspecialchars($ansvarig['namn_gen']) ?> uppföljning av kursen. De säljs inte och används inte för reklam.
                                    </p>
                                    <p class="mb-2">
                                        Ditt konto med kursresultat raderas automatiskt när du inte har loggat in på 6 månader.
                                        Du kan när som helst lämna kursen själv, eller be <?= htmlspecialchars($ansvarig['namn']) ?> att radera dina uppgifter tidigare.
                                    </p>
                                    <p class="mb-0">
                                        Du har rätt att få veta vilka uppgifter som finns om dig, att få fel rättade och att klaga hos
                                        Integritetsskyddsmyndigheten (imy.se). Frågor ställer du till <?= htmlspecialchars($ansvarig['namn_gen']) ?> dataskyddsombud.
                                    </p>
                                </div>
                            </details>
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" id="info_kvitterad" name="info_kvitterad" value="1" required
                                       <?= !empty($_POST['info_kvitterad']) ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="info_kvitterad">
                                    Jag har tagit del av informationen om hur mina personuppgifter hanteras.
                                </label>
                            </div>
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="bi bi-envelope me-1"></i>Skicka kod
                            </button>
                        </form>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
            <p class="text-center text-muted small mt-3">
                Drivs av <a href="https://stimma.sambruk.se" class="text-muted">Stimma</a>
            </p>
        </div>
    </div>
</div>
</body>
</html>
