# TYPO3 Extension campus_mails_connector

[![TYPO3 13](https://img.shields.io/badge/TYPO3-13-green.svg)](https://get.typo3.org/version/13)
[![TYPO3 14](https://img.shields.io/badge/TYPO3-14-green.svg)](https://get.typo3.org/version/14)

## Übersicht
Die Extension übernimmt Newsletter, die mit Campus Mails versendet wurden, automatisch in die TYPO3-Webseite, z. B. für ein Newsletter-Archiv.
Die Newsletter werden vollständig in TYPO3 gespeichert, unabhängig von Campus Mails:

* Betreff, Versanddatum
* der Newsletter als fertiges HTML, so wie die Empfänger ihn erhalten haben (ohne Personalisierung, Abmeldelink und Tracking)
* Bilder und Anhänge als Dateien in FAL; das HTML verweist auf die lokalen Dateien
* Mandant in Campus Mails (ID und Name)

Für die Darstellung bringt die Extension zwei Plugins mit: eine Liste mit Seitennavigation und eine Detailansicht, siehe [Darstellung im Frontend](#darstellung-im-frontend).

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

### 3. Frontend einrichten
1. TypoScript einbinden: in Sites mit Site Sets das Set *Campus Mails Connector* (`brainappeal/campus-mails-connector`) als Abhängigkeit der Site eintragen, sonst im Root-Template das statische TypoScript *Campus Mails Connector*.
2. Eine Seite mit dem Plugin *Newsletter: Liste* anlegen. Unter *Ausgangspunkt* den Ordner mit den Newslettern wählen, unter *Detailseite* die Seite aus Schritt 3.
3. Eine Seite mit dem Plugin *Newsletter: Detailansicht* anlegen (z. B. als Unterseite, im Menü verborgen). Optional die Listenseite für den Link „Zurück zur Liste“ wählen.
4. Optional sprechende URLs über Route Enhancer, siehe [Darstellung im Frontend](#darstellung-im-frontend).

### 4. Import ausführen
```bash
vendor/bin/typo3 campusmails:import https://mails.example.org 123
```

| Argument / Option | Bedeutung |
|---|---|
| `base-url` | Adresse der Campus-Mails-Instanz |
| `pid` | uid des Ordners für die Newsletter |
| `--api-key` | API-Key; Standard: Umgebungsvariable `CAMPUS_MAILS_API_KEY` |
| `--folder` | Zielordner für Bilder und Anhänge, Standard `1:/campus_mails/`; jeder Newsletter erhält einen Unterordner |
| `--language` | Sprache (`sys_language_uid`) der importierten Newsletter, Standard `0`, `-1` = alle Sprachen; Campus Mails liefert keine Sprache |
| `--since` | nur Newsletter, die an oder nach diesem Datum angelegt wurden (ISO 8601, z. B. `2026-01-01`); gilt für jeden Lauf |
| `--until` | nur Newsletter, die bis zu diesem Datum angelegt wurden; ein Datum ohne Uhrzeit schließt den ganzen Tag ein |
| `--mandator` | nur Newsletter dieser Mandanten von Campus Mails (IDs, durch Komma getrennt), z. B. für ein Archiv je Mandant |
| `--partial` | nur die seit dem letzten Lauf angelegten Newsletter abfragen; schneller, löscht aber nichts (siehe unten) |
| `--limit` | höchstens so viele neue Newsletter je Lauf verarbeiten, `0` = alle |
| `--download-delay` | Pause zwischen zwei Datei-Downloads in Sekunden, Standard `1`; `0`, wenn der TYPO3-Server von der Ratenbegrenzung ausgenommen ist |
| `--hide-new` | neu importierte Newsletter versteckt anlegen (`hidden=1`), z. B. um Test-Newsletter nicht auf der Webseite zu zeigen; vorhandene Newsletter bleiben unverändert. Campus Mails liefert kein Versteckt-Kennzeichen. |

Beispiel: alle Newsletter, die 2026 angelegt wurden: `--since=2026-01-01 --until=2026-12-31`.

Mehrsprachige Seiten: Mit `--language=-1` erscheinen die Newsletter in allen Sprachen der Site. Mit `0` erscheinen sie nur in der Standardsprache und in Sprachen mit Fallback.

Der Zielordner muss in einem öffentlichen Speicher liegen (z. B. `fileadmin`).

### 5. Regelmäßig ausführen
Im Scheduler einen Task „Konsolenbefehle ausführen“ (*Execute console commands*) mit dem Befehl `campusmails:import` anlegen, z. B. stündlich.
Für jede Campus-Mails-Instanz (bzw. jeden Mandanten bei `--mandator`) wird ein eigener Task angelegt.
Schlägt der Task fehl (z. B. unbekannte `pid`, abgelehnter API-Key, fehlgeschlagene Newsletter), zeigt der Scheduler die Fehlermeldung des Imports an; Details stehen im Protokoll.

Bei sehr vielen Newslettern kann der häufige Task mit `--partial` laufen und ein zweiter Task ohne `--partial` z. B. einmal täglich, siehe [Ablauf](#ablauf).

## Ablauf
* Standardmäßig fragt jeder Lauf alle Newsletter ab (eingeschränkt durch `--since`, `--until` und `--mandator`):
  * Neue Newsletter werden importiert. Das gilt auch für ältere Newsletter, deren Webansicht erst nachträglich erlaubt wurde.
  * Newsletter, die Campus Mails nicht mehr auflistet (gelöscht oder Webansicht abgeschaltet), werden in TYPO3 gelöscht (`deleted=1`, über den Papierkorb wiederherstellbar).
    Betroffen sind nur Newsletter derselben Instanz innerhalb von `--since`, `--until` und `--mandator`.
    Zur Sicherheit wird nichts gelöscht, wenn die Liste nicht vollständig geladen werden konnte, ungültige Einträge enthält oder leer ist (z. B. bei falschem Mandanten); dann erscheint eine Warnung.
  * Taucht ein so gelöschter Newsletter in Campus Mails wieder auf, wird er erneut importiert.
* Mit `--partial` fragt der Lauf nur die Newsletter ab, die seit dem letzten Stand in Campus Mails angelegt wurden (`createdAt`), und löscht nichts.
  Der Stand wird je Campus-Mails-Instanz in der TYPO3-Registry gespeichert, bei `--mandator` je Kombination aus Instanz und Mandanten.
  Liegt `--since` nach dem gespeicherten Stand, beginnt der Lauf bei `--since`.
* Bereits importierte Newsletter werden über ihren Schlüssel übersprungen. Das gilt auch für Newsletter, die in TYPO3 von Hand gelöscht wurden; sie werden nicht erneut importiert.
* Campus Mails meldet keine Änderungen. Importierte Newsletter werden deshalb nicht aktualisiert; das Kennzeichen „versteckt“ bleibt ebenfalls erhalten.
* Mit `--limit` liest ein vollständiger Lauf die Liste trotzdem bis zum Ende, damit der Löschabgleich vollständig ist.
* Bilder und Anhänge sind in Campus Mails nur bis zu ihrem Ablaufdatum abrufbar. Abgelaufene Dateien liefert die API nicht mehr in `images` und `attachments`, im HTML können sie aber noch verlinkt sein.
  * Schlägt ein Download vorübergehend fehl (z. B. Serverfehler, Zeitüberschreitung), wird der Newsletter nicht angelegt und beim nächsten Lauf erneut versucht.
  * Ist eine Datei endgültig nicht verfügbar (HTTP 410: abgelaufen, HTTP 404: unbekannt) oder lehnt der Dateispeicher sie ab, wird der Newsletter ohne diese Datei angelegt und eine Warnung ausgegeben. Der Link im HTML zeigt dann weiter auf Campus Mails. So blockiert eine einzelne Datei nicht alle folgenden Läufe.
  * Für Tests in Campus Mails eine lange Ablaufzeit der Anhänge wählen.
* Campus Mails begrenzt die Zahl der Anfragen. Dateien werden deshalb nacheinander mit einer Pause geladen (`--download-delay`). Antwortet der Server mit HTTP 429, wartet der Import die Zeit aus `Retry-After` ab (mindestens 5 Sekunden, steigend) und versucht es erneut.
  Alle Anfragen senden den User-Agent `TYPO3-CampusMailsConnector`. Damit kann Campus Mails den TYPO3-Server von der Begrenzung ausnehmen (alternativ über die IP-Adresse).
* TYPO3 akzeptiert nur Dateien, deren Endung zum Inhalt passt. Passt die Endung aus Campus Mails nicht (z. B. `.png` für ein JPEG), wird sie anhand des erkannten MIME-Typs korrigiert.
* Dateien mit gleichem Inhalt werden nur einmal gespeichert (Abgleich über SHA-1).
* Im HTML verlinkte Dateien von Campus Mails, die nicht als Bild oder Anhang geliefert werden, werden ebenfalls heruntergeladen, soweit verfügbar, und im Feld „Weitere im HTML verwendete Dateien“ referenziert.
  Bilder anderer Server (z. B. der Hochschule) bleiben extern verlinkt.
* Der Link zur Webansicht in Campus Mails wird aus dem HTML entfernt: der Abschnitt zwischen `<!-- SECTION_BEGIN:webViewLink -->` und `<!-- SECTION_END:webViewLink -->`, außerdem alle übrigen Abschnittsmarkierungen und sonstige Links auf die Webansicht.
  Ebenso entfernt werden Skripte, Event-Handler-Attribute und `javascript:`-Links.
* Gleichzeitige Läufe für dieselbe Instanz werden durch eine Sperre verhindert.

Protokoll: `var/log/typo3_campus_mails_connector_*.log` (im Kontext *Development* mit Debug-Ausgaben, sonst ab Warnungen).

## Darstellung im Frontend

### Plugins
| Plugin | Inhalt | Einstellungen |
|---|---|---|
| *Newsletter: Liste* | Betreff und Versanddatum, neueste zuerst, mit Seitennavigation | Ausgangspunkt (Ordner), Detailseite, Newsletter pro Seite |
| *Newsletter: Detailansicht* | Betreff, Versanddatum, der Newsletter in einem `iframe`, Anhänge zum Download | Listenseite für den Link zurück |

Der Betreff des Newsletters wird als Seitentitel der Detailseite verwendet. Unbekannte oder versteckte Newsletter ergeben „404 Not Found“.

### Newsletter im iframe
Der Newsletter ist ein vollständiges HTML-Dokument mit eigenen Styles und wird deshalb nicht direkt in die Seite eingefügt.
Die Detailansicht lädt ihn in ein `iframe` über einen eigenen Seitentyp (`typeNum` `1762870`, Konstante `plugin.tx_campusmailsconnector.htmlPageType`):

* Der Seitentyp gibt nur das HTML des Newsletters aus, mit eigenem `Content-Security-Policy`-Header (Konstante `plugin.tx_campusmailsconnector.htmlContentSecurityPolicy`).
  Dieser ersetzt die CSP der Webseite, die Inline-Styles des Newsletters sonst blockieren würde. Die TYPO3-Core-CSP greift nicht, wenn bereits ein Header gesetzt ist; für EXT:brain_frontend_csp wird `config.CSPHeader.enable = 0` gesetzt. Andere CSP-Lösungen müssen für diesen Seitentyp ebenfalls abgeschaltet werden.
* Die CSP-Direktive `sandbox` und das `sandbox`-Attribut des `iframe` (jeweils ohne `allow-scripts`) verhindern Skripte, auch wenn die URL direkt aufgerufen wird.
  `allow-same-origin` erlaubt dem Skript `NewsletterFrame.js` der Detailseite, die Höhe des `iframe` an den Inhalt anzupassen.
* Links im Newsletter öffnen sich in einem neuen Fenster (`<base target="_blank">`).
* Die CSP der Webseite muss das `iframe` von der eigenen Domain erlauben (`frame-src 'self'` bzw. `default-src 'self'`).
* Die Standard-CSP des Newsletters erlaubt Bilder, Styles und Schriften von `https:`, weil Newsletter Bilder anderer Server enthalten können. Für mehr Datenschutz auf `'self' data:` einschränken; externe Bilder fehlen dann.

### Templates und Einstellungen
Die Templates liegen in `Resources/Private/Templates/Newsletter/` und können über die Konstanten `plugin.tx_campusmailsconnector.view.templateRootPath` (sowie `partialRootPath`, `layoutRootPath`) überschrieben werden.
Weitere Konstanten: `persistence.storagePid`, `settings.detailPid`, `settings.itemsPerPage`, `settings.dateFormat`. Werte aus dem Plugin haben Vorrang, leere Werte im Plugin überschreiben die Konstanten nicht.

### CSS-Klassen
Wie bei EXT:powermail erhalten die HTML-Elemente zusätzlich zu den eigenen Klassen (`campus-mails-newsletter…`) Klassen aus TypoScript.
Standard sind Klassen von Bootstrap 5. Sie werden über die Konstanten bzw. Site-Settings `plugin.tx_campusmailsconnector.settings.styles.framework.*` geändert (Kategorie „CSS classes“), z. B.:

```typoscript
plugin.tx_campusmailsconnector.settings.styles.framework {
    listClasses = list-unstyled
    backLinkClasses = button
}
```

| Konstante | Element | Standard |
|---|---|---|
| `listClasses` | Liste der Newsletter (`ul`) | `list-group list-group-flush` |
| `listItemClasses` | Newsletter in der Liste (`li`) | `list-group-item` |
| `listDateClasses` | Versanddatum in der Liste | `d-block small text-body-secondary` |
| `listLinkClasses` | Link zur Detailansicht | – |
| `listEmptyClasses` | Hinweis „keine Newsletter“ | `alert alert-info` |
| `paginationNavClasses` | `nav` der Seitennavigation | `mt-4` |
| `paginationClasses` | Liste der Seitennavigation (`ul`) | `pagination` |
| `paginationItemClasses` | Eintrag der Seitennavigation (`li`) | `page-item` |
| `paginationItemActiveClasses` | zusätzlich: aktuelle Seite | `active` |
| `paginationItemDisabledClasses` | zusätzlich: Auslassung (…) | `disabled` |
| `paginationLinkClasses` | Link der Seitennavigation | `page-link` |
| `detailClasses` | Newsletter in der Detailansicht (`article`) | – |
| `detailHeaderClasses` | Kopfbereich der Detailansicht | `mb-4` |
| `detailSubjectClasses` | Betreff (`h1`) | – |
| `detailDateClasses` | Versanddatum der Detailansicht | `text-body-secondary` |
| `detailFrameClasses` | `iframe` des Newsletters | – |
| `attachmentsClasses` | Abschnitt der Anhänge | `mt-4` |
| `attachmentListClasses` | Liste der Anhänge (`ul`) | `list-unstyled` |
| `attachmentLinkClasses` | Download-Link eines Anhangs | – |
| `backClasses` | Absatz mit dem Link zurück | `mt-4` |
| `backLinkClasses` | Link zurück zur Liste | `btn btn-outline-secondary` |

Das Markup ist schlicht und verwendet für die Seitennavigation die Klassen von Bootstrap (`pagination`, `page-item`, `page-link`).

### Sprechende URLs
Beispiel für die Site-Konfiguration. Der Pfad der Seitennavigation darf sich nicht mit anderen Route Enhancern ohne `limitToPages` überschneiden (z. B. `/seite-{page}` von EXT:news).
```yaml
routeEnhancers:
  CampusMailsNewsletterList:
    type: Extbase
    extension: CampusMailsConnector
    plugin: NewsletterList
    routes:
      - { routePath: '/seite/{page}', _controller: 'Newsletter::list', _arguments: { page: currentPage } }
    defaultController: 'Newsletter::list'
    requirements: { page: '\d+' }
    aspects:
      page: { type: StaticRangeMapper, start: '1', end: '1000' }
  CampusMailsNewsletterShow:
    type: Extbase
    extension: CampusMailsConnector
    plugin: NewsletterShow
    routes:
      - { routePath: '/{newsletter}', _controller: 'Newsletter::show' }
    defaultController: 'Newsletter::show'
    aspects:
      newsletter: { type: PersistedAliasMapper, tableName: tx_campusmailsconnector_domain_model_newsletter, routeFieldName: slug }
  CampusMailsNewsletterHtml:
    type: Extbase
    extension: CampusMailsConnector
    plugin: NewsletterHtml
    routes:
      - { routePath: '/{newsletter}/html', _controller: 'Newsletter::html' }
    defaultController: 'Newsletter::html'
    aspects:
      newsletter: { type: PersistedAliasMapper, tableName: tx_campusmailsconnector_domain_model_newsletter, routeFieldName: slug }
```
Das Feld `slug` wird beim Import aus dem Betreff erzeugt; gleiche Betreffe erhalten eine Nummer.

### Cache und eigene Ausgaben
* Liste und Detailansicht setzen die Cache-Tags `tx_campusmailsconnector_domain_model_newsletter` bzw. `tx_campusmailsconnector_domain_model_newsletter_<uid>`. Der Import leert diese Tags, neue Newsletter erscheinen sofort.
* Für eigene Ausgaben stehen das Extbase-Model `BrainAppeal\CampusMailsConnector\Domain\Model\Newsletter` und das Repository `NewsletterRepository` (sortiert nach Versanddatum, neueste zuerst) zur Verfügung.
* Bild- und Datei-URLs im HTML beginnen mit `/fileadmin/...`. Bei einer Installation in einem Unterverzeichnis müssen sie angepasst werden.

## Entwicklung
```bash
vendor/bin/phpunit -c packages/campus_mails_connector/Build/phpunit/UnitTests.xml
vendor/bin/phpstan analyse -c packages/campus_mails_connector/.phpstan/phpstan.neon
```
