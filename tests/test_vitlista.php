<?php
/**
 * Vitlistan från CRM + manuella domäner (2026-11-24).
 *
 * Visar att:
 *  - synken skriver CRM-filen och slår ihop med de manuella till allowed_domains.txt
 *  - allowed_domains.txt skrivs om på plats (samma inode – Årshjulet bind-monterar filen)
 *  - en medlem som lämnar CRM:et försvinner, en manuell domän ligger kvar
 *  - fel från vitlistan, för få domäner eller för många bortfall lämnar listan orörd
 *  - manuell lägg till / ta bort påverkar inte CRM-domänerna
 *  - befintliga konton från ej vitlistad domän får ingen inloggningskod – utom admins
 *    och deltagare i publika kurser; publik registrering ger bara publik åtkomst
 */
require __DIR__ . '/lib.php';

// ---------------------------------------------------------------- synklogiken
$dir = sys_get_temp_dir() . '/vitlista-test-' . getmypid();
@mkdir($dir);
$port = 18999;
file_put_contents("$dir/router.php", '<?php
$f = __DIR__ . "/svar.json";
if (is_file(__DIR__ . "/status")) { http_response_code((int)file_get_contents(__DIR__ . "/status")); exit; }
header("Content-Type: application/json"); readfile($f);');
$server = proc_open("php -S 127.0.0.1:$port $dir/router.php", [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
usleep(400000);

define('VITLISTA_DIR', $dir);
putenv("VITLISTAN_URL=http://127.0.0.1:$port");
require __DIR__ . '/../include/vitlista.php';

function crmSvar(array $domaner): void {
    global $dir;
    @unlink("$dir/status");
    file_put_contents("$dir/svar.json", json_encode(['total' => count($domaner), 'domains' => $domaner]));
}
function medlemmar(int $n, array $extra = []): array {
    $d = $extra;
    for ($i = 1; $i <= $n; $i++) $d[] = "kommun$i.se";
    return $d;
}

section('Första synk: CRM + manuella');
file_put_contents(VITLISTA_MANUAL, "# manuell\nutb.kommun1.se\nsambruk.se\n");
file_put_contents(VITLISTA_ALL, "gammal.se\n");
$inod = fileinode(VITLISTA_ALL);
crmSvar(medlemmar(120, ['GOTLAND.se', 'inte en domän']));
$r = vitlistaSynkaCrm();
check($r['ok'], 'synken lyckas', json_encode($r));
$alla = vitlistaLas(VITLISTA_ALL);
check(in_array('gotland.se', $alla, true) && in_array('kommun120.se', $alla, true), 'CRM-domänerna finns i allowed_domains.txt (gemener)');
check(in_array('utb.kommun1.se', $alla, true) && in_array('sambruk.se', $alla, true), 'de manuella finns med');
check(!in_array('gammal.se', $alla, true), 'domän som varken finns i CRM eller manuellt försvinner');
check(!in_array('inte en domän', $alla, true), 'ogiltiga värden från CRM filtreras bort');
check(count($alla) === 123, 'rätt antal (121 CRM + 2 manuella)', (string)count($alla));
clearstatcache();
check(fileinode(VITLISTA_ALL) === $inod, 'samma inode – skrivs på plats');

section('Oförändrad lista skrivs inte om');
$mtime = filemtime(VITLISTA_ALL);
sleep(1);
$r = vitlistaSynkaCrm();
clearstatcache();
check($r['ok'] && !$r['tillagda'] && !$r['borttagna'] && filemtime(VITLISTA_ALL) === $mtime, 'ingen skrivning när inget ändrats');

section('Medlem lämnar CRM:et');
crmSvar(medlemmar(120)); // gotland.se borta
$r = vitlistaSynkaCrm();
$alla = vitlistaLas(VITLISTA_ALL);
check($r['ok'] && $r['borttagna'] === ['gotland.se'] && !in_array('gotland.se', $alla, true), 'gotland.se tas bort', json_encode($r['borttagna'] ?? null));
check(in_array('utb.kommun1.se', $alla, true), 'manuell domän ligger kvar');

section('Skydd: listan lämnas orörd');
$fore = file_get_contents(VITLISTA_ALL);
file_put_contents("$dir/status", '500');
$r = vitlistaSynkaCrm();
check(!$r['ok'] && strpos($r['fel'], 'HTTP 500') !== false, 'HTTP 500 → fel', (string)($r['fel'] ?? ''));
crmSvar(medlemmar(50));
$r = vitlistaSynkaCrm();
check(!$r['ok'] && strpos($r['fel'], 'bara 50') !== false, 'för få domäner → fel', (string)($r['fel'] ?? ''));
crmSvar(medlemmar(105)); // 15 bort på en gång
$r = vitlistaSynkaCrm();
check(!$r['ok'] && strpos($r['fel'], '15 CRM-domäner') !== false, 'för många bortfall → fel', (string)($r['fel'] ?? ''));
check(file_get_contents(VITLISTA_ALL) === $fore, 'allowed_domains.txt orörd efter alla tre felen');
$r = vitlistaSynkaCrm(true);
check($r['ok'] && count($r['borttagna']) === 15, '--force släpper igenom bortfallen');

section('Manuell lägg till / ta bort');
check(vitlistaManuellLaggTill('Skola.Example.se') && in_array('skola.example.se', vitlistaLas(VITLISTA_ALL), true), 'manuell domän läggs till');
check(vitlistaManuellTaBort('skola.example.se') && !in_array('skola.example.se', vitlistaLas(VITLISTA_ALL), true), 'manuell domän tas bort');
vitlistaManuellLaggTill('kommun1.se'); // både CRM och manuell
vitlistaManuellTaBort('kommun1.se');
check(in_array('kommun1.se', vitlistaLas(VITLISTA_ALL), true), 'att ta bort manuell post rör inte samma domän från CRM');
$k = vitlistaKallor();
check($k['kommun1.se'] === ['crm' => true, 'manuell' => false] && $k['sambruk.se'] === ['crm' => false, 'manuell' => true], 'källor per domän');

proc_terminate($server);
array_map('unlink', glob("$dir/*"));
@rmdir($dir);

// ---------------------------------------------------------------- inloggningen
reseed();
db()->exec(file_get_contents(__DIR__ . '/../migrations/053_login_codes.sql'));
dbExec("DELETE FROM login_codes");
mailSinkStart();

class Anon extends Client {
    public function __construct() { $this->email = ''; $this->get('/index.php'); }
    public function begarKod(string $email): self {
        return $this->post('/index.php', ['email' => $email, 'remember_me' => '0']);
    }
}

// lamnat.test finns inte i tests/allowed_domains.test.txt
dbExec("INSERT INTO users (id, email, name, verified_at, role, is_admin, access_mode) VALUES
    (90, 'elev@lamnat.test',  'Elev',      NOW(), 'student', 0, 'domain'),
    (91, 'admin@lamnat.test', 'Admin',     NOW(), 'admin',   1, 'domain'),
    (92, 'publ@lamnat.test',  'Publik',    NOW(), 'student', 0, 'public_only'),
    (93, 'elev2@lamnat.test', 'Elev två',  NOW(), 'student', 0, 'domain')");

section('Befintliga konton från ej vitlistad domän');
$w = new Anon();
$w->begarKod('elev@lamnat.test');
check(strpos($w->body, 'Endast e-postadresser från godkända domäner kan logga in') !== false, 'vanligt konto nekas med besked', snippet($w->body, 300));
check(lastLoginCode('elev@lamnat.test') === null, 'ingen kod skickas');
check((bool)dbOne("SELECT 1 FROM logs WHERE email = 'elev@lamnat.test' AND message LIKE 'Inloggning nekad%'"), 'nekandet loggas');

$w = new Anon();
$w->begarKod('admin@lamnat.test');
check(lastLoginCode('admin@lamnat.test') !== null, 'admin undantas – får kod');

$w = new Anon();
$w->begarKod('publ@lamnat.test');
check(lastLoginCode('publ@lamnat.test') !== null, 'publik kursdeltagare undantas – får kod');

$w = new Anon();
$w->begarKod('anv-a@orga.test');
check(lastLoginCode('anv-a@orga.test') !== null, 'konto från vitlistad domän får kod som förut');

$w = new Anon();
$w->begarKod('ny@lamnat.test');
check(strpos($w->body, 'tillåtna för nya användare') !== false && !dbOne("SELECT 1 FROM users WHERE email = 'ny@lamnat.test'"), 'nytt konto från ej vitlistad domän skapas inte (som förut)');

section('Publik registrering är ingen väg runt spärren');
$pubTok = str_repeat('b3', 32);
dbExec("UPDATE courses SET public_registration_token = ? WHERE id = 101", [$pubTok]);
$w = new Anon();
$w->get('/public_register.php?course_id=101&token=' . $pubTok);
$w->post('/public_register.php?course_id=101&token=' . $pubTok, ['email' => 'elev2@lamnat.test', 'name' => 'Elev två', 'info_kvitterad' => '1']);
$rad = dbOne("SELECT access_mode FROM users WHERE id = 93");
check($rad['access_mode'] === 'public_only', 'vanligt konto nedgraderas till public_only', $rad['access_mode']);
$w = new Anon();
$w->get('/public_register.php?course_id=101&token=' . $pubTok);
$w->post('/public_register.php?course_id=101&token=' . $pubTok, ['email' => 'admin@lamnat.test', 'name' => 'Admin', 'info_kvitterad' => '1']);
check(dbOne("SELECT access_mode FROM users WHERE id = 91")['access_mode'] === 'domain', 'admin rörs inte');

section('Admin → Domäner visar källan');
$sa = new Client('super@sambruk.se');
$sa->get('/admin/domains.php');
$rader = [];
foreach (['orga.test', 'orgb.test', 'sambruk.se'] as $d) {
    $i = strpos($sa->body, '<strong>' . $d . '</strong>');
    $rader[$d] = $i === false ? '' : substr($sa->body, $i, strpos($sa->body, '</tr>', $i) - $i);
}
check($sa->status === 200 && strpos($sa->body, 'hämtas automatiskt från medlemsregistret') !== false, 'sidan visas med förklaringen', $sa->status . ' ' . snippet($sa->body));
check(strpos($rader['orga.test'], '>CRM</span>') !== false && strpos($rader['orga.test'], 'Styrs av CRM') !== false
    && strpos($rader['orga.test'], 'value="delete"') === false, 'CRM-domän: märke, ingen ta-bort-knapp');
check(strpos($rader['orgb.test'], '>Manuell</span>') !== false && strpos($rader['orgb.test'], 'value="delete"') !== false, 'manuell domän: märke och ta-bort-knapp');
$sa->post('/admin/domains.php', ['action' => 'delete', 'domain' => 'orga.test']);
$sa->get('/admin/domains.php');
check(strpos($sa->body, 'kommer från CRM:et och kan inte tas bort här') !== false, 'försök att ta bort CRM-domän avvisas', snippet($sa->body, 400));

done();
