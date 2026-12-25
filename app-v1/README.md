# Vozáky 1.0

Nová PHP aplikace, oddělená od historické statické aplikace. Webroot musí být výhradně `public/`; úložiště a konfigurace jsou mimo něj. PHP 8.2+ (lokálně XAMPP). Kontrakt: https://docs.google.com/document/d/1DYDJUgbj9dPnfXNfKjfH_BHZD_fmp2vy7Fos2l8kJhs/edit

VZ-02A: základ; VZ-02B: validátor; VZ-02C: úložiště; VZ-02D: role; VZ-02E: import. Zatím bez autentizace a importu, nenasazovat do produkce. Lokálně `php -S 127.0.0.1:8080 -t public` z app-v1. Test `php tests/smoke.php`.
