<?php
// Faculty evaluation rules shared by module 7: periods, questions, who may evaluate, and anonymous result summaries.
//
// Privacy design: a student's answers are stored in eval_responses / eval_answers with NO link to the student.
// eval_submissions only records THAT a student evaluated a class (so nobody evaluates twice), never WHAT they said.
// Responses keep only the date (no time), and results stay hidden until EVAL_MIN_RESPONSES students have answered.

const EVAL_MIN_RESPONSES = 3;       // results and comments stay hidden below this many responses (protects anonymity)
const EVAL_SCALE_MAX = 5;           // ratings run 1 to 5
const EVAL_SCALE = [5 => 'Strongly agree', 4 => 'Agree', 3 => 'Neutral', 2 => 'Disagree', 1 => 'Strongly disagree'];
const EVAL_COMMENT_MAX = 1000;

/** Result access: the registrar sees everything, a chair sees their program's classes, an instructor sees their own. */
function eval_is_registrar(array $u): bool { return in_array($u['role'], ['admin', 'super_admin'], true); }

function eval_period(?int $termId): ?array
{
    return $termId ? q_one("SELECT * FROM eval_periods WHERE term_id = ?", [$termId]) : null;
}

/** [key, chip class, label]: not_set, open, closed. */
function eval_period_status(?array $p): array
{
    if (!$p) return ['none', 'gray', 'Not opened'];
    if (!(int)$p['is_open']) return ['closed', 'gray', 'Closed'];
    if (!empty($p['closes_on']) && date('Y-m-d') > $p['closes_on']) return ['closed', 'gray', 'Closed (deadline passed)'];
    return ['open', 'green', 'Open'];
}
function eval_is_open(?array $p): bool { return eval_period_status($p)[0] === 'open'; }

/** The term students evaluate in: the current term if its evaluation is open, otherwise the most recent open one. */
function eval_open_term(): ?array
{
    $cur = current_term();
    if ($cur && eval_is_open(eval_period((int)$cur['id']))) return $cur;
    foreach (q_all("SELECT t.* FROM terms t JOIN eval_periods p ON p.term_id = t.id WHERE p.is_open = 1 ORDER BY t.start_date DESC") as $t) {
        if (eval_is_open(eval_period((int)$t['id']))) return $t;
    }
    return null;
}

function eval_questions(bool $activeOnly = true): array
{
    return q_all("SELECT * FROM eval_questions" . ($activeOnly ? " WHERE is_active = 1" : "") . " ORDER BY sort_order, id");
}

/** The classes a student can evaluate in a term, each with whether they already did. */
function eval_student_classes(int $studentId, int $termId): array
{
    return q_all("SELECT s.id AS section_id, s.code AS section_code, s.instructor, s.instructor_user_id,
                         c.code AS course_code, c.title AS course_title,
                         (SELECT COUNT(*) FROM eval_submissions es WHERE es.student_id = ? AND es.section_id = s.id) AS done
                  FROM enrollments en JOIN sections s ON s.id = en.section_id JOIN courses c ON c.id = s.course_id
                  WHERE en.student_id = ? AND en.status = 'enrolled' AND s.term_id = ?
                  ORDER BY c.code", [$studentId, $studentId, $termId]);
}

/** Name to show for a class's instructor. */
function eval_instructor_name(array $s): string
{
    return trim((string)($s['instructor'] ?? '')) !== '' ? (string)$s['instructor'] : 'Instructor not assigned';
}

/**
 * Saves one anonymous evaluation. $ratings is [question_id => 1..5], $comments is [question_id => text].
 * Returns an error message, or null when saved.
 */
function eval_submit(int $studentId, int $sectionId, array $ratings, array $comments): ?string
{
    $sec = q_one("SELECT s.id, s.term_id, s.instructor, s.instructor_user_id FROM sections s WHERE s.id = ?", [$sectionId]);
    if (!$sec) return 'That class was not found.';
    if (!eval_is_open(eval_period((int)$sec['term_id']))) return 'Evaluation for this term is not open.';
    if (!q_val("SELECT id FROM enrollments WHERE student_id = ? AND section_id = ? AND status = 'enrolled'", [$studentId, $sectionId])) return 'You can only evaluate classes you are enrolled in.';

    $questions = eval_questions();
    $rows = [];
    foreach ($questions as $qn) {
        $qid = (int)$qn['id'];
        if ($qn['kind'] === 'rating') {
            $r = $ratings[$qid] ?? null;
            if (!is_string($r) && !is_int($r)) return 'Answer every rating question.';
            $r = (string)$r;
            if (!ctype_digit($r) || (int)$r < 1 || (int)$r > EVAL_SCALE_MAX) return 'Answer every rating question.';
            $rows[] = [$qid, (int)$r, null];
        } else {
            $c = trim((string)($comments[$qid] ?? ''));
            if (mb_strlen($c) > EVAL_COMMENT_MAX) return 'Comments can be up to ' . EVAL_COMMENT_MAX . ' characters.';
            $rows[] = [$qid, null, $c === '' ? null : $c];
        }
    }
    if (!$rows) return 'There are no evaluation questions yet. Ask the registrar.';

    tx_begin();
    try {
        if (q_val("SELECT id FROM eval_submissions WHERE student_id = ? AND section_id = ?", [$studentId, $sectionId])) {
            tx_rollback();
            return 'You already evaluated this class.';
        }
        // Who submitted (no answers) ...
        q("INSERT INTO eval_submissions (student_id, section_id, term_id) VALUES (?, ?, ?)", [$studentId, $sectionId, (int)$sec['term_id']]);
        // ... and what was said (no student, date only)
        q("INSERT INTO eval_responses (section_id, term_id, instructor_user_id, instructor_name, created_on) VALUES (?, ?, ?, ?, ?)",
          [$sectionId, (int)$sec['term_id'], $sec['instructor_user_id'] !== null ? (int)$sec['instructor_user_id'] : null, $sec['instructor'], date('Y-m-d')]);
        $rid = (int)db()->lastInsertId();
        foreach ($rows as [$qid, $rating, $comment]) {
            q("INSERT INTO eval_answers (response_id, question_id, rating, comment) VALUES (?, ?, ?, ?)", [$rid, $qid, $rating, $comment]);
        }
        tx_commit();
    } catch (Throwable $ex) {
        tx_rollback();
        throw $ex;
    }
    return null;
}

/** Sections in a term that this staff member may see results for, with response counts. */
function eval_sections_for(array $u, int $termId): array
{
    $rows = q_all("SELECT s.id, s.code AS section_code, s.instructor, s.instructor_user_id, c.code AS course_code, c.title AS course_title, c.program_id AS course_program_id,
                          (SELECT COUNT(*) FROM enrollments en WHERE en.section_id = s.id AND en.status = 'enrolled') AS enrolled,
                          (SELECT COUNT(*) FROM eval_responses r WHERE r.section_id = s.id) AS responses
                   FROM sections s JOIN courses c ON c.id = s.course_id
                   WHERE s.term_id = ? ORDER BY c.code, s.code", [$termId]);
    return array_values(array_filter($rows, fn($r) => can_handle_section($u, $r)));
}

/** Average rating per question for the given section ids (hidden when fewer than EVAL_MIN_RESPONSES responses). */
function eval_question_stats(array $sectionIds): array
{
    if (!$sectionIds) return [];
    $in = implode(',', array_fill(0, count($sectionIds), '?'));
    $ids = array_map('intval', array_values($sectionIds));
    $out = [];
    foreach (q_all("SELECT a.question_id, AVG(a.rating) AS avg, COUNT(a.rating) AS n,
                           SUM(a.rating = 5) AS c5, SUM(a.rating = 4) AS c4, SUM(a.rating = 3) AS c3, SUM(a.rating = 2) AS c2, SUM(a.rating = 1) AS c1
                    FROM eval_answers a JOIN eval_responses r ON r.id = a.response_id
                    WHERE r.section_id IN ($in) AND a.rating IS NOT NULL GROUP BY a.question_id", $ids) as $r) {
        $out[(int)$r['question_id']] = $r;
    }
    return $out;
}

/** Comments for the given sections, in alphabetical order so their order never reveals who wrote them first. */
function eval_comments(array $sectionIds, int $questionId): array
{
    if (!$sectionIds) return [];
    $in = implode(',', array_fill(0, count($sectionIds), '?'));
    $p = array_map('intval', array_values($sectionIds));
    $p[] = $questionId;
    return array_column(q_all("SELECT a.comment FROM eval_answers a JOIN eval_responses r ON r.id = a.response_id
                               WHERE r.section_id IN ($in) AND a.question_id = ? AND a.comment IS NOT NULL ORDER BY lower(a.comment)", $p), 'comment');
}

/** Overall average of every rating answer for the given sections. */
function eval_overall(array $sectionIds): ?float
{
    if (!$sectionIds) return null;
    $in = implode(',', array_fill(0, count($sectionIds), '?'));
    $v = q_val("SELECT AVG(a.rating) FROM eval_answers a JOIN eval_responses r ON r.id = a.response_id WHERE r.section_id IN ($in) AND a.rating IS NOT NULL", array_map('intval', array_values($sectionIds)));
    return $v === null ? null : round((float)$v, 2);
}

/** Plain-language label for an average rating. */
function eval_rating_label(?float $avg): string
{
    if ($avg === null) return 'No ratings';
    if ($avg >= 4.5) return 'Outstanding';
    if ($avg >= 3.5) return 'Very good';
    if ($avg >= 2.5) return 'Satisfactory';
    if ($avg >= 1.5) return 'Needs improvement';
    return 'Poor';
}
function eval_rating_chip(?float $avg): string
{
    $cls = $avg === null ? 'gray' : ($avg >= 3.5 ? 'green' : ($avg >= 2.5 ? 'amber' : 'red'));
    return '<span class="chip ' . $cls . '">' . e(eval_rating_label($avg)) . '</span>';
}

/** Small stylesheet for the rating pills and score bars (uses the app's colour variables, works in dark mode). */
function eval_styles(): string
{
    return <<<'CSS'
<style>
.eval-q { padding: 16px 0; border-top: 1px solid var(--line); }
.eval-q:first-of-type { border-top: 0; }
.eval-q p { margin: 0 0 10px; color: var(--ink); font-weight: 600; }
.eval-cat { margin: 22px 0 4px; font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: .06em; color: var(--label); }
.rate { display: flex; gap: 6px; flex-wrap: wrap; }
.rate label { cursor: pointer; }
.rate input { position: absolute; opacity: 0; width: 1px; height: 1px; }
.rate span { display: inline-flex; flex-direction: column; align-items: center; justify-content: center; min-width: 74px; padding: 8px 10px; border: 1px solid var(--line-strong); border-radius: var(--r-sm); background: var(--surface); color: var(--ink); font-size: 12px; line-height: 1.25; text-align: center; }
.rate span b { font-size: 18px; }
.rate input:checked + span { background: var(--crimson); border-color: var(--crimson); color: #fff; }
[data-theme="dark"] .rate input:checked + span { background: var(--gold); border-color: var(--gold); color: var(--on-gold); }
.rate input:focus-visible + span { box-shadow: var(--ring); }
.score { display: flex; align-items: center; gap: 10px; min-width: 150px; }
.score .bar { flex: 1; margin-top: 0; }
.score b { min-width: 38px; text-align: right; color: var(--ink); font-variant-numeric: tabular-nums; }
.comment-list { margin: 0; padding: 0; list-style: none; display: grid; gap: 10px; }
.comment-list li { padding: 12px 14px; background: var(--sunken); border-radius: var(--r); color: var(--ink); white-space: pre-wrap; overflow-wrap: anywhere; }
@media (max-width: 640px) { .rate span { min-width: 58px; } }
</style>
CSS;
}

/** A 1-to-5 score as a number and a bar. */
function eval_score_bar($avg): string
{
    if ($avg === null) return '<span class="muted">—</span>';
    $pct = max(0, min(100, ((float)$avg - 1) / (EVAL_SCALE_MAX - 1) * 100));
    return '<div class="score"><div class="bar"><i style="width:' . round($pct) . '%"></i></div><b>' . number_format((float)$avg, 2) . '</b></div>';
}
