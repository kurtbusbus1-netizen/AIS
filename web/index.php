<?php
// Public landing page.
require __DIR__ . '/shared/bootstrap.php';

$u = current_user();
$term = current_term();

page_header('Home');
?>
<section class="hero" style="background-image:url('https://images.unsplash.com/photo-1523240795612-9a054b0db644?auto=format&fit=crop&w=1800&q=70')">
  <div class="wrap">
    <h1 class="hero-title"><span class="gold">Student</span> Information System</h1>
    <div class="featured">
      <div class="slide active">
        <img src="https://images.unsplash.com/photo-1541339907198-e08756dedf3f?auto=format&fit=crop&w=1600&q=70" alt="">
        <div class="feature-card">
          <?php if ($term): ?>
            <div class="tag"><?= $term['enrollment_open'] ? 'Enrollment is open' : 'Current term' ?></div>
            <h3><?= e(term_label($term)) ?></h3>
            <div class="meta"><?= icon('calendar') ?><span><?= fmt_date($term['start_date'], 'M j, Y') ?> to <?= fmt_date($term['end_date'], 'M j, Y') ?></span></div>
            <div class="meta loc"><?= icon('book') ?><span>Up to <?= rtrim(rtrim($term['max_units'], '0'), '.') ?> units per student</span></div>
          <?php else: ?>
            <div class="tag">Welcome</div>
            <h3>Your records, classes, and schedule in one place</h3>
            <p class="muted" style="margin:0">The registrar hasn't opened a term yet.</p>
          <?php endif; ?>
          <div class="feature-foot">
            <?php if ($u): ?>
              <a class="btn-link" href="<?= url(home_for($u)) ?>">Go to <?= $u['role'] === 'student' ? 'my portal' : 'the admin dashboard' ?> <?= icon('arrow') ?></a>
            <?php else: ?>
              <a class="btn-link" href="<?= url('1-accounts/login.php') ?>">Log in <?= icon('arrow') ?></a>
              <a class="btn-link" style="font-size:14px;color:var(--teal)" href="<?= url('1-accounts/register.php') ?>">New student? Sign up</a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="listing">
  <div class="wrap">
    <div class="listing-head"><h2 class="section-title">What you can do</h2></div>
    <div class="grid">
      <?php foreach ([
          ['1522202176988-66273c2fd55f', 'Enrollment', 'Enroll in classes', 'Pick open sections for the current term. The system checks prerequisites, schedule conflicts, class size, and your unit limit.', '5-enrollment/enroll.php'],
          ['1505373877841-8d25f7d46678', 'Schedule', 'See your week at a glance', 'Your classes laid out on a weekly timetable with times, rooms, and instructors. Print it for your binder.', '4-terms-scheduling/schedule.php'],
          ['1517048676732-d65bc937f952', 'Academic records', 'Track grades and GWA', 'Grades for every term with units, remarks, term GWA, and cumulative GWA. Print a copy anytime.', '6-grades-records/records.php'],
      ] as [$img, $tag, $title, $text, $link]): ?>
        <a class="card" href="<?= url($link) ?>">
          <div class="card-img"><img src="https://images.unsplash.com/photo-<?= $img ?>?auto=format&fit=crop&w=900&q=70" alt="" loading="lazy"></div>
          <div class="card-body">
            <div class="card-cat"><?= $tag ?></div>
            <h3><?= $title ?></h3>
            <p style="margin:0;font-size:14px"><?= $text ?></p>
            <div class="card-foot"><span style="color:var(--ink);font-weight:700">Open <?= icon('arrow') ?></span></div>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php page_footer();
