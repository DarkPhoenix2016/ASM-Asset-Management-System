<?php
declare(strict_types=1);

/**
 * Pure-PHP ZIP Archive Builder Fallback
 * Used automatically if PHP's ext-zip (ZipArchive) is not enabled in php.ini.
 * Produces standard PKZIP archives compatible with Windows Explorer, macOS, and 7-Zip.
 */
final class SimpleZipBuilder
{
    private array $entries = [];

    public function addFromString(string $localName, string $data): void
    {
        $localName = ltrim(str_replace('\\', '/', $localName), '/');
        $this->entries[] = [
            'name' => $localName,
            'data' => $data,
        ];
    }

    public function addFile(string $filePath, string $localName): void
    {
        if (is_file($filePath) && is_readable($filePath)) {
            $contents = file_get_contents($filePath);
            if ($contents !== false) {
                $this->addFromString($localName, $contents);
            }
        }
    }

    public function buildToString(): string
    {
        $localData   = '';
        $centralDir  = '';
        $offset      = 0;
        $entryCount  = 0;

        $time    = getdate();
        $dosTime = (($time['hours'] << 11) | ($time['minutes'] << 5) | ($time['seconds'] >> 1));
        $dosDate = ((($time['year'] - 1980) << 9) | ($time['mon'] << 5) | $time['mday']);

        foreach ($this->entries as $entry) {
            $name   = $entry['name'];
            $data   = $entry['data'];
            $uncLen = strlen($data);
            $crc    = crc32($data);

            if (function_exists('gzdeflate')) {
                $compData = gzdeflate($data, 6);
                $method   = 8; // Deflate
            } else {
                $compData = $data;
                $method   = 0; // Store
            }

            $compLen = strlen($compData);
            $nameLen = strlen($name);

            // Local File Header
            $localHeader = "\x50\x4b\x03\x04"
                . pack('v', 20)         // version needed
                . pack('v', 0)          // general purpose bit flag
                . pack('v', $method)    // compression method
                . pack('v', $dosTime)   // last mod file time
                . pack('v', $dosDate)   // last mod file date
                . pack('V', $crc)       // crc-32
                . pack('V', $compLen)   // compressed size
                . pack('V', $uncLen)    // uncompressed size
                . pack('v', $nameLen)   // file name length
                . pack('v', 0)          // extra field length
                . $name;

            $localData .= $localHeader . $compData;

            // Central Directory Header
            $centralDir .= "\x50\x4b\x01\x02"
                . pack('v', 20)         // version made by
                . pack('v', 20)         // version needed
                . pack('v', 0)          // general purpose bit flag
                . pack('v', $method)    // compression method
                . pack('v', $dosTime)   // last mod file time
                . pack('v', $dosDate)   // last mod file date
                . pack('V', $crc)       // crc-32
                . pack('V', $compLen)   // compressed size
                . pack('V', $uncLen)    // uncompressed size
                . pack('v', $nameLen)   // file name length
                . pack('v', 0)          // extra field length
                . pack('v', 0)          // comment length
                . pack('v', 0)          // disk number start
                . pack('v', 0)          // internal file attributes
                . pack('V', 32)         // external file attributes
                . pack('V', $offset)    // relative offset of local header
                . $name;

            $offset += strlen($localHeader) + $compLen;
            $entryCount++;
        }

        // End of Central Directory Record
        $eocd = "\x50\x4b\x05\x06"
            . pack('v', 0)
            . pack('v', 0)
            . pack('v', $entryCount)
            . pack('v', $entryCount)
            . pack('V', strlen($centralDir))
            . pack('V', strlen($localData))
            . pack('v', 0);

        return $localData . $centralDir . $eocd;
    }
}
