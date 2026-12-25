# Validation API

After Composer installation, load vendor/autoload.php and call
`(new Vozaky\Validator())->validate($rawJson)`.

The result contains valid (boolean), status (valid/warning/invalid), identity
(null on invalid), errors, warnings, error_count and warning_count.
Diagnostics contain severity, code, path (JSON Pointer; empty string is root),
message (Czech), and optional detail (original library diagnostic).
Counts describe returned diagnostics, not all possible problems.
Structural, chronological and operational errors stop subsequent layers;
duty and distance diagnostics may coexist. No data are repaired or persisted.
Warnings do not block import. Storage identity collisions are checked in VZ-02C.
Render all diagnostics as text, never raw HTML.
