<?php
$pageTitle = 'PartyHub — Sorpong Bracket';
$activePage = 'bracket';
$pageClass = 'page-bracket-wide';

require_once __DIR__ . '/components/begin.php';

$teamsFile = __DIR__ . '/content/teams.txt';
$bracketFile = __DIR__ . '/content/bracket.json';

function next_power_of_two(int $n): int
{
    $p = 2;
    while ($p < $n) {
        $p *= 2;
    }
    return $p;
}

function round_label(int $roundIndex, int $totalRounds, int $matchCount): string
{
    if ($roundIndex === $totalRounds - 1 && $matchCount === 1) return 'Döntő';
    if ($roundIndex === $totalRounds - 2 && $matchCount === 2) return 'Elődöntő';
    if ($roundIndex === $totalRounds - 3 && $matchCount === 4) return 'Negyeddöntő';
    return ($roundIndex + 1) . '. forduló';
}

function is_real_team(?string $val): bool
{
    return $val !== null
        && $val !== ''
        && $val !== 'BYE'
        && $val !== 'Várakozás...'
        && !str_contains($val, 'bajnoka')
        && !str_contains($val, 'vesztese');
}

function build_single_elimination(array $teams, array $winnersMap): array
{
    $count = count($teams);
    if ($count < 2) return [];

    $size = next_power_of_two($count);
    $padded = array_pad($teams, $size, 'BYE');
    $totalRounds = (int)log($size, 2);
    $rounds = [];

    $round0 = [];
    for ($m = 0; $m < $size / 2; $m++) {
        [$t1, $t2] = [$padded[$m * 2], $padded[$m * 2 + 1]];
        $key = "se_r0_m{$m}";
        $autoWinner = ($t1 === 'BYE' && $t2 !== 'BYE') ? $t2 : (($t2 === 'BYE' && $t1 !== 'BYE') ? $t1 : null);
        $chosen = $winnersMap[$key] ?? null;
        $winner = $autoWinner ?? (($chosen === $t1 || $chosen === $t2) ? $chosen : null);

        $round0[] = [
            'key' => $key, 'label' => 'Meccs #' . ($m + 1),
            'team1' => $t1, 'team2' => $t2, 'winner' => $winner,
            'is_bye' => $autoWinner !== null,
        ];
    }
    $rounds[] = ['title' => round_label(0, $totalRounds, count($round0)), 'matches' => $round0];

    for ($r = 1; $r < $totalRounds; $r++) {
        $prev = $rounds[$r - 1]['matches'];
        $matchCount = count($prev) / 2;
        $current = [];

        for ($m = 0; $m < $matchCount; $m++) {
            $t1 = $prev[$m * 2]['winner'] ?? 'Várakozás...';
            $t2 = $prev[$m * 2 + 1]['winner'] ?? 'Várakozás...';
            $key = "se_r{$r}_m{$m}";
            $candidates = array_filter([$t1, $t2], 'is_real_team');
            $chosen = $winnersMap[$key] ?? null;
            $winner = ($chosen !== null && in_array($chosen, $candidates, true)) ? $chosen : null;

            $current[] = [
                'key' => $key, 'label' => 'Meccs #' . ($m + 1),
                'team1' => $t1, 'team2' => $t2, 'winner' => $winner, 'is_bye' => false,
            ];
        }
        $rounds[] = ['title' => round_label($r, $totalRounds, count($current)), 'matches' => $current];
    }

    return $rounds;
}

function generate_balanced_rr_order(array $teams): array
{
    $n = count($teams);
    if ($n < 2) return [];

    $pairs = [];
    $idx = 0;
    for ($i = 0; $i < $n; $i++) {
        for ($j = $i + 1; $j < $n; $j++) {
            $pairs[] = ['key' => 'rr_g_' . ($idx++), 't1' => $teams[$i], 't2' => $teams[$j]];
        }
    }

    $counts = array_fill_keys($teams, 0);
    $ordered = [];
    $lastTeams = [];

    while (!empty($pairs)) {
        shuffle($pairs);
        $bestIdx = 0;
        $bestScore = PHP_INT_MAX;

        foreach ($pairs as $pIdx => $pair) {
            $c1 = $counts[$pair['t1']] ?? 0;
            $c2 = $counts[$pair['t2']] ?? 0;
            $cost = ($c1 + $c2) * 10 + max($c1, $c2) * 5
                + (in_array($pair['t1'], $lastTeams, true) ? 8 : 0)
                + (in_array($pair['t2'], $lastTeams, true) ? 8 : 0);
            if ($cost < $bestScore) {
                $bestScore = $cost;
                $bestIdx = $pIdx;
            }
        }

        $chosen = $pairs[$bestIdx];
        array_splice($pairs, $bestIdx, 1);
        $ordered[] = $chosen['key'];
        $counts[$chosen['t1']]++;
        $counts[$chosen['t2']]++;
        $lastTeams = [$chosen['t1'], $chosen['t2']];
    }

    return $ordered;
}

function build_round_robin_data(array $teams, array $winnersMap, array $scoresMap = [], array $rrOrder = []): array
{
    $n = count($teams);
    if ($n < 2) {
        return ['group_matches' => [], 'standings' => [], 'finals' => [], 'all_group_done' => false];
    }

    $groupMatches = [];
    $stats = [];
    foreach ($teams as $t) {
        $stats[$t] = ['team' => $t, 'played' => 0, 'won' => 0, 'lost' => 0, 'scored' => 0, 'conceded' => 0, 'diff' => 0];
    }

    $idx = 0;
    for ($i = 0; $i < $n; $i++) {
        for ($j = $i + 1; $j < $n; $j++) {
            $key = "rr_g_{$idx}";
            [$t1, $t2] = [$teams[$i], $teams[$j]];
            $chosen = $winnersMap[$key] ?? null;
            $winner = ($chosen === $t1 || $chosen === $t2) ? $chosen : null;

            $s1 = (isset($scoresMap[$key]['t1']) && $scoresMap[$key]['t1'] !== '') ? max(0, min(10, (int)$scoresMap[$key]['t1'])) : null;
            $s2 = (isset($scoresMap[$key]['t2']) && $scoresMap[$key]['t2'] !== '') ? max(0, min(10, (int)$scoresMap[$key]['t2'])) : null;

            $groupMatches[] = [
                'key' => $key, 'label' => 'Csoportmeccs #' . ($idx + 1),
                'team1' => $t1, 'team2' => $t2, 'winner' => $winner, 'score1' => $s1, 'score2' => $s2,
            ];
            $idx++;
        }
    }

    if (!empty($rrOrder)) {
        $posMap = array_flip($rrOrder);
        usort($groupMatches, static fn($a, $b) => ($posMap[$a['key']] ?? PHP_INT_MAX) <=> ($posMap[$b['key']] ?? PHP_INT_MAX));
        foreach ($groupMatches as $i => &$gm) {
            $gm['label'] = 'Csoportmeccs #' . ($i + 1);
        }
        unset($gm);
    }

    $allGroupFinished = true;
    foreach ($groupMatches as $gm) {
        if ($gm['winner'] === null) {
            $allGroupFinished = false;
            continue;
        }
        $w = $gm['winner'];
        $l = ($w === $gm['team1']) ? $gm['team2'] : $gm['team1'];
        $pts1 = $gm['score1'] ?? 0;
        $pts2 = $gm['score2'] ?? 0;
        [$wPts, $lPts] = ($w === $gm['team1']) ? [$pts1, $pts2] : [$pts2, $pts1];

        $stats[$w]['played']++;
        $stats[$w]['won']++;
        $stats[$w]['scored'] += $wPts;
        $stats[$w]['conceded'] += $lPts;

        $stats[$l]['played']++;
        $stats[$l]['lost']++;
        $stats[$l]['scored'] += $lPts;
        $stats[$l]['conceded'] += $wPts;
    }

    foreach ($stats as &$st) {
        $st['diff'] = $st['scored'] - $st['conceded'];
    }
    unset($st);

    $standings = array_values($stats);
    usort($standings, static fn($a, $b) =>
        ($b['won'] <=> $a['won'])
        ?: ($b['diff'] <=> $a['diff'])
        ?: ($b['scored'] <=> $a['scored'])
        ?: strcmp($a['team'], $b['team'])
    );

    $finals = [];
    $finalSpecs = [[0, 1, 'rr_final_1st', 'Döntő (1. helyért)', 2], [2, 3, 'rr_final_3rd', 'Bronzmeccs (3. helyért)', 4]];
    foreach ($finalSpecs as [$i1, $i2, $fKey, $fTitle, $minTeams]) {
        if ($n < $minTeams) continue;
        $ft1 = $allGroupFinished ? $standings[$i1]['team'] : (($i1 + 1) . '. helyezett (alapszakasz)');
        $ft2 = $allGroupFinished ? $standings[$i2]['team'] : (($i2 + 1) . '. helyezett (alapszakasz)');
        $fChosen = $winnersMap[$fKey] ?? null;
        $fWinner = ($allGroupFinished && ($fChosen === $ft1 || $fChosen === $ft2)) ? $fChosen : null;

        $finals[] = [
            'key' => $fKey, 'title' => $fTitle,
            'team1' => $ft1, 'team2' => $ft2, 'winner' => $fWinner, 'can_pick' => $allGroupFinished,
        ];
    }

    return [
        'group_matches' => $groupMatches,
        'standings' => $standings,
        'finals' => $finals,
        'all_group_done' => $allGroupFinished,
    ];
}

function resolve_de_match(string $key, string $t1, string $t2, array $winnersMap): array
{
    $r1 = is_real_team($t1);
    $r2 = is_real_team($t2);

    if ($r1 && $t2 === 'BYE') return ['winner' => $t1, 'loser' => null, 'is_bye' => true, 'can_pick' => false];
    if ($r2 && $t1 === 'BYE') return ['winner' => $t2, 'loser' => null, 'is_bye' => true, 'can_pick' => false];
    if (!$r1 && !$r2 && $t1 === 'BYE' && $t2 === 'BYE') return ['winner' => 'BYE', 'loser' => null, 'is_bye' => true, 'can_pick' => false];
    if (!$r1 || !$r2) return ['winner' => null, 'loser' => null, 'is_bye' => false, 'can_pick' => false];

    $chosen = $winnersMap[$key] ?? null;
    if ($chosen === $t1 || $chosen === $t2) {
        return ['winner' => $chosen, 'loser' => ($chosen === $t1 ? $t2 : $t1), 'is_bye' => false, 'can_pick' => true];
    }
    return ['winner' => null, 'loser' => null, 'is_bye' => false, 'can_pick' => true];
}

function run_lower_round(string $prefix, string $title, array $pairs, array $winnersMap): array
{
    $matches = [];
    $survivors = [];
    $usedTeams = [];

    foreach ($pairs as $idx => [$raw1, $raw2]) {
        $t1 = is_real_team($raw1) ? $raw1 : ($raw1 === 'BYE' ? 'BYE' : 'Várakozás...');
        $t2 = is_real_team($raw2) ? $raw2 : ($raw2 === 'BYE' ? 'BYE' : 'Várakozás...');
        if (is_real_team($t1) && $t1 === $t2) $t2 = 'Várakozás...';

        $label = (count($pairs) === 1) ? $title : ('Visszajutó #' . ($idx + 1));

        if (is_real_team($t1) && $t2 === 'BYE') {
            $survivors[] = $t1;
            $matches[] = ['key' => "{$prefix}_m{$idx}", 'label' => $label, 'team1' => $t1, 'team2' => 'BYE', 'winner' => $t1, 'loser' => null, 'is_bye' => true, 'can_pick' => false];
            continue;
        }
        if (is_real_team($t2) && $t1 === 'BYE') {
            $survivors[] = $t2;
            $matches[] = ['key' => "{$prefix}_m{$idx}", 'label' => $label, 'team1' => 'BYE', 'team2' => $t2, 'winner' => $t2, 'loser' => null, 'is_bye' => true, 'can_pick' => false];
            continue;
        }
        if ($t1 === 'BYE' && $t2 === 'BYE') continue;

        $res = resolve_de_match("{$prefix}_m{$idx}", $t1, $t2, $winnersMap);
        $win = ($res['winner'] !== null && !in_array($res['winner'], $usedTeams, true)) ? $res['winner'] : null;
        if ($win !== null) $usedTeams[] = $win;
        $survivors[] = $win ?? 'Várakozás...';

        $matches[] = [
            'key' => "{$prefix}_m{$idx}", 'label' => $label, 'team1' => $t1, 'team2' => $t2,
            'winner' => $win, 'loser' => $res['loser'], 'is_bye' => false, 'can_pick' => $res['can_pick'],
        ];
    }

    return ['matches' => $matches, 'survivors' => $survivors];
}

function build_double_elimination(array $teams, array $winnersMap): array
{
    $count = count($teams);
    if ($count < 2) return ['upper' => [], 'lower' => [], 'grand_final' => null];

    $size = next_power_of_two($count);
    $totalUpperRounds = (int)log($size, 2);

    $slots = array_fill(0, $size, 'BYE');
    $byeRemaining = $size - $count;
    $cursor = 0;
    for ($m = 0; $m < $size / 2; $m++) {
        if ($cursor < $count) $slots[$m * 2] = $teams[$cursor++];
        if ($byeRemaining > 0) {
            $slots[$m * 2 + 1] = 'BYE';
            $byeRemaining--;
        } elseif ($cursor < $count) {
            $slots[$m * 2 + 1] = $teams[$cursor++];
        }
    }

    $upper = [];
    for ($r = 0; $r < $totalUpperRounds; $r++) {
        $matches = [];
        $isFirst = ($r === 0);
        $matchCount = $isFirst ? ($size / 2) : (count($upper[$r - 1]['matches']) / 2);

        for ($m = 0; $m < $matchCount; $m++) {
            if ($isFirst) {
                [$t1, $t2] = [$slots[$m * 2], $slots[$m * 2 + 1]];
            } else {
                $t1 = is_real_team($upper[$r - 1]['matches'][$m * 2]['winner']) ? $upper[$r - 1]['matches'][$m * 2]['winner'] : 'Várakozás...';
                $t2 = is_real_team($upper[$r - 1]['matches'][$m * 2 + 1]['winner']) ? $upper[$r - 1]['matches'][$m * 2 + 1]['winner'] : 'Várakozás...';
            }
            $key = "de_u{$r}_m{$m}";
            $res = resolve_de_match($key, $t1, $t2, $winnersMap);

            $matches[] = [
                'key' => $key,
                'label' => ($matchCount === 1) ? 'Győztes ág elődöntő' : ('Meccs #' . ($m + 1)),
                'team1' => $t1, 'team2' => $t2, 'winner' => $res['winner'], 'loser' => $res['loser'],
                'is_bye' => $isFirst ? $res['is_bye'] : false, 'can_pick' => $res['can_pick'],
            ];
        }

        $upper[] = [
            'title' => ($matchCount === 1) ? 'Győztes ág döntő' : (($r + 1) . '. forduló (Győztes ág)'),
            'matches' => $matches,
        ];
    }

    $upperFinal = $upper[count($upper) - 1]['matches'][0];
    $upperChamp = is_real_team($upperFinal['winner']) ? $upperFinal['winner'] : null;
    $upperFinalLoser = is_real_team($upperFinal['loser']) ? $upperFinal['loser'] : null;

    $lower = [];
    $step = 0;
    $lowerPool = [];

    $appendLower = static function (string $title, array $pairs) use (&$lower, &$step, &$lowerPool, $winnersMap): void {
        if (empty($pairs)) return;
        $rTitle = (count($pairs) === 1 && $title === '') ? 'Visszajutó elődöntő' : ($title !== '' ? $title : ('Visszajutó — ' . ($step + 1) . '. kör'));
        $built = run_lower_round("de_l{$step}", $rTitle, $pairs, $winnersMap);
        if (!empty($built['matches'])) {
            $lower[] = ['title' => $rTitle, 'matches' => $built['matches']];
            $step++;
        }
        $lowerPool = $built['survivors'];
    };

    for ($uIdx = 0; $uIdx < $totalUpperRounds - 1; $uIdx++) {
        $losers = [];
        foreach ($upper[$uIdx]['matches'] as $um) {
            if (empty($um['is_bye'])) {
                $losers[] = is_real_team($um['loser']) ? $um['loser'] : 'Várakozás...';
            }
        }

        if ($uIdx === 0) {
            $pairs = [];
            for ($i = 0; $i < count($losers); $i += 2) {
                $pairs[] = [$losers[$i] ?? 'BYE', $losers[$i + 1] ?? 'BYE'];
            }
            $appendLower('Visszajutó — 1. kör', $pairs);
        } else {
            while (count($lowerPool) > max(1, count($losers)) && count($lowerPool) >= 2) {
                $inner = [];
                for ($i = 0; $i < count($lowerPool); $i += 2) {
                    $inner[] = [$lowerPool[$i], $lowerPool[$i + 1] ?? 'BYE'];
                }
                $appendLower('', $inner);
            }
            $mergePairs = [];
            for ($i = 0; $i < max(count($lowerPool), count($losers)); $i++) {
                $mergePairs[] = [$lowerPool[$i] ?? 'BYE', $losers[$i] ?? 'BYE'];
            }
            $appendLower('', $mergePairs);
        }
    }

    while (count($lowerPool) >= 2) {
        $tail = [];
        for ($i = 0; $i < count($lowerPool); $i += 2) {
            $tail[] = [$lowerPool[$i], $lowerPool[$i + 1] ?? 'BYE'];
        }
        $appendLower('', $tail);
    }

    $hasLowerChallenger = (!empty($lowerPool) && is_real_team($lowerPool[0]));
    $lfT1 = $hasLowerChallenger ? $lowerPool[0] : ($upperFinalLoser !== null ? 'BYE' : 'Várakozás...');
    $lfT2 = $upperFinalLoser ?? 'Győztes ág döntő vesztese';

    $lfAutoByeWin = ($upperFinalLoser !== null && !$hasLowerChallenger) ? $upperFinalLoser : null;
    $lfRes = resolve_de_match('de_l_final', $lfT1, $lfT2, $winnersMap);
    $lfWinner = $lfAutoByeWin ?? $lfRes['winner'];
    $lfCanPick = ($lfAutoByeWin === null) && $lfRes['can_pick'];

    $lower[] = [
        'title'   => 'Visszajutó döntő',
        'matches' => [[
            'key'      => 'de_l_final',
            'label'    => 'Visszajutó döntő',
            'team1'    => $lfT1,
            'team2'    => $lfT2,
            'winner'   => $lfWinner,
            'loser'    => null,
            'is_bye'   => ($lfAutoByeWin !== null) || $lfRes['is_bye'],
            'can_pick' => $lfCanPick,
        ]],
    ];

    $lowerChamp = is_real_team($lfWinner) ? $lfWinner : null;
    $gfT1 = $upperChamp ?? 'Győztes ág bajnoka';
    $gfT2 = $lowerChamp ?? 'Visszajutó ág bajnoka';
    $gfRes = resolve_de_match('de_grand_final', $gfT1, $gfT2, $winnersMap);

    return [
        'upper'       => $upper,
        'lower'       => $lower,
        'grand_final' => [
            'key'      => 'de_grand_final',
            'label'    => 'Döntő',
            'team1'    => $gfT1,
            'team2'    => $gfT2,
            'winner'   => $gfRes['winner'],
            'can_pick' => $gfRes['can_pick'],
        ],
    ];
}

function save_bracket_state(string $filePath, array $teams, array $winnersMap, string $mode, array $scoresMap = [], array $rrOrder = [], array $seededTeams = []): bool
{
    ensure_dir(dirname($filePath));
    $payload = json_encode([
        'mode' => $mode, 'teams' => array_values($teams), 'seeded_teams' => array_values($seededTeams),
        'winners' => $winnersMap, 'scores' => $scoresMap, 'rr_order' => array_values($rrOrder),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

    return $payload !== false && file_put_contents($filePath, $payload . PHP_EOL, LOCK_EX) !== false;
}

function load_bracket_state(string $filePath): ?array
{
    if (!is_file($filePath) || !is_readable($filePath)) return null;
    $decoded = json_decode((string)file_get_contents($filePath), true);
    if (!is_array($decoded) || !is_array($decoded['teams'] ?? null)) return null;

    $mode = in_array($decoded['mode'] ?? '', ['single', 'round_robin', 'double'], true) ? $decoded['mode'] : 'single';
    $teams = array_values(array_filter(array_map('strval', $decoded['teams'])));
    $seeded = is_array($decoded['seeded_teams'] ?? null) ? array_values(array_filter(array_map('strval', $decoded['seeded_teams']))) : $teams;
    if (empty($seeded) && !empty($teams)) $seeded = $teams;

    return [
        'mode' => $mode, 'teams' => $teams, 'seeded_teams' => $seeded,
        'winners' => is_array($decoded['winners'] ?? null) ? $decoded['winners'] : [],
        'scores' => is_array($decoded['scores'] ?? null) ? $decoded['scores'] : [],
        'rr_order' => is_array($decoded['rr_order'] ?? null) ? $decoded['rr_order'] : [],
    ];
}

function render_match_card(array $match, bool $canPick): void
{
    $label = (string)($match['label'] ?? $match['title'] ?? '');
    [$key, $t1, $t2, $win] = [$match['key'], $match['team1'], $match['team2'], $match['winner']];
    ?>
    <div class="match-card">
        <div class="match-title"><?= e($label) ?></div>
        <?php foreach ([$t1, $t2] as $side): ?>
            <label class="pick-row <?= $win === $side ? 'is-winner' : '' ?>">
                <?php if ($canPick): ?>
                    <input type="radio" name="winners[<?= e($key) ?>]" value="<?= e($side) ?>" <?= $win === $side ? 'checked' : '' ?>>
                <?php endif; ?>
                <span><?= e($side) ?></span>
            </label>
            <?php if ($side === $t1): ?><div class="vs-divider">VS</div><?php endif; ?>
        <?php endforeach; ?>
    </div>
    <?php
}

$statusMsg = '';
$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reset') {
    if (is_file($bracketFile)) @unlink($bracketFile);
    header('Location: bracket.php');
    exit;
}

$state = load_bracket_state($bracketFile);
$mode = $state['mode'] ?? 'single';
$teams = $state['teams'] ?? [];
$seededTeams = $state['seeded_teams'] ?? $teams;
$winnersMap = $state['winners'] ?? [];
$scoresMap = $state['scores'] ?? [];
$rrOrder = $state['rr_order'] ?? [];

if (isset($_GET['mode']) && in_array($_GET['mode'], ['single', 'round_robin', 'double'], true)) {
    $mode = $_GET['mode'];
    if ($mode === 'round_robin' && empty($rrOrder) && !empty($teams)) $rrOrder = generate_balanced_rr_order($teams);
    if (!empty($teams)) save_bracket_state($bracketFile, $teams, $winnersMap, $mode, $scoresMap, $rrOrder, $seededTeams);
}

if (($_GET['source'] ?? '') === 'saved') {
    $fromFile = read_lines_file($teamsFile);
    if (count($fromFile) >= 2) {
        $teams = $fromFile;
        $seededTeams = $teams;
        shuffle($seededTeams);
        [$winnersMap, $scoresMap, $rrOrder] = [[], [], generate_balanced_rr_order($teams)];
        save_bracket_state($bracketFile, $teams, $winnersMap, $mode, $scoresMap, $rrOrder, $seededTeams);
        $statusMsg = 'Csapatok betöltve.';
    } else {
        $errorMsg = 'Nincs elmentve legalább 2 csapat.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'generate') {
    if (in_array($_POST['mode'] ?? '', ['single', 'round_robin', 'double'], true)) $mode = $_POST['mode'];
    $parsedTeams = array_values(array_filter(array_map('trim', preg_split("/\r?\n/", trim((string)($_POST['teams_text'] ?? ''))) ?: [])));

    if (count($parsedTeams) < 2) {
        $errorMsg = 'Legalább 2 csapatot adj meg (soronként egyet).';
    } else {
        $teams = $parsedTeams;
        $seededTeams = $teams;
        shuffle($seededTeams);
        [$winnersMap, $scoresMap, $rrOrder] = [[], [], generate_balanced_rr_order($teams)];
        if (save_bracket_state($bracketFile, $teams, $winnersMap, $mode, $scoresMap, $rrOrder, $seededTeams)) {
            $statusMsg = 'Bracket legenerálva és elmentve.';
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_winners') {
    if (is_array($_POST['winners'] ?? null) && !empty($teams)) {
        $winnersMap = [];
        foreach ($_POST['winners'] as $k => $v) {
            if (is_string($k) && is_string($v) && trim($v) !== '') $winnersMap[trim($k)] = trim($v);
        }
    }
    if (is_array($_POST['scores'] ?? null)) {
        $scoresMap = [];
        foreach ($_POST['scores'] as $k => $pair) {
            if (!is_string($k) || !is_array($pair)) continue;
            $s1 = (isset($pair['t1']) && $pair['t1'] !== '') ? max(0, min(10, (int)$pair['t1'])) : '';
            $s2 = (isset($pair['t2']) && $pair['t2'] !== '') ? max(0, min(10, (int)$pair['t2'])) : '';
            if ($s1 !== '' || $s2 !== '') $scoresMap[trim($k)] = ['t1' => $s1, 't2' => $s2];
        }
    }
    if (!empty($teams) && save_bracket_state($bracketFile, $teams, $winnersMap, $mode, $scoresMap, $rrOrder, $seededTeams)) {
        $statusMsg = 'Meccseredmények elmentve, a tabella frissült.';
    }
}

if ($mode === 'round_robin' && !empty($teams) && empty($rrOrder)) {
    $rrOrder = generate_balanced_rr_order($teams);
    save_bracket_state($bracketFile, $teams, $winnersMap, $mode, $scoresMap, $rrOrder, $seededTeams);
}

$activeBracketTeams = !empty($seededTeams) ? $seededTeams : $teams;
$singleRounds = ($mode === 'single') ? build_single_elimination($activeBracketTeams, $winnersMap) : [];
$rrData = ($mode === 'round_robin') ? build_round_robin_data($teams, $winnersMap, $scoresMap, $rrOrder) : [];
$deData = ($mode === 'double') ? build_double_elimination($activeBracketTeams, $winnersMap) : [];

$champion = match ($mode) {
    'single' => !empty($singleRounds) ? ($singleRounds[count($singleRounds) - 1]['matches'][0]['winner'] ?? null) : null,
    'round_robin' => $rrData['finals'][0]['winner'] ?? null,
    'double' => $deData['grand_final']['winner'] ?? null,
    default => null,
};

$modeTitles = [
    'round_robin' => 'Körmérkőzés',
    'double' => 'Visszajutó ágas bajnokság (Double Elimination)',
    'single' => 'Egyenes kieséses ágrajz',
];
?>

<h1>Sorpong Bracket Generátor</h1>
<p class="lead">Válassz egyenes kieséses ágat, körmérkőzést helyosztóval, vagy visszajutó ágat.</p>

<?php if ($errorMsg !== ''): ?><div class="notice notice-error"><?= e($errorMsg) ?></div><?php endif; ?>
<?php if ($statusMsg !== ''): ?><div class="notice"><?= e($statusMsg) ?></div><?php endif; ?>
<?php if ($champion !== null): ?><div class="notice champion-banner">🏆 <strong>Bajnok:</strong> <?= e($champion) ?></div><?php endif; ?>

<form method="post" action="bracket.php" class="card">
    <input type="hidden" name="action" value="generate">
    <label for="mode">Versenyforma / Bracket típus:</label>
    <select id="mode" name="mode">
        <option value="single" <?= $mode === 'single' ? 'selected' : '' ?>>Egyenes kieséses (Single Elimination)</option>
        <option value="round_robin" <?= $mode === 'round_robin' ? 'selected' : '' ?>>Körmérkőzés (Round-Robin)</option>
        <option value="double" <?= $mode === 'double' ? 'selected' : '' ?>>Visszajutó ág (Double Elimination)</option>
    </select>

    <label for="teams_text">Csapatok listája (soronként egy csapat):</label>
    <textarea id="teams_text" name="teams_text" rows="5" placeholder="Dani & Peti
Gábor & Ádám
Éva & Kati
Bence & Tomi"><?= e(implode("\n", $teams)) ?></textarea>

    <div class="actions">
        <button type="submit" class="btn">Bracket generálása</button>
        <a href="bracket.php?source=saved" class="btn btn-secondary">Betöltés a Csapatelosztóból</a>
        <?php if (!empty($teams)): ?><button type="submit" name="action" value="reset" class="btn btn-secondary">Bracket törlése</button><?php endif; ?>
    </div>
</form>

<?php if (!empty($teams)): ?>
    <form method="post" action="bracket.php" class="card bracket-form">
        <input type="hidden" name="action" value="save_winners">
        <div class="bracket-header">
            <h2><?= e($modeTitles[$mode] ?? $modeTitles['single']) ?></h2>
            <button type="submit" class="btn">Eredmények mentése</button>
        </div>

        <?php if ($mode === 'single' && !empty($singleRounds)): ?>
            <div class="bracket-scroll"><div class="bracket-rounds">
                <?php foreach ($singleRounds as $round): ?>
                    <div class="round-col">
                        <h3><?= e($round['title']) ?></h3>
                        <div class="round-matches">
                            <?php foreach ($round['matches'] as $match): ?>
                                <?php render_match_card($match, !$match['is_bye'] && $match['team1'] !== 'Várakozás...' && $match['team2'] !== 'Várakozás...'); ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div></div>

        <?php elseif ($mode === 'round_robin'): ?>
            <div class="grid-2">
                <div>
                    <h3>Csoportmérkőzések (mindenki mindenkivel)</h3>
                    <?php foreach ($rrData['group_matches'] as $gm): ?>
                        <?php
                        $key = $gm['key'];
                        [$t1, $t2, $win] = [$gm['team1'], $gm['team2'], $gm['winner']];
                        $s1Val = $gm['score1'] !== null ? (int)$gm['score1'] : '';
                        $s2Val = $gm['score2'] !== null ? (int)$gm['score2'] : '';
                        ?>
                        <div class="match-card">
                            <div class="match-title"><?= e($gm['label']) ?></div>
                            <?php foreach ([['t1', $t1, $s1Val], ['t2', $t2, $s2Val]] as [$slot, $side, $sVal]): ?>
                                <div class="score-team-row">
                                    <label class="pick-row <?= $win === $side ? 'is-winner' : '' ?>">
                                        <input type="radio" name="winners[<?= e($key) ?>]" value="<?= e($side) ?>" <?= $win === $side ? 'checked' : '' ?>>
                                        <span><?= e($side) ?></span>
                                    </label>
                                    <input type="number" class="score-input" name="scores[<?= e($key) ?>][<?= $slot ?>]" min="0" max="10" placeholder="0-10" value="<?= e((string)$sVal) ?>" aria-label="<?= e($side) ?> pont">
                                </div>
                                <?php if ($slot === 't1'): ?><div class="vs-divider">VS</div><?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div>
                    <h3>Eredmények</h3>
                    <table>
                        <thead><tr><th>#</th><th>Csapat</th><th>GY</th><th>V</th><th>Pont</th><th>Kül.</th></tr></thead>
                        <tbody>
                        <?php foreach ($rrData['standings'] as $pos => $row): ?>
                            <tr>
                                <td><?= $pos + 1 ?>.</td>
                                <td><strong><?= e($row['team']) ?></strong></td>
                                <td><strong><?= (int)$row['won'] ?></strong></td>
                                <td><?= (int)$row['lost'] ?></td>
                                <td><?= (int)$row['scored'] ?>–<?= (int)$row['conceded'] ?></td>
                                <td><strong><?= e(($row['diff'] > 0 ? '+' : '') . (int)$row['diff']) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <h3 style="margin-top: 22px;">Helyosztók</h3>
                    <?php if (empty($rrData['all_group_done'])): ?>
                        <p class="footer-muted">A helyosztók párosításai a csoportmeccsek lezárása után válnak véglegessé.</p>
                    <?php endif; ?>
                    <?php foreach ($rrData['finals'] as $fin): ?>
                        <?php render_match_card($fin, (bool)$fin['can_pick']); ?>
                    <?php endforeach; ?>
                </div>
            </div>

        <?php elseif ($mode === 'double'): ?>
            <h3>Győztes ág</h3>
            <div class="bracket-scroll"><div class="bracket-rounds">
                <?php foreach ($deData['upper'] as $round): ?>
                    <div class="round-col">
                        <h3><?= e($round['title']) ?></h3>
                        <div class="round-matches">
                            <?php foreach ($round['matches'] as $match): ?>
                                <?php render_match_card($match, (bool)$match['can_pick']); ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div></div>

            <?php if (!empty($deData['grand_final'])): ?>
                <div class="de-grand-final-wrap">
                    <h3>Döntő</h3>
                    <div class="de-grand-final-card">
                        <?php render_match_card($deData['grand_final'], (bool)$deData['grand_final']['can_pick']); ?>
                    </div>
                </div>
            <?php endif; ?>

            <h3>Visszajutó ág (Lower Bracket)</h3>
            <div class="bracket-scroll"><div class="bracket-rounds">
                <?php foreach ($deData['lower'] as $round): ?>
                    <div class="round-col">
                        <h3><?= e($round['title']) ?></h3>
                        <div class="round-matches">
                            <?php foreach ($round['matches'] as $match): ?>
                                <?php render_match_card($match, (bool)$match['can_pick']); ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div></div>
        <?php endif; ?>
    </form>

    <button type="button" id="floatingSaveBracketBtn" class="btn floating-save-btn" hidden>Eredmények mentése</button>
    <script>
    (() => {
        const form = document.querySelector('.bracket-form');
        const origBtn = form ? form.querySelector('.bracket-header button[type="submit"]') : null;
        const floatBtn = document.getElementById('floatingSaveBracketBtn');
        if (!form || !origBtn || !floatBtn) return;

        const getHeaderBottom = () => {
            const h = document.querySelector('header, .site-header, nav');
            return h ? Math.max(0, Math.round(h.getBoundingClientRect().bottom)) : 0;
        };

        const syncBtn = () => {
            const hb = getHeaderBottom();
            const fRect = form.getBoundingClientRect();
            const oRect = origBtn.getBoundingClientRect();
            const show = fRect.bottom > hb + 80 && fRect.top < window.innerHeight && oRect.bottom <= hb + 4;
            floatBtn.style.top = (hb + 10) + 'px';
            floatBtn.hidden = !show;
        };

        floatBtn.addEventListener('click', () => form.requestSubmit ? form.requestSubmit(origBtn) : origBtn.click());
        window.addEventListener('scroll', syncBtn, { passive: true });
        window.addEventListener('resize', syncBtn, { passive: true });
        syncBtn();
    })();
    </script>
<?php endif; ?>

<?php require_once __DIR__ . '/components/end.php'; ?>