# Admin API (internal contract)

AdminApi is a transport-independent controller, not an exposed HTTP endpoint.
Only a server-resolved admin identity may invoke it. GET catalog/detail; POST validate/import/update/publish/delete. Validate never writes. Update/publish/delete require the previous SHA-256 hash. New imports are private. Responses use 401/403/404/405/409/422 as applicable and no-store. JSON input limit 8 MiB is a provisional defensive limit. Before HTTP exposure enforce trusted identity per request, same-origin and CSRF protection, request size limits before parsing, and no caching. No TramStats changes.
