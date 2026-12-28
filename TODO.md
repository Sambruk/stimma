# Stimma - Utvecklingsuppgifter

## Pågående

## Vitlistan från CRM + manuella domäner (2026-11-24, beställt av Thomas)
Beslut: CRM fyller på/tömmer automatiskt; manuella domäner läggs till/tas bort för hand i Admin → Domäner; Årshjulet läser samma fil. Befintliga konton från ej vitlistade domäner får ingen ny inloggningskod (pågående sessioner får löpa ut). Admins och public_only undantas. De 13 gmail/regex-eleverna får inte logga in mer (OK av Thomas).
- [x] allowed_domains_manual.txt = nuvarande lista minus CRM-domänerna (31 st), backup allowed_domains.txt.bak-20261124, gitignorerade
- [x] include/vitlista.php + cron/sync_allowed_domains.php – första körning 14:54: +10 (bl.a. gotland.se), -0, inod oförändrad, Årshjulet ser gotland.se; fel (HTTP 0/404) lämnar filerna orörda: vitlistan /api/domains → allowed_domains_crm.txt, sammanfoga med manuella → allowed_domains.txt (skriv på plats – Årshjulet har filen bind-monterad), skydd mot tom/krympt CRM-lista
- [x] Ofelia-jobb stimma-vitlista var 15:e min på scheduler-containern (scheduler omskapad, web orörd)
- [x] Admin → Domäner: CRM-/Manuell-märken, lägg till → manuell lista (CRM-domän avvisas med förklaring), ta bort bara manuella; backup domains.php.bak-20261124
- [x] Inloggning: spärra befintliga konton från ej vitlistad domän (utom admin, public_only) i index.php
- [x] Väg runt spärren via public_register.php: vanligt konto från ej vitlistad domän nedgraderas till public_only
- [x] auth.php auto-promotion public_only → domain kräver nu isDomainAllowed (org kan finnas kvar efter utträde)
- [x] tests/test_vitlista.php 32 ok (synk, inod, skydd, manuell, inloggningsspärr, publik väg, adminsidan); testmiljön har egna crm/manual-filer; hela sviten 545 ok, 0 fel (före adminsidetestet), därefter vitlista/inloggning/smoke omkörda gröna
- [x] Prod: sidorna svarar, fellogg ren, Årshjulet ser 196 domäner inkl. gotland.se
- [ ] Commit + push (inte gjort – väntar på OK)
- [ ] Thomas: granska manuella domäner som inte är medlemmar enligt CRM: hedemora.se, huddinge.se, rattvik.se, storuman.se, tomelilla.se, pensionsmyndigheten.se, iteca.se, style4.se, wockatzindeed.se, elestio.app, vm.elestio.app, arvika.com
- [ ] vitlistan: skräpdomäner från CRM:ets webbadress (stadshuset.goteborg.se, start.motala.se) – ofarliga men onödiga

## Ny PUB-mall (v8) med kontaktperson för dataskyddsarbetet (2026-11-16, beställt av Thomas)
- [x] Jämfört nya PDF:en (SHA-256 114f2ff6…) med v7: partstabellen har raderna Undertecknare / mobil (ej växel) / e-post + ny rad "Kontaktperson för dataskyddsarbetet, e-post"; signatursidan säger att den fylls i formuläret
- [x] Layout v8 i pubPartyLayout() (radpositioner uppmätta ur PDF:en) + v8 som standard för okända mallar
- [x] Formuläret: obligatoriskt fält e-post till kontaktperson för dataskyddsarbetet (sparas i contact_email, ingen migrering)
- [x] Bekräftelsemejlet visar dataskydds-e-posten
- [x] Tester uppdaterade (v8): test_pub_nedladdning.php 91 ok
- [x] Hela sviten grön: 490 ok, 0 fel
- [x] Mallen i pub_docs/inkommande/PUB-avtal_Stimma_v8.pdf; stämplad med exempeldata och granskad som bild – alla rader rätt, lång e-post bryts vid @
- [x] Prod påverkas inte förrän mallen aktiveras (aktiv mall är fortfarande v4, hash 20c4675d…, som känns igen)
- [x] Commit + push 2026-11-16: a0351da (PUB), 97527ad (OpenAI EU), 15569d0 (S3-nyckel), 422dcf2 (gallring + restic)
- [x] PUB-avtal v8 uppladdat (PUB-avtal_Stimma_v8.pdf), aktivt och kontrasignerat av Ulf Timerdahl 2026-11-17 (konstaterat 2026-11-30)
- [x] Avtalstexten granskad mot koden (2026-11-16): fler avvikelser än de tre kända – se docs/PUB-v9-andringar.md
- [x] Ändringsunderlag docs/PUB-v9-andringar.md (ny text att klistra in i Word-originalet, som inte finns på servern)
- [ ] Thomas: beslut om p. 12.1 (val vid uppsägning), OpenAI-EU-adressen och gallring
- [x] 🔴 Gallring saknades (byggd 2026-11-16, cron/gallring.php): bilaga 1 p. 3.2 lovar aktivitetsloggar 12 mån / påminnelsehistorik 6 mån, inget jobb raderar. sequential_reminder_log: 74 rader äldre än 6 mån (124 totalt sedan 2026-03-03; 124 var fel siffra); logs äldsta 2025-12-02 (passerar 12 mån 2026-12-02)
  - [x] Återkoppling 2026-11-16: ai_usage_log 24 mån ska med; kontrollera efter första körningen; bilder via EU (klart); restic --prune (finns, backup.sh rad 89)
  - [x] Fälla 1: send_reminders.php räknar påminnelser med MAX(reminder_number) ur reminder_log → rakt raderande ger nya påminnelser. Behåll senaste raden per deltagare+kurs
  - [x] Fälla 2: insyns-API:t (insynCopySources) läser "Kopierade kurs | Kontext:" ur logs för all tid → avpersonifiera (bara kurs-id + måldomän) i stället för att radera
  - [x] sequential_reminder_log används bara som logg/statistik (utskicken styrs av sequential_email_queue/notified_at) → kan raderas
  - [x] cron/gallring.php (PDO med undantag, inte query() som sväljer fel; --torrkorning)
  - [x] tests/test_gallring.php 27 ok (torrkörning, gallring, andra körningen, inte nåbar via webb); hela sviten 517 ok
  - [x] Ofelia-jobb stimma-gallring på scheduler-containern 02:00 UTC (före backupen 02:30, samma Ofelia); scheduler omstartad, web orörd, jobbet registrerat
  - [x] Torrkörning i prod 2026-11-16 18:11: sequential_reminder_log 74, övrigt 0 (stämmer med egen räkning)
  - [ ] 🔔 2026-11-17: kontrollera nattens körning – `docker logs stimma-scheduler-1 | grep gallring`, logs-raden "Gallring:", 0 rader i sequential_reminder_log äldre än 6 mån
  - [x] 🔴 restic gallrade INGET: grupperar på sökvägar och dumpens filnamn byts varje natt → 13 kopior, 0 borttagna. --group-by host,tags i stimma/ och yearwheel/backup/backup.sh, båda backup-containrarna ombyggda. Torrkörning: Stimma 7 kvar/6 bort, Årshjul 6 kvar/1 bort
  - [ ] 🔔 2026-11-17: kontrollera att restic-kopiorna blivit färre (`restic snapshots --host stimma --compact` i stimma-backup-1)
  - [x] Ändringsunderlaget p. 3.2: senaste påminnelsen sparas, kopieringsloggen avpersonifieras, backupgallringen rättad
- [x] 🔴 Bilaga 2 säger OpenAI via eu.api.openai.com – koden anropade api.openai.com (text- och bildgenerering) → åtgärdat 2026-11-16
  - [x] Thomas har lagt nyckeln OPENAI_EU i .env (EU-projekt) 2026-11-16
  - [x] Kartlagt: 7 hårdkodade api.openai.com (functions.php, ai_lesson_helper.php ×2, process_ai_jobs.php ×2, generate_course_image.php, ai_generate_course.php) + nyckeln läses på 7 ställen; appen läser .env själv (ingen omstart)
  - [x] Provat: gpt-4o, gpt-4o-mini och gpt-image-2 svarar 200 på eu.api.openai.com; nyckeln får 401 "outside project geography EU" mot api.openai.com
  - [x] Bytt: OPENAI_API_BASE + AI_API_KEY = OPENAI_EU i config.php; alla 7 adresser och 2 nyckelläsningar pekar dit; README + tests/env.test
  - [x] Tester 490 ok; riktigt anrop med appens konfiguration från prod-containern: eu.api.openai.com HTTP 200 (gpt-4o)
  - [ ] Thomas: återkalla gamla nyckeln (AI_API_KEY, projekt utan EU-lagring) i OpenAI och ta bort raden ur .env
  - [ ] DB-inställningen ai_settings.ai_server_url pekar på api.openai.com men läses inte av koden – lämnad orörd
- [ ] Thomas: Word-originalet → v9-PDF → ny layout i pubPartyLayout() om tabellen flyttas (hashen ändras ändå → lägg in v9-hashen)

## PUB-filer stängda + tecknade avtal sparas som dokument (2026-11-09, beställt av Thomas)
- [x] Utrett: public/docs/pdf/ (7 filer: 4 Word-mallar, 2 PDF-mallar, 1 kontrasignerad mall) nåddes utan inloggning (200). Medlemmarnas avtal sparades aldrig – återskapades vid nedladdning
- [x] Mallarna flyttade till pub_docs/ utanför webbroten (pubDocsDir()); gamla katalogen borttagen efter cmp-kontroll; .htaccess: RedirectMatch 404 ^/docs/
- [x] public/pub_dokument.php: ?id=N mallen före tecknande (inloggad), ?mall=NAMN Word-mallar (admin/superadmin, vitlista)
- [x] Migration 056: signed_pdf_file/hash/source/saved_at – körd i prod
- [x] Signering sparar exakt den mejlade filen i pub_docs/signerade/<avtals-id>.pdf (skrivs aldrig över), SHA-256 i mejlet
- [x] pub_download.php lämnar ut sparad fil efter hashkontroll; ändrad fil nekas
- [x] Adminvyn: SHA-256-kolumn för org-admins, hela hashen i superadmins detaljvy, märkning "Återskapad"
- [x] Backfill: 10 befintliga avtal sparade som 'aterskapad' (migrations/backfill_pub_signerade.php), alla hashar verifierade
- [x] Backup-montering /data/docs → pub_docs/ (backup-containern omstartad); pub_docs/ i .gitignore
- [x] Tester: test_pub_nedladdning.php 79 ok (PUB_SIGNED_DIR i testmiljön); hela sviten grön
- [x] Verifierat utifrån: docs/pdf/* 404, pub_dokument.php utan inloggning → 302
- [x] Gamla avtal (10 st, tecknade före 2026-11-03) behålls oförändrade med tom partstabell – beslut Thomas 2026-11-09; fylls vid omtecknande
- [x] Formuläret: Peppol-ID/GLN och fakturareferens borttagna (raderna i partstabellen lämnas tomma); kontaktperson för personuppgiftsarbete obligatorisk (namn + e-post, telefon valfri); undertecknaren = ombud (avtalsansvarig) förklaras i steg 2. Tester 81 ok
- [x] Commit + push 2026-11-16 (a0351da)
- [ ] Thomas: prova att ladda ner ett avtal i adminvyn och se hashen
- [x] pub_docs/ säkerhetskopieras till S3 sedan 2026-11-11

## Frågor om pris, PowerPoint-tokens och kryptering (2026-11-09)
- [x] Prismodell: 6 tokenpaket (90–7 000 kr), gratisbas 50 000 tokens/mån per org (73 st), en org 500 000
- [x] PowerPoint-import drar tokens oavsett AI-tutor (1 strukturanrop + 1 per bild/lektion, ~2 800 tokens/anrop)
- [x] Kryptering: TLS 1.3 ja (1.2 accepteras också); i vila NEJ – MariaDB-kryptering av, Hetzner-disken okrypterad
- [x] Backup till S3 konfigurerad 2026-11-11 (Scaleway `sambruk-backup`, nl-ams, förråd `stimma/`)
- [ ] Beslut Thomas: kryptering i vila (MariaDB file_key_management eller LUKS-volym) – behövs om svaret ska bli "ja"

## AI-tutorn via Berget AI (2026-11-03, 6dc5537)
- [x] AI_TUTOR_API_KEY / AI_TUTOR_SERVER / AI_TUTOR_MODEL; bara feature=chat (tutorn), tom nyckel = som förut
- [x] Modellval: Mistral-Small-3.2-24B (1–4 s, bra svenska, håller ämnesgränsen); gemma-4-31B bättre svar men 19–23 s; GLM-5.3-Flash läcker resonemang på engelska – olämplig
- [x] Migration 055: Bergets priser i ai_pricing (EUR→USD 1,15, uppskattning) – körd i prod
- [x] Variablerna i prod-.env med tom nyckel (backup .env.bak-2026-11-03-berget); tests 463 ok
- [x] AI_TUTOR_API_KEY ifylld (Thomas 2026-11-03); Berget svarar 200 med nyckeln, getAiTutorProvider() aktiv i prod
- [ ] Efter nyckeln: prova tutorn i en lektion och kontrollera ai_usage_log (model = Mistral-Small, cost_cents > 0)
- [ ] 🔴 PUB-bilaga 2 (underbiträden) anger OpenAI för AI-tutorn – lägg till Berget AI i nya mallen; OpenAI kvar för kurs-/bildgenerering
  - Rättat 2026-11-10: aktiva v4-PDF:en (sid 22) listar BARA Elestio och Hetzner – inte OpenAI. "OpenAI" står bara som platshållare i Word-mallen PUB_BILAGA_2_UNDERBITRADEN.docx. Instruktionen (sid 20, avsnitt 11) säger att all behandling sker inom EU/EES.
  - Ingen ny PDF finns (sökt i pub_docs/, hela disken och sessionsloggarna 2026-11-10) – v5 är inte skapad
  - [ ] Ta fram v5: bilaga 2 med Elestio, Hetzner, Berget AI (AI-tutor), Scaleway (e-post sedan 2026-10-16), ev. OpenAI/fal.ai om personuppgifter skickas dit; se över avsnitt 11 tredjeland

## Användningspartens uppgifter i partstabellen (2026-11-03)
- [x] Fynd (Thomas): Användningspartens kolumn i avsnitt 1 (mallens sida 3) var tom i alla tecknade avtal
- [x] Migration 054 (org_address, org_postal_address, peppol_id, invoice_reference, contact_*) – körd i prod 2026-11-03, backup backups/fore-054-20261103-085031.sql.gz
- [x] Formuläret steg 3: adress + postadress obligatoriska, Peppol-ID, fakturaref, kontaktperson valfria (tom = undertecknaren); med i bekräftelsemejlet
- [x] Stämpeln fyller tabellen (PUB_PARTY_TABLE i pdf_stamp.php, mall Version 2.1); lång text bryts i stället för att flöda ut
- [x] Gamla avtal (utan adress) återskapas oförändrade – de ska tecknas om (Thomas)
- [x] Superadmin: "Förhandsgranska ifyllt" per mall med exempeldata
- [x] Tester 64 ok i test_pub_nedladdning.php, hela sviten 431 ok; driftsatt och pushad (030868f)
- [ ] 🔔 Ny mall med nya underbiträden: förhandsgranska ifyllt INNAN kontrasignering – flyttas tabellen ska PUB_PARTY_TABLE justeras
- [x] Beslut (Thomas): ny version kräver omtecknande – byggt 2026-11-03 (54b9c9a), se nedan

## Omtecknande vid ny mall (2026-11-03, 54b9c9a)
- [x] `pubNeedsResign()`: senaste giltiga avtalets mallhash ≠ aktiv kontrasignerad mall → admins får besked (sidhuvud, adminvyns märke, kortet) och kan teckna om
- [x] Hash, inte versionsnummer (v3 = v4 = samma fil); gamla avtalet gäller tills det nya är tecknat; vanliga användare märker inget
- [x] "Ersatt av nyare avtal" i listorna; PUB registrerat för hand påverkas inte
- [x] tests/test_pub_omteckning.php 20 ok (motprov: versionsjämförelse, kontrasigneringskrav), hela sviten 451 ok
- [x] Kontrollerat i prod: ingen av de nio organisationerna uppmanas i dag (alla på samma mallhash)
- [ ] 🔔 Gång när nya underbiträden är klara: ladda upp ny mall → "Förhandsgranska ifyllt" → aktivera → kontrasignera → då får de tio admins beskedet

## Ladda ner tecknat PUB-avtal i adminvyn (2026-11-03)
- [x] Utrett: det stämplade avtalet skickades bara med e-post och sparades aldrig; admins såg bara Word-mallarna
- [x] Beslut (Thomas): alla administratörer i organisationen (alla dess domäner) + superadmin
- [x] `buildSignedPubAgreementPdf()` återskapar avtalet ur avtalsraden; mallens hash kontrolleras, Sambruks kontrasignering bara om den fanns vid signeringen
- [x] `admin/pub_download.php` (behörighet, loggning, no-store, sparas aldrig på disk); kortet "Ert tecknade PUB-avtal" + nedladdning i superadmins lista
- [x] tests/test_pub_nedladdning.php 40 ok (motprov: behörighet, kontrasigneringstid, hash), hela sviten 407 ok
- [x] Driftsatt och pushad (15b52ff); alla 10 avtal i prod återskapas (v3 utan, v4 med kontrasignering)
- [ ] Thomas: jämför ett nedladdat avtal (t.ex. sambruk.se 2026-02-12) med bilagan i bekräftelsemejlet

## Dubbla inloggningskoder vid dubbelklick (2026-11-02)
- [x] Utrett: två koder 11:44:21/22 till samma webbläsare (login_codes 248/249), den andra användes – ofarligt
- [x] Samma webbläsare får ingen ny kod inom 30 s (`LOGIN_CODE_DUPLICATE_SECONDS`), besked "redan skickat en kod"
- [x] Inloggningsformulären postas bara en gång (`data-en-gang`), knapparna återställs vid bakåtknappen
- [x] Tester i test_inloggning.php (motprov: 3 fel utan skyddet), hela sviten 367 ok
- [x] Driftsatt och pushad (bf3caad)
- [x] Thomas har svarat användaren (2026-11-02)


### AI-förbrukning över 100 % (Säter, Störningsjouren) 2026-10-19
Störningsjouren visade 202 %: 5 stoppade bildanrop loggades som `blocked` med 10 000 tokens vardera
och räknades som förbrukning. Säter visade 220 % av gratisbasen men hade sparat saldo (111 114 → 1 114).
- [x] getMonthlyAiUsage räknar bara status='ok'; blocked/error loggas med 0 tokens
- [x] ai_usage.php: summeringarna räknar bara 'ok'
- [x] ai_usage.php: org-rader visar saldo i stället för % av gratisbasen
- [x] Gemensam översikt för saldo (getAiBalanceOverview) med vem som kan beställa
- [x] Startsidans AI-kort: saldo, hur gratisbasen fungerar, vad en bild kostar, var man beställer
- [x] Bannern i headern: redaktör ser vilka administratörer som kan beställa
- [x] Test i testmiljön (alla sviter gröna) + manuell kontroll mot prod-data: Säter 1 114 i saldo,
  Störningsjouren 102 %, redaktör ser Säters två admins, Anders ser att domänen inte kan beställa
- [ ] Beslut (Thomas): är 10 000 tokens per AI-bild rätt? Fem bilder tömmer en månads gratisbas
- [ ] AVVAKTAR (Thomas osäker 2026-10-19): skapa organisation för alla vitlistade domäner så att alla kan
  beställa tokens. Plan, konsekvenser och skript i docs/org-massinforande/README.md. SQL:en måste
  genereras om före körning. Öppet: meddela Magnus (insyns-id byts), Göteborgs startsaldo 0 eller fullt

### Shadow AI (kurs 177), lektion 1620 "När harmlös information blir känslig" (2026-10-19)
- [x] "Dataklassning" → "Informationsklassning" på tre ställen (intro, rubrik + definition, sammanfattning).
  Definitionen "Dataklassning, eller informationsklassning, innebär" blev "Informationsklassning innebär".
  Ändrat direkt i databasen; inga andra kurser använde ordet
- [ ] Kurspaketet i C:\projekt\stimmabatch har kvar "dataklassning" om kursen läses in på nytt

### 🔴 Inloggning nere: Scaleway-nyckeln utgången (2026-10-23)
- [x] Orsak: SMTP-AUTH mot smtp.tem.scaleway.com ger "535 5.7.8 ... token is expired" sedan 2026-10-22 05:24 (73 misslyckade mejl, 22 adresser). IAM-API bekräftar reason=expired
- [x] Beslut Thomas: ingen tillfällig Postal-reserv, vänta på ny Scaleway-nyckel
- [x] Thomas skapade ny API-nyckel utan utgångsdatum 2026-10-23 (rad 7 i Credsecrets)
- [x] 06:38: MAIL_PASSWORD bytt (backup backups/env.fore-nyckelbyte-20261023-063817), testmejl skickat OK enligt logs
- [x] 06:42: Thomas bytte igen (förra nyckeln gick ut 2026-10-31). Ettårsnyckel installerad, testmejl OK. Backup env.fore-nyckelbyte2-*
- [ ] 🔔 FÖRNYA Scaleway-nyckeln före ca 2027-10-23 (ett år, exakt datum i Scaleway-konsolen) – annars stannar all inloggning igen
- [ ] Ta bort nyckeln som går ut 2026-10-31 i Scaleway IAM om den inte redan är borttagen
- [x] E-postlarm 2026-10-23: cron/mail_health_alert.php var 10:e min (Ofelia-label på scheduler). Larm vid ≥5 fel i följd till ≥2 adresser → hjalp@sambruksupport.se (MAIL_ALERT_EMAIL) via Postal (LARM_MAIL_*), reserv ordinarie väg. Påminnelse var 6:e h, "fungerar igen" vid återhämtning. Logiken testad i testmiljön (7 scenarier), testlarm via Postal skickat OK
- [x] Backup- och återställningslarmet via backup/larm.sh: Postal först, sedan ordinarie väg (2026-10-26). Larmet var trasigt sedan 2026-10-16: curl smtp:// mot Scaleways port 465 (implicit TLS) – nu smtps. Båda vägarna testade OK

### 🔴 CERT-EU 2026-018: PHP RCE CVE-2026-109618/109619, CVSS 9.2 (2026-10-21)
- [x] Inventering: på app.sambruk.se kör bara Stimma PHP (stimma-web-1 + testmiljön), php:8.2-apache 8.2.34
- [x] Bevakning av Docker Hub för 8.2.35-apache startad (PHP-släpp 2026-10-21 14:00 UTC)
- [x] 15:37 UTC: taggen 8.2.35-apache skapad men utan amd64-build (pull ger "no matching manifest"); php:8.2-apache är fortfarande 8.2.34. Ny bevakning (pull av amd64 var 5:e min) startad 15:46 UTC.
- [x] Vid patch: image låst till php:8.2.35-apache i docker-compose.yml och tests/Dockerfile (höj medvetet framöver)
- [x] Gamla sårbara avbilden php:8.2-apache (8.2.34) borttagen från servern 2026-10-21 (Thomas OK)
- [x] Beslut Thomas: underhållssida, ej förbigångbar. Thomas OK att patcha direkt när avbilden finns
- [x] 11:59 UTC: nginx svarar 503 + underhållssida i access-fasen i alla tre Stimma-locations
  (stimma.sambruk.se + app.sambruk.se/stimma/ ×2). Backup: exports/underhall/nginx_fore_underhall_2026-10-21.conf
- [x] stimma-web-1 och stimma-test-web-1 stoppade, restart=no (ingen PHP-process). DB, backup, scheduler kör
- [x] 16:36 UTC amd64-build fanns. 16:37 UTC: stimma-web-1 omskapad (PHP 8.2.35, restart: always), underhållssidan
  borttagen (nginx-filen identisk med backupen), publika URL:er 200, testsviten 345 ok / 0 fel. STIMMA ÖPPEN.
- [x] Ta bort underhållssidan: python3 exports/underhall/ta_bort_underhallssida.py; nginx -t; reload; testa
- [x] Testmiljön: docker compose -f tests/docker-compose.yml build --pull && up -d --force-recreate; tests/run.sh
- [ ] Andra PHP-servrar utanför denna maskin: Samverka (Nextcloud), WordPress Sambruk – egna ägare/Elestio

### Zammad #944806 Åtvidaberg: Gmail-deltagare syntes inte i statistiken (2026-10-21)
- [x] Utrett: kurs 139 är publik. gmail.com står i allowed_domains.txt → räknades som "annan organisation"
  i statsVisibleUserClause (ärende 781) och doldes. Hotmail/iCloud syntes. 6 Gmail-deltagare berördes
- [x] functions.php: getOrganisationMemberDomains() utan privata e-posttjänster, används i
  statsVisibleUserClause och certificates.php. Verifierat som Åtvidaberg-admin: båda syns som Klar
- [x] Svar till Zammad: exports/aterkoppling_atvidaberg_944806_2026-10-21.txt
- [x] Thomas tog bort gmail.com ur allowed_domains.txt 2026-10-21. Nya Gmail-konton via vanlig inloggning
  stoppas; publika kurslänkar fungerar som förut (public_register.php kollar inte vitlistan). Insyns-API:t
  visar inte längre gmail.com som enhet. Fixen i statsVisibleUserClause behålls som skydd
- [x] Beslut Thomas 2026-10-21: de 13 befintliga Gmail-kontona (access_mode=domain) lämnas som de är
- Fälla: tests/allowed_domains.test.txt är bindmonterad som fil – efter git checkout måste
  testcontainern återskapas (ser annars gamla inoden)
- Diyaris inskrivning står kvar som "active" (klar 2026-10-05, före 782-rättelsen). Statistiken visar
  ändå Klar. Löses av backfill_course_completion.php (väntar fortfarande på OK, 313 berörda)

### Uppladdad lektionsbild syntes inte i "Lektion" (2026-10-21)
- [x] Utrett: inte uppladdning kontra AI. I C2-vyn visas bilden bara på textsidor, och lektioner med bara
  quiz (tomt innehåll, t.ex. "… - Quiz" i kurs 147) har inga textsidor. Infosidor har alltid text
- [x] include/lesson_c2.php: lektion utan textsidor får bilden på frågekorten. Kontrollerat på dator + mobil
- [x] Svar till Zammad: exports/aterkoppling_lektionsbild_2026-10-21.txt

### Tidsangivelser i baskurserna (2026-10-20)
- [x] Utrett: beskrivningarna sa "Kursen tar cirka 55–80 minuter", välkomstlektionerna "N lektioner på cirka
  tio minuter" (otydligt per lektion eller totalt). Ordräkning ger ~4 min/lektion, totalerna var ~2× för höga
- [x] Alla 42 baskurser (161, 171–211): beskrivningen → "Räkna med ungefär 5–10 minuter per lektion.",
  välkomstlektionen fick tumregelstycket, minuterna struket ur "Kursen har N lektioner". "En lektion i taget"
  borttaget (kan krocka med stegvist läge). Backup + före/efter i sessionens scratchpad
- [x] docs/KURSFORMAT.md: regel om tidsuppgift per lektion, aldrig total tid eller "en lektion i taget"
- [x] docs/STIMMA-FUNKTIONER.md (2026-10-27): funktionsöversikt som underlag för Claude att bygga en presentationskurs om Stimma. Uppdatera när funktioner tillkommer
- [x] C2-vyn: Fortsätt-knappen hamnade under fönsterkanten (2026-10-27, upptäckt i presentationskursen id 232). Kortets höjd begränsas nu till fönstret och knappraden står fast längst ned (sticky, overflow: clip på kortet). Mätt i 5 skärmstorlekar × kursens 9 sidor: knappen synlig överallt
- [x] sebastian.ringstrom@itsam.se granskare på alla 42 baskurser (161, 171–211) 2026-10-27 — inga fanns sedan tidigare
- [ ] Kurspaketen i C:\projekt\stimmabatch har kvar de gamla tidsuppgifterna

### Underlag för redaktörskurs (2026-10-28, Thomas)
- [x] docs/REDAKTOR-UNDERLAG.md: hur en redaktör arbetar i Stimma, som underlag för Claude att bygga kursen (samma upplägg som STIMMA-FUNKTIONER.md)
  - [x] Kartlägga redaktörens vyer och funktioner i koden (handboken är delvis inaktuell)
  - [x] Skriva underlaget med kursupplägg och bildidéer
- [ ] Fynd: panelen "Publik kurs" visas för redaktör i edit_course.php men servern kräver admin ("Otillräcklig behörighet") — dölj panelen för icke-admin eller ge redaktören rätten (beslut Thomas)
- [ ] Fynd: user_guide.php inaktuell för redaktörer (quiz "upp till 5 svarsalternativ, enkelval/flerval", SCORM beskrivs trots att importen är avstängd, svårighetsgrad i kursformuläret, export bara admin)

### "Hoppa över frågan" syntes för redaktör (2026-10-19)
- [x] Utrett: knappen visas bara i förhandsgranskning eller i en slutförd lektion (include/lesson_c2.php). Inget fel
- [x] Knapptexten i förhandsgranskning är nu "Hoppa över frågan (bara i förhandsgranskning)"
- [x] Svarsutkast till Zammad skrivet

### Anders Wockatz återkoppling 2026-10-13
- [x] Redaktör för 161, 176, 177, 178, 198 (Thomas OK 2026-10-13) – nu 10 kurser
- [x] Svarstext till Zammad: exports/aterkoppling_wockatz_baskurser_2026-10-13.txt
- [x] Kurs 217 Kontinuitetshantering (6 sidor, 15 frågor) och 218 Cybersäkerhetskollen (6 sidor, 16 frågor) inlästa INAKTIVA i sambruk.se 2026-10-13. Källor: docs/kurspaket/*.json
- [x] Anders redaktör för 217 och 218 (Thomas OK 2026-10-13)
- [ ] Granska och aktivera 217 och 218 (Anders granskar); ev. taggen Baskurs
- [ ] Thomas: möten med Emma Sjölund (Inköp och Upphandling, Göteborg) och Pierre Wettergren (CCG Europe)

### Inloggningsmejl i skräpposten → Scaleway TEM (2026-10-16)
- [x] sambruk.se i Scaleway TEM; SPF (+include:_spf.tem.scaleway.com) och DKIM verifierade mot Loopia. MX (blackhole) och DMARC medvetet inte inlagda
- [x] IAM-applikation för Stimma; nycklar på rad 6–7 i /opt/app/Credsecrets
- [x] Stimmas .env → smtp.tem.scaleway.com:465 ssl (backup backups/env.fore-scaleway-20261016-102604). Testmejl via include/mail.php levererat (Thomas bekräftade)
- [ ] Mät om 2–4 veckor: andel inloggningslänkar utan inloggning inom 3 h (Postal: 8 %, 24 av 290). Komplettera med headrar från kommuner
- [ ] Om bättre: flytta Zammad, duellen m.fl. från Postal
- [ ] Thomas: kontrollera DPA i Scaleway-konsolen
- [ ] Återgång vid problem: kopiera tillbaka .env-backupen (läses per anrop, ingen omstart)

### Inloggning med engångskod i stället för länk (Thomas 2026-10-16)
Fynd: länken gick att använda flera gånger i giltighetstiden (327 länkar → 444 inloggningar på 60 dagar);
säkerhetsfilter som öppnar länkar blev inloggade.
- [x] Migrering 053: login_codes (hash, request_id, webbläsarbindning, försök, engångs). Utestående länkar nollas
- [x] auth.php: sendLoginCode / verifyLoginCode / completeLogin; session och kom-ihåg-mig oförändrade
- [x] index.php: steg 1 e-post, steg 2 kod (one-time-code), Skicka ny kod, Använd en annan adress
- [x] Mejlet utan länk; adressen till Stimma som text
- [x] public_register.php: registreringen kopplad till request_id, fullföljs när koden godkänns
- [x] verify.php: förklarar att länkar inte längre gäller
- [x] Gränser: 5 fel per kod, 5 koder/timme, 20 fel/dygn per adress
- [x] Texter: användarhandboken, redaktörs-/granskarmejlen; insyns-API:t räknar 'Lyckad inloggning med kod'
- [x] tests/test_inloggning.php 32/32 (SMTP-mottagare tests/smtp_sink.php), sviten 345/345; mutationsprov på bindning och engångs
- [x] Driftsatt 2026-10-16 12:01 (backup backups/fore-053-20261016-120134.sql.gz → 053 → ff 2ccdac6). Prov i prod: kod skickad via Scaleway, inga PHP-fel
- [ ] Thomas provar inloggning med kod i sin egen webbläsare
- [ ] Mätning: andel koder utan inloggning inom 3 h (loggraderna 'Inloggningskod skickad' / 'Lyckad inloggning med kod')

### Granskare per kurs – läsrätt för externa på baskurser (Thomas 2026-10-14)
- [x] Migrering 052: tabellen course_reviewers (som course_editors, ON DELETE CASCADE)
- [x] isCourseReviewer()/getReviewCourses(); userCanViewCourseLessons släpper in granskare i förhandsgranskning
- [x] lesson.php: granskare skickas till ?preview=1 (även inaktiv kurs, annan org) – inga framsteg, inskrivningar eller quizsvar; inga redigeringslänkar
- [x] course.php: "Du granskar kursen", Börja granska, Skicka synpunkter (mailto till den som bjöd in)
- [x] Startsidan: Kurser att granska
- [x] Admin → Redigera kurs → Granskare: lägg till/ta bort (samma behörighet som redaktörer, inte extern redaktör), mejl med länk, konto skapas för ansluten domän
- [x] tests/test_granskare.php 30/30, sviten 318/318
- [x] Migrering 052 körd i prod 2026-10-15 (Thomas uppdrag), backup backups/fore-052-20261015-122252.sql.gz
- [x] Jenny Björkholm och Sanna Lindholm (atvidaberg.se) granskare på alla 42 baskurser (taggen Baskurs, sambruk.se) 2026-10-15, created_by = Thomas. Inget inbjudningsmejl skickat (direkt i databasen)
- [ ] Thomas: meddela Jenny och Sanna (kurserna finns under Kurser att granska på startsidan)
- [ ] Ev. senare: synpunkter i Stimma i stället för mejl; granskare med domän som inte är ansluten

### Insyns-API för Magnus (underlag Magnus Nilsson 2026-10-14)
Läs-API /api/v1/insyn/ med systemnyckel (sts_). Dokumentation docs/API-INSYN.md, rapport docs/API-INSYN-RAPPORT.md.
- [x] Migrering 051: system_api_keys + system_api_log
- [x] include/insyn_api.php: autentisering, logg, rate limit, IP-begränsning, spärr efter felaktiga nycklar, organisationsmodell (grupperad org eller ensam domän)
- [x] 9 endpoints: health, organizations, admins, editors, pub-agreements, courses, courses/{id}/stats, usage, learning-paths
- [x] Admin → Systemnycklar (bara superadmin): skapa, visa en gång, återkalla, anropslogg
- [x] tests/test_insyn.php 105/105, hela sviten 283/283. Provkört mot kopia av nattens backup (raderad efteråt)
- [x] Fynd: users.last_login_at skrivs aldrig → inloggning läses ur loggen; original_organization_domain satt även på original → kopia = annan domän
- [x] Driftsatt 457a3a8 – svarar 503 tills migreringen är körd
- [x] Migrering 051 körd i prod 2026-10-14 (Thomas OK), backup backups/fore-051-20261014-083340.sql.gz
- [ ] Thomas: skapa Magnus nyckel, STIMMA_API_URL/STIMMA_API_KEY i Magnus .env; sedan IP-låst nyckel
- [x] PUB-avtalet rymmer behandlingen (Thomas 2026-10-14)
- [x] gmail.com borttagen ur Sambruks organisation av Thomas 2026-10-14
- [x] Inloggningen skriver users.last_login_at (Thomas OK 2026-10-14), b6d42fe – updated_at orörd så att länkens giltighet inte förlängs. test_inloggning.php 5/5, sviten 288/288

### Förvaltningsärenden 770, 781, 782 (underlag Magnus Nilsson 2026-10-13)
Beslut Thomas 2026-10-13: andra organisationers deltagare i egen publik kurs visas BARA som antal i statistiken.
Testmiljö
- [x] Schema utan data från prod → tests/schema.sql
- [x] tests/docker-compose.yml: egen web + MariaDB på tmpfs (port 23050/23306), eget .env, egna uppladdningar, ingen mail/AI. Koden monteras skrivskyddad
- [x] Testdata tests/seed.sql: orga.test + orgb.test (admin, redaktör, användare, läsbehörig, kurser inkl. publik och kopierad, lektioner med/utan quiz) + Sambruk superadmin
- [x] Testramverk tests/lib.php + tests/run.sh (PHP CLI + curl, inloggning via remember_token). Rökprov ok
770 – IDOR, redigera andras kurser
- [x] Inventera alla admin-sidor + ajax (77 filer): 13 med hål
- [x] Tester som visar felen (tests/test_770.php): 20 fel före rättelsen, bl.a. admin A startade B:s stegvisa kurs (4 mejl köade)
- [x] Central canEditCourse/canEditLesson/canViewCourseAdmin/denyCourseAccess i functions.php, använd i edit_lesson, lessons, export, certificates, 4 stegvis-ajax
- [x] logs.php + cron_jobs + run_cron_job bara superadmin (menyn visade dem redan bara för superadmin)
- [x] search_users kräver roll, extern exakt träff utan namn; trigger_ai_processor kräver admin/redaktör
- [x] users.php: CSRF för rollväxlingarna; delete_module.php borttagen (tabellen modules finns inte)
- [x] Fynd: run_cron_job letade skript under public/ sedan 2026-08-17 → "Kör nu" fungerade inte. Rättat
- [x] 74/74 tester ok
- [ ] BESLUT Thomas: copy_course låter alla org kopiera ALLA aktiva kurser (även icke-publika, 41 kopior i prod). Behålls tills vidare
- [x] Tabell: sida → kontroll – docs/arenden-770-781-782/BEHORIGHETER.md
781 – statistik över org-gränsen
- [x] Inventera statistikvyer + exporter
- [x] Tester som visar felen (tests/test_781.php): 14 fel före
- [x] Rätta: statsCanViewCourse/statsVisibleUserClause/statsHiddenParticipantCounts i functions.php; course_stats, statistics (redaktörsgrenen), export_statistics, certificates (senaste diplom), public_participants. 74/74 ok
- [x] Dashboard (admin/index.php) räknar andra orgs deltagare i kursernas antal – bara antal, inga identiteter → lämnad enligt beslutet
782 – framsteg registreras inte
- [x] Kartlägg progress vs user_progress: user_progress skrevs aldrig; course_enrollments 'completed' sattes aldrig; lektion utan quiz kunde aldrig bli klar
- [x] Tester som visar felen (tests/test_782.php): 14 fel före
- [x] Central regel include/progress.php (markLessonCompleted, lessonQuizState ur quiz_answers, courseLessonCompletion); checkAndCompleteCourse sätter enrollment completed; ordningen styr bara åtkomst. Samma regel i course_stats, statistics, index, getCourseProgressForUsers, api. 25/25 ok före och efter migrering
- [x] migrations/050_progress_single_table.php + migrations/backfill_course_completion.php (torrkörning som standard, kan köras om) – testade i testmiljön
- [ ] KÖRA i prod – väntar på Thomas OK (prod-data: 0 dubbletter, user_progress tom; 311 klara utan status, 13 utan diplom)
- [x] SQL för Thomas: docs/arenden-770-781-782/782_antal_berorda.sql (bara antal)
- [ ] BESLUT Thomas: påminnelserna har aldrig skickats (send_reminders läser progress.created_at som inte finns; 15 domäner har påslaget). Färdig patch: docs/arenden-770-781-782/forslag_paminnelser.patch – kör backfill först
- [ ] BESLUT Thomas: lektion utan quiz blir klar när den öppnas (alternativ: när sista sidan nåtts)
Rapport
- [x] Rapport per ärende – docs/arenden-770-781-782/RAPPORT.md
- [ ] Fynd att ta vidare: query() sväljer SQL-fel utan loggning (dolde påminnelsefelet)

### Testprotokoll Anders Wockatz 2026-10-12 (sammanställt av Magnus Nilsson, AIPL)
Punkt 1 – quiz: efter "Fel svar" blir knappen "Nästa", går inte att svara igen (kurs 186 lektion 1677, kurs 172)
- [x] Återskapa (Playwright, förhandsgranskning – Anders är admin i sin org): gamla skriptet gav "Nästa fråga" efter fel svar i 1677 och 1585
- [x] Rätta lesson-c2.js: i förhandsgranskning räknades fel svar som "får gå vidare" (`ok = … || preview` borttaget; "Hoppa över frågan" finns kvar för att bläddra), ?v=20261012a
- [x] Verifiera fel → nytt val → Svara → Rätt, enkelval + flerval + sant/falskt, även efter bakåt (Playwright, 1677 + 1585)
- [ ] Valfritt: behåll sidan i lektionen vid omladdning (t.ex. #sida-N) – inte gjort
Punkt 2 – AI-läraren: svaret klipps av, går inte att scrolla (kurs 172 lektion 1589)
- [x] Återskapa vid 1280/1440/1920 (100 + 125 %) och mobil: chattloggen hade justify-content:flex-end → överflödet hamnade ovanför och gick inte att rulla till; långa ord bröts inte
- [x] Rätta CSS (flex-start + margin-top:auto, overflow-x:hidden, overflow-wrap:anywhere), ?v=20261012a. JS: långt AI-svar rullas till sin början
- [x] Verifiera (Playwright, AI-svaret routat lokalt – inget AI-anrop): rullbart, ingen horisontell överflöd, frågefältet synligt i alla sju storlekar. Edge ej testat (Chromium = samma motor)
Punkt 3 – redaktörsbehörighet för "Informationssäkerhet i vardagen" (kurs 171)
- [x] Kontrollera Anders konton och course_editors: anders.wockatz@storningsjouren.goteborg.se är redaktör för 172, 173, 186, 191 – INTE 171
- [x] Lägg till 171 för Anders (course_editors, created_by Thomas, 2026-10-12 på Thomas OK)
- [x] Kontrollera om adminvyn kan ge en redaktör flera kurser på en gång: nej, redaktörer läggs till per kurs i edit_course.php
- [ ] Förslag: välj flera kurser åt en redaktör på en gång (t.ex. i användarvyn)
- Testanvändaren claude-test-1012@sambruk.se (id 1042) borttagen efter testerna

### "Fel" visas innan man svarat i C2-vyn (2026-10-09)
Rapporterat av Anders Wockatz, kurs 172 lektion 2 fråga 2 (sant/falskt). Facit var rätt ({"correct":false}, servern rättar Falskt = rätt).
- [x] Orsak: change-lyssnaren i include/js/lesson-c2.js anropade markChoices(q, false), som skriver "Fel" vid det markerade valet. Funnits sedan C2 infördes (0ec5c1b), gäller alla enkelval/flerval/sant-falskt i C2
- [x] Rättat: change rensar bara bedömningen; ?v=20261009a i lesson_c2.php
- [x] Facit-granskning av alla 1 695 frågor (enkelval, flerval, sant/falskt): ett fel – fråga 917 (kurs 103, lektion 1114) har correct=3 men bara 3 svar → ingen kan svara rätt
- [x] Fråga 917 borttagen på Thomas begäran (inga sparade svar fanns; lektion 1114 har kvar fråga 918)
- [ ] Provköra rättelsen i webbläsare (ingen Chrome på servern)

### AI-läraren nekade extern kursredaktör (2026-10-09)
Anders Wockatz (redaktör för 172 från storningsjouren.goteborg.se) fick "Du har inte tillgång till den här lektionen." i "Fråga AI-läraren". lesson.php?preview=1 hoppade över behörighetskontrollen helt, ai_chat.php krävde att kursen låg i egen org.
- [x] Gemensam kontroll userCanViewCourseLessons($courseId, $forhandsgranskning) i include/functions.php
- [x] ai_chat.php använder den (släpper nu även in den som får ändra kursen, globala kurser och shared_domains som lesson.php)
- [x] lesson.php vanlig vy använder den (jämfört med gamla logiken på 7 200 slumpade par: bara de avsedda skillnaderna)
- [x] lesson.php förhandsgranskning: kräver rätt till just den kursen. Tidigare kunde admin/redaktör i vilken org som helst förhandsgranska alla lektioner (IDOR)
- [x] Kursredaktör utan egen roll får förhandsgranska, men bara kurser hen är redaktör för
- [x] Testat: extern testredaktör fick AI-svar på lektion 1586; Svedala-admin nekas förhandsgranskning och chatt; super admin och Anders når förhandsgranskningen. Testdata borttagen.

### Inloggningsmejlet mindre likt nätfiske (2026-10-09)
Bakgrund: M365 hos Göteborgs Stad (Intraservice) satte "Inloggningslänk till Stimma" i central karantän (första kontakt + ämne/token-länk liknade nätfiske).
- [x] Ämne "Din länk till Stimma" i stället för "Inloggningslänk till Stimma" (include/auth.php)
- [x] Logga i mejlet (public/images/mail-logo.png, 240×249 på vit botten, 36 kB)
- [x] Kort förklaring: vad Stimma är, vilken adress, att Stimma inte använder lösenord
- [x] Token-länken visas inte längre som text i HTML-delen; reserv = gå till stimma.sambruk.se och be om en ny
- [x] Textdelen behåller länken (annars går det inte att logga in från den)
- [x] Knappfärg #3F7A11 (Sambruk), escaping av e-post/URL i HTML
- [x] Testmejl skickat till thomas.wennersten@sambruk.se
- [x] Giltighetstid som "3 timmar" via loginLinkValidityText() (följer AUTH_TOKEN_EXPIRY_MINUTES=180), även i admin/user_guide.php (stod 15 minuter på tre ställen)
- [x] Handboken sade "Länken kan endast användas en gång" – stämmer inte, verifyLoginToken tillåter flera klick inom giltighetstiden → rättat (flera gånger; bara senaste länken gäller)
- [ ] Bekräfta att mejlet ser rätt ut i Outlook (desktop + webb + mobil)
- [ ] Byt även ämnen/brödtext i övriga utskick med token-länkar om de har samma mönster

### Kursredaktörer från andra organisationer (2026-10-07)
Beslut (Thomas): en extern redaktör får redigera bara de kurser hen lagts till på – blir inte redaktör i sin
egen org (is_editor sätts inte). Läggs till med exakt e-postadress; konto skapas om domänen är godkänd.
Extern redaktör ändrar innehåll (titel, beskrivning, avslutssida, lektioner, quiz, bilder) – inte publicering,
taggar, delning, slutdatum, stegvisa utskick, statistik eller radering.
- [x] functions.php: isAssignedCourseEditor(), isExternalCourseEditor(), hasCourseEditorAssignments()
- [x] auth_check.php + ajax_auth_check.php: släpp in kursredaktör utan roll, bara till kurssidorna
- [x] Menyn i adminytan + länken till adminytan i användarvyn
- [x] courses.php: visa kurser man är redaktör för oavsett org; dölj skapa-knappar för kursredaktör utan roll
- [x] edit_course.php: spärra skapa ny kurs; extern redaktör ser/ändrar bara fliken Allmänt (servern behåller resten)
- [x] edit_lesson.php: tillåt extern redaktör + fixa IDOR (lektionens nuvarande kurs kontrollerades aldrig)
- [x] edit_quiz.php + ajax/ai_generate_lesson.php: tillåt extern redaktör
- [x] delete_course.php + export.php: extern redaktör får inte radera eller exportera
- [x] search_users.php (läge redaktör, exakt e-post) + add_course_editor.php (skapa konto, is_editor bara inom org)
- [x] edit_course.php JS: redaktörsrutan, märk externa (+ innerHTML → textContent för namnet)
- [x] Test 2026-10-07 med testkonto + två testkurser i test.invalid (borttagna efteråt): sidåtkomst, menyn,
      spara kurs (bara titel/beskrivning ändras; status/deadline/stegvis/global/taggar/delning orörda), lektioner,
      IDOR-försöket nekat, redaktörsanrop nekade, sökning (exakt adress ja, delsträng nej). Superadmin, admin och
      redaktör i annan org: kurslistorna utan fel.
- [x] Fix under testet: redirect() utgår från webbplatsens rot → auth_check skickar till admin/courses.php
- [ ] Öppet (befintligt, inte ändrat): export.php låter admin i VILKEN org som helst exportera VILKEN kurs som helst
- [ ] Att veta: AI-lektioner/bilder som en extern redaktör genererar dras från hens EGEN organisations AI-kvot

### Backupschema för Stimma (2026-10-06)
Beslut (Thomas): S3-lagring i EU, lagringstid 7 dagliga + 4 veckovisa + 3 månatliga.
- [x] backup/Dockerfile (alpine + mariadb-client + restic) och backup/backup.sh
- [x] backup/restore-test.sh — månatligt återställningstest mot tillfällig databas
- [x] Tjänsten `backup` i docker-compose.yml med Ofelia-jobb 02:30 (backup) och 04:00 den 1:a (återställningstest)
- [x] backups/ i .gitignore, RESTIC_PASSWORD genererat i .env
- [x] Bygg, starta, kör en backup manuellt och verifiera den lokala dumpen
      Verifierat 2026-10-06: Ofelia registrerade stimma-backup och stimma-restore-test; dump 2,1 MB;
      återställningstest 58/58 tabeller, 977 användare, 140 kurser, testdatabasen borttagen.
      Framkallat fel (DB_DATABASE=finns_inte_test) → larm loggat, .tmp städad, larmmejl skickat.
      Fälla: Postal erbjuder CRAM-MD5 först men nekar det (535) → curl tvingas till AUTH=LOGIN.
- [x] Thomas: RESTIC_PASSWORD sparat i lösenordshanteraren utanför servern (2026-11-11)
- [ ] Bekräfta att testlarmet från backupen kom fram (öppen sedan 2026-10-06)
- [x] .env.bak* i .gitignore (.env.bak-before-backup-20261006 skapad innan RESTIC_*-raderna lades till)
- [x] S3-bucket + nyckel i .env (2026-11-11): Scaleway `sambruk-backup` nl-ams, IAM-applikation `backup-s3` (delas med Årshjul, annan mapp). Säkerhetskopia: backups/env-fore-s3-20261111.bak
- [x] Första S3-körningen (787 MiB, snapshot 7adeae78) + återställningstest mot S3: 62/62 tabeller, 1093 användare, 162 kurser, 1050 uppladdade filer
- [x] Påminnelse före S3-nyckelns utgång (2026-11-11): `BACKUP_S3_KEY_EXPIRES=2027-11-11` i .env → backup.sh mejlar 30/14/7/3/2/1/0 dagar före och varje natt efteråt (gäller även Årshjuls nyckel, samma nyckel). Provad med påhittade datum. Säkerhetskopior: backups/backup.sh-fore-nyckelvarning-20261111.bak, backups/docker-compose-fore-nyckelvarning-20261111.yml.bak
- [ ] **Förnya S3-nyckeln före 2027-11-11** (Scaleway IAM → backup-s3 → API keys), byt i båda .env, uppdatera BACKUP_S3_KEY_EXPIRES
- [ ] Därefter: radera stimma-backups/ och stimma-git-backup-20260821/

### Nya kurstitlar, Junglemap-kurserna (2026-10-04)
- [x] Enligt docs/NYA-KURSTITLAR.md: alla 19 kurserna fanns redan (id 173–200) → bytt i databasen, inget läst in igen
- [x] Hänvisningar bytta i prerequisites (182, 185), completion_content (197, 198) och lektioner 1647, 1649, 1678,
      1748, 1753, 1760, 1774. Texterna är delvis HTML-kodade (&aring;) → sökning måste avkoda först
- [x] Säkerhetskopia före ändringen: db/backups/fore-titelbyte-2026-10-04.sql (courses + lessons)
- [x] Kurs 177 (lektion 1616, 1618) och 178 (1622) nämnde "kursen om säker generativ AI i arbetet" /
      "kursen om skydd mot AI-manipulation" i löptext (stod inte i listan). Bytt till nya titlar efter Thomas besked
      → OBS: kurspaketen för kurs 8 och 9 i C:\projekt\stimmabatch\ har fortfarande de gamla formuleringarna

### Bilder till hela kursen + panelens linjering (2026-10-02)
- [x] C2: innehållspanelen linjerar med kortets överkant (låg ovanför på höga skärmar). Scenen centrerar panel+lektion
      som en rad (flex-wrap + align-content), alignSide() mäter med offsetTop (kortets intoning sl-fade flyttar 4 px)
- [x] Admin → Lektioner → "Generera bilder": ajax/plan_course_images.php föreslår ett eget motiv per lektion (ett
      textanrop, varierar miljö/avstånd/antal personer/ljus), redaktören granskar/ändrar, sedan genereras bilderna två
      åt gången via generate_lesson_image.php / generate_course_image.php (samma kvot, loggning, kursstil)
- [x] aiImageBuildPrompt: med önskemål styr motivet bildutsnittet i stället för fast "centred"
- [x] Testat t.o.m. motivförslagen på kurs 161 (6 tydligt olika motiv). Själva bildgenereringen ej körd skarpt (kostar)
- [x] Committad och pushad 2026-10-02

### Kurser med quiz görs i ordning (2026-10-02)
- [x] lessonOrderBlocker() + userBypassesLessonOrder() i include/functions.php: i kurs med quiz öppnas en lektion
      när alla tidigare LEKTIONER är klara (infosidor inget krav — 9 fall i datan där senare lektion är klar men
      infosidan före inte är markerad). Klara lektioner alltid öppna. Admin/redaktör/förhandsgranskning undantas.
- [x] lesson.php: spärr även för direktlänkar → omdirigering till första ej klara lektionen (dess ingångssida) med meddelande
- [x] Låsmarkering: klassiska sidomenyn i lesson.php, lektionslistan i course.php, innehållspanelen i C2
- [x] Testat som deltagare 172 (kurs 65) och 132 (kurs 25, stegvis): spärr, omdirigering, klara lektioner öppna,
      inga skrivningar i deras data. 29 av 32 aktiva kurser har quiz; 10 deltagare har redan hoppat i 3 kurser.
- [ ] Känd kant: i stegvisa kurser kan omdirigeringen landa på en lektion som väntar på schemat → startsidan
- [x] Committad och pushad 2026-10-02

### Filter och sortering i Admin → Kurser (2026-10-03)
- [x] Filterrad ovanför kurslistan (allt i webbläsaren, listan har redan alla kurser i användarens scope):
      sök (titel/ID), status (alla/aktiva/inaktiva), visa (publika, globala, delade, stegvisa, kopierade från
      annan org, i lärväg, utan lektioner), organisation (bara om fler än en domän i listan), taggar som
      knappar (någon av de valda + "Utan tagg"). Antal "Visar X av Y". Valen speglas i adressen (?status=…&tagg=…).
- [x] Sortering: ID stigande/fallande, namn A–Ö/Ö–A (svensk ordning), senast ändrad, flest lektioner,
      startsidans ordning
- [x] Dra-och-släpp sparar den synliga ordningen som startsidans sort_order — men listan visades i ID-ordning,
      så en dragning skrev om startsidans ordning utifrån ID. Nu är dragningen bara aktiv i "Startsidans
      ordning" utan filter; annars döljs handtagen.
- [x] "Taggar" = organisationstaggarna (course_org_tags). Kolumnen courses.tags är tom för alla 100 kurser.
- [x] Testat i webbläsare som admin (Sambruk, 31 kurser): alla filter, sorteringar, omladdning med valen
      kvar, Rensa filter, dragspärren. Inga JS-fel, inga POST-anrop. Tillfällig session raderad.
- [x] Committad och pushad (bara filterändringen — SCORM-hunken i courses.php ligger kvar ocommittad)
- [x] 2026-10-03: även de fristående taggarna (Admin → Taggar, tags + course_tags, kopplas under kursens
      flik Tilldelning). Egen knappgrupp "Taggar" (?kurstagg=<id>) bredvid "Organisationstaggar" (?tagg=),
      antal kurser per knapp, "Utan tagg" i båda. Inom grupp = någon av; mellan grupperna = båda.
      Knapparna: organisationens taggar som i tags.php + taggar från andra orgs som sitter på kurser i listan.
      Kursraderna visar nu de fristående taggarna som ljusa etiketter med tagg-ikon (syntes inte alls förut).
      Testat: Baskurs → 161,171; +Tagg1 → 25,28,161,171; +Vaktmästeri → 25; omladdning behåller valen.

### Lektionsordningen gäller även admin och redaktör (2026-10-02)
- [x] Beslut av Thomas: bara förhandsgranskningen (?preview=1) undantas från ordningsspärren. Admins och
      redaktörer låses som alla andra när de går kursen. Orsak: Thomas testade med sitt admin-konto, kunde hoppa
      fritt i kurs 171 och trodde att spärren inte fungerade.
- [x] userBypassesLessonOrder() borttagen; spärren i lesson.php, klassiska sidomenyn, C2-panelen och course.php
- [x] 2026-10-03: följdfel — C2-vyns JS (include/js/lesson-c2.js) lade själv till preview=1 på infosidans
      nästa-URL, som servern nu redan ger med preview=1 → "&preview=1&preview=1". Läggs nu bara till om det
      saknas; ?v=20261003a. Testat: infosida 1774 (preview) → Fortsätt → lesson.php?id=1775&preview=1.
      (Att man kan gå vidare med fel svar i förhandsgranskning är avsiktligt — inget sparas, inget spärras.)
- [x] Förhandsgranskningen tappade preview=1 på tre ställen (klassiska sidomenyn, quizets "Fortsätt till nästa
      lektion", infosidans "Fortsätt" + nästa-URL) — märktes inte förut tack vare roll-undantaget, nu rättat
- [x] Testat med tillfälliga sessioner (raderade): admin vanlig vy 1580 → 302 till 1577; admin preview 1580 → 200,
      7 menylänkar med preview=1; admin på 1577 → 6 "Låst" i C2-panelen, inga klickbara länkar framåt; kurssidan
      6 låsmarkeringar; deltagare med ?preview=1 → skickas till vanlig vy (preview kräver admin/redaktör)

### Nedladdningsbar instruktion "Skapa kurser med AI" (2026-10-02)
- [x] public/admin/kursinstruktion.php — .md-nedladdning för admin och redaktör (läsbehörig får 403, testat).
      Del A: vägledning för redaktören (uppdragstext till Claude, import, granskning, bilder, aktivering).
      Del B: docs/KURSFORMAT.md utan avsnitt markerade <!-- intern --> … <!-- /intern --> (kommandoradsverktyget,
      gatewayen, källkodsbilagan). Formatet underhålls alltså bara i KURSFORMAT.md.
- [x] Markerat interna avsnitt i docs/KURSFORMAT.md; "en admin" → "redaktör eller admin" där redaktörer kan göra det själva
- [x] Ruta med nedladdningsknapp överst på Admin → Importera kurs; formattexten länkar dit i stället för docs/KURSFORMAT.md
- [x] Committad och pushad 2026-10-02

### "Kopiera kursen till min organisation" gjorde ingenting (2026-10-02)
- [x] Orsak: kurstiteln skrevs med json_encode rakt in i onclick="…" — dubbelfnuttarna bröt attributet
      ("Unexpected end of input"), funktionen anropades aldrig. Samma fel på raderingsknappen när kursen
      ingår i en lärväg. Båda escapas nu med htmlspecialchars (public/admin/courses.php).
- [x] Kopian tappade innehåll: quiz_questions (69 kurser har sådana), infosidornas lektionstyp och koppling
      (belongs_to_lesson_id), videoposition, AI-chatt, quiztyp, svar 4–5, bildalternativ. copy_course.php
      kopierar nu alla lektionskolumner, frågorna, resurser och pekar om infosidorna. Även image_style och
      allow_quiz_retry på kursen.
- [x] Testat: kurs 147 (infosidor bundna till lektion), 25 och 161 i webbläsaren — lika många lektioner och
      frågor som källan. Testkopior 163–165 och deras kopierade mediafiler raderade.
- [x] Committad och pushad 2026-10-02 (bara knapp-hunken i courses.php, inte SCORM-ändringen)
- [ ] Ny lektionsvy C2 (kortformat) bakom en växel — underlag docs/stimma-c2.zip (SPEC.md, tokens, 5 mockuper) (2026-10-01)
  - [x] Steg 1 (spec): kodbasen utforskad och sammanfattad för Thomas
        lesson.php 1 883 rader: PHP-logik/POST-handlers (rad 1–674) → header.php (sidomeny, Google Fonts) →
        egen <style> → rendering (sidomeny "Innehåll", innehållskort med bild col-md-4 + pagebreak-sidor, video-
        kort, ljud, AI-chatt, infosida-avslut, quizformulär med en fråga per sida, paginator "Sida X av Y") →
        inline JS (AI-chatt, paginator med låsning per quizfråga, piltangenter). Quiz besvaras per fråga via AJAX
        (answer_question_id) i quiz-client.js. Progress registreras i POST-handlerna, inte i vyn.
  - [x] Bugg "två stycken på samma rad" (kurs 35 m.fl., lektion 228): INNEHÅLLET — "<em>…Act.</em>Förslag: …"
        ligger utanför <p>. Inte renderingen.
  - [x] Bugg "Quiz (2) men 1 fråga": admin/lessons.php räknar nya frågor + 1 om legacy-fältet quiz_question finns.
        742 lektioner har legacy-dubblett av samma fråga. ALLVARLIGARE: 210 lektioner har BARA legacy-fråga och
        visas utan quiz för deltagare (13 lektioner i 3 aktiva kurser: 122, 123, 142)
  - [x] Steg 2: plan godkänd 2026-10-01. Växel: global standard + utvalda kurser (ai_settings, ingen schemaändring)
        + ?ui=c2/?ui=klassisk. C2 alltid ljust. Självhostade typsnitt i HELA Stimma. Legacy-frågorna: låt bli (notera)
  - [x] Typsnitt: Fraunces + Inter woff2 (latin, latin-ext) i public/fonts/, header.php byter från Google Fonts. Även certificate.php (Playfair Display +
        Open Sans). Variabla filer: Inter 400–700, Fraunces opsz 9–144 vikt 400–600
  - [x] Växeln: include/lesson_view.php (lessonViewFor, ai_settings-nycklar lesson_view_default/_c2_courses,
        ?ui= minns i session) + admin/lesson_view.php (superadmin, sökbar kurslista, Prova-länkar) + menypost
  - [x] lesson.php: förgrening efter datalogiken → include/lesson_c2.php (eget dokument, ingen sidomeny; banners för
        "Visa som" och PUB tas med som smala rader). header.php behövde ingen flagga
  - [x] C2-mall include/lesson_c2.php: topprad (logga, kurs · lektion, Innehåll-dialog, Stäng), kort med progress-
        segment, navigering, sidtyper text+bild / text / video / AI-läraren / quiz / Lektion klar, förhandsgranskningsrad
  - [x] C2-CSS public/include/css/stimma-lesson-c2.css (tokens + stilar under .stimma-lesson), mobil < 768px
  - [x] C2-JS public/include/js/lesson-c2.js: bläddring, piltangenter, quiz via befintlig AJAX (answer_question_id),
        infosida (mark_info_page_complete), AI-chatt (ai_chat.php) med förslagsknappar, Lektion klar, preview
  - [x] Innehållstolkning include/lesson_c2_content.php: lösa textstumpar i <p> + tappad styckebrytning ("Act.Förslag")
        → rättar bugg 1 i C2; ensam fetstil → underrubrik; "Begrepp:"-listor (strong/em) → numrerade brickor;
        AI-förslag ur "Förslag: Frågor…" flyttas till AI-kortet (bara när AI-läraren finns)
  - [x] Verifierat 2026-10-01:
        * Lektion 228 (text, video, AI, quiz) och 1506 (bild, 6 textsidor, flerval/kategorisera/sant-falskt) + infosida
          1505 i 1440/1024/390: inga JS-fel, ingen #0D6EFD, Lektion klar visas
        * SKARPT (ej preview) på kurs 161 med eget konto: infosida → klar + vidare; 3 rätt → lektion klar; samma rader
          i progress/quiz_answers/course_enrollments som klassiska vyn; gamification orörd. Testraderna borttagna
        * Pixeljämförelse före/efter (översikt, kurs, dashboard, lärvägar, klassisk lektion, admin, adminkurser, diplom):
          0 px skillnad — efter att typsnittsvikterna begränsats till Googles tidigare (Inter 400–600, Fraunces 400–500)
        * Växeln: standard/kurslista/?ui=/?ui=auto, felaktig CSRF ändrar inget. ÅTERSTÄLLD till klassisk, inga kurser
  - [x] Brett test: alla 288 lektioner i aktiva kurser renderas i C2 utan PHP-fel (287 med text, 260 quiz, 212 AI,
        52 video). OBS vid test: /var/log/apache2/*.log i containern är länkar till stdout/stderr — läs dem inte med wc/grep
  - [x] Dra-och-släpp-frågor fungerade inte (rapport Thomas 2026-10-01). Orsak i delade quiz-client.js (även klassisk vy):
        kategorisera hade släppzonen på det inre .cat-bucket-items som är 0 px högt när tomt → släpp mitt på kategorin
        registrerades aldrig. Rättat: hela .cat-bucket är släppzon. NYTT: klicka-för-att-placera (mus, finger, Enter/
        mellanslag) för kategorisera + para ihop, pilknappar ↑↓ för ordna. Instruktionstexterna i quiz.php uppdaterade.
        Testat: båda vyerna, alla tre typerna → "Rätt"; drag mitt på kategorin; mobil med tryck (hasTouch) → "Rätt"
  - [x] Logga: den påhittade trädloggan (från mockupen) ersatt med organisationens riktiga logga via
        getHeaderOrganizationIcon() (Sambruk för sambruk.se), annars Stimmas riktiga logga
  - [x] Fast kortstorlek inom en lektion: bredd per lektion (sl-lesson--wide/narrow), lika höjd via equalize() (mäts på plats, tak 900 px), "Hoppa över frågan" ovanför knapparna, enhetlig bottenpadding — en kortstorlek och en knapposition per lektion på 1440 och 1024 (mobil: klistrad knapprad, höjden följer innehållet)
  - [x] Committad och pushad 2026-10-01 (0ec5c1b), docs/stimma-c2.zip medvetet utanför repot
  - [x] Innehållsförteckningen som nedfällbar panel till vänster om kortet (2026-10-02): bredvid kortet när det finns plats (panel 220–300 px, valet sparas i localStorage), annars över innehållet (Esc/klick utanför stänger). Innehåll-knappen flyttad till vänster i toppraden. Kortets storlek oförändrad i alla lägen (uppmätt 1536/1440/1366/1280/1024/390)
  - [x] Committad och pushad 2026-10-02
  - Kvar/kända begränsningar: Lektion utan quiz kan inte bli klar (som förut) → C2 visar "Tillbaka till kursen".
    background_color per lektion används inte i C2
- [ ] (Låt bli tills vidare, beslut 2026-10-01) 210 lektioner med BARA legacy-quizfråga visas utan quiz (13 i aktiva
      kurser 122, 123, 142). admin/lessons.php räknar legacy-dubbletter → "Quiz (2)"
- [x] Importera kurs i admin ska förstå kurspaket (2026-10-01, beställt av Thomas) — byggt, testat, pushat 2026-10-01
      Bakgrund: kurs 153 ("Förebygg insiderhot") lästes in via admins GAMLA import → inga frågor, ingen infosida,
      inga bilder, alla sort_order=0 → admin visade lektionerna alfabetiskt (sort_order, title) och den ordningen
      sparades 10:01. Claude på Thomas dator har ingen serveråtkomst, så webbimporten är enda vägen.
  - [x] include/kurspaket.php: delad validering + inläsning (flyttad ur tools/las_in_kurspaket.php)
  - [x] Formatet: image_file (färdig bild i ZIP:ens images/) för kurs och lektion, går före image_wish
  - [x] admin/import.php: kurspaket (JSON eller ZIP) → kärnan; gamla exportfiler som förut. Fellista i UI. CSRF-kontroll
        (AJAX-vägen saknade den). Uppladdade bilder städas bort om valideringen fallerar
  - [x] tools/las_in_kurspaket.php: använder kärnan, tar även ZIP (440 → 175 rader)
  - [x] docs/KURSFORMAT.md: avsnitt "Skapa bilderna med fal.ai" i 7A (modell, storlekar, prompt, nedladdning, direkt-API, gateway-skillnaden). Verifierat via gatewayen 2026-10-01: 1536×1024 och 1024×1024
  - [x] docs/KURSFORMAT.md: webbimport som huvudväg (9A), CLI (9B), image_file + bildspecifikationer (7A), image_wish (7B)
  - [x] Testat 2026-10-01: CLI felpaket (JSON med image_file, ZIP med saknade bilder) stoppas; ZIP skarpt → omslag +
        lektionsbild + infosida + frågor + rätt ordning; webb: utan CSRF-token nekas, felpaket → fellista, JSON-paket OK,
        gammal export (export.php) → gammal väg OK; webbläsare: röd/grön ruta, inga JS-fel. Läcka hittad och rättad:
        exit inuti try hoppade över finally → uppackad ZIP blev kvar i /tmp vid valideringsfel. Testkurser 154–158 och
        deras bildfiler borttagna. Exemplet i dokumentet provkört OK
  - [x] ZIP med allt i EN undermapp godtas (kpZipRot: Windows/macOS "Komprimera"), skräpfiler ignoreras; två
        kursmappar eller lösa filer utanför mappen avvisas. Testat 5 varianter + skarp webbimport (kurs 162, borttagen)
  - [x] Insiderhot-kursen återimporterad av Thomas: kurs 161 komplett (omslag + 5 lektionsbilder, infosida, 15 frågor, rätt ordning)
  - [ ] Ta bort de äldre försöken 153 (gammal import), 159 och 160 (utan bilder) — väntar på Thomas OK
- [x] docs/KURSFORMAT.md — beskrivning av kursformatet för att Claude självständigt ska kunna skapa kurser (2026-10-01, beställt av Thomas)
  - [x] Kartlagt: courses/lessons/quiz_questions, 11 frågetyper (include/quiz.php), cleanHtml-regler, pagebreak/[video],
        AI-generatorns konventioner (ai_lesson_helper.php), bildstilar/storlekar
  - [x] Fynd: admin/import.php + export.php är LEGACY (bara gamla enkelfrågan, ingen quiz_questions/infosidor) — oanvändbara här.
        importCourse() i cron/process_ai_jobs.php stöder questions[] men ligger i ett cron-skript. delete_module.php = död kod (tabell finns ej)
  - [x] Verifierat skarpt: kurs + lektion + infosida + frågor via aiLessonInsert() från CLI renderas rätt (testkurs 151 borttagen)
  - [x] tools/las_in_kurspaket.php — läser in ett kurspaket (JSON, format stimma-kurspaket-1) som INAKTIV kurs.
        Validerar allt (fält, HTML mot cleanHtml-reglerna, alla 9 frågetypers quiz_data), --provkor, --bilder.
        Testat skarpt 2026-10-01: felpaket → 12 fel, inget skrivet; testpaket (kurs 152) → 4 lektioner/infosidor,
        9 frågor; Stimmas gradeQuizQuestion() rättar alla 9 typer rätt och underkänner fel svar; webbläsare: kurssida,
        inline-video, AI-chatt, infosidor OK, inga JS-fel. Testkurs 152 borttagen. --bilder EJ testat skarpt (kostar)
  - [x] Committat och pushat 2026-10-01. courses.php och .gitignore lämnades utanför
  - [x] docs/KURSFORMAT.md skriven: arbetsflöde, struktur, alla fält, HTML-regler, block, sidbrytning, video, AI-chatt,
        9 frågetyper med quiz_data och regler, bilder (stil, motiv, kostnad), pedagogiska riktmärken, verktyget,
        fullständigt exempel (provkört OK), rapport, kontrollista, källbilaga
  - [x] YouTube-oEmbed-kontrollen verifierad (200 finns / 400 finns inte) — men 200 garanterar inte uppspelning,
        texten säger det och videor ska listas i rapporten
- [x] Buggar i lektionsredigeraren (2026-09-28, rapporterat av Patrik Hellstrand, IT-strateg) — rättat, verifierat, pushat
  - [x] YouTube-länken sparas inte om man inte klickat igenom flikarna före Spara
        Orsak: video_type sätts bara vid klick på en flik; YouTube-fliken är förvald utan att sätta den.
        Omvänt fall värre: klick på fel flik + Spara kastade den andra videon — en UPPLADDAD fil raderades.
        Fix (edit_lesson.php): servern avgör på vad som är ifyllt; fliken avgör bara när både länk och fil finns
  - [x] "Lägg till svarsalternativ" på Flerval lägger alternativen under Enkelval
        Orsak: renderChoiceFields() ritas för båda typerna → två id="choice-rows"; getElementById tog enkelvals.
        Fix: klass + knappens egen sektion. Följdbugg rättad samtidigt: rätt-svar är radindex och räknades
        inte om efter borttagen rad eller tomt alternativ → fel alternativ kunde markeras rätt. Nu numreras
        raderna om vid sparande och servern flyttar indexen med när tomma alternativ tas bort
  - [x] Verifierat i webbläsare mot inaktiv testkurs 150 / lektion 1465: länk utan flikklick sparas; klick på
        uppladdningsfliken behåller länken; lokal video + klick på YouTube behåller video OCH fil; tömt länkfält
        tar bort; flerval 4 klick → 5 rader i flerval, 1 i enkelval; flerval A,B,C,D,tom med B+D rätt och A
        borttagen → [B,C,D] rätt [0,2]; enkelval X,tom,Z rätt → [X,Z] rätt 1. Inga JS-fel.
        Testdata borttagen (explicita id:n + testvideofilen)
  - [x] Committat och pushat 2026-09-28. courses.php och .gitignore lämnades utanför
  - [x] Återkoppling till Patrik skriven: exports/aterkoppling_patrik_hellstrand_2026-09-28.txt (gitignorerad) — ska in i supportsystemet
- [x] Logga per domän (2026-09-28, beställt av Thomas) — byggt, verifierat, committat och pushat
  - [x] migrations/049: domain_settings.logo_url + logo_alt
  - [x] functions.php: resolveDomainLogo() (domän → överordnad domän → organisation) + storeLogoUpload()
  - [x] getHeaderOrganizationIcon() använder domänloggan först för domänanvändare
  - [x] domains.php: kolumn "Logga" + gemensam modal (ladda upp, alt-text, ta bort) — bara superadmin
  - [x] Verifiera: uppladdning, arv till underdomän, fallback till org, borttagning, visuellt
        Testat mot logotest.example + utb.logotest.example (tillfälligt i allowed_domains.txt, återställd och
        cmp-verifierad): skadlig SVG (onerror) avvisas, okänd domän avvisas, fel CSRF avvisas, uppladdning sparar
        fil + namn, namnbyte utan fil behåller filen, filbyte raderar gamla filen, borttagning raderar filen.
        Underdomänen ärver, vimmerby.se/edu.sater.se/gmail.com faller tillbaka till org som förut.
        Skärmbilder: kolumnen (egen logga full, ärvd blekt + "ärvd"), modalen i båda lägena, inga JS-fel.
        Testdata borttagen (bara logotest-raderna och deras fil). Ingen riktig domän har fått logga
  - [x] Committa och pusha 2026-09-28 (PAT:en fungerar igen — 200, push-behörighet). courses.php och .gitignore lämnades utanför
- [x] Bättre AI-bilder (2026-09-17, beställt av Thomas) — byggt, testat skarpt, committat och pushat
  - [x] Diagnos: prompten bad inte om något konkret motiv, stilanvisningen förbjöd ansiktsdrag
        ("no detailed facial features" → kusliga ansiktslösa personer), allt genererades kvadratiskt
        (1024x1024) trots att omslaget visas som banner (110 px i kort, 340 px på kurssidan), och
        kvaliteten var låst till 'medium'
  - [x] include/ai_image_helper.php är nu navet: aiImageStyles(), aiImageStyleDirective($stil),
        aiImageBuildPrompt($typ,...), aiImageSizeFor(), aiImageQualityFor(), WebP-stöd, kostnadsfunktioner.
        Prompten byggs på ETT ställe i stället för fyra
  - [x] Prompten ber om en konkret vardagsscen i svensk offentlig miljö, vänliga ansiktsdrag och
        crop-säker komposition. Negativlistan utökad (ikonbubblor, hänglås)
  - [x] Kursomslag: 1536x1024 + quality 'high'. Lektionsbild: 1024x1024 + 'medium' (visas i smal spalt)
  - [x] WebP direkt från API:t (output_format webp, compression 82) — 2,8 MB PNG → 212 kB WebP.
        Ingen GD/Imagick behövdes i containern, vilket var det jag först trodde
  - [x] Bildstil per kurs (courses.image_style, migration 048): Varm illustration / Fotografiskt /
        Lugnt grafiskt. Ärvs av lektionsbilderna och av bakgrundsjobbet
  - [x] Timeout 120 → 240 s i alla tre bildvägarna. Mätt: bred bild i hög kvalitet tar ~110 s, alltså
        precis under den gamla gränsen. Nginx släpper igenom 300 s
  - [x] Kostnaden räknas på FAKTISKA bildtokens (migration 048: ai_pricing.image_token_per_1m_cents,
        priser från OpenAI 2026-09-17). Loggades tidigare som fast 8 cent oavsett storlek och kvalitet —
        verkligt pris för en bred bild i hög kvalitet är 17 cent. Kvoten drar fortfarande 10 000 tokens/bild
  - [x] Kostnad visas i gränssnittet före generering (uppskattning per storlek/kvalitet) och faktiskt
        belopp i kvittensen efteråt. Belopp i US-cent — ingen påhittad växelkurs
  - [x] Bakgrundsjobbet: gamla DALL-E-måttet 1792x1024 föll tyst tillbaka till kvadratiskt; använder nu
        aiImageSizeFor() och samma promptbyggare som knapparna i admin
  - [x] Skarpt test mot testkurs 143: 110 s, 212 kB WebP 1536x1024, image_style sparad,
        ai_usage_log: 280 input + 5488 bildtokens, cost_cents 17
  - [x] Testkurs 143 och dess bildfil borttagna (explicit id). Övriga kurser orörda
  - [x] Visuell kontroll: stilväljaren visar tre stilar med hjälptext, vald stil sparas, kostnad och
        tidsåtgång står i hjälptexten. Kostnadstext även i lektionsvyerna (3,2 US-cent). Inga JS-fel
  - [x] Tillägg 2026-09-17 efter Thomas fråga (lektionen frågade ingenting):
        * Fältet "Vad ska bilden visa?" vid BÅDA knapparna (kurs, lektion) och i AI-skapa-lektion.
          Texten läggs först i prompten som "The image must show: …", max 300 tecken, sparas inte
        * Lektionsvyerna visar vilken stil kursen har ("Bilden skapas i kursens stil: Fotografiskt").
          I lektionsredigeraren uppdateras texten när man byter kurs i väljaren
        * Verifierat skarpt: lektionsbild med önskemål, 45 s, 79 kB WebP, 5 cent, stilen ärvdes (foto)
        * Kostnadsuppskattningen justerad efter mätning: 1024x1024 medium är 1756 tokens, inte 1056
  - [x] Testdata borttagen (kurs 144, lektion 1437, bildfilen). Inga riktiga kurser rörda
  - [x] Committat och pushat 2026-09-17 i en commit. public/admin/courses.php (SCORM-import avstängd
        2026-09-04) lämnades utanför som tidigare — separat, äldre ändring
- [x] Ogiltigförklaring av PUB-avtal (2026-09-16, beställt av Thomas) — byggt, verifierat, committat och pushat
  - [x] migrations/047_pub_agreement_invalidation.sql — invalidated_at, invalidated_by, invalidated_by_email,
        invalidation_comment på pub_agreement_artifacts + index (applicerad)
  - [x] functions.php: isPubArtifactInvalidated(), getValidPubAgreementArtifact(), invalidatePubArtifact(),
        revalidatePubArtifact(), slackPubFlaggaOmUtanGiltigtAvtal()
  - [x] 🔴 Ogiltigförklaringen släcker även domänens (och orgens) has_pub_agreement — grinden läser flaggan,
        inte artefakten. Utan det hade markeringen bara varit en etikett. Orgens flagga släcks bara när INGEN
        av orgens domäner har ett giltigt avtal
  - [x] pub_documents.php: statuskolumn i avtalslistan + superadminåtgärd i modalen med OBLIGATORISK kommentar,
        samt "Ångra ogiltigförklaring". CSRF och logActivity som övriga åtgärder
  - [x] domains.php: ogiltigförklarat avtal visas med röd knapp i stället för att falla ner i "inget avtal",
        och modalen visar tidpunkt, vem och motivering
  - [x] Verifierat mot testdata (artefakt-id 12, testdoman-ogiltig.example): ogiltigförklaring → flaggan 1→0,
        datum nollställt, motiveringen i domänens anteckningar, logg skriven; ångra → allt återställt.
        userHasPubAgreement() går true → false, alltså kommer bannern tillbaka och omtecknande tillåts
  - [x] Testdata borttagen (explicit id 12 + domain_settings-raden). 9 skarpa avtal orörda
  - [x] Visuell kontroll i webbläsare: listan visar "Ogiltigt" med datum, modalen visar tidpunkt, vem och
        motivering. domains.php verifierad med testdomänen tillfälligt i allowed_domains.txt (filen återställd
        och verifierad identisk med säkerhetskopian efteråt)
  - [x] Rättat: ångra-knappen var btn-outline-danger mot röd bakgrund och syntes knappt — nu btn-light
  - [x] Committat och pushat 2026-09-16. public/admin/courses.php (SCORM-import avstängd 2026-09-04) lämnades
        utanför som tidigare — separat, äldre ändring
- [ ] Säter-feedback 2026-09-14 (läsbehöriga på edu.sater.se) — punkt 1 och 2 åtgärdade, verifierade och pushade, mail + "7 dagar" kvar
  - [x] Analys: `statistics.php` ("Statistik per användare") ger läsbehörig REDAKTÖRSGRENEN för
        användarlista, kursstatistik, kursdetalj och fullt genomförda (`if ($isAdmin)` på fyra ställen,
        läsbehöriggrenen från 2026-08-25 täckte bara kurslistan och åtkomstkontrollen). Följd: taggfilter och
        domänfilter ignoreras helt — verifierat som både Viktoria (edu) och Anders (sater.se): 17 användare
        i listan och 4 i kurs 89 med och utan tagg. Rubriken "Alla användare i …" på rad 654 är hårdkodad och
        döljer att det är "användare som interagerat med kurserna"
  - [x] Analys: varför Anders inte märker det — han använder `course_stats.php`, där filtret fungerar (kurs 89:
        475 → 22 med taggen). För sub-domänkonton avgränsar course_stats kurslistan på `organization_domain`
        (buildDomainInClause) i stället för buildOrgCourseScopeClause. edu.sater.se äger 0 kurser → "Inga
        kurser hittades", och kurs-id i URL ger 302. De hänvisas alltså till den trasiga sidan
  - [x] Fix statistics.php: `$isAdmin` → `$isAdmin || $isViewer` i de fyra datagrenarna + rubriken på användarlistan
        visar `$userListTitle` i stället för hårdkodat "Alla användare i …"
  - [x] Läckagekontroll: de 17 är 5 edu.sater.se + 12 sater.se (kurs 70, 83, 89) — inga andra organisationer idag,
        men en edu-läsbehörig ser sater.se-användare utanför sitt scope. Latent läcka: redaktörsgrenen saknar
        domänvillkor, så en global eller delad kurs hade listat alla organisationers deltagare (0 globala kurser nu)
  - [x] Fix course_stats.php: kurslista + åtkomstkontroll via buildOrgCourseScopeClause() (som statistics.php)
  - [x] course_stats.php: Inskrivna/Klara/summering räknas via courseStatsCountClause() — följer taggfiltret, och
        utan filter bara scopet + kursens publika deltagare (andra organisationers deltagare räknades in förut)
  - [x] Fix course_stats.php: kurslänkar, "Tillbaka" och Exportera för med båda filtren (`$filterQs`), aktivt filter
        visas i kursdetaljen
  - [x] Önskemål: taggar slår igenom vid klick — admin/include/js/filter_dropdown.js (laddas i admin-footern):
        auto-submit, listan öppnas igen på samma scrollposition, sökfält vid ≥8 poster. Gäller statistics,
        course_stats och users, både tagg- och domänlistor
  - [x] Verifierat 2026-09-14 via HTTP: Viktoria (edu, läsbehörig) 433 → 21 med tagg i statistics.php, kurs 89 → 21;
        course_stats visar 3 kurser (förut 0) och kurs 89 öppnas. Anders och Jonna (admin) 475 → 21, 6 kurser.
        Therese (redaktör) oförändrad. Säters ofiltrerade Inskrivna oförändrade (70: 4, 83: 13, 89: 4). Inga PHP-fel
  - [x] Verifierat i headless Chrome som Viktoria: Tillämpa dold, sökfält (55 taggar, "skola" → 20), klick laddar om
        med listan öppen, sökningen och scrollpositionen kvar; två val i följd → 26 användare. Inga JS-fel
  - [x] Committat och pushat 2026-09-14. public/admin/courses.php (SCORM-import avstängd 2026-09-04) är en
        separat, äldre ocommittad ändring och följde medvetet inte med
  - [ ] Inloggningsmail i skräpposten (nytt enligt Säter, M365-mottagare). Ej på publika blocklistor.
    - [x] Header analyserad 2026-09-14 (mail till anders.eriksson@sater.se 2026-08-21, inklistrad av Jonna):
          SPF pass (psrp.sambruk.se, 91.107.206.3), DKIM pass (d=sambruk.se, s=postal-zJnI1V), DMARC pass,
          compauth pass. Ändå SCL 5, SFV:SPM, CAT:SPM, SFTY 9.25, dest:J (JunkEmail), ämnet fick prefixet
          "Möjlig Spam:" av Säters policy. Alltså INTE ett autentiseringsfel — Microsofts filter bedömer
          avsändaren/innehållet. Stämmer i tid med reläincidenten (91 000 bedrägerimail från samma IP och
          d=sambruk.se, 21 juni–17 aug). Return-path via psrp fungerar (regressionen 2026-08-17 syns inte)
    - [ ] Kortsiktigt hos Säter: rapportera som felklassat i Defender (Submissions) + transportregel som
          sätter SCL -1 för noreply@sambruk.se när DKIM d=sambruk.se passerar
    - [x] BESLUT 2026-09-14 (Thomas): Stimma ska INTE skicka via M365 — Postal behålls
    - [x] Textversion i alla mail (multipart/alternative) — include/mail.php
      - [x] mailHtmlToText() + mailBuildAlternative() + dot-stuffing/QP i sendSmtpMail och sendSmtpMailWithAttachment
        (valfri param $textMessage sist; utelämnad skapas texten ur HTML:en — alla 12 anropsställen får textdel)
      - [x] Handskriven textversion för inloggningsmailet (include/auth.php)
      - [x] Testat 2026-09-14 mot fejk-SMTP i containern: multipart/alternative (text, html) resp. mixed(alternative, pdf),
            HTML identisk efter avkodning, punktrader dubblerade, längsta rad 82, inga ensamma LF. Listpunkter fick
            tom rad emellan i autotexten — rättat (</li> ger ingen radbrytning)
      - [x] Skarpt testmail skickat 2026-09-14 09:12 UTC till thomas.wennersten@sambruk.se (Postal: 250, loggat OK)
      - [ ] Läs headern på testmailet (SCL, SFV, CAT) och jämför med Säters SCL 5 från 2026-08-21
      - [x] Committat och pushat 2026-09-14
  - [x] "7 dagar på inloggningssidan": Jonna bekräftar 2026-09-14 att texten är borta (den skarpa sidan har sagt
        "en gång i månaden" sedan 2026-08-25 — troligen en gammal flik eller cache)
- [x] LICENSE-fil skapad 2026-09-09 — README hänvisade till GPL v2 och en LICENSE-fil som inte fanns
      i repot. Full GPL-2.0-text tillagd i repo-roten så GitHub kan detektera licensen
- [x] Sambruk/stimma är privat igen — verifierat 2026-09-14 (`visibility: private`, anonymt API-anrop 404,
      forks 0). Var publikt 2026-09-09. Blir det publikt igen är de 31 gamla SHA:na åter nåbara, så
      purge-ärendet hos GitHub Support behövs fortfarande
- [ ] 🔴 Personuppgifter i det PUBLIKA GitHub-repot — historiken rensad 2026-08-21, EXPONERINGEN KVARSTÅR
  - [x] `import_users.sql`, `allowed_domains.txt` och `docs/pdf/*.pdf` rensade ur hela historiken med
        git filter-repo och force-pushade (132 commits bevarade, .git 97 MB → 11 MB, tagg v2.0.0 bevarad).
        Säkerhetskopia före rewrite: /opt/app/stimma-git-backup-20260821/ (bundle + filerna)
  - [x] Ärendetext till GitHub Support färdigskriven 2026-09-09 med allt Support ber om (repo, 2 PR,
        first-changed-commit 382e2c4→0531818 ur .git/filter-repo/, ingen LFS, forks 0) samt bilaga med
        de 31 verifierat nåbara SHA:n. Ligger i `.git/github-support-arende.md` (kan inte committas).
        Återstår: sätt repot till private och skicka ärendet på support.github.com
  - [x] Ärendet inskickat av Thomas till GitHub Support (före 2026-10-16). Inget svar per 2026-10-16.
        Kontroll 2026-10-16: repot privat (anonymt 404), men 382e2c4/ae362aa och import_users.sql@382e2c4
        ger fortfarande 200 med token → purge ej utförd. Kontrollera igen efter svar
  - [ ] **Gamla objekt går fortfarande att hämta anonymt på GitHub via commit-SHA** — verifierat HTTP 200 på
        raw.githubusercontent.com för PUB-avtalet (ae362aa) och för import_users.sql på 31 av 128 gamla
        commits (382e2c4 m.fl. — 689db8f ger däremot 404, den SHA:n var felnoterad).
        Bara GitHub Support kan städa bort dem: begär "purge unreachable objects" för Sambruk/stimma
  - [x] **Forkarna är borta** (verifierat 2026-09-09): joakimbergros/stimma och ereffner/stimma ger 404
        både anonymt och med token, och syns inte i ägarnas publika repolistor. Sambruk/stimma: forks 0
  - [ ] Bedöm om detta är en personuppgiftsincident att anmäla: 93 namngivna tjänstemän hos ~49 kommuner
        och myndigheter, publikt exponerade sedan 2025-12-04 (import_users.sql) respektive 2026-02-13 (PUB-avtalet)
- [x] SCORM-import: zip-paket → Stimma-kurs (2026-08-20). Utredning: memory/scorm_import.md
  - [x] include/scorm_extractor.php: manifest-parsning, SCO-text, bilder/video, textklump (verifierad mot 4 syntetiska paket)
  - [x] public/admin/ajax/import_scorm.php: uppladdning, validering, zip-bombsskydd, diskkontroll
  - [x] cron/process_ai_jobs.php: detectImportMarker() + mappning av BILDFIL/VIDEOFIL (video_type='local')
  - [x] admin/courses.php: knapp + modal + JS för SCORM-import
  - [x] Verifierat E2E: 4 syntetiska paket (SCORM 1.2, 2004 med xml:base, Rise-likt JS-paket, paket utan manifest),
        HTTP-uppladdning mot ajax-endpointen och full AI-körning → kurs med rätt bild/video per lektion
  - [x] Skarp körning mot MSB DISA-paketet (jobb 67 → kurs 135) avslöjade tre saker, alla åtgärdade:
    - [x] Bakgrundsjobbet startade aldrig: trigger_ai_processor.php loggade till /var/www/html/upload
          (root-ägd sedan webrots-omläggningen 2026-08-17) → shell-omdirigeringen nekades och processen dog.
          Loggen går nu till public/upload med fallback till sys_get_temp_dir()
    - [x] Synkron fallback i triggern var död sedan tidigare (processorns CLI-spärr) — släpps nu igenom
          via konstanten STIMMA_JOB_PROCESSOR_INTERNAL (direkt HTTP-anrop ger fortfarande 403)
    - [x] Enkel-SCO-paket klipptes vid 8000 tecken: textbudgeten fördelas nu per avsnitt (60k totalt),
          fas 2 får bara sin egen del av källtexten, typsnittsskräp och ligaturer städas bort
  - [x] Kopieringsläge byggt efter återkoppling: AI-omskrivning duger inte när kursen ska likna originalet
    - [x] include/scorm_storyline.php: Storyline-paket läses ur html5/data/js (scen → lektion, altText → text,
          assetLib → bilder/film, frekvensfilter mot navigation, svarsalternativ under radioknappar)
    - [x] include/scorm_course_builder.php: kurs + lektioner skapas direkt, media kopieras, generisk HTML saneras med cleanHtml()
    - [x] ajax/import_scorm.php: import_mode=copy (standard) / ai
    - [x] admin/courses.php: lägesval i modalen, AI-inställningar döljs i kopieringsläge
    - [x] Verifierat mot MSB:s riktiga DISA-paket (88 MB, Storyline): kurs 137 = 11 lektioner,
          11 filmer, 27 bilder, 18 475 tecken originaltext. Bild och film verifierat serverade över HTTP
  - [x] SCORM-importen dold för alla utom superadmin (2026-08-20). Thomas underkände även kopieringsläget
        (kurs 137) och sätter sig in i SCORM-formatet innan arbetet fortsätter. Gäller både knappen/modalen
        i admin/courses.php och ajax/import_scorm.php (403 för alla utom role=super_admin)
  - [x] Knappen "Importera SCORM" borttagen ur admin/courses.php (2026-09-04): $scormImportAllowed = false,
        vilket också tar bort modalen. Backend (ajax/import_scorm.php, include/scorm_*.php) ligger kvar orörd
  - [ ] PAUSAD i väntan på Thomas riktning. Öppna trådar när den tas upp igen:
    - [ ] Vad var dåligt i kurs 137? (introduktionslektionen rörig, text utan layout, frågor rättas inte)
    - [ ] Ska paketets quizfrågor konverteras till riktiga Stimma-frågor? Rätt svar finns i Storylines data
    - [ ] Alternativ som inte utretts: bädda in paketet som det är i en sandlådad iframe på egen origin
          (kräver separat domän + SCORM-runtime, men bevarar originalet exakt)
  - [ ] Städa bort testkurserna 135 och 136 när Thomas jämfört
  - [x] Dokumentation: admin/user_guide.php + public/docs/USER_GUIDE.md + CHANGELOG (v2.2.0)
- [x] Lärvägar (learning paths) (2026-08-13). Plan: /root/.claude/plans/vi-ska-skapa-en-swift-candy.md
  - [x] Migration 044: learning_paths, learning_path_courses, learning_path_shared_domains + index på progress
  - [x] include/functions.php: buildCourseVisibilityClause() + getCourseProgressForUsers()
  - [x] include/learning_paths.php: CRUD, delade domäner, behörighet, synlighetsfilter, batchad status
  - [x] admin/learning_paths.php: lista, skapa, radera + menypost i admin/include/header.php
  - [x] admin/ajax/update_learning_path_order.php: drag-and-drop-ordning
  - [x] admin/edit_learning_path.php: formulär + tvåpanels-kurskoppling
  - [x] include/learning_paths.php del 2: batchad status + getLearningPathOverviewForUser()
  - [x] learning_paths.php (student) + länk i include/sidebar.php
  - [x] index.php: sektionen "Mina lärvägar"
  - [x] admin/learning_path_stats.php: matrisvy över genomförda/registrerade
  - [x] Kaskader: delete_course.php + varning i courses.php + kommentarer i users.php/copy_course.php
  - [x] Dokumentation: admin/user_guide.php + docs/USER_GUIDE.md + CHANGELOG.md (v2.1.0)
  - [x] E2E-verifierat: synlighet per org/domän/public_only, IDOR (edit, statistik, sortering, kurssmuggling
        vid spara), kaskad vid kursradering, tomma tillstånd, konstant antal queries (35 oavsett antal lärvägar)
- [x] Uppföljning: migrera index.php:214-276 till buildCourseVisibilityClause() (kräver före/efter-regressionstest av kurskatalogen för huvuddomänadmin, sub-domänanvändare med org-taggar och public_only)
      KLART 2026-08-25. 59 rader inline-logik ersatta med ett anrop. Regressionstest:
      alla 887 användare jämförda gammal mot ny logik → 0 skillnader (461 med org-taggar,
      425 utan, 1 public_only). Syntetiska fall i transaktion med rollback för de grenar
      produktionsdatan saknar: publik registrering för domänanvändare, is_global, kurs
      delad med utvald domän, org-tagg på kurs, public_only med 0/1/2 kurser, okänt
      användar-id → alla lika. Sidan renderad för sex konton, kursinnehållet identiskt.
      OBS: helpern slår upp användaren själv, så index.php gör en extra users-query.
- [x] Statistik: filtrera per domän/organisation, flera samtidigt (2026-06-12)
  - [x] include/functions.php: getStatsDomainScope() + buildDomainFilterQuery(), val skärs alltid mot användarens scope
  - [x] admin/statistics.php: multi-select-dropdown, alla user-frågor mot valda domäner, filter följer med i export-länk
  - [x] admin/course_stats.php: filter i översikt, detaljvy och summeringar; publika deltagare exkluderas vid aktivt filter
  - [x] admin/export_statistics.php: respekterar scope + filter (fixar latent bugg där admin-export bara tog egen domän)
- [x] Synkverktyg + dokumentation (2026-06-08)
  - [x] admin/sync_tool.php: "Exempelfil"-knapp som laddar ner kommenterad CSV (UTF-8 + BOM, flera org-taggar via "/")
  - [x] docs/USER_GUIDE.md + admin/user_guide.php: avsnitt om Synkverktyget (manuell synk) och användarsynk via API
  - [x] admin/user_guide.php: fullständiga API-URL:er härledda från aktuell host
- [x] Tokenbeställningar för superadmin (2026-06-08)
  - [x] Migration 041_token_order_billing: billed_at + billed_by på token_orders
  - [x] include/token_balance.php: getAllTokenOrders(), getTokenOrdersBillingSummary(), setOrderBilled()
  - [x] admin/token_orders.php: superadmin-vy med nyckeltal, filter, markera debiterad + CSV-export av ej debiterade
  - [x] admin/include/header.php: menypost "Tokenbeställningar" (superadmin)
- [x] Enhetlig rollterminologi: Redaktör och Användare (2026-06-08)
  - [x] users.php, export_users.php, sync_tool.php, api_keys.php, user_guide.php, docs/USER_GUIDE.md
  - [x] normalizeRole() känner igen "redaktör/redaktor/användare" vid CSV-import (interna rollvärden oförändrade)
- [x] IDOR-härdning i kurs-/lektions-endpoints (2026-05-13 + 2026-06-08)
  - [x] include/functions.php: kanonisk userCanModifyCourse() (super_admin / org-scopad admin / kursredaktör)
  - [x] edit_course, delete_course, delete_lesson, add/remove_course_editor, update_info_page_owner
  - [x] update_course_order, update_lesson_order, generate_course_image, generate_lesson_image
- [x] Huvuddomän-scope: sub-domän-admins ser bara egen domän (2026-06-08)
  - [x] getEffectiveOrgScopeDomains() + isUserOnPrimaryOrgDomain() i functions.php
  - [x] Kurser, Taggar, Statistik, Användare scopeas per huvuddomän/underdomän
  - [x] Synlighets-/delningskontroller endast för huvuddomän; nya sub-domänkurser låses via course_shared_domains
  - [x] Org/domän/scope-modellen dokumenterad i user_guide.php + docs/USER_GUIDE.md
- [x] AI-kvoter: visa alla scopes (org + vitlistade domäner) med default-rader (2026-06-05)
- [x] Diplom-kriterier, retry-blockering och cert-backfill (2026-06-05)
  - [x] Migration 043: courses.allow_quiz_retry, course_completion_criteria, quiz_answers
  - [x] lesson.php: recordQuizAnswer() + server-side blockering av omtag när allow_quiz_retry=0
  - [x] gamification.php: evaluateCourseCriteria() gatar recordCourseCompletion (grandfathering av historiska completions)
  - [x] admin/edit_course.php: "Diplom-kriterier"-sektion (procenttröskel + retry-switch)
  - [x] migrations/backfill_missing_certificates.php + migration 042 (lesson_video_position)
- [x] Token-ekonomi + AI-säkerhetshärdning (2026-05-13)
  - [x] Migration 040: saldo per organisation, 6 paket, append-only token_transactions
  - [x] cron/monthly_token_refill.php: auto-påfyllning den 1:a (Ofelia), tak 3× paketstorlek
  - [x] admin/order_tokens.php + saldobanner i admin-header
  - [x] Migration 041_image_model_migration + include/ai_image_helper.php (gpt-image-1-mini default, dall-e utfasad)
  - [x] Kvotkontroll före AI-bildgenerering (tidigare billing-bypass), dead-code utan usage-loggning borttagen
- [x] Lektions-UX: multipage, quiz per fråga, navigering (2026-05-13)
- [x] Kurskatalog visar alla kurser + avbrutna kurser i Avslutade-fliken (2026-05-11)
  - [x] index.php: kurskatalogen filtrerar inte längre bort påbörjade/klara kurser
  - [x] index.php: kontextuell knapptext i katalogen ("Börja kursen" / "Fortsätt" / "Gå igenom igen")
  - [x] index.php: status-badge i katalogen ("påbörjad" / "klar" / "avbruten") för både kort- och listvy
  - [x] index.php: pre-bucket räknar abandoned som "Avslutade"
  - [x] index.php: tab-loop inkluderar abandoned-kurser i Avslutade-fliken
  - [x] index.php: "Avbruten"-badge i Mina kurser (kort + lista) med Återuppta-knapp
  - [x] index.php: is_done prioriteras före is_abandoned i visning (100% klar = Slutförd, oavsett abandoned-flagga)
  - [x] resume_course.php: ny POST-endpoint som återställer course_enrollments.status till 'active'
  - [x] admin/include/header.php: "AI-användning"-menypost synlig för admins (inte bara superadmin) — ai_usage.php stödde redan org-scope-filtrering
- [x] Publika kurser (2026-04-22) — stor feature, se /root/.claude/plans/det-finns-ett-nskem-l-quiet-kazoo.md
  - [x] Migration 025: access_mode, is_public, public_registration_token, public_course_access, public_registration_intents
  - [x] include/functions.php: helpers (generate/validateToken, grantAccess, hasAccess, purgeData, maybeDeleteOrphan)
  - [x] include/auth.php: auto-promotion public_only→domain vid domänmatch i verifyLoginToken
  - [x] public_register.php: anonym registreringsform (e-post + namn), sessions-baserad rate-limit, intents-rad
  - [x] verify.php: slå upp intents per verifieringstoken (cross-device), grant access, same-origin-check på redirect
  - [x] index.php: villkorad query för public_only vs domain-användare (union av domänscope + public_course_access)
  - [x] lesson.php: hasPublicCourseAccess-check för public_only
  - [x] include/header.php: dölj PUB-banner + admin-länk + domän-label för public_only
  - [x] admin/edit_course.php: nytt "Publik kurs"-kort med toggle, URL, kopiera, förnya
  - [x] admin/ajax/toggle_public_course.php + regenerate_public_token.php
  - [x] admin/courses.php: "Publik"-badge med länk till deltagarlistan
  - [x] admin/public_participants.php: deltagarlista med multi-select + progress-ikoner för stegvisa + progress-bar för bulk
  - [x] admin/ajax/delete_public_participants.php: bulk-delete med CSRF + bekräftelsemail
  - [x] admin/include/confirm_destructive.js: återanvändbar kryssruta + RADERA-gate
  - [x] leave_public_course.php: deltagarens självradering + bekräftelsemail (två-spärr-UI)
  - [x] abandon_course.php: omdirigera publika till leave_public_course.php
  - [x] admin/users.php: fix komplett delete-cascade (buggfix)
  - [x] cron/send_reminders.php: inkludera publika användare (buggfix)
  - [x] admin/delete_course.php: sweep orphan public-only users efter kursradering
  - [x] E2E-verifierad: registrering, verify, access-filter, leave, orphan-delete, auto-promotion
- [x] Permanent ursprungsetikett på kopierade kurser (2026-04-22)
  - [x] Migration 024: courses.original_organization_domain + backfill + index
  - [x] include/functions.php: getOriginalOrganizationLabel()-helper
  - [x] admin/copy_course.php: sätter original till källans original (eller källans domän)
  - [x] admin/import.php: respekterar original_organization_domain från exportfil, annars importörens domän
  - [x] admin/export.php: inkluderar original_organization_domain + organization_domain i export-JSON
  - [x] admin/edit_course.php: INSERT för nyskapad kurs sätter original = skaparens domän; UPDATE rör inte fältet
  - [x] admin/cron/process_ai_jobs.php: AI-genererade kurser får skaparens domän som original
  - [x] admin/courses.php: info-badge "Ursprung: Org (domän)" i kurslistan när original != nuvarande org
  - [x] admin/edit_course.php: samma badge i formulärhuvudet
  - [x] Badgen visas endast i admin-vyer, aldrig i student-vyer (index.php/lesson.php)
- [x] Superadmin "Visa som"-funktion (2026-04-22)
  - [x] include/functions.php: isImpersonating()-helper
  - [x] admin/impersonate.php: POST-endpoint för att starta (CSRF, superadmin-only, blockar självval + super_admin-mål, nestat impersonation avbryts först)
  - [x] admin/stop_impersonate.php: POST-endpoint för att avsluta (återställer impersonator_*-session)
  - [x] include/header.php: röd banner med återställningsknapp för student-/lektionsvyerna
  - [x] admin/include/header.php: samma banner i admin-layouten om målet råkar vara admin
  - [x] admin/users.php: "Visa som"-knapp per användarrad (superadmin-only, ej mot super_admin eller sig själv)
  - [x] Audit: error_log-notering vid start och stopp
- [x] Domängruppering till organisationer (2026-04-10)
  - [x] Migration 023: organizations + organization_domains tabeller, organization_id på pub_agreement_artifacts
  - [x] include/functions.php: getOrganizationByDomain, getOrgScopeDomains, buildDomainInClause, buildEmailDomainInClause, userHasPubAgreement, createOrganization m.fl.
  - [x] include/functions.php: savePubAgreementArtifact slår upp organization_id automatiskt
  - [x] index.php: student-vy expanderar org-scope
  - [x] admin/index.php, users.php, courses.php, edit_course.php, edit_lesson.php, copy_course.php, certificates.php, course_stats.php, tags.php, reminders.php: org-scope-filtrering
  - [x] admin/ajax/search_users.php: org-scope-filtrering
  - [x] pub_agreement.php: lyfter PUB-avtal till org-nivå (updateOrgPubAgreement) när domänen är grupperad
  - [x] include/header.php: PUB-banner använder userHasPubAgreement, profilpanel visar org-namn
  - [x] admin/organizations.php: nytt superadmin-CRUD (skapa, redigera, ta bort, tilldela domän, primär domän)
  - [x] admin/include/header.php: nytt menyval "Organisationer"
  - [x] admin/domains.php: ny kolumn "Organisation" med klickbar länk
- [x] Dynamiska startdatum för stegvisa kurser — löpande registrering (2026-03-31)
  - [x] Migration 022: enrollment_type ENUM('bulk_start','rolling') på courses
  - [x] functions.php: enrollUserInSequentialCourse() utökad med $startDate + getProjectedEndDate() + getLatestAvailableLessonDate()
  - [x] admin/ajax/enroll_user_sequential.php: AJAX-endpoint för individuell/grupp-inskrivning
  - [x] admin/edit_course.php: registreringsläge-val (bulk/rolling) + inskrivnings-UI med användarsökning och datumväljare
  - [x] admin/course_stats.php: nya kolumner (Startdatum, Senaste lektion, Beräknat slutdatum) + inskrivningsmodal
  - [x] cron/process_sequential_starts.php: exkluderar rolling-kurser från bulk-start
  - [x] admin/export_statistics.php: nya kolumner i Excel-export för rolling-kurser
- [x] Feedback från admin sater.se (2026-03-31)
  - [x] Redaktörssökning filtrerar nu på organisationens domän (admin/ajax/search_users.php)
  - [x] "Aktiv"-reglaget flyttat till toppen av kursformuläret med tydlig visuell indikator (admin/edit_course.php)
  - [x] Excel-exportknapp tillagd i Kursstatistik-detaljvyn (admin/course_stats.php)
  - [x] Diplomhantering filtrerar nu kurser och statistik på organisationens domän (admin/certificates.php)
  - [x] E-postnotifiering skickas nu när någon läggs till som redaktör (admin/ajax/add_course_editor.php)
- [x] Uppgradera lektionsredigeraren till TinyMCE WYSIWYG (2026-03-25)
  - [x] Ladda ner och installera TinyMCE 6 (self-hosted) + svenskt språkpaket
  - [x] Skriv om admin/include/editor.php: contenteditable → TinyMCE textarea
  - [x] Fullständig toolbar för innehållseditorn (formatering, tabeller, bilder, länkar, innehållsblock)
  - [x] Enklare toolbar för AI-instruktion, AI-prompt och quiz-fråga
  - [x] Bilduppladdning via befintligt upload_image.php med storleks/placeringsklasser
  - [x] Innehållsblock-dropdown: Introduktion, Tips, Information, Exempel, Varning, Sammanfattning
  - [x] WYSIWYG-preview med editor-content.css (visar block-stilar i editorn)
  - [x] Uppdaterat cleanHtml() med stöd för a-taggar (http/https), tabeller (td/th med colspan/rowspan)
  - [x] cleanHtml() utökad: inline style-attribut med whitelisting av CSS-egenskaper (färger, typsnitt, storlekar, bakgrunder)
  - [x] Nya tillåtna taggar: span, h2, h5, s, sub, sup, blockquote, hr
  - [x] XSS-skydd: blockerar url(), expression(), parenteser i CSS-värden
  - [x] Utökad toolbar: typsnitt, fontstorlek, textfärg, bakgrundsfärg, radavstånd, justering, genomstruken
  - [x] Bilder: fri placering, storleksändring via drag, width/height-attribut, avancerad bildflik
  - [x] Tabell- och länkstilar i lesson.php frontend
  - [x] TinyMCE script-tag i admin/include/header.php
- [x] Integrera stimma-sync-tool i Stimma admin (2026-03-25)
  - [x] Extrahera performUserSync() till include/functions.php (delad logik)
  - [x] Refaktorera api/sync_users.php att använda performUserSync()
  - [x] Skapa admin/ajax/sync_users_direct.php (AJAX-endpoint med sessionsauth)
  - [x] Skapa admin/sync_tool.php (komplett sync-UI portad från stimma-sync-tool)
  - [x] Lägg till "Synkverktyg" i admin-menyn (header.php)
  - [x] API-endpoint och API-nyckelhantering oförändrade (för externa system)
- [x] API Kursstatus + Synligt kurs-ID (2026-03-04)
  - [x] admin/courses.php: ID-kolumn i kurstabellen
  - [x] admin/edit_course.php: kurs-ID badge i formulärhuvudet
  - [x] api/course_status.php: GET-endpoint med Bearer-auth, email+course_id, certifikatkontroll + progress
  - [x] admin/user_guide.php: nya sektioner (stegvisa kurser, kursstatistik, REST API med endpoint-dokumentation)
  - [x] docs/SYSTEM_DOCUMENTATION.md: REST API-endpoints tabell (sync_users + course_status)
- [x] Fix: "Kom ihåg mig" token matchade inte UI (720h→168h = 7 dagar) (2026-03-04)
  - [x] .env: REMEMBER_TOKEN_HOURS 720→168
  - [x] include/auth.php: fallback-värde och kommentarer uppdaterade
  - [x] admin/user_guide.php: "30 dagar"→"7 dagar" i sessionsinformationen
- [x] Regenerera API-nyckel i domänöversikten (2026-03-04)
  - [x] admin/api_keys.php: "Regenerera nyckel"-knapp + bekräftelsemodal i synk-per-domän-tabellen
  - [x] admin/api_keys.php: kursstatus-endpoint dokumenterad i API-dokumentationssektionen
- [x] Videouppladdning och streaming i lektioner (2026-03-04)
  - [x] Migration 019: video_type ENUM('youtube','local') i lessons + backfill
  - [x] upload/videos/ katalog + .htaccess säkerhet
  - [x] docker-compose.yml: PHP upload-gränser höjda (105M/110M, max_execution_time 300s)
  - [x] admin/upload_video.php: MP4/WebM uppladdning (max 100 MB, finfo MIME-validering)
  - [x] admin/edit_lesson.php: flikbaserat videogränssnitt (YouTube/Ladda upp) med progress bar
  - [x] lesson.php: HTML5 videospelare för lokala videor, YouTube iframe bibehållen
  - [x] admin/delete_lesson.php: raderar lokal videofil vid lektionsborttagning
  - [x] admin/copy_course.php: kopierar lokala videofiler med nytt filnamn
  - [x] admin/export.php: inkluderar video_type i exportdata (lokala videor exporteras ej)
  - [x] admin/import.php: hanterar video_type vid import (bara YouTube importeras)
  - [x] nginx: client_max_body_size 150M för stimma.sambruk.se
- [x] Dynamisk maxgräns för lektioner (superadmin-inställning i ai_settings)
- [x] Textlängd-inställning (kort/mellan/lång) i AI-genereringsmodalen
- [x] Tvåfas-generering: kursstruktur + individuellt lektionsinnehåll (fixar problemet med för få lektioner)
- [x] Höjd maxgräns för lektioner till 50 (var 20)
- [x] Fix: Kursradering blockerad av FK-constraints (certificates, course_tags, resources, ai_course_jobs, user_progress)
- [x] Uppdaterad användarhandbok med AI-kursgenerering, PUB-avtal, import/export, diplom m.m.
- [ ] Säkerhetsåtgärder fas 3: magic link-invalidering, credential rotation (se SECURITY.md)
- [x] Stegvisa lektioner + Kursstatistik med org-tagg-drill-down (2026-03-03)
  - [x] Migration 018: sequential_mode/interval/reminder-kolumner i courses, sequential_lesson_schedule, sequential_reminder_log
  - [x] include/functions.php: enrollUserInSequentialCourse(), unlockNextSequentialLesson(), isLessonAvailableForUser(), getSequentialCourseStatusForUser()
  - [x] admin/edit_course.php: stegvis-checkbox + intervall-/påminnelsefält
  - [x] lesson.php: enrollment vid första lektion, åtkomstkontroll, upplåsning vid avklarad lektion, AJAX-svar med tillgänglighetsinfo
  - [x] index.php: lås-/klock-ikoner, stegvis-badge i kurskatalogen
  - [x] cron/send_sequential_notifications.php: dagligt cron-jobb för ny-lektion och påminnelse-mail
  - [x] admin/course_stats.php: kursöversikt + detaljvy med org-tagg-gruppering
  - [x] admin/ajax/send_manual_sequential_reminder.php: manuell påminnelse med valfritt meddelande
  - [x] admin/include/header.php: nytt menyval "Kursstatistik"
  - [x] cron/send_reminders.php: exkluderar stegvisa kurser (sequential_mode = 0)
  - [x] admin/edit_course.php: ersatt checkbox-lista för organisationstaggar med sökbar klick-lista, valda visas som badges, "Alla"/"Rensa"-knappar, bokstavsordning
- [x] REST API Användarsynk (2026-03-02)
  - [x] Migration 015: api_keys-tabell + sync_enabled i domain_settings
  - [x] Migration 016: is_synced/sync_status/synced_at på users, user_org_tags, sync_log
  - [x] include/api_helpers.php: autentisering, rate limit, validering
  - [x] api/sync_users.php: POST-endpoint med full transaktionslogik
  - [x] admin/api_keys.php: nyckelhantering + synk-toggle per domän
  - [x] admin/sync_logs.php: paginerad synklogg
  - [x] admin/users.php: org-taggar, synk-ikon, synk-statusbadge, synk-filter
  - [x] admin/include/header.php: nya menyval (API-nycklar, Synkloggar)

## Framtida förbättringar
- [ ] Lägg till förhandsvisning av e-postmall
- [ ] Statistik per e-postkampanj
- [x] Kursdistribution per org-tagg + profilpanel (2026-03-03)
  - [x] Migration 017: course_org_tags-tabell
  - [x] include/functions.php: getOrgTagsForDomain(), getUserOrgTags()
  - [x] admin/edit_course.php: org-tagg checkboxar + POST-handler
  - [x] index.php: org-tagg-filtrering i $lessons och $orgCourses
  - [x] include/header.php: profilknapp + offcanvas-panel (namn, domän, roll, org-taggar)
  - [x] admin/courses.php: org-tagg badges i kurslistan
- [x] Statistik per kurs + org-tagg med drill-down till användarnivå

## Slutfört
- [x] Uppdaterad användarhandbok (2026-02-28): Nytt avsnitt AI-kursgenerering (tvåstegsflöde, inställningar, textlängd, bildgenerering), PUB-avtal (steg-för-steg signering, SMS-verifiering), import/export av kurser (ZIP), diplom/certifikat för studenter, domänhantering för superadmin, uppdaterade quiz- och felsökningsavsnitt
- [x] Fix kursradering (2026-02-28): delete_course.php raderar nu alla relaterade data (user_progress, resources, course_tags, certificates, course_enrollments, reminder_log, ai_course_jobs) innan kursen tas bort. Samma fix i delete_lesson.php. Borttagen duplicerad deleteCourse JS-funktion och gammal GET-baserad raderingshanterare.
- [x] Tvåfas AI-generering + höjd maxgräns (2026-02-28): Fas 1 genererar kursstruktur (titlar+quiz), fas 2 genererar innehåll per lektion individuellt. Garanterar korrekt antal lektioner. Max höjt från 20 till 50.
- [x] Dynamisk maxgräns för lektioner + textlängdsval (2026-02-28): Superadmin styr max via ai_settings, validering i UI+backend, kort/mellan/lång textlängd (~5-8/~12-18/~25-35 meningar)
- [x] AI Course Generation Upgrade (2026-02-28): Tvåstegsflöde med AI-frågor, tonalitet/färgtema/målgrupp-inställningar, automatisk bildgenerering (kurs+lektioner+diplom), rikare lektionsformatering (tip/info/example/warning/summary-rutor), cleanHtml stöd för lesson-* CSS-klasser och h3/h4
- [x] Säkerhetsfix fas 2 (2026-02-19): CSRF på edit-formulär, delete→POST, DB-port stängd
- [x] Säkerhetsfix fas 1 (2026-02-19): .htaccess, XSS, CSRF timing-safe, CLI-guards, display_errors, htmlspecialchars
- [x] ZIP-baserad kursexport med bilder (export.php)
- [x] ZIP-baserad kursimport med bildåtermappning (import.php)
- [x] Öka upload-gränser i docker-compose.yml (50M/55M)
- [x] Uppdatera importformulär att acceptera .zip-filer
- [x] Genomförd säkerhetsaudit (SECURITY.md, 2026-02-18) - 7 Critical, 12 High, 10 Medium, 8 Low
- [x] Ta bort Kursbilder-funktionen (PPTX/PDF) – inte responsiv, dålig tillgänglighet
- [x] Klickbara PUB-avtal i superadmins domänlista – modal med avtalsdetaljer (undertecknare, org, datum, IP, SHA-256)
- [x] Klickbara rader i pub_documents.php "Digitalt tecknade PUB-avtal" – modal med fullständiga avtalsdetaljer
- [x] Sökfält för att filtrera domäner i domains.php
- [x] Infoga bilder i lektionsinnehåll med storlek (S/M/L/100%) och placering (vänster/center/höger)
- [x] Domänväljare i användarvyn för superadmin + sortering på domän/e-post
- [x] E-postnotifikation vid rättighetsändringar (admin/redaktör)
- [x] Fixa domänfiltrering i admin/index.php (admin ser endast sin organisations statistik)
- [x] PUB-avtalsfunktion: Superadmin kan markera om domän/organisation har tecknat PUB-avtal
- [x] PUB-avtal visas i admin/redaktörs-header (badge visar status)
- [x] Varningsmeddelande i användarvyn för domäner utan PUB-avtal
- [x] Migration 009_pub_agreements.sql för domain_settings-tabell
- [x] Tillåt flera klick på inloggningslänkar under hela giltighetstiden (15 minuter)
- [x] Ta bort stöd för fill_blank frågetyp (lucktext) - endast single_choice och multiple_choice stöds nu
- [x] Lägg till varierande frågetyper i AI-kursgenerering (single_choice, multiple_choice)
- [x] Gör AI-kursgeneringsprompt redigerbar av superadmin via GUI (admin/ai_settings.php)
- [x] Skapa migration för course_generation_prompt (migrations/008_course_generation_prompt.sql)
- [x] Uppdatera process_ai_jobs.php för att stödja nya frågetyper
- [x] Lägg till informationssida (info.php) med knapp på inloggningssidan
- [x] Lägg till behörighetsinformation i användarhandboken (user_guide.php)
- [x] Lägg till informationsruta om behörigheter i användarvyn (index.php)
- [x] Gör användarhandboken tillgänglig för alla inloggade användare
- [x] Uppdatera version till 2.0 i footer
- [x] Fixa kursfiltrering i admin/courses.php (admin ser endast egen organisation)
- [x] Fixa redaktörsfiltrering i admin/courses.php (redaktör ser egna/tilldelade kurser)
- [x] Verifiera att copy_course.php visar alla kurser från alla organisationer
- [x] Skapa TODO.md för projektet
- [x] Lägg till testmail-funktion i admin/reminders.php
- [x] Skapa AJAX-endpoint för att skicka testmail (admin/ajax/send_test_reminder.php)
- [x] Verifiera PHP-syntax och endpoint-tillgänglighet
- [x] Fixa klickbara länkar i e-postmeddelanden (testmail + påminnelser)
- [x] Lägg till deadline-kolumn i courses-tabellen (migrations/003_course_deadline.sql)
- [x] Uppdatera kursredigeringssidan med deadline-fält
- [x] Uppdatera påminnelsemallen med deadline-variabler ({{deadline}}, {{days_remaining}}, {{deadline_info}})
- [x] Uppdatera cron-skriptet för att inkludera deadline-info i påminnelser
- [x] Uppdatera testmail-funktionen med deadline-variabler
- [x] Lägg till nya statistik-nyckeltal (fullt genomförda kurser, genomsnitt per användare)
- [x] Flytta alla nyckeltal från Statistik till Dashboard/Översikt
- [x] Uppdatera användarhandboken med nya funktioner (deadline, testmail, dashboard)
- [x] Designa om användarhandboken med snyggare layout, ikoner och visuella element

## API-åtkomst Säters kommun (2026-08-24)

Felsökning av att Säter inte får åtkomst till API:et med `sater.se`.

- [x] Verifiera att API-nyckel finns för `sater.se` (aktiv, skapad 2026-08-21)
- [x] Verifiera att endpointen nås utifrån (`/api/sync_users.php` svarar 401/405 korrekt)
- [x] Verifiera att Authorization-headern når PHP genom nginx + Apache (bekräftat: skiljer på "saknad" och "ogiltig" nyckel)
- [x] Konstatera att `last_used_at` är NULL och `sync_log` saknar sater-poster → ingen lyckad autentisering någonsin
- [x] Granska webbserverloggen sedan 2026-08-17 → inget anrop mot `/api/sync_users.php` från Säter har nått fram
- [x] Kontrollera `domain_settings.sync_enabled` för `sater.se` → slogs på 2026-08-24 10:55 (var AV 21–24 aug)
- [x] Beslut taget: endast primärdomänen får API-nyckel, och nyckeln gäller även underdomäner
- [x] `domainCoversEmailDomain()` i `include/api_helpers.php` — exakt match eller suffix föregånget av punkt
- [x] `validateSyncUsers()` använder den nya matchningen
- [x] `api/course_status.php` använder den nya matchningen
- [x] `performUserSync()` fick `$includeSubdomains` — avaktiveringsomfånget följer nu nyckelns omfång
      (RIGHT()/CHAR_LENGTH() i stället för LIKE, eftersom `_` är jokertecken i LIKE)
- [x] `api/sync_users.php` skickar `true` för underdomäner; admin-synkverktyget behåller exakt omfång per domän
- [x] `admin/api_keys.php`: underdomäner kan inte längre få egen nyckel eller egen synk-toggle, och visar
      i stället vilken primärdomän som täcker dem
- [x] Dokumentation uppdaterad (on-page i api_keys.php, USER_GUIDE.md, SYSTEM_DOCUMENTATION.md)
- [x] Testat end-to-end mot skarp endpoint med tillfällig testdomän — alla spår städade efteråt
- [ ] Be Säter testa på nytt med sin befintliga nyckel (gäller nu även edu.sater.se)
- [ ] Om Säter fortfarande får 401: nyckeln visas bara vid skapandet — regenerera och överlämna på nytt
- [ ] Överväg: `ensureAiQuotaRow()` skapar separat AI-kvot per e-postdomän, så edu.sater.se får en egen
      50k-kvot skild från sater.se. Inkonsekvent med att organisationen nu behandlas som en enhet.

## Rollen "Läsbehörig" + org-taggfilter (2026-08-24)

- [x] Kartlägg befintliga roller — behörighet bärs av is_admin/is_editor, inte av users.role
- [x] migrations/045_viewer_role.sql: kolumnen `is_viewer` + index (applicerad)
- [x] auth_check.php släpper in läsbehörig i adminytan
- [x] statistics.php: läsbehörig ser hela kurslistan i sitt DOMÄNSCOPE (admin ser alla kurser i hela
      systemet — den listan är inte domänavgränsad, så läsbehörig fick en egen, snävare gren)
- [x] course_stats.php: samma, plus domänprövning av kurs-id i URL:en för läsbehörig
- [x] certificates.php: läsbehörig får förhandsgranska, skrivande POST stoppas serverside
- [x] users.php: läsbehörig ser listan, alla skrivande POST stoppas serverside, knappar/modal dolda
- [x] export_users.php + export_statistics.php öppnade för läsbehörig
- [x] users.php: ny kolumn + toggle för att sätta läsbehörig (annars går rollen inte att tilldela)
- [x] E-postnotifiering vid rolländring fick svenskt namn för 'viewer'
- [x] Menyn: läsbehörig ser Översikt, Kursstatistik, Diplom, Användare
- [x] BUGGFIX: redaktörer såg "Diplom" i menyn men kastades ut av certificates.php — länken flyttad
- [x] Org-taggfilter (`org_tags[]`) på statistics.php, course_stats.php och users.php,
      för BÅDE läsbehörig och domänadmin. Valfritt; utan val visas allt som förut.
      Erbjuder bara den inloggades egna taggar, och valet skärs mot dem.
- [x] Filtret följer med till CSV-exporterna så filen matchar den lista man tittade på
- [x] Dokumentation: USER_GUIDE.md (roller + filteravsnitt), SYSTEM_DOCUMENTATION.md (schema + helpers)
- [x] Testat: rendering som läsbehörig, förfalskade POST-anrop stoppade, regressionstest som admin,
      taggfiltret snävar in och skalar bort främmande taggar. Testdata städad.

### Kvarstår / noterat
- [ ] Org-taggar lagras platt — "Kommun/Förvaltning/Avdelning" blir tre fristående taggar.
      Ett hierarkiskt filter ("allt under Förvaltningen") går inte att uttrycka förrän
      datamodellen bär vägen. Överväg en `path`-kolumn i user_org_tags.
- [x] export_users.php filtrerar på `$currentUserDomain` medan users.php använder hela
      org-scopet. En admin på primärdomänen med flera domäner exporterar därför färre rader
      än listan visar. FIXAT 2026-08-25: exporten använder nu
      getEffectiveOrgScopeDomains() + buildEmailDomainInClause(), samma som listan.
      ITSAM-admin: 31 rader före → 231 efter, exakt lika många som listan visar.
      Superadmin med okänd domän i ?domain= gav förr tom fil, faller nu tillbaka till alla.
- [x] statistics.php listar ALLA kurser i hela systemet för admin, inte bara den egna
      organisationens. FIXAT 2026-08-25: ny helper buildOrgCourseScopeClause() i
      functions.php avgränsar kurslistan till egna kurser + globala + hitdelade +
      kurser de egna användarna faktiskt läst. Admin och läsbehörig delar nu samma
      gren. ITSAM-admin: 28 kurser före → 6 efter. Fjärde armen (faktiskt läst)
      behövs för sub-domänadmins, som annars tappat allt utom sin enda egna kurs.
- [x] statistics.php: åtkomstkontrollen för ?course_id= hoppades över för admin, så
      ett kurs-id i URL:en nådde vilken kurs som helst förbi kurslistan. Gäller nu
      även admin, mot samma kursscope. (Upptäckt 2026-08-25.)
- [x] statistics.php: users_started och completed_count räknade ALLA organisationers
      läsning, inte bara den egna — users-joinen filtrerade inte progress. Kurs 58 ur
      Åtvidabergs vy: 183 användare före, 75 efter. (Upptäckt 2026-08-25.)

## Bildprompt och lektionsbildernas sökväg (2026-08-28, forts.)

- [x] Ny gemensam stilanvisning: aiImageStyleDirective() i include/ai_image_helper.php.
      Prompten skrevs på FYRA ställen (kursomslag + lektionsbild i admin, samma två i
      bakgrundsjobbet) och drev isär. Nu ett ställe.
- [x] Gamla prompten bad om "clean, professional, minimalist" och "abstract or
      conceptual" — alltså en beställning på just det intetsägande som gjorde
      bilderna trista. Nya ber om konkret motiv, varm palett (cream/terrakotta/
      ockra/salvia/dammblå), illustrerat anslag, och räknar upp vad som ska undvikas
      (stockfoto, 3D, neon, kretskort, robotar). Negativa exempel biter bättre än
      fler positiva adjektiv.
- [x] Verifierat visuellt på två motiv, inklusive ett torrt (Socialtjänstlagen) där
      abstrakta gradienter annars är modellens standardsvar. Provbilder kvar för
      granskning: upload/ai_6a9199cd3fe6b.png, upload/ai_course_6a919a168635d.png
- [x] 🔴 SEPARAT BUGG hittad vid testet: lektionsbilder gick aldrig att spara.
      include/ai_lesson_helper.php använde `__DIR__ . '/../upload/'`, vilket från
      include/ pekar på PROJEKTROTEN och inte public/upload. Rätt före
      webbrotsflytten 2026-08-17, fel efter. Katalogen ägdes av root → www-data fick
      "Kunde inte spara bildfilen" trots att bilden hämtats färdig och betalats för.
      Samma felaktiga djup i functions.php:634, som dessutom SKAPADE katalogen.
      Båda pekar nu på ROOT_PATH . '/public/upload/'. Den tomma felkatalogen borttagen.
- [x] Genomgång av alla elva ställen som skriver till upload/: övriga nio ligger i
      public/ och hade rätt djup hela tiden.
- [x] Verifierat efter fixen: lektionsbild genom nginx 51 s, http=200, fil sparad.

## Bildgenerering: "Nätverksfel" efter modellbyte till gpt-image-2 (2026-08-28)

- [x] Diagnos: modellen FUNGERAR. Bilderna genererades och sparades — filerna
      ai_course_6a9192db2fe2b.png (13:53:31) och ai_course_6a9193195117c.png
      (13:54:33) finns, ai_usage_log säger status=ok, och courses.image_url för
      kurs 25 pekade redan på den senare. Bara webbläsaren fick aldrig veta.
- [x] Orsak: uppmätt gpt-image-2 = ~50 s, gpt-image-1-mini = ~15 s. Stimmas
      server-block i nginx saknade proxy_read_timeout → default 60 s. Anropet låg
      precis på gränsen, och när det tippade över stängde nginx medan PHP körde
      klart. Front-endens .catch() visar då 'Nätverksfel vid generering av bild.'
- [x] Åtgärd: proxy_read_timeout/proxy_send_timeout 300s tillagt i det BEFINTLIGA
      stimma-blocket i vibecoder-sambruk-u917.vm.elestio.app.conf. nginx -t ok,
      reload utan krasch, sajten svarar 200.
- [x] Verifierat skarpt genom nginx efter ändringen: POST till
      generate_course_image.php tog 49,3 s och gav http=200 med giltig JSON.
      Testbilden borttagen och kursens image_url återställd efteråt.
- [x] Felmeddelandet i edit_course.php och edit_lesson.php säger nu att bilden
      ofta blir klar ändå och att man ska ladda om innan man försöker igen —
      annars genereras en bild i onödan, och den kostar.

### Kvarstår / noterat
- [ ] Bildgenereringen hålls i ett enda HTTP-anrop. 300 s räcker med god marginal
      för gpt-image-2, men rätt konstruktion är samma bakgrundsjobb som
      kursgenereringen använder (ai_course_jobs). Blir modellerna långsammare
      eller läggs fler bilder i samma anrop är det den vägen att gå.
- [ ] Prompten för kursomslag är generisk ("Clean, professional, modern style …
      Abstract or conceptual visualization"). Det är den andra spaken om bilderna
      inte blir bra — modellbytet löser inte en tunn prompt. Inte ändrad, eftersom
      det är ett smakval.

## Tre fynd från testet av Läsbehörig (2026-08-28)

- [x] Taggfiltret erbjöd bara den inloggades EGNA taggar. Fel i praktiken: den som
      följer upp hela organisationen bär sällan varje avdelnings tagg. getOrgTagFilter()
      (f.d. getOwnOrgTagFilter) listar nu alla taggar inom domänscopet. Anders gick
      från 3 valbara till 59, superadmin ser Sambruks 10. Avgränsningen ligger kvar
      på domänen — sub-domän ser bara sin egen, ingen ser annan org.
- [x] Läsbehörig kunde inte exportera statistik. export_statistics.php prövade rollen
      mot ägarskap/redaktörskap precis som en redaktör (`if (!$isAdmin)`), och en
      läsande roll äger inga kurser → alltid nekad. Samma bugg som statistics.php hade.
      Prövas nu mot buildOrgCourseScopeClause(), och datagrenen är den domänavgränsade
      (redaktörsgrenen listar ALLA som rört kursen oavsett domän — hade läckt andra
      organisationers användare).
- [x] Felmeddelandet vid Excel-export: filen var en HTML-tabell med filändelsen .xls,
      så Excel varnade för att format och filändelse inte stämmer överens. Ny
      include/xlsx.php skriver ett äkta xlsx-paket via ZipArchive. Verifierat att
      openpyxl öppnar filen utan varningar.
- [x] Exporten läser nu även org_tags[] — länken från statistics.php skickade filtret
      men filen ignorerade det, så CSV:n innehöll fler rader än listan. Filtret skrivs
      dessutom ut som en rad överst i filen.

### Kvarstår / noterat
- [ ] include/xlsx.php är medvetet minimal: ett blad, inline-strängar, sju format.
      Behövs formler, flera blad eller diagram är det dags för ett riktigt bibliotek
      i stället för att bygga vidare i den.
- [ ] export_users.php är fortfarande CSV (semikolon + BOM). Öppnas utan varning i
      Excel, så den är inte akut — men vill man ha samma filtyp överallt finns
      xlsxWrite() nu att luta sig mot.

## Läsbehörighet i batch via synkverktyget (2026-08-26)

- [x] Fråga: går det att välja Roll = Läsbehörig i synkverktyget? Nej. Rullgardinen
      har Användare/Redaktör/Admin, normalizeSyncRole() känner bara student/teacher/
      admin, och performUserSync() skriver role/is_admin/is_editor — is_viewer rörs
      aldrig. Samma sak i JSON-API:et.
- [x] Slutsats: läsbehörig är INGEN roll. users.role är enum('student','teacher',
      'admin','super_admin') och behörigheten bärs av den separata kolumnen
      users.is_viewer, som i användarlistan är en egen på/av-knapp. Alla åtta
      läsbehöriga har roll 'student' plus flaggan.
- [x] Därför INTE gjord till ett fjärde rollvärde: alla åtta är synkade konton, så
      en synk som ägde is_viewer hade tagit bort behörigheten från var och en av dem
      så fort Säters lista kördes utan den kolumnen. Samma fälla som org-taggarnas
      tysta rensning.
- [x] Byggt i stället: eget kort "Läsbehörighet i batch" i sync_tool.php +
      ajax/set_viewer_batch.php. Filformat email;läsbehörig (ja/nej, kolumn
      utelämnad = ja). Enda skrivningen är UPDATE users SET is_viewer.
- [x] parseViewerFlagValue() i functions.php. Tomt värde ger fel, inte gissning.
- [x] Grindar: admin på primärdomän eller superadmin, varje adress skuren mot orgens
      domäner, CSRF, hela listan valideras före första skrivningen.
- [x] Dokumenterat i admin/user_guide.php och docs/USER_GUIDE.md.

- [x] BESLUT 2026-08-26: JSON-API:et ska INTE kunna sätta läsbehörighet.
      Bedömt som ointressant — behörigheten delas ut av Stimma-administratören,
      inte av kundens katalogsystem. API-synken lämnar därmed is_viewer orörd,
      vilket också betyder att den aldrig kan råka nollställas därifrån.
      Dokumenterat på båda ställena där API-fälten listas.

### Kvarstår / noterat
- [ ] Testanteckning: session.use_strict_mode = 1 gör att PHP vägrar sessions-id
      servern inte själv utfärdat, och sessionsfiler måste ägas av www-data. En
      handgjord sessionsfil för test måste alltså skapas med `docker exec -u www-data`.

## Läsbehörig: menyval och behörighetsgrindar (2026-08-25)

- [x] Rapporterat: anders.eriksson@sater.se (is_viewer=1) fick inget menyval till
      adminytan. Orsak: include/sidebar.php byggde $showAdminLink av is_admin ||
      is_editor, och include/header.php slog bara upp de två flaggorna.
      admin/include/auth_check.php släppte in rollen hela tiden — sidorna fanns,
      men ingen väg dit. Åtgärdat i båda filerna, rollmärket "Läsbehörig" tillagt.
- [x] admin/index.php visade AI-widgetens "Se detaljer" för alla, men ai_usage.php
      kräver admin → död länk för läsbehörig och redaktör. Gatead.
- [x] admin/statistics.php var inte länkad från någonstans i hela appen — bara
      nåbar genom att skriva in adressen, trots att sidan underhålls och har en
      egen gren för läsbehörig. Tillagd i adminmenyn som "Statistik per användare"
      för admin/redaktör/läsbehörig. Visar framsteg per användare, vilket
      course_stats.php ("Kursstatistik") inte gör — de överlappar alltså inte.
- [x] 🔴 SÄKERHET: edit_course.php släppte in läsbehörig. userCanModifyCourse()
      ligger inne i `if (isset($_GET['id']))` och skyddar bara redigering av en
      BEFINTLIG kurs — utan ?id= renderades "Skapa ny kurs" med fungerande
      POST-formulär och INSERT-gren utan någon behörighetskontroll. En läsande
      roll kunde alltså skapa kurser. Grind tillagd överst i filen.
- [x] Övriga skrivande sidor kontrollerade: sync_tool.php har egen admin-grind,
      edit_lesson.php har ett skyddsnät på POST (kräver författare eller
      kursredaktör). Båda håller. courses.php visar bara listan för läsbehörig.

### Kvarstår / noterat
- [ ] Rotorsaken kvarstår som mönster: is_viewer lades till i den DELADE
      auth_check.php utan att varje adminsida granskades för vad det öppnade.
      Nästa roll som läggs till där riskerar samma sak. Överväg att dela upp
      auth_check i en läsande och en skrivande grind i stället för att varje
      skrivande sida ska komma ihåg att neka själv.
- [ ] sync_tool.php och edit_lesson.php inkluderar header.php FÖRE sin
      behörighetskontroll, så en obehörig får ~6 kB sidhuvud renderat före
      omdirigeringen. Fungerar, men kontrollen borde ligga före utskrift.

## Inloggningstid — text mot verklighet (2026-08-25)

- [x] Kontrollerat vad som faktiskt gäller: REMEMBER_TOKEN_HOURS=168 (7 dygn), men
      validateRememberToken() anropar createRememberToken() vid varje automatisk
      inloggning → glidande fönster. Produktionsdata bekräftar: user 2 skapades
      2025-12-02 och fick ny token 2026-08-25, 265 dagar senare.
- [x] Utan "kom ihåg mig" gäller INTE 24 timmar. renewSession() anropas aldrig
      (död kod), så SESSION_LIFETIME_HOURS=24 styr ingenting. Sessionen dör när
      PHP:s gc rensar filen i /tmp: gc_maxlifetime=1440 s. Äldsta levande
      www-data-session vid kontrollen var 76 min; allt äldre var borta.
- [x] Texten rättad på tre ställen: public/index.php (kryssrutan),
      admin/user_guide.php och docs/USER_GUIDE.md — de påstod tre olika saker
      (7 dagar / 24 timmar / 30 dagar respektive "tills du stänger webbläsaren").

- [x] Beslut 2026-08-25: kom-ihåg-mig höjs till 30 dygn, glidande utan tak. Utan
      kryss gäller 8 timmar (en arbetsdag). REMEMBER_TOKEN_HOURS=720,
      SESSION_LIFETIME_HOURS=8.
- [x] `session.gc_maxlifetime` sätts nu i config.php till SESSION_LIFETIME_HOURS.
      PHP:s standard 1440 s var kortare än kakan lovade — det var den verkliga
      orsaken till att man åkte ut efter en halvtimme.
- [x] Falsy-buggen borta: SESSION_LIFETIME (dygn) är helt ersatt av
      SESSION_LIFETIME_HOURS, som läses med `=== false` i stället för `?:`.

### Kvarstår / noterat
- [ ] renewSession() i functions.php är fortfarande död kod. Den ser ut som en
      sessionsutgångskontroll men anropas inte från någonstans. Ta bort den eller
      koppla in den — nu när gc_maxlifetime styr utgången fyller den ingen funktion.
- [ ] De 333 befintliga remember-tokens har kvar sina 7-dagarsutgångar. De blir
      30 dagar automatiskt vid nästa besök. Vill man ge alla 30 dagar direkt:
      `UPDATE remember_tokens SET expires_at = DATE_ADD(NOW(), INTERVAL 30 DAY)
      WHERE expires_at > NOW();` — inte gjort, ändrar inloggningsläget för alla.
- [ ] Glidande fönster utan tak betyder att en aktiv användare aldrig loggas ut.
      Medvetet valt. Vill man ha en bortre gräns krävs ett tak på hur gammal den
      ursprungliga inloggningen får vara, inte bara på token.

## Raderingsflagga i synk-API:et (2026-08-24)

- [x] Beslut: per-användarflagga `"delete": true` i users-listan (inte "radera saknade" —
      ett trasigt AD-utdrag hade då blivit en massradering)
- [x] Beslut: diplom raderas med kontot (CASCADE), ingen blockering
- [x] migrations/046_sync_delete_flag.sql: `sync_log.users_deleted` (applicerad)
- [x] `isUserSyncDeleteRequest()` i api_helpers.php — en enda tolkning av flaggan, delad av
      validering och synk. Accepterar true/1/"true"/"1"
- [x] `deleteUserCompletely()` i functions.php — komplett radering, delad av API och adminpanel
- [x] BUGGFIX: adminpanelens radering missade `quiz_answers` — personuppgifter blev kvar efter
      "radering". Rättat genom att båda vägarna nu använder samma funktion
- [x] `pub_agreement_artifacts` raderas AVSIKTLIGT inte (signerat avtal, egen rättslig grund)
- [x] validateSyncUsers: raderingsposter kräver bara e-post, men domänkontrollen gäller fullt ut
- [x] Superadmins kan inte raderas via API — räknas och rapporteras som `deletes_refused`
- [x] Raderade adresser läggs inte i `$processedEmails`, så en payload med bara raderingar
      inaktiverar inte resten av organisationen
- [x] `sync_users_direct.php` (adminverktyget) strippar flaggan — den är en API-funktion
- [x] Dokumentation: api_keys.php on-page, USER_GUIDE.md, SYSTEM_DOCUMENTATION.md
- [x] Testat skarpt mot endpointen: radering med spårrensning, idempotens, sträng-"true",
      delete:false, främmande domän, superadmin-skydd, ingen massinaktivering. Testdata städad.

### Noterat
- [ ] `certificates` har ON DELETE CASCADE. Om utbildningsbevis behöver överleva en radering
      krävs en avidentifierad kopia (kurs + datum utan person) — inte beslutat.

## Terminologi: "student" → "Användare" (2026-08-24)

- [x] Genomsökning av hela kodbasen (exkl. tinymce-bibliotek)
- [x] API:et tar nu emot `användare` / `redaktör` / `admin` som primära rollvärden.
      `student` och `teacher` accepteras fortfarande — Säter m.fl. har redan integrerat
      mot de gamla värdena och ska inte få sin synk sönder av ett terminologibyte.
- [x] `normalizeSyncRole()` gör översättningen på ETT ställe, vid systemgränsen
- [x] Felmeddelandet vid ogiltig roll listar de nya termerna
- [x] BUGGFIX: `isUserSyncDeleteRequest()` låg i api_helpers.php men anropades från
      `performUserSync()` i functions.php. Adminpanelens synkverktyg laddar inte
      api_helpers.php → fatalt fel vid varje synk därifrån. Båda hjälparna flyttade
      till functions.php, där performUserSync bor.
- [x] api_keys.php (API-dokumentationen i UI:t): rollvärden + delete-flaggan
- [x] admin/user_guide.php: exempel-JSON, rolltabell, delete-raden, CSS-klassnamn
- [x] admin/sync_tool.php: CSV-import, rollmeny, badge-klass, normalizeRole
- [x] admin/domains.php: internt `students` → `regular_users` (kolumnrubriken hette
      redan "Användare")
- [x] USER_GUIDE.md, SYSTEM_DOCUMENTATION.md, PUB_BILAGA_1_INSTRUKTION.md
- [x] include/learning_paths.php: "studentvy" → "användarvy" i kommentarer
- [x] Testat: nya och gamla rollvärden ger rätt lagrad roll, ogiltig roll ger nytt
      felmeddelande, synk via adminverktygets include-set fungerar. Testdata städad.

### Medvetet ORÖRT
- `users.role` är fortfarande ENUM('student','teacher','admin','super_admin').
  Enum-värdet är dekorativt (behörighet bärs av is_admin/is_editor/is_viewer) och ett
  byte hade krävt en migration genom varje query som nämner rollen, utan nytta för
  någon användare eller API-anropare. Översättningen sker vid systemgränsen i stället.
- USER_GUIDE.md rad 249: "Student" är en XP-nivåtitel (Nybörjare → Lärling → Student →
  Utforskare → Expert → Mästare), inte en roll. Ska inte heta "Användare".
- migrations/008: AI-promptens "studenten fyller i" syftar på den som läser kursen.
  Prompten ligger i databasen; migrationsfilen bara seedar den. Inte ändrad.

## 2026-08-24 — org-taggar kom aldrig fram, och ingen sa till

**Rapport:** sater.se skapade användare med org-taggar via API:et, men inga taggar
syntes i adminvyn.

**Utredning:** backend var korrekt hela tiden. Säters två första anrop (13:22 och
13:46) innehöll inget `organization`-fält; deras senare anrop (14:01) gjorde det, och
då skrevs taggarna direkt. Verifierat separat med en testanvändare som därefter togs
bort. Det verkliga felet är att inget i systemet berättar att fältet uteblivit.

### Sluta ignorera tyst
- [x] `collectSyncUserWarnings()` i functions.php — okända fältnamn rapporteras per
      post, och en payload där INGEN post bär organisationsfältet får en egen varning.
      Okända fält avvisas inte: en payload med extrafält från källsystemet ska
      fortsätta fungera. De redovisas som `warnings` i svaret.
- [x] `organisation` (svensk stavning) accepteras som alias för `organization`.
      Vi stavar det själva olika — CSV-mallen i synkverktyget har rubriken
      `organisation` medan API-dokumentationen säger `organization`.
- [x] Sammanfattningen fick `org_tags_satta` och `org_tags_rensade`. Utan dem gick det
      inte att se i svaret om taggarna kom fram.
- [x] Både API:et och adminpanelens synkverktyg returnerar varningarna, från samma
      funktion, så att båda vägarna säger samma sak om samma payload.
- [x] Synkverktygets logg visar varningarna och skriver ut en egen rad när taggar
      rensats — en rensning är nästan alltid en kolumn som saknades i filen.

### Stoppa den tysta taggrensningen
- [x] 🔴 `performUserSync()` raderade ALLTID en användares taggar innan den skrev nya,
      även när `organization` saknades i payloaden. En AD-synk utan den kolumnen hade
      alltså tyst nollställt taggar som satts för hand.
- [x] `readSyncOrganization()` skiljer nu på **fältet saknas** (rör inte taggarna) och
      **fältet är tomt** (ta bort taggarna). Skillnaden är hela poängen.
- [x] En lista accepteras som alternativ till den snedstrecksseparerade strängen.
      AD-flervärdesattribut serialiseras ofta så, och `trim()` på en array är ett
      FATALT fel i PHP 8 — hela synken hade havererat.

### Org-taggar i adminvyn
- [x] Fält för org-taggar i "Lägg till ny användare". Formuläret tog tidigare bara
      e-post, så taggar kunde över huvud taget inte sättas därifrån.
- [x] Ny action `set_org_tags` + modal för att ändra taggar på befintlig användare.
      Tidigare krävdes en omkörning av hela organisationens synk för att rätta EN
      persons avdelning.
- [x] Grindad på `$canManageUsers` (läsbehörig blockeras före action-hanteraren),
      CSRF-validerad, och domänbegränsad till `$adminScopeDomains` — samma gräns som
      rolländringarna. Redigeringsknappen visas bara för användare inom scopet.
- [x] `setUserOrgTags()` delas av adminvyn och synken, så "Kommun/Förvaltning/Avdelning"
      betyder samma sak oavsett väg. Dubbletter och blanksteg städas.
- [x] Funktionen använder RAKA prepared statements, inte `execute()`/`queryOne()` —
      de hjälparna sväljer PDOException och returnerar null. Anropad inifrån synkens
      transaktion hade ett svalt fel betytt att taggarna tyst uteblev i stället för
      att synken rullades tillbaka.

### Enhetlig stavning
- [x] API-dokumentationen: `organization` accepterar sträng eller lista, alias
      `organisation`, och den bärande semantiken (utelämnat fält = orörda taggar).
- [x] Nytt avsnitt "Organisationstaggar" och ett komplett svarsexempel med `warnings`
      och de nya räknarna, plus rådet att kontrollera `org_tags_satta`.
- [x] CSV-mallen och synkverktyget påpekar att kolumnerna läses på POSITION, inte på
      rubriknamn, och att JSON-fältet heter `organization`.

### Verifierat
- [x] 9 kontroller på semantiken: skapa med taggar, synk utan fältet (rör inte),
      svensk stavning, lista i stället för sträng, tomt fält rensar, rensning av redan
      tomt räknas inte, adminvägen, samspelet admin↔synk.
- [x] Skarpt HTTP-test mot `/api/sync_users.php` med en tillfällig nyckel på en
      slaskdomän: korrekt payload, felstavat fält (gav båda varningarna) och svensk
      stavning. **Nyckeln, domänen, användaren och loggraderna raderade efteråt** —
      verifierat att inget ligger kvar.
- [x] users.php renderad som Säter-admin: 48 redigeringsknappar, modal och nytt
      formulärfält på plats, och båda Säter-användarnas taggar syns i listan.

### Rättat samma dag: felaktigt påstående om hierarkin
- [x] Jag skrev i API-dokumentationen att "ett filter på Förvaltningen inte träffar
      avdelningarna under den". **Det stämmer inte.** Varje användare bär ALLA nivåer
      i sin egen väg, så ett filter på en högre nivå träffar dem längre ned.
      Verifierat: filter på "Säters kommun" gav båda testanvändarna, filter på
      "Skolförvaltningen" bara den ena.
- [x] Det som FAKTISKT inte går: skilja två grenar som delar namn på understa nivån.
      `Skolförvaltningen/IT` och `Vårdförvaltningen/IT` ger båda taggen `IT`, och ett
      filter på `IT` träffar båda. `user_org_tags` har bara `(user_id, tag)` — ingen
      förälder, ingen ordning.
- [x] Rättat i api_keys.php och i kodkommentarerna för `getOwnOrgTagFilter()` och
      `splitOrgTags()`.

### Kvarstår
- [ ] Redigeringsmodalen visar taggarna i snedstrecksform men i alfabetisk ordning,
      inte den ursprungliga vägen — ordningen lagras inte. Kräver en kolumn i
      `user_org_tags` för att lösas ordentligt.
- **Äkta hierarki: NEJ, beslutat 2026-08-24.** Att skilja grenar med samma lövnamn,
  visa träd och göra "allt under X" till en relation i stället för ett sammanträffande
  kräver att vägen bärs i datamodellen. Thomas valde bort det — komplexiteten i
  applikationen ska inte öka nu. Platt modell gäller; begränsningarna är dokumenterade
  i api_keys.php och i kodkommentarerna. Ta inte upp det igen utan nytt verksamhetsbehov.
- [ ] `ensureAiQuotaRow()` skapar fortfarande separat AI-kvot per e-postdomän
      (kvarstående punkt sedan domänomfånget).

### Bilder i lektionstexten i kurspaket (2026-10-29, Thomas)
Behov: kursen som kopieras från Junglemap har skärmbilder som ska in i lektionstexten, medan
lektionsbilden (image_file) är kvar. Tidigare stoppade importen allt <img>.
- [x] include/kurspaket.php: kpLopbilder() godkänner <img src="images/…" alt="…" class="…"> i
      lektioners content (bara där). Kräver ZIP, fil i images/, alt-text, klass ur KP_IMG_KLASSER
      (= editorns image_class_list), bara src/alt/class/width/height
- [x] Inläsningen skriver om src till ../upload/kp_… (samma form som redigerarens uppladdning);
      varningen om oanvända bilder räknar med bilder i texten
- [x] docs/KURSFORMAT.md: nytt avsnitt 5.6 (inventera underlagets illustrationer, innehåll vs
      dekor, ta oförändrat, placera där underlaget har dem, alt-text, personuppgifter, rapportera
      det som inte kom med), plus 1, 5.1, 7, 11, 12 och bilagan
- [x] kursinstruktion.php Del A: underlag med skärmbilder, rad i promptmallen (alltid ZIP), granskningspunkt
- [x] C2-vyn: bildklasserna img-sm/md/lg/full/left/right/center saknades i stimma-lesson-c2.css (v=20261029a)
- [x] tests/test_kurspaket_bilder.php (16 ok), hela sviten grön
- [ ] Prova med den riktiga Junglemap-kursen

### Tydligare väg tillbaka till Mina kurser (2026-10-30, Thomas)
- [x] course.php: knappen "Mina kurser" i sidhuvudet (inloggad), "Tillbaka till Mina kurser" som huvudknapp i "Kursen är klar", och längst ner i stället för "Till Stimma"
- [x] course_complete.php: "Tillbaka till Mina kurser" först och primär, "Till kursens innehåll" sekundär

## PUB-avtal v7 (2026-11-13)
Mall: pub_docs/inkommande/PUB-avtal_Stimma_v7.pdf (26 s., SHA-256 8332e149…). Partstabellen (s. 3) har nu bara
Organisationsnr, Adress, Postadress, Kontaktperson för administration av PUB-avtalet, Mobiltelefonnr, E-post.
**Thomas (rättat 2026-11-13): kontaktpersonen = den som tecknar avtalet** (namn, mobil, e-post). Ingen separat kontaktperson.
- [x] Partstabellens placering per mall: pubPartyLayout() i include/functions.php väljer på mallens SHA-256 (v4 20c4675d… → v4, v7 8332e149… och okända → v7). Långa organisationsnamn i v7 bryts tätt (bara 4,8 mm fritt)
- [x] v7: undertecknarens namn, SMS-verifierade mobil och e-post skrivs i kontaktpersonsraderna; contact_* sparas = undertecknaren
- [x] Formuläret följer den aktiva mallen: v7 = ingen separat kontaktperson, texten "Du skrivs in i avtalets partstabell som kontaktperson för administration av PUB-avtalet …"; v4 som förut (egen kontaktperson, ombud)
- [x] Tester: test_pub_nedladdning 84/84, test_pub_omteckning 20/20. Provstämplad v7 granskad visuellt. Inga tecknade avtal i prod har partsuppgifter → gamla avtal påverkas inte
- [ ] Thomas laddar upp v7 i Admin → PUB-dokument, förhandsgranskar ifyllt och kontrasignerar
- [ ] När v7 kontrasigneras ombeds de 10 organisationerna med v3/v4-avtal att teckna om (pubNeedsResign: annan fil-hash)
Säkerhetskopior: backups/*-fore-v7-20261113.bak

## SMS Teknik – SMS-utskick (påbörjat 2026-11-30)
- [x] Utrett portalens nycklar: "Mina publika nycklar" (ladda upp) = vi signerar JWT till deras API; "Serverns publika nycklar" (generera) = verifiera DERAS anrop till oss (t.ex. leveransrapporter)
- [x] EC P-256-nyckelpar skapat i .secrets/ (privat 600, mappen gitignorerad)
- [x] Publik nyckel uppladdad som JWK, KID STIMMA2, sub 616739c0eca811f19e32fe31cc6889af. JWT-test 200 OK mot users/jwk/v1/id_<sub> (2026-11-30)
- [x] PEM avvisades av portalen ("MalformedFraming", troligen tappade radbrytningar) → nyckeln även som en rad: docs/smsteknik_public.jwk.json och docs/smsteknik_public.openssh.txt
- [x] JWT-formatet verifierat mot k8api.smsteknik.se: ES256, kid i header, sub/iat/exp läses (fel var bara "Missing key <kid>")
- [x] API utläst ur portalens JS (ingen publik dokumentation): POST https://k8api.smsteknik.se/messages/api/send/v3/id_new_uuid1?user_uuid=<sub>, Bearer-JWT. Kropp: docs/smsteknik_send_exempel.json (customer_id 10722, organization_id "10722;0", avsändare via message_settings.sms_originator_source=text + sms_originator_text)
- [x] Test-SMS skickat till Thomas 2026-11-30, avsändare "Sambruk" → {"message_status":"sent","success":true}
- [x] Test-SMS mottaget av Thomas, avsändare "Sambruk" (2026-11-30)
- [ ] Gratis nummerkontroll: POST messages/validate_address/v1?default_countrycode=46 med ["07…"] → +46…
- [x] include/sms.php: smsteknikJwt() + sendSmsTeknikSms() + sendSms() (väljare SMS_PROVIDER). ClickSend kvar som reserv
- [x] .secrets/ ägs av www-data (700/600) så Apache kan läsa nyckeln; docroot = public/, så den nås inte via webben
- [x] Testat som www-data: SMS skickat (lyckat) + fel KID ger begripligt fel och loggas
- [x] PUB-verifieringen växlad till SMS Teknik: sendVerificationSms() → sendSms(); .env SMS_PROVIDER=smsteknik, SMSTEKNIK_SENDER=Sambruk (avsändare var tidigare "SambrukPUB")
- [ ] Thomas: prova hela PUB-flödet (steg 2, Skicka kod → verifiera) i prod
- [ ] Säga upp ClickSend + ta bort CLICKSEND_* ur .env när SMS Teknik gått stabilt ett tag
- [ ] Be support@smsteknik.se bekräfta att messages/api/send/v3 är stödt för integrationer (utläst ur portalens JS)
- [ ] PUB-bilaga 2 (underbiträden): lägg till SMS Teknik (mobilnummer = personuppgift), ta bort ClickSend när den sägs upp
- [x] Commit ed6d070 (2026-12-08): include/sms.php, .env.example, docs/smsteknik_*, tests/smsteknik_jwt.php
- [x] Beslut: SMS = koder vid signering av PUB-avtalen (Thomas 2026-11-30)
- [x] Nuvarande flöde utrett: SMS-verifiering fanns redan via ClickSend (include/sms.php, public/pub_agreement_ajax.php)

## Publika kurser – banner, information och gallring (påbörjat 2026-12-08)
Beslut (Thomas 2026-12-08): rätta bannern, informationstext + kvittens vid publik registrering,
publik publicering kräver PUB-avtal, publika deltagare gallras efter 6 månader utan aktivitet.
Ingen samtyckesetikett: kursägaren är personuppgiftsansvarig, Sambruk biträde.
- [x] Orsak utredd: 6 gmail-konton med access_mode='domain' + publik kursåtkomst ser bannern (5 gul, 1 admin röd)
- [x] header.php: ingen PUB-banner om domänen varken är vitlistad eller har organisation (egen flagga $doljPubBanner – $isHeaderPublicOnly styr adminlänken i sidebar)
- [x] Flytta de 5 gmail-kontona (ej admin) till public_only (id 979,1001,1008,1012,1018; loggat). Id 131 = Thomas gmail-admin, orört
- [x] public_register.php: informationstext (PuA = kursens organisation, biträde Sambruk, uppgifter, 6 mån) + obligatorisk kvittens (loggas i logs). Sambruks egna kurser: Sambruk PuA. Ingen anmälan om kursens org saknar PUB. Testat: utan kvittens → fel, inget konto skapas
- [x] edit_course.php + ajax: publik publicering kräver PUB-avtal för kursens organisation (publicCourseController() i functions.php; växeln avstängd + förklaring; avstängning alltid tillåten)
- [x] Inventera redan publika kurser från organisationer utan PUB-avtal: 4 publika (25, 139, 145, 254), alla med PUB → inget att åtgärda
- [x] cron/gallring.php: radera public_only-konton utan aktivitet på 6 månader via deleteUserCompletely() + login_codes. Aktivitet = max(created_at, last_login_at, user_progress.last_accessed, daily_activity). Torrkörning 2026-12-08: 1 konto (id 177, protonmail, testkursen 25, aldrig studerat) – gallras natten mot 2026-12-09
- [x] Tester: test_gallring (+publika), test_inloggning (information, kvittens, PUB-spärr, banner), test_vitlista (kvittens), nytt test_publik_kurs. Hela sviten 565/565 (2026-12-08)
- [ ] Thomas: läs informationstexten på en publik registreringslänk (t.ex. DISA, kurs 145) och godkänn formuleringen
- [ ] Har Sambruk ett dataskyddsombud? Texten för Sambruks egna kurser hänvisar till "Sambruks dataskyddsombud" – byt mot rätt kontaktväg om inte
- [ ] Ev. senare: mejla publika deltagare innan kontot gallras (inte beslutat)
- [x] Commit 1ddfa5b (2026-12-08): publika kurser
- [ ] Bilaga 1: förtydliga "externa deltagare via publik kurslänk" + lagringstid 6 mån i nästa mallversion (Thomas)

## HTML-saneringen förstörde löptext (2026-12-08)
- [x] cleanHtml(): de tre raderna som bytte javascript:/data:/vbscript: mot blocked: i HELA strängen ersatta med kontroll i URL-attribut, bara inuti taggar (srcset per kandidat). Vitlistan längre ned (a href = http(s), img src = upload/) är oförändrad och huvudskyddet
- [x] Testfallen från uppdraget + kodade varianter körda: 12/12. Nytt tests/test_sanering.php 15/15
- [x] Lektion 891 (kurs 79) och 1089, 1091, 1102, 1108 (kurs 102) visar nu "data:" – kontrollerat genom cleanHtml mot databasinnehållet
- [x] 20 lektioner med "blocked:" sparat rättade 2026-12-08 (Thomas OK): kursdata ×4, Integritet och data ×11, Indata/Utdata (708), Data: ×4. updated_at orörd. Kopia före: backups/lessons-blocked-fore-rattning-20261208.sql. 0 kvar
- [ ] Kvarstående i cleanHtml (utanför uppdraget): html_entity_decode av hela strängen överst gör att text som "&lt;p&gt;" i löptext blir en riktig tagg
- [x] Commit 8f5c319 (2026-12-08): cleanHtml + test_sanering

## Sambruks baskurser i Kopiera kurs (2026-12-14)
- [x] copy_course.php: egen sektion "Sambruks baskurser" (tagg Baskurs, sambruk.se, bara aktiva), endast admin
- [x] Visa om organisationen redan har en kopia (logg course_copied + titelmatchning) med länk till kopian
- [x] Kopiera markerade/alla ej kopierade i ett svep (action copy_baskurser, servern validerar taggen)
- [x] Knapp "Sambruks baskurser" i verktygsraden i courses.php
- [x] Test i testmiljön (tests/test_baskurser.php) 21/21, test_insyn 105/105
- [x] Commit 8362454 (2026-12-14)

## Kurs 191 Penningtvätt – granskarens återkoppling (2026-12-15)
- [x] Bankkontobyte "ska" → "bör" + rutinen styr metoden (motringning eller ändra/godkänn), även i sammanfattningen (lektion 1712)
- [x] Lektion 1713: inledning "många lagar … några centrala exempel", fullständiga namn på 2008:206 och 2025:170, fler exempel (2007:612, 2023:456, 2024:307, 2025:1268 – kontrollerade mot SFS), quizparet med fullt lagnamn
- [x] Välkomstsidan + kursbeskrivningen: tydligt att kursen är en introduktion
- [x] Säkerhetskopia före: backups/kurs191-penningtvatt-fore-granskning-20261215.sql
- [ ] Ev. samma "introduktion"-stycke i övriga baskurser (Thomas avgör)

## Svar om MCP och OpenAI (2026-12-17)
- [x] docs/svar/svar-mcp-och-openai-20261217.md – Stimma använder inte MCP; direkta API-anrop, inga verktyg; tutorn via Berget, kursgenerering via OpenAI EU
- [x] Varning i AI-tutorn om personuppgifter – se nedan

## Varning om personuppgifter i AI-tutorn (2026-12-17)
- [x] Text under chattrutan i lesson.php (kopplad till fältet med aria-describedby)
- [x] Test: tests/test_ai_tutor.php 14/14

## Publik anmälan löses inte in (ärende Åtvidaberg kurs 139, 2026-12-22)
- [x] Ge användare 1268 åtkomst till kurs 139 (grantPublicCourseAccess) – klart 2026-12-22 10:46
- [x] public_register.php: inloggad med samma e-post (session eller kom-ihåg-mig) → kursen direkt, ingen kod
- [x] completeLogin: lös in alla giltiga anmälningar för e-postadressen, inte bara kodens
- [x] Test tests/test_publik_anmalan.php 16/16 (+ inloggning 45, publik_kurs 5, vitlista 32)
- [x] Commit f26831d (2026-12-28)

## Extern säkerhetsgranskning (mot 31c0d36, inkom 2026-12-28)
Rapporten: 14 fynd. Kedja 4+1 = utomstående → kod på servern. Kontroll 2026-12-28: inga spår av utnyttjande (upload/.htaccess orörd, inga php/html/svg i upload, inga e-postadresser med " < eller flera @).
- [x] F1: upload-regler i config/vhost.conf (AllowOverride None, engine off, bara bild/ljud/video) – live 2026-12-28. OBS -FollowSymLinks gav 403 på allt (~1 min, återställt)
- [x] F1: edit_course.php + edit_learning_path.php: sparaUppladdadBild() (getimagesize, slumpat namn)
- [x] F1: sakertBildnamn()/raderaUppladdadBild() i edit_lesson, edit_course, edit_learning_path, import; delade bilder (kopierade kurser) raderas inte längre. Video/ljud: sakertMedienamn()/raderaLektionsmedia() i edit_lesson + delete_lesson
- [x] F4: public_participants.php – raderingsdialogen med textContent (övriga admin-JS genomsökta, inget mer)
- [x] F2: cleanHtml – $sanitizeStyle escapar (htmlspecialchars), on*-borttagning även efter strip_tags. Körs vid visning → gäller befintligt innehåll; DB genomsökt, inget skadligt. (Senare: byta till HTML Purifier + CSP)
- [x] F3: getUserDomain() = sista @ (+ header.php, import.php); arGiltigEpost() vid inloggning, publik registrering, users.php, API-synk, synkverktyget, läsbehörig-batch, redaktör, granskare, sökning. 1223/1223 befintliga konton godkänns
- [x] F5: domainCoversEmailDomain – underdomän (eller mellanled) registrerad i organization_domains på annan org nekas; påverkar även api_keys.php (rätt)
- [x] F6: users.php – gemensam spärr före alla handlare: icke-superadmin får inte röra role=super_admin
- [x] F7 (Thomas val 2026-12-28): ingen dygnsspärr – efter 20 fel ett försök per kod; nya koder 5/timme per webbläsare + 8/timme per adress. test_inloggning uppdaterat, granskningstestet har utelåsningsfallet
- [x] F8: PUB-signering – signer_phone måste = sms_verified_phone (normaliserat), verifieringen gäller 30 min
- [x] F9: SVG nekas i upload/ av vhost + tas inte längre emot som ikon (organization_icon) eller logga (storeLogoUpload, domains). Inga SVG fanns i drift
- [x] F10: pub_agreement_ajax kräver is_admin; max 10 sms/konto/dygn räknat i logs ('PUB-SMS skickat')
- [x] F11: mail.php – mailRensaRubrik() på to/subject/from i båda sändfunktionerna; titlar (kurs, lektion, lärväg) sparas utan styrtecken
- [x] F12: pptx_extractor – max 300 slides, 10 MB per bild (statName före läsning), 200 MB totalt, samma bild skrivs en gång, getimagesizefromstring-kontroll
- [x] F13: remember_token Secure via X-Forwarded-Proto (HSTS skickas redan av nginx, http→301)
- [x] F14: nya intygsnummer med random_bytes(8). Befintliga nummer ligger kvar (kan finnas i delade PDF:er) – ev. gräns för misslyckade uppslag i certificate.php
- [x] Test: tests/test_granskning_20261228.php 29/29 (granskarens poc-fall); hela sviten 0 fel
- [x] Commit + push (2026-12-28). Ändringarna var live redan innan (koden körs direkt)
- [ ] Senare: HTML Purifier i stället för cleanHtml, CSP; AI-tutorns ai_prompt från DB (rapportens avsnitt 4); import.php ZIP-storlek före uppackning
- [ ] Boka tid: egen rapport med 11 fynd (1–3 först) – inte påbörjad
- [x] Svar till granskaren: exports/aterkoppling_sakerhetsgranskning_2026-12-28.txt (utanför git)
- [ ] security.txt + PGP-nyckel och kontaktadress för säkerhetsfel (utlovat i svaret)
