# 1.1.0

- New: email notification about failed imports, whether started by schedule or by `act:stock:import`. It is sent once per failure, with an all-clear as soon as the import works again. Enter the recipients in the plugin settings; without an entry no emails are sent.
- New: a file that fails repeatedly (3 import runs by default) is moved to `_act_stockimporter/failed`, so that later deliveries are imported normally. Files in this folder are never imported again and are deleted after the retention period.
- Changed: a file with content but without any readable row, for example with a wrong separator, is moved to `failed` and reported instead of being filed as a normal backup.
- Fixed: files downloaded via SFTP are now imported in order of their modification time on the server, oldest first.
- Fixed: if an SFTP import is aborted, the files already downloaded are processed on the next run. Downloads are now stored in `_act_stockimporter/sftp`.
- Fixed: missing SFTP settings, a failed connection, login or download and an unreadable SFTP directory are now reported as a failed import instead of a successful one.
- The retention period of backup files now starts with the import instead of the file date.
- Fixed: backup files with an upper-case extension (`.CSV`) are now deleted after the retention period as well.
- Changed: the default import interval is now 30 minutes instead of 2. Shops that already use the plugin keep their configured interval.
- Fixed: reinstalling the plugin with kept data no longer registers the configured minutes as seconds.
- Related fields in the plugin settings are now shown side by side if there is enough space.
- Tested with Shopware 6.7.17.1.

# 1.0.11

- Service definitions moved from XML to PHP, because Shopware 6.8 no longer loads XML configuration. Nothing changes in behaviour.
- Tested with Shopware 6.7.17.0.

# 1.0.10

- Fixed: an SFTP password "0" is now used to connect instead of being reported as missing SFTP configuration.

# 1.0.9

- Tested with Shopware 6.7.16.0.
- Added a changelog in English and German.

Earlier versions: see the [tags on GitHub](https://github.com/actualizer/ActStockImporter/tags).
