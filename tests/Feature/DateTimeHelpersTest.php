<?php

use Illuminate\Support\Facades\Process;

it('shows a date without a time as the same day in every time zone, and a moment in the reader\'s', function (string $timeZone, string $moment) {
    $script = <<<'JS'
        import { pathToFileURL } from 'node:url';

        const { calendarDate, calendarDay, dateTime } = await import(pathToFileURL(process.argv[1]).href);

        process.stdout.write(JSON.stringify({
            date: calendarDate('2026-03-05T00:00:00.000000Z'),
            day: calendarDay('2026-03-05T00:00:00.000000Z'),
            moment: dateTime('2026-03-05T00:00:00.000000Z').replace(/\s/g, ' '),
        }));
    JS;

    $result = Process::env(['TZ' => $timeZone, 'LC_ALL' => 'en_US.UTF-8'])
        ->run(['node', '--experimental-strip-types', '--input-type=module', '-e', $script, base_path('resources/js/lib/date-time.ts')]);

    expect($result->successful())->toBeTrue($result->errorOutput())
        ->and(json_decode($result->output(), true, 512, JSON_THROW_ON_ERROR))->toBe([
            'date' => 'Mar 5, 2026',
            'day' => '2026-03-05',
            'moment' => $moment,
        ]);
})->with([
    'west of Greenwich' => ['America/Los_Angeles', 'Mar 4, 2026, 4:00 PM'],
    'east of Greenwich' => ['Asia/Manila', 'Mar 5, 2026, 8:00 AM'],
]);
