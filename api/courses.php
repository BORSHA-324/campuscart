<?php

/*
 * GET api/courses.php?q=CSE10  ->  matching courses (for the listing form course picker)
 */

declare(strict_types=1);

require __DIR__ . '/../includes/api.php';

$courses = (new Course(Database::connection()))->search((string) ($_GET['q'] ?? ''), 15);

json_response(['ok' => true, 'courses' => array_map(fn ($c) => [
    'id'          => (int) $c['id'],
    'course_code' => $c['course_code'],
    'course_name' => $c['course_name'],
    'department'  => $c['department'],
    'semester'    => $c['semester'],
], $courses)]);
