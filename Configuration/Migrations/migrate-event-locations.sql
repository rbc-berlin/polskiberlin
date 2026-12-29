-- polski.berlin - TYPO3 Extension
-- 
-- Author: Dipl.-Inform. Michał Murawicki
-- Rights holder: Roter Ballonchen-Club e.V.
-- 
-- SPDX-License-Identifier: GPL-2.0-or-later
-- 
-- Oprogramowanie powstało w ramach projektu
-- "polski.berlin - Informacyjny portal polonijny
-- dla Polaków w Berlinie (2026)".
-- 
-- Utwór powstał w ramach zlecania przez Kancelarię
-- Senatu realizacji zadań w zakresie opieki nad
-- Polonią i Polakami za granicą w 2026 roku.
-- 
-- Projekt współfinansowany ze środków Kancelarii
-- Senatu RP za pośrednictwem Fundacji Wolność
-- i Demokracja, w ramach konkursu
-- "Senat - Polonia 2026".

-- MySQL. Po dodaniu kolumn z ext_tables.sql, przed ponownym otwarciem zapisów.
-- W jednej sesji ustaw @pb_event_pid na zweryfikowany PID folderu wydarzeń.
-- Brak PID nie modyfikuje rekordów. Sprawdź najpierw wynik SELECT.
SELECT @pb_event_pid AS event_pid, COUNT(*) AS candidates
FROM tx_polskiberlin_domain_model_eventoccurrence AS o
JOIN tx_polskiberlin_domain_model_event AS e ON e.uid = o.event AND e.pid = o.pid
WHERE @pb_event_pid > 0 AND o.pid = @pb_event_pid
  AND o.location_mode = 'inherit' AND o.place_override > 0;

UPDATE tx_polskiberlin_domain_model_eventoccurrence AS o
SET location_mode = 'catalog'
WHERE @pb_event_pid > 0 AND o.pid = @pb_event_pid
  AND o.location_mode = 'inherit' AND o.place_override > 0
  AND EXISTS (
      SELECT 1 FROM tx_polskiberlin_domain_model_event AS e
      WHERE e.uid = o.event AND e.pid = o.pid
  );

SELECT ROW_COUNT() AS migrated;
SET @pb_event_pid = NULL;
