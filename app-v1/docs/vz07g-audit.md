# VZ-07G.1 – Integrační kontrolní matice
Baseline: 186ab7bd1fafb88982f864332941ed668a9dbfb6; Vozaky tests #253, Vozaky 1.0 #246 PASS. Inventura není vizuální akceptace. Všechny níže uvedené kontroly jsou otevřené, dokud není doložen výsledek na konkrétním commitu.

| ID | Pohled / komponenta | Zdroj / selektor | Kontrola |
|---|---|---|---|
| G2-01 | Login | src/web.php, .login-panel | vzhled TramStats, chybný vstup, klávesnice |
| G2-02 | Navigace a účet | src/web.php, .top | desktop, mobil, aktivní položka, TramStats, logout |
| G3-01 | Katalog | /, /index.php, CatalogRenderer.php | role, prázdný stav, filtry datum/linka/pořadí |
| G3-02 | Den | /YYYY-MM-DD | 0/1/více dostupných oběhů |
| G3-03 | Detail | /YYYY-MM-DD/linka-poradi, TimetableRenderer.php | směry, řetězení, dlouhé názvy, sticky sloupec, posun |
| G3-04 | Události | TimetableRenderer.php | výkon, BP, technické jízdy, příjezd/odjezd, půlnoc, pobyty, poznámky, legenda |
| G3-05 | Km | TimetableRenderer.php | přepínač, souhrny, neznámé km, loop/depot, pouze admin |
| G4-01 | Dashboard | /admin, [data-view="home"] | navigace a dlaždice |
| G4-02 | Katalog | [data-view="catalog"], #catalog-filters, #catalog-status | načítání, filtry, reset, refresh, chyby, prázdný stav |
| G4-03 | Import a vytvoření | [data-view="import"], #import-file, #import-new | jeden/více souborů, šablona, duplicity, smíšený výsledek |
| G4-04 | Editor a validace | #import-editor, #import-check, #import-preview, #import-diagnostics | syntaxe, řádky, nevalidní vstup, změna po validaci |
| G4-05 | Detail | [data-view="detail"], #detail-summary | platný/neplatný vozák, načítání, návrat |
| G4-06 | Správa JSON | #detail-file, #detail-edit, #detail-update | náhrada, editace, validace, export, konflikt hashe |
| G4-07 | Viditelnost a mazání | #detail-publish, #detail-delete, #operation-dialog-title | potvrzení/zrušení, konflikt, zpětná vazba, focus |
| G5-01 | Generátor | [data-view="graphics"], #graphics-back | samostatný interní pohled, návrat, opuštění při načítání |
| G5-02 | Nastavení | #graphics-format, #graphics-scope, #graphics-mode | story/post, vlastní/celý, šipky/osa, výchozí hodnoty |
| G5-03 | Fotografie | #graphics-photo, #graphics-photo-clear | story pouze, typ/velikost, odstranění, změna formátu |
| G5-04 | Zastávky | #graphics-stops, #graphics-stop-list | automatický výběr, ruční změny, preference linek |
| G5-05 | Náhled | #graphics-preview, #graphics-pagination, #graphics-prev, #graphics-next | prokazatelně více stran, rozměry, bez km |
| G5-06 | Export | #graphics-download-all, dynamické ovládání jednotlivých PNG | počet souborů, rozměry, sdílení/fallback, blokace více stažení |
| G5-07 | Chyby | #graphics-loading, #graphics-retry, #graphics-status | chyba API, retry, zastaralé operace |
| G7-01 | HTTP stavy | src/web.php | 400 filtr, 404 stránka/den/detail, 503 katalog; ověřit další chyby |
| G7-02 | Oprávnění | AccessPolicy.php, AdminHttp.php, AccountSession.php | guest/viewer/admin, přímé URL/API, ztráta relace |
| G7-03 | Souběh | admin.mjs, detail.mjs, import.mjs, catalog.mjs | dvojklik, změna pohledu, stale odpovědi, konflikt |
| G8-01 | Sdílený design | viewer/design.css, viewer/timetable.css, admin/admin.css | skutečný TramStats zdroj a vzhled, fonty, mezery, ovládání |
| G9-01 | Testy | tests/browser/vozaky-admin.spec.cjs, vozaky-viewer.spec.cjs | živé vs izolované HTML, selektory, role, vícestránkový export |

## Průřezová akceptace
- Každý relevantní pohled: 360, 412, 768, 1024, 1280, 1920 CSS px; overflow pouze uvnitř určených tabulek, dotyk, focus, dlouhé texty, dialogy.
- Guest: pouze veřejné oběhy, bez výkonu/BP/km. Viewer: i neveřejné, výkon/BP, bez km. Admin: vše. Ověřit HTML i API, nikoli pouze skryté prvky.
- Aktivní administrační pohledy jsou v admin/index.html (home, catalog, import, detail, graphics); samostatné detail.html/import.html nepovažovat automaticky za živé routy, ověřit jejich použití.
- CI není vizuální akceptace. Lokální Playwright, skutečný vícestránkový export a vizuální porovnání jsou otevřené. Záznam výsledků: commit, role, viewport, scénář, PASS/FAIL, důkaz.
- Bez změn kontraktu, autentizace, TramStats a produkčního nasazení.

## G.3 – Technická evidence
| Část | Commit | Vozaky tests / Vozaky 1.0 | Stav |
|---|---|---|---|
| G.3A katalog | 6b98ea0 | #259 / #252 | PASS |
| G.3B den | 713206e | #260 / #253 | PASS |
| G.3C detail | 6e74de7 | #261 / #254 | PASS |
| G.3D události | 72057ad | #262 / #255 | PASS |
| G.3E km | d5f9395 | #263 / #256 | PASS |

CI potvrzuje automatizované kontroly, nikoli vizuální akceptaci. Živé scénáře 0/1/více vozáků podle role, dlouhé názvy na dotyku, sticky sloupec, hranice BP, neúplné km a přepínač ověřit v H. Datový kontrakt a výpočty beze změny.

## G.4 – Technická evidence administrace
| Část | Commit | Vozaky tests / Vozaky 1.0 | Stav |
|---|---|---|---|
| G.4A navigace | 64075cf | #265 / #258 | PASS |
| G.4B katalog | be2aaa6 | #266 / #259 | PASS |
| G.4C import | 2d10ad2 | #267 / #260 | PASS |
| G.4D editor | 96b20e9 | #268 / #261 | PASS |
| G.4E detail | f9d62b1 | #269 / #262 | PASS |
| G.4F dialogy | 5023a23 | #270 / #263 | PASS |

H: ověřit fokus při navigaci, prázdný a filtrovaný katalog, průběh dávky, editor ve vysokém kontrastu, přepínání souboru a editoru, zrušení dialogu a potvrzení operací na testovacích datech. CI nenahrazuje praktickou akceptaci. API, autentizace a kontrakt beze změny.

## G.5 – Technická evidence grafického generátoru
| Část | Commit | Vozaky tests / Vozaky 1.0 | Stav |
|---|---|---|---|
| G.5A nastavení | da2c68d | #272 / #265 | PASS |
| G.5B fokus | 3abbc5e | #273 / #266 | PASS |
| G.5B browser scénář | 05fbe47 | #274 / #267 | PASS |
| G.5C fotografie | 307a3c4 | #275 / #268 | PASS |
| G.5D stránkování | 8ea25b5 | #276 / #269 | PASS |
| G.5E sdílení | cae30c0 | #277 / #270 | PASS |

H: skutečný Playwright na XAMPP, automatické a ruční zastávky po linkách, fokus a persistence, fotografie Story/Post a chybné soubory, limit 40 Mpx, více stran na vhodném dlouhém oběhu, reset stránky po změně nastavení, jednotlivé i hromadné PNG, nativní sdílení na podporovaném zařízení a fallback, vizuální kontrola bez km. CI není důkaz spuštění lokálních browser scénářů. Bez změny JSON, autentizace, oprávnění nebo nasazení.

## G.6 – Responzivita
| Část | Commit | Vozaky tests / Vozaky 1.0 | Stav |
|---|---|---|---|
| G.6A navigace | 90d4443 | #279 / #272 | PASS |
| G.6B přihlášení a katalog | a3ddce4 | #280 / #273 | PASS |
| G.6C detail | 9195711 | #281 / #274 | PASS |
| G.6D administrace | 8d3a00e | #282 / #275 | PASS |
| G.6E generátor | 56418fa | #283 / #276 | PASS |
| G.6F browser regrese | af751c4 | #284 / #277 | PASS |

H: spustit browser regresi na XAMPP při šířkách 360, 412, 768, 1024, 1280 a 1920 px. Doplnit ruční kontrolu denního přehledu, detailu vozáku, administrativního katalogu a detailu, chybových stránek, ukotveného sloupce při posuvu, lokálního scrollu JSON editoru, mobilní navigace a generátoru. Ověřit dlouhé názvy, orientaci na šířku a dostupnost ovládání. CI neprokazuje vizuální akceptaci ani lokální běh Playwright. Bez změny datového kontraktu, oprávnění a nasazení.


## G.7 – Chybové a nestandardní stavy
| Část | Commit | Vozaky tests / Vozaky 1.0 | Stav |
|---|---|---|---|
| G.7A HTTP chyby | 3ac1c78 | #286 / #279 | PASS |
| G.7B prázdný katalog | c52ac37 | #287 / #280 | PASS |
| G.7C limit čtení | 60efc91 | #288 / #281 | PASS |
| G.7D.1 import | fab5adc | #289 / #282 | PASS |
| G.7D.2 mutace | 806abe2 | #290 / #283 | PASS |
| G.7E oznámení | ccbe315 | #291 / #284 | PASS |
| G.7F browser scénáře | 61e56e1 | #292 / #285 | PASS |

H: ověřit HTTP 400/404/503, neutrální odpovědi pro neveřejné a neexistující vozáky, prázdné výsledky, návrat do katalogu, výpadek a obnovu čtení, skutečné vypršení limitu 30 s, nepotvrzený výsledek importu/aktualizace/mazání/viditelnosti a kontrolu katalogu před opakováním. Zápisy bez automatického opakování a bez nového časového limitu. Ověřit oznámení, čtečku obrazovky a souběžné načítání. Browser scénáře nebyly lokálně spuštěny; ověřit jejich selektory a routy v G.9/H. Některé odmítnuté mutace sdílejí obecné hlášení. CI není vizuální ani praktická akceptace. Bez změny kontraktu, oprávnění, autentizace či nasazení.


## G.8 – Porovnání skutečných zdrojů TramStats

Referenční zdroje: TramStats `assets/app.css`, `assets/components.css`, `assets/local-admin.css`, `assets/shifts-page.css`, `backend/public/login.html` (HEAD při auditu). Vozáky: `viewer/design.css`, `admin/admin.css`, `viewer/timetable.css`, `src/web.php`.

| Krok | Commit | Vozaky tests / Vozaky 1.0 | Výsledek |
|---|---|---|---|
| G.8A | f4ce050 | 294 / 287 PASS | Akcent, primární text a focus |
| G.8B | 285aa30 | 295 / 288 PASS | Přihlašovací formulář |
| G.8C | 2e25f2a | 296 / 289 PASS | Navigace a aktivní indikátory |
| G.8D | faf165e | 297 / 290 PASS | Formuláře a ovládací prvky |
| G.8E | 6ff0c1f | 298 / 291 PASS | Katalog a administrační tabulky |
| G.8F | bf0c5e2 | 299 / 292 PASS | Dialogy a zpětná vazba |

Zachované odlišnosti: odkaz zpět na loginu, bez nové volby zapamatování relace, kompaktní tabletová navigace, hustota tabulek, specifická geometrie vozáku a osobního výkonu, potvrzovací dialog 440 px a existující toast mechanismus. Bez změny autentizace, oprávnění, JSON kontraktu nebo TramStats.

G.9: ověřit skutečné CSS tokeny a kaskádu (zejména login font, primární hover), selektory a trasy nových browser testů, deterministickou vícestránkovou grafiku a regresi. H: skutečné vykreslení obou aplikací, desktop/mobil, focus, dlouhé texty, dialogy, bezpečná oblast, všech šest šířek. CI není důkaz vizuální shody. Produkční nasazení neprovedeno.

## G.9D – Funkční regrese
CI #303 / #296 pro 946696b: oba workflow i všechny vrácené kroky success. Ověřeny konkrétní kroky schema_test.py, access_policy.php, authorized_circulations.php, session_auth.php, credentials.php, account_session.php, security_integration.php, admin_api.php, storage_paths.php, private_permissions.sh, apache-production.sh, composer audit, renderer, mileage, duty, chronology, integration a JS grafika. Porovnání 5023a23..946696b: 33 commitů, 12 souborů; žádná změna schématu, autentizačních tříd ani politiky přístupu v tomto rozsahu. web.php a CatalogRenderer.php mění chybová/prázdná hlášení; klientské změny zahrnují timeout čtení a zpětnou vazbu mutací. Rozsah porovnání začíná koncem G.4, nikoli začátkem VZ-07. Playwright není součástí těchto CI kroků; H zůstává povinná. Bez změny produkčního kódu v G.9D.

## G.9 – Závěrečná regrese
| Krok | Commit | Vozaky tests / Vozaky 1.0 |
|---|---|---|
| G.9A CSS | c7eaed6 | #301 / #294 PASS |
| G.9B browser scénáře | 7c30b8c | #302 / #295 PASS |
| G.9C grafika | 946696b | #303 / #296 PASS |
| G.9D funkčnost | 53488c9 | #304 / #297 PASS |
| G.9E akceptační skript | 854dc69 | #305 / #298 PASS |

## H – Lokální akceptace
1. Na lokálním XAMPP, s testovacími daty a administrátorským účtem, synchronizovat čistou větev vozaky-1.0 (git pull --ff-only origin vozaky-1.0).
2. Spustit powershell.exe -NoProfile -ExecutionPolicy Bypass -File ".\\app-v1\\dev\\tools\\Vozaky-Acceptance.ps1". Ověřit výsledky všech kontrol a SHA; Playwright desktop i mobil pro administraci i prohlížeč. Při FAIL nejprve opravit a zopakovat.
3. Vizuálně porovnat s TramStats: login, navigace, katalog, denní přehled, detail, admin rozcestník, katalog, import/vytvoření, editor, detail, dialogy, generátor a chybové stavy. Šířky 360/412/768/1024/1280/1920 px, dlouhé názvy, sticky sloupec, lokální scroll, focus a mobilní navigace.
4. Grafika: vlastní/celý oběh, šipky/timeline, preference po linkách, Story/Post, fotografie a chyby, skutečný dlouhý vícestránkový oběh, reset stránky, jednotlivé a hromadné PNG, sdílení/fallback, bez km.
5. Role: host, přihlášený, admin; neveřejné záznamy, BP, osobní výkon, km, přímé adresy a API. Chybové stavy a obnova dle G.7. Zaznamenat PASS/FAIL/N/A s důvodem; žádné produkční nasazení.

G.1–G.9 technické CI dokončeno; lokální PowerShell, skutečný Playwright a vizuální akceptace dosud neprovedeny. Závěrečný dokumentační commit vyžaduje vlastní CI.

### H.1–H.2 – lokální akceptace 1. 1. 2027
Výchozí d41eb6c: 41/43 skupin PASS, grafika 35/35, viewer desktop/mobil 2/2 každý, admin desktop/mobil 7/9 každý. Opravy testovacích dat, mobilního selektoru a aplikační 404, přidána syntaxe browser testů do CI. Finální 5310d74: CI #310/#303 PASS, lokální admin desktop 9/9 (25,2 s), mobil 9/9 (22,3 s). Kumulativně 43/43 skupin a 22/22 browser scénářů; nejde o jediný nový kompletní běh. Produkční kód beze změny. H.3–H.5 ruční akceptace dosud otevřena.
