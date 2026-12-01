<?php

namespace App\Services;

use Carbon\Carbon;

/** Turns period numbers into clock times and finds "what is happening now" for the tracker. */
class BellSchedule
{
    public function __construct(
        public int $periods,
        public int $breakAfter,
        public string $start,
        public int $periodMinutes,
        public int $breakMinutes,
    ) {}

    public static function fromConfig(?int $periods = null, ?int $breakAfter = null): self
    {
        return new self(
            $periods ?? config('timetable.periods'),
            $breakAfter ?? config('timetable.break_after'),
            config('timetable.school_start'),
            config('timetable.period_minutes'),
            config('timetable.break_minutes'),
        );
    }

    /** @return array<int, array{start: string, end: string}> */
    public function times(): array
    {
        $t = Carbon::createFromFormat('H:i', $this->start);
        $out = [];
        for ($p = 0; $p < $this->periods; $p++) {
            if ($this->breakAfter && $p === $this->breakAfter) {
                $t->addMinutes($this->breakMinutes);
            }
            $s = $t->format('H:i');
            $t->addMinutes($this->periodMinutes);
            $out[$p] = ['start' => $s, 'end' => $t->format('H:i')];
        }

        return $out;
    }

    /** current [day, period] (period null = outside teaching time / break). */
    public function now(int $days): array
    {
        $now = Carbon::now(config('timetable.timezone'));
        $day = $now->dayOfWeekIso - 1;           // Mon = 0
        if ($day >= $days) {
            return [null, null];
        }
        $hm = $now->format('H:i');
        foreach ($this->times() as $p => $t) {
            if ($hm >= $t['start'] && $hm < $t['end']) {
                return [$day, $p];
            }
        }

        return [$day, null];
    }
}
