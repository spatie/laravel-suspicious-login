<?php

namespace Spatie\SuspiciousLogin\Commands;

use GeoIp2\Database\Reader;
use Illuminate\Console\Command;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PharData;
use RuntimeException;
use Spatie\SuspiciousLogin\Exceptions\InvalidDriverConfig;

class UpdateMaxmindDatabaseCommand extends Command
{
    public const DOWNLOAD_URL = 'https://download.maxmind.com/geoip/databases/GeoLite2-City/download';

    protected $signature = 'suspicious-login:update-maxmind-database';

    protected $description = 'Download the latest MaxMind GeoLite2 City database';

    public function handle(): int
    {
        if (! class_exists(Reader::class)) {
            throw InvalidDriverConfig::maxmindNotInstalled();
        }

        if (! config('suspicious-login.geolocation.maxmind.account_id') || ! config('suspicious-login.geolocation.maxmind.license_key')) {
            throw InvalidDriverConfig::missingMaxmindLicenseKey();
        }

        $destination = config('suspicious-login.geolocation.maxmind.database_path');
        $directory = sys_get_temp_dir().'/suspicious-login-'.Str::random(12);
        $staged = "{$destination}.".Str::random(12);
        File::ensureDirectoryExists($directory);

        try {
            $checksum = Str::before($this->maxmind()->get(self::DOWNLOAD_URL, ['suffix' => 'tar.gz.sha256'])->body(), ' ');

            $archive = "{$directory}/GeoLite2-City.tar.gz";
            $this->maxmind()->sink($archive)->get(self::DOWNLOAD_URL, ['suffix' => 'tar.gz']);

            if (! hash_equals($checksum, hash_file('sha256', $archive))) {
                throw new RuntimeException('The downloaded GeoLite2 City database does not match its checksum.');
            }

            (new PharData($archive))->extractTo($directory);

            $database = collect(File::allFiles($directory))->first(fn ($file) => $file->getFilename() === 'GeoLite2-City.mmdb')
                ?? throw new RuntimeException('The downloaded archive does not contain GeoLite2-City.mmdb.');

            // Make sure the reader can open the file before it replaces a working one.
            (new Reader($database->getPathname()))->close();

            // Copy next to the destination first, because a rename is only atomic within one filesystem.
            File::ensureDirectoryExists(dirname($destination));
            File::copy($database->getPathname(), $staged);
            File::move($staged, $destination);
        } finally {
            File::deleteDirectory($directory);
            File::delete($staged);
        }

        $this->info("Saved the GeoLite2 City database to {$destination}.");

        return self::SUCCESS;
    }

    protected function maxmind(): PendingRequest
    {
        return Http::withBasicAuth(
            config('suspicious-login.geolocation.maxmind.account_id'),
            config('suspicious-login.geolocation.maxmind.license_key'),
        )->timeout(300)->throw();
    }
}
