<?php
/**
 * Publika kurser och PUB-avtalet (2026-12-08): en kurs får bara göras publik om kursens
 * organisation har tecknat PUB-avtal – de externa deltagarnas uppgifter behandlas för
 * organisationens räkning. En redan publik kurs går alltid att stänga av.
 */
require __DIR__ . '/lib.php';
reseed();

$a = new Client('admin-a@orga.test');

section('Med PUB-avtal');
$a->post('/admin/ajax/toggle_public_course.php', ['course_id' => 100, 'is_public' => 1]);
check(($a->json()['success'] ?? false) && (int)dbOne("SELECT is_public n FROM courses WHERE id = 100")['n'] === 1,
    'kursen kan göras publik', snippet($a->body));
$a->get('/admin/edit_course.php?id=100');
check(strpos($a->body, 'Org A är personuppgiftsansvarig') !== false, 'kursredigeringen berättar vem som är ansvarig', snippet($a->body));
$a->post('/admin/ajax/toggle_public_course.php', ['course_id' => 100, 'is_public' => 0]);

section('Utan PUB-avtal');
dbExec("UPDATE organizations SET has_pub_agreement = 0 WHERE id = 2");
dbExec("UPDATE domain_settings SET has_pub_agreement = 0 WHERE domain = 'orga.test'");
$a->post('/admin/ajax/toggle_public_course.php', ['course_id' => 100, 'is_public' => 1]);
$j = $a->json();
check(!($j['success'] ?? true) && strpos($j['message'] ?? '', 'PUB-avtal') !== false
    && (int)dbOne("SELECT is_public n FROM courses WHERE id = 100")['n'] === 0, 'kursen kan inte göras publik', snippet($a->body));
$a->get('/admin/edit_course.php?id=100');
check(preg_match('/id="publicCourseToggle"[^>]*disabled/s', $a->body) === 1 && strpos($a->body, 'har inte tecknat PUB-avtal') !== false,
    'växeln är avstängd och förklarad');
// Kurs 101 är redan publik: avstängning ska fortfarande fungera
$a->post('/admin/ajax/toggle_public_course.php', ['course_id' => 101, 'is_public' => 0]);
check(($a->json()['success'] ?? false) && (int)dbOne("SELECT is_public n FROM courses WHERE id = 101")['n'] === 0,
    'en redan publik kurs går att stänga av', snippet($a->body));

done();
