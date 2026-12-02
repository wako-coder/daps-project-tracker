<?php

namespace Tests\Unit;

use App\Support\Dates;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DatesTest extends TestCase
{
    /** Gregorian date => Ethiopian [year, month, day], from published calendars. */
    public static function knownDates(): array
    {
        return [
            'New Year 2016 (after a leap year, on the 12th)' => ['2023-09-12', [2016, 1, 1]],
            'Christmas 2016' => ['2024-01-07', [2016, 4, 28]],
            'Christmas 2017' => ['2025-01-07', [2017, 4, 29]],
            'Timket 2017' => ['2025-01-19', [2017, 5, 11]],
            'Adwa 2017' => ['2025-03-02', [2017, 6, 23]],
            'Pagume 6 of a leap year' => ['2023-09-11', [2015, 13, 6]],
            'Pagume 5' => ['2024-09-10', [2016, 13, 5]],
            'New Year 2017' => ['2024-09-11', [2017, 1, 1]],
            'New Year 2019' => ['2026-09-11', [2019, 1, 1]],
            'New Year 2020 (on the 12th)' => ['2027-09-12', [2020, 1, 1]],
        ];
    }

    #[DataProvider('knownDates')]
    public function test_gregorian_dates_convert_to_the_ethiopian_calendar(string $gregorian, array $ethiopian): void
    {
        $this->assertSame($ethiopian, Dates::toEthiopian(Carbon::parse($gregorian)));
    }
}
