<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;

/**
 * Figures for the public landing page.
 *
 * These are read from `report_monthly_summary` (about 1,500 pre-aggregated
 * rows, rebuilt nightly by database/jobs/refresh_reports.sql) and never from
 * `applications` directly: at 99,000+ applications a COUNT or GROUP BY on the
 * landing page would scan the whole table on every single hit.
 *
 * The result is cached as JSON for an hour. If the cache directory cannot be
 * written the figures are simply recomputed each request rather than failing.
 */
final class Stats
{
    private const TTL = 3600;

    /**
     * @return array{released:int,processed:int,avg_days:float,permit_types:int,
     *               collected:float,as_of:?string,cached:bool}
     */
    public static function landing(): array
    {
        $file = self::cacheFile();
        if ($file !== null && is_file($file) && (time() - (int) filemtime($file)) < self::TTL) {
            $raw = @file_get_contents($file);
            if (is_string($raw) && $raw !== '') {
                $data = json_decode($raw, true);
                if (is_array($data) && isset($data['released'])) {
                    $data['cached'] = true;
                    return $data;
                }
            }
        }

        $data = self::compute();

        if ($file !== null) {
            $dir = dirname($file);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            if (is_dir($dir) && is_writable($dir)) {
                @file_put_contents($file, json_encode($data), LOCK_EX);
            }
        }
        return $data;
    }

    /** One grouped read of the rollup table, plus a tiny count of permit types. */
    private static function compute(): array
    {
        $row = Database::first(
            "SELECT
                COALESCE(SUM(CASE WHEN status = 'RELEASED' THEN application_count END), 0) AS released,
                COALESCE(SUM(application_count), 0)                                        AS processed,
                COALESCE(SUM(collected_total), 0)                                          AS collected,
                MAX(period_ym)                                                             AS as_of,
                COALESCE(
                    SUM(CASE WHEN status = 'RELEASED'
                             THEN avg_processing_days * application_count END)
                    / NULLIF(SUM(CASE WHEN status = 'RELEASED'
                                      THEN application_count END), 0), 0)                  AS avg_days
               FROM report_monthly_summary"
        ) ?? [];

        $types = (int) Database::scalar(
            'SELECT COUNT(*) FROM permit_types WHERE is_active = 1'
        );

        return [
            'released'     => (int) ($row['released'] ?? 0),
            'processed'    => (int) ($row['processed'] ?? 0),
            'collected'    => (float) ($row['collected'] ?? 0),
            'avg_days'     => round((float) ($row['avg_days'] ?? 0), 1),
            'permit_types' => $types,
            'as_of'        => $row['as_of'] ?? null,
            'cached'       => false,
        ];
    }

    public static function forget(): void
    {
        $file = self::cacheFile();
        if ($file !== null && is_file($file)) {
            @unlink($file);
        }
    }

    private static function cacheFile(): ?string
    {
        $root = Config::get('paths.root');
        return is_string($root) ? $root . '/storage/cache/landing-stats.json' : null;
    }
}
