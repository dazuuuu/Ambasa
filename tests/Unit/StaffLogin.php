<?php
use App\Services\StaffLogin;

require dirname(__DIR__, 2) . '/app/Services/StaffLogin.php';

$account = static fn(int $id, string $name, string $pin) => [
    'id' => $id, 'name' => $name,
    'pin_hash' => password_hash($pin, PASSWORD_BCRYPT, ['cost'=>4]),
    'password_hash' => password_hash('Example password', PASSWORD_BCRYPT, ['cost'=>4]),
    'must_change_password' => 0,
];
$staff = [$account(1, 'Amina  Ali Noor', '012345'), $account(2, 'Ali Omar', '654321')];
$check = static function (?string $username, string $secret, ?int $expected) use (&$staff): void {
    $actual = StaffLogin::find($staff, $username, $secret)['id'] ?? null;
    if ($actual !== $expected) throw new RuntimeException('Unexpected staff login result for ' . ($username ?? 'keypad'));
};
$check(' AMINA ', 'Example password', 1);
$check('noor', '012345', 1);
$check('ali', '654321', 2);
$check('Ali', 'Example password', null);
$check('Ali Noor', '012345', null);
$check('Ami', '012345', null);
$check('', '012345', null);
$check(null, 'Example password', null);
$check(null, '012345', 1);
$staff[] = $account(3, 'Ali Musa', '012345');
$check(null, '012345', null);
$check('ali', '012345', null);
$check('musa', '012345', 3);
$staff[0]['must_change_password'] = 1;
$check('Amina', 'Example password', null);
$check('Amina', '012345', 1);
echo "Staff login tests passed.\n";
