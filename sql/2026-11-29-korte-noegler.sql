-- Giv alle gamle, lange delingsnøgler (48 hex-tegn) en ny kort nøgle på
-- 8 tegn (a-z og 0-9), som nye nøgler (app/share_token.php).
-- Links, der er sendt med en gammel nøgle, holder op med at virke (aftalt).
-- Kun data, ingen skemaændring. Kan køres flere gange; rører kun lange nøgler.
--
-- Hvert tegn tages fra 2 tilfældige bytes (RANDOM_BYTES, kryptografisk) mod 36.
-- Skulle en ny nøgle mod forventning findes i forvejen, afviser UNIQUE-nøglen
-- opdateringen; så køres filen bare igen.

SET @a = 'abcdefghijklmnopqrstuvwxyz0123456789';

UPDATE routes SET share_token = CONCAT(
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1)),
  updated_at = updated_at
WHERE LENGTH(share_token) > 8;

UPDATE route_groups SET share_token = CONCAT(
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1)),
  updated_at = updated_at
WHERE LENGTH(share_token) > 8;

UPDATE live_events SET share_token = CONCAT(
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1)),
  updated_at = updated_at
WHERE LENGTH(share_token) > 8;

UPDATE users SET all_share_token = CONCAT(
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1),
    SUBSTRING(@a, 1 + CONV(HEX(RANDOM_BYTES(2)), 16, 10) % 36, 1)),
  updated_at = updated_at
WHERE LENGTH(all_share_token) > 8;
