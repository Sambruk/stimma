# Nya kurstitlar för Stimma-kurserna – instruktion till Claude

## Bakgrund

Kurserna 3 och 5–32 i Stimma är inspirerade av Junglemaps kursutbud, men har eget innehåll. När de
byggdes fick 19 av dem samma eller nästan samma titel som motsvarande kurs hos Junglemap. De har nu
fått egna titlar, så att vår kurskatalog inte speglar Junglemaps. Beslutat av Thomas Wennersten
(Sambruk) 2026-10-04.

**Läget:** kurspaketen är redan uppdaterade. Det gäller `course.json` och ZIP-filen i varje
kursmapp i `C:\projekt\stimmabatch\`, och kopiorna i projektet "stimma kurser" under `kurser/`.
Mappnamn, filnamn, lektionsnycklar (`key`) och innehåll i övrigt är oförändrade.

## Ditt uppdrag

Se till att Stimma använder de nya titlarna. Ta först reda på vilket läge som gäller för varje kurs.

1. **Kursen är inte inläst i Stimma än:** gör ingenting med titeln. Läs in den uppdaterade ZIP-filen
   som vanligt (Admin → Importera kurs, eller kommandoradsverktyget). Den har redan rätt titel.
2. **Kursen är redan inläst i Stimma:** läs **inte** in ZIP-filen igen, eftersom det skapar en
   kopia av kursen. Ändra i stället i kursredigeraren i Stimma:
   - **Kursens titel** enligt tabellen nedan.
   - **Hänvisningar till andra kurser** med gamla titlar. De finns i välkomstsidan (infosidan
     `valkommen`), i avslutstexten (`completion_content`), i förkunskaperna (`prerequisites`) och i
     enstaka lektionstexter. Var de finns står i listan "Hänvisningar som också ändrats" nedan.
3. **Du är osäker på om kursen redan finns:** sök på både den gamla och den nya titeln bland
   kurserna i Stimma innan du gör något.

Ändra ingenting annat: inte aktivering, inte innehåll och inte bilder.

## Titlarna

| Nr | Kursmapp | Gammal titel | Ny titel |
|---|---|---|---|
| 3 | kurs-03-digital-sakerhet-for-styrelse-och-ledning | Digital säkerhet för styrelse och ledning | Cybersäkerhet som ledningsansvar – för nämnd, styrelse och ledning |
| 7 | kurs-07-saker-generativ-ai | Säker generativ AI i arbetet | AI-assistenter i jobbet – smart, säkert och med eget omdöme |
| 10 | kurs-10-skydd-mot-ai-manipulation | Skydd mot AI-manipulation | När bedragaren använder AI – så står du emot |
| 11 | kurs-11-bygga-sakra-ai-agenter | Att bygga säkra AI-agenter | Säkerhet i agentiska AI-system – frågorna innan agenten får agera |
| 12 | kurs-12-saker-kodning-owasp-top-10 | Säker kodning med OWASP Top 10 | Tio sårbarheter varje utvecklare ska känna till |
| 13 | kurs-13-security-privacy-by-design | Security and Privacy by Design | Inbyggd säkerhet och integritet – från första designbeslutet |
| 15 | kurs-15-sakerhetsskydd-for-medarbetare | Säkerhetsskydd för medarbetare | Säkerhetsskydd i din vardag – så skyddar du det som är viktigt för Sverige |
| 16 | kurs-16-sakerhetsskydd-for-chefer | Säkerhetsskydd för chefer | Att leda säkerhetsskyddsarbetet – chefens skyldigheter och verktyg |
| 17 | kurs-17-introduktion-i-sakerhetskultur | Introduktion i säkerhetskultur | Säkerhet är allas sak – så bygger vi en trygg arbetsplats |
| 18 | kurs-18-introduktion-i-brandskydd | Introduktion i brandskydd | Brandsäker arbetsplats – förebygg, upptäck och agera |
| 20 | kurs-20-introduktion-till-styrdokument | Introduktion till policyer och styrdokument | Styrdokumenten i praktiken – så hjälper de dig att göra rätt |
| 24 | kurs-24-arbetsratt-for-chefer | Arbetsrätt för chefer i offentlig sektor | Anställning från start till avslut – arbetsrätt för chefer i offentlig sektor |
| 25 | kurs-25-arbetsmiljo-for-chefer | Arbetsmiljö för chefer | Chefens arbetsmiljöansvar – från riskbedömning till arbetsbelastning |
| 26 | kurs-26-ledarskap-och-kommunikation | Ledarskap och kommunikation i vardagen | Samtalen som gör skillnad – vardagsledarskap för chefer |
| 27 | kurs-27-vald-i-nara-relationer | Att upptäcka våld i nära relationer | Våld i nära relationer – så kan du som kollega och chef göra skillnad |
| 28 | kurs-28-hybridarbete-sakert-och-effektivt | Hybridarbete: säkert och effektivt | Hybridarbete: trygg och strukturerad på distans |
| 29 | kurs-29-hybridarbete-leda-pa-distans | Hybridarbete: att leda på distans | Hybridarbete: att leda en grupp du inte alltid ser |
| 30 | kurs-30-hybridarbete-ma-och-prestera-bra | Hybridarbete: att må och prestera bra | Hybridarbete: balans, rörelse och energi |
| 31 | kurs-31-introduktion-till-hallbar-utveckling | Introduktion till hållbar utveckling | Hållbar utveckling – grunderna och din del i omställningen |

Tankstrecket i titlarna är ett riktigt tankstreck (–, U+2013), inte ett bindestreck.

Kurs 12 nämner inte OWASP i titeln, men kursbeskrivningen säger att kursen utgår från OWASP Top
10:2025. Låt beskrivningen vara som den är.

## Hänvisningar som också ändrats

De här kurserna hänvisar till andra kurser med namn. Hänvisningarna är bytta till de nya titlarna.

| Kurs | Var | Hänvisar till |
|---|---|---|
| 12 | Lektion 6 (sista lektionen) | Kurs 13 |
| 13 | `prerequisites` och lektion 1 | Kurs 12 |
| 16 | `prerequisites` | Kurs 15 |
| 17 | Lektion 3, tipsrutan | Kurs 18 |
| 28 | Välkomstsidan och avslutstexten | Kurs 29 och 30 |
| 29 | Välkomstsidan och avslutstexten | Kurs 28 och 30 |
| 30 | Välkomstsidan | Kurs 28 och 29 |
| 32 | Välkomstsidan | Kurs 31 (kurs 32 behåller sin egen titel) |

## Kontrollera efteråt

- Sök på varje gammal titel i Stimma, i kurslistan och i texten. Du ska inte få några träffar i de
  här kurserna.
- Kör `python3 verktyg/validera.py <kursmapp>/course.json` om du har ändrat i ett kurspaket. Det
  ska inte ge några FEL.
- Rapportera kort till Thomas vilka kurser du ändrade i Stimma, vilka du läste in och om något
  avvek från tabellen.

## Regel för kommande kurser

Använd aldrig Junglemaps kurstitlar, och inte heller nästan samma titel. Titeln ska säga vad
deltagaren lär sig och gärna knyta an till offentlig sektor. Kontrollera nya titlar mot
`claude/junglemap-kurser-inventering.md` i projektet. Samma sak gäller Junglemaps
lektionsrubriker och slagord, till exempel "våga se, fråga och agera" och STAR-modellen.
