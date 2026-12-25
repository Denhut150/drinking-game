<?php
$pageTitle = 'PartyHub — Kezdőlap';
$activePage = 'home';

require_once __DIR__ . '/components/begin.php';

$gameFiles = [
    'busdriver' => __DIR__ . '/content/games/busdriver.txt',
    'waterfall' => __DIR__ . '/content/games/waterfall.txt',
    'beerpong'  => __DIR__ . '/content/games/beerpong.txt',
];

$featuredGames = [];
foreach ($gameFiles as $slug => $path) {
    $parsed = load_game_data($slug, $path);
    if ($parsed !== null) {
        $featuredGames[] = $parsed;
    }
}
?>

<section>
    <h1>Ivós Játék Központ 🍻🍻</h1>
    <p class="lead">A bulik elengedhetetlen kelléke!
Üdvözlünk az ivós játékok és házibulik platformján! Nem kell többé az internetet böngészned félkész szabályokért, sem vitatkoznod a haverokkal a kör közepén, hogy pontosan mit is jelent a piros 4-es vagy hogy a pattintott ladba mennyit ér. Nálunk minden fontos kártyás, ügyességi és pörgős ivós játék pontos és egységesített szabályzatát megtalálod egyetlen, könnyen átlátható helyen.</p>
    <h2>Kiemelt játékok</h2>
    <?php if (empty($featuredGames)): ?>
        <div class="notice">Még nincsenek szabályfájlok a <code>content/games/</code> mappában.</div>
    <?php else: ?>
        <div class="grid-3">
            <?php foreach ($featuredGames as $game): ?>
                <article class="card">
                    <h3><?= e($game['title']) ?></h3>
                    <div class="card-meta">
                        Típus: <strong><?= e($game['type']) ?></strong> •
                        Létszám: <strong><?= e($game['players']) ?></strong>
                    </div>
                    <p><?= e($game['description']) ?></p>
                    <a href="szabalyok.php?game=<?= urlencode($game['slug']) ?>" class="btn">Szabályok megnyitása</a>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section>
    <h2>Gyors eszközök</h2>
    <div class="grid-2">
        <div class="card">
            <h3>Csapatelosztó</h3>
            <p>Add meg a résztvevők neveit, sorsolj véletlen párokat vagy csapatokat, és mentsd el a névsort a brackethez.</p>
            <a href="csapatok.php" class="btn btn-secondary">Megnyitás</a>
        </div>
        <div class="card">
            <h3>Sorpong Bracket Generátor</h3>
            <p>Készíts ágrajzot a csapatokból! Single-elimination, double-elimination és round-robin formátumban is.</p>
            <a href="bracket.php" class="btn btn-secondary">Megnyitás</a>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/components/end.php'; ?>