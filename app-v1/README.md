# Vozáky 1.0

PHP aplikace oddělená od historické statické aplikace. Webroot výhradně `public/`; konfigurace a úložiště mimo webroot. PHP 8.2+, Composer, Apache. [JSON kontrakt 1.0](https://docs.google.com/document/d/1DYDJUgbj9dPnfXNfKjfH_BHZD_fmp2vy7Fos2l8kJhs/edit).

## Stav
- VZ-02: validace, souborové úložiště, katalog, administrace, import, autentizace přes účty TramStats (read-only, nezávislé relace).
- VZ-03A: serverová agregace kilometrů za spoj, linku, řetězenou skupinu, oběh a provozní den; osobní výkon a BP; pouze admin.
- VZ-03B–F: prohlížeč a integrace dosud nejsou dokončeny.
- Produkční nasazení pouze po výslovném schválení.

## Lokální provoz
Použij existující XAMPP konfiguraci `dev/apache-local.conf`, http://vozaky.local, externí konfiguraci a úložiště. Produkční postup: `dev/production-setup.md`.

Z kořene repozitáře spusť na Windows `powershell.exe -NoProfile -ExecutionPolicy Bypass -File ".\app-v1\dev\tools\Vozaky-Acceptance.ps1"`. CI: Vozaky 1.0 a Vozaky tests. Samostatný test agregace: `php app-v1/tests/mileage.php` po instalaci Composer závislostí.

## Dokumentace
- [API](docs/admin-api.md)
- [Oprávnění](docs/access.md)
- [Kilometry](docs/mileage.md)
