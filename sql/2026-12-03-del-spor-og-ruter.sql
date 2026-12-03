-- "Del spor og ruter": delingslinks med et filter (statistik.php?del=<nøgle>).
-- Et link viser de ture, der passer til filteret, også dem, der kommer
-- til senere. Ingen kategorier eller aktiviteter betyder alle. Ingen
-- datoer betyder hele perioden; uden date_to kommer fremtidige ture med.
-- Afløser "Del alle mine ruter" (users.all_share_token), som flyttes over
-- som links uden filter med samme nøgle, så gamle links virker videre.
-- users.all_share_token bruges ikke mere, men fjernes først senere.

CREATE TABLE route_shares (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  share_token varchar(64) NOT NULL,
  title varchar(100) DEFAULT NULL,
  route_type enum('alle','spor','rute') NOT NULL DEFAULT 'alle',
  date_from date DEFAULT NULL,
  date_to date DEFAULT NULL,
  show_stats tinyint(1) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_route_shares_token (share_token),
  KEY idx_route_shares_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE route_share_categories (
  share_id bigint(20) unsigned NOT NULL,
  category_id bigint(20) unsigned NOT NULL,
  PRIMARY KEY (share_id, category_id),
  KEY idx_route_share_categories_category (category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE route_share_activities (
  share_id bigint(20) unsigned NOT NULL,
  activity_type_id tinyint(3) unsigned NOT NULL,
  PRIMARY KEY (share_id, activity_type_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

INSERT INTO route_shares (user_id, share_token, route_type)
SELECT id, all_share_token, 'alle' FROM users WHERE all_share_token IS NOT NULL;
