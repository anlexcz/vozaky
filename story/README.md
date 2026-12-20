# Vozáky / Story – S1

Samostatná statická stránka. Prohlížeč předává kopii otevřeného JSONu do nové karty přes jednorázovou sessionStorage. Alternativně lze JSON otevřít přímo na stránce Story. Původní JSON, pracovní historie a rozpracovaný editor se nemění. Fotografie a render zůstávají v prohlížeči.

S1: zjednodušená časová osa s povinnými zastávkami a základním automatickým výběrem uzlů; jedna nebo dvě kolony, příjezdy/odjezdy, BP, hranice výkonu, změna linky, přerušení nejméně 120 minut. Výchozí pouze osobní výkon; bez značek se zobrazuje celý dostupný rozsah s upozorněním. Neplatné hranice výkonu blokují export v režimu osobního výkonu. Neznámé časy se nedopočítávají.

Bebas Neue a Inter jsou lokální podmnožiny písem s licencí OFL (FONT-LICENSES.txt). PNG má 1080 × 1920 px; přímé sdílení závisí na podpoře prohlížeče.

Další etapy: grafický vozák a kombinované šablony, inteligentnější rozložení, ruční výběr zastávek a paměť po linkách, pokročilý výřez fotografie, rozdělení přetékajících výkonů, testování skutečného mobilního sdílení.

Test modelu: `node --test story/model.test.mjs` z kořene repozitáře. Pro použití spusť statický HTTP server v kořeni (ES modules).

## S2 – rozvržení

Reprezentativní pravidelná trasa: samostatné tabulky po směrech, sloupce označené pořadím spojů ve vstupním souboru. Při větším počtu spojů se tabulky dělí po nejvýše pěti sloupcích. Příjezdy a odjezdy jsou plnými časy (při úzkém sloupci na dvou řádcích). Neobsloužená zastávka zůstává prázdná, neznámý čas je pomlčka. Opakované sousední výskyty zastávky zůstávají oddělené; nejednoznačné smyčky nebo křížící se pořadí zastávek používají osu.

Automatický režim kombinuje tabulku pravidelného úseku a časovou osu odlišné části, nebo dvě označené tabulky pro striktně opakovaný střídavý oběh. Přerušení nejméně 120 minut rozděluje bloky. Důležité uzly se omezují při nedostatku prostoru, hranice, konečné, BP a explicitně odlišné příjezdy/odjezdy jsou chráněné. Pokud se tabulka nevejde nebo není bezpečně sestavitelná, použije se časová osa. Pokud se nevejde ani osa, export se zablokuje namísto skrytí povinných údajů. Ruční režim osy je dostupný v editoru.

Testy: `node --test story/*.test.mjs`.

## S3/S4 – výběr zastávek

V editoru je seznam zastávek po linkách s vyhledáváním. Volby Automaticky / Zobrazit / Skrýt se ukládají lokálně po lince a názvu zastávky, společně pro oba směry. Ruční zobrazení má přednost před automatickými uzly. Skrytí neodstraní chráněné hranice, konečné, BP ani oddělené příjezdy a odjezdy; pokud chráněná buňka vyžaduje celý řádek tabulky, zůstává řádek viditelný. Reset obnoví automatiku pro danou linku. Změny preferencí nemění JSON.

Fotografie má samostatný vodorovný a svislý výřez, přiblížení a intenzitu tmavého překrytí. Je oříznuta do hlavičky, fade nezasahuje do zbytku oběhu. PNG se připravuje po změně náhledu; přímé sdílení se volá přímo z uživatelského kliknutí a nenabízí se, pokud prohlížeč daný soubor neumí sdílet. Mobilní ověření zbývá.

## Mobilní editor a vozák se šipkami

Sekce nastavení lze sbalit. Náhled zůstává při posouvání dostupný; otevření nastavení fotografie přepne na zvětšenou hlavičku, návrat k celému story je možný přepínačem. Nová volba Vozák se šipkami zachovává chronologické pořadí spojů na společné ose zastávek, se směrem šipky podle skutečné trasy. Po nejvýše čtyřech spojích pokračuje další blok. Nejednoznačné smyčky a odlišné trasy používají časovou osu. Při přerušení a změně linky jsou bloky oddělené.

## Zjednodušená hlavička

Číslo linky je bílé tučné, pořadí menší za lomítkem. Při více linkách se známé pořadí uvádí vždy u příslušné linky, neznámé se nedoplňuje. Čas a datum jsou na jednom řádku, fotografie používá kontrastní tmavý obrys údajů. Číslování spojů se v grafickém vozáku nevykresluje; šipková varianta ponechává pouze směrové šipky, grafické bloky a případné označení linky.

## Nepravidelné oběhy a dlouhé názvy

Šipkový vozák umí bezpečně rozlišit sousední výskyty stejně pojmenované zastávky; nesousední smyčky a nejednoznačné hranice stále nepřeskupuje. Směr se určuje podle první reprezentativní jízdy, krátký výjezd před pravidelným oběhem se započítá do prvního bloku s párem spojů. Dlouhé názvy se mohou zalomit na dva řádky, při dostatečné šířce sloupce se příjezd a odjezd vykreslí vedle sebe. Při změně linky se stejný údaj již neopakuje v nadpisu následujícího bloku.

## Zobrazení pobytů a jednotné sloupce

Šipkové bloky stejné linky používají společnou šířku sloupců a sloupce nejsou propojené na konečných. Nastavení „Příjezdy i odjezdy při pobytu“ se ukládá lokálně (výchozí zapnuto); vypnutí používá jediný čas odjezdu, s výjimkou koncového příjezdu a začátku BP. Výběr zastávek, zdrojová data a intervaly výkonu/BP zůstávají nedotčeny. Dlouhé názvy se podle potřeby zkracují (např. Nábř. Kpt. Jaroše).

## Post – 4:5

Samostatná stránka `/post/` z nabídky Vozáky používá shodný editor (bez sekce fotografie a ručního času) a shodný model, preference, rozvržení a renderer. Export PNG má 1080 × 1350 px, ploché tmavé pozadí a kompaktní hlavičku s linkou/pořadím, datem a logem. Čas od–do ani fotografie se ve formátu Post nikdy nevykreslují. Menší výška může vyžadovat méně volitelných zastávek; povinné údaje se neztrácejí. U příliš rozsáhlého výkonu se export zablokuje místo nečitelného výstupu. Sdílení závisí na podpoře prohlížeče a cílové aplikace.

## Automatické rozmístění zastávek

Story i Post nejprve rezervují místo pro všechny povinné a ručně vybrané zastávky. Zbývající prostor vyplňují podle rozestupů na původní ose trasy, pravděpodobné důležitosti uzlu, zastoupení ve spojích a návaznosti výběru mezi bloky stejné linky. Důležitost je odhad z názvu, nikoli ověřený počet přestupů. Skryté nepovinné zastávky se nevybírají. Ruční výběr, pobyt ani samotná značka BP nepřidávají tučné písmo: to je vyhrazeno začátkům a koncům spojů nebo osobního výkonu.
