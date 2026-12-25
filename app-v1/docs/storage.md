# Storage layout (VZ-02C.1)

Configure an existing private storage directory outside the actual server document root.
Canonical internal layout: storage/vozaky/YYYY/MM/YYYY-MM-DD/line-order.json.
The external import/export filename remains YYMMDD-line-order.json.
StoragePaths resolves identities, not uploaded filenames; directory creation is explicit.
The configured root must be writable only by trusted service/administrative accounts.
No HTTP access or authorization is implemented here. Apache aliases and actual
document root must be verified at deployment. Catalog and atomic writes follow in C.2/C.3.
