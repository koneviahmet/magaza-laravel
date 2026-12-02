<?php

declare(strict_types=1);

/*
 * Alan katmanı kapsam kapısı (Faz 19.13): clover raporunda yolu verilen klasördeki satır kapsamı eşiğin altındaysa 1 ile çıkar.
 * Kullanım: php .github/scripts/coverage-gate.php coverage.xml app/Domain 80
 */
[$script, $file, $dir, $min] = array_pad($argv, 4, null);
if ($file === null || ! is_file($file)) {
    fwrite(STDERR, "Clover dosyası bulunamadı: {$file}\n");
    exit(2);
}
$dir = '/'.trim((string) ($dir ?? 'app/Domain'), '/').'/';
$min = (float) ($min ?? 80);

$xml = simplexml_load_file($file);
if ($xml === false) {
    fwrite(STDERR, "Clover okunamadı\n");
    exit(2);
}

$statements = 0;
$covered = 0;
foreach ($xml->xpath('//file') ?: [] as $node) {
    if (! str_contains((string) $node['name'], $dir)) {
        continue;
    }
    $metrics = $node->metrics;
    $statements += (int) $metrics['statements'];
    $covered += (int) $metrics['coveredstatements'];
}

if ($statements === 0) {
    fwrite(STDERR, "{$dir} için satır bulunamadı\n");
    exit(2);
}

$pct = round($covered / $statements * 100, 2);
echo "{$dir} satır kapsamı: %{$pct} ({$covered}/{$statements}), eşik %{$min}\n";
exit($pct + 1e-9 >= $min ? 0 : 1);
