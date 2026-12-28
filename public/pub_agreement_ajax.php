<?php
/**
 * Stimma - AJAX-endpoint för SMS-verifiering vid PUB-avtal
 * Copyright (C) 2025 Christian Alfredsson
 *
 * Hanterar send_sms och verify_sms via JSON-responses.
 */

require_once 'include/config.php';
require_once 'include/database.php';
require_once 'include/functions.php';
require_once 'include/auth.php';
require_once 'include/sms.php';

header('Content-Type: application/json; charset=UTF-8');

// Kräv inloggad användare
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Du måste vara inloggad.']);
    exit;
}

// Kräv POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Ogiltig metod.']);
    exit;
}

// Validera CSRF-token
$csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!validateCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Ogiltig säkerhetstoken. Ladda om sidan.']);
    exit;
}

$action = $_POST['action'] ?? '';

// Bara de som får teckna PUB-avtal (administratörer, samma krav som
// pub_agreement.php) får skicka sms. Förr räckte inloggning, och gränsen på
// fem sms låg i sessionen – ny inloggning gav fem nya (granskning 2026-12-28, fynd 10).
$smsAnvandare = queryOne("SELECT is_admin FROM " . DB_DATABASE . ".users WHERE id = ?", [$_SESSION['user_id'] ?? 0]);
if (!$smsAnvandare || (int)$smsAnvandare['is_admin'] !== 1) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Endast administratörer kan teckna PUB-avtal.']);
    exit;
}

switch ($action) {
    case 'send_sms':
        $phone = trim($_POST['phone'] ?? '');
        if (empty($phone)) {
            echo json_encode(['success' => false, 'error' => 'Telefonnummer måste anges.']);
            exit;
        }

        // Gräns i databasen, oberoende av session: 10 sms per konto och dygn.
        $skickade = queryOne("SELECT COUNT(*) AS n FROM " . DB_DATABASE . ".logs
                              WHERE email = ? AND message LIKE 'PUB-SMS skickat%' AND created_at > NOW() - INTERVAL 1 DAY",
                             [$_SESSION['user_email']]);
        if ((int)($skickade['n'] ?? 0) >= 10) {
            echo json_encode(['success' => false, 'error' => 'Maximalt antal SMS för i dag har nåtts. Försök igen i morgon eller kontakta Sambruk.']);
            exit;
        }

        $result = sendVerificationSms($phone);
        if (!empty($result['success'])) {
            logActivity($_SESSION['user_email'], 'PUB-SMS skickat', ['till' => substr(preg_replace('/\D/', '', $phone), -4)]);
        }
        echo json_encode($result);
        break;

    case 'verify_sms':
        $code = trim($_POST['code'] ?? '');
        if (empty($code) || !preg_match('/^\d{6}$/', $code)) {
            echo json_encode(['success' => false, 'error' => 'Ange en 6-siffrig kod.']);
            exit;
        }

        $result = verifySmsCode($code);
        echo json_encode($result);
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Okänd åtgärd.']);
        break;
}
