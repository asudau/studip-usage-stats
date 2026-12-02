-- Courseware-Kennzahlen je Veranstaltung eines Semesters (Prototyp für die Kriterienprüfung).
-- Nur zur Auswertung auf einer Datenbankkopie: liefert Veranstaltungs-IDs, nicht für das Dashboard.
SET @semester_id := (SELECT semester_id FROM semester_data WHERE UNIX_TIMESTAMP() BETWEEN beginn AND ende LIMIT 1);
SET @interaktiv := 'test,confirm,dialog-cards,canvas,blubber,lti,download,folder';

WITH lv AS (
    SELECT s.Seminar_id AS course_id, s.Name, sd.beginn
    FROM seminare s
    JOIN semester_courses sc ON sc.course_id = s.Seminar_id AND sc.semester_id = @semester_id
    JOIN semester_data sd ON sd.semester_id = sc.semester_id
),
stud AS (
    SELECT su.Seminar_id AS course_id, su.user_id
    FROM seminar_user su JOIN lv ON lv.course_id = su.Seminar_id
    WHERE su.status IN ('autor', 'user')
),
blk AS (
    SELECT e.range_id AS course_id, b.id AS block_id, b.block_type, b.mkdate
    FROM cw_structural_elements e
    JOIN cw_containers c ON c.structural_element_id = e.id
    JOIN cw_blocks b ON b.container_id = c.id
    JOIN lv ON lv.course_id = e.range_id
    WHERE e.range_type = 'course'
)
SELECT lv.Name,
       (SELECT COUNT(*) FROM cw_units u WHERE u.range_id = lv.course_id AND u.range_type = 'course') AS lernmaterialien,
       (SELECT COUNT(*) FROM cw_structural_elements e WHERE e.range_id = lv.course_id AND e.range_type = 'course') AS seiten,
       (SELECT COUNT(*) FROM blk WHERE blk.course_id = lv.course_id) AS bloecke,
       (SELECT COUNT(*) FROM blk WHERE blk.course_id = lv.course_id AND blk.mkdate >= lv.beginn) AS bloecke_neu,
       (SELECT ROUND(100 * AVG(FIND_IN_SET(blk.block_type, @interaktiv) > 0)) FROM blk WHERE blk.course_id = lv.course_id) AS interaktiv_proz,
       (SELECT COUNT(*) FROM stud WHERE stud.course_id = lv.course_id) AS studierende,
       (SELECT COUNT(DISTINCT p.user_id) FROM blk JOIN cw_user_progresses p ON p.block_id = blk.block_id
          JOIN stud ON stud.course_id = blk.course_id AND stud.user_id = p.user_id
         WHERE blk.course_id = lv.course_id) AS stud_mit_fortschritt,
       (SELECT ROUND(100 * COUNT(*) / NULLIF((SELECT COUNT(*) FROM blk b2 WHERE b2.course_id = lv.course_id)
                                         * (SELECT COUNT(*) FROM stud s2 WHERE s2.course_id = lv.course_id), 0))
          FROM blk JOIN cw_user_progresses p ON p.block_id = blk.block_id AND p.grade >= 1
          JOIN stud ON stud.course_id = blk.course_id AND stud.user_id = p.user_id
         WHERE blk.course_id = lv.course_id) AS abdeckung_proz,
       (SELECT COUNT(*) FROM cw_tasks t JOIN cw_structural_elements e ON e.id = t.structural_element_id
         WHERE e.range_id = lv.course_id AND t.submitted = 1) AS aufgaben_eingereicht,
       (SELECT COUNT(*) FROM cw_block_comments bc JOIN blk ON blk.block_id = bc.block_id
         WHERE blk.course_id = lv.course_id) AS kommentare
FROM lv
HAVING bloecke > 0 OR lernmaterialien > 0
ORDER BY bloecke DESC;
