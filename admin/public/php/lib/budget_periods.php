<?php

function RollRock_budget_period_range(DateTimeImmutable $monthStart, $period, $periodWeeks = 1) {
    $period = (int)$period;
    $periodWeeks = (int)$periodWeeks;
    if ($period < 1 || !in_array($periodWeeks, [1, 2], true)) return null;

    $lastDay = (int)$monthStart->format('t');
    $startDay = (($period - 1) * 7 * $periodWeeks) + 1;
    if ($startDay > $lastDay) return null;

    $periodCount = (int)ceil(4 / $periodWeeks);
    $endDay = $period === $periodCount
        ? $lastDay
        : min($startDay + (7 * $periodWeeks) - 1, $lastDay);

    return [
        'start' => $monthStart->setDate((int)$monthStart->format('Y'), (int)$monthStart->format('m'), $startDay),
        'end' => $monthStart->setDate((int)$monthStart->format('Y'), (int)$monthStart->format('m'), $endDay),
    ];
}
