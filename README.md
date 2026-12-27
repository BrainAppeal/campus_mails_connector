# TYPO3 Extension campus_mails_connector

[![TYPO3 13](https://img.shields.io/badge/TYPO3-13-green.svg)](https://get.typo3.org/version/13)
[![TYPO3 14](https://img.shields.io/badge/TYPO3-14-green.svg)](https://get.typo3.org/version/14)

## Campus Mails

Campus Mails ist eine DSGVO-konforme Massenmail- und Newsletter-Software, die insbesondere für die Anforderungen von Hochschulen, Universitäten und größeren Organisationen entwickelt wurde. Sie kann jedoch branchenübergreifend eingesetzt werden.

Im Gegensatz zu vielen klassischen Newsletter-Lösungen liegt der Fokus von Campus Mails auf der dezentralen Kommunikation unter Einhaltung zentraler Vorgaben. So können beispielsweise das Corporate Design und die Gestaltungsmöglichkeiten zentral festgelegt werden, während einzelne Nutzer und Abteilungen eigenständig E-Mails und Newsletter im Rahmen dieser Vorgaben erstellen und versenden können.

Ein weiterer Schwerpunkt liegt auf der Anbindung bestehender Datenquellen. Verteilerlisten können automatisiert auf Basis interner Datenbanken und Systeme, wie CRM-Systemen, Studierendenverwaltungssystemen oder LDAP-Verzeichnissen, erstellt und aktuell gehalten werden.

Neben den klassischen Funktionen einer Newsletter-Software bietet Campus Mails damit insbesondere Vorteile für Organisationen mit komplexen Strukturen, unterschiedlichen Nutzergruppen und hohen Anforderungen an Datenschutz und Corporate Design.

### Kernfunktionen und Besonderheiten

* DSGVO-konformer Versand von Newslettern und Massen-E-Mails
* Zentrale Vorgaben für Corporate Design und E-Mail-Vorlagen
* Dezentrale Erstellung und Versand von E-Mails innerhalb zentral definierter Gestaltungsvorgaben
* Automatisierte Verteilerlisten durch Anbindung bestehender Datenquellen und Drittsysteme
* Unterstützung dezentraler Organisationsstrukturen
* Klassische Newsletter- und E-Mail-Marketing-Funktionen

### Weitere Informationen

* [Informationen zu Campus Mails](https://www.academic-hero.de/produkte/campus-mails)
* [Online-Hilfe und Dokumentation zu Campus Mails](https://hilfe.academic-hero.de/campus-mails/dokumentation/startseite)


## Übersicht

Die Extension importiert versendete Newsletter mit freigegebener Webansicht aus Campus Mails, damit sie etwa in einem TYPO3-Newsletter-Archiv erscheinen. Sie speichert Betreff, Versanddatum, das HTML der Webansicht und den Campus-Mails-Mandanten (ID und Name). Verfügbare Bilder und Anhänge aus Campus Mails werden im TYPO3-Dateispeicher (FAL) abgelegt und im HTML lokal verlinkt. Externe oder beim Import nicht verfügbare Dateien können weiterhin extern verlinkt sein.

Für das Archiv stehen eine Liste mit Seitennavigation und eine Detailansicht zur Verfügung. [Darstellung im Frontend](#darstellung-im-frontend)

Wie Sie Newsletter für das Archiv freigeben, verbergen oder entfernen, steht in der [Anleitung für die Redaktion](Documentation/Beschreibung.md).

### Voraussetzungen

* TYPO3 13.4 LTS oder 14.3 LTS mit Composer und PHP ab 8.2
* Eine per HTTPS erreichbare Campus-Mails-Instanz mit Newsletter-API und ein API-Key mit der Berechtigung **nur Newsletter lesen (Newsletter-API)**
* Ein öffentlicher TYPO3-Dateispeicher für Bilder und Anhänge
* Optional die Systemerweiterung `typo3/cms-scheduler` für die regelmäßige Ausführung über den TYPO3-Planer

## Einrichtung

### 1. API-Key in Campus Mails anlegen

1. Im Backend von Campus Mails *API → API-Keys* öffnen und *API Key erstellen* wählen.
2. Bezeichnung vergeben (z. B. „TYPO3 Newsletter-Archiv“) und *Aktiv* setzen.
3. Unter *Zusätzliche Datengruppen* nur *nur Newsletter lesen (Newsletter-API)* anhaken.
4. Speichern und den angezeigten *Key* übernehmen.

Ohne den Haken bei „nur Newsletter lesen“ darf der Key alle Daten der API lesen, auch Benutzer.

### 2. TYPO3 vorbereiten

1. Die Extension nach der Bereitstellung auf Packagist mit `composer require brainappeal/campus_mails_connector` installieren. Anschließend `vendor/bin/typo3 extension:setup` ausführen.
2. Einen Ordner (Seitentyp „Ordner“) für die Newsletter-Datensätze anlegen und seine UID notieren. Das Feld mit dem HTML des Newsletters können Personen ohne Adminrechte nur bearbeiten, wenn es in ihrer Benutzergruppe unter *Erlaubte Ausschlussfelder* freigegeben ist.
3. Den API-Key als Umgebungsvariable `CAMPUS_MAILS_API_KEY` für den Prozess bereitstellen, der den Import ausführt. Bei zeitgesteuerter Ausführung ist das der Scheduler- oder Cron-Prozess. Für die manuelle Ausführung aus dem TYPO3-Backend muss der PHP-Webprozess die Variable ebenfalls erhalten. Eine `.env`-Datei genügt, wenn das Projekt ihre Werte in die Prozessumgebung lädt (der Import liest über `getenv()`). Wird der Key als Scheduler-Option `--api-key` hinterlegt, wird er in der Datenbank gespeichert. TYPO3 14.3 zeigt ihn auch in der Aufgabenübersicht an.

### 3. Frontend einrichten

1. In Sites mit Site Sets das Set *Campus Mails Connector* (`brainappeal/campus-mails-connector`) als Abhängigkeit der Site eintragen. In Sites mit klassischem TypoScript das statische Template *Campus Mails Connector* im Root-Template einbinden.
2. Die Listenseite und die Detailseite anlegen. Die Detailseite kann eine im Menü verborgene Unterseite der Listenseite sein.
3. Auf der Listenseite das Plugin *Newsletter: Liste* einfügen. Als *Ausgangspunkt* den Ordner mit den Newsletter-Datensätzen und unter *Detailseite* die Detailseite auswählen.
4. Auf der Detailseite das Plugin *Newsletter: Detailansicht* einfügen. Optional unter *Listenseite* das Ziel für den Link „Zurück zur Liste“ auswählen.
5. Bei einer eigenen Content Security Policy gleichursprüngliche Frames erlauben. Sprechende URLs lassen sich optional über Route Enhancer einrichten. [Darstellung im Frontend](#darstellung-im-frontend)

### 4. Import ausführen

```bash
vendor/bin/typo3 campusmails:import https://mails.example.org 123
```

| Argument / Option | Bedeutung |
|---|---|
| `base-url` | Basisadresse der Campus-Mails-Instanz, z. B. `https://mails.example.org`. Der Import folgt bei API-Anfragen keinen Weiterleitungen, damit der API-Key nicht an andere Server gelangt. Deshalb die endgültige Adresse mit `https://` angeben. Bei `http://` wird der API-Key unverschlüsselt übertragen, der Import gibt dann eine Warnung aus. Benutzername und Passwort in der Adresse sind nicht erlaubt. |
| `pid` | UID des Ordners für die Newsletter |
| `--api-key` | API-Key. Ohne diese Option verwendet der Import die Umgebungsvariable `CAMPUS_MAILS_API_KEY`. |
| `--folder` | Zielordner im Format `<Speicher-UID>:/<Pfad>/`, standardmäßig `1:/campus_mails/`. Neue Dateien werden je Newsletter in einem Unterordner abgelegt. |
| `--language` | Sprache (`sys_language_uid`) der importierten Newsletter, Standard `0`, `-1` = alle Sprachen; Campus Mails liefert keine Sprache |
| `--since` | nur Newsletter, die an oder nach diesem Datum angelegt wurden (ISO 8601, z. B. `2026-01-01`); gilt für jeden Lauf |
| `--until` | nur Newsletter, die vor diesem Zeitpunkt angelegt wurden. Ein Datum ohne Uhrzeit schließt den ganzen Kalendertag ein. |
| `--mandator` | nur Newsletter dieser Mandanten von Campus Mails (IDs, durch Komma getrennt), z. B. für ein Archiv je Mandant |
| `--partial` | Abfrage ab dem gespeicherten Stand, ohne Löschabgleich. Für nachträglich freigegebene ältere Webansichten ist ein vollständiger Lauf nötig. |
| `--limit` | Höchstzahl neu importierter Newsletter je Lauf. Fehlgeschlagene Importversuche zählen getrennt: Der Lauf endet auch nach ebenso vielen, mindestens aber zehn Fehlschlägen. `0` bedeutet kein Limit (Standard). |
| `--download-delay` | Pause zwischen zwei Datei-Downloads in Sekunden, Standard `1`; `0`, wenn der TYPO3-Server von der Ratenbegrenzung ausgenommen ist |
| `--file-host` | weitere Hosts, von denen Bilder und Anhänge geladen werden dürfen (durch Komma getrennt, bei Bedarf mit Port), z. B. `files.example.org`. Nur nötig, wenn Campus Mails Dateien nicht über den Host der `base-url` ausliefert oder dorthin weiterleitet. |
| `--hide-new` | neu importierte Newsletter versteckt anlegen (`hidden=1`), z. B. um Test-Newsletter nicht auf der Webseite zu zeigen; vorhandene Newsletter bleiben unverändert. Campus Mails liefert kein Versteckt-Kennzeichen. |
| `--storage-days` | Aufbewahrungsfrist der Mailings in Campus Mails in Tagen (Einstellung *Löschen von Mailings*). Nicht mehr aufgelistete Newsletter, die jünger sind, löscht der Import auch dann, wenn sie älter als der älteste aufgelistete sind. `0` bedeutet unbekannt (Standard). Nicht höher als in Campus Mails angeben, sonst löscht der Import abgelaufene Newsletter aus dem Archiv. |
| `--delete-files` | mit den vom Import gelöschten Newslettern auch ihre Bilder und Anhänge aus dem Zielordner löschen, sofern sie nirgends sonst verwendet werden. Ein aus dem Papierkorb wiederhergestellter Newsletter hat diese Dateien dann nicht mehr. |

Beispiel: alle Newsletter, die 2026 angelegt wurden: `--since=2026-01-01 --until=2026-12-31`.

Auf mehrsprachigen Sites ordnet `--language=-1` die Newsletter allen Sprachen zu. Bei `0` hängt die Anzeige in anderen Sprachen von der Fallback-Konfiguration der Site ab.

Der angegebene Speicher muss existieren und öffentliche Datei-URLs liefern, z. B. `fileadmin`. Fehlende Ordner legt der Import beim ersten Gebrauch an. Auch bei verborgenen oder gelöschten Newsletter-Datensätzen können die Dateien über ihre direkten URLs erreichbar bleiben. Für vom Import gelöschte Newsletter lässt sich das mit `--delete-files` vermeiden.

### 5. Regelmäßig ausführen

* **TYPO3 13.4:** Unter *System → Planer* eine Aufgabe vom Typ *Konsolenbefehle ausführen* (*Execute console commands*) mit dem Befehl `campusmails:import` anlegen. Speichern und erneut öffnen, um die Argumente und Optionen einzugeben.
* **TYPO3 14.3:** Unter *Verwaltung → Planer* eine neue Aufgabe anlegen und `campusmails:import` direkt als Aufgabentyp auswählen. Die Argumente und Optionen stehen unter *Konfiguration des Befehls*.

Die Instanzadresse (`base-url`) und die UID des Datensatzordners (`pid`) eintragen, bei Bedarf die Optionen aus der Tabelle ergänzen und ein wiederkehrendes Intervall festlegen, z. B. eine Stunde.

Den Planer regelmäßig über `vendor/bin/typo3 scheduler:run` aufrufen, z. B. per Cron. Der Aufruf prüft, welche Aufgaben fällig sind. [Cron-Konfiguration für TYPO3 13.4](https://docs.typo3.org/c/typo3/cms-scheduler/13.4/en-us/Installation/CronJob/Index.html) · [Cron-Konfiguration für TYPO3 14.3](https://docs.typo3.org/c/typo3/cms-scheduler/14.3/en-us/Installation/CronJob/Index.html)

Pro Campus-Mails-Instanz eine eigene Aufgabe anlegen. Für getrennte Archive je Mandant je eine Aufgabe mit eigenem Datensatzordner und passendem `--mandator` konfigurieren. Der Datensatzordner begrenzt nur das Speicherziel. Bereits importierte Schlüssel und der Löschabgleich werden instanzweit ausgewertet. Für getrennte Archive auf derselben Instanz daher Mandantenfilter ohne Überschneidungen verwenden.

Bei fehlgeschlagenen Importen zeigt der Planer die Fehlermeldung an. Details stehen im [Importprotokoll](#ablauf). Bei großen Archiven lässt sich ein häufiger Teilabruf (`--partial`) mit einem vollständigen Lauf, etwa einmal täglich, kombinieren.

## Ablauf

* Standardmäßig fragt jeder Lauf alle Newsletter ab (eingeschränkt durch `--since`, `--until` und `--mandator`):
  * Neue Newsletter werden importiert. Das gilt auch für ältere Newsletter, deren Webansicht erst nachträglich erlaubt wurde.
  * Newsletter, die Campus Mails nicht mehr auflistet (gelöscht oder Webansicht abgeschaltet), werden in TYPO3 gelöscht (`deleted=1`, über den Papierkorb wiederherstellbar). Vorher fragt der Import jeden dieser Newsletter einzeln ab und behält ihn, wenn Campus Mails ihn noch liefert. Wiederhergestellte Newsletter löscht der Import nicht erneut.
  * Campus Mails löscht Mailings nach einer Frist automatisch (Einstellung *Löschen von Mailings*, Standard 185 Tage ab Erstellung). Im TYPO3-Archiv bleiben sie erhalten: Der Löschabgleich berücksichtigt nur Newsletter, die mindestens so neu sind wie der älteste noch aufgelistete.
    Die API unterscheidet nicht zwischen abgelaufenen und bewusst gelöschten Newslettern. Wird in Campus Mails gerade der älteste Newsletter gelöscht oder seine Webansicht abgeschaltet, bleibt er deshalb in TYPO3 stehen und muss dort gelöscht werden. Ist die Frist mit `--storage-days` angegeben, löscht der Import ihn innerhalb dieser Frist ebenfalls.
    Der Löschabgleich umfasst die Datensätze derselben Instanz innerhalb von `--since`, `--until` und `--mandator`, unabhängig vom Datensatzordner und von der Sprache.
    Bei einem Fehler beim Laden der Liste bricht der Import vor dem Löschabgleich ab. Gibt es Löschkandidaten, aber die Liste ist leer oder der Import hat Einträge ohne Schlüssel, Erstellungsdatum oder Detail-URL erkannt, überspringt er die Löschung und gibt eine Warnung aus. Das betrifft auch den Fall, dass die letzte Webansicht eines Archivs abgeschaltet wird.
  * Taucht ein so gelöschter Newsletter in Campus Mails wieder auf, wird er erneut importiert.
* Mit `--partial` beginnt die Abfrage beim gespeicherten Erstellungsdatum (`createdAt`, einschließlich) oder beim späteren Wert aus `--since`. Ohne gespeicherten Stand gelten die angegebenen Filter. Der Import speichert den Stand in der TYPO3-Registry je Kombination aus Instanz und Mandantenfilter. Er schiebt ihn bei einem fehlgeschlagenen Newsletter höchstens bis zum letzten davor verarbeiteten Newsletter vor. Ein vollständiger Lauf berücksichtigt auch zuvor übersprungene ältere Datensätze und führt den Löschabgleich durch.
* Bereits vorhandene Newsletter werden je Instanz anhand ihres Schlüssels übersprungen. Das gilt auch für in TYPO3 manuell gelöschte Datensätze. Änderungen an importierten Newslettern werden nicht übernommen. Die in TYPO3 festgelegte Sichtbarkeit bleibt erhalten.
* Für einen erneuten Import nach einer Korrektur kann eine Person mit entsprechender Berechtigung den Datensatz in TYPO3 und anschließend endgültig aus dem Papierkorb löschen. Der nächste vollständige Lauf kann ihn mit neuer UID und gegebenenfalls neuem Slug übernehmen, sofern Campus Mails ihn wieder im Abfragebereich liefert.
* Ein vollständiger Lauf liest die Liste auch nach Erreichen von `--limit` zu Ende und führt den Löschabgleich aus.
* Campus Mails liefert abgelaufene Bilder und Anhänge nicht mehr in `images` und `attachments`. Im HTML können die ursprünglichen URLs weiterhin stehen.
  * Schlägt der Download eines von der API gelisteten Bilds oder Anhangs vorübergehend fehl, wird der Newsletter beim nächsten passenden Lauf erneut versucht. Das Downloadlimit liegt bei 100 MiB pro Datei. Eine gelistete Datei über diesem Limit führt ebenfalls zu einem fehlgeschlagenen Importversuch.
  * Dateien lädt der Import nur vom Host der `base-url` und von den Hosts aus `--file-host`, auch nach Weiterleitungen. Verweist die API auf einen anderen Host, schlägt der Import des Newsletters mit einem Hinweis fehl. Nach Ergänzung des Hosts holt ihn der nächste passende Lauf nach.
  * Antwortet der Dateiserver mit HTTP 410 (abgelaufen) oder HTTP 404 (unbekannt) oder lehnt TYPO3 die Datei z. B. wegen ihrer Endung ab, importiert die Extension den Newsletter ohne die Datei und protokolliert eine Warnung. Vorhandene Links auf die Datei bleiben dann unverändert.
* Dateien werden nacheinander mit einer Pause geladen (`--download-delay`). Bei HTTP 429 berücksichtigt der Import `Retry-After` und wiederholt die Anfrage bis zu siebenmal. Die Wartezeit steigt mit den Versuchen und ist auf 60 Sekunden begrenzt.
  Alle Anfragen senden den User-Agent `TYPO3-CampusMailsConnector`, mit dem Campus Mails den TYPO3-Server von der Ratenbegrenzung ausnehmen kann. Alternativ ist das über die IP-Adresse möglich.
* TYPO3 akzeptiert nur Dateien, deren Endung zum Inhalt passt. Passt die Endung aus Campus Mails nicht (z. B. `.png` für ein JPEG), wird sie anhand des erkannten MIME-Typs korrigiert.
* Bei gleichem Dateiinhalt verwendet der Import eine vorhandene Datei im konfigurierten Zielordner oder dessen Unterordnern wieder (SHA-1-Abgleich).
* Im HTML verlinkte Dateien von Campus Mails, die die API nicht als Bild oder Anhang liefert, werden nach Möglichkeit heruntergeladen und im Feld „Weitere im HTML verwendete Dateien“ referenziert. Misslingt ein solcher Download, wird der Newsletter mit unverändertem Link und einer Warnung importiert.
  Bilder anderer Server (z. B. der Hochschule) bleiben extern verlinkt.
* Weil die Dateien öffentlich abgelegt werden, übernimmt der Import nur Bilder, PDF-, Office- und Textdokumente, Kalender- und Kontaktdateien, ZIP-Archive sowie Audio- und Videodateien. HTML-, XML- und JavaScript-Dateien lehnt er mit einer Warnung ab, auch wenn sie eine andere Endung tragen. Ein Link im Newsletter zeigt dann weiter auf Campus Mails.
* Der Import entfernt aus dem HTML den Abschnitt zwischen `<!-- SECTION_BEGIN:webViewLink -->` und `<!-- SECTION_END:webViewLink -->`, übrige Abschnittsmarkierungen und sonstige Links auf die Webansicht in Campus Mails. Er entfernt auch Skripte, Event-Handler-Attribute, `srcdoc` und `javascript:`-Links. Das ist nur ein zusätzlicher Schutz, entscheidend ist die [Darstellung im iframe](#newsletter-im-iframe).
* Gleichzeitige Läufe mit derselben Kombination aus Instanz und Mandantenfilter werden durch eine Sperre verhindert.

Das Importprotokoll liegt bei einer Composer-Installation unter `var/log/typo3_campus_mails_connector_*.log`. Im Anwendungskontext *Development* enthält es Debug-Ausgaben, in anderen Kontexten Einträge ab der Stufe *Warning*. Dazu gehören alle Warnungen des Imports und die Schlüssel der gelöschten Newsletter.

## Darstellung im Frontend

### Plugins
| Plugin | Inhalt | Einstellungen |
|---|---|---|
| *Newsletter: Liste* | Betreff und Versanddatum, neueste zuerst, mit Seitennavigation | Ausgangspunkt (Ordner), Detailseite, Newsletter pro Seite |
| *Newsletter: Detailansicht* | Betreff, Versanddatum, der Newsletter in einem `iframe`, Anhänge zum Download | Listenseite für den Link zurück |

Der Betreff des Newsletters wird als Seitentitel der Detailseite verwendet. Unbekannte oder versteckte Newsletter ergeben „404 Not Found“, ebenso Newsletter außerhalb des konfigurierten Ordners ([Einstellungen](#templates-und-einstellungen)).
Auch Seitenzahlen hinter der letzten Seite der Liste ergeben „404 Not Found“. Mehrere Listen auf derselben Seite teilen sich die Seitenzahl, daher je Seite nur eine Liste mit Seitennavigation einsetzen.

### Newsletter im iframe
Der Newsletter ist ein vollständiges HTML-Dokument mit eigenen Styles und wird deshalb nicht direkt in die Seite eingefügt.
Die Detailansicht lädt ihn in ein `iframe` über einen eigenen Seitentyp (`typeNum` `1762870`, Konstante `plugin.tx_campusmailsconnector.htmlPageType`):

* Der Seitentyp gibt nur das HTML des Newsletters aus, mit eigenem `Content-Security-Policy`-Header (Konstante `plugin.tx_campusmailsconnector.htmlContentSecurityPolicy`).
  Für EXT:brain_frontend_csp setzt die Extension auf diesem Seitentyp `config.CSPHeader.enable = 0`. Bei zusätzlichen CSP-Headern aus dem Webserver, einem Proxy oder einer anderen Extension gelten alle Richtlinien gleichzeitig. Auch diese Header müssen das Newsletter-HTML und seine eingebettete Darstellung erlauben.
  Einen CSP-Header aus `config.additionalHeaders` der Website ersetzt der Seitentyp durch seinen eigenen. Bei TypoScript gewinnt der Eintrag mit dem höchsten Schlüssel, deshalb verwendet die Extension `1762870010`. Eigene Einträge brauchen einen kleineren, rein numerischen Schlüssel, sonst geht die Direktive `sandbox` verloren.
* Die CSP-Direktive `sandbox` und das `sandbox`-Attribut des `iframe` (jeweils ohne `allow-scripts`) verhindern Skripte, auch wenn die URL direkt aufgerufen wird.
  `allow-same-origin` erlaubt dem Skript `NewsletterFrame.js` der Detailseite, die Höhe des `iframe` an den Inhalt anzupassen.
* Die Extension setzt als Standardziel für Links ein neues Fenster oder einen neuen Tab (`<base target="_blank">`), sofern das HTML noch kein `base`-Element enthält. Ein `target` direkt am Link hat Vorrang.
* Die CSP der Webseite muss das `iframe` von der eigenen Domain erlauben (`frame-src 'self'` bzw. `default-src 'self'`).
* Die Standard-CSP des Newsletters erlaubt Bilder, Styles und Schriften von `https:`. Beim Anzeigen können daher Anfragen an externe Server gehen. Wer das unterbinden will, entfernt `https:` aus `img-src`, `style-src` und `font-src` und behält die übrigen Direktiven bei. Externe Ressourcen sind dann nur mit einer Ausnahme verfügbar.

### Templates und Einstellungen
Die Templates liegen in `Resources/Private/Templates/Newsletter/` und können über die Konstanten `plugin.tx_campusmailsconnector.view.templateRootPath` (sowie `partialRootPath`, `layoutRootPath`) überschrieben werden.
Weitere Einstellungen unter `plugin.tx_campusmailsconnector` sind `persistence.storagePid`, `settings.detailPid`, `settings.itemsPerPage` (Standard `10`) und `settings.dateFormat` (Standard `d.m.Y`). Bei Site Sets stehen sie auch als Site-Settings zur Verfügung. Werte aus dem Listen-Plugin für Ausgangspunkt, Detailseite und Anzahl pro Seite haben Vorrang, sofern sie gesetzt sind. Die Listenseite für den Rücklink wird im Detail-Plugin gesetzt.

Ist `persistence.storagePid` gesetzt, zeigen Detailansicht und HTML-Ausgabe nur Newsletter aus diesen Ordnern (mehrere durch Komma getrennt), andere ergeben „404 Not Found“. Der Ausgangspunkt im Listen-Plugin wirkt nur auf die Liste. Für getrennte Archive, z. B. mit einem Archiv nur für angemeldete Personen, die Konstante deshalb je Detailseite passend setzen. Ohne sie zeigt jede Detailseite die Newsletter aller Ordner, auf die die Besucherin oder der Besucher zugreifen darf.

Ist der Zugriff auf den Ordner mit den Newslettern (oder über *Unterseiten einschließen* auf eine übergeordnete Seite) auf Benutzergruppen beschränkt, zeigen Detailansicht und HTML-Ausgabe die Newsletter nur diesen Gruppen, sonst „404 Not Found“. Ein Listen-Plugin mit diesem Ordner als Ausgangspunkt zeigt Betreff und Datum trotzdem an, seine Seite daher ebenso schützen. Bilder und Anhänge sind über ihre direkten URLs immer erreichbar.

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
Beispiel für die Site-Konfiguration mit `124` als UID der Listenseite und `125` als UID der Detailseite. Beide UIDs durch die eigenen Seiten-UIDs ersetzen und die Enhancer unter dem bestehenden Schlüssel `routeEnhancers` ergänzen. Routen anderer Plugins mit ähnlichen Pfaden ebenfalls über `limitToPages` auf ihre Seiten begrenzen.
```yaml
routeEnhancers:
  CampusMailsNewsletterList:
    type: Extbase
    limitToPages: [124]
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
    limitToPages: [125]
    extension: CampusMailsConnector
    plugin: NewsletterShow
    routes:
      - { routePath: '/{newsletter}', _controller: 'Newsletter::show' }
    defaultController: 'Newsletter::show'
    aspects:
      newsletter: { type: PersistedAliasMapper, tableName: tx_campusmailsconnector_domain_model_newsletter, routeFieldName: slug }
  CampusMailsNewsletterHtml:
    type: Extbase
    limitToPages: [125]
    extension: CampusMailsConnector
    plugin: NewsletterHtml
    routes:
      - { routePath: '/{newsletter}/html', _controller: 'Newsletter::html' }
    defaultController: 'Newsletter::html'
    aspects:
      newsletter: { type: PersistedAliasMapper, tableName: tx_campusmailsconnector_domain_model_newsletter, routeFieldName: slug }
```
Der Import erzeugt den `slug` aus dem Betreff und ergänzt bei Kollisionen im selben Datensatzordner eine Nummer. Bei mehreren Datensatzordnern können gleiche Slugs vorkommen. Für eindeutige sprechende URLs müssen die Slugs auch ordnerübergreifend eindeutig sein. Alternativ können die Detail- und HTML-Ausgabe die standardmäßigen URLs mit Datensatz-UID verwenden, indem die beiden zugehörigen Route Enhancer entfallen.

### Cache und eigene Ausgaben
* Die Liste setzt das Cache-Tag `tx_campusmailsconnector_domain_model_newsletter`. Detailansicht und HTML-Ausgabe verwenden `tx_campusmailsconnector_domain_model_newsletter_<uid>`. Der TYPO3-DataHandler invalidiert die betroffenen Cache-Einträge bei Änderungen an den Datensätzen.
* Für eigene Ausgaben stehen das Extbase-Model `BrainAppeal\CampusMailsConnector\Domain\Model\Newsletter` und das Repository `NewsletterRepository` (sortiert nach Versanddatum, neueste zuerst) zur Verfügung.
* Der Import macht relative FAL-URLs im Newsletter-HTML am Domain-Root absolut, z. B. `/fileadmin/...`. Bei TYPO3 in einem Unterverzeichnis muss der Dateispeicher URLs liefern, die unter der tatsächlichen öffentlichen Adresse erreichbar sind.

## Entwicklung

Im Integrationsprojekt mit installiertem PHPUnit und PHPStan ausführen.

```bash
vendor/bin/phpunit -c packages/campus_mails_connector/Build/phpunit/UnitTests.xml
vendor/bin/phpstan analyse -c packages/campus_mails_connector/.phpstan/phpstan.neon
```

## Lizenz

[GNU General Public License, Version 2](LICENCE)
