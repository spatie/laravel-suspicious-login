<?php

namespace Spatie\SuspiciousLogin\Exceptions;

use Exception;

class InvalidDriverConfig extends Exception
{
    public static function maxmindNotInstalled(): self
    {
        return new self('To use the maxmind geolocation driver, install it via `composer require geoip2/geoip2`.');
    }

    public static function maxmindDatabaseNotFound(string $path): self
    {
        return new self("The MaxMind database could not be found at `{$path}`. Run `php artisan suspicious-login:update-maxmind-database` or set `suspicious-login.geolocation.maxmind.database_path`.");
    }

    public static function missingMaxmindLicenseKey(): self
    {
        return new self('To download the MaxMind database, set `suspicious-login.geolocation.maxmind.account_id` (MAXMIND_ACCOUNT_ID) and `suspicious-login.geolocation.maxmind.license_key` (MAXMIND_LICENSE_KEY).');
    }

    public static function missingAbuseIpDbKey(): self
    {
        return new self('To use the abuseipdb driver, set `suspicious-login.ip_reputation.abuseipdb.key` (ABUSEIPDB_KEY).');
    }
}
