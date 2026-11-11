# TYPO3 Extension campus_mails_connector

[![TYPO3 13](https://img.shields.io/badge/TYPO3-13-green.svg)](https://get.typo3.org/version/13)
[![TYPO3 14](https://img.shields.io/badge/TYPO3-14-green.svg)](https://get.typo3.org/version/14)

## Übersicht
Die Extension übernimmt Newsletter, die mit Campus Mails versendet wurden, automatisch in die TYPO3-Webseite, z. B. für ein Newsletter-Archiv.
Die Newsletter werden vollständig in TYPO3 gespeichert, unabhängig von Campus Mails:

* Betreff, Versanddatum
* der Newsletter als fertiges HTML, so wie die Empfänger ihn erhalten haben (ohne Personalisierung, Abmeldelink und Tracking)
* Bilder und Anhänge als Dateien in FAL; das HTML verweist auf die lokalen Dateien

Die Darstellung auf der Webseite (Listen- und Detailansicht) ist nicht Teil der Extension, siehe [Hinweise zur Darstellung](#hinweise-zur-darstellung).

### Kompatibilität
TYPO3 13.4 LTS - 14.3 LTS

## Einrichtung

### 1. API-Key in Campus Mails anlegen
1. Im Backend von Campus Mails *API API-Keys* öffnen und *API Key erstellen* wählen.
2. Bezeichnung vergeben (z. B. „TYPO3 Newsletter-Archiv“) und *Aktiv* setzen.
3. Unter *Zusätzliche Datengruppen* nur *nur Newsletter lesen (Newsletter-API)* anhaken.
4. Speichern und den angezeigten *Key* übernehmen.

Ohne den Haken bei „nur Newsletter lesen“ darf der Key alle Daten der API lesen, auch Benutzer.

### 2. TYPO3 vorbereiten
1. Extension installieren: `composer require brainappeal/campus_mails_connector`, danach `vendor/bin/typo3 extension:setup`.
2. Einen Ordner (Seitentyp „Ordner“) für die Newsletter-Datensätze anlegen und dessen uid notieren.
3. Den API-Key als Umgebungsvariable `CAMPUS_MAILS_API_KEY` hinterlegen (z. B. in der `.env` des Servers).
   So landet der Key weder im Scheduler-Task noch in Datenbank-Dumps. Alternativ kann er mit `--api-key` übergeben werden.

### 3. Import ausführen
```bash
vendor/bin/typo3 campusmails:import https://mails.example.org 123
```

| Argument / Option | Bedeutung |
|---|---|
| `base-url` | Adresse der Campus-Mails-Instanz |
| `pid` | uid des Ordners für die Newsletter |
| `--api-key` | API-Key; Standard: Umgebungsvariable `CAMPUS_MAILS_API_KEY` |
| `--folder` | Zielordner für Bilder und Anhänge, Standard `1:/campus_mails/`; jeder Newsletter erhält einen Unterordner |
| `--language` | Sprache (`sys_language_uid`) der importierten Newsletter, Standard `0`; Campus Mails liefert keine Sprache |
| `--since` | nur Newsletter ab diesem Datum (ISO 8601, z. B. `2026-01-01`); gilt für den ersten Lauf und für `--full` |
| `--full` | alle Newsletter erneut prüfen statt nur der neuen (siehe unten) |
| `--limit` | höchstens so viele neue Newsletter je Lauf verarbeiten, `0` = alle |

Der Zielordner muss in einem öffentlichen Speicher liegen (z. B. `fileadmin`).

### 4. Regelmäßig ausführen
Im Scheduler einen Task „Konsolenbefehle ausführen“ (*Execute console commands*) mit dem Befehl `campusmails:import` anlegen, z. B. stündlich.
Für jede Campus-Mails-Instanz wird ein eigener Task angelegt.

Empfehlung: zusätzlich einmal pro Woche einen Task mit `--full`, siehe [Ablauf](#ablauf).

## Ablauf
* Jeder Lauf fragt nur die Newsletter ab, die seit dem letzten Stand in Campus Mails angelegt wurden (`createdAt`).
  Der Stand wird je Campus-Mails-Instanz in der TYPO3-Registry gespeichert.
* Bereits importierte Newsletter werden über ihren Schlüssel übersprungen. Das gilt auch für Newsletter, die in TYPO3 gelöscht wurden; sie werden nicht erneut importiert.
* Campus Mails meldet keine Änderungen und Löschungen. Importierte Newsletter werden deshalb weder aktualisiert noch gelöscht.
* Wird die Webansicht eines älteren Newsletters erst nachträglich erlaubt, findet ihn nur ein Lauf mit `--full`.
* Bilder und Anhänge sind in Campus Mails nur bis zu ihrem Ablaufdatum abrufbar.
  * Schlägt ein Download vorübergehend fehl (z. B. Serverfehler, Zeitüberschreitung), wird der Newsletter nicht angelegt und beim nächsten Lauf erneut versucht.
  * Ist eine Datei endgültig nicht mehr verfügbar (HTTP 404/410, z. B. nach dem Ablaufdatum) oder lehnt der Dateispeicher sie ab, wird der Newsletter ohne diese Datei angelegt und eine Warnung ausgegeben. So blockiert eine einzelne Datei nicht alle folgenden Läufe.
* TYPO3 akzeptiert nur Dateien, deren Endung zum Inhalt passt. Passt die Endung aus Campus Mails nicht (z. B. `.png` für ein JPEG), wird sie anhand des erkannten MIME-Typs korrigiert.
* Dateien mit gleichem Inhalt werden nur einmal gespeichert (Abgleich über SHA-1).
* Im HTML verlinkte Dateien, die Campus Mails nicht als Bild oder Anhang liefert (z. B. verkleinerte Bildvarianten), werden ebenfalls heruntergeladen und im Feld „Weitere im HTML verwendete Dateien“ referenziert.
* Der Link zur Webansicht in Campus Mails wird aus dem HTML entfernt, ebenso Skripte, Event-Handler-Attribute und `javascript:`-Links.
* Gleichzeitige Läufe für dieselbe Instanz werden durch eine Sperre verhindert.

Protokoll: `var/log/typo3_campus_mails_connector_*.log` (im Kontext *Development* mit Debug-Ausgaben, sonst ab Warnungen).

## Hinweise zur Darstellung
Für die Darstellung stehen das Extbase-Model `BrainAppeal\CampusMailsConnector\Domain\Model\Newsletter` und das Repository `NewsletterRepository` (sortiert nach Versanddatum, neueste zuerst) zur Verfügung.

* **HTML isoliert ausgeben.** Das Feld `html` enthält ein vollständiges HTML-Dokument mit eigenen Styles. Es darf nicht direkt in die Seite eingefügt werden,
  sondern gehört in ein `iframe` mit `sandbox`-Attribut ohne `allow-scripts`, z. B. per `srcdoc`:
  ```html
  <iframe sandbox="allow-popups allow-popups-to-escape-sandbox" srcdoc="{newsletter.html}" title="{newsletter.subject}"></iframe>
  ```
  Fluid maskiert `{newsletter.html}` dabei automatisch, wie es `srcdoc` erfordert.
* **Content Security Policy.** Newsletter verwenden Inline-Styles und Bilder aus `/fileadmin/`. Eine CSP der Webseite muss das für das `iframe` zulassen.
* **Links.** Bild- und Datei-URLs beginnen mit `/fileadmin/...`. Bei einer Installation in einem Unterverzeichnis müssen sie angepasst werden.
* **Detail-URL.** Das Feld `slug` wird beim Import aus dem Betreff erzeugt und kann für einen Route Enhancer verwendet werden.
* **Cache.** Beim Import leert TYPO3 den Cache der Ordnerseite und die Cache-Tags `tx_campusmailsconnector_domain_model_newsletter`.
  Seiten mit Listen- oder Detailansicht sollten mit diesem Tag versehen werden, damit neue Newsletter sofort erscheinen.

## Entwicklung
```bash
vendor/bin/phpunit -c packages/campus_mails_connector/Build/phpunit/UnitTests.xml
vendor/bin/phpstan analyse -c packages/campus_mails_connector/.phpstan/phpstan.neon
```
