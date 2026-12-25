<?php

/**
 * Biztonságos kiírás.
 */
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Biztosítja, hogy a megadott mappa létezzen.
 */
function ensure_dir(string $dirPath): void
{
    if (!is_dir($dirPath)) {
        mkdir($dirPath, 0775, true);
    }
}

/**
 * Szöveges fájl beolvasása, ha nem létezik.
 */
function read_text_file(string $filePath, string $fallback = ''): string
{
    if (!is_file($filePath) || !is_readable($filePath)) {
        return $fallback;
    }

    $content = file_get_contents($filePath);
    return $content === false ? $fallback : trim($content);
}

/**
 * Nem üres sorok beolvasása egy szöveges fájlból.
 */
function read_lines_file(string $filePath): array
{
    if (!is_file($filePath) || !is_readable($filePath)) {
        return [];
    }

    $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return [];
    }

    return array_values(array_filter(array_map('trim', $lines), static function ($line) {
        return $line !== '';
    }));
}

/**
 * Új sor hozzáfűzése fájlhoz (mappa létrehozásával együtt).
 */
function append_line_file(string $filePath, string $line): bool
{
    ensure_dir(dirname($filePath));
    $cleanLine = str_replace(["\r", "\n"], ' ', trim($line));
    if ($cleanLine === '') {
        return false;
    }

    return file_put_contents($filePath, $cleanLine . PHP_EOL, FILE_APPEND | LOCK_EX) !== false;
}

/**
 * Ékezeteket és nagybetűket normalizál.
 */
function normalize_meta_key(string $key): string
{
    $key = mb_strtolower(trim($key), 'UTF-8');
    $map = [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ö' => 'o', 'ő' => 'o',
        'ú' => 'u', 'ü' => 'u', 'ű' => 'u',
    ];
    return strtr($key, $map);
}

function load_game_data(string $slug, string $filePath): ?array
{
    $raw = read_text_file($filePath);
    if ($raw === '') {
        return null;
    }

    $clean = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
    $clean = str_replace(["\r\n", "\r"], "\n", $clean);

    $defaults = [
        'busdriver' => [
            'title'     => 'Busdriver',
            'type'      => 'Kártyás',
            'players'   => '2–8 fő',
            'equipment' => '2 pakli francia kártya, italok',
        ],
        'waterfall' => [
            'title'     => 'Waterfall',
            'type'      => 'Kártyás',
            'players'   => '3–10 fő',
            'equipment' => '1 pakli francia kártya, poharak',
        ],
        'beerpong' => [
            'title'     => 'Beerpong',
            'type'      => 'Ügyességi',
            'players'   => '2–6 fő (2v2)',
            'equipment' => 'Sörpongasztal, poharak, labdák',
        ],
    ];

    $base = $defaults[$slug] ?? [
        'title'     => ucfirst($slug),
        'type'      => 'Egyéb',
        'players'   => '-',
        'equipment' => '-',
    ];

    $data = [
        'slug'        => $slug,
        'title'       => $base['title'],
        'type'        => $base['type'],
        'players'     => $base['players'],
        'equipment'   => $base['equipment'],
        'description' => '',
        'rules'       => '',
    ];

    $lines = explode("\n", $clean);
    $mode = 'header';
    $descLines = [];
    $ruleLines = [];

    foreach ($lines as $line) {
        $trimmed = trim($line);
        $lowerTrimmed = mb_strtolower($trimmed, 'UTF-8');

        if ($mode !== 'rules' && ($lowerTrimmed === 'szabályok:' || $lowerTrimmed === 'szabályok' || $lowerTrimmed === 'szabalyok:' || $lowerTrimmed === 'szabalyok')) {
            $mode = 'rules';
            continue;
        }

        if ($mode === 'rules') {
            $ruleLines[] = $line;
            continue;
        }

        if ($lowerTrimmed === 'leírás:' || $lowerTrimmed === 'leírás' || $lowerTrimmed === 'leiras:' || $lowerTrimmed === 'leiras') {
            $mode = 'description';
            continue;
        }

        if ($mode === 'header') {
            if (preg_match('/^(cím|cim|név|nev)\s*:\s*(.+)$/iu', $trimmed, $m)) {
                $data['title'] = trim($m[2]);
                continue;
            }
            if (preg_match('/^(típus|tipus)\s*:\s*(.+)$/iu', $trimmed, $m)) {
                $data['type'] = trim($m[2]);
                continue;
            }
            if (preg_match('/^(létszám|letszam|ajánlott létszám)\s*:\s*(.+)$/iu', $trimmed, $m)) {
                $data['players'] = trim($m[2]);
                continue;
            }
            if (preg_match('/^(kellékek|kellekek)\s*:\s*(.+)$/iu', $trimmed, $m)) {
                $data['equipment'] = trim($m[2]);
                continue;
            }

            if ($trimmed !== '') {
                $mode = 'description';
                $descLines[] = $line;
            }
            continue;
        }

        if ($mode === 'description') {
            if ($trimmed !== '' && preg_match('/^(\d+\.\s*szakasz|szakasz\s*\d+)/iu', $trimmed)) {
                $mode = 'rules';
                $ruleLines[] = $line;
            } else {
                $descLines[] = $line;
            }
        }
    }

    $data['description'] = trim(implode("\n", $descLines));
    $data['rules'] = trim(implode("\n", $ruleLines), "\r\n");

    return $data;
}