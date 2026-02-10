<?php

declare(strict_types=1);

require __DIR__ . '/src/db.php';
require __DIR__ . '/src/helpers.php';

$view = $_GET['view'] ?? 'dashboard';
$message = $_GET['message'] ?? null;

try {
    $pdo = getPdo();
} catch (Throwable $e) {
    $dbError = $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($pdo)) {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_employee') {
        $stmt = $pdo->prepare('INSERT INTO employees (name, role_title, hourly_wage) VALUES (:name, :role_title, :hourly_wage)');
        $stmt->execute([
            'name' => trim((string) ($_POST['name'] ?? '')),
            'role_title' => trim((string) ($_POST['role_title'] ?? '')),
            'hourly_wage' => (float) ($_POST['hourly_wage'] ?? 0),
        ]);
        redirectWithMessage('employees', 'Employee added successfully.');
    }

    if ($action === 'add_shift') {
        $stmt = $pdo->prepare('INSERT INTO shifts (employee_id, shift_date, start_time, end_time) VALUES (:employee_id, :shift_date, :start_time, :end_time)');
        $stmt->execute([
            'employee_id' => (int) ($_POST['employee_id'] ?? 0),
            'shift_date' => $_POST['shift_date'] ?? date('Y-m-d'),
            'start_time' => $_POST['start_time'] ?? '09:00',
            'end_time' => $_POST['end_time'] ?? '17:00',
        ]);
        redirectWithMessage('schedule', 'Shift scheduled successfully.');
    }

    if ($action === 'mark_attendance') {
        $stmt = $pdo->prepare('UPDATE shifts SET attendance_status = :attendance_status WHERE id = :id');
        $stmt->execute([
            'attendance_status' => $_POST['attendance_status'] ?? 'Present',
            'id' => (int) ($_POST['shift_id'] ?? 0),
        ]);
        redirectWithMessage('attendance', 'Attendance updated.');
    }
}

$employees = [];
$weekShifts = [];
$attendanceRows = [];
$wageRows = [];
$weekStart = (new DateTimeImmutable('monday this week'))->setTime(0, 0);
$weekDays = weekDates($weekStart);

if (isset($pdo)) {
    $employees = $pdo->query('SELECT * FROM employees ORDER BY name')->fetchAll();

    $weekEnd = $weekStart->modify('+6 days')->format('Y-m-d');
    $stmt = $pdo->prepare(
        'SELECT s.*, e.name, e.hourly_wage,
                TIMESTAMPDIFF(MINUTE, s.start_time, s.end_time) / 60 AS shift_hours
         FROM shifts s
         JOIN employees e ON e.id = s.employee_id
         WHERE s.shift_date BETWEEN :start_date AND :end_date
         ORDER BY s.shift_date, s.start_time'
    );
    $stmt->execute([
        'start_date' => $weekStart->format('Y-m-d'),
        'end_date' => $weekEnd,
    ]);
    $weekShifts = $stmt->fetchAll();

    $attendanceRows = $pdo->query(
        'SELECT s.id, s.shift_date, s.start_time, s.end_time, s.attendance_status, e.name
         FROM shifts s
         JOIN employees e ON e.id = s.employee_id
         ORDER BY s.shift_date DESC, s.start_time DESC
         LIMIT 30'
    )->fetchAll();

    $wageRows = $pdo->query(
        "SELECT e.name,
                ROUND(SUM((TIMESTAMPDIFF(MINUTE, s.start_time, s.end_time) / 60) * e.hourly_wage), 2) AS expected_wage,
                ROUND(SUM(CASE WHEN s.attendance_status = 'Present'
                    THEN (TIMESTAMPDIFF(MINUTE, s.start_time, s.end_time) / 60) * e.hourly_wage
                    ELSE 0 END), 2) AS payable_wage
         FROM employees e
         LEFT JOIN shifts s ON s.employee_id = e.id
         GROUP BY e.id
         ORDER BY e.name"
    )->fetchAll();
}

$shiftsByDay = [];
foreach ($weekShifts as $shift) {
    $shiftsByDay[$shift['shift_date']][] = $shift;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Employee & Shift Manager</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <header class="topbar">
        <h1>Employee & Shift Manager</h1>
        <nav>
            <a href="?view=dashboard">Dashboard</a>
            <a href="?view=employees">Employees</a>
            <a href="?view=schedule">Schedule</a>
            <a href="?view=attendance">Attendance</a>
            <a href="?view=wages">Wages</a>
        </nav>
    </header>

    <main class="container">
        <?php if ($message): ?>
            <p class="flash"><?= h($message) ?></p>
        <?php endif; ?>

        <?php if (isset($dbError)): ?>
            <section class="card error">
                <h2>Database connection required</h2>
                <p>Could not connect to MySQL. Update environment variables or <code>config.php</code>.</p>
                <pre><?= h($dbError) ?></pre>
            </section>
        <?php endif; ?>

        <?php if ($view === 'dashboard'): ?>
            <section class="card">
                <h2>Overview</h2>
                <div class="stats-grid">
                    <article>
                        <h3>Total Employees</h3>
                        <p><?= count($employees) ?></p>
                    </article>
                    <article>
                        <h3>Shifts This Week</h3>
                        <p><?= count($weekShifts) ?></p>
                    </article>
                    <article>
                        <h3>Attendance Entries</h3>
                        <p><?= count($attendanceRows) ?></p>
                    </article>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($view === 'employees'): ?>
            <section class="card">
                <h2>Employee profiles</h2>
                <form method="post" class="form-grid">
                    <input type="hidden" name="action" value="add_employee">
                    <label>Name <input required type="text" name="name"></label>
                    <label>Role <input required type="text" name="role_title"></label>
                    <label>Hourly Wage ($) <input required step="0.01" min="0" type="number" name="hourly_wage"></label>
                    <button type="submit">Add Employee</button>
                </form>

                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Name</th><th>Role</th><th>Hourly Wage</th></tr></thead>
                        <tbody>
                            <?php foreach ($employees as $employee): ?>
                                <tr>
                                    <td><?= h($employee['name']) ?></td>
                                    <td><?= h($employee['role_title']) ?></td>
                                    <td>$<?= number_format((float) $employee['hourly_wage'], 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($view === 'schedule'): ?>
            <section class="card">
                <h2>Weekly shift scheduling</h2>
                <form method="post" class="form-grid">
                    <input type="hidden" name="action" value="add_shift">
                    <label>Employee
                        <select name="employee_id" required>
                            <option value="">Choose employee</option>
                            <?php foreach ($employees as $employee): ?>
                                <option value="<?= (int) $employee['id'] ?>"><?= h($employee['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Date <input type="date" name="shift_date" required value="<?= date('Y-m-d') ?>"></label>
                    <label>Start <input type="time" name="start_time" required value="09:00"></label>
                    <label>End <input type="time" name="end_time" required value="17:00"></label>
                    <button type="submit">Add Shift</button>
                </form>

                <div class="calendar-grid">
                    <?php foreach ($weekDays as $day): ?>
                        <?php $dateKey = $day->format('Y-m-d'); ?>
                        <article class="day-card">
                            <h3><?= $day->format('D, M j') ?></h3>
                            <?php if (empty($shiftsByDay[$dateKey])): ?>
                                <p class="muted">No shifts</p>
                            <?php else: ?>
                                <ul>
                                    <?php foreach ($shiftsByDay[$dateKey] as $shift): ?>
                                        <li>
                                            <strong><?= h($shift['name']) ?></strong><br>
                                            <?= h(substr($shift['start_time'], 0, 5)) ?> - <?= h(substr($shift['end_time'], 0, 5)) ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($view === 'attendance'): ?>
            <section class="card">
                <h2>Attendance marking</h2>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Employee</th><th>Date</th><th>Time</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody>
                            <?php foreach ($attendanceRows as $row): ?>
                                <tr>
                                    <td><?= h($row['name']) ?></td>
                                    <td><?= h($row['shift_date']) ?></td>
                                    <td><?= h(substr($row['start_time'], 0, 5)) ?> - <?= h(substr($row['end_time'], 0, 5)) ?></td>
                                    <td><?= h($row['attendance_status']) ?></td>
                                    <td>
                                        <form method="post" class="inline-form">
                                            <input type="hidden" name="action" value="mark_attendance">
                                            <input type="hidden" name="shift_id" value="<?= (int) $row['id'] ?>">
                                            <select name="attendance_status">
                                                <option <?= $row['attendance_status'] === 'Present' ? 'selected' : '' ?>>Present</option>
                                                <option <?= $row['attendance_status'] === 'Absent' ? 'selected' : '' ?>>Absent</option>
                                                <option <?= $row['attendance_status'] === 'Late' ? 'selected' : '' ?>>Late</option>
                                            </select>
                                            <button type="submit">Save</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($view === 'wages'): ?>
            <section class="card">
                <h2>Basic wage calculation</h2>
                <p class="muted">Payable wage includes only shifts marked as <strong>Present</strong>.</p>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Employee</th><th>Expected Wage</th><th>Payable Wage</th></tr></thead>
                        <tbody>
                            <?php foreach ($wageRows as $row): ?>
                                <tr>
                                    <td><?= h($row['name']) ?></td>
                                    <td>$<?= number_format((float) ($row['expected_wage'] ?? 0), 2) ?></td>
                                    <td>$<?= number_format((float) ($row['payable_wage'] ?? 0), 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>
    </main>
</body>
</html>
