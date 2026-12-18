<?php

namespace App\Services;

/** Inputs are blocking working days keyed by local date. Early departure notices are separate. */
final class UnpaidLeaveHours
{
    public static function days(iterable $calendar): float
    {
        $days = 0.0;
        foreach ($calendar as $row) {
            if (($row['leave_type'] ?? '') === 'unpaid' || !empty($row['is_unpaid_conversion'])) {
                $days += !empty($row['is_half_day']) ? 0.5 : 1.0;
            }
        }

        return $days;
    }

    public static function target(array $policy, float $unpaidDays): ?float
    {
        $fixed = $policy['fixed_monthly_hours'] ?? null;
        if ($fixed === null || ($policy['arrangement'] ?? '') === 'general_contractor') {
            return null;
        }

        return max(0.0, round((float) $fixed - self::hours($policy, $unpaidDays), 2));
    }

    public static function hours(array $policy, float $unpaidDays): float
    {
        return round(max(0.0, $unpaidDays) * (float) ($policy['daily_regular_hours'] ?? 8), 2);
    }

    /** Work already excludes absence. Apply the adjusted ceiling once, never subtract from logged hours. */
    public static function payable(float $earned, array $policy, float $unpaidDays): float
    {
        $target = self::target($policy, $unpaidDays);
        return $unpaidDays > 0 && $target !== null ? min($earned, $target) : $earned;
    }
}
