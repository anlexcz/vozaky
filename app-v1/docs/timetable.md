# Timetable model (VZ-03B)

Internal read model, not the persisted JSON contract. AuthorizedCirculations::timetable applies visibility and role projection before TimetableBuilder::build. Admin mileage is computed from the same decoded snapshot. Missing or inaccessible circulation returns null. No public HTTP route yet.

Rows have build-local id and name. Greedy ordered exact-name matching reuses rows and inserts unmatched occurrences; it preserves every trip's order but does not guarantee a globally minimal row count. Columns follow source trip order, with trip_id, line and sparse cells keyed by zero-based row index. Each cell retains allowed source time, arrival, events, note, km, plus stop_index, first, last and dwell_minutes only when arrival is known. Extended times remain unchanged. Missing km is not zero. Chain merging and detailed operational display follow in VZ-03C.

Tests: timetable.php and authorized_circulations.php, CI and Windows acceptance.

## VZ-03C presentation model

The display member contains grouped columns, rows and chronological inter-trip boundaries. Explicit chain events join columns; identical boundary names share a cell with separate ordered parts, preserving all original occurrences and incoming distances. Boundaries annotate elapsed time, not inferred stationary dwell or loop geometry. Parts contain incoming/outgoing operational state and, only for authorized roles, personal state. Distances are not copied into boundaries. Extended times are preserved. Tests: chained_timetable.php and authorized_circulations.php.
