# VZ-03F.1 — Audit prohlížeče
Datum: 2026-12-27. Referenční commit: aa367f51916aae5f1ec9bdcb1cb6382033291194. Dokumentace 1.26. Kontrakt 1.0 beze změny.

## Rozsah a výsledky
Statická kontrola autorizovaných projekcí, webových cest, API HTTP hranice, tabulkového modelu, řetězení, rendereru, katalogu, agregace kilometrů, Apache konfigurací, vybraných regresních testů, CI a starších grafických modulů. Nejde o nový penetrační test ani produkční akceptaci.
Referenční CI Vozaky tests #120 a Vozaky 1.0 #113 success; dřívější lokální E.7 38/38 dle dokumentace. Nové testy v tomto kroku nespouštěny.
Projekce předchází layoutu; host pouze veřejné oběhy bez poznámek, osobních událostí a km; uživatel bez km; admin plná data. API admin-only, POST origin/CSRF. Cache-Control no-store. Opakované zastávky, explicitní chain, modulo 24, neznámé km a rozdělení BP jsou implementovány a mají vybrané regresní testy.

## Závazný seznam kontrol a oprav
- F.2A: reálné URL katalogu, dne a detailu pro tři role, neveřejné a neexistující oběhy, přímé cesty k souborům. Lokální Apache doplnit výchozí zákaz ostatních cest obdobně jako produkce; ověřit MultiViews a přístup k assetům.
- F.2B: API, cache a nepřítomnost zakázaných polí v HTML/JSON; negativní testy parametrů, metod, origin a CSRF.
- F.2C: role, deaktivace, změna hesla, odhlášení, výpadek DB; testovat skutečnou AccountSession, nikoli pouze starší SessionAuthenticator.
- F.3A: lokální Barlow a Bebas Neue včetně licencí, bezpečný allowlist assetů a ověření skutečného načtení.
- F.3B: samostatný rozcestník správy, zachovat autorizaci.
- F.3C: vizuální srovnání s TramStats, desktop/mobil, bez nových nastavení vzhledu.
- F.4: zobrazit escapovanou hlavní poznámku pouze oprávněným rolím; denní km pro admina přes existující dayMileage (celý den, nikoli filtrovaný podvýběr, jasné označení neúplnosti). Ověřit souběžné změny; agregace dne není transakční snapshot. Doplnit reálné browser testy, zátěžový test hustého HTML, regresi řetězení, BP, opakovaných zastávek, půlnoci a neznámých km. Optimalizovat pouze při prokázaném problému.
- F.5: společná lokální akceptace desktop/mobil a skutečné Apache/DB.
- F.6: aktualizace dokumentace a uzavření podle výsledků.

## VZ-04
backup/v1/story obsahuje model, layout, renderer, preference a testy; starý model očekává version=1, duty/break a order na jízdě. src/graphics nabízí Canvas a stránkování, ale používá starý projektový model. Preferovat adaptér aktuálního autorizovaného modelu a opětovné využití layoutu/renderu, nikoli obnovu editoru. Ověřit oba formáty a licence; žádná implementace VZ-04 nyní.

## Omezení
Produkční hosting, skutečná oprávnění souborů a vizuální shoda nejsou tímto auditem ověřeny. Statický audit není potvrzením absence zranitelností. Bez změny JSON kontraktu, DB, TramStats nebo nasazení. F.1 je uzavření plánovacího auditu; F.2–F.6 jsou podmínky akceptace.
