USE maxone_ota;

ALTER TABLE promos
  ADD COLUMN breakfast_rate BIGINT UNSIGNED NOT NULL DEFAULT 80000 AFTER price_per_night,
  ADD COLUMN max_adults SMALLINT UNSIGNED NOT NULL DEFAULT 6 AFTER breakfast_rate;

UPDATE promos p
JOIN settings s ON s.id=1
SET p.breakfast_rate=s.breakfast_rate;

UPDATE promos
SET max_adults=CASE
  WHEN LOWER(title) LIKE '%happiness%' OR LOWER(title) LIKE '%warmth%' THEN 2
  ELSE 6
END;
