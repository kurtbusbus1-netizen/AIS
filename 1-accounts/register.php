<?php
// Student sign-up. Creates the student's record and login, with an automatically assigned student number.
// If the registrar already added a record with the same email (and no login yet), sign-up attaches to it.
require __DIR__ . '/../shared/bootstrap.php';

if ($u = current_user()) redirect(home_for($u));

$programs = ['' => 'Choose your program'];
foreach (q_all("SELECT id, code, name FROM programs ORDER BY code") as $p) $programs[$p['id']] = "{$p['code']} · {$p['name']}";

$errors = [];
$general = null;
if (is_post()) {
    verify_csrf();
    $d = [
        'first_name' => input('first_name'), 'last_name' => input('last_name'),
        'email' => strtolower(input('email')), 'program_id' => input('program_id'), 'year_level' => input('year_level', '1'),
    ];
    $pw = $_POST['password'] ?? '';

    if ($d['first_name'] === '') $errors['first_name'] = 'Enter your first name.';
    if ($d['last_name'] === '') $errors['last_name'] = 'Enter your last name.';
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
    if (count($programs) > 1 && !isset($programs[$d['program_id']])) $errors['program_id'] = 'Choose your program.';
    if (!in_array($d['year_level'], ['1', '2', '3', '4', '5'], true)) $errors['year_level'] = 'Choose your year level.';
    if ($p = password_problem($pw)) $errors['password'] = $p;
    if ($pw !== ($_POST['confirm'] ?? '')) $errors['confirm'] = "Passwords don't match.";
    if (empty($_POST['agree'])) $errors['agree'] = 'Confirm that your details are correct.';

    if (!$errors) {
        if (too_many_attempts($d['email'])) {
            $general = 'Too many attempts. Wait ' . LOCKOUT_MINUTES . ' minutes and try again.';
        } elseif (q_val("SELECT id FROM users WHERE email = ?", [$d['email']])) {
            $errors['email'] = 'That email already has an account. Log in instead.';
        } else {
            $existing = q_one("SELECT * FROM students WHERE LOWER(email) = ? ORDER BY id LIMIT 1", [$d['email']]);
            if ($existing && $existing['user_id']) {
                $errors['email'] = 'That email already has an account. Log in instead.';
            } else {
                $prog = ctype_digit($d['program_id']) ? (int)$d['program_id'] : null;
                tx_begin();
                q("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'student')", ["{$d['first_name']} {$d['last_name']}", $d['email'], password_hash($pw, PASSWORD_DEFAULT)]);
                $uid = (int)db()->lastInsertId();
                if ($existing) {
                    // The registrar already added this student: link the login and keep their number
                    q("UPDATE students SET user_id = ? WHERE id = ?", [$uid, $existing['id']]);
                    $no = $existing['student_no'];
                } else {
                    [, $no] = insert_student(['user_id' => $uid, 'first_name' => $d['first_name'], 'last_name' => $d['last_name'],
                                              'email' => $d['email'], 'program_id' => $prog, 'year_level' => (int)$d['year_level']]);
                }
                tx_commit();
                audit('student_signup', 'student', null, ['email' => $d['email'], 'student_no' => $no]);
                $uNew = q_one("SELECT * FROM users WHERE id = ?", [$uid]);
                issue_email_code($uNew, 'signup', "Your student number is $no.");
                session_regenerate_id(true);
                $_SESSION['pending_email_verify'] = ['uid' => $uid, 'purpose' => 'signup', 'at' => time(), 'sent_at' => time()];
                flash('info', "Enter the 6-digit code sent to {$d['email']} to verify your account.");
                redirect('1-accounts/verify-email.php');
            }
        }
    }
}

$f = fn($k) => isset($errors[$k]) ? ' invalid' : '';
$err = fn($k) => '<span class="err">' . e($errors[$k] ?? '') . '</span>';
page_header('Student sign up');
?>
<section class="auth">
  <?= wave_bg() ?>
  <div class="wrap auth-wide">
   <div class="auth-shell">
    <div class="auth-copy">
      <?= logo_svg(64) ?>
      <h1><span class="gold">Student</span> sign up</h1>
      <p>Create your account to enroll in classes, see your weekly schedule, and check your grades.</p>
      <ul class="auth-points">
        <li><?= icon('check') ?> Your student number is assigned for you</li>
        <li><?= icon('check') ?> Enroll and see your weekly schedule</li>
        <li><?= icon('check') ?> Staff accounts are created by the super admin</li>
      </ul>
    </div>
    <div class="auth-card">
      <h2>Create your account</h2>
      <p class="muted" style="margin:0">Your student number is assigned automatically when you sign up.</p>
      <?php if ($general): ?><div class="notice bad"><?= e($general) ?></div><?php endif; ?>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <div class="form-grid">
          <div class="field<?= $f('first_name') ?>"><label for="first_name">First name</label><input id="first_name" name="first_name" value="<?= old('first_name') ?>" autocomplete="given-name" required autofocus><?= $err('first_name') ?></div>
          <div class="field<?= $f('last_name') ?>"><label for="last_name">Last name</label><input id="last_name" name="last_name" value="<?= old('last_name') ?>" autocomplete="family-name" required><?= $err('last_name') ?></div>
          <div class="field full<?= $f('email') ?>"><label for="email">Email</label><input id="email" name="email" type="email" value="<?= old('email') ?>" autocomplete="email" required><?= $err('email') ?></div>
          <?php if (count($programs) > 1): ?>
          <div class="field<?= $f('program_id') ?>"><label for="program_id">Program</label><select id="program_id" name="program_id"><?= select_options($programs, $_POST['program_id'] ?? '') ?></select><?= $err('program_id') ?></div>
          <?php endif; ?>
          <div class="field<?= $f('year_level') ?><?= count($programs) > 1 ? '' : ' full' ?>"><label for="year_level">Year level</label><select id="year_level" name="year_level"><?= select_options([1 => '1st year', 2 => '2nd year', 3 => '3rd year', 4 => '4th year', 5 => '5th year'], $_POST['year_level'] ?? 1) ?></select><?= $err('year_level') ?></div>
          <div class="field<?= $f('password') ?>"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="new-password" required><span class="err"<?= isset($errors['password']) ? '' : ' data-hint="1"' ?>><?= e($errors['password'] ?? '8+ characters, letters and numbers') ?></span></div>
          <div class="field<?= $f('confirm') ?>"><label for="confirm">Confirm password</label><input id="confirm" name="confirm" type="password" autocomplete="new-password" required><?= $err('confirm') ?></div>
        </div>
        <label class="check<?= isset($errors['agree']) ? ' invalid-check' : '' ?>"><input type="checkbox" name="agree" value="1" <?= !empty($_POST['agree']) ? 'checked' : '' ?>> My details are correct.</label>
        <?php if (isset($errors['agree'])): ?><span class="err" style="color:var(--red-dark);font-size:12px;font-weight:600"><?= e($errors['agree']) ?></span><?php endif; ?>
        <button class="btn btn-red btn-lg" type="submit">Create account <?= icon('arrow') ?></button>
      </form>
      <div class="auth-switch">Already have an account? <a href="<?= url('1-accounts/login.php') ?>">Log in</a></div>
    </div>
   </div>
  </div>
</section>
<?php page_footer();
