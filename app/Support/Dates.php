<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Dates as each person prefers to read them: the Gregorian calendar, or the
 * Ethiopian calendar (users.calendar = 'ethiopian'). Everything is stored in
 * the Gregorian calendar; only what is shown changes.
 */
final class Dates
{
    /** The Julian day number of 1 Meskerem, year 1 (Amete Mihret era). */
    private const ETHIOPIAN_EPOCH = 1724221;

    private const MONTHS_EN = ['Meskerem', 'Tikimt', 'Hidar', 'Tahsas', 'Tir', 'Yekatit', 'Megabit', 'Miyazya', 'Ginbot', 'Sene', 'Hamle', 'Nehase', 'Pagume'];

    private const MONTHS_AM = ['መስከረም', 'ጥቅምት', 'ኅዳር', 'ታኅሣሥ', 'ጥር', 'የካቲት', 'መጋቢት', 'ሚያዝያ', 'ግንቦት', 'ሰኔ', 'ሐምሌ', 'ነሐሴ', 'ጳጉሜ'];

    /**
     * A date for display, e.g. "4 Jan 2027" or "Tahsas 26, 2019 E.C.".
     *
     * @param  bool  $year  include the year
     * @param  bool  $time  include the time of day (for timestamps)
     */
    public static function format(CarbonInterface|string|null $date, bool $year = true, bool $time = false): string
    {
        if ($date === null || $date === '') {
            return '—';
        }

        $date = $date instanceof CarbonInterface ? Carbon::instance($date) : Carbon::parse($date);

        // A moment in time is shown in the reader's own time zone; a plain date stays as it is.
        if ($time && ($zone = auth()->user()?->timezone)) {
            $date = $date->copy()->setTimezone($zone);
        }

        $clock = $time ? ' '.$date->format('H:i') : '';

        if ((auth()->user()?->calendar ?? 'gregorian') !== 'ethiopian') {
            return $date->format($year ? 'j M Y' : 'j M').$clock;
        }

        [$y, $m, $d] = self::toEthiopian($date);
        $amharic = app()->getLocale() === 'am';
        $month = ($amharic ? self::MONTHS_AM : self::MONTHS_EN)[$m - 1];

        return $month.' '.$d.($year ? ($amharic ? '፣ ' : ', ').$y.' '.__('E.C.') : '').$clock;
    }

    /**
     * The Ethiopian year, month (1-13) and day of a Gregorian date.
     *
     * @return array{int, int, int}
     */
    public static function toEthiopian(CarbonInterface $date): array
    {
        $jdn = self::julianDay((int) $date->year, (int) $date->month, (int) $date->day);

        // Every fourth year (year % 4 == 3) has a sixth day of Pagume.
        $year = intdiv(4 * ($jdn - self::ETHIOPIAN_EPOCH) + 1463, 1461);
        $dayOfYear = $jdn - self::newYear($year);

        return [$year, intdiv($dayOfYear, 30) + 1, $dayOfYear % 30 + 1];
    }

    /** The Julian day number of 1 Meskerem of an Ethiopian year. */
    private static function newYear(int $year): int
    {
        return self::ETHIOPIAN_EPOCH + 365 * ($year - 1) + intdiv($year, 4);
    }

    /** The Julian day number of a Gregorian date. */
    private static function julianDay(int $year, int $month, int $day): int
    {
        $a = intdiv(14 - $month, 12);
        $y = $year + 4800 - $a;
        $m = $month + 12 * $a - 3;

        return $day + intdiv(153 * $m + 2, 5) + 365 * $y + intdiv($y, 4) - intdiv($y, 100) + intdiv($y, 400) - 32045;
    }
}
