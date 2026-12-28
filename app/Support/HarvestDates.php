<?php

namespace App\Support;

/**
 * Each lot's harvest: by the calendar (day zero plus its days to maturity,
 * plus the farmer's delay counter) and as Realign by Anee reads it. Read by
 * the board's Harvest dates sheet and by the phone app.
 */
class HarvestDates
{
    /** @return \Illuminate\Support\Collection<int, array<string, mixed>> */
    public static function rows($schedule)
    {
        [$zeros] = LotCalendar::effectiveAnchors($schedule);
        $today = now('Asia/Manila')->startOfDay();

        return $schedule->lots->map(function ($lot) use ($zeros, $today) {
            $crop = $lot->crop;
            $row = ['id' => (int) $lot->id, 'name' => $lot->lotName, 'crop' => $crop ? str_replace([' — ', ' / '], [', ', ' or '], CropStages::label($crop) ?: $crop) : 'No crop yet',
                'icon' => $crop ? CropStages::icon($crop) : '🌱', 'tree' => CropStages::isPerennial($crop),
                'orig' => null, 'real' => null, 'shift' => (int) ($lot->growthShiftDays ?? 0), 'realigned' => (bool) $lot->growthRealignedAt,
                'delay' => max(0, (int) ($lot->delayDays ?? 0)), 'pct' => null, 'harvested' => $lot->harvestedAt];
            $zero = $zeros[$lot->id] ?? null;
            $maturity = $lot->maturityDays();
            if ($row['tree'] || ! $zero || ! $maturity) {
                return $row;
            }
            $orig = $zero->copy()->startOfDay()->addDays($maturity + $row['delay']);
            $row['orig'] = $orig;
            $row['real'] = $row['realigned'] ? $orig->copy()->subDays($row['shift']) : null;
            $day = $zero->copy()->startOfDay()->diffInDays($today, false);
            $row['pct'] = max(0, min(100, (int) round($day / max(1, $maturity) * 100)));

            return $row;
        });
    }
}
