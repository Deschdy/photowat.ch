# Eidgenössisches Jodlerfest Basel 2026 - Website

Eine moderne, energische Website zur Präsentation von Fotos vom Eidgenössischen Jodlerfest 2026 in Basel.

## 🎵 Merkmale

- **Interaktive 3D Bilderwolke**: Dynamische, chaotische Darstellung der Fotos
- **Tag-Filter**: Filtere Fotos nach Themen (Wochentag, Wettbewerb, Energie, etc.)
- **Admin-Panel**: Verwalte Fotos und deren Metadaten
- **Responsive Design**: Funktioniert auf Desktop und Mobil
- **Jodlerfest-Atmosphäre**: Energische Farben und Animationen

## 📁 Projektstruktur

```
.
├── index.html              # Hauptseite mit Bilderwolke
├── admin/
│   ├── index.html          # Admin-Interface
│   ├── admin.js            # Admin Logik
│   └── admin.css           # Admin Styling
├── css/
│   └── style.css           # Hauptstil & Bilderwolke
├── js/
│   ├── data.js             # Foto-Daten und Tags
│   └── universe.js         # 3D Bilderwolke Logik
├── content/
│   └── photos.json         # Persistente Foto-Daten
├── images/                 # Foto-Ordner
└── _material/              # Original-Material
    └── fotochallenge-originale/  # Beispielbilder
```

## 🚀 Quickstart

1. **Öffne die Hauptseite**: `index.html` im Browser öffnen
2. **Nutze die Filter**: Rechts Tags klicken zum Filtern
3. **Fotos anschauen**: Auf ein Foto in der Wolke klicken
4. **Admin-Panel**: `/admin/` zur Verwaltung der Fotos

## 🔐 Download-Passwort (serverseitig)

- Bild-Downloads laufen ueber `download.php` und sind nur nach Passwortfreigabe erlaubt.
- Das Passwort kann im Admin unter `admin/admin-new.html` gesetzt werden (Bereich Download-Passwort).
- Das aktuelle Passwort muss bekannt sein, um ein neues zu setzen.
- Die Pruefung passiert serverseitig ueber PHP-Session und Passwort-Hash.
- Originaldateien fuer Downloads liegen in einem separaten, nicht oeffentlichen Ordner innerhalb des Projektpfads: `_private-originals/`.
- Upload der Originaldateien erfolgt im Admin unter `admin/admin-new.html` (Bereich Originale (geschuetzt)).
- Fuer Uploads in diesem Bereich sind nur JPG/JPEG erlaubt.
- Beim Upload wird automatisch beides erstellt: geschuetztes JPG/JPEG-Original fuer Download und WEBP fuer Web-Anzeige im `images`-Ordner.
- Fuer beste Ergebnisse den gleichen Basisnamen verwenden (z. B. `bild_01.jpg` -> Webdatei `bild_01.webp`).
- Im Admin gibt es einen Abgleich (Erwartet/Vorhanden/Fehlend), damit sofort sichtbar ist, welche Originale noch fehlen.

## Server-Laufzeitdateien

Diese Dateien werden serverseitig automatisch erzeugt oder aktualisiert und gehoeren zur normalen Laufzeit:

- `content/download-auth-config.php` (Passwort-Hash und Pfadkonfiguration)
- `content/download-consent-pending.json` (offene Code-Anfragen)
- `content/download-consent-log.json` (Einwilligung und Codeversand)
- `content/download-log.json` (verifizierte Downloads)

Hinweis: Wenn Dateien noch nicht existieren, werden sie beim ersten passenden Ablauf automatisch angelegt.

### Erstes Standardpasswort

- Beim ersten Aufruf wird automatisch ein Startpasswort verwendet: `jodler2026`
- Bitte direkt im Admin auf ein eigenes Passwort aendern.

## 🧭 Multi-Projekt und Header

- Header und Seitentitel sind im Admin editierbar (Bereich Projekt & Header).
- Es koennen mehrere Projekte angelegt werden (z. B. `jodlerfest`, `weihnachtsmarkt`).
- Das aktive Projekt steuert, welche Bilder und welcher Header auf der Startseite angezeigt werden.
- Projektkonfiguration liegt in `content/site-config.json`.

## 📤 Einmal-Upload (Admin)

- Im Bereich Fotos verwalten reicht ein Upload mit JPG/JPEG plus Metadaten.
- Das System speichert automatisch:
  - geschuetztes Original (JPG/JPEG) fuer Download
  - WEBP fuer die Web-Anzeige
  - Foto-Metadaten in `content/photos.json` mit Projektzuordnung
- Im Upload-Formular ist eine kleine Bildbearbeitung integriert: Helligkeit, Kontrast, Saettigung und Zuschneiden vor dem Speichern.
- Bereits hochgeladene Bilder koennen im Admin geladen und aktualisiert werden (Metadaten und optional Bilddatei ueber den Editor).

### Tag-Disziplin (wichtig fuer die Wolke)

- Ziel: auf ca. 12 eindeutige Tags beschraenken.
- Tags immer in einer einheitlichen Schreibweise vergeben (klein, kurz, ohne Varianten wie `musik` vs. `Musik`).
- Pro Foto lieber 2 bis 4 praezise Tags statt viele unscharfe Begriffe.
- Keine fast-gleichen Synonyme parallel pflegen (z. B. `chor` und `jodelchor`) ohne bewusste Entscheidung.
- Wenn ein neuer Tag dazukommt: kurz pruefen, ob ein bestehender Tag bereits passt.

Empfohlene Arbeitsregel im Team:

1. Zuerst in bestehender Tag-Liste suchen.
2. Nur wenn nichts passt, neuen Tag anlegen.
3. Einmal pro Monat Tags bereinigen und zusammenfuehren.

## 🎨 Anpassungen

### Farben ändern
Bearbeite die CSS-Variablen in `css/style.css`:
```css
:root {
  --primary: #ff6b35;      /* Hauptfarbe (Orange) */
  --secondary: #f7931e;    /* Sekundärfarbe */
  --accent: #ffd700;       /* Akzentfarbe (Gold) */
  --dark: #0a0a1a;         /* Hintergrund */
}
```

### Bilderwolke beschleunigen
In `js/universe.js` die `settings` anpassen:
```javascript
this.settings = {
  speed: 1.2,       // Höher = schneller
  distance: 500,    // Größere Entfernung = größere Wolke
  chaos: 0.2,       // Mehr Zufall
};
```

## 📸 Neue Fotos hinzufügen

1. Gehe zu `/admin/`
2. Fülle das Upload-Formular aus
3. Klick "Hochladen"
4. Das Foto erscheint in der Bilderwolke

## 💾 Daten speichern

Fotos und Metadaten werden serverseitig gespeichert:

1. Metadaten in `content/photos.json`
2. Web-Bilder in `images/`
3. Geschuetzte Originale in `_private-originals/`

## 🔧 Technologie

- **HTML5** - Struktur
- **CSS3** - Design & Animationen
- **Canvas API** - 3D Bilderwolke
- **JavaScript** - Interaktivität
- **LocalStorage** - Lokale Datenspeicherung

## 📝 Lizenz

Privates Projekt für die Familie.

---

**Fragen oder Probleme?** Kontaktiere den Entwickler! 🎶
