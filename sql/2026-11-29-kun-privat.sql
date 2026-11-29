-- Kun private ruter: alt kan kun ses af ejeren og dem med et link.
-- Køres FØR eller samtidig med git pull af branchen kun-privat.

-- Grupper får deres egen delingsnøgle (som routes.share_token).
ALTER TABLE route_groups
  ADD COLUMN share_token varchar(64) DEFAULT NULL AFTER description,
  ADD UNIQUE KEY uq_route_groups_share_token (share_token);

-- Alle offentlige ruter, spor og livesendinger bliver private.
-- Gamle links uden nøgle holder op med at virke (aftalt).
UPDATE routes      SET visibility = 'private', visibility_changed_at = NOW() WHERE visibility = 'public';
UPDATE live_events SET visibility = 'private' WHERE visibility = 'public';
