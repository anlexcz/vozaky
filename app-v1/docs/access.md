# Access policy

Guest: public circulations only; no personal events, notes or distances.
User: all circulations, personal events and notes, no distances.
Admin: all data and mutations, graphics, raw data and internal diagnostics.
Unknown permissions are denied. Roles are trusted server-side values only.
AccessPolicy is a policy primitive, not an HTTP authorization boundary.
C.1–C.4 storage services remain internal. D.2 will enforce policy and redact
responses before exposing them; D.3 will implement session/authentication interfaces.
No production credentials or test login endpoint are introduced here.
