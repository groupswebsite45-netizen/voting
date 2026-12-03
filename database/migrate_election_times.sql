-- ---- migrate_election_times.sql ----
-- Elections open and close at a time of day (Africa/Mogadishu). One-day elections: same start and end date.
ALTER TABLE elections
  ADD COLUMN start_time TIME NOT NULL DEFAULT '00:00:00' AFTER start_date,
  ADD COLUMN end_time   TIME NOT NULL DEFAULT '23:59:59' AFTER end_date;
