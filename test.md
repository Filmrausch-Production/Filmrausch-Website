
### Phase 1: Architektur & Datenbank-Fundament

Wir bereiten das System auf die neue Baumstruktur vor, ohne alte Strukturen sofort blind zu löschen.

- [x] **Datenbank-Update:** Anlage der Spalte `content_json` in der `pages`-Tabelle als zentraler Speicherort sowie Erstellung der `block_presets`-Tabelle für deine eigenen Vorlagen.
- [x] **JSON-Schema-Design:** Präzise Definition, wie Atome, Container und Smart Blocks im Code strukturiert sind (Trennung von `type`, CI-konformen `classes`, `content` und `children`).
- [x] **Clean-Up:** Vorbereitung zur Ablösung der alten, flachen `page_blocks`-Tabelle, sobald der neue JSON-Tree erfolgreich speichert.

### Phase 2: Die PHP Rendering-Engine

Das Herzstück des Frontends, das deinen JSON-Baum in blitzschnelles, sauberes HTML übersetzt.

- [x] **Rekursive Render-Funktion:** Entwicklung von `renderBlock($node)`, die sich durch beliebig viele Verschachtelungen (z. B. Atom in Grid in Flexbox in Section) arbeitet.
- [x] **Striktes Design-System:** Übersetzung der JSON-Eigenschaften in fest definierte CSS-Klassen (z. B. `size: "small"` wird zu `.btn-small`), um Inline-Styles komplett zu blockieren.
- [x] **Intelligente Ausgabe:** Implementierung von "Conditional Rendering", damit leere Datenbankfelder (wie fehlende Videos) das Layout nicht zerschießen.

### Phase 3: Editor-UI & Nested Drag & Drop

Die Neugestaltung der Benutzeroberfläche mit Fokus auf Orientierung und intuitiver UX.

- [x] **Nested SortableJS:** Konfiguration der Drag & Drop-Zonen, sodass Elemente gezielt *in* andere Container gezogen werden können.
- [x] **Visuelles Drag-Feedback:** Programmierung der UI-Logik für zarte Hover-Linien und leuchtende Ziel-Rahmen, um den aktiven Drop-Bereich klar zu markieren.
- [x] **Klassen-basiertes Einstellungs-Panel:** Umbau der rechten Seitenleiste auf saubere Toggle-Switches und vorgegebene Dropdowns für das Styling.

### Phase 4: Dynamik, Query Loops & PopUps

Der finale Schritt, der aus einem normalen Baukasten ein Enterprise-CMS macht.

- [ ] **Magic Links (Data Binding):** Einbau des 🔗-Icons in der Seitenleiste, um statische Texteingaben in dynamische Datenbank-Verknüpfungen (z. B. `project.title`) umzuwandeln.
- [ ] **Query Loop Logik:** Entwicklung des unsichtbaren Daten-Containers, der als Schleife funktioniert und Inhalte wie Projektkarten automatisch ins Layout (Grid/Karussell) pumpt.
- [ ] **Action-Routing & PopUps:** Erweiterung der Button-Atome um Link-Typen (Intern/Extern) und die Logik zum Ein- und Ausblenden der speziellen PopUp-Container.

Liest sich dieser Fahrplan für dich logisch und sollen wir direkt mit Phase 1 (dem Datenbank-Update für den JSON-Tree) beginnen?