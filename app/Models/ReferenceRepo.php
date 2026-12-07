<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/** Read-only lookups over the PSGC and PSIC reference tables. */
final class ReferenceRepo
{
    public static function cities(): array
    {
        return Database::select(
            'SELECT DISTINCT psgc_muncity_code, city_municipality, province
               FROM psgc_barangays ORDER BY province, city_municipality'
        );
    }

    public static function barangays(string $muncityCode): array
    {
        return Database::select(
            'SELECT psgc_brgy_code, barangay FROM psgc_barangays
              WHERE psgc_muncity_code = :code ORDER BY barangay',
            ['code' => $muncityCode]
        );
    }

    public static function barangay(string $code): ?array
    {
        return Database::first('SELECT * FROM psgc_barangays WHERE psgc_brgy_code = :code', ['code' => $code]);
    }

    /** [muncity code => [[barangay code, name], ...]] for the dependent select. */
    public static function barangaysByCity(): array
    {
        $out = [];
        foreach (Database::select(
            'SELECT psgc_muncity_code, psgc_brgy_code, barangay FROM psgc_barangays ORDER BY barangay'
        ) as $row) {
            $out[$row['psgc_muncity_code']][] = [$row['psgc_brgy_code'], $row['barangay']];
        }
        return $out;
    }

    public static function psicClasses(): array
    {
        return Database::select(
            'SELECT psic_code, description, section, risk_class
               FROM psic_classes ORDER BY section_code, psic_code'
        );
    }

    public static function psic(string $code): ?array
    {
        return Database::first('SELECT * FROM psic_classes WHERE psic_code = :code', ['code' => $code]);
    }
}
