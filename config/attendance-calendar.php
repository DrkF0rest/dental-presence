<?php

function getClassScheduledWeekdays(PDO $pdo, array $classIds): array
{
    $classIds = array_values(array_unique(array_filter(
        array_map('intval', $classIds),
        static fn(int $classId): bool => $classId > 0
    )));
    if (!$classIds) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($classIds), '?'));
    $stmt = $pdo->prepare("
        SELECT DISTINCT m.id_kelas, j.hari
        FROM mengajar m
        JOIN jadwal j ON j.id_mengajar = m.id_mengajar
        WHERE m.status = 'Aktif' AND m.id_kelas IN ($placeholders)
    ");
    $stmt->execute($classIds);

    $weekdayNumbers = [
        'Senin' => 1,
        'Selasa' => 2,
        'Rabu' => 3,
        'Kamis' => 4,
        'Jumat' => 5,
        'Sabtu' => 6,
    ];
    $scheduledWeekdays = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $weekday = $weekdayNumbers[$row['hari']] ?? null;
        if ($weekday !== null) {
            $scheduledWeekdays[(string) $row['id_kelas']][$weekday] = $weekday;
        }
    }

    return array_map('array_values', $scheduledWeekdays);
}

function countScheduledSchoolDays(string $startDate, string $endDate, array $scheduledWeekdays): int
{
    $start = new DateTimeImmutable($startDate);
    $end = new DateTimeImmutable($endDate);
    if ($start > $end) {
        return 0;
    }

    $scheduledWeekdays = array_values(array_unique(array_filter(
        array_map('intval', $scheduledWeekdays),
        static fn(int $weekday): bool => $weekday >= 1 && $weekday <= 6
    )));
    if (!$scheduledWeekdays) {
        $scheduledWeekdays = range(1, 6);
    }

    $schoolDays = 0;
    for ($date = $start; $date <= $end; $date = $date->modify('+1 day')) {
        if (in_array((int) $date->format('N'), $scheduledWeekdays, true)) {
            $schoolDays++;
        }
    }

    return $schoolDays;
}
