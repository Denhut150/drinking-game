<?php
$pageTitle = 'PartyHub — Játékszabályok';
$activePage = 'rules';

require_once __DIR__ . '/components/begin.php';

function parse_game_file(string $slug, string $filePath): ?array
{
    $raw = read_text_file($filePath);
    if ($raw === '') {
        return null;
    }

    $normalized = str_replace(["\r\n", "\r"], "\n", trim($raw));

    $data = [
        'slug'        => $slug,
        'title'       => ucfirst($slug),
        'type'        => 'egyéb',
        'players'     => '-',
        'equipment'   => '-',
        'description' => '',
        'rules'       => '',
    ];

    $blocks = preg_split("/\n\s*\n/", $normalized) ?: [];

    foreach (preg_split("/\n/", $blocks[0] ?? '') ?: [] as $line) {
        if (!str_contains($line, ':')) {
            continue;
        }
        [$k, $v] = array_map('trim', explode(':', $line, 2));
        $keyNorm = mb_strtolower($k, 'UTF-8');
        if (in_array($keyNorm, ['cim', 'cím'], true)) {
            $data['title'] = $v !== '' ? $v : ucfirst($slug);
        } elseif (in_array($keyNorm, ['tipus', 'típus'], true)) {
            $data['type'] = $v !== '' ? $v : 'egyéb';
        } elseif (in_array($keyNorm, ['letszam', 'létszám'], true)) {
            $data['players'] = $v !== '' ? $v : '-';
        } elseif (in_array($keyNorm, ['kellekek', 'kellékek'], true)) {
            $data['equipment'] = $v !== '' ? $v : '-';
        }
    }

    if (preg_match('/^Leírás:\s*\n?(.*?)(?=\n\s*Szabályok:|\z)/su', $normalized, $mDesc)) {
        $data['description'] = trim($mDesc[1]);
    }
    if (preg_match('/^Szabályok:\s*\n?(.*)$/su', $normalized, $mRules)) {
        $data['rules'] = trim($mRules[1]);
    }

    if ($data['rules'] === '' && count($blocks) > 1) {
        $data['rules'] = trim(implode("\n\n", array_slice($blocks, 1)));
    }

    $bodyWithoutDesc = preg_replace('/^Leírás:\s*\n.*?(?=\n\s*Szabályok:|\n\s*\n|\z)/su', '', $normalized) ?? $normalized;
    $bodyWithoutDesc = trim($bodyWithoutDesc);

    if (preg_match('/^Szabályok:\s*\n?(.*)$/su', $bodyWithoutDesc, $mRules)) {
        $data['rules'] = trim($mRules[1]);
    } elseif ($data['rules'] === '' && $bodyWithoutDesc !== '') {
        $parts = preg_split("/\n\s*\n/", $bodyWithoutDesc) ?: [];
        if (count($parts) > 1) {
            $data['rules'] = trim(implode("\n\n", array_slice($parts, 1)));
        }
    }

    return $data;
}

$gamesDir = __DIR__ . '/content/games';
$allGames = [];
if (is_dir($gamesDir)) {
    $files = glob($gamesDir . '/*.txt') ?: [];
    sort($files);
    foreach ($files as $file) {
        $slug = pathinfo($file, PATHINFO_FILENAME);
        $parsed = parse_game_file($slug, $file);
        if (is_array($parsed)) {
            $allGames[$slug] = $parsed;
        }
    }
}

$rawType = (string)($_GET['type'] ?? 'all');
$selectedType = in_array($rawType, ['all', 'kártyás', 'ügyességi'], true) ? $rawType : 'all';

$filteredGames = array_filter($allGames, static function ($g) use ($selectedType): bool {
    if (!is_array($g)) {
        return false;
    }
    if ($selectedType === 'all') {
        return true;
    }
    $typeVal = (string)($g['type'] ?? '');
    return str_contains(mb_strtolower($typeVal, 'UTF-8'), mb_strtolower($selectedType, 'UTF-8'));
});

$requestedGame = (string)($_GET['game'] ?? '');
$activeGame = isset($allGames[$requestedGame])
    ? $allGames[$requestedGame]
    : (!empty($filteredGames) ? reset($filteredGames) : (!empty($allGames) ? reset($allGames) : null));

$mediaConfigs = [
    'beerpong' => [
        'heading' => 'Felállítás és a Challenge',
        'grid_class' => '',
        'items' => [
            ['src' => 'media/setup.png', 'alt' => 'Sörpong asztal és poharak felállása', 'caption' => 'Poharak elhelyezése és alap pozíciók.', 'aria' => 'Kép nagyítása: Felállás'],
            ['src' => 'media/challenge.png', 'alt' => 'Beerpong Challenge', 'caption' => 'Challenge', 'aria' => 'Kép nagyítása: Challenge'],
        ],
    ],
    'busdriver' => [
        'heading' => 'Felállítás és a körök menete',
        'grid_class' => 'game-media-grid--3',
        'items' => [
            ['src' => 'media/base.png', 'alt' => 'Bus Driver 1. rész', 'caption' => 'I. Szakasz', 'aria' => 'Kép nagyítása: Bus Driver 1. rész'],
            ['src' => 'media/base2.png', 'alt' => 'Bus Driver 2. rész', 'caption' => 'II. Szakasz', 'aria' => 'Kép nagyítása: Bus Driver 2. rész'],
            ['src' => 'media/base3.png', 'alt' => 'Bus Driver 3. rész', 'caption' => 'III. Szakasz', 'aria' => 'Kép nagyítása: Bus Driver 3. rész'],
        ],
    ],
    'waterfall' => [
        'heading' => 'Felállítás',
        'grid_class' => 'game-media-grid--single',
        'items' => [
            ['src' => 'media/waterfall.png', 'alt' => 'Waterfall', 'caption' => 'Előkészület', 'aria' => 'Kép nagyítása: Waterfall'],
        ],
    ],
];

$currentSlug = (!empty($filteredGames) && is_array($activeGame)) ? (string)($activeGame['slug'] ?? '') : '';
$activeMedia = $mediaConfigs[$currentSlug] ?? null;
?>

<h1>Játékszabályok</h1>
<p class="lead">Válassz játékot a listából.</p>

<form method="get" action="szabalyok.php" class="card filter-bar">
    <?php if (is_array($activeGame) && !empty($activeGame['slug'])): ?>
        <input type="hidden" name="game" value="<?= e((string)$activeGame['slug']) ?>">
    <?php endif; ?>
    <label for="type">Szűrés játék típusa szerint:</label>
    <div class="inline-form">
        <select id="type" name="type">
            <option value="all" <?= $selectedType === 'all' ? 'selected' : '' ?>>Összes játék</option>
            <option value="kártyás" <?= $selectedType === 'kártyás' ? 'selected' : '' ?>>Kártyás játékok</option>
            <option value="ügyességi" <?= $selectedType === 'ügyességi' ? 'selected' : '' ?>>Ügyességi játékok</option>
        </select>
        <button type="submit" class="btn">Szűrés</button>
    </div>
</form>

<?php if (empty($allGames)): ?>
    <div class="notice">Nem található egyetlen szabályfájl sem a <code>content/games/</code> mappában.</div>
<?php else: ?>
    <div class="game-pills">
        <?php foreach ($filteredGames as $slug => $game): ?>
            <?php
            $slugStr = (string)$slug;
            $gameTitle = (string)($game['title'] ?? ucfirst($slugStr));
            $params = ['game' => $slugStr] + ($selectedType !== 'all' ? ['type' => $selectedType] : []);
            $isCurrent = (is_array($activeGame) && (($activeGame['slug'] ?? '') === $slugStr));
            ?>
            <a href="<?= e('szabalyok.php?' . http_build_query($params)) ?>" class="pill <?= $isCurrent ? 'active' : '' ?>">
                <?= e($gameTitle) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if (empty($filteredGames)): ?>
        <div class="notice">Ebben a kategóriában jelenleg nincs megjeleníthető játék.</div>
    <?php elseif (is_array($activeGame)): ?>
        <?php
        $gameTitle = (string)($activeGame['title'] ?? '');
        $gameType = (string)($activeGame['type'] ?? 'egyéb');
        $gamePlayers = (string)($activeGame['players'] ?? '-');
        $gameEquipment = (string)($activeGame['equipment'] ?? '-');
        $gameDescription = (string)($activeGame['description'] ?? '');
        $gameRules = (string)($activeGame['rules'] ?? '');
        ?>
        <article class="card rule-detail">
            <h2><?= e($gameTitle) ?></h2>
            <div class="card-meta">
                Típus: <strong><?= e($gameType) ?></strong> •
                Ajánlott létszám: <strong><?= e($gamePlayers) ?></strong> •
                Kellékek: <strong><?= e($gameEquipment) ?></strong>
            </div>
            <?php if ($gameDescription !== ''): ?>
                <p><?= e($gameDescription) ?></p>
            <?php endif; ?>
            <h3>Részletes szabályzat</h3>
            <pre class="rule-box"><?= e($gameRules) ?></pre>
        </article>
    <?php endif; ?>
<?php endif; ?>

<?php if ($activeMedia !== null): ?>
<section class="game-media-section">
    <h3><?= e($activeMedia['heading']) ?></h3>
    <div class="game-media-grid <?= e($activeMedia['grid_class']) ?>">
        <?php foreach ($activeMedia['items'] as $item): ?>
            <figure class="game-media-card">
                <button type="button" class="game-media-trigger" data-lightbox-src="<?= e($item['src']) ?>" data-lightbox-caption="<?= e($item['caption']) ?>" aria-label="<?= e($item['aria']) ?>">
                    <img src="<?= e($item['src']) ?>" alt="<?= e($item['alt']) ?>">
                </button>
                <figcaption><strong><?= e($item['caption']) ?></strong></figcaption>
            </figure>
        <?php endforeach; ?>
    </div>
</section>

<div id="imageLightbox" class="lightbox-backdrop" role="dialog" aria-modal="true" aria-label="Nagyított kép" hidden>
    <button type="button" id="lightboxClose" class="lightbox-close" aria-label="Bezárás">×</button>
    <figure class="lightbox-panel">
        <img id="lightboxImg" src="" alt="">
        <figcaption id="lightboxCaption"></figcaption>
    </figure>
</div>

<script>
(() => {
    const lb = document.getElementById('imageLightbox');
    const img = document.getElementById('lightboxImg');
    const cap = document.getElementById('lightboxCaption');
    const closeBtn = document.getElementById('lightboxClose');
    const triggers = document.querySelectorAll('[data-lightbox-src]');
    if (!lb || !img || !closeBtn || !triggers.length) return;

    const open = (src, alt, caption) => {
        img.src = src;
        img.alt = alt || '';
        if (cap) {
            cap.textContent = caption || '';
            cap.hidden = !caption;
        }
        lb.hidden = false;
        document.body.classList.add('lightbox-open');
    };
    const close = () => {
        lb.hidden = true;
        img.src = '';
        document.body.classList.remove('lightbox-open');
    };

    triggers.forEach((btn) => btn.addEventListener('click', () => {
        const tImg = btn.querySelector('img');
        open(btn.dataset.lightboxSrc, tImg ? tImg.alt : '', btn.dataset.lightboxCaption || '');
    }));
    closeBtn.addEventListener('click', close);
    lb.addEventListener('click', (e) => { if (e.target === lb) close(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !lb.hidden) close(); });
})();
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/components/end.php'; ?>