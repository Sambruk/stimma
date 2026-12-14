<?php
/**
 * Sambruks baskurser i Kopiera kurs (2026-12-14).
 *
 * Visar att:
 *  - admin ser sektionen med de publicerade kurser som Sambruk taggat Baskurs,
 *    men inte opublicerade baskurser, Sambruks övriga kurser eller andras Baskurs-taggar
 *  - redaktörer inte ser sektionen och inte kan kopiera i ett svep
 *  - flera baskurser kopieras i ett svep, inaktiva, med lektioner och samma logg som enskild kopiering
 *  - servern bara kopierar baskurser, oavsett vad formuläret skickar
 *  - redan kopierade kurser visas som kopierade, även kopior som bytt namn
 */
require __DIR__ . '/lib.php';
reseed();

dbExec("INSERT INTO courses (id, title, description, status, organization_domain, author_id, sort_order) VALUES
    (300, 'Baskurs Ett', 'Grundkurs ett', 'active', 'sambruk.se', 1, 1),
    (301, 'Baskurs Två', 'Grundkurs två', 'active', 'sambruk.se', 1, 2),
    (302, 'Baskurs Under granskning', 'Ej publicerad', 'inactive', 'sambruk.se', 1, 3),
    (303, 'Vanlig Sambrukkurs', 'Ingen tagg', 'active', 'sambruk.se', 1, 4)");
dbExec("INSERT INTO lessons (id, course_id, title, content, status, sort_order, lesson_type) VALUES
    (3001, 300, 'L1', '<p>x</p>', 'active', 1, 'lesson'), (3002, 300, 'L2', '<p>y</p>', 'active', 2, 'lesson'),
    (3011, 301, 'L1', '<p>z</p>', 'active', 1, 'lesson')");
dbExec("INSERT INTO tags (id, name, organization_domain) VALUES (50, 'Baskurs', 'sambruk.se'), (51, 'Baskurs', 'orgb.test')");
dbExec("INSERT INTO course_tags (course_id, tag_id) VALUES (300, 50), (301, 50), (302, 50), (200, 51)");

section('Admin A ser Sambruks baskurser');
$a = new Client('admin-a@orga.test');
$a->get('/admin/copy_course.php');
$sek = (string)strstr((string)strstr($a->body, 'id="baskurser"'), '<!-- Kurslista per organisation -->', true);
check($a->status === 200 && $sek !== '', 'sektionen finns', (string)$a->status);
check(strpos($sek, 'Baskurs Ett') !== false && strpos($sek, 'Baskurs Två') !== false, 'publicerade baskurser listas');
check(strpos($sek, 'Under granskning') === false, 'opublicerad baskurs listas inte');
check(strpos($sek, 'Vanlig Sambrukkurs') === false, 'otaggad Sambrukkurs listas inte');
check(strpos($sek, 'B1 Kurs i org B') === false, 'annan organisations Baskurs-tagg räknas inte');
check(strpos($sek, 'Inte kopierad') !== false && strpos($sek, 'Markera alla som inte är kopierade (2)') !== false, 'inget är kopierat');

section('Redaktör ser inte sektionen');
$r = new Client('red-a@orga.test');
$r->get('/admin/copy_course.php');
check($r->status === 200 && strpos($r->body, 'id="baskurser"') === false, 'ingen sektion för redaktör');
$r->post('/admin/copy_course.php', ['action' => 'copy_baskurser', 'course_ids' => [300]]);
check(!dbOne("SELECT 1 FROM courses WHERE organization_domain = 'orga.test' AND title LIKE 'Baskurs Ett%'"), 'redaktör kan inte kopiera i ett svep');

section('Admin A kopierar i ett svep');
$fore = (int)dbOne("SELECT COUNT(*) n FROM courses")['n'];
$a->post('/admin/copy_course.php', ['action' => 'copy_baskurser', 'course_ids' => [300, 301, 302, 303, 200]]);
check($a->status === 302 && strpos($a->redirectedTo(), 'copy_course.php#baskurser') !== false, 'tillbaka till sektionen', $a->redirectedTo());
check((int)dbOne("SELECT COUNT(*) n FROM courses")['n'] === $fore + 2, 'exakt två kurser skapades (bara giltiga baskurser)');
$k1 = dbOne("SELECT * FROM courses WHERE organization_domain = 'orga.test' AND title = 'Baskurs Ett (kopia)'");
check($k1 && $k1['status'] === 'inactive' && $k1['original_organization_domain'] === 'sambruk.se', 'kopian är inaktiv med ursprung sambruk.se');
check($k1 && (int)dbOne("SELECT COUNT(*) n FROM lessons WHERE course_id = ?", [$k1['id']])['n'] === 2, 'lektionerna följde med');
check($k1 && !dbOne("SELECT 1 FROM course_tags WHERE course_id = ?", [$k1['id']]), 'kopian får inte Sambruks Baskurs-tagg');
check((int)dbOne("SELECT COUNT(*) n FROM logs WHERE message LIKE 'Kopierade kurs | Kontext:%\"via\":\"baskurser\"%'")['n'] === 2, 'två loggposter som vid enskild kopiering');

section('Redan kopierat syns');
dbExec("UPDATE courses SET title = 'Vår egen grundkurs', status = 'active' WHERE id = ?", [$k1['id']]);
$a->get('/admin/copy_course.php');
$sek = (string)strstr((string)strstr($a->body, 'id="baskurser"'), '<!-- Kurslista per organisation -->', true);
check(substr_count($sek, 'aria-hidden="true"></i>Kopierad') === 2 && strpos($sek, 'Inte kopierad') === false, 'båda visas som kopierade', snippet($sek, 400));
check(strpos($sek, 'edit_course.php?id=' . $k1['id']) !== false && strpos($sek, '(publicerad)') !== false, 'omdöpt kopia hittas via loggen och länkas');
check(strpos($sek, 'Markera alla som inte är kopierade (0)') !== false, 'inget kvar att markera');

section('Org B påverkas inte');
$b = new Client('admin-b@orgb.test');
$b->get('/admin/copy_course.php');
check(strpos($b->body, 'Markera alla som inte är kopierade (2)') !== false, 'org B har inget kopierat');

section('Sambruk själv');
$s = new Client('super@sambruk.se');
$s->get('/admin/copy_course.php');
check(strpos($s->body, 'id="baskurser"') !== false && strpos($s->body, 'name="course_ids[]"') === false, 'Sambruk ser listan utan kopieringsformulär');

section('Knappen i kurslistan');
$a->get('/admin/courses.php');
check(strpos($a->body, 'copy_course.php#baskurser') !== false, 'admin har knappen Sambruks baskurser');
$r->get('/admin/courses.php');
check(strpos($r->body, 'copy_course.php#baskurser') === false, 'redaktör har ingen knapp');

done();
