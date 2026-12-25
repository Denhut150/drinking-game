<?php
$pageTitle = 'PartyHub — Csapatelosztó';
$activePage = 'teams';

require_once __DIR__ . '/components/begin.php';

$teamsFile = __DIR__ . '/content/teams.txt';
$rawInput = '';
$teamSize = 2;
$teams = [];
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? 'draw');

    if ($action === 'clear') {
        if (is_file($teamsFile)) {
            if (@unlink($teamsFile)) {
                $message = 'A mentett csapatlista törölve lett.';
            } else {
                $error = 'Nem sikerült törölni.';
            }
        } else {
            $message = 'Nincs mentett csapatlista, amit törölni kellene.';
        }
        $teams = [];
    } else {
        $rawInput = trim((string)($_POST['players'] ?? ''));
        $teamSize = (int)($_POST['team_size'] ?? 2);
        if ($teamSize < 1 || $teamSize > 6) {
            $teamSize = 2;
        }

        if ($rawInput === '') {
            $error = 'Adj meg legalább egy játékosnevet a sorsoláshoz.';
        } else {
            $parts = preg_split("/[\r\n,;]+/", $rawInput) ?: [];
            $players = [];
            foreach ($parts as $part) {
                $name = trim($part);
                if ($name !== '') {
                    $players[] = $name;
                }
            }

            $uniquePlayers = [];
            $seenLower = [];
            foreach ($players as $player) {
                $key = mb_strtolower($player, 'UTF-8');
                if (!isset($seenLower[$key])) {
                    $seenLower[$key] = true;
                    $uniquePlayers[] = $player;
                }
            }

            if (empty($uniquePlayers)) {
                $error = 'Adj meg legalább egy érvényes játékosnevet a sorsoláshoz.';
            } else {
                shuffle($uniquePlayers);

                $teams = array_chunk($uniquePlayers, $teamSize);
                $savedLines = [];

                foreach ($teams as $chunk) {
                    $savedLines[] = implode(' & ', $chunk);
                }

                ensure_dir(dirname($teamsFile));
                $fileContent = implode(PHP_EOL, $savedLines) . PHP_EOL;
                if (file_put_contents($teamsFile, $fileContent, LOCK_EX) !== false) {
                    $message = 'Csapatok kisorsolva és elmentve.';
                } else {
                    $error = 'A csapatok kisorsolva, de a mentés nem sikerült.';
                }
            }
        }
    }
}

$savedTeams = read_lines_file($teamsFile);
?>

<h1>Csapatelosztó</h1>
<p class="lead">Sorsolj véletlen csapatokat sörponghoz vagy más bulijátékokhoz, és mentsd el.</p>

<?php if ($error !== ''): ?>
    <div class="notice notice-error"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($message !== ''): ?>
    <div class="notice"><?= e($message) ?></div>
<?php endif; ?>

<div class="grid-2">
    <form method="post" action="csapatok.php" class="card">
        <h2>Új sorsolás</h2>

        <label for="players">Játékosok nevei (vesszővel vagy új sorral elválasztva):</label>
        <textarea id="players" name="players" rows="5" placeholder="Dani, Éva, Gábor, Ádám, Peti, Kati"><?= e($rawInput) ?></textarea>

        <label for="team_size">Csapatlétszám (fő / csapat):</label>
        <select id="team_size" name="team_size">
            <?php for ($s = 1; $s <= 6; $s++): ?>
                <option value="<?= $s ?>" <?= $teamSize === $s ? 'selected' : '' ?>>
                    <?= $s ?> fős <?= $s === 1 ? '(egyéni)' : 'csapat' ?>
                </option>
            <?php endfor; ?>
        </select>

        <div class="actions">
            <button type="submit" name="action" value="draw" class="btn">Sorsolás és mentés</button>
            <a href="bracket.php" class="btn btn-secondary">Tovább a Brackethez</a>
        </div>
    </form>

    <div class="card">
        <h2>Aktuális mentett csapatok</h2>

        <?php if (!empty($teams)): ?>
            <h3>Kisorsolva:</h3>
            <ol class="team-list">
                <?php foreach ($teams as $memberList): ?>
                    <li><strong><?= e(implode(' & ', $memberList)) ?></strong></li>
                <?php endforeach; ?>
            </ol>
            <form method="post" action="csapatok.php" class="actions">
                <button type="submit" name="action" value="clear" class="btn btn-secondary">Csapatok törlése</button>
            </form>
        <?php elseif (!empty($savedTeams)): ?>
            <ol class="team-list">
                <?php foreach ($savedTeams as $line): ?>
                    <li><strong><?= e($line) ?></strong></li>
                <?php endforeach; ?>
            </ol>
            <form method="post" action="csapatok.php" class="actions">
                <a href="bracket.php?source=saved" class="btn btn-secondary">Bracket indítása ezekből</a>
                <button type="submit" name="action" value="clear" class="btn btn-secondary">Csapatok törlése</button>
            </form>
        <?php else: ?>
            <p class="footer-muted">Még nincs mentett csapatlista. Indíts egy sorsolást!</p>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/components/end.php'; ?>