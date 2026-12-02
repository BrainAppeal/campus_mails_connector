# Campus Mails Connector

**Newsletter aus Campus Mails automatisch im TYPO3-Newsletter-Archiv**

Die TYPO3-Erweiterung *Campus Mails Connector* von Brain Appeal übernimmt Newsletter, die mit Campus Mails versendet wurden, automatisch in Ihre TYPO3-Webseite. Dort stehen sie dauerhaft als Newsletter-Archiv zur Verfügung, mit Originalgestaltung, Bildern und Anhängen.

Dieses Dokument richtet sich an zwei Zielgruppen:

* **Teil 1: Redaktion und Anwender** – was die Erweiterung macht und was Sie beachten sollten
* **Teil 2: Integratoren** – Installation und Einrichtung

Unterstützte TYPO3-Versionen: 13.4 LTS und 14.3 LTS.

## Teil 1: Für Redaktion und Anwender

### So funktioniert es

1. **Sie arbeiten wie gewohnt in Campus Mails.** Sie erstellen und versenden Ihre Newsletter wie bisher. Damit ein Newsletter auf die Webseite übernommen wird, muss in Campus Mails die **Webansicht** erlaubt sein.
2. **TYPO3 fragt regelmäßig bei Campus Mails nach.** Wie oft, legt Ihr Integrator bzw. Ihre Agentur fest, üblich ist **stündlich**. Ein neuer Newsletter erscheint spätestens nach dem nächsten Abruf auf der Webseite.
3. **Übernommen werden die Newsletter der eingestellten Mandanten.** Welche Mandanten das sind, legt Ihr Integrator bei der Einrichtung des Abrufs fest. Haben Sie mehrere Mandanten, können alle zusammen in ein Archiv übernommen werden oder jeder Mandant in ein eigenes Archiv, z. B. für verschiedene Bereiche der Webseite. Ein Stichtag ist ebenfalls möglich, z. B. „alle Newsletter ab 2026“.
4. **Die Newsletter werden vollständig in TYPO3 gespeichert**, mit Bildern und Anhängen. Sie sind damit unabhängig von Campus Mails verfügbar, auch nachdem die Dateien in Campus Mails abgelaufen sind.
5. **Löschungen werden nachgezogen.** Löschen Sie einen Newsletter in Campus Mails oder schalten Sie seine Webansicht ab, wird er beim nächsten Abruf auch auf der Webseite entfernt. Erlauben Sie die Webansicht eines älteren Newsletters nachträglich, wird er beim nächsten Abruf übernommen.
6. **Änderungen werden nicht nachgezogen.** Campus Mails meldet nicht, ob ein bereits versendeter Newsletter geändert wurde. Ein einmal übernommener Newsletter bleibt deshalb so, wie er beim Abruf war. Soll ein korrigierter Newsletter erneut übernommen werden, kann Ihr Integrator das veranlassen.

### Übertragen werden

* Betreff und Versanddatum
* der Newsletter so, wie Ihre Empfänger ihn erhalten haben, mit Gestaltung
* Bilder und Anhänge sowie weitere im Newsletter verlinkte Dateien aus Campus Mails
* der Mandant (Nummer und Name)

### Nicht übertragen werden

* Empfänger und deren Daten
* persönliche Anrede und andere Personalisierung: Übernommen wird die Webansicht des Newsletters, die neutral dargestellt wird
* Abmelde- und Profillinks
* Öffnungs- und Klickstatistiken
* der Link „Zur Webansicht“ in Campus Mails: Er wird entfernt, weil er im Archiv überflüssig ist
* Vorschautext und Sprache: Beides liefert Campus Mails nicht. In welcher Sprache Ihrer Webseite die Newsletter erscheinen, legt Ihr Integrator fest.

### Datenschutz und Sicherheit

* Die Webansicht enthält keine Zählpixel, die Links führen direkt zum Ziel. Aufrufe und Klicks auf Ihrer Webseite werden also nicht an Campus Mails gemeldet.
* Bilder und Anhänge werden von Ihrem eigenen Webserver ausgeliefert. Ausnahmen:
  * Bilder anderer Server, z. B. Ihrer Hochschule, bleiben extern verlinkt.
  * Eine Datei, die beim Abruf in Campus Mails bereits abgelaufen war, kann nicht übernommen werden. Ihr Link zeigt dann weiter auf Campus Mails.
* Skripte werden aus dem Newsletter entfernt. Auf der Webseite wird der Newsletter zusätzlich abgeschirmt angezeigt, sodass er die Seite nicht beeinflussen kann.
* TYPO3 erhält von Campus Mails nur Lesezugriff auf die Newsletter, keinen Zugriff auf Empfänger oder andere Daten.

### Darstellung auf der Webseite

Die Erweiterung bringt zwei Ansichten mit, die Sie als Inhaltselemente auf beliebigen Seiten einsetzen:

| Ansicht | Inhalt |
|---|---|
| **Newsletter: Liste** | Betreff und Versanddatum, neueste zuerst, mit Seitennavigation |
| **Newsletter: Detailansicht** | Betreff, Versanddatum, der Newsletter in Originalgestaltung, Anhänge zum Download, Link zurück zur Liste |

Der Betreff wird als Seitentitel der Detailansicht verwendet. Die mitgelieferte Gestaltung ist bewusst schlicht. Die Anpassung an das Design Ihrer Webseite übernimmt Ihr Integrator bzw. Ihre Agentur.

### Welche Newsletter auf der Webseite erscheinen

* **In Campus Mails** entscheidet die Webansicht: Übernommen werden alle Newsletter der eingestellten Mandanten, für die die Webansicht erlaubt ist. Eine gesonderte Freigabe für die Webseite gibt es in Campus Mails nicht.
* **In TYPO3** können Sie einzelne Newsletter verbergen oder löschen, wie andere Datensätze auch. Ein in TYPO3 gelöschter Newsletter wird nicht erneut übernommen. Ein verborgener Newsletter bleibt auch bei späteren Abrufen verborgen.
* **Freigabe in TYPO3 (optional):** Auf Wunsch übernimmt TYPO3 neue Newsletter zunächst verborgen. Sie erscheinen dann erst, wenn eine Redakteurin oder ein Redakteur sie in TYPO3 sichtbar schaltet. So bleiben z. B. Test-Newsletter von der Webseite fern.

### Häufige Fragen

**Ich habe einen Newsletter versendet. Wann erscheint er auf der Webseite?**
Nach dem nächsten Abruf, bei stündlichem Abruf also spätestens nach einer Stunde. Voraussetzung ist, dass die Webansicht erlaubt ist.

**Ich habe die Webansicht eines älteren Newsletters erst nachträglich erlaubt.**
Er wird beim nächsten Abruf übernommen.

**Ich habe einen Newsletter in Campus Mails korrigiert.**
Die Korrektur wird nicht automatisch übernommen. Wenden Sie sich an Ihren Integrator, er kann den Newsletter erneut übernehmen lassen.

**Ein Newsletter soll nicht mehr auf der Webseite erscheinen.**
Löschen Sie ihn in Campus Mails oder schalten Sie seine Webansicht ab; beim nächsten Abruf wird er entfernt. Alternativ verbergen oder löschen Sie ihn direkt in TYPO3.

**Was muss ich bei Anhängen beachten?**
Anhänge sind in Campus Mails nur bis zu ihrem Ablaufdatum abrufbar. Wählen Sie eine Ablaufzeit, die mindestens bis zum nächsten Abruf reicht. Danach sind die Dateien dauerhaft in TYPO3 gespeichert.

<div class="pagebreak"></div>

## Teil 2: Für Integratoren

### Voraussetzungen

* TYPO3 13.4 LTS oder 14.3 LTS, Installation per Composer, PHP 8.2 oder neuer
* Systemerweiterung *Scheduler* für den regelmäßigen Abruf
* ein öffentlicher Dateispeicher (z. B. `fileadmin`) für Bilder und Anhänge
* ein API-Key der Campus-Mails-Instanz
* Der TYPO3-Server muss die Campus-Mails-Instanz per HTTPS erreichen.

### 1. API-Key in Campus Mails anlegen

1. Im Backend von Campus Mails *API → API-Keys* öffnen und *API Key erstellen* wählen.
2. Eine Bezeichnung vergeben (z. B. „TYPO3 Newsletter-Archiv“) und *Aktiv* setzen.
3. Unter *Zusätzliche Datengruppen* nur **nur Newsletter lesen (Newsletter-API)** anhaken.
4. Speichern und den angezeigten *Key* übernehmen.

<span class="text-warning">Ohne den Haken bei „nur Newsletter lesen“ darf der Key alle Daten der API lesen, auch Benutzer.</span>

### 2. Erweiterung installieren

```bash
composer require brainappeal/campus_mails_connector
vendor/bin/typo3 extension:setup
```

### 3. TYPO3 vorbereiten

1. Einen Ordner (Seitentyp „Ordner“) für die Newsletter-Datensätze anlegen und dessen uid notieren.
2. Den API-Key als Umgebungsvariable `CAMPUS_MAILS_API_KEY` hinterlegen, z. B. in der `.env` des Servers. So landet der Key weder im Scheduler-Task noch in Datenbank-Dumps. Alternativ kann er mit der Option `--api-key` übergeben werden.

### 4. Frontend einrichten

1. **TypoScript einbinden:** In Sites mit Site Sets das Set *Campus Mails Connector* (`brainappeal/campus-mails-connector`) als Abhängigkeit der Site eintragen. Ohne Site Sets im Root-Template das statische TypoScript *Campus Mails Connector* einbinden.
2. **Listenseite:** Eine Seite mit dem Plugin *Newsletter: Liste* anlegen. Unter *Ausgangspunkt* den Ordner mit den Newslettern wählen, unter *Detailseite* die Seite aus Schritt 3.
3. **Detailseite:** Eine Seite mit dem Plugin *Newsletter: Detailansicht* anlegen, z. B. als Unterseite der Listenseite, im Menü verborgen. Optional die Listenseite für den Link „Zurück zur Liste“ wählen.
4. **Sprechende URLs (optional):** Route Enhancer in der Site-Konfiguration eintragen, Beispiel siehe README der Erweiterung.
5. **Content-Security-Policy:** Die Detailansicht lädt den Newsletter in ein `iframe` von der eigenen Domain. Die CSP der Webseite muss das erlauben (`frame-src 'self'` bzw. `default-src 'self'`).

### 5. Ersten Import ausführen

```bash
vendor/bin/typo3 campusmails:import https://mails.example.org 123
```

Argumente: Adresse der Campus-Mails-Instanz und uid des Ordners. Wichtige Optionen:

| Option | Bedeutung |
|---|---|
| `--mandator=1,3` | nur Newsletter dieser Mandanten (IDs, durch Komma getrennt); ohne Angabe: alle Mandanten |
| `--since=2026-01-01` | nur Newsletter, die ab diesem Datum angelegt wurden |
| `--until=2026-12-31` | nur Newsletter, die bis zu diesem Datum angelegt wurden |
| `--language=0` | Sprache (`sys_language_uid`) der Newsletter; `-1` = alle Sprachen der Site |
| `--hide-new` | neue Newsletter verborgen anlegen; die Redaktion schaltet sie in TYPO3 frei |
| `--folder=1:/campus_mails/` | Zielordner für Bilder und Anhänge; jeder Newsletter erhält einen Unterordner |
| `--partial` | nur die seit dem letzten Lauf angelegten Newsletter abfragen; löscht nichts (siehe unten) |
| `--limit=10` | höchstens so viele neue Newsletter je Lauf übernehmen |
| `--download-delay=1` | Pause zwischen zwei Downloads in Sekunden (Ratenbegrenzung von Campus Mails) |

Die IDs der Mandanten stehen in jedem importierten Newsletter-Datensatz (Reiter *Import*, Feld *Mandanten-ID in Campus Mails*). Ein Test-Import ohne `--mandator`, z. B. in einen Testordner mit `--limit=5`, zeigt also, welche Mandanten es gibt.

### 6. Regelmäßigen Abruf einrichten

Im Scheduler einen Task **„Konsolenbefehle ausführen“** (*Execute console commands*) mit dem Befehl `campusmails:import` anlegen, Argumente und Optionen wie oben eintragen und die Häufigkeit festlegen, z. B. stündlich.

* Je Campus-Mails-Instanz wird ein Task angelegt. Für getrennte Archive je Mandant: je Mandant ein Task mit eigenem Ordner und `--mandator`.
* Schlägt der Task fehl (z. B. unbekannte Ordner-uid, abgelehnter API-Key), zeigt der Scheduler die Fehlermeldung an.
* Protokoll: `var/log/typo3_campus_mails_connector_*.log`

### Ablauf eines Abrufs

* **Vollständiger Abgleich (Standard):** Jeder Lauf fragt die Liste aller Newsletter ab, eingeschränkt durch `--since`, `--until` und `--mandator`.
  * Neue Newsletter werden mit Bildern und Anhängen übernommen. Bereits übernommene werden übersprungen.
  * Newsletter, die Campus Mails nicht mehr auflistet (gelöscht oder Webansicht abgeschaltet), werden in TYPO3 gelöscht. Sie bleiben im Papierkorb wiederherstellbar. Betroffen sind nur Newsletter im Bereich des Tasks.
  * Zur Sicherheit wird nichts gelöscht, wenn die Liste nicht vollständig geladen werden konnte, ungültige Einträge enthält oder leer ist (z. B. bei falschem Mandanten). Der Lauf meldet dann eine Warnung.
  * Taucht ein so gelöschter Newsletter in Campus Mails wieder auf, wird er erneut übernommen.
* **Teilabruf (`--partial`):** fragt nur die Newsletter ab, die seit dem letzten Lauf angelegt wurden, und löscht nichts. Sinnvoll bei sehr vielen Newslettern: häufiger Task mit `--partial`, zusätzlich z. B. täglich ein Task ohne.
* **Änderungen** werden nicht übernommen, weil Campus Mails sie nicht meldet. Ein Newsletter, den die Redaktion in TYPO3 gelöscht hat, wird nicht erneut übernommen.
* **Newsletter erneut übernehmen**, z. B. nach einer Korrektur in Campus Mails: den Datensatz in TYPO3 löschen und im Papierkorb endgültig löschen. Der nächste vollständige Abruf übernimmt ihn neu.
* **Dateien:** Bilder und Anhänge werden heruntergeladen, Dateien mit gleichem Inhalt nur einmal gespeichert. Das HTML verweist danach auf die lokalen Dateien.
  * Schlägt ein Download vorübergehend fehl, wird der Newsletter beim nächsten Lauf erneut versucht.
  * Ist eine Datei endgültig nicht mehr verfügbar (abgelaufen), wird der Newsletter ohne sie übernommen, mit Warnung.
* **Ratenbegrenzung:** Campus Mails begrenzt die Zahl der Anfragen. Downloads erfolgen deshalb nacheinander mit Pause. Alle Anfragen senden den User-Agent `TYPO3-CampusMailsConnector`. Darüber (oder über die IP-Adresse) kann Campus Mails den TYPO3-Server von der Begrenzung ausnehmen.

### Darstellung anpassen

* **Templates:** Eigene Pfade über die Konstanten bzw. Site-Settings `plugin.tx_campusmailsconnector.view.templateRootPath`, `partialRootPath` und `layoutRootPath`.
* **CSS-Klassen:** Wie bei EXT:powermail erhalten die HTML-Elemente zusätzliche Klassen aus TypoScript, standardmäßig Klassen von Bootstrap 5. Anpassung über `plugin.tx_campusmailsconnector.settings.styles.framework.*` (Kategorie „CSS classes“), z. B.:

```typoscript
plugin.tx_campusmailsconnector.settings.styles.framework {
    listClasses = list-unstyled
    paginationClasses = pagination justify-content-center
    backLinkClasses = button
}
```

* **Weitere Einstellungen:** Detailseite, Newsletter pro Seite und Datumsformat als Konstanten bzw. Site-Settings. Werte im Plugin haben Vorrang.
* **Newsletter im iframe:** Der Newsletter ist ein vollständiges HTML-Dokument mit eigenen Styles. Er wird deshalb über einen eigenen Seitentyp (`typeNum` 1762870) mit eigener Content-Security-Policy in ein abgeschirmtes `iframe` geladen. Die Höhe passt sich automatisch an den Inhalt an.

Die vollständige Liste der CSS-Klassen und Konstanten sowie ein Beispiel für sprechende URLs stehen im README der Erweiterung.
