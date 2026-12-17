Hej!

Tack för en bra fråga – den är högst relevant just nu.

## Använder Stimma MCP?

Nej. Stimma använder inte Model Context Protocol (MCP). Stimma är inte heller ansluten till någon MCP-server.

Stimma anropar AI-tjänsterna direkt via deras vanliga programmeringsgränssnitt (API). Rätt ord för det är **API-integration** eller **API-anrop**. "Interaktion" fungerar också i vardagligt tal.

## Varför skillnaden spelar roll

Med MCP ger man en AI-modell **verktyg**: möjlighet att själv läsa i och göra saker i andra system, som filer, databaser och ärendesystem. Det är modellen som väljer vilka verktyg den använder och vad den hämtar. Det är därför många CISO:er bromsar. Modellen får räckvidd in i organisationens system. Dessutom kan text som modellen läser, till exempel ett dokument eller ett mejl, innehålla dolda instruktioner som får den att göra något annat än det som var tänkt (så kallad *prompt injection*).

I Stimma går det åt andra hållet:

- **Det är Stimma som bestämmer, inte AI:n.** Stimmas server sätter ihop varje förfrågan och skickar den. AI-tjänsten får texten, svarar med text, och sedan är anropet slut.
- **AI-tjänsten har ingen åtkomst till Stimma.** Den har inga inloggningsuppgifter, kan inte anropa Stimma och kan inte läsa i databasen. Den kan inte heller be om mer information.
- **Inga verktyg.** Stimma ger inte modellen några verktyg eller funktionsanrop ("function calling"). Modellen kan bara svara med text.

Det finns alltså ingen särskild spärr som håller AI:n borta från resten av plattformen. Det är själva uppbyggnaden som gör att den aldrig har haft någon väg in. Den ser bara det som Stimma uttryckligen skickar i varje enskild förfrågan.

## Vad som skickas, och vart

| Funktion | Vem använder den | Vad som skickas | Vart |
|---|---|---|---|
| AI-tutorn i lektionerna | Deltagare | Lektionens titel, instruktioner som kursförfattaren har skrivit och deltagarens fråga | Berget AI (modeller som körs i Sverige) |
| AI-stöd för att skapa kurser och bilder | Administratörer och redaktörer | Det underlag och de instruktioner som redaktören själv skriver eller laddar upp | OpenAI, via EU-anslutning med datalagring i EU |

Det som **inte** skickas är deltagarens namn, e-postadress, organisation, kursresultat eller annat ur Stimmas databas. Vem som ställde frågan loggas bara hos oss, för att kunna följa upp användning och kostnader per organisation.

Det som däremot skickas är det användaren själv skriver. En fråga till AI-tutorn går till AI-tjänsten precis som den är skriven. Därför ska man inte skriva in personuppgifter eller känslig information i den. Det står också under chattrutan.

## Om din kontakts CISO

Försiktigheten med MCP är befogad. De frågor som är bra att ställa om vilken AI-lösning som helst är ungefär desamma:

1. Kan AI:n själv hämta information eller göra saker i andra system, eller får den bara text som systemet skickar?
2. Om den kan använda verktyg: vilka behörigheter har de, och kan de begränsas till minsta möjliga?
3. Vad skickas till AI-leverantören, och var behandlas och lagras det?
4. Vad händer om AI:n läser text med dolda instruktioner? Kan den då göra något skadligt?

För Stimma är svaret på fråga 1 att AI:n bara får text, och då blir fråga 2 och 4 i praktiken inte aktuella.

Hör gärna av dig om du vill veta mer!

Vänliga hälsningar
Thomas
