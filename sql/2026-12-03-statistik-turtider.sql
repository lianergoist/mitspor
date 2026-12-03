-- Statistik: turens starttidspunkt og tider, regnet ud fra GPX'ens
-- tidsstempler ved upload og redigering (app/gpx.php, gpx_compute_time_stats).
-- Er NULL for ruter uden tidsstempler.
-- Kør derefter "php beregn-turtider.php" én gang for de eksisterende ruter.
ALTER TABLE routes
  ADD COLUMN started_at datetime DEFAULT NULL COMMENT 'første tidsstempel i GPX, UTC' AFTER estimated_duration_seconds,
  ADD COLUMN duration_seconds int(10) unsigned DEFAULT NULL AFTER started_at,
  ADD COLUMN moving_seconds int(10) unsigned DEFAULT NULL AFTER duration_seconds,
  ADD COLUMN moving_distance_meters int(10) unsigned DEFAULT NULL AFTER moving_seconds,
  ADD KEY idx_routes_user_started (user_id, started_at);
