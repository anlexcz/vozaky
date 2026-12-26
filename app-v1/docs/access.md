# Access policy

Guest: public circulations only; no personal events, notes or distances.
User: all circulations, personal events and notes, no distances.
Admin: all data and mutations, graphics, raw data and internal diagnostics.
Unknown permissions are denied. Roles are trusted server-side values only.
AuthorizedCirculations enforces visibility and allowlisted projections. Mileage and dayMileage require kilometers permission before storage access. AdminHttp and AdminApi independently reject non-admin requests. Responses are no-store. Raw storage remains outside webroot. Authentication uses read-only TramStats accounts with independent sessions. No test login endpoint.
