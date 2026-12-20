# Vozáky / Story – S1

Samostatná statická stránka. Prohlížeč předává kopii otevřeného JSONu do nové karty přes jednorázovou sessionStorage. Alternativně lze JSON otevřít přímo na stránce Story. Původní JSON, pracovní historie a rozpracovaný editor se nemění. Fotografie a render zůstávají v prohlížeči.

S1: zjednodušená časová osa s povinnými zastávkami a základním automatickým výběrem uzlů; jedna nebo dvě kolony, příjezdy/odjezdy, BP, hranice výkonu, změna linky, přerušení nejméně 120 minut. Výchozí pouze osobní výkon; bez značek se zobrazuje celý dostupný rozsah s upozorněním. Neplatné hranice výkonu blokují export v režimu osobního výkonu. Neznámé časy se nedopočítávají.

Bebas Neue a Inter jsou lokální podmnožiny písem s licencí OFL (FONT-LICENSES.txt). PNG má 1080 × 1920 px; přímé sdílení závisí na podpoře prohlížeče.

Další etapy: grafický vozák a kombinované šablony, inteligentnější rozložení, ruční výběr zastávek a paměť po linkách, pokročilý výřez fotografie, rozdělení přetékajících výkonů, testování skutečného mobilního sdílení.

Test modelu: `node --test story/model.test.mjs` z kořene repozitáře. Pro použití spusť statický HTTP server v kořeni (ES modules).
