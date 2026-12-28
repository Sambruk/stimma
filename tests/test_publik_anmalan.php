<?php
/**
 * Publik anmälan löses in även när koden som anges inte är anmälans (2026-12-22).
 *
 * Ärendet: en extern deltagare anmälde sig sju gånger till en publik kurs utan att få
 * den. Anmälan var bara kopplad till sin egen kod, och han kom in på andra sätt.
 *
 * Visar att:
 *  - den som begär en ny kod på inloggningssidan och loggar in med den får kursen
 *  - den som redan är inloggad (session) får kursen direkt, utan kod
 *  - den som bara har kom-ihåg-mig-kakan får kursen direkt
 *  - den som är inloggad som någon annan inte får kursen åt den adress som anmäls,
 *    och den inloggade får den inte heller
 *  - en annan persons anmälan löses inte in när man själv loggar in
 */
require __DIR__ . '/lib.php';
reseed();
db()->exec(file_get_contents(__DIR__ . '/../migrations/053_login_codes.sql'));
dbExec("DELETE FROM login_codes");
dbExec("DELETE FROM public_registration_intents");
mailSinkStart();

class Anon extends Client {
    public function __construct() { $this->email = ''; $this->get('/index.php'); }
    public function begarKod(string $email): self { return $this->post('/index.php', ['email' => $email, 'remember_me' => '1']); }
    public function angeKod(string $kod): self { $this->get('/index.php'); return $this->post('/index.php', ['login_code' => $kod]); }
    public function anmal(int $kurs, string $tok, string $email): self {
        $this->get("/public_register.php?course_id=$kurs&token=$tok");
        return $this->post("/public_register.php?course_id=$kurs&token=$tok", ['email' => $email, 'name' => 'Extern Deltagare', 'info_kvitterad' => '1']);
    }
}
$tokA = str_repeat('a2', 32);
$tokB = str_repeat('b2', 32);
dbExec("UPDATE courses SET public_registration_token = ? WHERE id = 101", [$tokA]);
dbExec("UPDATE courses SET public_registration_token = ? WHERE id = 201", [$tokB]);
$harKurs = fn(string $email, int $kurs) => (bool)dbOne(
    "SELECT 1 FROM public_course_access p JOIN users u ON u.id = p.user_id WHERE u.email = ? AND p.course_id = ?", [$email, $kurs]);
$antalMejl = fn(string $email) => count(mailsTo($email));

section('Anmälan, sedan ny kod på inloggningssidan');
$w = new Anon();
$w->anmal(101, $tokA, 'extern1@valfri.test');
check($w->status === 302 && (bool)dbOne("SELECT 1 FROM public_registration_intents WHERE email = 'extern1@valfri.test'"), 'anmälan sparad, kod skickad');
$w->begarKod('extern1@valfri.test');               // ny kod – den förra blir ogiltig
$w->angeKod(lastLoginCode('extern1@valfri.test'));
check($harKurs('extern1@valfri.test', 101), 'kursen löses in med den nya koden');
check(!dbOne("SELECT 1 FROM public_registration_intents WHERE email = 'extern1@valfri.test'"), 'anmälan förbrukad');

section('Redan inloggad (session) anmäler sig till en kurs till');
$mejlFore = $antalMejl('extern1@valfri.test');
$w->anmal(201, $tokB, 'extern1@valfri.test');
check($w->status === 302 && preg_match('#/index\.php$#', $w->redirectedTo()), 'till startsidan', $w->status . ' ' . $w->redirectedTo());
check($harKurs('extern1@valfri.test', 201), 'kursen ges direkt');
check($antalMejl('extern1@valfri.test') === $mejlFore, 'ingen kod skickas');
check(!dbOne("SELECT 1 FROM public_registration_intents WHERE email = 'extern1@valfri.test'"), 'ingen anmälan blir liggande');
check((bool)dbOne("SELECT 1 FROM logs WHERE email = 'extern1@valfri.test' AND message LIKE 'Publik anmälan till kurs 201: informationen om personuppgifter kvitterad%'"), 'kvittensen loggas som förut');
$w->get('/index.php');
check(strpos($w->body, 'B2 Publik kurs i org B') !== false, 'kursen syns på startsidan');

section('Bara kom-ihåg-mig-kakan (ny webbläsarsession)');
dbExec("DELETE FROM public_course_access WHERE course_id = 201");
$kaka = new Anon();
$kaka->cookies = ['remember_token' => $w->cookies['remember_token']];
$mejlFore = $antalMejl('extern1@valfri.test');
$kaka->anmal(201, $tokB, 'extern1@valfri.test');
check($harKurs('extern1@valfri.test', 201), 'kursen ges direkt');
check($antalMejl('extern1@valfri.test') === $mejlFore, 'ingen kod skickas');

section('Inloggad som någon annan');
$annan = new Client('anv-a@orga.test');
$annan->get("/public_register.php?course_id=201&token=$tokB");
$annan->post("/public_register.php?course_id=201&token=$tokB", ['email' => 'extern2@valfri.test', 'name' => 'Extern Två', 'info_kvitterad' => '1']);
check(!$harKurs('extern2@valfri.test', 201), 'adressen som anmäls får inte kursen utan kod');
check(!$harKurs('anv-a@orga.test', 201), 'den inloggade får inte kursen');
check($antalMejl('extern2@valfri.test') === 1 && (bool)dbOne("SELECT 1 FROM public_registration_intents WHERE email = 'extern2@valfri.test'"), 'kod skickas till adressen som anmäls');

section('En annan persons anmälan löses inte in');
$x = new Anon();
dbExec("INSERT INTO users (email, name, access_mode, verified_at) VALUES ('extern3@valfri.test', 'Extern Tre', 'public_only', NOW())");
$x->begarKod('extern3@valfri.test');
$x->angeKod((string)lastLoginCode('extern3@valfri.test'));
check(!$harKurs('extern3@valfri.test', 201), 'extern3 får inte extern2:s kurs');
check((bool)dbOne("SELECT 1 FROM public_registration_intents WHERE email = 'extern2@valfri.test'"), 'extern2:s anmälan ligger kvar');

done();
