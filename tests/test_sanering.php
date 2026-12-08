<?php
/**
 * cleanHtml() (include/functions.php), 2026-12-08: farliga URL-scheman ska stoppas i attribut,
 * men löptext ska lämnas orörd. Tidigare blev "data:" i vanlig text "blocked:".
 */
require __DIR__ . '/lib.php';
require_once '/var/www/html/include/functions.php';

section('Löptext lämnas orörd');
foreach ([
    '<p><strong>Kontroll över data:</strong> ni vet …</p>',
    '<p>Skriv aldrig javascript: i en länk</p>',
    '<p>Indata: det modellen får. Vbscript: gammalt.</p>',
    '<p>Text som ser ut som ett attribut: data = "javascript:x"</p>',
] as $in) {
    check(cleanHtml($in) === $in, 'oförändrad: ' . strip_tags($in), cleanHtml($in));
}
check(strpos(cleanHtml('<img src="upload/bild_1.png" alt="Data: diagram">'), 'alt="Data: diagram"') !== false, 'alt-text med "Data:" orörd');

section('Farliga scheman i attribut stoppas');
foreach ([
    '<a href="javascript:alert(1)">x</a>',
    '<a href=" JaVa&#115;cript:alert(1)">x</a>',
    "<a href=\"java\nscript:alert(1)\">x</a>",
    '<a href=javascript:alert(1)>x</a>',
    '<a href="vbscript:msgbox(1)">x</a>',
    '<img srcset="upload/a.png 1x, javascript:alert(1) 2x" src="upload/a.png">',
    '<p style="background:url(javascript:alert(1))">t</p>',
] as $in) {
    $ut = cleanHtml($in);
    check(!preg_match('/(java|vb)script/i', $ut), 'stoppad: ' . json_encode($in), $ut);
}
$ut = cleanHtml('<img src="data:image/svg+xml;base64,PHN2Zy4uLg==">');
check(stripos($ut, 'data:') === false && stripos($ut, 'base64') === false, 'data:-bild stoppad (bilder laddas upp som filer)', $ut);

section('Vanliga länkar och bilder fungerar');
check(strpos(cleanHtml('<a href="https://www.riksdagen.se/">R</a>'), 'href="https://www.riksdagen.se/"') !== false, 'https-länk orörd');
check(strpos(cleanHtml('<img src="upload/bild_1.png">'), 'src="upload/bild_1.png"') !== false, 'uppladdad bild orörd');

done();
