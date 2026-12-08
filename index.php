<?php
// Public landing page: typographic design with live data, no photos.
require __DIR__ . '/shared/bootstrap.php';
require __DIR__ . '/shared/modules_api.php';

$u = current_user();
$term = current_term();
$modules = sis_get_modules_status(true);

// Live numbers for the stats strip
$stats = [
    'students' => (int)q_val("SELECT COUNT(*) FROM students WHERE status = 'active'"),
    'classes'  => $term ? (int)q_val("SELECT COUNT(*) FROM sections WHERE term_id = ?", [$term['id']]) : 0,
    'courses'  => (int)q_val("SELECT COUNT(*) FROM courses"),
    'programs' => (int)q_val("SELECT COUNT(*) FROM programs"),
];
$programs = q_all("SELECT p.code, p.name,
                     (SELECT COUNT(*) FROM courses c WHERE c.program_id = p.id) AS course_count,
                     (SELECT COUNT(*) FROM students s WHERE s.program_id = p.id AND s.status = 'active') AS student_count
                   FROM programs p ORDER BY p.code");

$ctaPrimary = $u
    ? '<a class="btn btn-gold btn-lg" href="' . url(home_for($u)) . '">' . ($u['role'] === 'student' ? 'Go to my portal' : 'Open the dashboard') . ' ' . icon('arrow') . '</a>'
    : '<a class="btn btn-gold btn-lg" href="' . url('1-accounts/register.php') . '">Create student account ' . icon('arrow') . '</a>';
$ctaSecondary = $u
    ? ($u['role'] === 'student' ? '<a class="btn btn-outline-light btn-lg" href="' . url('5-enrollment/enroll.php') . '">Enroll in classes</a>' : '<a class="btn btn-outline-light btn-lg" href="' . url('2-student-records/students.php') . '">Student records</a>')
    : '<a class="btn btn-outline-light btn-lg" href="' . url('1-accounts/login.php') . '">' . icon('login') . ' Log in</a>';

page_header('Home');
?>
<section class="lp-hero">
  <div class="wrap lp-hero-grid">
    <div class="lp-hero-copy">
      <div class="lp-kicker"><?= logo_svg(30) ?><span><?= e(school_name()) ?></span></div>
      <h1><span class="gold">Student</span> Information System</h1>
      <p class="lp-lead">Enroll in classes, see your weekly schedule, and track your grades and GWA, all in one place.</p>
      <div class="lp-cta"><?= $ctaPrimary ?><?= $ctaSecondary ?></div>
      <ul class="lp-checks">
        <li><?= icon('check') ?> Automatic student number</li>
        <li><?= icon('check') ?> Conflict-free schedules</li>
        <li><?= icon('check') ?> Grades and GWA anytime</li>
      </ul>
    </div>

    <div class="lp-emblem" aria-hidden="true">
      <div class="lp-emblem-ring"></div>
      <?= logo_svg(260) ?>
    </div>
  </div>
</section>

<section class="lp-stats-wrap">
  <div class="wrap">
    <div class="lp-stats">
      <div><b><?= number_format($stats['students']) ?></b><span>Active students</span></div>
      <div><b><?= number_format($stats['classes']) ?></b><span>Classes this term</span></div>
      <div><b><?= number_format($stats['courses']) ?></b><span>Courses</span></div>
      <div><b><?= number_format($stats['programs']) ?></b><span>Programs</span></div>
    </div>
  </div>
</section>

<section class="lp-section">
  <div class="wrap">
    <div class="lp-section-head">
      <span class="lp-eyebrow">How it works</span>
      <h2 class="section-title">From sign-up to grades in four steps</h2>
    </div>
    <ol class="lp-steps">
      <li><span class="lp-num">1</span><h3>Create your account</h3><p>Sign up with your name and email. Your student number is assigned automatically.</p></li>
      <li><span class="lp-num">2</span><h3>Enroll in classes</h3><p>Pick sections for the term. Prerequisites, seats, and time conflicts are checked for you.</p></li>
      <li><span class="lp-num">3</span><h3>Check your schedule</h3><p>See your week on a timetable with rooms and instructors, and print it.</p></li>
      <li><span class="lp-num">4</span><h3>Track your grades</h3><p>View grades for every term with your term GWA and cumulative GWA.</p></li>
    </ol>
  </div>
</section>

<section class="lp-section lp-alt">
  <div class="wrap">
    <div>
      <span class="lp-eyebrow">Built for students and the registrar</span>
      <h2 class="section-title">Everything in one system</h2>
      <p class="lp-body">Students handle their own enrollment, while the registrar manages records, courses, terms, and class schedules from one dashboard.</p>
      <div class="lp-features lp-features-3" id="module-cards" data-logged-in="<?= $u ? '1' : '0' ?>">
        <?php foreach ($modules as $m): ?>
          <?php if ($m['online'] && $m['url'] !== ''):
            $cardHref = $u ? url('api/sso_launch.php?module=' . urlencode($m['slug'])) : $m['url'];
          ?>
            <a class="lp-feature" href="<?= e($cardHref) ?>" data-module="<?= e($m['slug']) ?>" data-module-url="<?= e($m['url']) ?>">
              <span class="lp-ico"><?= icon($m['icon']) ?></span>
              <div>
                <h3><?= e($m['title']) ?></h3>
                <p><?= e($m['description']) ?></p>
              </div>
            </a>
          <?php else: ?>
            <div class="lp-feature lp-feature-offline" data-module="<?= e($m['slug']) ?>" aria-disabled="true">
              <span class="lp-ico"><?= icon($m['icon']) ?></span>
              <div>
                <h3><?= e($m['title']) ?> <span class="chip gray">Offline</span></h3>
                <p><?= e($m['description']) ?></p>
              </div>
            </div>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<?php if ($programs): ?>
<section class="lp-section">
  <div class="wrap">
    <div class="lp-section-head">
      <span class="lp-eyebrow">Programs</span>
      <h2 class="section-title">Programs offered</h2>
    </div>
    <div class="lp-programs">
      <?php foreach ($programs as $p): ?>
        <div class="lp-program">
          <span class="lp-program-code"><?= e($p['code']) ?></span>
          <h3><?= e($p['name']) ?></h3>
          <p><?= (int)$p['course_count'] ?> course<?= $p['course_count'] == 1 ? '' : 's' ?> · <?= (int)$p['student_count'] ?> student<?= $p['student_count'] == 1 ? '' : 's' ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="lp-cta-band">
  <div class="wrap">
    <div>
      <h2><?= $u ? 'Pick up where you left off' : 'Ready to enroll?' ?></h2>
      <p><?= $u ? 'Your classes, schedule, and grades are waiting.' : 'Create your account in a minute and get your student number right away.' ?></p>
    </div>
    <div class="lp-cta"><?= $ctaPrimary ?></div>
  </div>
</section>
<script>window.addEventListener('pageshow',function(e){if(e.persisted)location.reload();});</script>
<?php page_footer();
