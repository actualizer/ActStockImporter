# 1.0.12

- Behoben: Per SFTP geladene Dateien werden jetzt nach ihrem Änderungsdatum auf dem Server importiert, älteste zuerst.
- Behoben: Bricht ein SFTP-Import ab, werden die bereits geladenen Dateien beim nächsten Lauf verarbeitet. Downloads liegen jetzt in `_act_stockimporter/sftp`.
- Behoben: Fehlende SFTP-Einstellungen, eine fehlgeschlagene Verbindung oder Anmeldung und ein nicht lesbares SFTP-Verzeichnis werden jetzt als fehlgeschlagener Import gemeldet statt als erfolgreicher.
- Die Aufbewahrungsdauer der Backup-Dateien beginnt jetzt mit dem Import statt mit dem Dateidatum.
- Behoben: Backup-Dateien mit großgeschriebener Endung (`.CSV`) werden nach Ablauf der Aufbewahrungsdauer jetzt ebenfalls gelöscht.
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
