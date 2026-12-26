# Timetable model (VZ-03B)

Internal read model, not the persisted JSON contract. AuthorizedCirculations::timetable applies visibility and role projection before TimetableBuilder::build. Admin mileage is computed from the same decoded snapshot. Missing or inaccessible circulation returns null. No public HTTP route yet.

Rows have build-local id and name. Greedy ordered exact-name matching reuses rows and inserts unmatched occurrences; it preserves every trip's order but does not guarantee a globally minimal row count. Columns follow source trip order, with trip_id, line and sparse cells keyed by zero-based row index. Each cell retains allowed source time, arrival, events, note, km, plus stop_index, first, last and dwell_minutes only when arrival is known. Extended times remain unchanged. Missing km is not zero. Chain merging and detailed operational display follow in VZ-03C.

Tests: timetable.php and authorized_circulations.php, CI and Windows acceptance.
