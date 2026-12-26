# Admin API

AdminApi is a transport-independent controller exposed through AdminHttp and the authenticated web entry point. Only a server-resolved admin identity may invoke it.

GET actions: catalog, detail, mileage, day_mileage. POST actions: validate, import, update, publish, delete. Validate never writes. Update/publish/delete require the previous SHA-256 hash. New imports are private. Responses use no-store; unauthenticated requests return 401, non-admin requests 403. Mutations require same-origin and CSRF checks. JSON input limit 8 MiB.

Mileage: GET /?api=1&action=mileage&date=YYYY-MM-DD&line=5&order=58. Identity line is the first actual line. Missing circulation returns 404.
Day mileage: GET /?api=1&action=day_mileage&date=YYYY-MM-DD. Includes all stored circulations for that operating date, including private ones. Invalid parameters return 400; unreadable/inconsistent catalog returns 500. See [mileage](mileage.md). No TramStats writes.
