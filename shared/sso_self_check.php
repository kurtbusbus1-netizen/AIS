<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

require __DIR__ . '/modules_api.php';

$tmpDb = sys_get_temp_dir() . '/sis_sso_selfcheck_' . bin2hex(random_bytes(4)) . '.sqlite';
$testKey = str_repeat('a', 64);
$user = [
    'id'           => 5,
    'email'        => 'maria.santos@student.demo',
    'name'         => 'Maria Santos',
    'role'         => 'student',
    'student_no'   => '2026-00003',
    'program_code' => 'BSCS',
];

$passed = 0;
$assert = function (bool $cond, string $label) use (&$passed, $tmpDb): void {
    if (!$cond) {
        @unlink($tmpDb);
        fwrite(STDERR, "FAIL: $label\n");
        exit(1);
    }
    $passed++;
    echo "PASS: $label\n";
};

try {
    $now = 1765174000;
    $tok = sso_sign_token($user, 'projects', $now, 60, $testKey);
    $r1 = sso_verify_token($tok, 'projects', $now + 5, $testKey, $tmpDb);
    $assert($r1['ok'] === true && $r1['payload']['email'] === 'maria.santos@student.demo', 'Valid token signs and verifies');

    // Reuse must fail
    $r2 = sso_verify_token($tok, 'projects', $now + 10, $testKey, $tmpDb);
    $assert($r2['ok'] === false && $r2['error'] === 'Token already used', 'Reused token is rejected');

    // Expired must fail
    $tokExp = sso_sign_token($user, 'syllabus', $now, 60, $testKey);
    $r3 = sso_verify_token($tokExp, 'syllabus', $now + 61, $testKey, $tmpDb);
    $assert($r3['ok'] === false && $r3['error'] === 'Token expired', 'Expired token (>60s) is rejected');

    // Tampered signature/payload must fail
    $parts = explode('.', $tokExp);
    $tampered = $parts[0] . 'x.' . $parts[1];
    $r4 = sso_verify_token($tampered, 'syllabus', $now + 5, $testKey, $tmpDb);
    $assert($r4['ok'] === false && $r4['error'] === 'Invalid token signature', 'Tampered token is rejected');

    // Wrong audience must fail
    $tokAud = sso_sign_token($user, 'gradebook', $now, 60, $testKey);
    $r5 = sso_verify_token($tokAud, 'projects', $now + 5, $testKey, $tmpDb);
    $assert($r5['ok'] === false && $r5['error'] === 'Token audience mismatch', 'Audience mismatch is rejected');

    echo "All $passed SSO sign/verify self-checks passed.\n";
} finally {
    @unlink($tmpDb);
    @unlink($tmpDb . '-wal');
    @unlink($tmpDb . '-shm');
}
