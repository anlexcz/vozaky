# Mileage (VZ-03A)

Internal derived data, not a change to JSON contract 1.0. CirculationSegments iterates incoming segments once, excluding the initial zero marker. The destination trip and line own the segment, including between-trip distances. Duty and break state applies before processing destination events (end duty, start break, end break, start duty). MileageAggregator validates the source and aggregates total, personal and break distances.

Each distance bucket contains known_km, unknown_segments and complete. Null is unknown; zero is known. No intermediate rounding; presentation should display three decimal places. A known subtotal is not a complete total when unknown_segments > 0.

summarize returns total, personal, break, trips, personal_trips, break_trips, lines and groups. Trip maps are keyed by trip ID; line maps by line number. Groups partition chronological trips: consecutive same-line trips remain together, explicit chain joins the next different line, other line changes start a new group. Each group includes lines and trip_ids. Never add overlapping aggregation levels together.

summarizeDay accepts one operating date and unique validated circulations, rejecting duplicate identities or mismatched dates. Returns date, circulation_count, lines, total, personal, break. Empty day has zero circulations. AuthorizedCirculations gates both summaries before reading storage; day aggregation rejects catalog issues or missing files. Concurrent updates are not a transactional snapshot.

Tests: mileage.php, authorized_circulations.php, admin_api.php; included in CI and Windows acceptance. UI integration follows in VZ-03B–F.
