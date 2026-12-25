# Mobilní tabla – kontrakt Tampermonkey → Vozáky
Formát mobilni-tabla-v1. Příklad: integrations/tabla/example.json.
Kořen: format, date (YYYY-MM-DD, provozní den), label, coverage (full/partial), depot (volitelné), circulations.
Oběh: id, trips v chronologickém pořadí, connections, duties, breaks, sections (poslední čtyři pole volitelná).
Spoj: id, line a order jako řetězce, kind (regular/pull_out/pull_in/transfer/loop/depot), vehicles (volitelné pole), stops.
Zastávka: id unikátní pro každý průjezd v oběhu, name, stop_id volitelně, arrival a departure HH:MM nebo null, meters číslo v metrech nebo null. První zastávka spoje meters null. Opakované průjezdy zachovat. Časy po půlnoci 24:xx a dále. Nepředpokládat nulovou vzdálenost.
Návaznost: from/to ID sousedních průjezdů mezi spoji, meters číslo nebo null. Duty/BP: from/to ID průjezdů; duty od odjezdu do příjezdu, BP od příjezdu do odjezdu, pouze střídaná BP. Sections: from/to/type (diversion/disruption).
Skript má číst dostupná data tabel, zachovat pořadí a přesnost, nabídnout stažení JSON a kopírování. Neodhadovat chybějící údaje; coverage partial při neúplném oběhu. Žádné automatické odesílání na Disk. DOM a skutečné zdroje ověřit v samostatném vlákně s aktuálním skriptem. Importér: src/importers/tabla.mjs.
