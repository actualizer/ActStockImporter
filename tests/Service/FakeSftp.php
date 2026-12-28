<?php declare(strict_types=1);

namespace ActStockImporter\Tests\Service;

use phpseclib3\Net\SFTP;

/**
 * In-memory SFTP server; never opens a connection.
 */
final class FakeSftp extends SFTP
{
    public bool $listable = true;
    public bool $failDownloads = false;

    /**
     * @param array<string, int> $files modification time by file name
     */
    public function __construct(public array $files)
    {
    }

    public function __destruct()
    {
    }

    public function login($username, ...$args)
    {
        return true;
    }

    public function nlist($dir = '.', $recursive = false)
    {
        return $this->listable ? ['.', '..', ...array_keys($this->files)] : false;
    }

    public function filemtime($path)
    {
        return $this->files[basename($path)] ?? false;
    }

    public function get($remote_file, $local_file = false, $offset = 0, $length = -1, $progressCallback = null)
    {
        file_put_contents($local_file, "number;stock;active\nABC-1;5;1\n");

        return !$this->failDownloads;
    }

    public function delete($path, $recursive = true)
    {
        unset($this->files[basename($path)]);

        return true;
    }
}
