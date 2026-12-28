<?php
/**
 * Extern säkerhetsgranskning mot 31c0d36 (inkom 2026-12-28): granskarens
 * angrepp ska inte längre fungera. Fallen följer rapportens poc.php.
 *
 *  1  kod på servern via kursbilden (+ radering av upload/.htaccess och filer utanför)
 *  2  skript i lektionstext förbi cleanHtml()
 *  3  citerad e-postadress placeras i annan organisation
 *  4  skript i deltagares e-postadress i raderingsdialogen
 *  5  API-nyckel för huvuddomän når annan orgs underdomän
 *  6  vanlig admin raderar superadmin
 *  9  SVG-ikon med skript
 * 10  vanlig användare skickar sms
 * 11  kurstitel med radbrytningar i mejlrubriken
 * 12  liten PPTX skriver hundratals MB
 * 13  kom-ihåg-mig-kakan saknar Secure
 * 14  gissningsbara intygsnummer
 */
require __DIR__ . '/lib.php';
reseed();
db()->exec(file_get_contents(__DIR__ . '/../migrations/053_login_codes.sql'));
dbExec("DELETE FROM login_codes");
mailSinkStart();

$up = '/var/www/html/public/upload';
class Anon extends Client {
    public function __construct() { $this->email = ''; $this->get('/index.php'); }
}
function upload(Client $c, string $path, array $f, string $field, string $name, string $type, string $data): Client {
    if ($c->csrf === null) $c->fetchCsrf();
    $b = 'x' . bin2hex(random_bytes(8)); $s = ''; $f += ['csrf_token' => $c->csrf];
    foreach ($f as $k => $v) $s .= "--$b\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
    $s .= "--$b\r\nContent-Disposition: form-data; name=\"$field\"; filename=\"$name\"\r\nContent-Type: $type\r\n\r\n$data\r\n--$b--\r\n";
    return $c->request('POST', $path, $s, ["Content-Type: multipart/form-data; boundary=$b", 'X-CSRF-Token: ' . $c->csrf]);
}
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
$lesson = ['course_id' => 100, 'title' => 'Lektion 1', 'content' => '<p>x</p>', 'status' => 'active', 'lesson_type' => 'lesson', 'estimated_duration' => 5];
$course = ['title' => 'A1', 'description' => 'd', 'status' => 'active'];

section('1. Kursbild: PHP-fil körs inte och skyddet går inte att radera');
file_put_contents("$up/.htaccess", "# test\n");
$e = new Client('red-a@orga.test'); $e->fetchCsrf();
upload($e, '/admin/edit_course.php?id=100', $course, 'image', 'x.php', 'image/png', '<?php echo "MARKER ", 6*7;');
$bild = (string)(dbOne('SELECT image_url i FROM courses WHERE id=100')['i'] ?? '');
check(!preg_match('/\.php$/i', $bild), 'x.php med falsk Content-Type sparas inte som kursbild', $bild);
check(!glob("$up/*x.php"), 'ingen .php-fil hamnar i upload/');
upload($e, '/admin/edit_course.php?id=100', $course, 'image', 'riktig.png', 'image/png', $png);
$bild = (string)(dbOne('SELECT image_url i FROM courses WHERE id=100')['i'] ?? '');
check((bool)preg_match('/^[a-f0-9]{32}\.png$/', $bild), 'riktig bild får slumpat namn med ändelse ur innehållet', $bild);
$e->post('/admin/edit_lesson.php?id=1001&course_id=100', $lesson + ['image_url' => '.htaccess']);
check((dbOne('SELECT image_url i FROM lessons WHERE id=1001')['i'] ?? '') !== '.htaccess', 'image_url=.htaccess sparas inte på lektionen');
$e->post('/admin/edit_lesson.php?id=1001&course_id=100', $lesson + ['image_url' => '']);
clearstatcache();
check(file_exists("$up/.htaccess"), 'upload/.htaccess finns kvar efter två sparningar');
file_put_contents("$up/zz_rce.php", '<?php echo "MARKER ", 6*7;');
$a = (new Anon())->get('/upload/zz_rce.php');
check($a->status === 403 && strpos($a->body, 'MARKER') === false, 'PHP i upload/ körs inte (vhost-regeln, oberoende av .htaccess)', "HTTP $a->status");
unlink("$up/zz_rce.php");
file_put_contents("$up/zz_sida.html", '<script>alert(1)</script>');
check((new Anon())->get('/upload/zz_sida.html')->status === 403, 'HTML i upload/ lämnas inte ut');
unlink("$up/zz_sida.html");

section('1b. Import med image_url utanför upload/ raderar inget');
$offer = '/tmp/zz_granskning/offer.txt';   // utanför upload/, raderbar för www-data
@mkdir(dirname($offer), 0777, true); @chown(dirname($offer), 'www-data'); file_put_contents($offer, 'signerat'); @chown($offer, 'www-data');
$j = json_encode(['course' => ['title' => 'Imp-granskning', 'description' => 'd', 'image_url' => '../../../../tmp/zz_granskning/offer.txt'], 'lessons' => []]);
$bnd = 'xb'; $e->request('POST', '/admin/import.php', "--$bnd\r\nContent-Disposition: form-data; name=\"csrf_token\"\r\n\r\n$e->csrf\r\n--$bnd\r\nContent-Disposition: form-data; name=\"course_file\"; filename=\"c.json\"\r\nContent-Type: application/json\r\n\r\n$j\r\n--$bnd--\r\n",
    ["Content-Type: multipart/form-data; boundary=$bnd", 'X-Requested-With: XMLHttpRequest']);
$imp = dbOne("SELECT id, image_url FROM courses WHERE title='Imp-granskning'");
check($imp && empty($imp['image_url']), 'importerad kurs får inget bildnamn utanför upload/', json_encode($imp));
if ($imp) upload($e, '/admin/edit_course.php?id=' . $imp['id'], $course, 'image', 'a.png', 'image/png', $png);
clearstatcache();
check(file_exists($offer), 'filen utanför upload/ finns kvar');
@unlink($offer);

section('2. Skript i lektionstext');
$p = '<p style=\'color:red" on<focus=alert(document.domain) tabindex=1 autofocus x="\'>text</p>';
(new Client('red-a@orga.test'))->post('/admin/edit_lesson.php?id=1001&course_id=100', ['content' => $p] + $lesson);
$l = (new Client('anv-a@orga.test'))->get('/lesson.php?id=1001');
$dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="utf-8">' . $l->body);
$farliga = 0; foreach ((new DOMXPath($dom))->query('//*[@onfocus or @autofocus or @tabindex="1"]') as $_) $farliga++;
check($farliga === 0, 'inget element med onfocus/autofocus i den visade lektionen', "$farliga st");
check(strpos($l->body, '>text</p>') !== false, 'texten visas fortfarande');

section('3/4. Citerade e-postadresser');
foreach (['"x@orgb.test@"@attacker.test', '"<img/src/onerror=alert(1)>"@attacker.test', 'a@b@orga.test'] as $q) {
    $a = new Anon(); $a->post('/index.php', ['email' => $q]);
    check(!dbOne('SELECT 1 FROM login_codes WHERE email = ?', [$q]) && !dbOne('SELECT 1 FROM users WHERE email = ?', [$q]), "ingen kod och inget konto för $q");
}
$pp = file_get_contents('/var/www/html/public/admin/public_participants.php');
check(strpos($pp, "'<li>' + c.dataset.email") === false && strpos($pp, 'li.textContent = c.dataset.email') !== false, 'raderingsdialogen sätter adressen som text');

section('5. API-nyckel för huvuddomän');
dbExec("INSERT INTO organizations (id,name,has_pub_agreement) VALUES (50,'Org P',1),(51,'Org Q',1)");
dbExec("INSERT INTO organization_domains (organization_id,domain,is_primary) VALUES (50,'region.test',1),(51,'school.region.test',1)");
dbExec("INSERT INTO users (id,email,name,verified_at,role,is_admin) VALUES (50,'admin@region.test','P',NOW(),'student',1),(51,'admin@school.region.test','Q',NOW(),'student',1),(52,'anv@sub.region.test','R',NOW(),'student',0)");
$pa = new Client('admin@region.test'); $pa->fetchCsrf();
$pa->post('/admin/api_keys.php', ['action' => 'toggle_sync', 'domain' => 'region.test', 'sync_enabled' => 1]);
$pa->post('/admin/api_keys.php', ['action' => 'generate_key', 'domain' => 'region.test', 'description' => 'x']); if ($pa->status == 302) $pa->get('/admin/api_keys.php');
preg_match('/stm_[a-f0-9]{60}/', $pa->body, $m);
check(!empty($m[0]), 'nyckel för region.test skapad');
$an = new Anon();
$an->request('POST', '/api/sync_users.php', json_encode(['users' => [['email' => 'admin@school.region.test', 'delete' => true]]]), ['Authorization: Bearer ' . ($m[0] ?? ''), 'Content-Type: application/json']);
check((bool)dbOne('SELECT id FROM users WHERE id=51'), 'synk med nyckeln raderar inte den andra orgens admin', "HTTP $an->status");
require_once '/var/www/html/include/config.php'; require_once '/var/www/html/include/database.php'; require_once '/var/www/html/include/api_helpers.php';
check(!domainCoversEmailDomain('region.test', 'school.region.test'), 'nyckeln för region.test täcker inte school.region.test (annan org)');
check(domainCoversEmailDomain('region.test', 'sub.region.test'), 'oregistrerad underdomän täcks fortfarande (dokumenterat beteende)');
check(!domainCoversEmailDomain('region.test', 'x.school.region.test'), 'inte heller underdomän till den andra orgens domän');

section('6. Vanlig admin och superadmin');
dbExec("INSERT INTO users (id,email,name,verified_at,role,is_admin) VALUES (90,'colleague@sambruk.se','C',NOW(),'admin',1)");
$super = dbOne("SELECT id FROM users WHERE role='super_admin' ORDER BY id LIMIT 1");
(new Client('colleague@sambruk.se'))->post('/admin/users.php', ['action' => 'delete_user', 'user_id' => $super['id']]);
check((bool)dbOne('SELECT id FROM users WHERE id=?', [$super['id']]), 'superadmin finns kvar efter raderingsförsök');
(new Client('colleague@sambruk.se'))->post('/admin/users.php', ['action' => 'toggle_admin', 'user_id' => $super['id'], 'is_admin' => 0]);
check((int)dbOne('SELECT is_admin a FROM users WHERE id=?', [$super['id']])['a'] === 1 || dbOne('SELECT role r FROM users WHERE id=?', [$super['id']])['r'] === 'super_admin', 'superadmins roll orörd');

section('7. Utelåsning');
dbExec("DELETE FROM login_codes WHERE email = 'las-a@orga.test'");
for ($i = 0; $i < 4; $i++) { $x = new Anon(); $x->post('/index.php', ['email' => 'las-a@orga.test']);
    for ($j = 0; $j < 5; $j++) { $x->get('/index.php'); $x->post('/index.php', ['login_code' => '000000']); } }
$v = new Anon(); $v->post('/index.php', ['email' => 'las-a@orga.test']); $v->get('/index.php');
$v->post('/index.php', ['login_code' => (string)lastLoginCode('las-a@orga.test')]);
check(strpos($v->body, 'felaktiga koder') === false && dbOne("SELECT 1 FROM login_codes WHERE email='las-a@orga.test' AND used_at IS NOT NULL"),
    'offret loggar in trots 20 felaktiga försök från andra webbläsare', snippet($v->body, 160));

section('9. SVG-ikon');
dbExec('UPDATE organizations SET icon_url=NULL WHERE id=3');
upload(new Client('admin-b@orgb.test'), '/admin/organization_icon.php', [], 'icon', 'a.svg', 'image/svg+xml',
    '<x:svg xmlns:x="http://www.w3.org/2000/svg"><x:script>alert(document.domain)</x:script></x:svg>');
check(empty(dbOne('SELECT icon_url i FROM organizations WHERE id=3')['i']), 'SVG tas inte emot som ikon');

section('10. SMS från vanlig användare');
$u = new Client('anv-a@orga.test'); $u->fetchCsrf(); $u->get('/pub_agreement.php'); if (!$u->csrf) $u->fetchCsrf();
$u->post('/pub_agreement_ajax.php', ['action' => 'send_sms', 'phone' => '+46700000001']);
check($u->status === 403 && empty($u->json()['success']), 'vanlig användare nekas', "HTTP $u->status");

section('11. Kurstitel med radbrytningar');
(new Client('red-a@orga.test'))->post('/admin/edit_course.php?id=100', ['title' => "Notice\r\nReply-To: outsider@attacker.test"] + $course);
$t = dbOne('SELECT title FROM courses WHERE id=100')['title'];
check(strpos($t, "\n") === false && strpos($t, "\r") === false, 'titeln sparas utan radbrytningar', json_encode($t));
require_once '/var/www/html/include/mail.php';
check(mailRensaRubrik("A\r\nReply-To: x@y") === 'A Reply-To: x@y', 'mailRensaRubrik tar bort CR/LF');

section('12. PPTX med samma stora bild på många slides');
$z = new ZipArchive(); $z->open($f = '/tmp/zz_b.pptx', ZipArchive::CREATE | ZipArchive::OVERWRITE);
for ($i = 1; $i <= 4; $i++) { $z->addFromString("ppt/slides/slide$i.xml", '<p:sld xmlns:p="p" xmlns:a="a"><a:t>x</a:t></p:sld>');
    $z->addFromString("ppt/slides/_rels/slide$i.xml.rels", '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="r" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../media/i.png"/></Relationships>'); }
$z->addFromString('ppt/media/i.png', str_repeat("\0", 50 << 20)); $z->close();
$fore = glob("$up/pptx_*") ?: [];
upload(new Client('red-a@orga.test'), '/admin/ajax/import_pptx.php', [], 'pptx_file', 'b.pptx', 'application/zip', file_get_contents($f));
$nya = array_diff(glob("$up/pptx_*") ?: [], $fore);
$mb = array_sum(array_map('filesize', $nya)) >> 20;
check($mb < 5, "uppackningen skriver inte hundratals MB ($mb MB)");
array_map('unlink', $nya); @unlink($f);

section('13. Kom-ihåg-mig-kakan');
$a = new Anon(); $a->post('/index.php', ['email' => 'anv-a@orga.test', 'remember_me' => '1']);
$kod = lastLoginCode('anv-a@orga.test'); $a->get('/index.php');
$ch = curl_init(BASE . '/index.php');
curl_setopt_array($ch, [CURLOPT_HEADER => 1, CURLOPT_RETURNTRANSFER => 1,
    CURLOPT_POSTFIELDS => http_build_query(['csrf_token' => $a->csrf, 'login_code' => (string)$kod]),
    CURLOPT_HTTPHEADER => ['Host: ' . HOST, 'X-Forwarded-Proto: https', 'Cookie: PHPSESSID=' . $a->cookies['PHPSESSID']]]);
preg_match('/^Set-Cookie: remember_token=[^;\r\n]+[^\r\n]*/mi', (string)curl_exec($ch), $m);
check(!empty($m[0]) && stripos($m[0], 'secure') !== false, 'remember_token har Secure bakom TLS-proxyn', $m[0] ?? 'ingen remember_token-kaka');

section('14. Intygsnummer');
$g = file_get_contents('/var/www/html/include/gamification.php');
check((bool)preg_match('/\$certNumber = [^;]*random_bytes\(/', $g) && !preg_match('/\$certNumber = [^;]*md5\(/', $g), 'nya intygsnummer slumpas');

done();
