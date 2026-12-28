# 1.0.12

- Fixed: files downloaded via SFTP are now imported in order of their modification time on the server, oldest first.
- Fixed: if an SFTP import is aborted, the files already downloaded are processed on the next run. Downloads are now stored in `_act_stockimporter/sftp`.
- Fixed: missing SFTP settings, a failed connection or login and an unreadable SFTP directory are now reported as a failed import instead of a successful one.
- The retention period of backup files now starts with the import instead of the file date.
- Fixed: backup files with an upper-case extension (`.CSV`) are now deleted after the retention period as well.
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
