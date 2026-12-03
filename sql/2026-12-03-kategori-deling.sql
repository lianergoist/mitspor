-- Deling af en kategori: et link (statistik.php?del=<nøgle>), der viser
-- statistikken og turene i kategorien. Se app/category_share.php.
ALTER TABLE route_categories
  ADD COLUMN share_token varchar(64) DEFAULT NULL AFTER name,
  ADD UNIQUE KEY uq_route_categories_share_token (share_token);
