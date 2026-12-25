<?php
$pageTitle = 'PartyHub — Hozzászólások és Új Játékok';
$activePage = 'submissions';

require_once __DIR__ . '/components/begin.php';

$gamesDir = __DIR__ . '/content/games';
$submissionsFile = __DIR__ . '/content/submissions.json';
$uploadDir = __DIR__ . '/media/submissions';

$existingGames = [];
if (is_dir($gamesDir)) {
    $files = glob($gamesDir . '/*.txt') ?: [];
    sort($files);
    foreach ($files as $file) {
        $slug = pathinfo($file, PATHINFO_FILENAME);
        $title = ucfirst($slug);
        $raw = (string)@file_get_contents($file);
        if ($raw !== '' && preg_match('/^cim\s*:\s*(.+)$/mi', $raw, $m)) {
            $title = trim($m[1]);
        }
        $existingGames[$slug] = $title;
    }
}

$submissions = [];
if (is_file($submissionsFile)) {
    $decoded = json_decode((string)@file_get_contents($submissionsFile), true);
    if (is_array($decoded)) $submissions = $decoded;
}

$errors = [];
$successMsg = '';
$clearForm = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_entry') {
    $author = trim((string)($_POST['author'] ?? '')) ?: 'Névtelen játékos';
    $entryKind = in_array($_POST['entry_kind'] ?? '', ['comment', 'new_game'], true) ? $_POST['entry_kind'] : 'comment';
    $visibility = in_array($_POST['visibility'] ?? '', ['public', 'private'], true) ? $_POST['visibility'] : 'public';
    $targetGame = trim((string)($_POST['target_game'] ?? ''));
    $newGameTitle = trim((string)($_POST['new_game_title'] ?? ''));
    $newGameType = trim((string)($_POST['new_game_type'] ?? 'ügyességi'));
    $newGamePlayers = trim((string)($_POST['new_game_players'] ?? ''));
    $message = trim((string)($_POST['message'] ?? ''));

    if ($entryKind === 'comment' && ($targetGame === '' || !isset($existingGames[$targetGame]))) {
        $errors[] = 'Válassz ki egy létező játékot a hozzászóláshoz.';
    } elseif ($entryKind === 'new_game' && $newGameTitle === '') {
        $errors[] = 'Add meg az új játék nevét.';
    }

    if ($message === '') {
        $errors[] = $entryKind === 'comment' ? 'Írd le a hozzászólásodat.' : 'Írd le az új játék leírását vagy szabályait.';
    }

    $uploadedImagePath = null;
    if ($entryKind === 'new_game' && isset($_FILES['game_image']) && ($_FILES['game_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $errCode = (int)$_FILES['game_image']['error'];
        $tmpPath = (string)$_FILES['game_image']['tmp_name'];
        $sizeBytes = (int)($_FILES['game_image']['size'] ?? 0);
        $allowedMimes = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

        if ($errCode !== UPLOAD_ERR_OK) {
            $errors[] = 'A kép feltöltése sikertelen volt (hibakód: ' . $errCode . ').';
        } elseif ($sizeBytes <= 0 || $sizeBytes > 6 * 1024 * 1024) {
            $errors[] = 'A kép mérete legfeljebb 6 MB lehet.';
        } else {
            $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : false;
            $mime = $finfo ? (string)finfo_file($finfo, $tmpPath) : '';
            if ($finfo) finfo_close($finfo);

            if (!isset($allowedMimes[$mime])) {
                $errors[] = 'Csak PNG, JPG vagy WEBP képfájl tölthető fel.';
            } else {
                if (!is_dir($uploadDir)) @mkdir($uploadDir, 0775, true);
                $fileName = 'game_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $allowedMimes[$mime];
                if (!move_uploaded_file($tmpPath, $uploadDir . '/' . $fileName)) {
                    $errors[] = 'Nem sikerült elmenteni a feltöltött képet a szerveren.';
                } else {
                    $uploadedImagePath = 'media/submissions/' . $fileName;
                }
            }
        }
    }

    if (empty($errors)) {
        array_unshift($submissions, [
            'id' => bin2hex(random_bytes(6)),
            'created_at' => date('Y-m-d H:i'),
            'author' => $author,
            'kind' => $entryKind,
            'visibility' => $visibility,
            'target_game' => $entryKind === 'comment' ? $targetGame : null,
            'game_title' => $entryKind === 'comment' ? ($existingGames[$targetGame] ?? $targetGame) : $newGameTitle,
            'game_type' => $entryKind === 'new_game' ? ($newGameType !== '' ? $newGameType : 'ügyességi') : null,
            'game_players' => $entryKind === 'new_game' ? $newGamePlayers : null,
            'message' => $message,
            'image' => $uploadedImagePath,
        ]);

        if (!is_dir(dirname($submissionsFile))) @mkdir(dirname($submissionsFile), 0775, true);
        $jsonOut = json_encode($submissions, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if ($jsonOut === false || @file_put_contents($submissionsFile, $jsonOut . PHP_EOL, LOCK_EX) === false) {
            $errors[] = 'Nem sikerült elmenteni a bejegyzést a fájlba.';
        } else {
            $clearForm = true;
            $successMsg = $visibility === 'private'
                ? 'Elmentve! A bejegyzés privátként került rögzítésre.'
                : 'Köszönjük! A bejegyzés nyilvánosan megjelent.';
        }
    }
}

$showPrivateOnly = (($_GET['mine'] ?? '') === '1');
$visibleSubmissions = array_values(array_filter($submissions, static fn(array $item) =>
    $showPrivateOnly ? (($item['visibility'] ?? 'public') === 'private') : (($item['visibility'] ?? 'public') === 'public')
));
?>

<h1>Hozzászólások és Új Játékok</h1>
<p class="lead">Szólj hozzá egy meglévő játékhoz, vagy küldj be saját ivós játékot.</p>

<?php if (!empty($errors)): ?>
    <div class="notice notice-error"><ul style="margin: 0; padding-left: 18px;">
        <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
    </ul></div>
<?php endif; ?>
<?php if ($successMsg !== ''): ?><div class="notice"><?= e($successMsg) ?></div><?php endif; ?>

<form method="post" action="hozzaszolasok.php" enctype="multipart/form-data" class="card" id="submissionForm">
    <input type="hidden" name="action" value="add_entry">
    <div class="grid-2">
        <div>
            <label for="author">Neved / Beceneved:</label>
            <input type="text" id="author" name="author" placeholder="pl. Dani" value="<?= e($clearForm ? '' : ($_POST['author'] ?? '')) ?>">
        </div>
        <div>
            <label for="visibility">Láthatóság:</label>
            <select id="visibility" name="visibility">
                <option value="public" <?= (($_POST['visibility'] ?? 'public') === 'public') ? 'selected' : '' ?>>Nyilvános</option>
                <option value="private" <?= (($_POST['visibility'] ?? '') === 'private') ? 'selected' : '' ?>>Privát</option>
            </select>
        </div>
    </div>

    <label>Mit szeretnél?</label>
    <div class="inline-form" style="gap: 18px; margin-bottom: 14px;">
        <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer;">
            <input type="radio" name="entry_kind" value="comment" <?= (($_POST['entry_kind'] ?? 'comment') === 'comment') ? 'checked' : '' ?>>
            <span>Hozzászólás egy létező játékhoz</span>
        </label>
        <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer;">
            <input type="radio" name="entry_kind" value="new_game" <?= (($_POST['entry_kind'] ?? '') === 'new_game') ? 'checked' : '' ?>>
            <span>Új játék megosztása</span>
        </label>
    </div>

    <div id="existingGameFields">
        <label for="target_game">Válassz játékot:</label>
        <select id="target_game" name="target_game">
            <?php foreach ($existingGames as $slug => $title): ?>
                <option value="<?= e($slug) ?>" <?= (($_POST['target_game'] ?? '') === $slug) ? 'selected' : '' ?>><?= e($title) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div id="newGameFields" hidden>
        <div class="grid-2">
            <div>
                <label for="new_game_title">Új játék neve:</label>
                <input type="text" id="new_game_title" name="new_game_title" placeholder="pl. Flip Cup Turbo" value="<?= e($clearForm ? '' : ($_POST['new_game_title'] ?? '')) ?>">
            </div>
            <div>
                <label for="new_game_type">Típus:</label>
                <select id="new_game_type" name="new_game_type">
                    <?php foreach (['ügyességi' => 'Ügyességi', 'kártyás' => 'Kártyás', 'pörgős / társas' => 'Pörgős / társas', 'egyéb' => 'Egyéb'] as $val => $lbl): ?>
                        <option value="<?= e($val) ?>" <?= (($_POST['new_game_type'] ?? 'ügyességi') === $val) ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <label for="new_game_players">Ajánlott létszám / kellékek (opcionális):</label>
        <input type="text" id="new_game_players" name="new_game_players" placeholder="pl. 4–10 fő, műanyag poharak, pingponglabda" value="<?= e($clearForm ? '' : ($_POST['new_game_players'] ?? '')) ?>">
        <label for="game_image">Kép feltöltése az új játékhoz (PNG, JPG, WEBP — max. 6 MB):</label>
        <input type="file" id="game_image" name="game_image" accept="image/png,image/jpeg,image/webp">
    </div>

    <label for="message" id="messageLabel">Hozzászólás / Szabályleírás:</label>
    <textarea id="message" name="message" rows="4" placeholder="Írd le ide a véleményedet, háziszabályodat vagy az új játék menetét..."><?= e($clearForm ? '' : ($_POST['message'] ?? '')) ?></textarea>

    <div class="actions"><button type="submit" class="btn">Beküldés</button></div>
</form>

<section style="margin-top: 28px;">
    <div class="bracket-header" style="flex-wrap: wrap;">
        <h2><?= $showPrivateOnly ? 'Privát bejegyzések' : 'Nyilvános hozzászólások és megosztott játékok' ?></h2>
        <div class="inline-form" style="gap: 8px;">
            <a href="hozzaszolasok.php" class="btn <?= !$showPrivateOnly ? '' : 'btn-secondary' ?>">Nyilvános</a>
            <a href="hozzaszolasok.php?mine=1" class="btn <?= $showPrivateOnly ? '' : 'btn-secondary' ?>">Privát</a>
        </div>
    </div>

    <?php if (empty($visibleSubmissions)): ?>
        <div class="notice" style="margin-top: 14px;">
            <?= $showPrivateOnly ? 'Még nincs privát bejegyzés.' : 'Még nincs nyilvános bejegyzés. Légy te az első!' ?>
        </div>
    <?php else: ?>
        <div style="display: flex; flex-direction: column; gap: 14px; margin-top: 14px;">
            <?php foreach ($visibleSubmissions as $sub): ?>
                <article class="card">
                    <div class="card-meta" style="margin-bottom: 8px;">
                        <strong><?= e($sub['author'] ?? 'Névtelen') ?></strong> •
                        <span><?= e($sub['created_at'] ?? '') ?></span> •
                        <span><?= (($sub['kind'] ?? 'comment') === 'new_game') ? 'Új játék' : 'Hozzászólás' ?>: <strong><?= e($sub['game_title'] ?? '') ?></strong></span>
                        <?php if (!empty($sub['game_type'])): ?> • <span>Típus: <strong><?= e($sub['game_type']) ?></strong></span><?php endif; ?>
                        <?php if (!empty($sub['game_players'])): ?> • <span>Kellékek/létszám: <strong><?= e($sub['game_players']) ?></strong></span><?php endif; ?>
                    </div>
                    <p style="margin: 0; white-space: pre-line;"><?= e($sub['message'] ?? '') ?></p>
                    <?php if (!empty($sub['image'])): ?>
                        <div style="margin-top: 12px;">
                            <img src="<?= e($sub['image']) ?>" alt="<?= e($sub['game_title'] ?? 'Feltöltött kép') ?>" style="max-width: 100%; max-height: 360px; border-radius: 10px; display: block;">
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<script>
(() => {
    const radios = document.querySelectorAll('input[name="entry_kind"]');
    const existingBox = document.getElementById('existingGameFields');
    const newGameBox = document.getElementById('newGameFields');
    const messageLabel = document.getElementById('messageLabel');
    const fileInput = document.getElementById('game_image');
    if (!radios.length || !existingBox || !newGameBox) return;

    const sync = () => {
        const isNewGame = document.querySelector('input[name="entry_kind"]:checked')?.value === 'new_game';
        existingBox.hidden = isNewGame;
        newGameBox.hidden = !isNewGame;
        if (!isNewGame && fileInput) fileInput.value = '';
        if (messageLabel) messageLabel.textContent = isNewGame ? 'Új játék leírása és szabályai:' : 'Hozzászólás:';
    };
    radios.forEach((r) => r.addEventListener('change', sync));
    sync();
})();
</script>

<?php require_once __DIR__ . '/components/end.php'; ?>