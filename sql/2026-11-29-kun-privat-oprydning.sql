-- Oprydning efter kun-privat. Køres FØRST når den nye kode er på
-- produktion (git pull), da den gamle kode bruger kolonnerne og tabellerne.

-- Likes, kommentarer og anmeldelser er fjernet.
DROP TABLE route_likes;
DROP TABLE content_reports;
DROP TABLE route_comments;

-- Synlighed, "Tillad download" og "Skjul mit navn" findes ikke mere:
-- alt er privat, alle med et link må hente GPX-filen, og navnet vises aldrig.
ALTER TABLE routes
  DROP INDEX idx_routes_public_listing,
  DROP COLUMN visibility,
  DROP COLUMN visibility_changed_at,
  DROP COLUMN allow_download,
  DROP COLUMN hide_uploader_name;

ALTER TABLE live_events
  DROP COLUMN visibility;

ALTER TABLE users
  DROP COLUMN public_route_notice_ack_at;
