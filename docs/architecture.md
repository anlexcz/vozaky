# Vozáky 2.0 — VZ-02

25. 12. 2026. VZ-01: statický audit; VZ-02: archivace a kostra. Výchozí commit 8912092d38bc40a83f8a81da681c6a50e8ed5232. Archiv je přesná kopie původního stromu, nikoli nově otestovaná aplikace. Relativní odkazy a sdílené úložiště legacy je nutné ověřit před nasazením. Produkční main neměnit do ověření migrace.

## Zásady
- Jedna aplikace, jeden interní model, oddělené adaptéry veřejných JSON v1 a TramStats. Neznámá vzdálenost není nula; výpočty bez předčasného zaokrouhlení; směrové úseky, smyčky, manipulace, řetězení, provozní den, BP pouze při střídání.
- Jeden editor a jeden generátor obrázků. Jednoduchá kompaktní tabulka nebo chronologický přehled; složité šipkové rozložení není požadavek. Rozměry: 1080×1920, 1080×1350, 1350×1080, 1080×1080 a vlastní. Jeden renderer a nastavení.
- Mobil i desktop, české UI, akcent #FF3636. Nové úložiště s prefixem vozaky.v2.; nepřepisovat legacy klíče. API klíče neukládat do repozitáře.
- Google Disk až po dokončení jádra; žádné změny dat v pilotním archivu.

## Etapy
VZ-03 model, čas, vzdálenosti, validace; VZ-04 design a navigace; VZ-05 import a sestavení; VZ-06 editor; VZ-07 grafika; VZ-08 export; VZ-09 tabla a Disk; VZ-10 regresní testy a nasazení.

## Akceptace VZ-02
Přesný archiv původního stromu, samostatná větev, funkční navigační kostra bez předstírání hotových funkcí, dokumentace a základní test konfigurace. Před nasazením ověřit staré URL /story, /post, /test a migraci lokálních dat. Regresní případy: 22., 23., 24. a 31.12.2026.
