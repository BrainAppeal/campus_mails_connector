# Campus Mails Connector für die Redaktion

Die TYPO3-Erweiterung *Campus Mails Connector* von Brain Appeal übernimmt versendete Newsletter aus Campus Mails in das Newsletter-Archiv Ihrer TYPO3-Webseite. Die Liste zeigt Betreff und Versanddatum, neueste zuerst. In der Detailansicht sehen Leserinnen und Leser die Webansicht des Newsletters mit ihrer Gestaltung und können die übernommenen Anhänge herunterladen.

Die Installation, die Einrichtung des Imports und die Anpassung des Archivs sind in der [README für Integratoren](../README.md#einrichtung) beschrieben.

## Newsletter für das Archiv freigeben

1. Erstellen und versenden Sie Ihren Newsletter wie gewohnt in Campus Mails. Damit TYPO3 ihn übernehmen kann, muss für den Newsletter die **Webansicht** erlaubt sein.
2. TYPO3 ruft die Newsletter regelmäßig ab. Ihr Integrator legt das Intervall, die zu übernehmenden Mandanten und gegebenenfalls einen Zeitraum fest. Der Zeitraum bezieht sich auf das Erstellungsdatum in Campus Mails.
3. Nach einem erfolgreichen Abruf erscheint der Newsletter im Archiv, sofern er in TYPO3 sichtbar ist. Wenn das Archiv eine redaktionelle Freigabe vorsieht, werden neue Newsletter zunächst verborgen angelegt. Schalten Sie den Datensatz dann im TYPO3-Backend sichtbar.

## Welche Inhalte ins Archiv kommen

* TYPO3 übernimmt Betreff, Versanddatum, die Webansicht mit ihrer Gestaltung und den zugehörigen Campus-Mails-Mandanten. Empfängerlisten und Versandstatistiken gehören nicht zum Import.
* Die Erweiterung übernimmt Bilder, Anhänge und weitere verlinkte Dateien aus Campus Mails, soweit sie beim Abruf verfügbar sind. Dateien, die TYPO3 bereits gespeichert hat, bleiben nach Ablauf der ursprünglichen Download-Links verfügbar. Wählen Sie in Campus Mails eine Ablaufzeit, die ausreichend Zeit für den Abruf lässt.
* Bilder und andere Ressourcen von externen Servern können beim Anzeigen des Newsletters weiterhin von dort geladen werden. Die Extension entfernt den Link zur Campus-Mails-Webansicht aus dem importierten HTML und zeigt den Newsletter in einem in TYPO3 eingebetteten Frame an.
* Bilder und Anhänge liegen in einem öffentlichen Dateispeicher. Wenn Sie einen Newsletter in TYPO3 verbergen oder löschen, können seine Dateien über ihre direkten URLs weiterhin erreichbar sein. Ihr Integrator kann einstellen, dass der Import die Dateien der in Campus Mails zurückgezogenen Newsletter mit löscht.

## Nach der Veröffentlichung

### Ich habe die Webansicht eines älteren Newsletters nachträglich erlaubt

Der nächste erfolgreiche vollständige Abgleich kann ihn übernehmen, wenn er in den eingestellten Zeitraum und Mandantenfilter fällt.

### Ich habe den Newsletter in Campus Mails korrigiert

Änderungen an bereits importierten Newslettern werden nicht automatisch übernommen. Ihr Integrator kann [einen erneuten Import veranlassen](../README.md#ablauf).

### Ein Newsletter soll von der Webseite verschwinden

Verbergen Sie den Datensatz in TYPO3, wenn Sie den Newsletter sofort ausblenden möchten. Wenn Sie die Webansicht in Campus Mails abschalten oder den Newsletter dort löschen, entfernt TYPO3 den Datensatz beim nächsten erfolgreichen vollständigen Abgleich. Eine Ausnahme ist der älteste Newsletter, den Campus Mails noch bereitstellt: Er bleibt in TYPO3 stehen, sofern Ihr Integrator die Aufbewahrungsfrist von Campus Mails nicht im Import eingestellt hat. Bleibt die Abfrage ganz leer, greift der Schutz vor versehentlicher Massenlöschung. Verbergen oder löschen Sie den Datensatz in beiden Fällen direkt in TYPO3.

### Was passiert, wenn Campus Mails alte Mailings automatisch löscht?

Campus Mails löscht Mailings nach einer eingestellten Frist, standardmäßig 185 Tage nach der Erstellung. Bereits übernommene Newsletter bleiben im TYPO3-Archiv erhalten.

### Was passiert, wenn ich einen Newsletter in TYPO3 lösche?

Die folgenden Importe übernehmen einen in TYPO3 manuell gelöschten Newsletter erst wieder, wenn der Datensatz endgültig entfernt wurde. Wenn Sie nur die Sichtbarkeit ändern möchten, verbergen Sie den Datensatz. So können Sie ihn später wieder sichtbar schalten.
