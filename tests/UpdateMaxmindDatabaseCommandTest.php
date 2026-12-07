<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use MaxMind\Db\Reader\InvalidDatabaseException;
use Spatie\SuspiciousLogin\Commands\UpdateMaxmindDatabaseCommand;
use Spatie\SuspiciousLogin\Exceptions\InvalidDriverConfig;

beforeEach(function () {
    $this->directory = sys_get_temp_dir().'/suspicious-login-test-'.Str::random(12);
    $this->database = "{$this->directory}/geoip/GeoLite2-City.mmdb";

    config()->set('suspicious-login.geolocation.maxmind.database_path', $this->database);
    config()->set('suspicious-login.geolocation.maxmind.account_id', '123456');
    config()->set('suspicious-login.geolocation.maxmind.license_key', 'the-license-key');
});

afterEach(function () {
    File::deleteDirectory($this->directory);
});

it('installs the downloaded database', function () {
    fakeMaxmindDownload(geoLiteArchive($this->directory, emptyGeoLiteDatabase()));

    $this->artisan('suspicious-login:update-maxmind-database')->assertSuccessful();

    expect(file_get_contents($this->database))->toBe(emptyGeoLiteDatabase())
        ->and(File::files(dirname($this->database)))->toHaveCount(1);

    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Basic '.base64_encode('123456:the-license-key')));
});

it('keeps the current database when the download does not match its checksum', function () {
    File::ensureDirectoryExists(dirname($this->database));
    File::put($this->database, 'the current database');

    fakeMaxmindDownload(geoLiteArchive($this->directory, emptyGeoLiteDatabase()), checksum: str_repeat('0', 64));

    expect(fn () => $this->artisan('suspicious-login:update-maxmind-database'))->toThrow(RuntimeException::class, 'checksum')
        ->and(file_get_contents($this->database))->toBe('the current database');
});

it('keeps the current database when the download cannot be opened', function () {
    File::ensureDirectoryExists(dirname($this->database));
    File::put($this->database, 'the current database');

    fakeMaxmindDownload(geoLiteArchive($this->directory, 'not a database'));

    expect(fn () => $this->artisan('suspicious-login:update-maxmind-database'))->toThrow(InvalidDatabaseException::class)
        ->and(file_get_contents($this->database))->toBe('the current database');
});

it('explains how to configure a missing license key', function () {
    config()->set('suspicious-login.geolocation.maxmind.license_key', null);

    $this->artisan('suspicious-login:update-maxmind-database');
})->throws(InvalidDriverConfig::class, 'MAXMIND_LICENSE_KEY');

function fakeMaxmindDownload(string $archive, ?string $checksum = null): void
{
    Http::fake([
        UpdateMaxmindDatabaseCommand::DOWNLOAD_URL.'?suffix=tar.gz.sha256' => Http::response(($checksum ?? hash('sha256', $archive))."  GeoLite2-City_20261204.tar.gz\n"),
        UpdateMaxmindDatabaseCommand::DOWNLOAD_URL.'?suffix=tar.gz' => Http::response($archive),
    ]);
}

/**
 * MaxMind's archive holds one dated directory with the database and its license files.
 */
function geoLiteArchive(string $directory, string $database): string
{
    File::ensureDirectoryExists($directory);

    $tar = new PharData("{$directory}/source.tar");
    $tar->addFromString('GeoLite2-City_20261204/LICENSE.txt', 'GeoLite End User License Agreement');
    $tar->addFromString('GeoLite2-City_20261204/GeoLite2-City.mmdb', $database);
    $tar->compress(Phar::GZ);

    return File::get("{$directory}/source.tar.gz");
}

/**
 * The smallest file MaxMind's reader opens: an empty search tree and data section,
 * followed by the metadata map, encoded in the MaxMind DB format.
 */
function emptyGeoLiteDatabase(): string
{
    $string = fn (string $value) => chr((2 << 5) | strlen($value)).$value;
    $uint16 = fn (int $value) => chr((5 << 5) | 1).chr($value);

    $metadata = [
        'binary_format_major_version' => $uint16(2),
        'binary_format_minor_version' => $uint16(0),
        // uint64 is an extended type: its type number minus 7 follows the control byte.
        'build_epoch' => chr(4).chr(9 - 7).pack('N', 1_764_806_400),
        'database_type' => $string('GeoLite2-City'),
        'ip_version' => $uint16(4),
        'node_count' => chr((6 << 5) | 1).chr(0),
        'record_size' => $uint16(24),
    ];

    $map = chr((7 << 5) | count($metadata));

    foreach ($metadata as $key => $value) {
        $map .= $string($key).$value;
    }

    return str_repeat("\0", 16)."\xAB\xCD\xEFMaxMind.com".$map;
}
