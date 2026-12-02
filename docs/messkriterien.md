# Messkriterien für Nutzung und Nutzungsumfang je Werkzeug

Arbeitsstand 02.12.2026. Grundlage ist das Schema von Stud.IP 6.1. Alle Tabellen und Spalten sind
im Code geprüft. **Alle Kernwerkzeuge sind abgestimmt** (28.11.–02.12.2026). Offen sind nur Plugins.

## 1. Gemeinsamer Rahmen

Der Rahmen ist am Beispiel Courseware entstanden (28.11.2026) und gilt für alle Werkzeuge.
Abweichungen einzelner Werkzeuge stehen in der Übersicht unten und im jeweiligen Abschnitt.

### Angebot und Nutzung getrennt

Was Lehrende anbieten und was Studierende damit tun, wird getrennt gemessen. Sonst sieht ein
Werkzeug „ungenutzt“ aus, nur weil das Angebot keine Beteiligung vorsieht.

| Stufe | Seite | Bedeutung |
|---|---|---|
| A aktiviert | Angebot | Reiter ist eingeschaltet (`tools_activated`, umgesetzt) |
| B bereitgestellt | Angebot | Lehrende haben Inhalte angelegt |
| B+ aktivierend | Angebot | das Angebot enthält Elemente, bei denen Studierende selbst etwas tun |
| C1 erreicht | Nutzung | mindestens ein Studierender hat es genutzt |
| C2 in der Breite erreicht | Nutzung | mindestens 50 % der Studierenden haben es genutzt |
| D intensiv | Nutzung | viele Studierende nutzen viel davon (je Werkzeug zu definieren) |

### Übersicht je Werkzeug

| Werkzeug | Art | B+ | C2 | D |
|---|---|---|---|---|
| Courseware | Angebot + Nutzung | aktivierende Elemente | 50 % erreicht | je Lernmaterial 50 % sehen 50 % |
| Aufgaben (je Blattart) | Angebot + Nutzung | offene Aufgaben | 50 % abgegeben | ab 3 Blättern 50 % bearbeiten 50 %; nicht für Klausuren |
| Forum | Angebot + Nutzung | Diskussionsimpulse | 50 % lesen oder schreiben | ab 3 Diskussionen 50 % lesen 50 % oder 25 % schreiben |
| Dateien | Angebot + Nutzung | Abgabe- oder Gruppenordner | entfällt | entfällt |
| Wiki | Angebot + Nutzung | Gruppenseiten | 50 % schreiben | 50 % schreiben in 3 Wochen |
| Blubber | Angebot + Nutzung | entfällt | **25 %** schreiben | **25 %** schreiben in 3 Wochen |
| LTI-Tools | Angebot + Nutzung (oft „nicht messbar“) | entfällt | 50 % | ab 3 bewertenden Einbindungen 50/50 |
| ILIAS | Angebot + Nutzung (oft „nicht messbar“) | entfällt | 50 % | ab 3 ILIAS-Leistungen 50/50 |
| Feedback | Angebot + Nutzung | entfällt | **25 %** zurückgemeldet | ab 3 Elementen **25 %** zu 50 % |
| Terminvergabe | Angebot + Nutzung | entfällt | **5 Personen** (absolut) | **20 Buchungen** (absolut) |
| Ablaufplan | reines Angebot | B+ / B++ = Planungstiefe | – | – |
| Informationen | reines Angebot | – | – | – |
| Gradebook | Werkzeug der Lehrenden | B+ / B++ = Bewertungstiefe | – | – |
| Teilnehmende | Gruppen-Kennzahlen statt Stufen | – | – | – |

### Umfangsmaße

Zu den Stufen kommen Zahlen, die zeigen, wie stark genutzt wird. Im Dashboard erscheinen sie als
Verteilung über die Veranstaltungen (Klassen wie 0–25 %, 25–50 % …), nicht nur als Mittelwert.

### Grundsätze

- **Nur Messbares für die Nutzung:** Elemente, deren Nutzung Stud.IP nicht speichert, zählen beim
  Angebot, aber nicht bei der Nutzung. Hat ein Angebot nur solche Elemente, steht dort
  „nicht messbar“ statt 0 %, und es fällt aus der Verteilung heraus.
- **Nutzung nur dort, wo sie möglich ist:** Quoten wie „Anteil der Studierenden, die kommentiert
  haben“ nur für Angebote ausweisen, in denen die Funktion eingeschaltet ist.
- **Verhalten von Lehrenden zurückhaltend:** Kennzahlen, die freiwillige Betreuung durch Lehrende
  bewerten (z. B. Antwortquote und Antwortzeit im Forum), werden nicht erfasst. Erfasst wird nur,
  was zum Kern eines Werkzeugs gehört, etwa Korrektur und Feedback bei Übungsblättern, und auch das
  nur als Verteilung über viele Veranstaltungen.
- **Keine Unterscheidung „neu im Semester / übernommen“:** Beim Kopieren einer Veranstaltung
  bekommen Inhalte das Kopierdatum, die Unterscheidung wäre unzuverlässig.

### Rollen und Zeitraum

- **Lehrende** = `seminar_user.status` in (`dozent`, `tutor`), **Studierende** = (`autor`, `user`),
  jeweils nach heutigem Stand. Ausgetragene Studierende zählen nicht mehr.
- **Zeitraum** für Aktivität: Vorlesungsbeginn bis Vorlesungsende plus 4 Wochen (Prüfungsphase).

### Datenschutz

- Berechnet wird je Veranstaltung, gespeichert werden nur Verteilungen: Anteil der Veranstaltungen
  je Stufe, Klassen und Median der Umfangsmaße, je Semester × Typ × Fakultät.
- Keine Veranstaltungs- oder Personen-IDs in den Statistiktabellen.
- Mindestgröße 5 Veranstaltungen je Zelle. Quoten über Studierende nur für Veranstaltungen mit
  mindestens 5 Studierenden.

## 2. Werkzeuge

### Dateien (`CoreDocuments`) – abgestimmt am 01.12.2026

Tabellen: `folders` (`range_id`, `range_type = 'course'`, `folder_type`, `parent_id`),
`file_refs` (`folder_id`, `user_id`, `downloads`, `content_terms_of_use_id`, `mkdate`),
`files` (`filetype`, `mime_type`, `size`, `metadata.url` bei Links), `content_terms_of_use_entries`.

#### Hintergrund aus dem Code

- **Ordnertypen:** Standard, Hausarbeit (`HomeworkFolder`), Thema (`CourseTopicFolder`), Sitzung
  (`CourseDateFolder`), Gruppe (`CourseGroupFolder`), zeitgesteuert (`TimedFolder`), Material,
  öffentlich, mit Zugangsbeschränkung. Beim Aktivieren entsteht nur der leere Hauptordner.
- **Dateiarten** (`files.filetype`): hochgeladene Datei, Link (`URLFile`), Bibliothek (`LibraryFile`).
- **Hochladen:** In normalen Ordnern dürfen Studierende standardmäßig hochladen
  (`StandardFolder::isWritable` ab `autor`); das ist keine Entscheidung der Lehrenden.
- **Downloads:** nur ein Gesamtzähler je Datei, ohne Person und Zeitpunkt
  (`FileRef::incrementDownloadCounter`). Nicht gezählt: Downloads der hochladenden Person und
  Downloads in Hausarbeitsordnern.

#### Stufen

| Stufe | Kriterium |
|---|---|
| B bereitgestellt | mindestens eine Datei oder ein Link von Lehrenden, in beliebigem Ordner (auch zeitgesteuert oder ausgeblendet, auch aus der Bibliothek) |
| B+ mit Abgabe- oder Gruppenordnern | mindestens ein Hausarbeits- oder Gruppenordner |
| C1 erreicht | Downloads > 0 **oder** mindestens eine Datei von Studierenden |
| C2, D | entfallen: Breite und Tiefe der Download-Nutzung sind nicht messbar |

Zusätzlich als Angebotskennzahl **strukturierte Ablage:** Themen-, Sitzungs- oder zeitgesteuerte
Ordner werden genutzt.

#### Umfangsmaße

**Uploads von Studierenden** (nur Veranstaltungen mit mindestens 5 Studierenden)
- Abgabequote in Hausarbeitsordnern: Studierende mit mindestens einer Datei dort ÷ Studierende
  (nur Veranstaltungen mit Hausarbeitsordner)
- Gruppenordner genutzt: Gruppenordner mit mindestens einer Datei von Studierenden ÷ Gruppenordner
- Uploads in sonstige Ordner: Studierende mit mindestens einem Upload dort ÷ Studierende

**Inhaltsmenge**
- Dateien (von Lehrenden / von Studierenden), Links getrennt, Speichermenge in MB (nur Lehrende), Ordner
- Größenklassen nach Zahl der Dateien von Lehrenden, z. B. 1–5 / 6–20 / 21–100 / über 100
  (an echten Daten festlegen)

**Dateiarten** (Dateien von Lehrenden, über `mime_type`)
- Gruppen: Text-Dokumente, Präsentationen, Tabellen, Bilder, Video, Audio, Archive, Sonstige
- je Veranstaltung vorkommende Gruppen; über alle: Veranstaltungen mit z. B. Video, Anteil je Gruppe

**Link-Ziele**
- Domain der Zieladresse, bekannte Dienste zusammengefasst (Videoplattformen inkl. Opencast,
  Videokonferenz, Cloud-Speicher, Bibliothek/Verlage, sonstige)
- Nur die Domain speichern, nie die vollständige Adresse; Domains erst ab 5 Veranstaltungen
  ausweisen, sonst „sonstige“

**Zeitliche Verteilung**
- Aktive Wochen: Wochen der Vorlesungszeit mit mindestens einer neuen Datei von Lehrenden
- Semesterbegleitend (ja/nein): neue Dateien in mindestens 3 verschiedenen Wochen

**Nutzungsbedingungen**
- Verteilung der Nutzungsbedingungen über die Dateien von Lehrenden (selbst verfasst, freie
  Lizenz, § 60a, ungeklärt …), auch je Fakultät und Typ (mit der üblichen Mindestgröße)

#### Grenzen der Messung

- Downloads nur als Gesamtzähler, über alle Semester hinweg; nur für das Ja/Nein in C1 verwendet.
- Kopierte Dateien gelten als Dateien der Lehrenden.
- Externe Videos (z. B. Opencast) erscheinen höchstens als Link: Hinweis im Dashboard.
- Gelöschte Dateien fehlen.
- Dateien, die Courseware-Blöcke anzeigen, zählen auch hier.
- Rollen nach heutigem Stand.

### Forum (`CoreForum`, neues Forum ab 6.1) – abgestimmt am 28.11.2026

Tabellen: `forum_categories`, `forum_topics` (ohne Ersteller), `forum_topics_issues` (Verknüpfung
mit Ablaufplan-Themen), `forum_discussions` (`user_id`, `type_id`, `sticky`, `closed_at`,
`view_count`), `forum_discussion_types`, `forum_postings` (`user_id`, `parent_id`, `anonymous`,
`mkdate`), `forum_posting_reads` (`user_id`, `discussion_id`, `read_index`, `chdate`),
`forum_posting_reactions`, `forum_subscriptions`.

#### Hintergrund aus dem Code

- Ebenen: Kategorie (optional) → Thema → Diskussion (mit optionalem Typ: Fragen, Organisation,
  Vorstellung, Aufgaben, Ideen, Regeln) → Beiträge (auch anonym; die Person ist trotzdem gespeichert).
- **Gelesen:** Beim Öffnen einer Diskussion wird je Person gespeichert, bis zu welchem Beitrag sie
  gelesen hat (`forum_posting_reads`), nur der letzte Stand, keine Besuchshistorie.
- **Automatische Themen:** Ablaufplan-Themen können mit dem Forum verknüpft werden und erzeugen dann
  ein Forum-Thema (`CourseTopic::connectWithForumThread`).
- **Wer was anlegt:** Kategorien und Themen über „Thema anlegen“ nur Lehrende (Moderationsrecht);
  beim Eröffnen einer Diskussion kann aber jede Person ein neues Thema eintippen. Themen speichern
  keine Ersteller.

#### Stufen

| Stufe | Kriterium |
|---|---|
| B bereitgestellt | Lehrende haben mindestens eine Diskussion eröffnet, eine Kategorie angelegt oder ein Thema von Hand angelegt (nicht aus dem Ablaufplan, und dessen erste Diskussion stammt von Lehrenden oder es hat keine) |
| B+ mit Diskussionsimpulsen | Lehrende haben mindestens eine Diskussion vom Typ Fragen, Aufgaben, Ideen oder Vorstellung eröffnet |
| C1 erreicht | mindestens ein Studierender hat eine Diskussion gelesen oder etwas geschrieben |
| C2 in der Breite erreicht | mindestens 50 % der Studierenden haben gelesen oder geschrieben |
| D intensiv | ab 3 Diskussionen: mindestens 50 % der Studierenden haben je mindestens 50 % der Diskussionen geöffnet, **oder** mindestens 25 % der Studierenden haben geschrieben |

Zusätzlich:
- **Schreibend genutzt:** mindestens ein Beitrag von Studierenden. Im Dashboard „nur mitgelesen“
  (C1 ohne Schreiben) und „Studierende schreiben“ unterscheiden.
- **Von Studierenden selbst genutzt:** C1 ohne B, eigene Gruppe im Dashboard.
- **Impuls funktioniert:** Lehrende haben eine Diskussion eröffnet, auf die Studierende geantwortet haben.

#### Umfangsmaße

**Inhaltsmenge**
- Diskussionen und Beiträge, jeweils von Lehrenden und von Studierenden
- Beiträge je Diskussion (Median)
- Verteilung der Diskussionstypen inkl. „ohne Typ“
- Kategorien und von Hand angelegte Themen
- Größenklassen nach Zahl der Beiträge, z. B. 1–10 / 11–50 / 51–200 / über 200 (an echten Daten festlegen)

**Beteiligung** (nur Veranstaltungen mit mindestens 5 Studierenden)
- Schreibquote: Studierende mit mindestens einem Beitrag ÷ Studierende
- Reaktionen von Studierenden und Anteil der Studierenden mit mindestens einer Reaktion
- Anteil der Studierenden mit einem Abonnement (Forum, Thema oder Diskussion)

**Dialog**
- Antwortquote: Diskussionen mit mindestens einer Antwort von einer anderen Person ÷ Diskussionen
- Austausch unter Studierenden: Diskussionen mit mindestens zwei verschiedenen schreibenden Studierenden
- Bewusst nicht erfasst: Betreuungsquote und Antwortzeit der Lehrenden (zu heikel)

**Zeitliche Verteilung**
- Aktive Wochen: Wochen mit mindestens einem neuen Beitrag
- Semesterbegleitend (ja/nein): Beiträge in mindestens 3 verschiedenen Wochen der Vorlesungszeit
  plus 4 Wochen Prüfungsphase. Lesen zählt hier nicht (keine Besuchshistorie).

**Verknüpfung mit dem Ablaufplan**
- Anteil der Veranstaltungen, deren Forum Themen aus dem Ablaufplan enthält
- Anteil dieser Themen, in denen mindestens eine Diskussion entstanden ist

#### Grenzen der Messung

- Aufrufzähler (`view_count`) wird nicht verwendet: ohne Person, inklusive Lehrende und Mehrfachaufrufe.
- „Gelesen“ heißt geöffnet.
- Ersteller von Themen nur indirekt erschlossen.
- Migration aus dem alten Forum (bis 6.0): beim Umsetzen prüfen, ob die Zeitpunkte erhalten sind.
- Gelöschte Beiträge und Personen fehlen; Rollen nach heutigem Stand.

### Wiki (`CoreWiki`) – abgestimmt am 01.12.2026

Tabellen: `wiki_pages` (`name`, `content`, `parent_id`, `read_permission`, `write_permission`,
`user_id` = letzte bearbeitende Person, `mkdate`, `chdate`), `wiki_versions` (`page_id`, `user_id`,
`mkdate`; vorige Stände). Kurs-Konfiguration `WIKI_CREATE_PERMISSION` (Standard `all`).

#### Hintergrund aus dem Code

- **Versionen** (`WikiPage::createVersion`): Beim Speichern wird der vorige Stand als Version
  abgelegt, aber nur bei Wechsel der Person oder wenn die letzte Änderung über 30 Minuten her ist.
  Gezählt werden damit Bearbeitungssitzungen. Alle Bearbeitungen einer Seite = Versionen + aktueller Stand.
- **Platzhalter:** Links auf nicht vorhandene Seiten erzeugen leere Seiten.
- **Rechte:** je Seite Lesen und Schreiben für alle, Tutor/innen, Lehrende oder eine Gruppe.
  **Standard ist „alle“**, Studierende dürfen also von vornherein mitschreiben.
- **Lesen wird nicht gespeichert.**

#### Stufen

| Stufe | Kriterium |
|---|---|
| B bereitgestellt | Lehrende haben mindestens eine Seite mit mindestens 200 Zeichen Text (ohne Formatierung) angelegt oder bearbeitet |
| B+ mit Gruppenseiten | mindestens eine Seite mit Schreibrecht für eine Teilnehmendengruppe |
| C1 erreicht | mindestens ein Studierender hat eine Seite angelegt oder bearbeitet |
| C2 in der Breite erreicht | mindestens 50 % der Studierenden haben mindestens eine Seite bearbeitet |
| D intensiv | mindestens 50 % der Studierenden haben in mindestens 3 verschiedenen Wochen bearbeitet |

Zusätzlich:
- **Rechteprofil:** offen (nur Standardrechte), als Lehrtext (mindestens eine Seite nur für
  Lehrende beschreibbar, keine Gruppenseiten), mit Gruppenseiten.
- **Von Studierenden selbst genutzt:** C1 ohne B.
- B ohne C1 im Dashboard als „bereitgestellt, Lesen nicht messbar“ beschriften, nicht als „ungenutzt“.

#### Umfangsmaße

**Inhaltsmenge**
- Seiten mit Inhalt (mindestens 200 Zeichen), leere Platzhalter getrennt
- Textumfang in Zeichen ohne Formatierung
- Seiten nach Beteiligung über alle Bearbeitungen: nur Lehrende / nur Studierende / gemeinsam
- Seiten mit Unterseiten (Gliederung)
- Größenklassen nach Zahl der Seiten, z. B. 1 / 2–5 / 6–20 / über 20 (an echten Daten festlegen)

**Beteiligung und Zusammenarbeit** (nur Veranstaltungen mit mindestens 5 Studierenden)
- Schreibquote: Studierende mit mindestens einer Bearbeitung ÷ Studierende
- Bearbeitungen je schreibender Person (Median)
- Personen je Seite (Median der verschiedenen Bearbeitenden)
- Gruppenseiten genutzt: Gruppenseiten mit mindestens einer Bearbeitung durch ein Gruppenmitglied
  ÷ Gruppenseiten (nur bei B+)

**Zeitliche Verteilung**
- Aktive Wochen: Wochen der Vorlesungszeit plus 4 Wochen mit mindestens einer Bearbeitung
- Semesterbegleitend (ja/nein): Bearbeitungen in mindestens 3 verschiedenen Wochen

#### Grenzen der Messung

- Lesen ist nicht messbar.
- Bearbeitungen sind Sitzungen (30-Minuten-Bündelung derselben Person).
- Gelöschte Seiten fehlen samt Versionen.
- Kopierte Wikis: beim Umsetzen prüfen, welche Bearbeitenden mitkopiert werden; Personen ohne
  Rolle in der Veranstaltung zählen weder als Lehrende noch als Studierende.
- Rollen nach heutigem Stand.

### Courseware (`CoursewareModule`) – abgestimmt am 28.11.2026

Tabellen: `cw_units` (Lernmaterialien), `cw_structural_elements` (Seiten, `range_type = 'course'`,
Baum über `parent_id`), `cw_containers` (Abschnitte), `cw_blocks` (`block_type`, `payload`,
`commentable`), `cw_user_progresses` (`user_id`, `block_id`, `grade`, `mkdate`),
`cw_task_groups` / `cw_tasks` (`solver_id`, `submitted`, `feedback_id`), `cw_task_feedbacks`,
`cw_peer_reviews`, `cw_block_comments`, `cw_structural_element_comments`, `cw_block_feedbacks`,
`cw_structural_element_feedbacks`, `cw_user_data_fields`.
Prototyp-Abfrage (noch Stand vor der Abstimmung): `docs/sql/courseware_je_veranstaltung.sql`.

#### Hintergrund aus dem Code

- **Fortschritt heißt „angesehen“:** Ein Fortschrittseintrag entsteht, sobald ein Block auf dem
  Bildschirm erscheint, und bekommt sofort `grade = 1` (`CoursewareDefaultBlock.vue`). Echte
  Handlungen stecken nur hinter `test` (gelöst), `confirm` (bestätigt) und `download`
  (heruntergeladen). Fortschritt misst also Reichweite, nicht Lernerfolg.
  `cw_user_progresses.mkdate` ist der Zeitpunkt des ersten Ansehens.
- **Neues Lernmaterial ist leer:** Beim Anlegen entstehen eine Seite und ein leerer Abschnitt,
  aber kein Block (`UnitsCreate.php`). Mit der Vorlage „Themen“ kommt je Thema eine leere
  Unterseite dazu.
- **Courseware-Aufgaben** hängen an Seiten, nicht an Blöcken, und sind eine eigene Nutzungsform
  (z. B. Portfolio).

#### Elementgruppen

| Gruppe | Blocktypen |
|---|---|
| Aktivierend | `test`, `canvas`, `blubber`, `lti`; `folder` nur als Hausaufgabenordner (`payload.folder-type`); `audio` nur mit `payload.recorder_enabled`; `iframe` nur mit `payload.submit_user_id`; dazu Courseware-Aufgaben |
| Leicht aktivierend | `confirm`, `dialog-cards`, `before-after`, `image-map` |
| Nicht aktivierend | alle übrigen (Text, Überschrift, Video, Audio ohne Aufnahme, Galerie, Download, Dokument …); `error` gar nicht zählen |
| Unbekannt | Blocktypen aus Plugins: zählen als nicht aktivierend, im Dashboard als Liste ausweisen |

#### Stufen

| Stufe | Kriterium |
|---|---|
| B bereitgestellt | mindestens ein Block (außer `error`) in einer Seite der Veranstaltung |
| B+ aktivierend | mindestens ein aktivierendes Element (Gruppe „Aktivierend“) |
| C1 erreicht | mindestens ein Studierender hat mindestens einen Block angesehen |
| C2 in der Breite erreicht | mindestens 50 % der Studierenden haben mindestens einen Block angesehen |
| D intensiv | in mindestens einem Lernmaterial haben mindestens 50 % der Studierenden jeweils mindestens 50 % von dessen Blöcken angesehen |

Zusätzlich als Angebotskennzahl: **mit leicht aktivierenden Elementen** (mindestens eins aus der Gruppe).

#### Umfangsmaße

**Inhaltsmenge**
- Lernmaterialien, Seiten (ohne leere Startseite), Blöcke gesamt und je Elementgruppe,
  Medienanteil (Video, Audio, Bilder)
- **Größenklassen:** Anzahl Veranstaltungen je Klasse, z. B. Seiten 1–2 / 3–10 / 11–30 / über 30.
  Grenzen an echten Daten festlegen.
- **Gestaltungstypen:** z. B. Materialablage, Skript, multimediales Lernmodul, interaktives
  Lernmodul, Aufgaben/Portfolio, Kurzinfo. Typen per Clusterverfahren auf einer Kopie der
  Produktivdaten finden, dann als feste Regeln umsetzen und je Semester zählen. *Wartet auf die
  Datenbankkopie.*

**Reichweite und Abdeckung** (nur Veranstaltungen mit mindestens 5 Studierenden)
- Reichweite = Studierende mit mindestens einem angesehenen Block ÷ Studierende
- Abdeckung = angesehene Blöcke ÷ Blöcke, je Studierender und Lernmaterial; je Veranstaltung der
  Median, maßgeblich ist das Lernmaterial mit der höchsten Abdeckung

**Nutzung aktivierender Elemente** (nur für Coursewares mit B+)
- Beteiligung = Anteil der Studierenden, die mindestens ein messbares aktivierendes Element genutzt
  haben. Messbar und gezählt: Test gelöst, Leinwand gezeichnet/hochgeladen, Datei im
  Hausaufgabenordner, Audioaufnahme hochgeladen, Blubber-Beitrag, Courseware-Aufgabe eingereicht,
  Bestätigung angeklickt, LTI-Bewertung zurückgemeldet.
- Nicht messbar und nicht gezählt: iFrame, LTI ohne Bewertung, Lernkarten, Bildvergleich,
  verweissensitive Grafik. Nur nicht messbare Elemente: „nicht messbar“ statt 0 %.
- Courseware-Aufgaben: verteilte Aufgaben, Einreichungsquote, Peer Reviews, Anteil mit Feedback
  der Lehrenden.

**Bestätigungsblöcke** (eigene Kennzahlen)
- Verbreitung: Anteil der bereitgestellten Coursewares mit mindestens einem Bestätigungsblock
- Menge: Bestätigungsblöcke je Courseware, die ihn nutzt
- Bestätigungsquote: angeklickte Bestätigungen ÷ mögliche (Bestätigungsblöcke × Studierende)

**Wiederkehrende Nutzung**
- Aktive Wochen je Studierender = Wochen mit erstmals angesehenen Blöcken, im Zeitraum
  Vorlesungsbeginn bis Vorlesungsende + 4 Wochen
- Wiederkehrend genutzt (ja/nein): die Hälfte der Studierenden mit Fortschritt war in mindestens
  3 verschiedenen Wochen aktiv
- Einschränkung: Gemessen wird nur das erste Ansehen, also „schrittweise erschlossen“, nicht
  „regelmäßig wiederholt“.

**Austausch**
- Angebot: Anteil der Coursewares mit erlaubten Kommentaren (`commentable`)
- Nutzung (nur wo erlaubt): Kommentare und Feedbacks von Studierenden, Anteil der Studierenden mit
  mindestens einem Kommentar oder Feedback
- Kommentare von Lehrenden als Hinweis auf echten Dialog

#### Grenzen der Messung

- **Sichtbarkeit:** Seiten und Lernmaterialien, die für Studierende ganz unsichtbar sind (nie
  sichtbar, Freigabe in der Zukunft), werden bei Abdeckung und D ausgeklammert.
  Gruppenbeschränkungen werden ignoriert.
- **Seitenvorlagen:** Blöcke aus Vorlagen (`cw_templates`) sind nicht von selbst angelegten zu
  unterscheiden. Hinnehmen, beobachten, wie oft Vorlagen genutzt werden.
- **Rollen nach heutigem Stand,** siehe Rahmen.
- **Arbeitsplätze** (`range_type = 'user'`) gehören zu keiner Veranstaltung und bleiben außen vor.

### Aufgaben (`VipsModule`) – abgestimmt am 28.11.2026

Tabellen: `etask_assignments` (`type`, `range_type = 'course'`, `start`, `end`, `active`,
`block_id`, `options` mit `released` und `use_groups`), `etask_blocks` (`visible`),
`etask_tests`, `etask_test_tasks`, `etask_tasks` (`type`), `etask_responses` (`user_id`, `task_id`,
`state`, `points`, `grader_id`, `feedback`, `commented_solution`), `etask_assignment_attempts`,
`etask_group_members` (`start`, `end`). Einbindung in Courseware: `cw_blocks` mit
`block_type = 'test'` und `payload.assignment`.

#### Hintergrund aus dem Code

- **Blattarten:** Übung (`practice`), Selbsttest (`selftest`), Klausur (`exam`).
- **Aufgabentypen:** automatisch auswertbar sind Single Choice, Multiple Choice, Matrix-Auswahl,
  Zuordnung, Reihenfolge und Lückentext; Kurzantwort (`TextLineTask`) nur bei eindeutiger Antwort;
  Freitext (`TextTask`, optional mit Datei-Upload) wird manuell korrigiert.
- **Lösungen:** `state = 1` heißt korrigiert (automatisch bei eindeutiger Auswertung oder von Hand);
  `grader_id` ist bei Handkorrektur gesetzt.
- **Freigabe** (`options.released`): 0 nichts, 1 Punkte, 2 Kommentare, 3 Korrekturen, 4 Musterlösung.
- **Neue Blätter sind leer:** ohne Aufgaben.

#### Stufen (je Blattart getrennt, zusammengefasst als höchste Stufe über alle Arten)

| Stufe | Kriterium |
|---|---|
| B bereitgestellt | mindestens ein Blatt mit mindestens einer Aufgabe, das zugänglich war oder ist: `active = 1`, Start erreicht, nicht in einem für Studierende ausgeblendeten Block |
| B+ mit offenen Aufgaben | mindestens ein bereitgestelltes Blatt mit einer Freitext-Aufgabe (Kurzantwort zählt nicht) |
| C1 erreicht | mindestens ein Studierender hat mindestens eine Lösung abgegeben; bei Gruppenabgaben zählen alle Gruppenmitglieder; begonnene Versuche ohne Lösung zählen nicht |
| C2 in der Breite erreicht | mindestens 50 % der Studierenden haben mindestens eine Lösung abgegeben; bei Klausuren als „Teilnahmequote“ beschriftet |
| D intensiv | mindestens 50 % der Studierenden haben je mindestens 50 % der Blätter dieser Art bearbeitet; nur ab 3 Blättern; nicht für Klausuren |

Zusätzlich das **Aufgabenprofil** je Veranstaltung: nur automatisch auswertbar, gemischt oder nur offen.

#### Umfangsmaße

**Inhaltsmenge** (je Blattart)
- Blätter, Aufgaben gesamt und je Blatt, Verteilung der Aufgabentypen
- Größenklassen nach Zahl der Blätter, z. B. 1–2 / 3–5 / 6–10 / über 10 (Grenzen an echten Daten festlegen)
- über alle Veranstaltungen: in wie vielen Veranstaltungen kommt welcher Aufgabentyp vor

**Beteiligung** (je Blattart, nur Veranstaltungen mit mindestens 5 Studierenden)
- Bearbeitungsquote je Blatt, je Veranstaltung der Median über die Blätter
- Vollständigkeit: bearbeitete Aufgaben ÷ Aufgaben des Blatts, je abgebender Person
- Durchhaltequote (Übung, Selbsttest, ab 3 Blättern): Bearbeitungsquote der letzten Blätter ÷
  Bearbeitungsquote der ersten

**Korrektur und Feedback** (Lösungen zu offenen Aufgaben)
- Korrekturquote: als korrigiert markierte Lösungen ÷ alle Lösungen zu offenen Aufgaben
- Feedbackquote: korrigierte Lösungen mit `feedback` oder `commented_solution` ÷ korrigierte
- Korrekturdauer wird bewusst nicht erfasst (kein eigener Korrekturzeitpunkt gespeichert)
- Bewusst behalten (entschieden 28.11.2026): Korrektur und Feedback gehören bei Übungsblättern zum
  Kern des Werkzeugs, anders als die Betreuungsquote im Forum.

**Freigabe der Ergebnisse** (beendete Übungsblätter)
- Anzahl Blätter je Freigabestufe 0–4, z. B. „bei x % der Übungsblätter gibt es eine Musterlösung“

**Gruppenarbeit und Einbindung**
- Anteil der Übungsblätter mit Gruppenabgabe (`options.use_groups`), Veranstaltungen mit Übungsgruppen
- Anteil der Blätter, die über einen Test-Block in Courseware eingebunden sind

**Zeitliche Verteilung** (Angebot)
- Semesterbegleitend (ja/nein): Blätter starten in mindestens 3 verschiedenen Wochen der Vorlesungszeit
- Aktive Wochen: Wochen, in denen mindestens ein Blatt läuft

#### Grenzen der Messung

- Sichtbarkeit von Blöcken nur nach heutigem Stand.
- Kopierte Blätter: keine besondere Behandlung (keine Unterscheidung neu/übernommen).
- Blätter im persönlichen Bereich (`range_type = 'user'`) bleiben außen vor.
- Gelöschte Personen: deren Lösungen fehlen, Quoten alter Semester können leicht sinken.
- Rollen nach heutigem Stand.
- Klausuren außerhalb von Stud.IP sind nicht sichtbar: Hinweis im Dashboard.

### Blubber – abgestimmt am 02.12.2026

Tabellen: `blubber_threads` (`context_type = 'course'`, `context_id`, `user_id`, `content`,
`display_class`, `metadata.statusgruppe_id`, `external_contact`), `blubber_comments` (`user_id`,
`external_contact`, `mkdate`), `blubber_threads_followstates`, `blubber_mentions`, `blubber_tags`.

#### Hintergrund aus dem Code

- **Standard-Thread:** wird automatisch angelegt, sobald jemand Blubber in der Veranstaltung
  öffnet (`BlubberThread::findByContext`), ohne Inhalt (`content IS NULL`, `display_class IS NULL`);
  als Ersteller steht die erste öffnende Person.
- **Eigene Threads:** mit Anfangstext (`content`), von Lehrenden oder Studierenden.
- **Gruppen-Chats:** `display_class = 'BlubberStatusgruppeThread'`, von Lehrenden in der
  Gruppenverwaltung eingeschaltet (`Statusgruppen::updateBlubber`).
- **Nachrichten** = `blubber_comments` plus Anfangstexte eigener Threads.
- **Lesen** ist nicht messbar (nur allgemeiner Besuchszeitpunkt der Veranstaltung).

#### Stufen

| Stufe | Kriterium |
|---|---|
| B bereitgestellt | Lehrende haben mindestens eine Nachricht geschrieben oder einen eigenen Thread eröffnet |
| B+ | **entfällt:** Blubber ist von Natur aus dialogisch, die Absicht einer Nachricht ist nicht erkennbar |
| C1 erreicht | mindestens ein Studierender hat eine Nachricht geschrieben oder einen Thread eröffnet |
| C2 in der Breite erreicht | mindestens **25 %** der Studierenden haben geschrieben |
| D intensiv | mindestens **25 %** der Studierenden haben in mindestens 3 verschiedenen Wochen geschrieben |

Abweichung vom Rahmen: 25 % statt 50 %, weil in einem Chat selten mehr als ein Viertel schreibt
und kein messbares Lesen die Breite auffängt.

Zusätzlich:
- **Von Studierenden selbst genutzt:** C1 ohne B.
- B ohne C1 als „bereitgestellt, Lesen nicht messbar“ beschriften.
- Zusatzkennzahlen zum Angebot: Gruppen-Chats eingerichtet; Lehrende haben eigene Threads eröffnet.

#### Umfangsmaße

**Inhaltsmenge**
- Nachrichten (Lehrende / Studierende), eigene Threads (eröffnet von Lehrenden / Studierenden)
- Größenklassen nach Zahl der Nachrichten, z. B. 1–10 / 11–50 / 51–200 / über 200 (an echten Daten festlegen)

**Beteiligung** (nur Veranstaltungen mit mindestens 5 Studierenden)
- Schreibquote: Studierende mit mindestens einer Nachricht ÷ Studierende
- Nachrichten je schreibender Person (Median)

**Dialog**
- Impuls funktioniert: nach einer Nachricht von Lehrenden antwortet im selben Thread mindestens ein Studierender
- Austausch unter Studierenden: Threads mit Nachrichten von mindestens zwei verschiedenen Studierenden

**Gruppen-Chats**
- Anzahl eingerichteter Gruppen-Chats und Anteil davon mit mindestens einer Nachricht

**Zeitliche Verteilung**
- Aktive Wochen: Wochen der Vorlesungszeit plus 4 Wochen mit mindestens einer Nachricht
- Semesterbegleitend (ja/nein): Nachrichten in mindestens 3 verschiedenen Wochen

Bewusst nicht erfasst: Erwähnungen und Hashtags.

#### Grenzen der Messung

- Lesen nicht messbar.
- Der Standard-Thread zählt nie als Inhalt, nur seine Nachrichten.
- Gelöschte Gruppen oder abgeschaltete Gruppen-Chats verschwinden samt Nachrichten.
- Externe Kontakte zählen weder als Lehrende noch als Studierende.
- Gelöschte Nachrichten fehlen; Rollen nach heutigem Stand.

### Ablaufplan (`CoreSchedule`) – abgestimmt am 02.12.2026

Tabellen: `termine` (`range_id`, `date_typ`, `metadate_id`), `ex_termine` (ausgefallene Termine),
`seminar_cycle_dates` (regelmäßige Zeiten), `themen` (`seminar_id`, `title`, `description`,
`paper_related`), `themen_termine`, `termin_related_persons`, `termin_related_groups`. Verknüpfungen:
`folders` (`CourseTopicFolder`), `forum_topics_issues`, Courseware-Seiten (nur über den Titel).
Sitzungsarten aus `$TERMIN_TYP` (`config/config.inc.php`, Eintrag `sitzung = 1`).

#### Hintergrund aus dem Code

- **Termine** entstehen aus den Veranstaltungszeiten automatisch, oft gepflegt von der Lehrplanung.
- **Themen** entstehen nie automatisch, nur von Hand oder beim Kopieren einer Veranstaltung.
  Je Thema optional: Hausarbeit/Referat, Themenordner, Forum-Thema.
- **Studierende** können im Ablaufplan nichts tun; Lesen wird nicht gespeichert.
  Der Ablaufplan ist ein **reines Angebot**, es gibt keine Stufen C und D.

#### Stufen (Tiefe des Angebots)

| Stufe | Kriterium |
|---|---|
| B bereitgestellt | mindestens ein Thema ist einem Termin zugeordnet |
| B+ weitgehend geplant | mindestens 75 % der Sitzungstermine haben ein Thema |
| B++ ausführlich geplant | mindestens 75 % der Sitzungstermine haben ein Thema mit Beschreibung (mindestens 200 Zeichen) |

Sitzungstermine = Termine einer Art mit `sitzung = 1`, ohne ausgefallene Termine.
Veranstaltungen ohne Sitzungstermine fallen aus der Auswertung heraus.

#### Umfangsmaße

**Abdeckung und Inhalt**
- Abdeckung: Sitzungstermine mit Thema ÷ Sitzungstermine, als Verteilung
- Themen, davon mit Beschreibung; Median der Zeichen je Beschreibung; Anzahl Sitzungstermine
- Keine Größenklassen (die Themenzahl folgt der Sitzungszahl)

**Verknüpfungen** (Veranstaltungen mit Themen)
- Anteil der Themen mit Themenordner, und ob darin Dateien liegen
- Anteil der Themen mit Forum-Thema
- Anteil der Themen, die als Hausarbeit/Referat markiert sind
- Courseware aus dem Ablaufplan erzeugt: erkannt, wenn mindestens 3 Unterseiten direkt unter der
  Startseite eines Lernmaterials oder mindestens die Hälfte der Themen exakt gleiche Titel haben.
  Nur im wöchentlichen Snapshot berechnen, nicht live. Als Untergrenze beschriften (umbenannte
  Seiten fallen heraus).

**Termin-Zuordnungen**
- Anteil der Veranstaltungen mit Zuordnung von Lehrenden zu Terminen (`termin_related_persons`)
- Anteil der Veranstaltungen mit Zuordnung von Gruppen zu Terminen (`termin_related_groups`)
- Bewusst nicht erfasst: ausgefallene Termine (Grundsatz zur Zurückhaltung) und Einzeltermine
  (oft von der Lehrplanung angelegt)

#### Grenzen der Messung

- Lesen nicht messbar: im Dashboard als „reines Angebot“ kennzeichnen.
- Kopierte Themen ohne Terminzuordnung zählen nicht für B.
- Die Zahl der Sitzungen bestimmt meist die Lehrplanung.
- Veranstaltungen ohne Termine fallen heraus.
- Courseware-Verknüpfung nur über Titelabgleich.

### Teilnehmende (`CoreParticipants`) – abgestimmt am 02.12.2026

Tabellen: `statusgruppen` (`range_id`, `size`, `selfassign`, `selfassign_start`, `selfassign_end`),
`statusgruppe_user` (`statusgruppe_id`, `user_id`, `mkdate`). Verknüpfungen: Gruppenordner
(`folders.folder_type = 'CourseGroupFolder'`), Gruppen-Chats (`blubber_threads` mit
`BlubberStatusgruppeThread`), Gruppenseiten im Wiki (`wiki_pages.write_permission` = Gruppe),
Termine für Gruppen (`termin_related_groups`).

#### Hintergrund aus dem Code

- Der Reiter ist in der Kategorie „Lehre“ voreingestellt; Unterseiten Teilnehmendenliste und Gruppen.
- Teilnehmendenliste, Wartelisten und Anmeldeverfahren sind Verwaltung, keine Nutzung.
- Gruppen mit optionaler Höchstgröße und Selbsteintrag (auch exklusiv, auch zeitlich begrenzt).
  Wer eine Person eingetragen hat, wird nicht gespeichert.
- Übungsgruppen in Aufgaben (`etask_group_members`) sind eine eigene Verwaltung und zählen dort.

#### Keine Stufen, sondern Gruppen-Kennzahlen

**Angebot**
- mit Gruppen: mindestens eine Teilnehmendengruppe
- mit Selbsteintrag: mindestens eine Gruppe mit `selfassign > 0`
- mit begrenzter Größe: mindestens eine Gruppe mit `size > 0`
- je Veranstaltung mit Gruppen: Anzahl der Gruppen, Median der Gruppengröße

**Nutzung**
- Abdeckung: Studierende in mindestens einer Gruppe ÷ Studierende (mindestens 5 Studierende)
- Gruppen mit Funktion: Gruppen mit Gruppenordner, Gruppen-Chat, Gruppenseite im Wiki oder
  eigenen Terminen ÷ Gruppen

Bewusst nicht erfasst: Wartelisten und Anmeldeverfahren (Verwaltung), Notizen und
Funktionsbezeichnungen an Teilnehmenden, Sichtbarkeit in der Teilnehmendenliste (persönliche
Datenschutz-Entscheidung), Rundmails (Eingriff in die Kommunikation).

#### Grenzen der Messung

- Selbsteintrag nur als „erlaubt“ messbar, nicht als „genutzt“.
- Gruppen werden oft nach Semesterende gelöscht oder geleert: für vergangene Semester nur Snapshots.
- Übungsgruppen in Aufgaben zählen dort: im Dashboard darauf hinweisen.
- Kopierte, leere Gruppen zählen beim Angebot, nicht bei der Abdeckung.
- Rollen nach heutigem Stand.

### Informationen (`CoreScm`) – abgestimmt am 02.12.2026

Tabelle: `scm` (`range_id`, `tab_name`, `content`, `position`, `user_id`, `mkdate`, `chdate`).
Umbenennung des Reiters: `tools_activated.metadata.displayname` (schon in Phase 1).

#### Hintergrund aus dem Code

- „Freie Informationsseite“: Seiten mit frei wählbarem Titel und Text, je Seite ein Unterreiter.
- Keine Versionen, nur der aktuelle Stand.
- Beim Aktivieren entsteht keine Seite.
- Schreiben dürfen nur Lehrende und Tutor/innen; Lesen wird nicht gespeichert.
  **Reines Angebot**, keine Stufen C und D.

#### Stufen

| Stufe | Kriterium |
|---|---|
| B bereitgestellt | mindestens eine Seite mit mindestens 200 Zeichen Text (ohne Formatierung) |

Keine weiteren Stufen: es gibt keine Bezugsgröße für eine Angebotstiefe.

#### Umfangsmaße

- Je Veranstaltung: Seiten mit Inhalt, Textumfang in Zeichen
- Über alle Veranstaltungen: häufige Seitentitel (erst ab 5 Veranstaltungen, sonst „sonstige“;
  ähnliche Schreibweisen nicht automatisch zusammenfassen)
- Anteil der Veranstaltungen mit umbenanntem Reiter

Bewusst nicht erfasst: Größenklassen und zeitliche Verteilung (meist 1–3 Seiten, keine Versionen).

#### Grenzen der Messung

- Lesen nicht messbar: im Dashboard als „reines Angebot“ kennzeichnen.
- Keine Versionen: nur der Stand zum Snapshot-Stichtag.
- Kopierte Seiten werden nicht unterschieden.
- Ähnliche Informationen stehen oft auch in den Veranstaltungsdetails, im Wiki oder in Courseware.

### LTI-Tools (`LtiToolModule`) – abgestimmt am 02.12.2026

Tabellen: `lti_tools` (`name`, `launch_url`, `range_id` = `global` oder Veranstaltung),
`lti_deployments` (`tool_id`, `purpose`), `lti_resource_links` (`course_id`, `deployment_id`,
`title`, `launch_url`), `lti_grade` (`link_id`, `user_id`, `score`, `mkdate`),
`lti_tool_privacy_settings` (`tool_id`, `user_id`, `accepted`).

#### Hintergrund aus dem Code

- **Tools:** zentral von root eingerichtet (`range_id = 'global'`) oder veranstaltungseigen
  (`range_id` = Veranstaltung, von Lehrenden eingetragen).
- **Einbindungen:** je Eintrag im LTI-Reiter ein `lti_resource_links`-Eintrag; darüber ist das Tool erkennbar.
- **Bewertungen:** nur bei Tools, die Ergebnisse zurückmelden; je Einbindung und Person, nur das letzte Ergebnis.
- **Datenschutz-Zustimmung:** je Person und Tool, nicht je Veranstaltung (`course/lti/consent`).
- **Aufrufe** werden nicht gespeichert. LTI-Blöcke in Courseware zählen bei Courseware.

#### Stufen

| Stufe | Kriterium |
|---|---|
| B bereitgestellt | mindestens eine Einbindung im LTI-Reiter |
| B+ | **entfällt:** ob ein Tool aktivierend ist, hängt am Tool, nicht an der Einbindung |
| C1 erreicht | mindestens ein Studierender hat eine Bewertung über eine Einbindung erhalten oder einem veranstaltungseigenen Tool zugestimmt |
| C2 in der Breite erreicht | mindestens 50 % der Studierenden (Bewertung oder Zustimmung wie bei C1) |
| D intensiv | ab 3 bewertenden Einbindungen: mindestens 50 % der Studierenden haben für mindestens 50 % dieser Einbindungen eine Bewertung |

Ohne bewertende Einbindungen und ohne veranstaltungseigenes Tool: C1, C2 und D „nicht messbar“,
die Veranstaltung fällt aus der Verteilung.

#### Umfangsmaße

**Je Veranstaltung**
- Einbindungen, davon mit zentralem / veranstaltungseigenem Tool, davon mit Bewertungsrückmeldung
- Anzahl verschiedener Tools
- Bewertungsquote (nur bewertende Einbindungen, mindestens 5 Studierende): Studierende mit
  Bewertung ÷ Studierende je Einbindung, Median über die Einbindungen

**Über alle Veranstaltungen**
- Welche zentralen Tools wie oft eingebunden sind
- Veranstaltungen mit eigenem Tool; Namen bzw. Domain der Startadresse erst ab 5 Veranstaltungen, sonst „sonstige“
- Messbarkeit: Anteil der LTI-Veranstaltungen, in denen Nutzung messbar ist

Bewusst nicht erfasst: Größenklassen (meist nur 1–3 Einbindungen) und zeitliche Verteilung
(Aufrufe nicht gespeichert).

#### Grenzen der Messung

- Aufrufe nicht gespeichert; im Dashboard den Anteil „messbar“ ausweisen.
- Zustimmungen zu zentralen Tools sind keiner Veranstaltung zuordenbar und zählen nicht.
- Bewertungen werden überschrieben (nur das letzte Ergebnis).
- LTI in Courseware zählt dort: im Dashboard darauf hinweisen.
- Gelöschte Einbindungen fehlen samt Bewertungen; Rollen nach heutigem Stand.

### ILIAS (`IliasInterfaceModule`) – abgestimmt am 02.12.2026

Tabellen: `object_contentmodules` (`object_id` = Veranstaltung, `module_id`, `system_type` =
ILIAS-Installation, `module_type`), `auth_extern` (ILIAS-Konten je Person). Ergebnisse:
`grading_definitions` mit `tool = 'ILIAS'` und `grading_instances`, importiert vom Cronjob
`ImportIliasTestresults`.

#### Hintergrund aus dem Code

- **Objekttypen** (`ConnectedIlias::getSupportedModuleTypes`): `lm` Lernmodul, `htlm`
  HTML-Lernmodul, `sahs` SCORM/AICC-Lernmodul, `tst` Test, `exc` Übung, `svy` Umfrage,
  `glo` Glossar, `webr` Weblink. Typ `crs` ist der automatisch angelegte ILIAS-Kurs (nur Behälter).
- **Nutzung** findet in ILIAS statt; sichtbar sind nur ILIAS-Testergebnisse, die ins Gradebook
  übernommen wurden.
- **ILIAS-Konten** hängen an Personen, nicht an Veranstaltungen.

#### Stufen

| Stufe | Kriterium |
|---|---|
| B bereitgestellt | mindestens ein verknüpftes ILIAS-Objekt (ohne `crs`) |
| B+ | **entfällt:** der Objekttyp wird direkt ausgewiesen |
| C1 erreicht | mindestens ein Studierender hat ein ILIAS-Ergebnis im Gradebook |
| C2 in der Breite erreicht | mindestens 50 % der Studierenden haben ein ILIAS-Ergebnis |
| D intensiv | ab 3 ILIAS-Leistungen im Gradebook: mindestens 50 % der Studierenden haben für mindestens 50 % davon ein Ergebnis |

Ohne ILIAS-Leistungen im Gradebook: C1, C2 und D „nicht messbar“.

#### Umfangsmaße

- Je Veranstaltung: verknüpfte Objekte gesamt und je Objekttyp; Ergebnisquote je ILIAS-Leistung
  (Median, mindestens 5 Studierende)
- Über alle Veranstaltungen: Verteilung der Objekttypen; genutzte ILIAS-Installationen;
  Messbarkeit (Anteil der ILIAS-Veranstaltungen mit messbarer Nutzung)

Bewusst nicht erfasst: ILIAS-Konten (nicht veranstaltungsbezogen), Größenklassen und zeitliche
Verteilung (wenige Objekte, Nutzung in ILIAS).

#### Grenzen der Messung

- Nutzung findet in ILIAS statt: Anteil „messbar“ im Dashboard ausweisen.
- Eine Verknüpfung heißt nicht, dass das Objekt in ILIAS noch existiert oder zugänglich ist;
  keine Live-Abfragen an ILIAS für die Statistik.
- Nur ins Gradebook übernommene Tests liefern Ergebnisse.
- Gelöschte Verknüpfungen fehlen; Rollen nach heutigem Stand.

### Gradebook (`GradebookModule`) – abgestimmt am 02.12.2026

Tabellen: `grading_definitions` (`course_id`, `item`, `name`, `tool`, `category`, `weight`),
`grading_instances` (`definition_id`, `user_id`, `rawgrade`, `passed`, `feedback`).
Verknüpfung zu Aufgaben: `etask_assignments.options.gradebook_id`.

#### Hintergrund aus dem Code

- **Herkunft** der Leistungen (`tool`): `manual` (im Gradebook angelegt), „Aufgaben“ (Vips-Blatt
  bewusst übernommen, `VipsAssignment::insertIntoGradebook`; als übersetzter Text gespeichert),
  `ILIAS` (importiert), `lti-<tool>-<deployment>` (legt ein LTI-Tool beim Senden von Bewertungen
  selbst an, `LTI13a\LineItemRepository`). Courseware speist nicht ein.
- **Bewertungen:** je Leistung und Person ein Ergebnis 0–100 %, optional „bestanden“ und Feedback.
- **Studierende** sehen nur ihre Ergebnisse, das wird nicht gespeichert: Werkzeug der Lehrenden,
  keine Stufen C und D.

#### Stufen (Tiefe des Angebots)

| Stufe | Kriterium |
|---|---|
| B bereitgestellt | Reiter aktiviert und mindestens eine bewusst angelegte Leistung (manuell, übernommenes Aufgabenblatt oder ILIAS; LTI zählt nicht) |
| B+ mit Bewertungen | für mindestens eine dieser Leistungen sind Bewertungen für Studierende eingetragen |
| B++ als Gesamtbewertung | mindestens 3 bewertete Leistungen mit Gewichtung |

Bewertungen eintragen gehört zum Kern des Werkzeugs (wie Korrektur bei Aufgaben) und ist damit
mit dem Grundsatz zur Zurückhaltung vereinbar.

#### Umfangsmaße

**Je Veranstaltung**
- Leistungen nach Herkunft (manuell, Aufgaben, ILIAS, LTI)
- Bewertungsabdeckung: Studierende mit mindestens einer Bewertung ÷ Studierende (mindestens 5 Studierende)
- Anteil der Bewertungen mit Feedback-Text
- Anteil der Leistungen, bei denen „bestanden“ gepflegt wird

**Über alle Veranstaltungen**
- Herkunft der Leistungen insgesamt
- Aufgaben → Gradebook: Veranstaltungen mit bereitgestellten Aufgabenblättern, die mindestens ein
  Blatt übernommen haben ÷ Veranstaltungen mit bereitgestellten Aufgabenblättern
- ILIAS → Gradebook und LTI → Gradebook: Anzahl Veranstaltungen mit solchen Leistungen

Bewusst nicht erfasst: die Ergebnisse selbst (Durchschnittsnoten, Bestehensquoten), Größenklassen
und zeitliche Verteilung.

#### Grenzen der Messung

- Lesen nicht messbar: im Dashboard als Werkzeug der Lehrenden kennzeichnen.
- Leistungen ohne aktivierten Reiter (z. B. von LTI oder übernommenen Aufgabenblättern) zählen
  nicht für B, sondern als „im Hintergrund befüllt“. **Beim Umsetzen prüfen,** in welchen Fällen
  Stud.IP Leistungen ohne aktivierten Reiter anlegt.
- Herkunft „Aufgaben“ ist ein übersetzter Text: Aufgabenblätter zusätzlich über
  `options.gradebook_id` erkennen.
- Gelöschte Leistungen fehlen samt Bewertungen; Rollen nach heutigem Stand.

### Feedback (`FeedbackModule`) – abgestimmt am 02.12.2026

Tabellen: `feedback` (`range_type`, `range_id`, `course_id`, `user_id`, `mode`, `results_visible`,
`commentable`, `anonymous_entries`), `feedback_entries` (`feedback_id`, `user_id`, `rating`,
`comment`, `anonymous`).

#### Hintergrund aus dem Code

- **Elemente** hängen an Objekten, die `FeedbackRange` implementieren: `Course`, `Folder`,
  `FileRef`, Courseware `Unit` und `StructuralElement`.
- **Modus** (`mode`): 0 nur Kommentar, 1 fünf Sterne, 2 zehn Sterne.
- **Eine Rückmeldung je Person und Element**; die Person ist auch bei anonymen Rückmeldungen gespeichert.
- **Abgrenzung:** Das eigene Courseware-Feedback (`cw_block_feedbacks`,
  `cw_structural_element_feedbacks`) zählt bei Courseware.

#### Stufen

| Stufe | Kriterium |
|---|---|
| B bereitgestellt | mindestens ein Feedback-Element in der Veranstaltung |
| B+ | **entfällt:** jedes Feedback-Element ist eine Einladung zur Rückmeldung |
| C1 erreicht | mindestens ein Studierender hat eine Rückmeldung gegeben |
| C2 in der Breite erreicht | mindestens **25 %** der Studierenden haben zurückgemeldet |
| D intensiv | ab 3 Elementen: mindestens **25 %** der Studierenden haben zu mindestens der Hälfte der Elemente zurückgemeldet |

Abweichung vom Rahmen: 25 % statt 50 %, weil Rückmeldungen freiwillig sind und Rücklaufquoten
wie bei Umfragen meist deutlich unter der Hälfte liegen.

Zusätzlich zum Angebot:
- Woran Feedback hängt: Veranstaltung, Ordner, Datei, Courseware-Lernmaterial, Courseware-Seite
- Gestaltung: Anteil mit Sternbewertung bzw. nur Kommentar, mit anonymen Antworten, mit für
  Studierende sichtbaren Ergebnissen

#### Umfangsmaße

**Je Veranstaltung**
- Feedback-Elemente, verteilt auf die Objektarten
- Rücklaufquote je Element (mindestens 5 Studierende), Median über die Elemente
- Anteil der Rückmeldungen mit Kommentar (nur Elemente mit erlaubten Kommentaren)
- Anteil anonymer Rückmeldungen (nur Elemente, die das erlauben)

**Verbindung zu anderen Werkzeugen** (über alle Veranstaltungen)
- Veranstaltungen mit Courseware, in denen Feedback-Elemente an Lernmaterialien oder Seiten hängen
- Veranstaltungen mit Dateien, in denen Feedback-Elemente an Ordnern oder Dateien hängen
- Veranstaltungen mit einem Element an der Veranstaltung selbst (Mini-Evaluation)

Bewusst nicht erfasst: die Bewertungen selbst (Durchschnitt der Sterne; Urteil über Lehre),
Größenklassen und zeitliche Verteilung (wenige, punktuell eingesetzte Elemente).

#### Grenzen der Messung

- Lesen der Ergebnisse nicht messbar; nur die Freigabe-Einstellung wird gezählt.
- Je Person und Element nur eine Rückmeldung, Änderungen überschreiben.
- Gelöschte Objekte können Elemente samt Rückmeldungen mitnehmen.
- Zwei Feedback-Arten in Courseware: im Dashboard darauf hinweisen.
- Rollen nach heutigem Stand.

### Terminvergabe (`ConsultationModule`) – abgestimmt am 02.12.2026

Tabellen: `consultation_blocks` (`range_type = 'course'`, `range_id`, `size`, `require_reason`,
`show_participants`), `consultation_slots` (`start_time`, `end_time`), `consultation_bookings`
(`slot_id`, `user_id`, `mkdate`), `consultation_responsibilities` (`range_type`: Person, Gruppe,
Einrichtung). Kurs-Konfiguration `CONSULTATION_GARBAGE_COLLECT` (Standard aus).

#### Hintergrund aus dem Code

- **Blöcke** mit buchbaren **Terminen**; je Termin bis zu `size` Personen.
- **Buchungen** je Person; Lehrende können auch für andere reservieren (`consultation/admin/book`),
  gespeichert wird die gebuchte Person.
- **Absagen löschen** die Buchung (`ConsultationBooking::cancel`).
- **Automatisches Aufräumen:** Ist `CONSULTATION_GARBAGE_COLLECT` eingeschaltet, löscht der
  Garbage-Collector-Cronjob abgelaufene Blöcke samt Terminen und Buchungen.
- Persönliche Sprechstunden (`range_type = 'user'`) und Einrichtungs-Termine zählen nicht.

#### Stufen (absolute Zahlen statt Quoten)

| Stufe | Kriterium |
|---|---|
| B bereitgestellt | mindestens ein Terminblock mit mindestens einem buchbaren Termin |
| B+ | **entfällt:** ein Terminangebot lädt immer zur Buchung ein |
| C1 erreicht | mindestens 1 Studierender hat gebucht |
| C2 in der Breite erreicht | mindestens **5 verschiedene** Studierende haben gebucht |
| D intensiv | mindestens **20 Buchungen** im Semester |

Abweichung vom Rahmen: absolute Zahlen statt Anteilen, weil die Nutzung vom Zweck abhängt
(Sprechstunde gegenüber Pflichttermin) und nicht von der Größe der Veranstaltung.

Zusatzkennzahlen zur Gestaltung: Anteil der Blöcke mit Gruppenterminen (`size > 1`), mit
Pflicht-Grund (`require_reason`), mit Zuständigkeit einer Gruppe.

#### Umfangsmaße (absolute Zahlen, im Dashboard in Klassen z. B. 1–4 / 5–19 / 20–49 / ab 50)

- Angebot: Terminblöcke, angebotene Plätze (Termine × `size`)
- Nutzung: Buchungen, verschiedene buchende Studierende
- Auslastung: gebuchte Plätze ÷ angebotene Plätze (bezieht sich auf das Angebot, nicht auf Studierende)

**Zeitliche Verteilung** (Angebot, über `consultation_slots.start_time`)
- Aktive Wochen: Wochen mit angebotenen Terminen
- Semesterbegleitend (ja/nein): Termine in mindestens 3 verschiedenen Wochen der Vorlesungszeit
  plus Prüfungsphase
- Einmalig gebündelt: alle Termine in höchstens einer Woche

#### Grenzen der Messung

- Automatisches Aufräumen löscht alte Daten: für vergangene Semester nur Snapshots; im Dashboard
  ausweisen, wie viele Veranstaltungen das Aufräumen eingeschaltet haben.
- Abgesagte Buchungen fehlen; gezählt werden bestehende Buchungen.
- Reservierungen durch Lehrende zählen wie eigene Buchungen.
- Persönliche Sprechstunden außerhalb von Veranstaltungen zählen nicht.
- Rollen nach heutigem Stand.

### Plugins (z. B. Meetings)

Offen: je Plugin eigene Tabellen. Vorschlag: zunächst nur Stufe A und später gezielt die
wichtigsten Plugins ergänzen.

## 3. Nächste Schritte

1. **Kopie der Produktivdaten** besorgen. Darauf: Schwellen und Größenklassen prüfen,
   Courseware-Gestaltungstypen per Clusterverfahren finden.
2. Die je Abschnitt notierten **Prüfpunkte beim Umsetzen** klären (z. B. Migration des alten
   Forums, kopierte Wikis, Gradebook-Leistungen ohne aktivierten Reiter).
3. **Abfragen je Werkzeug** bauen (Prototypen in `docs/sql/`), beginnend mit Courseware, Aufgaben
   und Forum.
4. **Snapshot erweitern:** je Werkzeug Stufen-Verteilungen und Umfangsklassen speichern, nur
   Aggregate.
5. **Dashboard:** Ansicht „Nutzungstiefe“ je Werkzeug, mit den Hinweisen aus den Grenzen der
   Messung („nicht messbar“, „reines Angebot“ …).
6. **Plugins** (z. B. Meetings) bei Bedarf einzeln ergänzen; bis dahin nur Stufe A.
