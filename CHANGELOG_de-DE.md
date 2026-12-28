# 1.1.0

- Neu: E-Mail-Benachrichtigung bei fehlgeschlagenen Importen, egal ob per Zeitplan oder über `act:stock:import` gestartet. Sie kommt einmal pro Störung, mit einer Entwarnung, sobald der Import wieder funktioniert. Die Empfänger werden in den Plugin-Einstellungen eingetragen; ohne Eintrag werden keine E-Mails verschickt.
- Neu: Eine Datei, die wiederholt scheitert (standardmäßig bei 3 Importläufen), wird nach `_act_stockimporter/failed` verschoben, damit spätere Lieferungen normal importiert werden. Dateien in diesem Ordner werden nie erneut importiert und nach Ablauf der Aufbewahrungsdauer gelöscht.
- Geändert: Eine Datei mit Inhalt, aber ohne lesbare Zeile, zum Beispiel mit falschem Trennzeichen, wird nach `failed` verschoben und gemeldet, statt als normales Backup abgelegt zu werden.
- Behoben: Per SFTP geladene Dateien werden jetzt nach ihrem Änderungsdatum auf dem Server importiert, älteste zuerst.
- Behoben: Bricht ein SFTP-Import ab, werden die bereits geladenen Dateien beim nächsten Lauf verarbeitet. Downloads liegen jetzt in `_act_stockimporter/sftp`.
- Behoben: Fehlende SFTP-Einstellungen, eine fehlgeschlagene Verbindung oder Anmeldung, ein fehlgeschlagener Download und ein nicht lesbares SFTP-Verzeichnis werden jetzt als fehlgeschlagener Import gemeldet statt als erfolgreicher.
- Die Aufbewahrungsdauer der Backup-Dateien beginnt jetzt mit dem Import statt mit dem Dateidatum.
- Behoben: Backup-Dateien mit großgeschriebener Endung (`.CSV`) werden nach Ablauf der Aufbewahrungsdauer jetzt ebenfalls gelöscht.
- Geändert: Das Import-Intervall steht standardmäßig auf 30 statt 2 Minuten. Shops, die das Plugin bereits nutzen, behalten ihr eingestelltes Intervall.
- Behoben: Bei einer Neuinstallation mit behaltenen Daten werden die eingestellten Minuten nicht mehr als Sekunden eingetragen.
- Zusammengehörige Felder stehen in den Plugin-Einstellungen jetzt nebeneinander, wenn genug Platz ist.
- Getestet mit Shopware 6.7.17.1.

# 1.0.11

- Die Service-Definitionen sind von XML auf PHP umgestellt, weil Shopware 6.8 keine XML-Konfiguration mehr lädt. Am Verhalten ändert sich nichts.
- Getestet mit Shopware 6.7.17.0.

# 1.0.10

- Behoben: Ein SFTP-Passwort „0“ wird jetzt für die Verbindung verwendet, statt als fehlende SFTP-Konfiguration gemeldet zu werden.

# 1.0.9

- Getestet mit Shopware 6.7.16.0.
- Changelog auf Englisch und Deutsch ergänzt.

Frühere Versionen: siehe [Tags auf GitHub](https://github.com/actualizer/ActStockImporter/tags).
